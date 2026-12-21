<?php

namespace App\Services;

use App\Models\Appraisal;
use App\Models\BreakWorkRequest;
use App\Models\Customer;
use App\Models\HandoffRequest;
use App\Models\LeaveNotificationSetting;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectSprint;
use App\Models\Shift;
use App\Models\Task;
use App\Models\TaskExtendTimeRequest;
use App\Models\TaskTimeLogChangeRequest;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\UserNotificationSetting;
use App\Notifications\LeaveExternalRecipientNotification;
use App\Notifications\TaskAssignedNotification;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class NotificationService
{
    private static array $handledTaskAssignmentNotifications = [];

    private const MILESTONE_TIMELINE_FIELDS = [
        'owner_id' => 'Owner',
        'estimated_time_seconds' => 'Estimated Time',
        'start_date' => 'Start Date',
        'end_date' => 'End Date',
    ];

    private const SPRINT_TIMELINE_FIELDS = [
        'estimated_time_seconds' => 'Estimated Time',
        'start_date' => 'Start Date',
        'end_date' => 'End Date',
    ];

    private function getNotificationChannels(int $userId, ?string $notificationType): array
    {
        if (blank($notificationType)) {
            return [];
        }

        $setting = UserNotificationSetting::query()
            ->where('user_id', $userId)
            ->where('action', $notificationType)
            ->whereHas('user', function (Builder $query) {
                $query->active();
            })
            ->first();

        if (! $setting) {
            $userIsActive = User::where('id', $userId)->active()->exists();

            if (! $userIsActive) {
                return [];
            }

            $configSetting = config("notification_settings.{$notificationType}");

            if ($configSetting) {
                $channels = [];
                if (! empty($configSetting['email'])) {
                    $channels[] = 'mail';
                }
                if (! empty($configSetting['in_app'])) {
                    $channels[] = 'database';
                    $channels[] = 'broadcast';
                }

                return $channels;
            }

            return [];
        }

        $channels = [];

        if ($setting->mail) {
            $channels[] = 'mail';
        }

        if ($setting->in_app) {
            $channels[] = 'database';
            $channels[] = 'broadcast';
        }

        return $channels;
    }

    // Single user
    public function send(int $userId, string $title, string $message, ?string $url = null, ?string $notificationType = null, ?int $actorUserId = null, ?int $projectId = null, array $emailDetails = [], array $emailSubjectContext = []): void
    {
        $user = User::find($userId);

        if (! $user) {
            return;
        }

        $channels = $this->getNotificationChannels($user->id, $notificationType);

        if ($channels === []) {
            return;
        }

        $emailSubjectContext['notification_setting_key'] = $notificationType;

        $user->notify(new TaskAssignedNotification(
            $title,
            $message,
            $url,
            $channels,
            $actorUserId,
            $projectId,
            $this->buildEmailDetails($emailDetails, $actorUserId, $projectId),
            $emailSubjectContext
        ));
    }

    // Multiple users
    public function sendToMany(
        array $userIds,
        string $title,
        string $message,
        ?string $url = null,
        ?string $notificationType = null,
        ?int $actorUserId = null,
        ?int $projectId = null,
        array $emailDetails = [],
        array $emailSubjectContext = []
    ): void {
        $isLeaveNotification =
            $notificationType === UserNotificationSetting::LEAVE_REQUEST;

        $requestedUserIdLookup = array_fill_keys(
            collect($userIds)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all(),
            true
        );

        $configuredUserIds = [];
        $externalEmails = [];

        /*
        * Load additional recipients only for leave notifications.
        */
        if ($isLeaveNotification) {
            $setting = LeaveNotificationSetting::query()->first();

            if ($setting && $setting->is_enabled) {
                $configuredUserIds = collect($setting->user_ids ?? [])
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $externalEmails = collect($setting->external_emails ?? [])
                    ->map(fn ($email) => strtolower(trim($email)))
                    ->filter(fn ($email) => filter_var(
                        $email,
                        FILTER_VALIDATE_EMAIL
                    ))
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        /*
        * Combine normal recipients with configured PMS recipients.
        */
        $allUserIds = collect($userIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->merge($configuredUserIds)
            ->unique()
            ->values()
            ->all();

        $configuredUserIdLookup = array_fill_keys(
            $configuredUserIds,
            true
        );

        $mailRecipientEmails = [];

        /*
        * Notify PMS users.
        *
        * Configured PMS recipients receive both database and
        * email notifications. Other recipients retain their
        * existing notification channel preferences.
        */
        User::whereIn('id', $allUserIds)
            ->chunk(50, function ($users) use (
                $title,
                $message,
                $url,
                $notificationType,
                $actorUserId,
                $projectId,
                $emailDetails,
                $emailSubjectContext,
                $configuredUserIdLookup,
                $requestedUserIdLookup,
                $isLeaveNotification,
                &$mailRecipientEmails
            ) {
                foreach ($users as $user) {
                    $isConfiguredRecipient = isset(
                        $configuredUserIdLookup[(int) $user->id]
                    );

                    if ($isConfiguredRecipient) {
                        $channels = ['database', 'mail'];
                    } else {
                        $channels = $this->getNotificationChannels(
                            $user->id,
                            $notificationType
                        );
                    }

                    if ($channels === []) {
                        continue;
                    }

                    if (
                        in_array('mail', $channels, true) &&
                        filled($user->email)
                    ) {
                        $mailRecipientEmails[] = strtolower(
                            trim($user->email)
                        );
                    }

                    $recipientEmailSubjectContext = $emailSubjectContext;
                    $recipientEmailSubjectContext['notification_setting_key'] = $notificationType;

                    if ($isLeaveNotification
                        && ! isset($requestedUserIdLookup[(int) $user->id])) {
                        $recipientEmailSubjectContext['recipient_action_required'] = false;
                    }

                    $user->notify(new TaskAssignedNotification(
                        $title,
                        $message,
                        $url,
                        $channels,
                        $actorUserId,
                        $projectId,
                        $this->buildEmailDetails(
                            $emailDetails,
                            $actorUserId,
                            $projectId
                        ),
                        $recipientEmailSubjectContext
                    ));
                }
            });

        /*
        * Send leave emails to external addresses.
        *
        * Do not send a second email to an address that has
        * already received the email through a PMS user account.
        */
        if ($isLeaveNotification && $externalEmails !== []) {
            $externalEmails = array_values(array_diff(
                $externalEmails,
                array_unique($mailRecipientEmails)
            ));

            foreach ($externalEmails as $email) {
                Notification::route(
                    'mail',
                    $email
                )->notify(new LeaveExternalRecipientNotification(
                    $title,
                    $message,
                    $url,
                    $this->buildEmailDetails(
                        $emailDetails,
                        $actorUserId,
                        $projectId
                    ),
                    array_merge($emailSubjectContext, [
                        'recipient_action_required' => false,
                    ]),
                    $notificationType,
                ));
            }
        }
    }

    public function notifyAppraisalAssigned(Appraisal $appraisal, User $actor, int $assigneeId): void
    {
        $assignee = User::query()->find($assigneeId);

        if (! $assignee) {
            return;
        }

        $monthYear = Carbon::create($appraisal->year, $appraisal->month, 1)->translatedFormat('F Y');
        $message = "A new appraisal has been assigned for {$monthYear}.";
        $url = route('appraisal.show', $appraisal);
        $projectId = null;

        $this->send(
            (int) $assignee->id,
            'New Appraisal Assigned',
            $message,
            $url,
            UserNotificationSetting::APPRAISAL_ASSIGNED,
            (int) $actor->id,
            $projectId,
            [
                'Month' => $monthYear,
            ],
            [
                'type' => 'appraisal_assigned',
                'actor_id' => (int) $actor->id,
                'actor_name' => $actor->name ?? 'A team member',
                'assignee_id' => (int) $assignee->id,
                'assignee_name' => $assignee->name ?? 'Unassigned',
            ]
        );
    }

    public function notifyAppraisalSubmitted(Appraisal $appraisal, User $actor, int $reviewerId): void
    {
        $reviewer = User::query()->find($reviewerId);

        if (! $reviewer) {
            return;
        }

        $monthYear = Carbon::create($appraisal->year, $appraisal->month, 1)->translatedFormat('F Y');
        $assigneeName = $appraisal->user?->name ?? 'The assignee';
        $message = "{$assigneeName}'s appraisal for {$monthYear} has been submitted and is ready for your review.";
        $url = route('appraisal.show', $appraisal);
        $projectId = null;

        $this->send(
            (int) $reviewer->id,
            'Appraisal Ready for Review',
            $message,
            $url,
            UserNotificationSetting::APPRAISAL_SUBMITTED,
            (int) $actor->id,
            $projectId,
            [
                'Month' => $monthYear,
            ],
            [
                'type' => 'appraisal_submitted',
                'actor_id' => (int) $actor->id,
                'actor_name' => $actor->name ?? 'A team member',
                'assignee_id' => (int) ($appraisal->user_id ?? 0),
                'assignee_name' => $assigneeName,
            ]
        );
    }

    // Team Member Added: Notify users when they are added to a team
    public function notifyTeamMemberAdded(int|array $userIds, Team $team, ?string $roleName = null): void
    {
        $userIds = $this->normalizeUserIds($userIds);

        if ($userIds === []) {
            return;
        }

        $message = $roleName
            ? "You have been added to team '{$team->name}' as '{$roleName}'."
            : "You have been added to team '{$team->name}'.";

        $this->dispatchTeamNotification(
            $userIds,
            'Team Assigned',
            $message,
            'team_assigned',
        );
    }

    // Team Member Removed: Notify users when they are removed from a team
    public function notifyTeamMemberRemoved(int|array $userIds, Team $team, ?string $roleName = null): void
    {
        $userIds = $this->normalizeUserIds($userIds);

        if ($userIds === []) {
            return;
        }

        $message = $roleName
            ? "You have been removed from team '{$team->name}' where your role was '{$roleName}'."
            : "You have been removed from team '{$team->name}'.";

        $this->dispatchTeamNotification(
            $userIds,
            'Team Removed',
            $message,
            'team_removed',
        );
    }

    // Project Member Added: Notify users when they are added to a project
    public function notifyProjectMemberAdded(int $userId, Project $project, ?string $roleName = null): void
    {
        $this->dispatchProjectAssignmentNotification(
            'Project Assigned',
            $userId,
            $project,
            'project_assigned',
            fn (User $recipient, User $targetUser, ?User $actor) => (int) $recipient->id === (int) $targetUser->id
                ? "{$this->actorName($actor)} assigned you to project '{$project->name}'."
                : "{$this->actorName($actor)} added {$targetUser->name} to project '{$project->name}'."
        );
    }

    // Project Member Removed: Notify users when they are removed from a project
    public function notifyProjectMemberRemoved(int $userId, Project $project, ?string $roleName = null): void
    {
        $this->dispatchProjectAssignmentNotification(
            'Project Unassigned',
            $userId,
            $project,
            'project_unassigned',
            fn (User $recipient, User $targetUser, ?User $actor) => (int) $recipient->id === (int) $targetUser->id
                ? "{$this->actorName($actor)} removed you from project '{$project->name}'."
                : "{$this->actorName($actor)} removed {$targetUser->name} from project '{$project->name}'."
        );
    }

    // Project Member Status Changed: Notify users when their status in a project changes
    public function notifyProjectMemberStatusChanged(int $userId, Project $project, bool $isEnabled, ?string $roleName = null): void
    {
        $oldStatus = $isEnabled ? 'Inactive' : 'Active';
        $newStatus = $isEnabled ? 'Active' : 'Inactive';

        $this->dispatchProjectAssignmentNotification(
            'Project Member Status Updated',
            $userId,
            $project,
            'project_member_status_updated',
            fn (User $recipient, User $targetUser, ?User $actor) => (int) $recipient->id === (int) $targetUser->id
                ? "{$this->actorName($actor)} changed your status in project '{$project->name}' from {$oldStatus} to {$newStatus}."
                : "{$this->actorName($actor)} changed {$targetUser->name}'s status in project '{$project->name}' from {$oldStatus} to {$newStatus}."
        );
    }

    // Project Member Role Updated: Notify users when their role in a project changes
    public function notifyProjectMemberRoleUpdated(int $userId, Project $project, ?string $oldRoleName = null, ?string $newRoleName = null): void
    {
        $oldRole = filled($oldRoleName) ? $oldRoleName : 'Unassigned';
        $newRole = filled($newRoleName) ? $newRoleName : 'Unassigned';

        $this->dispatchProjectAssignmentNotification(
            'Project Member Role Updated',
            $userId,
            $project,
            'project_member_role_updated',
            fn (User $recipient, User $targetUser, ?User $actor) => (int) $recipient->id === (int) $targetUser->id
                ? "{$this->actorName($actor)} changed your role in project '{$project->name}' from {$oldRole} to {$newRole}."
                : "{$this->actorName($actor)} changed {$targetUser->name}'s role in project '{$project->name}' from {$oldRole} to {$newRole}."
        );
    }

    // Project Status Changed: Notify users when a project's status changes
    public function notifyProjectStatusChanged(Project $project, User $actor, string $oldStatus, string $newStatus): void
    {
        $recipientIds = $this->getProjectChangeRecipientIds($project, $actor);

        if ($recipientIds === []) {
            return;
        }

        $projectName = $project->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'project_status_changed',
            'notification_outcome' => Str::contains(Str::lower($newStatus), 'complete')
                ? 'completed'
                : 'status_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];

        $this->sendToMany(
            $recipientIds,
            'Project Status Updated',
            "{$actorName} changed project '{$projectName}' status from {$oldStatus} to {$newStatus}.",
            $this->getProjectNotificationUrl($project),
            UserNotificationSetting::PROJECT_STATUS_CHANGED,
            (int) $actor->id,
            (int) $project->id,
            [
                'Status' => "{$oldStatus} to {$newStatus}",
            ],
            $emailSubjectContext
        );
    }

    // Project Stage Changed: Notify users when a project's stage changes
    public function notifyProjectStageChanged(Project $project, User $actor, string $oldStage, string $newStage): void
    {
        $recipientIds = $this->getProjectChangeRecipientIds($project, $actor);

        if ($recipientIds === []) {
            return;
        }

        $projectName = $project->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'project_stage_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];

        $this->sendToMany(
            $recipientIds,
            'Project Stage Updated',
            "{$actorName} moved project '{$projectName}' stage from {$oldStage} to {$newStage}.",
            $this->getProjectNotificationUrl($project),
            UserNotificationSetting::PROJECT_STAGE_CHANGED,
            (int) $actor->id,
            (int) $project->id,
            [
                'Stage' => "{$oldStage} to {$newStage}",
            ],
            $emailSubjectContext
        );
    }

    // Project Timeline Changed: Notify users when a project's timeline changes
    public function notifyProjectTimelineChanged(Project $project, User $actor, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $recipientIds = $this->getProjectChangeRecipientIds($project, $actor);

        if ($recipientIds === []) {
            return;
        }

        $projectName = $project->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'project_timeline_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];
        $changeSummary = collect($changes)
            ->map(fn ($change) => "{$change['field']} from {$change['old']} to {$change['new']}")
            ->implode('; ');

        $message = count($changes) === 1
            ? "{$actorName} changed project '{$projectName}' {$changeSummary}."
            : "{$actorName} changed project '{$projectName}' timeline: {$changeSummary}.";

        $this->sendToMany(
            $recipientIds,
            'Project Timeline Updated',
            $message,
            $this->getProjectNotificationUrl($project),
            UserNotificationSetting::PROJECT_TIMELINE_CHANGED,
            (int) $actor->id,
            (int) $project->id,
            [
                'Timeline Changes' => $this->formatTimelineChangeSummary($changes),
            ],
            $emailSubjectContext
        );
    }

    // Milestone Timeline Changed: Notify assignee when task is created or updated
    public function notifyMilestoneTimelineChanged(ProjectMilestone $projectMilestone, User $actor, array $originalValues): void
    {
        $projectMilestone->loadMissing(['project.teamLeader']);
        $project = $projectMilestone->project;

        if (! $project) {
            return;
        }

        $changes = $this->buildTimelineChanges($projectMilestone, self::MILESTONE_TIMELINE_FIELDS, $originalValues);

        if ($changes === []) {
            return;
        }

        $recipientIds = $this->getProjectChangeRecipientIds($project, $actor);

        if ($recipientIds === []) {
            return;
        }

        $projectName = $project->name ?? 'Project';
        $milestoneName = $projectMilestone->name ?? 'Milestone';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'milestone_timeline_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];

        $message = "{$actorName} updated milestone '{$milestoneName}' in project '{$projectName}'.\n\n"
            .$this->formatTimelineChangeSummary($changes);

        $this->sendToMany(
            $recipientIds,
            'Milestone Timeline Updated',
            $message,
            $this->getProjectNotificationUrl($project),
            UserNotificationSetting::PROJECT_TIMELINE_CHANGED,
            (int) $actor->id,
            (int) $project->id,
            [
                'Milestone' => $milestoneName,
                'Timeline Changes' => $this->formatTimelineChangeSummary($changes),
            ],
            $emailSubjectContext
        );
    }

    // Sprint Timeline Changed: Notify assignee when task is created or updated
    public function notifySprintTimelineChanged(ProjectSprint $projectSprint, User $actor, array $originalValues): void
    {
        $projectSprint->loadMissing(['project.teamLeader']);
        $project = $projectSprint->project;

        if (! $project) {
            return;
        }

        $changes = $this->buildTimelineChanges($projectSprint, self::SPRINT_TIMELINE_FIELDS, $originalValues);

        if ($changes === []) {
            return;
        }

        $recipientIds = $this->getProjectChangeRecipientIds($project, $actor);

        if ($recipientIds === []) {
            return;
        }

        $projectName = $project->name ?? 'Project';
        $sprintName = $projectSprint->name ?? 'Sprint';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'sprint_timeline_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];

        $message = "{$actorName} updated sprint '{$sprintName}' in project '{$projectName}'.\n\n"
            .$this->formatTimelineChangeSummary($changes);

        $this->sendToMany(
            $recipientIds,
            'Sprint Timeline Updated',
            $message,
            $this->getProjectNotificationUrl($project),
            UserNotificationSetting::PROJECT_TIMELINE_CHANGED,
            (int) $actor->id,
            (int) $project->id,
            [
                'Sprint' => $sprintName,
                'Timeline Changes' => $this->formatTimelineChangeSummary($changes),
            ],
            $emailSubjectContext
        );
    }

    // ShiftSchedule: Notify users about shift assignment with shift details
    public function sendShiftAssigned(array|int $userIds, int $shiftId, Carbon|string $dateFrom, Carbon|string|null $dateTo = null, ?string $url = null): void
    {
        $userIds = is_array($userIds) ? $userIds : [$userIds];

        if (empty($userIds)) {
            return;
        }

        $dateFrom = $dateFrom instanceof Carbon ? $dateFrom : Carbon::parse($dateFrom);
        $dateTo = $dateTo ? ($dateTo instanceof Carbon ? $dateTo : Carbon::parse($dateTo)) : null;

        $shift = Shift::withTrashed()->find($shiftId);

        if (! $shift) {
            return;
        }

        $title = 'Shift Assigned';

        $message = "You have been assigned to shift '{$shift->name}' from {$dateFrom->format('Y-m-d')} to ".($dateTo ? $dateTo->format('Y-m-d') : '--');

        $this->sendToMany(
            $userIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::SHIFT_SCHEDULED,
            auth()->id(),
            null,
            [
                'Shift' => $shift->name,
                'From' => $dateFrom->format('Y-m-d'),
                'To' => $dateTo ? $dateTo->format('Y-m-d') : '--',
            ]
        );
    }

    // Task assignment: Notify assignee when task is created or updated
    public function sendTaskAssignmentIfNeeded(Task $task, ?int $currentAssigneeId, ?int $previousAssigneeId = null): void
    {
        $currentAssigneeId = filled($currentAssigneeId) ? (int) $currentAssigneeId : null;
        $previousAssigneeId = filled($previousAssigneeId) ? (int) $previousAssigneeId : null;

        if (! $currentAssigneeId || $currentAssigneeId === $previousAssigneeId) {
            return;
        }

        if ($this->wasTaskAssignmentNotificationHandled($task, $previousAssigneeId, $currentAssigneeId)) {
            return;
        }

        $task->loadMissing('project:id,name');

        $authUser = auth()->user();
        $isSelfAssigned = $authUser && (int) $authUser->id === $currentAssigneeId;

        $projectName = $task->project?->name ?: 'Untitled Project';
        $title = $previousAssigneeId ? 'Task Reassigned' : 'Task Assigned';

        if ($isSelfAssigned) {
            $message = $previousAssigneeId
                ? "You reassigned task '{$task->name}' to yourself in project '{$projectName}'."
                : "You assigned yourself to task '{$task->name}' in project '{$projectName}'.";
        } else {
            $actorName = $authUser?->name ?? 'A team member';

            $message = $previousAssigneeId
                ? "{$actorName} reassigned task '{$task->name}' to you in project '{$projectName}'."
                : "{$actorName} assigned you to task '{$task->name}' in project '{$projectName}'.";
        }

        $this->send(
            $currentAssigneeId,
            $title,
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_ASSIGNED,
            $authUser?->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Assignee' => $task->currentAssignee?->name,
            ]),
            $this->taskAssignmentEmailSubjectContext($task, $authUser, $currentAssigneeId)
        );

        $this->markTaskAssignmentNotificationHandled($task, $previousAssigneeId, $currentAssigneeId);
    }

    // Task Timeline Changes: Notify assignee when task timeline is updated
    public function notifyTaskTimelineChanged(Task $task, User $actor, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $recipientIds = $this->getTaskTimelineRecipientIds($task, $actor);

        if ($recipientIds === []) {
            return;
        }

        $actorName = $actor->name ?? 'A team member';
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $emailSubjectContext = [
            'type' => 'task_timeline_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
        ];

        $message = "{$actorName} updated task '{$taskName}' in project '{$projectName}'.\n\n"
            .$this->formatTimelineChangeSummary($changes);

        $this->sendToMany(
            $recipientIds,
            'Task Timeline Updated',
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_TIMELINE_CHANGED,
            (int) $actor->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Timeline Changes' => $this->formatTimelineChangeSummary($changes),
            ]),
            $emailSubjectContext
        );
    }

    // Task Assignment: Notify assignee when task is assigned or reassigned
    public function notifyTaskAssigneeChanged(Task $task, User $actor, ?int $previousAssigneeId, ?int $newAssigneeId): void
    {
        $previousAssigneeId = filled($previousAssigneeId) ? (int) $previousAssigneeId : null;
        $newAssigneeId = filled($newAssigneeId) ? (int) $newAssigneeId : null;

        if ($previousAssigneeId === $newAssigneeId) {
            return;
        }

        $this->markTaskAssignmentNotificationHandled($task, $previousAssigneeId, $newAssigneeId);

        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $recipientIds = $this->getTaskTimelineRecipientIds($task, $actor);

        if ($recipientIds === []) {
            return;
        }

        $assigneeNames = User::query()
            ->whereIn('id', array_filter([$previousAssigneeId, $newAssigneeId]))
            ->pluck('name', 'id');

        $actorName = $actor->name ?? 'A team member';
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $previousAssigneeName = $previousAssigneeId
            ? ($assigneeNames->get($previousAssigneeId) ?? 'Unknown User')
            : 'Unassigned';
        $newAssigneeName = $newAssigneeId
            ? ($assigneeNames->get($newAssigneeId) ?? $task->currentAssignee?->name ?? 'Unknown User')
            : 'Unassigned';
        $url = route('tasks.edit', $task);
        $projectId = $task->project_id ? (int) $task->project_id : null;

        foreach ($recipientIds as $recipientId) {
            $message = match ((int) $recipientId) {
                $newAssigneeId => "{$actorName} assigned you to task '{$taskName}' in project '{$projectName}'.",
                $previousAssigneeId => "{$actorName} reassigned task '{$taskName}' in project '{$projectName}' from you to {$newAssigneeName}.",
                default => "{$actorName} reassigned task '{$taskName}' in project '{$projectName}' from {$previousAssigneeName} to {$newAssigneeName}.",
            };

            $this->send(
                (int) $recipientId,
                'Task Assigned',
                $message,
                $url,
                UserNotificationSetting::TASK_ASSIGNED,
                (int) $actor->id,
                $projectId,
                $this->taskEmailDetails($task, [
                    'Previous Assignee' => $previousAssigneeName,
                    'Assignee' => $newAssigneeName,
                ]),
                $this->taskAssignmentEmailSubjectContext($task, $actor, $newAssigneeId, $newAssigneeName)
            );
        }
    }

    // Task status change: Notify assignee, reporter, manager and super admins
    public function notifyTaskStatusChanged(Task $task, User $actor, string $oldStatus, string $newStatus): void
    {
        $userIds = $task->getRelatedUsers()
            ->pluck('id')
            ->filter()
            ->reject(fn ($userId) => (int) $userId === (int) $task->current_assignee_id)
            ->unique()
            ->values()
            ->all();

        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $projectId = $task->project_id ? (int) $task->project_id : null;

        $title = 'Task Status Updated';
        $url = url('tasks/'.$task->id.'/edit');
        $emailSubjectContext = [
            'type' => 'task_status_changed',
            'notification_outcome' => Str::contains(Str::lower($newStatus), 'complete')
                ? 'completed'
                : 'status_changed',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actor->name ?? 'A team member',
            'assignee_id' => (int) $task->current_assignee_id,
            'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
        ];

        User::whereIn('id', $userIds)->chunk(50, function ($users) use ($actor, $task, $taskName, $projectName, $projectId, $oldStatus, $newStatus, $title, $url, $emailSubjectContext) {
            foreach ($users as $user) {
                $actorLabel = $user->id === $actor->id ? 'You' : $actor->name;
                $message = "{$actorLabel} moved '{$taskName}' in '{$projectName}' from {$oldStatus} to {$newStatus}";
                $this->send(
                    $user->id,
                    $title,
                    $message,
                    $url,
                    UserNotificationSetting::TASK_STATUS_CHANGED,
                    (int) $actor->id,
                    $projectId,
                    $this->taskEmailDetails($task, [
                        'Status' => "{$oldStatus} to {$newStatus}",
                    ]),
                    $emailSubjectContext
                );
            }
        });
    }

    // Task request: Notify reporters when a task request is created
    public function notifyTaskRequestCreated(Task $task): void
    {
        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $userIds = $task->getRelatedUsers()
            ->pluck('id')
            ->filter()
            ->reject(fn ($userId) => (int) $userId === (int) $task->current_assignee_id)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return;
        }

        $taskName = $task->name ?? 'Task';
        $requesterName = $task->currentAssignee?->name ?? 'A team member';
        $projectName = $task->project?->name ?? 'Project';
        $emailSubjectContext = [
            'type' => 'task_request_submitted',
            'actor_id' => $task->current_assignee_id ? (int) $task->current_assignee_id : null,
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $userIds,
            'Task Request Created',
            "{$requesterName} requested task '{$taskName}' in '{$projectName}'.",
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_REQUEST,
            $task->current_assignee_id ? (int) $task->current_assignee_id : null,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Request',
            ]),
            $emailSubjectContext
        );
    }

    // Task request: Notify only the requested user when their task request is approved or rejected
    public function notifyTaskRequestReviewed(Task $task, User $reviewer, string $action, ?string $description = null): void
    {
        if (! $task->current_assignee_id) {
            return;
        }

        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $isRejected = $action === 'reject';
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $reviewerName = $reviewer->name ?? 'A team member';
        $reviewLabel = $isRejected ? 'rejected' : 'approved';
        $emailSubjectContext = [
            'type' => $isRejected ? 'task_request_rejected' : 'task_request_approved',
            'actor_id' => (int) $reviewer->id,
            'actor_name' => $reviewerName,
            'assignee_id' => (int) $task->current_assignee_id,
            'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
        ];

        $message = "{$reviewerName} {$reviewLabel} your task request '{$taskName}' in '{$projectName}'.";

        if ($isRejected && filled($description)) {
            $message .= ' Description: '.trim((string) $description);
        }

        $this->send(
            (int) $task->current_assignee_id,
            $isRejected ? 'Task Request Rejected' : 'Task Request Approved',
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_REQUEST,
            (int) $reviewer->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Request',
                'Status' => ucfirst($reviewLabel),
            ]),
            $emailSubjectContext
        );
    }

    // Break work request: Notify related users when a break work request is created
    public function notifyBreakRequestCreated(BreakWorkRequest $breakWorkRequest): void
    {
        $breakWorkRequest->loadMissing([
            'user:id,name',
            'user.manager',
        ]);

        $recipientIds = collect(User::getReporterChainUserIds((int) $breakWorkRequest->user_id))
            ->push($breakWorkRequest->user?->manager?->id)
            ->filter()
            ->reject(fn ($userId) => (int) $userId === (int) $breakWorkRequest->user_id)
            ->unique()
            ->values()
            ->all();

        if ($recipientIds === []) {
            return;
        }

        [$workDate, $startTime, $endTime] = $this->formatBreakRequestDateTimeParts($breakWorkRequest);
        $userName = $breakWorkRequest->user?->name ?? 'A team member';
        $actor = auth()->user();
        $emailSubjectContext = [
            'type' => 'break_request_submitted',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'A team member',
        ];

        $this->sendToMany(
            $recipientIds,
            'Break Work Request Created',
            "{$userName} submitted a break work request for {$workDate} from {$startTime} to {$endTime}.",
            $this->getBreakRequestNotificationUrl($breakWorkRequest),
            UserNotificationSetting::BREAK_REQUEST,
            $breakWorkRequest->user_id ? (int) $breakWorkRequest->user_id : null,
            null,
            [
                'Request Type' => 'Break Request',
                'Work Date' => $workDate,
                'Start Time' => $startTime,
                'End Time' => $endTime,
            ],
            $emailSubjectContext
        );
    }

    // Break work request: Notify only the requested user when their break work request is approved
    public function notifyBreakRequestApproved(BreakWorkRequest $breakWorkRequest): void
    {
        if (! $breakWorkRequest->user_id) {
            return;
        }

        [$workDate, $startTime, $endTime] = $this->formatBreakRequestDateTimeParts($breakWorkRequest);
        $breakWorkRequest->loadMissing('user:id,name');
        $actor = auth()->user();
        $emailSubjectContext = [
            'type' => 'break_request_approved',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'A team member',
            'assignee_id' => (int) $breakWorkRequest->user_id,
            'assignee_name' => $breakWorkRequest->user?->name ?? 'Unknown User',
        ];

        $this->send(
            (int) $breakWorkRequest->user_id,
            'Break Work Request Approved',
            "Your break work request for {$workDate} from {$startTime} to {$endTime} has been approved.",
            $this->getBreakRequestNotificationUrl($breakWorkRequest, true),
            UserNotificationSetting::BREAK_REQUEST,
            auth()->id(),
            null,
            [
                'Request Type' => 'Break Request',
                'Work Date' => $workDate,
                'Start Time' => $startTime,
                'End Time' => $endTime,
                'Status' => 'Approved',
            ],
            $emailSubjectContext
        );
    }

    // Break work request: Notify only the requested user when their break work request is rejected
    public function notifyBreakRequestRejected(BreakWorkRequest $breakWorkRequest): void
    {
        if (! $breakWorkRequest->user_id) {
            return;
        }

        [$workDate, $startTime, $endTime] = $this->formatBreakRequestDateTimeParts($breakWorkRequest);
        $breakWorkRequest->loadMissing('user:id,name');
        $actor = auth()->user();
        $emailSubjectContext = [
            'type' => 'break_request_rejected',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'A team member',
            'assignee_id' => (int) $breakWorkRequest->user_id,
            'assignee_name' => $breakWorkRequest->user?->name ?? 'Unknown User',
        ];
        $message = "Your break work request for {$workDate} from {$startTime} to {$endTime} has been rejected.";

        if (filled($breakWorkRequest->rejection_reason)) {
            $message .= ' Reason: '.trim((string) $breakWorkRequest->rejection_reason);
        }

        $this->send(
            (int) $breakWorkRequest->user_id,
            'Break Work Request Rejected',
            $message,
            $this->getBreakRequestNotificationUrl($breakWorkRequest),
            UserNotificationSetting::BREAK_REQUEST,
            auth()->id(),
            null,
            [
                'Request Type' => 'Break Request',
                'Work Date' => $workDate,
                'Start Time' => $startTime,
                'End Time' => $endTime,
                'Status' => 'Rejected',
            ],
            $emailSubjectContext
        );
    }

    // Task time log change request: Notify related users when a time log change request is created
    public function notifyTaskTimeLogChangeRequestCreated(TaskTimeLogChangeRequest $changeRequest): void
    {
        $changeRequest->loadMissing([
            'timeLog.task.project:id,name',
            'user:id,name',
            'user.manager',
        ]);

        $task = $changeRequest->timeLog?->task;

        if (! $task) {
            return;
        }

        $reporterChainUserIds = $changeRequest->user_id ? User::getReporterChainUserIds($changeRequest->user_id) : [];

        $recipientIds = collect($reporterChainUserIds)
            ->push($changeRequest->user?->manager?->id)
            ->filter()
            ->reject(fn ($userId) => (int) $userId === (int) $changeRequest->user_id)
            ->unique()
            ->values()
            ->all();

        if ($recipientIds === []) {
            return;
        }

        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $requesterName = $changeRequest->user?->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'task_time_log_change_request_submitted',
            'actor_id' => $changeRequest->user_id ? (int) $changeRequest->user_id : null,
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $recipientIds,
            'Task Time Log Change Request Created',
            "{$requesterName} requested a time log change for task '{$taskName}' in '{$projectName}'.",
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_LOG_REQUEST,
            $changeRequest->user_id ? (int) $changeRequest->user_id : null,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Log Change Request',
            ]),
            $emailSubjectContext
        );
    }

    // Task time log change request: Notify only the requested user when their time log change request is approved or rejected
    public function notifyTaskTimeLogChangeRequestReviewed(TaskTimeLogChangeRequest $changeRequest, User $reviewer, string $action, ?string $description = null): void
    {
        if (! $changeRequest->user_id) {
            return;
        }

        $changeRequest->loadMissing([
            'timeLog.task.project:id,name',
            'user:id,name',
        ]);

        $task = $changeRequest->timeLog?->task;

        if (! $task) {
            return;
        }

        $isRejected = $action === 'reject';
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $reviewerName = $reviewer->name ?? 'A team member';
        $reviewLabel = $isRejected ? 'rejected' : 'approved';
        $emailSubjectContext = [
            'type' => $isRejected
                ? 'task_time_log_change_request_rejected'
                : 'task_time_log_change_request_approved',
            'actor_id' => (int) $reviewer->id,
            'actor_name' => $reviewerName,
            'assignee_id' => (int) $changeRequest->user_id,
            'assignee_name' => $changeRequest->user?->name ?? 'Unknown User',
        ];

        $message = "{$reviewerName} {$reviewLabel} your time log change request for task '{$taskName}' in '{$projectName}'.";

        if ($isRejected && filled($description)) {
            $message .= ' Description: '.trim((string) $description);
        }

        $this->send(
            (int) $changeRequest->user_id,
            $isRejected ? 'Task Time Log Change Request Rejected' : 'Task Time Log Change Request Approved',
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_LOG_REQUEST,
            (int) $reviewer->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Log Change Request',
                'Status' => ucfirst($reviewLabel),
            ]),
            $emailSubjectContext
        );
    }

    // Task timer stopped: Notify assignee when their running timer is stopped by other user or system due to status change
    public function notifyTaskTimerStoppedByOtherUser(Task $task, User $actor): void
    {
        $assigneeId = (int) ($task->current_assignee_id ?? 0);

        if (! $assigneeId || $assigneeId === (int) $actor->id) {
            return;
        }

        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';

        $this->send(
            $assigneeId,
            'Task Timer Stopped',
            "{$actorName} stopped your running timer for task '{$taskName}' in project '{$projectName}'.",
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_STATUS_CHANGED,
            (int) $actor->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task),
            [
                'type' => 'task_timer_stopped',
                'actor_id' => (int) $actor->id,
                'actor_name' => $actorName,
                'assignee_id' => $assigneeId,
                'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
            ]
        );
    }

    // Task timer stopped: Notify assignee when their running timer is stopped due to status change by other user or system
    public function notifyTaskTimerStoppedBecauseStatusChanged(Task $task, User $actor, string $statusName): void
    {
        $assigneeId = (int) ($task->current_assignee_id ?? 0);

        if (! $assigneeId || $assigneeId === (int) $actor->id) {
            return;
        }

        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';

        $this->send(
            $assigneeId,
            'Task Timer Stopped',
            "{$actorName} changed task '{$taskName}' in project '{$projectName}' to '{$statusName}', so your running timer was stopped.",
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_STATUS_CHANGED,
            (int) $actor->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Status' => $statusName,
            ]),
            [
                'type' => 'task_timer_stopped',
                'actor_id' => (int) $actor->id,
                'actor_name' => $actorName,
                'assignee_id' => $assigneeId,
                'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
            ]
        );
    }

    // Task start: Notify assignee when their task is due soon based on due date and estimated time, only notify once when the task starts
    public function notifyTaskStart(Task $task): bool
    {
        $assigneeId = (int) ($task->current_assignee_id ?? 0);

        if (! $assigneeId) {
            return false;
        }

        if (($task->status?->type ?? null) !== 'pending') {
            return false;
        }

        if (! $task->due_date_time || (int) ($task->estimated_time_seconds ?? 0) <= 0) {
            return false;
        }

        if ($task->timeLogs()->exists()) {
            return false;
        }

        // update start_notify_at avoid duplicate
        $task->updateQuietly(['start_notify_at' => now()]);

        $startAt = $task->due_date_time->copy()->subSeconds((int) $task->estimated_time_seconds);
        $title = 'Task Start Reminder';
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $startAtLabel = $startAt->timezone(config('constants.timezone', config('app.timezone')))->format('d-M-Y h:i A');
        $dueAtLabel = $task->due_date_time->copy()->timezone(config('constants.timezone', config('app.timezone')))->format('d-M-Y h:i A');
        $message = "Please start task '{$taskName}' in project '{$projectName}' by {$startAtLabel} to stay on track for the due time {$dueAtLabel}.";
        $url = route('tasks.edit', $task);

        $this->send(
            $assigneeId,
            $title,
            $message,
            $url,
            UserNotificationSetting::TASK_STATUS_CHANGED,
            null,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Due Date' => $dueAtLabel,
                'Start By' => $startAtLabel,
            ]),
            [
                'type' => 'task_start_reminder',
                'assignee_id' => $assigneeId,
                'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
            ]
        );

        return true;
    }

    // Handoff request: Notify related users when a handoff request is created
    public function notifyHandoffRequestCreated(HandoffRequest $handoffRequest, Collection|array $users, ?User $requester = null): void
    {
        $handoffRequest->loadMissing('project.teamLeader');

        $requester = $requester ?? $handoffRequest->user ?? User::find($handoffRequest->user_id);

        $recipientIds = collect($users)
            ->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)
            ->filter()
            ->reject(fn ($id) => $requester && (int) $id === (int) $requester->id)
            ->unique()
            ->values()
            ->all();

        if (empty($recipientIds)) {
            return;
        }

        $requesterName = $requester?->name ?? 'A team member';
        $projectName = $handoffRequest->project?->name ?? 'Project';
        $title = 'New Handoff Request';
        $message = "{$requesterName} created a new handoff request (#{$handoffRequest->id}) for project '{$projectName}'.";
        $url = route('handoff_requests.index', ['request_status' => 'pending']);
        $emailSubjectContext = [
            'type' => 'handoff_request_submitted',
            'actor_id' => $requester ? (int) $requester->id : (int) $handoffRequest->user_id,
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::HANDOFF_REQUEST,
            $requester ? (int) $requester->id : (int) $handoffRequest->user_id,
            $handoffRequest->project_id ? (int) $handoffRequest->project_id : null,
            [
                'Request Type' => 'Handoff Request',
            ],
            $emailSubjectContext
        );
    }

    // Handoff request: Notify related users when a handoff request is assigned and a task is created
    public function notifyHandoffRequestAssigned(HandoffRequest $handoffRequest, Task $createdTask, User $actor): void
    {
        $requesterId = (int) $handoffRequest->user_id;

        if (! $requesterId || $requesterId === (int) $actor->id) {
            return;
        }

        $handoffRequest->loadMissing([
            'project:id,name',
            'user:id,name',
        ]);

        $taskName = $createdTask->name ?? 'Task';
        $projectName = $handoffRequest->project?->name ?? 'Project';
        $actorName = $actor->name ?? 'A team member';
        $emailSubjectContext = [
            'type' => 'handoff_request_assigned',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
            'assignee_id' => $requesterId,
            'assignee_name' => $handoffRequest->user?->name ?? 'Unknown User',
        ];

        $title = 'Handoff Request Assigned';
        $message = "{$actorName} assigned your handoff request (#{$handoffRequest->id}) and a new task '{$taskName}' (#{$createdTask->id}) was created in project '{$projectName}'.";

        $this->send(
            $requesterId,
            $title,
            $message,
            route('tasks.edit', $createdTask),
            UserNotificationSetting::HANDOFF_REQUEST,
            (int) $actor->id,
            $handoffRequest->project_id ? (int) $handoffRequest->project_id : null,
            $this->taskEmailDetails($createdTask, [
                'Request Type' => 'Handoff Request',
            ]),
            $emailSubjectContext
        );
    }

    // Handoff request: Notify related users when a handoff request is noted
    public function notifyHandoffRequestNoted(HandoffRequest $handoffRequest, User $actor): void
    {
        $requesterId = (int) $handoffRequest->user_id;

        if (! $requesterId || $requesterId === (int) $actor->id) {
            return;
        }

        $handoffRequest->loadMissing([
            'project:id,name',
            'user:id,name',
        ]);

        $projectName = $handoffRequest->project?->name ?? 'Project';
        $title = 'Handoff Request Noted';
        $message = "{$actor->name} marked your handoff request (#{$handoffRequest->id}) in project '{$projectName}' as noted.";
        $url = route('handoff_requests.index', ['request_status' => 'noted']);
        $emailSubjectContext = [
            'type' => 'handoff_request_noted',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actor->name ?? 'A team member',
            'assignee_id' => $requesterId,
            'assignee_name' => $handoffRequest->user?->name ?? 'Unknown User',
        ];

        $this->send(
            $requesterId,
            $title,
            $message,
            $url,
            UserNotificationSetting::HANDOFF_REQUEST,
            (int) $actor->id,
            $handoffRequest->project_id ? (int) $handoffRequest->project_id : null,
            [
                'Request Type' => 'Handoff Request',
            ],
            $emailSubjectContext
        );
    }

    // Task time extension request: Notify reporter chain users when a task time extension request is created
    public function notifyTaskTimeExtendRequest(User $requestingUser, Task $task, TaskExtendTimeRequest $extendRequest): void
    {
        $reporterChainUserIds = User::getReporterChainUserIds($requestingUser->id);

        $recipientIds = collect($reporterChainUserIds)
            ->reject(fn ($userId) => (int) $userId === (int) $requestingUser->id)
            ->unique()
            ->values()
            ->all();

        if (empty($recipientIds)) {
            return;
        }

        $task->loadMissing('project:id,name');
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $requesterName = $requestingUser->name ?? 'A team member';
        $title = 'Task Time Extend Request';
        $message = "{$requesterName} requested to extend time for task '{$taskName}' in '{$projectName}'.";
        $url = route('tasks.edit', $task);
        $emailSubjectContext = [
            'type' => 'task_time_extension_request_submitted',
            'actor_id' => (int) $requestingUser->id,
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::TASK_TIME_EXTEND_REQUEST,
            (int) $requestingUser->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Time Extension Request',
            ]),
            $emailSubjectContext
        );
    }

    // Task time extension request: Notify requesting user when their task time extension request is rejected
    public function notifyTaskTimeExtendRequestRejected(TaskExtendTimeRequest $extendRequest, Task $task, User $requestingUser): void
    {
        $task->loadMissing('project:id,name');
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';

        $extendRequest->loadMissing('rejector:id,name');
        $rejectorName = $extendRequest->rejector?->name ?? 'A manager';
        $rejectorId = $extendRequest->rejected_by ? (int) $extendRequest->rejected_by : auth()->id();
        $emailSubjectContext = [
            'type' => 'task_time_extension_request_rejected',
            'actor_id' => $rejectorId,
            'actor_name' => $rejectorName,
            'assignee_id' => (int) $requestingUser->id,
            'assignee_name' => $requestingUser->name ?? 'Unknown User',
        ];

        $title = 'Task Time Extend Request Rejected';
        $message = "{$rejectorName} rejected your time extend request for task '{$taskName}' in '{$projectName}'.";

        if (filled($extendRequest->rejection_reason)) {
            $message .= ' Reason: '.trim((string) $extendRequest->rejection_reason);
        }

        $this->send(
            (int) $requestingUser->id,
            $title,
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_TIME_EXTEND_REQUEST,
            $rejectorId,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Time Extension Request',
                'Status' => 'Rejected',
            ]),
            $emailSubjectContext
        );
    }

    // Task time extension request: Notify requesting user when their task time extension request is approved
    public function notifyTaskTimeExtendRequestApprovedToRequester(TaskExtendTimeRequest $extendRequest, Task $task, User $requestingUser): void
    {
        $task->loadMissing('project:id,name');
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';

        $extendRequest->loadMissing('approver:id,name');
        $approverName = $extendRequest->approver?->name ?? 'A manager';

        $previousEstimatedTime = $this->formatEstimatedTime((int) $extendRequest->estimated_time_seconds);
        $newApprovedEstimatedTime = $this->formatEstimatedTime((int) $extendRequest->new_estimated_time_seconds);

        $title = 'Task Time Extend Request Approved';

        $message = "'{$taskName}' in '{$projectName}' approved by {$approverName}.\n\n"
            ."Time changed from {$previousEstimatedTime} to {$newApprovedEstimatedTime}";

        $this->send(
            (int) $requestingUser->id,
            $title,
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_TIME_EXTEND_REQUEST,
            $extendRequest->approved_by ? (int) $extendRequest->approved_by : auth()->id(),
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Time Extension Request',
                'Status' => 'Approved',
                'Previous Estimate' => $previousEstimatedTime,
                'New Estimate' => $newApprovedEstimatedTime,
            ]),
            [
                'type' => 'task_time_extension_request_approved',
                'actor_id' => $extendRequest->approved_by ? (int) $extendRequest->approved_by : auth()->id(),
                'actor_name' => $approverName,
                'assignee_id' => (int) $requestingUser->id,
                'assignee_name' => $requestingUser->name ?? 'Unknown User',
            ]
        );
    }

    // Task time extension request: Notify reporter chain users when a task time extension request is approved
    public function notifyTaskTimeExtendRequestApprovedToReporterChain(TaskExtendTimeRequest $extendRequest, Task $task, User $approvedByUser): void
    {
        $task->loadMissing('project:id,name');
        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';

        $extendRequest->loadMissing('user');
        $requesterName = $extendRequest->user?->name ?? 'A team member';
        $previousEstimatedTime = $this->formatEstimatedTime((int) $extendRequest->estimated_time_seconds);
        $newApprovedEstimatedTime = $this->formatEstimatedTime((int) $extendRequest->new_estimated_time_seconds);

        $reporterChainUserIds = User::getReporterChainUserIds($approvedByUser->id);

        $recipientIds = collect($reporterChainUserIds)
            ->reject(fn ($userId) => (int) $userId === (int) $approvedByUser->id)
            ->unique()
            ->values()
            ->all();

        if (empty($recipientIds)) {
            return;
        }

        $title = 'Task Time Extend Request Approved';
        $message = "'{$taskName}' in '{$projectName}' requested by {$requesterName} has been approved by {$approvedByUser->name}.\n\n"
            ."Time changed from {$previousEstimatedTime} to {$newApprovedEstimatedTime}";
        $emailSubjectContext = [
            'type' => 'task_time_extension_request_approved',
            'actor_id' => (int) $approvedByUser->id,
            'actor_name' => $approvedByUser->name ?? 'Unknown User',
            'assignee_id' => $extendRequest->user?->id,
            'assignee_name' => $requesterName,
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_TIME_EXTEND_REQUEST,
            (int) $approvedByUser->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Time Extension Request',
                'Status' => 'Approved',
                'Previous Estimate' => $previousEstimatedTime,
                'New Estimate' => $newApprovedEstimatedTime,
            ]),
            $emailSubjectContext
        );
    }

    /** ===========================================================================================================
     *  Private Helper Methods
     *  ===========================================================================================================
     */
    private function formatBreakRequestDateTimeParts(BreakWorkRequest $breakWorkRequest): array
    {
        $timezone = (string) config('constants.timezone', config('app.timezone'));
        $workDate = $breakWorkRequest->work_date?->format('Y-m-d') ?: (string) $breakWorkRequest->getRawOriginal('work_date');
        $startTime = $breakWorkRequest->started_at?->copy()->timezone($timezone)->format('H:i') ?? '--';
        $endTime = $breakWorkRequest->ended_at?->copy()->timezone($timezone)->format('H:i') ?? '--';

        return [$workDate, $startTime, $endTime];
    }

    private function getBreakRequestNotificationUrl(BreakWorkRequest $breakWorkRequest, bool $preferTaskUrl = false): ?string
    {
        if ($preferTaskUrl) {
            $breakWorkRequest->loadMissing('task:id');

            if ($breakWorkRequest->task_id && $breakWorkRequest->task) {
                return route('tasks.edit', $breakWorkRequest->task);
            }
        }

        return route('break-requests.index');
    }

    private function formatEstimatedTime(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours.' '.Str::plural('Hour', $hours);
        }
        if ($minutes > 0 || empty($parts)) {
            $parts[] = $minutes.' '.Str::plural('Minute', $minutes);
        }

        return implode(' ', $parts);
    }

    private function dispatchTeamNotification(array $userIds, string $title, string $message, string $event): void
    {
        // There is no dedicated read-only team detail route, so avoid linking to the edit page here.
        $url = null;

        if (count($userIds) === 1) {
            $this->send(
                $userIds[0],
                $title,
                $message,
                $url,
                UserNotificationSetting::TEAM_ASSIGNED,
                auth()->id(),
                null,
                [],
                ['type' => $event],
            );

            return;
        }

        $this->sendToMany(
            $userIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::TEAM_ASSIGNED,
            auth()->id(),
            null,
            [],
            ['type' => $event],
        );
    }

    private function normalizeUserIds(int|array $userIds): array
    {
        return collect(is_array($userIds) ? $userIds : [$userIds])
            ->filter(fn ($userId) => filled($userId))
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();
    }

    private function getProjectNotificationUrl(Project $project): ?string
    {
        return route('projects.edit', $project);
    }

    private function dispatchProjectAssignmentNotification(
        string $title,
        int $targetUserId,
        Project $project,
        string $event,
        callable $messageBuilder,
    ): void {
        $actor = auth()->user();
        $targetUser = User::find($targetUserId);

        if (! $targetUser) {
            return;
        }

        $recipients = $this->getProjectAssignmentRecipientUsers($project, $targetUserId, $actor);

        if ($recipients->isEmpty()) {
            return;
        }

        foreach ($recipients as $recipient) {
            $this->send(
                (int) $recipient->id,
                $title,
                $messageBuilder($recipient, $targetUser, $actor),
                $this->getProjectNotificationUrl($project),
                UserNotificationSetting::PROJECT_ASSIGNED,
                $actor?->id ? (int) $actor->id : null,
                (int) $project->id,
                [],
                [
                    'type' => $event,
                    'assignee_id' => $targetUserId,
                    'assignee_name' => $targetUser->name,
                ],
            );
        }
    }

    private function getProjectAssignmentRecipientUsers(Project $project, int $targetUserId, ?User $actor)
    {
        $project->loadMissing('teamLeader');

        $recipientIds = collect([$targetUserId])
            ->merge($actor ? User::getReporterChainUserIds((int) $actor->id) : [])
            ->push($project->teamLeader?->id)
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();

        if ($recipientIds === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $recipientIds)
            ->where('is_active', true)
            ->where('delete_status', false)
            ->get(['id', 'name']);
    }

    private function actorName(?User $actor): string
    {
        return $actor?->name ?? 'A team member';
    }

    private function getProjectChangeRecipientIds(Project $project, User $actor): array
    {
        $project->loadMissing('teamLeader');

        $recipientIds = collect(User::getReporterChainUserIds((int) $actor->id))
            ->push($project->teamLeader?->id)
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->reject(fn ($userId) => $userId === (int) $actor->id)
            ->unique()
            ->values()
            ->all();

        if ($recipientIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $recipientIds)
            ->where('is_active', true)
            ->where('delete_status', false)
            ->pluck('id')
            ->map(fn ($userId) => (int) $userId)
            ->all();
    }

    private function getTaskTimelineRecipientIds(Task $task, User $actor): array
    {
        $task->loadMissing([
            'project.teamLeader',
            'projectMilestone.owner',
        ]);

        $recipientIds = collect([$task->current_assignee_id])
            ->merge(User::getReporterChainUserIds((int) $actor->id))
            ->push($task->project?->teamLeader?->id)
            ->push($task->projectMilestone?->owner?->id)
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->reject(fn ($userId) => $userId === (int) $actor->id)
            ->unique()
            ->values()
            ->all();

        if ($recipientIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $recipientIds)
            ->where('is_active', true)
            ->where('delete_status', false)
            ->pluck('id')
            ->map(fn ($userId) => (int) $userId)
            ->all();
    }

    private function buildTimelineChanges(ProjectMilestone|ProjectSprint $model, array $fields, array $originalValues): array
    {
        return collect($fields)
            ->filter(fn ($label, $field) => $this->timelineValueChanged(
                $field,
                $originalValues[$field] ?? null,
                $model->getAttribute($field)
            ))
            ->map(function ($label, $field) use ($model, $originalValues) {
                return [
                    'field' => $label,
                    'old' => $this->formatTimelineValue($field, $originalValues[$field] ?? null),
                    'new' => $this->formatTimelineValue($field, $model->getAttribute($field)),
                ];
            })
            ->values()
            ->all();
    }

    private function timelineValueChanged(string $field, mixed $oldValue, mixed $newValue): bool
    {
        if ($field === 'estimated_time_seconds' || $field === 'owner_id') {
            return $this->normalizeNullableInteger($oldValue) !== $this->normalizeNullableInteger($newValue);
        }

        return $this->normalizeDateValue($oldValue) !== $this->normalizeDateValue($newValue);
    }

    private function formatTimelineValue(string $field, mixed $value): string
    {
        if ($field === 'estimated_time_seconds') {
            $seconds = $this->normalizeNullableInteger($value);

            return $seconds === null
                ? '--'
                : formatMinutesToHoursMinutes((int) round($seconds / 60));
        }

        if ($field === 'owner_id') {
            $userId = $this->normalizeNullableInteger($value);

            return $userId ? (User::find($userId)?->name ?? 'Unknown User') : 'Unassigned';
        }

        return AppServiceProvider::formatAppDate($value);
    }

    private function formatTimelineChangeSummary(array $changes): string
    {
        return collect($changes)
            ->map(fn ($change) => "{$change['field']}:\n{$change['old']} → {$change['new']}")
            ->implode("\n\n");
    }

    private function normalizeNullableInteger(mixed $value): ?int
    {
        return filled($value) ? (int) $value : null;
    }

    private function normalizeDateValue(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return $value instanceof Carbon
                ? $value->toDateString()
                : Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return trim((string) $value) ?: null;
        }
    }

    private function taskAssignmentEmailSubjectContext(Task $task, ?User $actor, ?int $assigneeId, ?string $assigneeName = null): array
    {
        return [
            'type' => 'task_assigned',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'A team member',
            'assignee_id' => $assigneeId,
            'assignee_name' => $assigneeName ?? $task->currentAssignee?->name ?? 'Unassigned',
            'task_name' => $task->name ?? 'Task',
        ];
    }

    private function markTaskAssignmentNotificationHandled(Task $task, ?int $previousAssigneeId, ?int $newAssigneeId): void
    {
        self::$handledTaskAssignmentNotifications[$this->taskAssignmentNotificationKey($task, $previousAssigneeId, $newAssigneeId)] = true;
    }

    private function wasTaskAssignmentNotificationHandled(Task $task, ?int $previousAssigneeId, ?int $newAssigneeId): bool
    {
        return self::$handledTaskAssignmentNotifications[$this->taskAssignmentNotificationKey($task, $previousAssigneeId, $newAssigneeId)] ?? false;
    }

    private function taskAssignmentNotificationKey(Task $task, ?int $previousAssigneeId, ?int $newAssigneeId): string
    {
        return implode(':', [
            (int) $task->id,
            $previousAssigneeId ?? 'none',
            $newAssigneeId ?? 'none',
        ]);
    }

    private function buildEmailDetails(array $details, ?int $actorUserId = null, ?int $projectId = null): array
    {
        $baseDetails = [];

        if ($projectId) {
            $baseDetails['Project'] = Project::withTrashed()->whereKey($projectId)->value('name');
        }

        if ($actorUserId) {
            $baseDetails['Actor'] = User::whereKey($actorUserId)->value('name');
        }

        return $this->normalizeEmailDetails(array_merge($baseDetails, $details));
    }

    private function normalizeEmailDetails(array $details): array
    {
        return collect($details)
            ->map(function ($value, $label) {
                if (is_array($value)) {
                    $label = $value['label'] ?? $label;
                    $value = $value['value'] ?? null;
                }

                if (is_array($value)) {
                    $value = collect($value)
                        ->filter(fn ($item) => filled($item))
                        ->implode("\n");
                }

                return [
                    'label' => (string) $label,
                    'value' => is_scalar($value) ? (string) $value : null,
                ];
            })
            ->filter(fn ($detail) => filled($detail['label']) && filled($detail['value']))
            ->values()
            ->all();
    }

    private function taskEmailDetails(Task $task, array $details = []): array
    {
        $task->loadMissing([
            'projectMilestone:id,name',
            'projectSprint:id,name',
            'currentAssignee:id,name',
        ]);

        $baseDetails = [
            'Task' => $task->name,
            'Milestone' => $task->projectMilestone?->name,
            'Sprint' => $task->projectSprint?->name,
            'Assignee' => $task->currentAssignee?->name,
        ];

        return array_merge($baseDetails, $details);
    }

    /**
     * Notify assigned approvers that a leave request was submitted.
     */
    public function notifyLeaveRequestCreated(LeaveRequest $leaveRequest): void
    {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        $userIds = collect($leaveRequest->assigned_to ?? [])
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return;
        }

        $requesterName =
            $leaveRequest->user?->name ?? 'A team member';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->requested_to_date?->format('d M Y');

        $message =
            "{$requesterName} submitted a {$leaveTypeName} request from {$fromDate} to {$toDate}.";

        $emailSubjectContext = [
            'type' => 'leave_request_submitted',
            'actor_id' => $leaveRequest->user_id
                ? (int) $leaveRequest->user_id
                : null,
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $userIds,
            'Leave Request Submitted',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            $leaveRequest->user_id
                ? (int) $leaveRequest->user_id
                : null,
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    /**
     * Notify assigned approvers when an employee updates
     * their pending leave request.
     */
    public function notifyLeaveRequestUpdated(LeaveRequest $leaveRequest, ?int $actorUserId = null): void
    {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        $userIds = collect($leaveRequest->assigned_to ?? [])
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return;
        }

        $requesterName =
            $leaveRequest->user?->name ?? 'A team member';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->requested_to_date?->format('d M Y');

        $message =
            "{$requesterName} updated their {$leaveTypeName} request from {$fromDate} to {$toDate}.";

        $emailSubjectContext = [
            'type' => 'leave_request_updated',
            'actor_id' => $actorUserId
                ?? ($leaveRequest->user_id
                    ? (int) $leaveRequest->user_id
                    : null),
            'actor_name' => $requesterName,
        ];

        $this->sendToMany(
            $userIds,
            'Leave Request Updated',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            $actorUserId
                ?? ($leaveRequest->user_id
                    ? (int) $leaveRequest->user_id
                    : null),
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    /**
     * Notify the employee when an approver updates
     * their leave request but keeps it pending.
     */
    public function notifyLeaveRequestReviewUpdated(LeaveRequest $leaveRequest, User $reviewer): void
    {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        if (! $leaveRequest->user_id) {
            return;
        }

        $employeeName =
            $leaveRequest->user?->name ?? 'A team member';

        $reviewerName =
            $reviewer->name ?? 'The approver';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->requested_to_date?->format('d M Y');

        $message =
            "{$reviewerName} updated your {$leaveTypeName} leave request from {$fromDate} to {$toDate}. The request is still pending approval.";

        $emailSubjectContext = [
            'type' => 'leave_request_review_updated',
            'actor_id' => (int) $reviewer->id,
            'actor_name' => $reviewerName,
        ];

        $this->sendToMany(
            [(int) $leaveRequest->user_id],
            'Leave Request Updated',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            (int) $reviewer->id,
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    /**
     * Notify the employee when their leave request is approved.
     */
    public function notifyLeaveRequestApproved(LeaveRequest $leaveRequest, User $reviewer): void
    {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        if (! $leaveRequest->user_id) {
            return;
        }

        $reviewerName =
            $reviewer->name ?? 'The approver';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->approved_from_date
            ? $leaveRequest->approved_from_date->format('d M Y')
            : $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->approved_to_date
            ? $leaveRequest->approved_to_date->format('d M Y')
            : $leaveRequest->requested_to_date?->format('d M Y');

        $approvedDuration =
            $leaveRequest->approved_duration !== null
            ? number_format(
                (float) $leaveRequest->approved_duration,
                2
            )
            : number_format(
                (float) $leaveRequest->duration,
                2
            );

        $paidDays =
            $leaveRequest->paid_days !== null
            ? number_format(
                (float) $leaveRequest->paid_days,
                2
            )
            : '0.00';

        $unpaidDays =
            $leaveRequest->unpaid_days !== null
            ? number_format(
                (float) $leaveRequest->unpaid_days,
                2
            )
            : '0.00';

        $message =
            "{$reviewerName} approved your {$leaveTypeName} leave request from {$fromDate} to {$toDate}. "
            ."Approved duration: {$approvedDuration} days. "
            ."Paid: {$paidDays} days. "
            ."Unpaid: {$unpaidDays} days.";

        $emailSubjectContext = [
            'type' => 'leave_request_approved',
            'actor_id' => (int) $reviewer->id,
            'actor_name' => $reviewerName,
        ];

        $this->sendToMany(
            [(int) $leaveRequest->user_id],
            'Leave Request Approved',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            (int) $reviewer->id,
            null,
            $this->leaveEmailDetails(
                $leaveRequest,
                true
            ),
            $emailSubjectContext
        );
    }

    /**
     * Notify the employee when their leave request is rejected.
     */
    public function notifyLeaveRequestRejected(LeaveRequest $leaveRequest, User $reviewer): void
    {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        if (! $leaveRequest->user_id) {
            return;
        }

        $reviewerName =
            $reviewer->name ?? 'The approver';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->requested_to_date?->format('d M Y');

        $comment =
            $leaveRequest->approver_comment
            ?? '-';

        $message =
            "{$reviewerName} rejected your {$leaveTypeName} leave request from {$fromDate} to {$toDate}.";

        if ($comment !== '-') {
            $message .= " Comment: {$comment}";
        }

        $emailSubjectContext = [
            'type' => 'leave_request_rejected',
            'actor_id' => (int) $reviewer->id,
            'actor_name' => $reviewerName,
        ];

        $this->sendToMany(
            [(int) $leaveRequest->user_id],
            'Leave Request Rejected',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            (int) $reviewer->id,
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    /**
     * Notify relevant users when a leave request is cancelled.
     *
     * Rules:
     * - If the requester cancels their own leave:
     *   Notify assigned approvers/reporting persons.
     *
     * - If an approver, manager, or Super Admin cancels the leave:
     *   Notify the employee who requested the leave.
     */
    public function notifyLeaveRequestCancelled(
        LeaveRequest $leaveRequest,
        ?int $actorUserId = null
    ): void {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name',
        ]);

        $requesterId = (int) $leaveRequest->user_id;

        if (! $requesterId) {
            return;
        }

        $actorId = (int) ($actorUserId ?? 0);

        /*
        * Determine the recipient based on
        * who cancelled the leave request.
        */
        if ($actorId === $requesterId) {
            /*
            * Employee cancelled their own leave.
            *
            * Notify assigned reporting persons,
            * managers, or approvers.
            */
            $recipientIds = collect(
                $leaveRequest->assigned_to ?? []
            )
                ->filter()
                ->map(fn ($userId) => (int) $userId)
                ->reject(
                    fn ($userId) => $userId === $actorId
                )
                ->unique()
                ->values()
                ->all();
        } else {
            /*
            * Manager, reporting person, or Super Admin
            * cancelled the employee's leave.
            *
            * Notify only the employee who requested it.
            */
            $recipientIds = [$requesterId];
        }

        if ($recipientIds === []) {
            return;
        }

        $requesterName =
            $leaveRequest->user?->name ?? 'A team member';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        /*
        * Get the name of the person who cancelled
        * the leave request.
        */
        $actor = $actorId
            ? User::query()
                ->select(['id', 'name'])
                ->find($actorId)
            : null;

        $actorName =
            $actor?->name ?? $requesterName;

        /*
        * Create a different message depending
        * on who cancelled the request.
        */
        if ($actorId === $requesterId) {
            $message =
                "{$requesterName} cancelled their {$leaveTypeName} leave request.";
        } else {
            $message =
                "{$actorName} cancelled {$requesterName}'s {$leaveTypeName} leave request.";
        }

        $emailSubjectContext = [
            'type' => 'leave_request_cancelled',
            'actor_id' => $actorId ?: null,
            'actor_name' => $actorName,
        ];

        $this->sendToMany(
            $recipientIds,
            'Leave Request Cancelled',
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            $actorId ?: null,
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    /**
     * Build email details for a leave request.
     *
     * When the request has been approved, use the final approved
     * dates/duration and include paid/unpaid days.
     */
    protected function leaveEmailDetails(LeaveRequest $leaveRequest, bool $approved = false): array
    {
        $fromDate = $approved && $leaveRequest->approved_from_date
            ? $leaveRequest->approved_from_date
            : $leaveRequest->requested_from_date;

        $toDate = $approved && $leaveRequest->approved_to_date
            ? $leaveRequest->approved_to_date
            : $leaveRequest->requested_to_date;

        $duration = $approved
            && $leaveRequest->approved_duration !== null
            ? $leaveRequest->approved_duration
            : $leaveRequest->duration;

        $details = [
            'Employee' => $leaveRequest->user?->name ?? '-',

            'Leave Type' => $leaveRequest->leaveType?->name ?? '-',

            'Type' => $leaveRequest->type === 'half_day'
                ? 'Half Day'
                : 'Full Day',

            'From Date' => $fromDate?->format('d M Y') ?? '-',

            'To Date' => $toDate?->format('d M Y') ?? '-',

            'Duration' => number_format(
                (float) $duration,
                2
            ).' days',

            'Reason' => $leaveRequest->reason ?? '-',
        ];

        /*
     * Paid/unpaid values are relevant after approval.
     */
        if ($approved) {
            $details['Paid Days'] =
                $leaveRequest->paid_days !== null
                ? number_format(
                    (float) $leaveRequest->paid_days,
                    2
                ).' days'
                : '0.00 days';

            $details['Unpaid Days'] =
                $leaveRequest->unpaid_days !== null
                ? number_format(
                    (float) $leaveRequest->unpaid_days,
                    2
                ).' days'
                : '0.00 days';
        }

        return $details;
    }

    /**
     * Notify the employee when an approver reviews their leave request.
     *
     * Supported actions:
     * - update
     * - approve
     * - reject
     */
    public function notifyLeaveRequestReviewed(
        LeaveRequest $leaveRequest,
        User $reviewer,
        string $action
    ): void {
        switch ($action) {
            case 'update':
                $this->notifyLeaveRequestReviewUpdated(
                    $leaveRequest,
                    $reviewer
                );
                break;

            case 'approve':
                $this->notifyLeaveRequestApproved(
                    $leaveRequest,
                    $reviewer
                );
                break;

            case 'reject':
                $this->notifyLeaveRequestRejected(
                    $leaveRequest,
                    $reviewer
                );
                break;

            default:
                throw new \InvalidArgumentException(
                    "Unsupported leave request review action: {$action}"
                );
        }
    }

    /**
     * Notify an employee when leave is marked for them
     * from the Attendance Sheet.
     *
     * The leave is created and approved by a manager,
     * reporting person, or Super Admin.
     *
     * For leave types that require supporting documents,
     * the employee is informed that the documents must
     * be provided after the leave is marked.
     */
    public function notifyLeaveMarkedFromAttendance(
        LeaveRequest $leaveRequest,
        User $actor
    ): void {
        $leaveRequest->loadMissing([
            'user:id,name',
            'leaveType:id,name,is_file_upload_required',
        ]);

        if (! $leaveRequest->user_id) {
            return;
        }

        $employee = $leaveRequest->user;

        if (! $employee) {
            return;
        }

        $actorName =
            $actor->name ?? 'The administrator';

        $leaveTypeName =
            $leaveRequest->leaveType?->name ?? 'Leave';

        $fromDate =
            $leaveRequest->requested_from_date?->format('d M Y');

        $toDate =
            $leaveRequest->requested_to_date?->format('d M Y');

        /*
        * Base notification message.
        */
        $message =
            "{$actorName} marked {$leaveTypeName} leave for you "
            ."from {$fromDate} to {$toDate}.";

        /*
        * Check whether the leave type requires
        * a supporting document.
        *
        * Attachment is not required when the leave
        * is initially marked from the Attendance Sheet.
        * The employee is informed to provide it later.
        */
        if (
            $leaveRequest->leaveType?->is_file_upload_required
        ) {
            $message .=
                ' Please provide the required supporting '
                ."documents for {$leaveTypeName} by uploading "
                .'them to the leave request.';
        }

        /*
        * Set the email subject context.
        */
        $emailSubjectContext = [
            'type' => 'leave_marked_from_attendance',
            'notification_outcome' => $leaveRequest->leaveType?->is_file_upload_required
                ? 'action_required'
                : 'information',
            'actor_id' => (int) $actor->id,
            'actor_name' => $actorName,
            'action_recipient_ids' => $leaveRequest->leaveType?->is_file_upload_required
                ? [(int) $leaveRequest->user_id]
                : [],
        ];

        /*
        * Use a different notification title when
        * supporting documents are required.
        */
        $notificationTitle =
            $leaveRequest->leaveType?->is_file_upload_required
            ? 'Leave Marked - Supporting Documents Required'
            : 'Leave Marked from Attendance';

        /*
        * Send the notification and email to the
        * employee for whom the leave was marked.
        */
        $this->sendToMany(
            [(int) $leaveRequest->user_id],
            $notificationTitle,
            $message,
            route(
                'leave-requests.show',
                $leaveRequest
            ),
            UserNotificationSetting::LEAVE_REQUEST,
            (int) $actor->id,
            null,
            $this->leaveEmailDetails($leaveRequest),
            $emailSubjectContext
        );
    }

    public function getMeetingInvolvedRecipientIds(Meeting $meeting): array
    {
        $meeting->loadMissing(['participants', 'organizer', 'addedBy']);

        $userIds = [];

        if ($meeting->organizer_id) {
            $userIds[] = (int) $meeting->organizer_id;
        }

        if ($meeting->added_by) {
            $userIds[] = (int) $meeting->added_by;
        }

        foreach ($meeting->participants as $participant) {
            if (! $participant->is_external && $participant->user_id) {
                $userIds[] = (int) $participant->user_id;
            }
        }

        return collect($userIds)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function getMeetingDurationString(Meeting $meeting): string
    {
        if (! $meeting->start_at || ! $meeting->end_at) {
            return 'N/A';
        }

        $totalMinutes = (int) $meeting->start_at->diffInMinutes($meeting->end_at);
        if ($totalMinutes <= 0) {
            return 'N/A';
        }

        if ($totalMinutes < 60) {
            return "{$totalMinutes} mins";
        }

        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        if ($minutes === 0) {
            return $hours.' '.($hours > 1 ? 'hours' : 'hour');
        }

        return "{$hours}h {$minutes}m";
    }

    private function getMeetingStartTimeString(Meeting $meeting): string
    {
        if (! $meeting->start_at) {
            return 'N/A';
        }

        $dateFormat = config('constants.date_format');
        $timeFormat = config('constants.time_format');

        return $meeting->start_at->format($dateFormat.' '.$timeFormat);
    }

    public function notifyMeetingAssigned(Meeting $meeting, ?User $actor = null, ?array $specificUserIds = null): void
    {
        $recipientIds = $specificUserIds !== null
            ? $this->normalizeUserIds($specificUserIds)
            : $this->getMeetingInvolvedRecipientIds($meeting);

        if ($recipientIds === []) {
            return;
        }
        $dateFormat = config('constants.date_format');
        $timeFormat = config('constants.time_format');

        $actorName = $actor?->name ?? 'A team member';
        $startTimeStr = $this->getMeetingStartTimeString($meeting);
        $durationStr = $this->getMeetingDurationString($meeting);

        $title = 'Meeting Assigned';
        $message = "{$actorName} scheduled meeting '{$meeting->title}' starting at {$startTimeStr} (Duration: {$durationStr}).";
        $url = route('meetings.index');

        $emailSubjectContext = [
            'type' => 'meeting_assigned',
            'actor_id' => $actor?->id ? (int) $actor->id : null,
            'actor_name' => $actorName,
            'task_name' => $meeting->title,
        ];

        $emailDetails = [
            'Meeting' => $meeting->title,
            'Organizer' => $meeting->organizer?->name ?? 'N/A',
            'Start Time' => $startTimeStr,
            'Duration' => $durationStr,
            'End Time' => $meeting->end_at ? $meeting->end_at->format($dateFormat.' '.$timeFormat) : 'N/A',
            'Location' => $meeting->meetingLocation?->name ?? ($meeting->location_details ?: 'N/A'),
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::MEETING_ASSIGNED,
            $actor?->id ? (int) $actor->id : null,
            $meeting->project_id ? (int) $meeting->project_id : null,
            $emailDetails,
            $emailSubjectContext
        );
    }

    public function notifyMeetingDeleted(Meeting $meeting, ?User $actor = null): void
    {
        $recipientIds = $this->getMeetingInvolvedRecipientIds($meeting);

        if ($recipientIds === []) {
            return;
        }

        $dateFormat = config('constants.date_format');
        $timeFormat = config('constants.time_format');

        $actorName = $actor?->name ?? 'A team member';
        $startTimeStr = $this->getMeetingStartTimeString($meeting);
        $durationStr = $this->getMeetingDurationString($meeting);

        $title = 'Meeting Deleted';
        $message = "{$actorName} deleted meeting '{$meeting->title}' (was scheduled for {$startTimeStr}).";
        $url = route('meetings.index');

        $emailSubjectContext = [
            'type' => 'meeting_deleted',
            'actor_id' => $actor?->id ? (int) $actor->id : null,
            'actor_name' => $actorName,
            'task_name' => $meeting->title,
        ];

        $emailDetails = [
            'Meeting' => $meeting->title,
            'Organizer' => $meeting->organizer?->name ?? 'N/A',
            'Scheduled Time' => $startTimeStr,
            'Duration' => $durationStr,
            'Location' => $meeting->meetingLocation?->name ?? ($meeting->location_details ?: 'N/A'),
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::MEETING_ASSIGNED,
            $actor?->id ? (int) $actor->id : null,
            $meeting->project_id ? (int) $meeting->project_id : null,
            $emailDetails,
            $emailSubjectContext
        );
    }

    public function notifyMeetingParticipantRemoved(Meeting $meeting, int|array $userIds, ?User $actor = null): void
    {
        $recipientIds = $this->normalizeUserIds($userIds);

        if ($recipientIds === []) {
            return;
        }

        $dateFormat = config('constants.date_format');
        $timeFormat = config('constants.time_format');

        $actorName = $actor?->name ?? 'A team member';
        $startTimeStr = $this->getMeetingStartTimeString($meeting);
        $durationStr = $this->getMeetingDurationString($meeting);

        $title = 'Removed from Meeting';
        $message = "{$actorName} removed you from meeting '{$meeting->title}'.";
        $url = route('meetings.index');

        $emailSubjectContext = [
            'type' => 'meeting_removed',
            'actor_id' => $actor?->id ? (int) $actor->id : null,
            'actor_name' => $actorName,
            'task_name' => $meeting->title,
        ];

        $emailDetails = [
            'Meeting' => $meeting->title,
            'Organizer' => $meeting->organizer?->name ?? 'N/A',
            'Start Time' => $startTimeStr,
            'Duration' => $durationStr,
            'End Time' => $meeting->end_at ? $meeting->end_at->format($dateFormat.' '.$timeFormat) : 'N/A',
            'Location' => $meeting->meetingLocation?->name ?? ($meeting->location_details ?: 'N/A'),
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::MEETING_ASSIGNED,
            $actor?->id ? (int) $actor->id : null,
            $meeting->project_id ? (int) $meeting->project_id : null,
            $emailDetails,
            $emailSubjectContext
        );
    }

    public function notifyMeetingStatusChanged(Meeting $meeting, ?User $actor = null, string $oldStatus = '', string $newStatus = ''): void
    {
        $recipientIds = $this->getMeetingInvolvedRecipientIds($meeting);

        if ($recipientIds === []) {
            return;
        }

        $actorName = $actor?->name ?? 'A team member';
        $startTimeStr = $this->getMeetingStartTimeString($meeting);
        $durationStr = $this->getMeetingDurationString($meeting);

        $title = 'Meeting Status Changed';
        $message = "{$actorName} changed meeting '{$meeting->title}' status from {$oldStatus} to {$newStatus} (Starts: {$startTimeStr}, Duration: {$durationStr}).";
        $url = route('meetings.index');

        $emailSubjectContext = [
            'type' => 'meeting_status_change',
            'actor_id' => $actor?->id ? (int) $actor->id : null,
            'actor_name' => $actorName,
            'task_name' => $meeting->title,
        ];

        $emailDetails = [
            'Meeting' => $meeting->title,
            'Status' => "{$oldStatus} to {$newStatus}",
            'Start Time' => $startTimeStr,
            'Duration' => $durationStr,
            'Organizer' => $meeting->organizer?->name ?? 'N/A',
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::MEETING_STATUS_CHANGE,
            $actor?->id ? (int) $actor->id : null,
            $meeting->project_id ? (int) $meeting->project_id : null,
            $emailDetails,
            $emailSubjectContext
        );
    }

    public function notifyMeetingReminder(Meeting $meeting): bool
    {
        $recipientIds = $this->getMeetingInvolvedRecipientIds($meeting);

        if ($recipientIds === []) {
            return false;
        }

        $minutesBefore = (int) config('constants.meeting_reminder_notification_min', 10);
        $startTimeStr = $this->getMeetingStartTimeString($meeting);
        $durationStr = $this->getMeetingDurationString($meeting);

        $title = 'Upcoming Meeting Reminder';
        $message = "Reminder: Meeting '{$meeting->title}' starts in {$minutesBefore} minutes at {$startTimeStr} (Duration: {$durationStr}).";
        $url = route('meetings.index');

        $emailSubjectContext = [
            'type' => 'meeting_reminder',
            'task_name' => $meeting->title,
        ];

        $emailDetails = [
            'Meeting' => $meeting->title,
            'Start Time' => $startTimeStr,
            'Duration' => $durationStr,
            'Location' => $meeting->meetingLocation?->name ?? ($meeting->location_details ?: 'N/A'),
            'Organizer' => $meeting->organizer?->name ?? 'N/A',
        ];

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            $url,
            UserNotificationSetting::MEETING_REMINDER,
            null,
            $meeting->project_id ? (int) $meeting->project_id : null,
            $emailDetails,
            $emailSubjectContext
        );

        return true;
    }

    public function notifyTaskRequestCancelled(
        Task $task,
        User $cancelledBy
    ): void {
        $task->loadMissing([
            'project:id,name',
            'currentAssignee:id,name',
        ]);

        $taskName = $task->name ?? 'Task';
        $projectName = $task->project?->name ?? 'Project';
        $cancelledByName = $cancelledBy->name ?? 'A team member';

        $requesterId = $task->current_assignee_id
            ? (int) $task->current_assignee_id
            : null;

        if (! $requesterId) {
            return;
        }

        /*
        * If requester cancelled their own request,
        * notify the related approver/reporting users.
        *
        * If a Super Admin cancelled it,
        * notify the requester.
        */
        if ((int) $cancelledBy->id === $requesterId) {
            $recipientIds = $task->getRelatedUsers()
                ->pluck('id')
                ->filter()
                ->reject(
                    fn ($userId) => (int) $userId === (int) $cancelledBy->id
                )
                ->unique()
                ->values()
                ->all();

            if ($recipientIds === []) {
                return;
            }

            $message = "{$cancelledByName} cancelled the task request '{$taskName}' in '{$projectName}'.";

            $this->sendToMany(
                $recipientIds,
                'Task Request Cancelled',
                $message,
                route('tasks.edit', $task),
                UserNotificationSetting::TASK_REQUEST,
                (int) $cancelledBy->id,
                $task->project_id ? (int) $task->project_id : null,
                $this->taskEmailDetails($task, [
                    'Request Type' => 'Task Request',
                    'Status' => 'Cancelled',
                    'Cancelled By' => $cancelledByName,
                    'Cancellation Reason' => $task->cancellation_reason,
                ]),
                [
                    'type' => 'task_request_cancelled',
                    'actor_id' => (int) $cancelledBy->id,
                    'actor_name' => $cancelledByName,
                ]
            );

            return;
        }

        /*
        * Manager / Super Admin cancelled the request.
        * Notify the requester.
        */
        $message = "{$cancelledByName} cancelled your task request '{$taskName}' in '{$projectName}'.";

        if (filled($task->cancellation_reason)) {
            $message .= ' Reason: '.trim($task->cancellation_reason);
        }

        $this->send(
            $requesterId,
            'Task Request Cancelled',
            $message,
            route('tasks.edit', $task),
            UserNotificationSetting::TASK_REQUEST,
            (int) $cancelledBy->id,
            $task->project_id ? (int) $task->project_id : null,
            $this->taskEmailDetails($task, [
                'Request Type' => 'Task Request',
                'Status' => 'Cancelled',
                'Cancelled By' => $cancelledByName,
                'Cancellation Reason' => $task->cancellation_reason,
            ]),
            [
                'type' => 'task_request_cancelled',
                'actor_id' => (int) $cancelledBy->id,
                'actor_name' => $cancelledByName,
                'assignee_id' => $requesterId,
                'assignee_name' => $task->currentAssignee?->name ?? 'Unknown User',
            ]
        );
    }

    /**
     * Notify accessible PMS administrator users when a ticket is created.
     */
    public function notifyTicketCreated(Ticket $ticket, Model $actor): void
    {
        $ticket->loadMissing([
            'project:id,name',
            'category:id,name',
            'status:id,name',
        ]);

        $recipientIds = $this->getTicketAccessibleRecipientIds($ticket, $actor);

        if ($recipientIds === []) {
            return;
        }

        $actorName = $this->ticketActorName($actor);
        $actorUserId = $actor instanceof User ? (int) $actor->getKey() : null;
        $ticketNumber = $ticket->ticket_number ?? ('#'.$ticket->getKey());
        $subject = $ticket->subject ?? 'Ticket';
        $projectName = $ticket->project?->name ?? 'Project';

        $this->sendToMany(
            $recipientIds,
            'New Ticket Created',
            "{$actorName} created ticket {$ticketNumber}: '{$subject}' in '{$projectName}'.",
            route('tickets.show', $ticket->getKey()),
            UserNotificationSetting::TICKET_CREATED,
            $actorUserId,
            $ticket->project_id ? (int) $ticket->project_id : null,
            [
                'Ticket' => "{$ticketNumber} - {$subject}",
                'Project' => $projectName,
                'Category' => $ticket->category?->name ?? '—',
                'Priority' => $ticket->priority_label,
                'Status' => $ticket->status?->name ?? 'Open',
                'Created By' => $actorName,
            ],
            [
                'type' => 'ticket_created',
                'actor_id' => $actorUserId,
                'actor_name' => $actorName,
                'ticket_number' => $ticketNumber,
                'ticket_subject' => $subject,
            ]
        );
    }

    /**
     * Notify accessible PMS administrator users when a ticket status changes.
     */
    public function notifyTicketStatusChanged(Ticket $ticket, Model $actor, string $oldStatus, string $newStatus): void
    {
        $ticket->loadMissing(['project:id,name']);

        $recipientIds = $this->getTicketAccessibleRecipientIds($ticket, $actor);

        if ($recipientIds === []) {
            return;
        }

        $actorName = $this->ticketActorName($actor);
        $actorUserId = $actor instanceof User ? (int) $actor->getKey() : null;
        $ticketNumber = $ticket->ticket_number ?? ('#'.$ticket->getKey());
        $subject = $ticket->subject ?? 'Ticket';
        $projectName = $ticket->project?->name ?? 'Project';

        $this->sendToMany(
            $recipientIds,
            'Ticket Status Updated',
            "{$actorName} changed ticket {$ticketNumber} ('{$subject}') status from {$oldStatus} to {$newStatus}.",
            route('tickets.show', $ticket->getKey()),
            UserNotificationSetting::TICKET_STATUS_CHANGED,
            $actorUserId,
            $ticket->project_id ? (int) $ticket->project_id : null,
            [
                'Ticket' => "{$ticketNumber} - {$subject}",
                'Project' => $projectName,
                'Status' => "{$oldStatus} to {$newStatus}",
                'Updated By' => $actorName,
            ],
            [
                'type' => 'ticket_status_changed',
                'actor_id' => $actorUserId,
                'actor_name' => $actorName,
                'ticket_number' => $ticketNumber,
                'ticket_subject' => $subject,
            ]
        );
    }

    /**
     * Notify accessible PMS administrator users when a reply or internal note is added to a ticket.
     */
    public function notifyTicketReply(Ticket $ticket, TicketMessage $messageRecord, Model $actor): void
    {
        $ticket->loadMissing(['project:id,name']);

        $recipientIds = $this->getTicketAccessibleRecipientIds($ticket, $actor);

        if ($recipientIds === []) {
            return;
        }

        $actorName = $this->ticketActorName($actor);
        $actorUserId = $actor instanceof User ? (int) $actor->getKey() : null;
        $ticketNumber = $ticket->ticket_number ?? ('#'.$ticket->getKey());
        $subject = $ticket->subject ?? 'Ticket';
        $projectName = $ticket->project?->name ?? 'Project';
        $isInternal = (bool) $messageRecord->is_internal;

        $title = $isInternal ? 'Ticket Internal Note Added' : "New Ticket Reply {$ticketNumber}";
        $message = $isInternal
            ? "{$actorName} added an internal note on ticket {$ticketNumber}: '{$subject}'."
            : "{$actorName} replied to ticket {$ticketNumber}: '{$subject}'.";

        $this->sendToMany(
            $recipientIds,
            $title,
            $message,
            route('tickets.show', $ticket->getKey()),
            UserNotificationSetting::TICKET_REPLY,
            $actorUserId,
            $ticket->project_id ? (int) $ticket->project_id : null,
            [
                'Ticket' => "{$ticketNumber} - {$subject}",
                'Project' => $projectName,
                'Type' => $isInternal ? 'Internal Note' : 'Public Reply',
                'Replied By' => $actorName,
            ],
            [
                'type' => 'ticket_reply',
                'actor_id' => $actorUserId,
                'actor_name' => $actorName,
                'ticket_number' => $ticketNumber,
                'ticket_subject' => $subject,
            ]
        );
    }

    /**
     * Resolve active PMS administrator user IDs who can access the given ticket via Ticket::scopeAccessibleBy().
     *
     * @return array<int, int>
     */
    private function getTicketAccessibleRecipientIds(Ticket $ticket, ?Model $actor = null): array
    {
        if ($ticket->trashed()) {
            return [];
        }

        $actorUserId = $actor instanceof User ? (int) $actor->getKey() : null;
        $recipientIds = [];

        User::query()
            ->active()
            ->where('delete_status', false)
            ->when($actorUserId !== null, fn (Builder $query) => $query->whereKeyNot($actorUserId))
            ->select(['id', 'is_super_admin', 'is_active', 'delete_status', 'deleted_at'])
            ->chunkById(100, function (Collection $users) use ($ticket, &$recipientIds): void {
                foreach ($users as $user) {
                    if (Ticket::query()->accessibleBy($user)->whereKey($ticket->getKey())->exists()) {
                        $recipientIds[] = (int) $user->getKey();
                    }
                }
            });

        return array_values(array_unique($recipientIds));
    }

    private function ticketActorName(Model $actor): string
    {
        if ($actor instanceof Customer) {
            return $actor->name ?? 'Customer';
        }

        return $actor->name ?? 'A team member';
    }
}
