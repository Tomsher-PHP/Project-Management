<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\LeaveExternalRecipientNotification;
use App\Notifications\ProjectNotification;
use App\Notifications\TaskAssignedNotification;
use App\Services\NotificationThemeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationThemeIntegrationTest extends TestCase
{
    #[DataProvider('eventThemeProvider')]
    public function test_admin_notification_events_resolve_expected_themes(
        string $event,
        string $expectedColor,
        string $expectedModule,
    ): void {
        $theme = app(NotificationThemeService::class)->resolve(event: $event);

        $this->assertSame($expectedColor, $theme['color']);
        $this->assertSame($expectedModule, $theme['module']);
    }

    /** @return array<string, array{string, string, string}> */
    public static function eventThemeProvider(): array
    {
        return [
            'project created' => ['project_created', '#2563EB', 'Project Management'],
            'project assigned' => ['project_assigned', '#0891B2', 'Project Management'],
            'project removed' => ['project_unassigned', '#64748B', 'Project Management'],
            'project member status' => ['project_member_status_updated', '#7C3AED', 'Project Management'],
            'project member role' => ['project_member_role_updated', '#0891B2', 'Project Management'],
            'project status' => ['project_status_changed', '#7C3AED', 'Project Management'],
            'project stage' => ['project_stage_changed', '#7C3AED', 'Project Management'],
            'project timeline' => ['project_timeline_changed', '#7C3AED', 'Project Management'],
            'milestone timeline' => ['milestone_timeline_changed', '#7C3AED', 'Project Management'],
            'sprint timeline' => ['sprint_timeline_changed', '#7C3AED', 'Project Management'],
            'task assignment' => ['task_assignment', '#0891B2', 'Task Management'],
            'task status' => ['task_status_changed', '#7C3AED', 'Task Management'],
            'task timeline' => ['task_timeline_changed', '#7C3AED', 'Task Management'],
            'task timer stopped' => ['task_timer_stopped', '#DC2626', 'Task Management'],
            'task start reminder' => ['task_start_reminder', '#EA580C', 'Task Management'],
            'task request submitted' => ['task_request_submitted', '#EA580C', 'Requests & Approvals'],
            'task request approved' => ['task_request_approved', '#16A34A', 'Requests & Approvals'],
            'task request rejected' => ['task_request_rejected', '#DC2626', 'Requests & Approvals'],
            'task request cancelled' => ['task_request_cancelled', '#64748B', 'Requests & Approvals'],
            'time log submitted' => ['task_time_log_change_request_submitted', '#EA580C', 'Requests & Approvals'],
            'time log approved' => ['task_time_log_change_request_approved', '#16A34A', 'Requests & Approvals'],
            'time log rejected' => ['task_time_log_change_request_rejected', '#DC2626', 'Requests & Approvals'],
            'break submitted' => ['break_request_submitted', '#EA580C', 'Requests & Approvals'],
            'break approved' => ['break_request_approved', '#16A34A', 'Requests & Approvals'],
            'break rejected' => ['break_request_rejected', '#DC2626', 'Requests & Approvals'],
            'handoff submitted' => ['handoff_request_submitted', '#EA580C', 'Requests & Approvals'],
            'handoff assigned' => ['handoff_request_assigned', '#0891B2', 'Requests & Approvals'],
            'handoff noted' => ['handoff_request_noted', '#16A34A', 'Requests & Approvals'],
            'extension submitted' => ['task_time_extension_request_submitted', '#EA580C', 'Requests & Approvals'],
            'extension approved' => ['task_time_extension_request_approved', '#16A34A', 'Requests & Approvals'],
            'extension rejected' => ['task_time_extension_request_rejected', '#DC2626', 'Requests & Approvals'],
            'team assigned' => ['team_assigned', '#0891B2', 'Team & Shift'],
            'team removed' => ['team_removed', '#64748B', 'Team & Shift'],
            'shift scheduled' => ['shift_scheduled', '#0891B2', 'Team & Shift'],
            'appraisal assigned' => ['appraisal_assigned', '#0891B2', 'Appraisals'],
            'appraisal submitted' => ['appraisal_submitted', '#EA580C', 'Appraisals'],
            'meeting assigned' => ['meeting_assigned', '#0891B2', 'Meeting Management'],
            'meeting deleted' => ['meeting_deleted', '#64748B', 'Meeting Management'],
            'meeting removed' => ['meeting_removed', '#64748B', 'Meeting Management'],
            'meeting status' => ['meeting_status_change', '#7C3AED', 'Meeting Management'],
            'meeting reminder' => ['meeting_reminder', '#2563EB', 'Meeting Management'],
            'leave submitted' => ['leave_request_submitted', '#EA580C', 'Leave Management'],
            'leave updated' => ['leave_request_updated', '#EA580C', 'Leave Management'],
            'leave review' => ['leave_request_review_updated', '#7C3AED', 'Leave Management'],
            'leave approved' => ['leave_request_approved', '#16A34A', 'Leave Management'],
            'leave rejected' => ['leave_request_rejected', '#DC2626', 'Leave Management'],
            'leave cancelled' => ['leave_request_cancelled', '#64748B', 'Leave Management'],
            'leave from attendance' => ['leave_marked_from_attendance', '#EA580C', 'Leave Management'],
            'ticket created' => ['ticket_created', '#2563EB', 'Ticket Management'],
            'ticket status' => ['ticket_status_changed', '#7C3AED', 'Ticket Management'],
            'ticket reply' => ['ticket_reply', '#2563EB', 'Ticket Management'],
        ];
    }

    public function test_shared_outcomes_drive_theme_and_subject_without_text_inference(): void
    {
        config(['app.name' => 'PMS']);
        $service = app(NotificationThemeService::class);
        $theme = $service->resolve(
            settingKey: 'task_time_extension_request',
            context: ['type' => 'task_time_extension_request', 'outcome' => 'approved'],
        );

        $this->assertSame('#16A34A', $theme['color']);
        $this->assertSame(
            'PMS - ✅ [Time Extension Approved] Homepage Development',
            $service->formatSubject('Homepage Development', $theme),
        );
    }

    public function test_project_reminder_context_resolves_expired_theme_and_preserves_url(): void
    {
        config(['app.name' => 'PMS']);
        $notification = new ProjectNotification(
            title: 'Timeline Expired',
            message: 'The implementation timeline expired.',
            url: 'https://pms.example.test/projects/12/edit',
            channels: ['mail'],
            projectId: 12,
            notificationEvent: 'timeline_ending_soon',
            notificationSettingKey: 'timeline_ending_soon',
            notificationContext: ['reminder_occasion' => '1_day_after'],
        );

        $mail = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame('#DC2626', $mail->viewData['notificationTheme']['color']);
        $this->assertSame('https://pms.example.test/projects/12/edit', $mail->viewData['url']);
        $this->assertSame('PMS - ⚠️ [Timeline Expired]', $mail->subject);
    }

    public function test_task_assignment_action_badge_depends_on_recipient(): void
    {
        config(['app.name' => 'PMS']);
        $notification = new TaskAssignedNotification(
            title: 'Task Assigned',
            message: 'A task was assigned.',
            url: 'https://pms.example.test/tasks/99/edit',
            channels: ['mail', 'database'],
            userId: 20,
            projectId: 12,
            emailSubjectContext: [
                'type' => 'task_assignment',
                'notification_setting_key' => 'task_assigned',
                'actor_id' => 10,
                'actor_name' => 'Manager',
                'assignee_id' => 20,
                'assignee_name' => 'Developer',
                'task_name' => 'Homepage Development',
            ],
        );
        $assignee = $this->user(20, 'Developer');
        $observer = $this->user(30, 'Observer');

        $assigneeMail = $notification->toMail($assignee);
        $observerMail = $notification->toMail($observer);

        $this->assertTrue($assigneeMail->viewData['notificationTheme']['action_required']);
        $this->assertFalse($observerMail->viewData['notificationTheme']['action_required']);
        $this->assertSame($notification->via($assignee), ['mail', 'database']);
        $this->assertSame('https://pms.example.test/tasks/99/edit', $assigneeMail->viewData['url']);
        $this->assertStringStartsWith('PMS - 📌 [Task Assignment]', $assigneeMail->subject);
    }

    public function test_attendance_leave_and_external_recipients_use_explicit_action_overrides(): void
    {
        $employeeNotification = new TaskAssignedNotification(
            title: 'Leave Marked - Supporting Documents Required',
            message: 'Please upload supporting documents.',
            channels: ['mail'],
            emailSubjectContext: [
                'type' => 'leave_marked_from_attendance',
                'notification_setting_key' => 'leave_request',
                'action_recipient_ids' => [20],
            ],
        );
        $externalNotification = new LeaveExternalRecipientNotification(
            title: 'Leave Request Submitted',
            message: 'A leave request was submitted.',
            notificationContext: ['type' => 'leave_request_submitted'],
            notificationSettingKey: 'leave_request',
        );

        $employeeMail = $employeeNotification->toMail($this->user(20, 'Employee'));
        $observerMail = $employeeNotification->toMail($this->user(30, 'Observer'));
        $externalMail = $externalNotification->toMail(new AnonymousNotifiable);

        $this->assertTrue($employeeMail->viewData['notificationTheme']['action_required']);
        $this->assertFalse($observerMail->viewData['notificationTheme']['action_required']);
        $this->assertFalse($externalMail->viewData['notificationTheme']['action_required']);

        $informationTheme = app(NotificationThemeService::class)->resolve(
            event: 'leave_marked_from_attendance',
            context: ['notification_outcome' => 'information'],
        );

        $this->assertSame('#2563EB', $informationTheme['color']);
        $this->assertFalse($informationTheme['action_required']);
    }

    public function test_unmapped_event_uses_neutral_fallback_and_notifications_remain_queued(): void
    {
        $notification = new TaskAssignedNotification(
            title: 'Legacy Admin Notice',
            message: 'Legacy content.',
            channels: ['mail'],
            emailSubjectContext: [
                'type' => 'unmapped_legacy_event',
                'notification_setting_key' => 'unmapped_legacy_setting',
            ],
        );
        $mail = $notification->toMail($this->user(10, 'Recipient'));

        $this->assertSame('#64748B', $mail->viewData['notificationTheme']['color']);
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertInstanceOf(ShouldQueue::class, new ProjectNotification('Title', 'Message'));
        $this->assertInstanceOf(ShouldQueue::class, new LeaveExternalRecipientNotification('Title', 'Message'));
    }

    private function user(int $id, string $name): User
    {
        $user = new User(['name' => $name]);
        $user->id = $id;

        return $user;
    }
}
