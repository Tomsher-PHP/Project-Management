<?php

namespace Tests\Unit;

use App\Notifications\DailyShiftHoursShortNotification;
use App\Notifications\TaskAssignedNotification;
use App\Services\NotificationThemeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationThemeServiceTest extends TestCase
{
    private NotificationThemeService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(NotificationThemeService::class);
    }

    public function test_explicit_event_has_priority_over_setting_and_notification_class(): void
    {
        $theme = $this->service->resolve(
            event: 'break_request_rejected',
            settingKey: 'shift_scheduled',
            notification: TaskAssignedNotification::class,
        );

        $this->assertSame('#DC2626', $theme['color']);
        $this->assertSame('Break Work Request Rejected', $theme['title']);
    }

    public function test_subject_context_type_is_treated_as_an_explicit_event(): void
    {
        $theme = $this->service->resolve(
            settingKey: 'break_request',
            context: ['subject_context_type' => 'break_request_approved'],
        );

        $this->assertSame('#16A34A', $theme['color']);
    }

    public function test_shared_context_type_uses_its_structured_outcome(): void
    {
        $theme = $this->service->resolve(
            context: [
                'type' => 'break_request',
                'outcome' => 'rejected',
            ],
        );

        $this->assertSame('Break Work Request Rejected', $theme['title']);
        $this->assertSame('#DC2626', $theme['color']);
    }

    public function test_runtime_setting_has_priority_over_notification_class(): void
    {
        $theme = $this->service->resolve(
            settingKey: 'meeting_status_change',
            notification: DailyShiftHoursShortNotification::class,
        );

        $this->assertSame('Meeting Status Changed', $theme['title']);
        $this->assertSame('#7C3AED', $theme['color']);
    }

    public function test_known_notification_class_is_used_when_event_and_setting_are_absent(): void
    {
        $theme = $this->service->resolve(
            notification: DailyShiftHoursShortNotification::class,
        );

        $this->assertSame('Daily Shift Hours Not Completed', $theme['title']);
        $this->assertSame('#DC2626', $theme['color']);
    }

    public function test_unknown_inputs_use_the_default_neutral_theme(): void
    {
        $theme = $this->service->resolve(
            event: 'unknown_event',
            settingKey: 'unknown_setting',
            notification: self::class,
        );

        $this->assertSame('Notification', $theme['title']);
        $this->assertSame('#64748B', $theme['color']);
        $this->assertFalse($theme['action_required']);
    }

    public function test_shift_aliases_resolve_to_the_same_theme(): void
    {
        $assigned = $this->service->resolve(settingKey: 'shift_assigned');
        $scheduled = $this->service->resolve(settingKey: 'shift_scheduled');

        $this->assertSame($scheduled, $assigned);
        $this->assertSame('Shift Scheduled', $assigned['title']);
    }

    #[DataProvider('sharedRequestOutcomeProvider')]
    public function test_shared_request_keys_resolve_outcome_specific_themes(
        string $outcome,
        string $expectedColor,
        bool $actionRequired,
    ): void {
        $theme = $this->service->resolve(
            settingKey: 'break_request',
            context: ['outcome' => $outcome],
        );

        $this->assertSame($expectedColor, $theme['color']);
        $this->assertSame($actionRequired, $theme['action_required']);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function sharedRequestOutcomeProvider(): array
    {
        return [
            'submitted' => ['submitted', '#EA580C', true],
            'approved' => ['approved', '#16A34A', false],
            'rejected' => ['rejected', '#DC2626', false],
            'cancelled' => ['cancelled', '#64748B', false],
        ];
    }

    public function test_status_completion_assignment_and_expiry_outcomes_use_required_colours(): void
    {
        $this->assertSame(
            '#7C3AED',
            $this->service->resolve(settingKey: 'task_status_changed', context: ['outcome' => 'status_changed'])['color']
        );
        $this->assertSame(
            '#16A34A',
            $this->service->resolve(settingKey: 'task_status_changed', context: ['outcome' => 'completed'])['color']
        );
        $this->assertSame(
            '#0891B2',
            $this->service->resolve(settingKey: 'project_assigned', context: ['outcome' => 'reassigned'])['color']
        );
        $this->assertSame(
            '#EA580C',
            $this->service->resolve(settingKey: 'hosting_ending_soon', context: ['occasion' => 'days_before_5'])['color']
        );
        $this->assertSame(
            '#DC2626',
            $this->service->resolve(settingKey: 'hosting_ending_soon', context: ['occasion' => '1_day_after'])['color']
        );
    }

    public function test_structured_context_is_not_inferred_from_subject_text(): void
    {
        $theme = $this->service->resolve(
            settingKey: 'break_request',
            context: ['subject' => 'Break request rejected'],
        );

        $this->assertSame('#EA580C', $theme['color']);
        $this->assertSame('Break Work Request', $theme['title']);
    }

    public function test_format_subject_preserves_information_and_application_prefix(): void
    {
        $theme = $this->service->resolve(event: 'project_created');

        $subject = $this->service->formatSubject(
            'PMS - New project Alpha for ACME',
            $theme,
            'PMS',
        );

        $this->assertSame('PMS - 📁 [Project Created] New project Alpha for ACME', $subject);
    }

    public function test_format_subject_does_not_duplicate_existing_theme_or_application_prefix(): void
    {
        $theme = $this->service->resolve(event: 'project_created');

        $subject = $this->service->formatSubject(
            'PMS - Project Created: Alpha',
            $theme,
            'PMS',
        );

        $this->assertSame('PMS - 📁 [Project Created] Alpha', $subject);
    }

    public function test_format_subject_can_omit_a_new_application_prefix(): void
    {
        $theme = $this->service->resolve(event: 'ticket_reply');

        $subject = $this->service->formatSubject(
            'A customer replied to ticket #42',
            $theme,
            'PMS',
            false,
        );

        $this->assertSame('💬 [Ticket Reply] A customer replied to ticket #42', $subject);
    }

    public function test_recipient_action_requirement_can_be_overridden(): void
    {
        $contextOverride = $this->service->resolve(
            event: 'task_request_approved',
            context: ['recipient_action_required' => true],
        );
        $explicitOverride = $this->service->resolve(
            event: 'task_request_submitted',
            context: ['recipient_action_required' => true],
            actionRequired: false,
        );

        $this->assertTrue($contextOverride['action_required']);
        $this->assertFalse($explicitOverride['action_required']);
    }

    public function test_blade_attributes_return_the_stable_theme_contract(): void
    {
        $attributes = $this->service->attributesForBlade(event: 'ticket_status_changed');

        $this->assertSame([
            'module',
            'title',
            'icon',
            'color',
            'background_color',
            'subject_prefix',
            'action_required',
        ], array_keys($attributes));
        $this->assertSame('#7C3AED', $attributes['color']);
    }
}
