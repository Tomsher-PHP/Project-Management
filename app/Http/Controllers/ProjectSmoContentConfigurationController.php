<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSmoContentConfigurationRequest;
use App\Models\Project;
use App\Models\ProjectSmoContentConfiguration;
use App\Models\SmoPlatform;
use App\Models\SmoContentType;
use App\Services\ProjectSmoViewService;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;

class ProjectSmoContentConfigurationController extends Controller
{
    public function store(ProjectSmoContentConfigurationRequest $request, Project $project, ProjectSmoViewService $view, ProjectSmoCalendarService $calendar): JsonResponse
    {
        $count = DB::transaction(function () use ($request, $project, $calendar) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $this->ensureEnabled($project);

            [$timeline] = $calendar->requireActiveTimeline($project);
            $history = app(ProjectSmoHistoryService::class);
            $count = 0;

            foreach ($request->normalizedConfigurations() as $row) {
                $this->ensureActiveMasters($row);
                $this->ensureUnique($project, $row);
                $configuration = $project->smoContentConfigurations()->create([...$row, 'is_active' => true]);
                $count += $calendar->syncConfiguration($project, $configuration);
                $history->requirement($project,(int)$timeline->id,'configuration',$configuration->id,'configuration_created',
                    null,$history->snapshot($configuration),$request->input('change_reason'),$request->user());
            }
            return $count;
        });

        return response()->json(['message' => 'Content configurations saved. '.$count.' posting allocations created.', 'html' => $view->render($project)], 201);
    }

    public function update(ProjectSmoContentConfigurationRequest $request, Project $project, ProjectSmoContentConfiguration $configuration, ProjectSmoViewService $view, ProjectSmoCalendarService $calendar): JsonResponse
    {
        $count = DB::transaction(function () use ($request, $project, $configuration, $calendar) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            $configuration = $project->smoContentConfigurations()->lockForUpdate()->findOrFail($configuration->id);
            $row = $request->normalizedConfigurations()[0];

            // Platform ownership is immutable. The content type may change because
            // posts now store their own allocated and actual type snapshots.
            if ($row['smo_platform_id'] !== (int) $configuration->smo_platform_id) {
                throw ValidationException::withMessages(['configurations' => 'The platform cannot be changed. Add a new configuration instead.']);
            }

            if (!$row['is_active'] && $row['smo_content_type_id'] !== (int) $configuration->smo_content_type_id) {
                throw ValidationException::withMessages(['configurations' => 'To change the content type, keep the configuration active. Deactivation should retain its current type.']);
            }

            $this->ensureUnique($project, $row, $configuration->id);
            if ($row['is_active']) {
                $this->ensureEnabled($project);
                $this->ensureActiveMasters($row);
            }
            $history = app(ProjectSmoHistoryService::class);
            $before = $history->snapshot($configuration);
            $configuration->update($row);
            $count = $calendar->syncConfiguration($project, $configuration);
            $after = $history->snapshot($configuration);

            if ($before !== $after) {
                $history->requirement($project,$calendar->activeTimeline($project)?->id,'configuration',$configuration->id,
                    'configuration_updated',$before,$after,$request->input('change_reason'),$request->user());
            }
            return $count;
        });

        return response()->json(['message' => 'Content configuration updated. '.$count.' new allocations created.', 'html' => $view->render($project)]);
    }

    public function destroy(
        Request $request,
        Project $project,
        ProjectSmoContentConfiguration $configuration,
        ProjectSmoViewService $view,
        ProjectSmoCalendarService $calendar,
        ProjectSmoHistoryService $history
    ): JsonResponse {

        $data = $request->validate([
            'change_reason' => ['required', 'string', 'max:2000'],
        ]);

        $message = DB::transaction(function () use (
            $request,
            $project,
            $configuration,
            $calendar,
            $history,
            $data
        ) {

            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($project->id);

            abort_unless(
                $calendar->canManageConfiguration(
                    $request->user(),
                    $project
                ),
                403
            );

            $configuration = $project->smoContentConfigurations()
                ->lockForUpdate()
                ->findOrFail($configuration->id);

            $configurationId = $configuration->id;

            $timeline = $calendar->activeTimeline($project);

            $before = $history->snapshot($configuration);

            // Stop future allocations for this configuration.
            $configuration->update([
                'is_active' => false,
            ]);

            // Remove only eligible, unused future allocations.
            $calendar->syncConfiguration(
                $project,
                $configuration
            );

            // Preserve the configuration if any posts remain.
            if ($configuration->posts()->exists()) {

                $history->requirement(
                    $project,
                    $timeline?->id,
                    'configuration',
                    $configurationId,
                    'configuration_deactivated',
                    $before,
                    $history->snapshot($configuration),
                    $data['change_reason'],
                    $request->user()
                );

                return 'Configuration deactivated successfully. Existing posts and historical allocations were preserved.';
            }

            // Safe to delete when no associated posts remain.
            $configuration->delete();

            $history->requirement(
                $project,
                $timeline?->id,
                'configuration',
                $configurationId,
                'configuration_deleted',
                $before,
                null,
                $data['change_reason'],
                $request->user()
            );

            return 'Content configuration deleted successfully.';
        });

        return response()->json([
            'message' => $message,
            'html' => $view->render($project),
        ]);
    }

    private function ensureEnabled(Project $project): void
    {
        if (!$project->smoSetting()->where('is_enabled', true)->exists()) {
            throw ValidationException::withMessages(
                ['configurations' => 'Enable SMO Management in Settings first.']
            );
        }
    }

    private function ensureActiveMasters(array $row): void
    {
        if (!SmoPlatform::query()->whereKey($row['smo_platform_id'])->where('is_active', true)->exists()
            || !SmoContentType::query()->whereKey($row['smo_content_type_id'])
                ->where('is_active', true)
                ->exists()) {
            throw ValidationException::withMessages(
                ['configurations' => 'Select active SMO platforms and content types. Inactive master configurations can be deactivated.']
            );
        }
    }

    private function ensureUnique(Project $project, array $row, ?int $exceptId = null): void
    {
        if ($project->smoContentConfigurations()
            ->where('smo_platform_id', $row['smo_platform_id'])
            ->where('smo_content_type_id', $row['smo_content_type_id'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists()) {
            throw ValidationException::withMessages(
                ['configurations' => 'A configuration for this content type and platform already exists. Edit or reactivate the existing configuration.']
            );
        }
    }
}
