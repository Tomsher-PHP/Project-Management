@extends('emails.layouts.notification')

@section('email_title', $title)

@section('preheader', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) ($messageText ?? ''))), 120))

@section('category_label', 'CUSTOMER PORTAL')

@section('content')
    <h1 class="email-title" style="margin:0 0 16px; font-family:Arial, Helvetica, sans-serif; font-size:24px; line-height:32px; font-weight:700; color:#101828; word-break:break-word;">
        {{ $title }}
    </h1>

    <p style="margin:0 0 14px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:24px; font-weight:700; color:#101828; word-break:break-word;">
        Dear {{ $notifiable->name ?? 'Customer' }},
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
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;">
            <tr>
                <td align="center" style="background-color:#088749; border-radius:6px;">
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; padding:12px 22px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:20px; font-weight:700; color:#ffffff; text-decoration:none; border-radius:6px;">
                        {{ $actionLabel ?? 'View Details' }} &rarr;
                    </a>
                </td>
            </tr>
        </table>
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
