<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Services\NotificationThemeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationEmailThemeRenderingTest extends TestCase
{
    private NotificationThemeService $themeService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.name' => 'PMS Workspace',
            'app.url' => 'https://pms.example.test',
        ]);

        $this->themeService = app(NotificationThemeService::class);
    }

    #[DataProvider('primaryThemeProvider')]
    public function test_primary_notification_theme_samples_render(
        ?string $event,
        string $expectedColor,
        string $expectedBackground,
        string $expectedModule,
        string $expectedBadge,
    ): void {
        $theme = $this->themeService->resolve(event: $event);
        $html = $this->renderNotification($theme, 'Sample Notification');

        $this->assertStringContainsString("background-color:{$expectedBackground}", $html);
        $this->assertStringContainsString("border-left:4px solid {$expectedColor}", $html);
        $this->assertStringContainsString("background-color:{$expectedColor}", $html);
        $this->assertStringContainsString($theme['icon'], $html);
        $this->assertStringContainsString($expectedModule, $html);
        $this->assertStringContainsString($expectedBadge, $html);
        $this->assertSame(1, substr_count($html, 'data-notification-title'));
    }

    /** @return array<string, array{?string, string, string, string, string}> */
    public static function primaryThemeProvider(): array
    {
        return [
            'default neutral' => [null, '#64748B', '#F8FAFC', 'System', 'Information Only'],
            'blue creation' => ['project_created', '#2563EB', '#EFF6FF', 'Project Management', 'Information Only'],
            'purple status change' => ['project_status_changed', '#7C3AED', '#F5F3FF', 'Project Management', 'Information Only'],
            'orange action required' => ['task_request_submitted', '#EA580C', '#FFF7ED', 'Requests &amp; Approvals', 'Action Required'],
            'green approval' => ['task_request_approved', '#16A34A', '#F0FDF4', 'Requests &amp; Approvals', 'Information Only'],
            'red rejection' => ['task_request_rejected', '#DC2626', '#FEF2F2', 'Requests &amp; Approvals', 'Information Only'],
            'teal assignment' => ['task_assigned', '#0891B2', '#ECFEFF', 'Task Management', 'Action Required'],
            'grey cancellation' => ['task_request_cancelled', '#64748B', '#F8FAFC', 'Requests &amp; Approvals', 'Information Only'],
        ];
    }

    public function test_notification_without_theme_attributes_uses_neutral_fallback(): void
    {
        $html = $this->renderNotification(null, 'Legacy Notification');

        $this->assertStringContainsString('🔔', $html);
        $this->assertStringContainsString('System', $html);
        $this->assertStringContainsString('Information Only', $html);
        $this->assertStringContainsString('background-color:#F8FAFC', $html);
        $this->assertStringContainsString('border-left:4px solid #64748B', $html);
    }

    public function test_partial_theme_attributes_are_completed_by_neutral_fallback(): void
    {
        $html = $this->renderNotification([
            'icon' => '🧪',
            'color' => '#2563EB',
        ], 'Partial Theme');

        $this->assertStringContainsString('🧪', $html);
        $this->assertStringContainsString('background-color:#F8FAFC', $html);
        $this->assertStringContainsString('System', $html);
    }

    public function test_notification_without_url_omits_cta_button(): void
    {
        $theme = $this->themeService->resolve(event: 'task_request_submitted');
        $html = $this->renderNotification($theme, 'Review Required', null);

        $this->assertStringNotContainsString('View Details', $html);
        $this->assertStringNotContainsString('<a href=', $html);
        $this->assertStringContainsString('Action Required', $html);
    }

    public function test_existing_content_details_and_action_url_are_preserved(): void
    {
        $theme = $this->themeService->resolve(event: 'task_assigned');
        $html = $this->renderNotification(
            $theme,
            'Task Assigned to You',
            'https://pms.example.test/tasks/42',
        );

        $this->assertStringContainsString('Dear Theme Tester,', $html);
        $this->assertStringContainsString('This is the original notification message.', $html);
        $this->assertStringContainsString('Notification Details', $html);
        $this->assertStringContainsString('Apollo', $html);
        $this->assertStringContainsString('https://pms.example.test/tasks/42', $html);
        $this->assertStringContainsString('View Details &rarr;', $html);
    }

    /** @param array<string, mixed>|null $theme */
    private function renderNotification(
        ?array $theme,
        string $title,
        ?string $url = 'https://pms.example.test/notifications/1',
    ): string {
        $data = [
            'title' => $title,
            'notifiable' => new User(['name' => 'Theme Tester']),
            'messageText' => 'This is the original notification message.',
            'url' => $url,
            'details' => [
                ['label' => 'Project', 'value' => 'Apollo'],
            ],
        ];

        if ($theme !== null) {
            $data['theme'] = $theme;
        }

        return view('emails.notifications.custom', $data)->render();
    }
}
