<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Notifications\CustomerPortal\CustomerPortalNotification;
use Illuminate\Support\Facades\Log;

class ProjectNotificationService
{
    public function __construct(
        private readonly CustomerNotificationService $customerNotificationService,
    ) {}

    /**
     * Evaluate a project update transition and dispatch at most one notification
     * according to combined-update precedence rules.
     *
     * @param  array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool, status_id: ?int}  $before
     * @param  array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool, status_id: ?int}  $after
     */
    public function notifyForTransition(
        Project $project,
        array $before,
        array $after,
        ?int $publicationEventId = null,
        ?int $statusHistoryId = null,
    ): bool {
        $wasAccessible = $this->isStateAccessible($before);
        $isAccessible = $this->isStateAccessible($after);

        if (! $isAccessible) {
            return false;
        }

        $ownershipChanged = (int) ($before['customer_id'] ?? 0) !== (int) ($after['customer_id'] ?? 0);
        $expectedCustomerId = (int) $after['customer_id'];

        if (! $wasAccessible || $ownershipChanged) {
            $eventSuffix = $publicationEventId
                ? "activity:{$publicationEventId}"
                : $this->buildFallbackPublicationSuffix($project, $before, $after);

            return $this->notifyProjectPublished($project, $eventSuffix, $expectedCustomerId);
        }

        $previousStatusId = $before['status_id'] ?? null;
        $newStatusId = $after['status_id'] ?? null;

        if ($previousStatusId !== null && $newStatusId !== null && (int) $previousStatusId !== (int) $newStatusId) {
            $previousStatus = ProjectStatus::withTrashed()->find($previousStatusId);
            $newStatus = ProjectStatus::withTrashed()->find($newStatusId);

            if ($previousStatus && $newStatus) {
                return $this->notifyProjectStatusChanged($project, $previousStatus, $newStatus, $statusHistoryId, $expectedCustomerId);
            }
        }

        return false;
    }

    public function notifyProjectPublished(
        Project $project,
        ?string $eventSuffix = 'created',
        ?int $expectedCustomerId = null,
    ): bool {
        try {
            $freshProject = $this->loadAccessibleProject($project->getKey());
            if (! $freshProject || ! $freshProject->customer instanceof Customer) {
                return false;
            }

            if ($expectedCustomerId !== null && (int) $freshProject->customer_id !== (int) $expectedCustomerId) {
                return false;
            }

            if (! $this->customerNotificationService->isCustomerEligible($freshProject->customer)) {
                return false;
            }

            $resolvedCustomerId = (int) $freshProject->customer_id;

            $dedupeKey = $eventSuffix !== null && $eventSuffix !== ''
                ? "project:{$freshProject->getKey()}:published:{$eventSuffix}"
                : null;

            $freshProject->customer->notify(new CustomerPortalNotification(
                customerId: $resolvedCustomerId,
                type: CustomerNotification::TYPE_PROJECT_PUBLISHED,
                title: 'New project available',
                message: "Your project {$freshProject->name} is now available in the Customer Portal.",
                referenceType: Project::class,
                referenceId: (int) $freshProject->getKey(),
                actionUrl: route('customer.projects.show', $freshProject, false),
                data: [
                    'project_id' => (int) $freshProject->getKey(),
                    'project_name' => (string) $freshProject->name,
                    'project_code' => (string) ($freshProject->project_code ?? ''),
                ],
                dedupeKey: $dedupeKey,
            ));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Customer portal project notification dispatch failed.', [
                'project_id' => (int) $project->getKey(),
                'type' => CustomerNotification::TYPE_PROJECT_PUBLISHED,
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }

    public function notifyProjectStatusChanged(
        Project $project,
        ProjectStatus $previousStatus,
        ProjectStatus $newStatus,
        ?int $statusHistoryId = null,
        ?int $expectedCustomerId = null,
    ): bool {
        if ((int) $previousStatus->getKey() === (int) $newStatus->getKey()) {
            return false;
        }

        try {
            $freshProject = $this->loadAccessibleProject($project->getKey());
            if (! $freshProject || ! $freshProject->customer instanceof Customer) {
                return false;
            }

            if ($expectedCustomerId !== null && (int) $freshProject->customer_id !== (int) $expectedCustomerId) {
                return false;
            }

            if (! $this->customerNotificationService->isCustomerEligible($freshProject->customer)) {
                return false;
            }

            $resolvedCustomerId = (int) $freshProject->customer_id;

            [$title, $message] = $this->formatStatusChangedContent($freshProject, $previousStatus, $newStatus);

            $freshProject->customer->notify(new CustomerPortalNotification(
                customerId: $resolvedCustomerId,
                type: CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
                title: $title,
                message: $message,
                referenceType: Project::class,
                referenceId: (int) $freshProject->getKey(),
                actionUrl: route('customer.projects.show', $freshProject, false),
                data: [
                    'project_id' => (int) $freshProject->getKey(),
                    'project_name' => (string) $freshProject->name,
                    'project_code' => (string) ($freshProject->project_code ?? ''),
                    'previous_status_id' => (int) $previousStatus->getKey(),
                    'previous_status_name' => (string) $previousStatus->name,
                    'new_status_id' => (int) $newStatus->getKey(),
                    'new_status_name' => (string) $newStatus->name,
                ],
                dedupeKey: $statusHistoryId ? "project:{$freshProject->getKey()}:status-change:{$statusHistoryId}" : null,
            ));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Customer portal project notification dispatch failed.', [
                'project_id' => (int) $project->getKey(),
                'type' => CustomerNotification::TYPE_PROJECT_STATUS_CHANGED,
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }

    public function notifyProjectStageChanged(
        Project $project,
        ?int $previousStageId,
        ?int $newStageId,
        string $previousStageName,
        string $newStageName,
        ?int $stageHistoryId = null,
        ?int $expectedCustomerId = null,
    ): bool {
        if ($previousStageId === $newStageId) {
            return false;
        }

        try {
            $freshProject = $this->loadAccessibleProject($project->getKey());
            if (! $freshProject || ! $freshProject->customer instanceof Customer) {
                return false;
            }

            if ($expectedCustomerId !== null && (int) $freshProject->customer_id !== (int) $expectedCustomerId) {
                return false;
            }

            if (! $this->customerNotificationService->isCustomerEligible($freshProject->customer)) {
                return false;
            }

            $resolvedCustomerId = (int) $freshProject->customer_id;

            $freshProject->customer->notify(new CustomerPortalNotification(
                customerId: $resolvedCustomerId,
                type: CustomerNotification::TYPE_PROJECT_STAGE_CHANGED,
                title: 'Project stage updated',
                message: "The stage of your project {$freshProject->name} has changed from {$previousStageName} to {$newStageName}.",
                referenceType: Project::class,
                referenceId: (int) $freshProject->getKey(),
                actionUrl: route('customer.projects.show', $freshProject, false),
                data: [
                    'project_id' => (int) $freshProject->getKey(),
                    'project_name' => (string) $freshProject->name,
                    'project_code' => (string) ($freshProject->project_code ?? ''),
                    'previous_stage_id' => $previousStageId,
                    'previous_stage_name' => $previousStageName,
                    'new_stage_id' => $newStageId,
                    'new_stage_name' => $newStageName,
                ],
                dedupeKey: $stageHistoryId ? "project:{$freshProject->getKey()}:stage-change:{$stageHistoryId}" : null,
            ));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Customer portal project notification dispatch failed.', [
                'project_id' => (int) $project->getKey(),
                'type' => CustomerNotification::TYPE_PROJECT_STAGE_CHANGED,
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }

    /**
     * @param  array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool}  $state
     */
    private function isStateAccessible(array $state): bool
    {
        return ! (bool) ($state['is_system'] ?? false)
            && (bool) ($state['is_active'] ?? false)
            && (bool) ($state['is_public'] ?? false)
            && ! empty($state['customer_id']);
    }

    private function loadAccessibleProject(int $projectId): ?Project
    {
        return Project::query()
            ->with(['customer'])
            ->whereKey($projectId)
            ->whereNotNull('customer_id')
            ->where('is_system', false)
            ->where('is_active', true)
            ->where('is_public', true)
            ->first();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function formatStatusChangedContent(
        Project $project,
        ProjectStatus $previousStatus,
        ProjectStatus $newStatus,
    ): array {
        $isCompleted = (bool) $newStatus->is_completed || $newStatus->type === ProjectStatus::TYPE_COMPLETED;
        $wasCompletedOrArchived = (bool) $previousStatus->is_completed
            || in_array($previousStatus->type, [ProjectStatus::TYPE_COMPLETED, ProjectStatus::TYPE_ARCHIVED], true);

        if ($isCompleted) {
            return [
                'Project completed',
                "Your project {$project->name} has been marked as completed.",
            ];
        }

        if ($wasCompletedOrArchived && in_array($newStatus->type, [ProjectStatus::TYPE_OPEN, ProjectStatus::TYPE_IN_PROGRESS], true)) {
            return [
                'Project reopened',
                "Your project {$project->name} has been reopened.",
            ];
        }

        return [
            'Project status updated',
            "The status of your project {$project->name} has changed from {$previousStatus->name} to {$newStatus->name}.",
        ];
    }

    /**
     * Deterministic fallback deduplication suffix when activity_log ID is unavailable.
     *
     * @param  array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool, status_id: ?int}  $before
     * @param  array{customer_id: ?int, is_public: bool, is_active: bool, is_system: bool, status_id: ?int}  $after
     */
    private function buildFallbackPublicationSuffix(Project $project, array $before, array $after): string
    {
        $signature = implode('|', [
            (string) ($after['customer_id'] ?? 0),
            $before['is_public'] ? '1' : '0',
            $after['is_public'] ? '1' : '0',
            $before['is_active'] ? '1' : '0',
            $after['is_active'] ? '1' : '0',
            (string) ($project->updated_at?->getTimestamp() ?? 0),
        ]);

        return 'state:' . substr(sha1($signature), 0, 24);
    }
}
