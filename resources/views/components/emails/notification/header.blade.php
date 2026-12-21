@props([
    'title',
    'icon' => '🔔',
    'color' => '#64748B',
    'backgroundColor' => '#F8FAFC',
])

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%; border-collapse:separate; margin:0 0 16px;">
    <tr>
        <td bgcolor="{{ $backgroundColor }}" style="background-color:{{ $backgroundColor }}; border-left:4px solid {{ $color }}; border-radius:8px; padding:18px 20px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">
                <tr>
                    <td class="notification-icon-cell" width="46" valign="middle" style="width:46px; padding:0 14px 0 0; vertical-align:middle;">
                        <table role="presentation" width="46" cellpadding="0" cellspacing="0" border="0" style="width:46px; border-collapse:separate;">
                            <tr>
                                <td align="center" valign="middle" bgcolor="#FFFFFF" style="width:46px; height:46px; background-color:#ffffff; border:1px solid {{ $color }}; border-radius:23px; font-family:Arial, Helvetica, sans-serif; font-size:23px; line-height:46px; text-align:center; vertical-align:middle;">
                                    {{ $icon }}
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td valign="middle" style="vertical-align:middle;">
                        <h1 data-notification-title class="email-title" style="margin:0; font-family:Arial, Helvetica, sans-serif; font-size:24px; line-height:32px; font-weight:700; color:#101828; word-break:break-word; overflow-wrap:anywhere;">
                            {{ $title }}
                        </h1>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
