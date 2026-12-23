@props([
    'theme' => [],
    'title' => null,
])

@php
    $defaultTheme = config('notification_themes.default', [
        'module' => 'System',
        'title' => 'Notification',
        'icon' => '🔔',
        'color' => '#64748B',
        'background_color' => '#F8FAFC',
        'action_required' => false,
    ]);
    $providedTheme = is_array($theme)
        ? array_filter($theme, static fn ($value) => $value !== null && $value !== '')
        : [];
    $resolvedTheme = array_replace($defaultTheme, $providedTheme);
    $resolvedTitle = filled($title) ? $title : $resolvedTheme['title'];
@endphp

<div data-notification-theme="{{ $resolvedTheme['color'] }}">
    <x-emails.notification.header
        :title="$resolvedTitle"
        :icon="$resolvedTheme['icon']"
        :color="$resolvedTheme['color']"
        :background-color="$resolvedTheme['background_color']"
    />

    <div style="margin:0 0 8px; font-size:0; line-height:0;">
        <x-emails.notification.module-badge
            :module="$resolvedTheme['module']"
            :color="$resolvedTheme['color']"
            :background-color="$resolvedTheme['background_color']"
        />
        <x-emails.notification.action-badge
            :action-required="(bool) $resolvedTheme['action_required']"
            :color="$resolvedTheme['color']"
            :background-color="$resolvedTheme['background_color']"
        />
    </div>
</div>
