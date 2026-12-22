<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectStageRoadmap;
use App\Models\StageTemplate;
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
}
