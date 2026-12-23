<?php

namespace App\Mail\CustomerPortal;

use App\Mail\Concerns\UsesNotificationTheme;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetOtpMail extends Mailable
{
    use Queueable, SerializesModels, UsesNotificationTheme;

    public function __construct(
        public readonly string $otp,
        public readonly string $companyName,
        public readonly int $expiryMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->themedSubject('Customer Portal – Password Reset Verification Code'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer-portal.password-reset-otp',
            with: [
                'otp' => $this->otp,
                'companyName' => $this->companyName,
                'expiryMinutes' => $this->expiryMinutes,
                'appName' => config('app.name', 'Project Management'),
                'notificationTheme' => $this->notificationTheme(),
            ],
        );
    }

    protected function notificationThemeEvent(): string
    {
        return 'password_reset_otp';
    }
}
