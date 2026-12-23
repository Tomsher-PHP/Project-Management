<?php

namespace App\Mail;

use App\Mail\Concerns\UsesNotificationTheme;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeUserMail extends Mailable
{
    use UsesNotificationTheme;

    public $user;
    public $password;
    public $configuration;

    public function __construct($user, $password, $configuration = null)
    {
        $this->user = $user;
        $this->password = $password;
        $this->configuration = $configuration;
    }

    public function build()
    {
        $companyName = $this->configuration?->company_name ?? config('app.name', 'Our Company');

        return $this->subject($this->themedSubject($companyName))
            ->view('emails.welcome-user')
            ->with([
                'user' => $this->user,
                'password' => $this->password,
                'company' => $this->configuration,
                'notificationTheme' => $this->notificationTheme(),
            ]);
    }

    protected function notificationThemeEvent(): string
    {
        return 'welcome_user';
    }
}
