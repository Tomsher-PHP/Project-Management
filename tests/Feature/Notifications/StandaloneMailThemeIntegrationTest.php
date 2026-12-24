<?php

namespace Tests\Feature\Notifications;

use App\Mail\BroadcastPublishedMail;
use App\Mail\CustomerPortal\PasswordResetOtpMail as CustomerPortalPasswordResetOtpMail;
use App\Mail\MeetingExternalParticipantAssignedMail;
use App\Mail\MeetingExternalParticipantRemovedMail;
use App\Mail\MeetingExternalParticipantRescheduledMail;
use App\Mail\PasswordResetOtpMail;
use App\Mail\WelcomeUserMail;
use App\Models\Broadcast;
use App\Models\Configuration;
use App\Models\Meeting;
use App\Models\User;
use App\Services\NotificationThemeService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StandaloneMailThemeIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.name' => 'PMS',
            'app.url' => 'https://pms.example.test',
        ]);
    }

    #[DataProvider('broadcastPriorityProvider')]
    public function test_broadcast_mailable_resolves_theme_by_priority_and_matches_preview(
        int $priority,
        string $expectedEvent,
        string $expectedColor,
        string $expectedPrefix,
        bool $expectedActionRequired,
    ): void {
        $broadcast = new Broadcast([
            'title' => 'Quarterly Townhall',
            'content' => '<p>Join us on Friday.</p>',
            'priority' => $priority,
        ]);
        $broadcast->setRelation('attachments', collect());
        $broadcast->setRelation('category', null);

        $configuration = new Configuration(['company_name' => 'Acme Corp']);
        $configuration->setRelation('attachments', collect());

        $recipient = new User(['name' => 'Alex Mercer']);

        $mail = new BroadcastPublishedMail($broadcast, $recipient, $configuration);
        $expectedTheme = app(NotificationThemeService::class)->resolve(event: $expectedEvent);
        $content = $mail->content();
        $deliveredHtml = $mail->render();
        $previewHtml = view('emails.broadcasts.broadcast_email_preview', $content->with)->render();

        $this->assertSame($expectedColor, $content->with['notificationTheme']['color']);
        $this->assertSame($expectedActionRequired, $content->with['notificationTheme']['action_required']);
        $this->assertSame("PMS - {$expectedTheme['icon']} [{$expectedPrefix}] Quarterly Townhall", $mail->envelope()->subject);
        $this->assertSame($previewHtml, $deliveredHtml);
        $this->assertStringContainsString("data-notification-theme=\"{$expectedColor}\"", $deliveredHtml);
        $this->assertStringContainsString('Quarterly Townhall', $deliveredHtml);
    }

    /** @return array<string, array{int, string, string, string, bool}> */
    public static function broadcastPriorityProvider(): array
    {
        return [
            'normal broadcast' => [Broadcast::PRIORITY_NORMAL, 'broadcast_published', '#2563EB', 'Broadcast', false],
            'urgent broadcast' => [Broadcast::PRIORITY_URGENT, 'broadcast_urgent', '#DC2626', 'Urgent', true],
        ];
    }

    #[DataProvider('meetingMailableProvider')]
    public function test_meeting_external_mailables_resolve_expected_themes_and_render(
        string $type,
        string $expectedColor,
        string $expectedIcon,
        string $expectedPrefix,
        string $expectedBodyText,
    ): void {
        $originalMeeting = $this->makeMeeting('Architecture Sync', '2026-12-22 10:00:00', '2026-12-22 11:00:00');
        $newMeeting = $this->makeMeeting('Architecture Sync Updated', '2026-12-23 14:00:00', '2026-12-23 15:00:00');

        $mail = match ($type) {
            'assigned' => new MeetingExternalParticipantAssignedMail($originalMeeting, 'Jordan Lee'),
            'removed' => new MeetingExternalParticipantRemovedMail($originalMeeting, 'Jordan Lee'),
            'rescheduled' => new MeetingExternalParticipantRescheduledMail($originalMeeting, $newMeeting, 'Jordan Lee', 'Client conflict'),
        };

        $expectedTitle = $type === 'rescheduled' ? $newMeeting->title : $originalMeeting->title;
        $html = $mail->render();

        $this->assertSame("PMS - {$expectedIcon} [{$expectedPrefix}] {$expectedTitle}", $mail->envelope()->subject);
        $this->assertStringContainsString("data-notification-theme=\"{$expectedColor}\"", $html);
        $this->assertStringContainsString('Meeting Management', $html);
        $this->assertStringContainsString($expectedBodyText, $html);
    }

    /** @return array<string, array{string, string, string, string, string}> */
    public static function meetingMailableProvider(): array
    {
        return [
            'external assigned' => ['assigned', '#0891B2', '📨', 'Meeting Invitation', 'You have been invited as a participant'],
            'external removed' => ['removed', '#64748B', '➖', 'Meeting Update', 'You have been removed as a participant'],
            'external rescheduled' => ['rescheduled', '#7C3AED', '🔄', 'Meeting Rescheduled', 'has been rescheduled'],
        ];
    }

    public function test_welcome_user_mailable_uses_theme_and_excludes_password_from_subject(): void
    {
        $user = new User([
            'name' => 'Taylor Swift',
            'email' => 'taylor@example.test',
        ]);
        $configuration = new Configuration(['company_name' => 'Acme Corp']);
        $plainPassword = 'SuperSecretPassword!987';

        $mail = (new WelcomeUserMail($user, $plainPassword, $configuration))->build();
        $html = $mail->render();

        $this->assertSame('PMS - 👋 [Welcome] Acme Corp', $mail->subject);
        $this->assertStringNotContainsString($plainPassword, $mail->subject);
        $this->assertStringContainsString('data-notification-theme="#2563EB"', $html);
        $this->assertStringContainsString('Welcome to Acme Corp', $html);
        $this->assertStringContainsString($plainPassword, $html);
    }

    public function test_password_reset_otp_mailables_use_theme_and_exclude_otp_from_subjects(): void
    {
        $user = new User([
            'name' => 'Morgan Freeman',
            'email' => 'morgan@example.test',
        ]);
        $internalOtp = 482913;
        $internalMail = (new PasswordResetOtpMail($internalOtp, $user))->build();
        $internalHtml = $internalMail->render();

        $this->assertSame('PMS - 🔐 [Password Reset] OTP', $internalMail->subject);
        $this->assertStringNotContainsString((string) $internalOtp, $internalMail->subject);
        $this->assertStringContainsString('data-notification-theme="#EA580C"', $internalHtml);
        $this->assertStringContainsString((string) $internalOtp, $internalHtml);

        $portalOtp = '739204';
        $portalMail = new CustomerPortalPasswordResetOtpMail($portalOtp, 'Acme Portal Co', 15);
        $portalHtml = $portalMail->render();

        $this->assertSame(
            'PMS - 🔐 [Password Reset] Customer Portal – Password Reset Verification Code',
            $portalMail->envelope()->subject,
        );
        $this->assertStringNotContainsString($portalOtp, $portalMail->envelope()->subject);
        $this->assertStringContainsString('data-notification-theme="#EA580C"', $portalHtml);
        $this->assertStringContainsString($portalOtp, $portalHtml);
        $this->assertStringContainsString('Acme Portal Co', $portalHtml);
    }

    private function makeMeeting(string $title, string $start, string $end): Meeting
    {
        $meeting = new Meeting([
            'title' => $title,
            'start_at' => Carbon::parse($start),
            'end_at' => Carbon::parse($end),
            'url' => 'https://meet.example.test/room-1',
            'description' => 'Sync agenda',
        ]);
        $meeting->setRelation('meetingLocation', null);

        return $meeting;
    }
}
