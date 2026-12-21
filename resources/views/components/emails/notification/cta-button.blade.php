@props([
    'url',
    'label' => 'View Details',
    'color' => '#64748B',
])

<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px; border-collapse:separate;">
    <tr>
        <td align="center" bgcolor="{{ $color }}" style="background-color:{{ $color }}; border-radius:6px;">
            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; padding:12px 22px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:20px; font-weight:700; color:#ffffff; text-decoration:none; border-radius:6px;">
                {{ $label }} &rarr;
            </a>
        </td>
    </tr>
</table>
