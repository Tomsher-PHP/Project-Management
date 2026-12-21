@props([
    'module' => 'System',
    'color' => '#64748B',
    'backgroundColor' => '#F8FAFC',
])

<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table; border-collapse:separate; margin:0 8px 8px 0; vertical-align:top;">
    <tr>
        <td bgcolor="{{ $backgroundColor }}" style="background-color:{{ $backgroundColor }}; border:1px solid {{ $color }}; border-radius:999px; padding:4px 10px; font-family:Arial, Helvetica, sans-serif; font-size:11px; line-height:14px; font-weight:700; letter-spacing:0.04em; text-transform:uppercase; color:{{ $color }}; white-space:nowrap;">
            {{ $module }}
        </td>
    </tr>
</table>
