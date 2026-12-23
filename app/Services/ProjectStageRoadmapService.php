<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectStageRoadmapService
{
    /**
     * Retrieve the active default stage template with ordered items.
     */
    public function getDefaultTemplate(): ?StageTemplate
    {
        return StageTemplate::query()
            ->active()
            ->where('is_default', true)
            ->with(['items.projectStage'])
            ->first();
    }

    /**
     * Resolve and validate a stage template and its ordered stage items.
     *
     * @throws ValidationException
     */
    public function resolveAndValidateTemplate(?int $stageTemplateId = null): StageTemplate
    {
        $template = $stageTemplateId !== null
            ? StageTemplate::query()->with(['items.projectStage'])->find($stageTemplateId)
            : $this->getDefaultTemplate();

        if (! $template) {
            throw ValidationException::withMessages([
                'stage_template_id' => [$stageTemplateId !== null
                    ? 'The selected stage template does not exist or has been deleted.'
                    : 'No active default stage template is configured.'],
            ]);
        }

        if (! $template->is_active) {
            throw ValidationException::withMessages([
                'stage_template_id' => ['The selected stage template is inactive.'],
            ]);
        }

        $items = $template->items->sortBy('sort_order')->values();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'stage_template_id' => ['The selected stage template must contain at least one stage.'],
            ]);
        }

        $seenStageIds = [];
        foreach ($items as $item) {
            $stage = $item->projectStage;

            if (! $stage || $stage->trashed()) {
                throw ValidationException::withMessages([
                    'stage_template_id' => ['The selected stage template references an invalid or deleted master stage.'],
                ]);
            }

            if (in_array((int) $stage->id, $seenStageIds, true)) {
                throw ValidationException::withMessages([
                    'stage_template_id' => ['The selected stage template contains duplicate stages.'],
                ]);
            }

            $seenStageIds[] = (int) $stage->id;
        }

        return $template;
    }

    /**
     * Allocate a stage template to a project and generate independent roadmap snapshot records.
     *
     * @return Collection<int, ProjectStageRoadmap>
     *
     * @throws ValidationException
     */
    public function allocateTemplate(Project $project, ?int $stageTemplateId = null): Collection
    {
        return DB::transaction(function () use ($project, $stageTemplateId) {
            $lockedProject = Project::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedProject->stage_template_id !== null || $lockedProject->stageRoadmaps()->exists()) {
                throw ValidationException::withMessages([
                    'stage_template_id' => ['A stage template or roadmap is already allocated to this project.'],
                ]);
            }

            $template = $this->resolveAndValidateTemplate($stageTemplateId);
            $orderedItems = $template->items->sortBy('sort_order')->values();

            $lockedProject->update([
                'stage_template_id' => $template->id,
                'stage_template_name' => $template->name,
            ]);

            $roadmaps = collect();
            foreach ($orderedItems as $index => $item) {
                $stage = $item->projectStage;

                $roadmaps->push(ProjectStageRoadmap::create([
                    'project_id' => $lockedProject->id,
                    'project_stage_id' => $stage->id,
                    'stage_name' => $stage->name,
                    'stage_color' => $stage->color,
                    'sort_order' => $index + 1,
                ]));
            }

            $project->refresh();

            return $roadmaps;
        });
    }

    /**
     * Determine whether a project's stage template can still be allocated or replaced.
     */
    public function canReplaceTemplate(Project $project): bool
    {
        return $project->project_stage_id === null
            && ! $project->stageHistories()->exists();
    }

    /**
     * Allocate or replace a project's stage template and roadmap snapshot before stage work starts.
     *
     * @return Collection<int, ProjectStageRoadmap>
     *
     * @throws ValidationException
     */
    public function replaceTemplate(Project $project, int $stageTemplateId): Collection
    {
        return DB::transaction(function () use ($project, $stageTemplateId) {
            $lockedProject = Project::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canReplaceTemplate($lockedProject)) {
                throw ValidationException::withMessages([
                    'stage_template_id' => ['Stage template cannot be changed once stage work has started.'],
                ]);
            }

            $template = $this->resolveAndValidateTemplate($stageTemplateId);

            if ((int) ($lockedProject->stage_template_id ?? 0) === (int) $template->id
                && $lockedProject->stageRoadmaps()->exists()
            ) {
                return $this->getProjectRoadmap($lockedProject);
            }

            $lockedProject->stageRoadmaps()->delete();

            $lockedProject->update([
                'stage_template_id' => $template->id,
                'stage_template_name' => $template->name,
            ]);

            $orderedItems = $template->items->sortBy('sort_order')->values();
            $roadmaps = collect();

            foreach ($orderedItems as $index => $item) {
                $stage = $item->projectStage;

                $roadmaps->push(ProjectStageRoadmap::create([
                    'project_id' => $lockedProject->id,
                    'project_stage_id' => $stage->id,
                    'stage_name' => $stage->name,
                    'stage_color' => $stage->color,
                    'sort_order' => $index + 1,
                ]));
            }

            $project->refresh();

            return $roadmaps;
        });
    }

    /**
     * Retrieve a project's ordered roadmap snapshot records.
     *
     * @return Collection<int, ProjectStageRoadmap>
     */
    public function getProjectRoadmap(Project $project): Collection
    {
        return $project->stageRoadmaps()
            ->with('projectStage')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Analyze a proposed stage transition against the project's allocated roadmap.
     *
     * @return array{
     *     type: string,
     *     requires_remarks: bool,
     *     bypassed_stages: array<int, string>,
     *     warning_message: ?string
     * }
     *
     * @throws ValidationException
     */
    public function analyzeTransition(Project $project, ?int $targetStageId): array
    {
        $roadmap = $project->relationLoaded('stageRoadmaps')
            ? $project->stageRoadmaps->sortBy('sort_order')->values()
            : $project->stageRoadmaps()->orderBy('sort_order')->get();

        if ($roadmap->isEmpty()) {
            return [
                'type' => 'legacy',
                'requires_remarks' => false,
                'bypassed_stages' => [],
                'warning_message' => null,
            ];
        }

        if ($targetStageId === null) {
            throw ValidationException::withMessages([
                'project_stage_id' => ['Cannot reset project stage to Not Started once a roadmap is allocated.'],
            ]);
        }

        $currentStageId = $project->project_stage_id !== null ? (int) $project->project_stage_id : null;
        if ($currentStageId !== null && $currentStageId === $targetStageId) {
            throw ValidationException::withMessages([
                'project_stage_id' => ['The project is already in the selected stage.'],
            ]);
        }

        $targetIndex = $roadmap->search(fn (ProjectStageRoadmap $item) => (int) $item->project_stage_id === $targetStageId);
        if ($targetIndex === false) {
            throw ValidationException::withMessages([
                'project_stage_id' => ['The selected stage is not part of this project\'s allocated roadmap.'],
            ]);
        }

        $currentIndex = $currentStageId !== null
            ? $roadmap->search(fn (ProjectStageRoadmap $item) => (int) $item->project_stage_id === $currentStageId)
            : false;

        if ($currentIndex === false) {
            if ($targetIndex === 0) {
                return [
                    'type' => 'initial',
                    'requires_remarks' => false,
                    'bypassed_stages' => [],
                    'warning_message' => null,
                ];
            }

            $bypassed = $roadmap->slice(0, $targetIndex)->pluck('stage_name')->values()->all();

            return [
                'type' => 'skip',
                'requires_remarks' => true,
                'bypassed_stages' => $bypassed,
                'warning_message' => 'Skipping stages: ' . implode(', ', $bypassed) . '. Remarks are required.',
            ];
        }

        if ($targetIndex === $currentIndex + 1) {
            return [
                'type' => 'forward',
                'requires_remarks' => false,
                'bypassed_stages' => [],
                'warning_message' => null,
            ];
        }

        if ($targetIndex > $currentIndex + 1) {
            $bypassed = $roadmap->slice($currentIndex + 1, $targetIndex - $currentIndex - 1)
                ->pluck('stage_name')
                ->values()
                ->all();

            return [
                'type' => 'skip',
                'requires_remarks' => true,
                'bypassed_stages' => $bypassed,
                'warning_message' => 'Skipping stages: ' . implode(', ', $bypassed) . '. Remarks are required.',
            ];
        }

        return [
            'type' => 'backward',
            'requires_remarks' => true,
            'bypassed_stages' => [],
            'warning_message' => 'Moving backward to an earlier stage in the roadmap. Remarks are required.',
        ];
    }

    /**
     * Validate a stage transition and remarks requirement against the project's roadmap.
     *
     * @throws ValidationException
     */
    public function validateTransition(Project $project, ?int $targetStageId, ?string $remarks): array
    {
        $analysis = $this->analyzeTransition($project, $targetStageId);

        if ($analysis['requires_remarks'] && blank($remarks)) {
            throw ValidationException::withMessages([
                'remarks' => ['Remarks are required when skipping stages or moving backward.'],
            ]);
        }

        return $analysis;
    }

    /**
     * Calculate dynamic roadmap progress and summary for a project without mutating stored records.
     *
     * @return array{
     *     has_roadmap: bool,
     *     summary: array{
     *         has_roadmap: bool,
     *         template_name: ?string,
     *         total_stages: int,
     *         completed_count: int,
     *         skipped_count: int,
     *         current_count: int,
     *         upcoming_count: int,
     *         current_stage_name: string,
     *         completion_percentage: float|int,
     *     },
     *     stages: array<int, array{
     *         roadmap_id: int,
     *         project_stage_id: int,
     *         stage_name: string,
     *         stage_color: ?string,
     *         sort_order: int,
     *         status: string,
     *         latest_entry_at: ?string,
     *         is_current: bool,
     *     }>
     * }
     */
    public function getRoadmapProgress(Project $project): array
    {
        $project->loadMissing([
            'projectStatus:id,name,type,is_completed',
            'projectStage:id,name,color',
        ]);

        $roadmap = $project->relationLoaded('stageRoadmaps')
            ? $project->stageRoadmaps->sortBy('sort_order')->values()
            : $project->stageRoadmaps()->orderBy('sort_order')->get();

        $templateName = $project->stage_template_name ?? $project->stageTemplate?->name;

        if ($roadmap->isEmpty()) {
            return [
                'has_roadmap' => false,
                'summary' => [
                    'has_roadmap' => false,
                    'template_name' => $templateName,
                    'total_stages' => 0,
                    'completed_count' => 0,
                    'skipped_count' => 0,
                    'current_count' => 0,
                    'upcoming_count' => 0,
                    'current_stage_name' => $project->projectStage?->name ?? 'Not Started',
                    'completion_percentage' => 0,
                ],
                'stages' => [],
            ];
        }

        $latestEntriesByStageId = ProjectStageHistory::query()
            ->where('project_id', $project->id)
            ->whereNotNull('stage_id')
            ->selectRaw('stage_id, MAX(added_at) as latest_added_at')
            ->groupBy('stage_id')
            ->pluck('latest_added_at', 'stage_id');

        $currentStageId = $project->project_stage_id !== null ? (int) $project->project_stage_id : null;
        $currentIndex = $currentStageId !== null
            ? $roadmap->search(fn (ProjectStageRoadmap $item) => (int) $item->project_stage_id === $currentStageId)
            : false;

        $isProjectCompleted = (bool) ($project->projectStatus?->is_completed ?? false)
            || $project->projectStatus?->type === ProjectStatus::TYPE_COMPLETED;

        $lastIndex = $roadmap->count() - 1;
        $timezone = (string) config('constants.timezone', config('app.timezone'));

        $counts = [
            'completed' => 0,
            'skipped' => 0,
            'current' => 0,
            'upcoming' => 0,
        ];

        $stages = [];
        foreach ($roadmap as $index => $item) {
            $stageId = (int) $item->project_stage_id;
            $rawLatestEntry = $latestEntriesByStageId->get($stageId);
            $wasEntered = $rawLatestEntry !== null;

            $latestEntryAt = null;
            if ($rawLatestEntry !== null) {
                try {
                    $latestEntryAt = Carbon::parse($rawLatestEntry, 'UTC')
                        ->timezone($timezone)
                        ->toDateTimeString();
                } catch (\Throwable) {
                    $latestEntryAt = (string) $rawLatestEntry;
                }
            }

            $isCurrentFlag = $currentIndex !== false && $index === $currentIndex;

            if ($currentIndex === false) {
                $status = 'upcoming';
            } elseif ($isCurrentFlag) {
                $status = ($index === $lastIndex && $isProjectCompleted) ? 'completed' : 'current';
            } elseif ($index < $currentIndex) {
                $status = $wasEntered ? 'completed' : 'skipped';
            } else {
                $status = 'upcoming';
            }

            $counts[$status]++;

            $stages[] = [
                'roadmap_id' => (int) $item->id,
                'project_stage_id' => $stageId,
                'stage_name' => $item->stage_name,
                'stage_color' => $item->stage_color,
                'sort_order' => (int) $item->sort_order,
                'status' => $status,
                'latest_entry_at' => $latestEntryAt,
                'is_current' => $isCurrentFlag && $status === 'current',
            ];
        }

        $totalStages = count($stages);
        $nonSkippedCount = $totalStages - $counts['skipped'];
        $completionPercentage = $nonSkippedCount > 0
            ? round(($counts['completed'] / $nonSkippedCount) * 100, 2)
            : 0;

        $currentStageName = $currentIndex !== false
            ? $roadmap->get($currentIndex)->stage_name
            : 'Not Started';

        return [
            'has_roadmap' => true,
            'summary' => [
                'has_roadmap' => true,
                'template_name' => $templateName,
                'total_stages' => $totalStages,
                'completed_count' => $counts['completed'],
                'skipped_count' => $counts['skipped'],
                'current_count' => $counts['current'],
                'upcoming_count' => $counts['upcoming'],
                'current_stage_name' => $currentStageName,
                'completion_percentage' => $completionPercentage,
            ],
            'stages' => $stages,
        ];
    }
}
