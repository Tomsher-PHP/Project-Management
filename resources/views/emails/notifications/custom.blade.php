@extends('emails.layouts.notification')

@section('email_title', $title)

@section('preheader', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) ($messageText ?? ''))), 120))

@section('content')
    @php
        $themeService = app(\App\Services\NotificationThemeService::class);
        $themeContext = isset($notificationContext) && is_array($notificationContext)
            ? $notificationContext
            : [];
        $resolvedTheme = $themeService->resolve(
            event: isset($notificationEvent) && is_string($notificationEvent) ? $notificationEvent : null,
            settingKey: isset($notificationSettingKey) && is_string($notificationSettingKey) ? $notificationSettingKey : null,
            notification: isset($notification) && (is_object($notification) || is_string($notification)) ? $notification : null,
            context: $themeContext,
            actionRequired: isset($actionRequired) && is_bool($actionRequired) ? $actionRequired : null,
        );
        $providedTheme = [];

        if (isset($notificationTheme) && is_array($notificationTheme)) {
            $providedTheme = $notificationTheme;
        } elseif (isset($theme) && is_array($theme)) {
            $providedTheme = $theme;
        }

        $providedTheme = array_filter(
            $providedTheme,
            static fn ($value) => $value !== null && $value !== ''
        );
        $notificationTheme = array_replace($resolvedTheme, $providedTheme);
    @endphp

    <x-emails.notification.header
        :title="$title"
        :icon="$notificationTheme['icon']"
        :color="$notificationTheme['color']"
        :background-color="$notificationTheme['background_color']"
    />

    <div style="margin:0 0 8px; font-size:0; line-height:0;">
        <x-emails.notification.module-badge
            :module="$notificationTheme['module']"
            :color="$notificationTheme['color']"
            :background-color="$notificationTheme['background_color']"
        />
        <x-emails.notification.action-badge
            :action-required="(bool) $notificationTheme['action_required']"
            :color="$notificationTheme['color']"
            :background-color="$notificationTheme['background_color']"
        />
    </div>

    <p style="margin:0 0 14px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; font-weight:700; color:#101828; word-break:break-word;">
        Dear {{ $notifiable->name ?? 'User' }},
    </p>

    <div style="margin:0 0 22px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; color:#475467; word-break:break-word; overflow-wrap:anywhere;">
        {!! nl2br(e($messageText ?? '')) !!}
    </div>

    @if (!empty($details))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; background-color:#f8fafb; border:1px solid #e4e7ec; border-radius:8px; margin-bottom:24px;">
            <tr>
                <td style="padding:16px 18px;">
                    <h2 style="margin:0 0 10px; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:18px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; color:#101828;">
                        Notification Details
                    </h2>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-collapse:collapse;">
                        @foreach ($details as $detail)
                            <tr>
                                <td class="email-detail-label" style="width:34%; padding:9px 12px 9px 0; {{ ! $loop->last ? 'border-bottom:1px solid #e4e7ec;' : '' }} font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top; word-break:break-word;">
                                    {{ $detail['label'] }}
                                </td>
                                <td class="email-detail-value" style="width:66%; padding:9px 0; {{ ! $loop->last ? 'border-bottom:1px solid #e4e7ec;' : '' }} font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top; word-break:break-word; overflow-wrap:anywhere;">
                                    {!! nl2br(e($detail['value'])) !!}
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
    @endif

    @if (!empty($url))
        <x-emails.notification.cta-button
            :url="$url"
            :label="isset($actionLabel) && is_string($actionLabel) ? $actionLabel : 'View Details'"
            :color="$notificationTheme['color']"
        />
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-top:1px solid #e4e7ec;">
        <tr>
            <td style="padding-top:20px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; color:#475467;">
                <p style="margin:0 0 16px;">
                    If you have any questions regarding this notification, please contact our support team.
                </p>
                <p style="margin:0; color:#101828;">
                    Kind regards,<br>
                    <strong>{{ config('app.name') }} Team</strong>
                </p>
            </td>
        </tr>
    </table>
@endsection
