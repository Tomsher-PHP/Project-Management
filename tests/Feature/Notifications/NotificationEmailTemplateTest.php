<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\DailyShiftHoursShortNotification;
use App\Notifications\LeaveExternalRecipientNotification;
use App\Notifications\ProjectNotification;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class NotificationEmailTemplateTest extends TestCase
{
    public function test_shared_layout_supports_custom_category_label_and_branding(): void
    {
        config([
            'app.name' => 'Acme Project Suite',
            'app.url' => 'https://pms.example.test',
        ]);

        $html = Blade::render(<<<'BLADE'
            @extends('emails.layouts.notification')
            @section('email_title', 'Portal Update')
            @section('preheader', 'Your project status changed.')
            @section('category_label', 'CUSTOMER PORTAL')
            @section('content')
                <p>Portal body content</p>
            @endsection
        BLADE);

        $this->assertStringContainsString('Acme Project Suite', $html);
        $this->assertStringContainsString(url(config('assets.icons.logo')), $html);
        $this->assertStringContainsString('CUSTOMER PORTAL', $html);
        $this->assertStringContainsString('Portal body content', $html);
        $this->assertStringContainsString('This is an automated system notification.', $html);
        $this->assertStringContainsString('All rights reserved.', $html);
    }

    public function test_admin_notification_template_renders_all_sections_and_multiline_content(): void
    {
        config([
            'app.name' => 'PMS Workspace',
            'app.url' => 'https://pms.example.test',
        ]);

        $notifiable = new User(['name' => 'Sarah Connor']);

        $html = view('emails.notifications.custom', [
            'title' => 'Task Assigned to You',
            'notifiable' => $notifiable,
            'messageText' => "First line of message.\nSecond line of message.",
            'url' => 'https://pms.example.test/tasks/42',
            'details' => [
                ['label' => 'Project', 'value' => 'Apollo Redesign'],
                ['label' => 'Notes', 'value' => "Line A\nLine B"],
            ],
        ])->render();

        $this->assertStringContainsString('System', $html);
        $this->assertStringContainsString('Information Only', $html);
        $this->assertStringContainsString('PMS Workspace', $html);
        $this->assertStringContainsString(url(config('assets.icons.logo')), $html);
        $this->assertStringContainsString('Task Assigned to You', $html);
        $this->assertStringContainsString('Dear Sarah Connor,', $html);
        $this->assertStringContainsString("First line of message.<br />\nSecond line of message.", $html);
        $this->assertStringContainsString('Notification Details', $html);
        $this->assertStringContainsString('Project', $html);
        $this->assertStringContainsString('Apollo Redesign', $html);
        $this->assertStringContainsString("Line A<br />\nLine B", $html);
        $this->assertStringContainsString('https://pms.example.test/tasks/42', $html);
        $this->assertStringContainsString('View Details &rarr;', $html);
        $this->assertStringContainsString('If you have any questions regarding this notification, please contact our support team.', $html);
        $this->assertStringContainsString('PMS Workspace Team', $html);
    }

    public function test_optional_details_and_action_button_are_omitted_when_empty(): void
    {
        $notifiable = new User(['name' => 'Alex Mercer']);

        $html = view('emails.notifications.custom', [
            'title' => 'Minimal Notice',
            'notifiable' => $notifiable,
            'messageText' => 'No details and no URL.',
            'url' => null,
            'details' => [],
        ])->render();

        $this->assertStringNotContainsString('Notification Details', $html);
        $this->assertStringNotContainsString('View Details', $html);
        $this->assertStringContainsString('Dear Alex Mercer,', $html);
        $this->assertStringContainsString('No details and no URL.', $html);
    }

    public function test_untrusted_html_and_special_characters_are_escaped(): void
    {
        $notifiable = new User(['name' => '<script>alert("name")</script>']);

        $html = view('emails.notifications.custom', [
            'title' => 'Alert <img src=x onerror=alert(1)>',
            'notifiable' => $notifiable,
            'messageText' => "Hello <b>bold</b>\n<script>alert('msg')</script>",
            'url' => 'https://pms.example.test/tasks/1',
            'details' => [
                ['label' => '<script>label</script>', 'value' => "<svg onload=alert(1)>\nSafe line"],
            ],
        ])->render();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertStringNotContainsString('<svg onload=alert(1)>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);

        $this->assertStringContainsString('&lt;script&gt;alert(&quot;name&quot;)&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;label&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;svg onload=alert(1)&gt;', $html);
    }

    public function test_all_existing_notification_classes_render_redesigned_template(): void
    {
        $user = new User(['name' => 'Jordan Lee']);
        $user->id = 10;

        $taskMail = (new TaskAssignedNotification(
            title: 'Task Assigned',
            message: 'You have been assigned to Build API.',
            url: 'https://pms.example.test/tasks/99',
            channels: ['mail'],
            userId: 5,
            projectId: 12,
            emailDetails: [
                ['label' => 'Task', 'value' => 'Build API'],
            ],
        ))->toMail($user);

        $taskHtml = view($taskMail->view, array_merge($taskMail->viewData, ['notifiable' => $user]))->render();

        $this->assertStringContainsString('Dear Jordan Lee,', $taskHtml);
        $this->assertStringContainsString('Build API', $taskHtml);

        $projectMail = (new ProjectNotification(
            title: 'Hosting Expiry',
            message: 'Hosting expires in 7 days.',
            url: 'https://pms.example.test/projects/12',
            channels: ['mail'],
            projectId: 12,
            emailDetails: [
                ['label' => 'Domain', 'value' => 'example.com'],
            ],
        ))->toMail($user);

        $projectHtml = view($projectMail->view, array_merge($projectMail->viewData, ['notifiable' => $user]))->render();

        $this->assertStringContainsString('Dear Jordan Lee,', $projectHtml);
        $this->assertStringContainsString('example.com', $projectHtml);

        $shiftMail = (new DailyShiftHoursShortNotification(
            employee: $user,
            workDate: '2026-12-06',
            shiftName: 'Morning Shift',
            shiftTimeRange: '09:00 - 18:00',
            requiredSeconds: 28800,
            workedSeconds: 25200,
            shortSeconds: 3600,
        ))->toMail($user);

        $shiftHtml = $shiftMail->render();

        $this->assertStringContainsString('Daily Shift Hours Not Completed', $shiftHtml);
        $this->assertStringContainsString('09:00 - 18:00', $shiftHtml);

        $leaveHtml = (new LeaveExternalRecipientNotification(
            title: 'Leave Approved',
            message: 'Jordan Lee leave request has been approved.',
            url: null,
            emailDetails: [
                ['label' => 'Dates', 'value' => '2026-12-10 to 2026-12-12'],
            ],
        ))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringContainsString('Dear User,', $leaveHtml);
        $this->assertStringContainsString('2026-12-10 to 2026-12-12', $leaveHtml);
    }
}
