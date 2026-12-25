@extends('emails.layouts.notification')

@section('email_title', $notificationTheme['title'] ?? 'Extended Continuous Working Session')

@section('preheader')
    {{ $employee->name }} has been working continuously for {{ $continuousDurationFormatted }} on {{ $taskName }}.
@endsection

@section('content')
    <x-emails.notification.theme-summary :theme="$notificationTheme" />

    <p style="margin:0 0 14px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; font-weight:700; color:#101828; word-break:break-word;">
        Hello {{ $employee->name }},
    </p>

    <div style="margin:0 0 22px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; color:#475467; word-break:break-word; overflow-wrap:anywhere;">
        <p style="margin:0 0 12px;">
            This is a friendly reminder that your task timer has been running continuously for
            <strong>{{ $continuousDurationFormatted }}</strong>, which exceeds the configured threshold of
            <strong>{{ $thresholdFormatted }}</strong>.
        </p>
        <p style="margin:0;">
            If you are still actively working, please consider taking a short break to rest and recharge.
            If you have already finished your work for the day, please remember to stop your running task timer.
        </p>
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; background-color:#f8fafb; border:1px solid #e4e7ec; border-radius:8px; margin-bottom:24px;">
        <tr>
            <td style="padding:16px 18px;">
                <h2 style="margin:0 0 10px; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:18px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; color:#101828;">
                    Session Summary
                </h2>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-collapse:collapse;">
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Employee
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top; word-break:break-word;">
                            {{ $employee->name }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Current Task
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top; word-break:break-word;">
                            {{ $taskName }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Project
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top; word-break:break-word;">
                            {{ $projectName }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Session Started At
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top;">
                            {{ $sessionStartedAtFormatted }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Continuous Duration
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; border-bottom:1px solid #e4e7ec; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top;">
                            {{ $continuousDurationFormatted }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-detail-label" style="width:36%; padding:9px 12px 9px 0; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; font-weight:700; color:#344054; vertical-align:top;">
                            Configured Threshold
                        </td>
                        <td class="email-detail-value" style="width:64%; padding:9px 0; font-family:Arial, Helvetica, sans-serif; font-size:13px; line-height:20px; color:#475467; vertical-align:top;">
                            {{ $thresholdFormatted }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @if (!empty($actionUrl))
        <x-emails.notification.cta-button
            :url="$actionUrl"
            label="View Task in PMS"
            :color="$notificationTheme['color']"
        />
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-top:1px solid #e4e7ec;">
        <tr>
            <td style="padding-top:20px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; color:#475467;">
                <p style="margin:0 0 16px;">
                    Your reporting manager has been copied on this reminder for visibility.
                </p>
                <p style="margin:0; color:#101828;">
                    Kind regards,<br>
                    <strong>{{ config('app.name') }} Team</strong>
                </p>
            </td>
        </tr>
    </table>
@endsection
