<?php

namespace App\Traits;

use App\Models\DataSyncEntityMapping;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Providers\AppServiceProvider;
use App\Services\ProjectPaymentServices;
use App\Services\ProjectServices;
use App\Services\ProjectSetupCompletionService;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Support\Carbon;

trait ProjectHeaderTrait
{
    protected function getProjectHeaderData(Project $project): array
    {
        $project->loadMissing(['customer', 'projectStatus', 'projectStage', 'salesPerson', 'addedBy', 'parentProject', 'serviceTypes', 'stageRoadmaps']);

        $timelines = $this->projectServices->getTimelines($project);
        $paymentSummary = $this->projectPaymentService->getPaymentSummary($project);

        $projectPaymentColor = $paymentSummary['color'] ?? '#EF4444';

        $paymentCoverageText = match (true) {
            !empty($paymentSummary['coverage_start_date']) && !empty($paymentSummary['coverage_end_date']) =>
            'Coverage: ' . AppServiceProvider::formatAppDate($paymentSummary['coverage_start_date']) . ' - ' . AppServiceProvider::formatAppDate($paymentSummary['coverage_end_date']),

            !empty($paymentSummary['coverage_end_date']) =>
            'Coverage ends ' . AppServiceProvider::formatAppDate($paymentSummary['coverage_end_date']),

            default => $paymentSummary['description'] ?? 'No payment recorded yet.',
        };

        $paymentMetaText = $paymentSummary['amount'] !== null
            ? number_format((float) $paymentSummary['amount'], 2)
            : (!empty($paymentSummary['paid_date'])
                ? 'Paid on ' . AppServiceProvider::formatAppDate($paymentSummary['paid_date'])
                : null);

        $statusChangeMinDate = $this->projectServices->getLatestProjectStatusChangeDate($project);
        $stageChangeMinDate = $this->projectServices->getLatestProjectStageChangeDate($project);

        $selectedStatusId = $project->status_id;
        $selectedStageId = $project->project_stage_id;

        $roadmapItems = $project->stageRoadmaps->sortBy('sort_order')->values();
        $hasStageRoadmap = $roadmapItems->isNotEmpty();
        $hasAssignedStageTemplate = $project->stage_template_id !== null || $hasStageRoadmap;

        if ($hasStageRoadmap) {
            $roadmapService = app(ProjectStageRoadmapService::class);
            $currentRoadmapItem = $selectedStageId !== null
                ? $roadmapItems->firstWhere('project_stage_id', (int) $selectedStageId)
                : null;

            $currentStageName = $selectedStageId === null
                ? 'Not Started'
                : ($currentRoadmapItem?->stage_name ?? $project->projectStage?->name ?? 'Not Started');
            $currentStageColor = $selectedStageId === null
                ? '#9CA3AF'
                : ($currentRoadmapItem?->stage_color ?: ($project->projectStage?->color ?: '#9CA3AF'));

            $projectStages = $roadmapItems
                ->reject(fn ($item) => $selectedStageId !== null && (int) $item->project_stage_id === (int) $selectedStageId)
                ->map(function ($item) use ($project, $roadmapService) {
                    $transition = $roadmapService->analyzeTransition($project, (int) $item->project_stage_id);

                    return (object) [
                        'id' => $item->project_stage_id,
                        'name' => $item->stage_name,
                        'color' => $item->stage_color ?: '#9CA3AF',
                        'sort_order' => $item->sort_order,
                        'requires_remarks' => $transition['requires_remarks'],
                        'warning_message' => $transition['warning_message'],
                    ];
                })
                ->values();
        } else {
            $currentStageName = $project->projectStage?->name ?? 'Not Started';
            $currentStageColor = $project->projectStage?->color ?: '#9CA3AF';
            $projectStages = collect();
        }

        $projectCreatorName = $project->addedBy?->name;
        if ($project->added_by === null) {
            $projectCreatorName = DataSyncEntityMapping::query()
                ->leftJoin('api_clients', 'api_clients.id', '=', 'data_sync_entity_mappings.api_client_id')
                ->where('data_sync_entity_mappings.local_id', $project->id)
                ->where('data_sync_entity_mappings.entity_type', DataSyncEntityMapping::ENTITY_TYPE_PROJECT)
                ->value('api_clients.name');
        }

        return [
            'projectCreatorName' => $projectCreatorName,
            'priority' => config('project_constants.project_priorities')[$project->priority] ?? null,
            'projectTimeline' => $timelines['projectTimeline'],
            'customerTimeline' => $timelines['customerTimeline'],
            'setupCompletion' => app(ProjectSetupCompletionService::class)->calculate($project),
            'paymentSummary' => $paymentSummary,
            'projectPaymentColor' => $projectPaymentColor,
            'paymentCoverageText' => $paymentCoverageText,
            'paymentMetaText' => $paymentMetaText,
            'projectStatuses' => ProjectStatus::forForm($selectedStatusId, ['order_by' => 'sort_order'])->get(),
            'projectStages' => $projectStages,
            'hasStageRoadmap' => $hasStageRoadmap,
            'hasAssignedStageTemplate' => $hasAssignedStageTemplate,
            'currentStageName' => $currentStageName,
            'currentStageColor' => $currentStageColor,
            'statusChangeMinDate' => $statusChangeMinDate?->toDateString(),
            'statusChangeMinDateLabel' => $statusChangeMinDate ? AppServiceProvider::formatAppDate($statusChangeMinDate) : null,
            'stageChangeMinDate' => $stageChangeMinDate?->toDateString(),
            'stageChangeMinDateLabel' => $stageChangeMinDate ? AppServiceProvider::formatAppDate($stageChangeMinDate) : null,
        ];
    }

    protected function renderProjectHeader(Project $project): string
    {
        return view('projects.partials.header', array_merge([
            'project' => $project,
        ], $this->getProjectHeaderData($project)))->render();
    }
}
