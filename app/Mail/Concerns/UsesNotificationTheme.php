<?php

namespace App\Mail\Concerns;

use App\Services\NotificationThemeService;

trait UsesNotificationTheme
{
    /**
     * Return the explicit event used to resolve this mail's theme.
     */
    abstract protected function notificationThemeEvent(): string;

    /** @return array<string, mixed> */
    public function notificationTheme(): array
    {
        return app(NotificationThemeService::class)->attributesForBlade(
            event: $this->notificationThemeEvent(),
            notification: $this,
            context: $this->notificationThemeContext(),
            actionRequired: $this->notificationActionRequired(),
        );
    }

    protected function themedSubject(string $context): string
    {
        $theme = $this->notificationTheme();

        return app(NotificationThemeService::class)->formatSubject($context, $theme);
    }

    /** @return array<string, mixed> */
    protected function notificationThemeContext(): array
    {
        return [];
    }

    protected function notificationActionRequired(): ?bool
    {
        return null;
    }
}
