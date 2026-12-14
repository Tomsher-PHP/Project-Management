<?php

namespace App\Services;

use App\Models\User;
use App\Services\Contracts\CustomerImportHandlerInterface;

class CustomerImportService
{
    /**
     * Retrieve all configured import modules from customer_constants.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAllModules(): array
    {
        return config('customer_constants.customer_import_modules', []);
    }

    /**
     * Retrieve all enabled import modules.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getEnabledModules(): array
    {
        return array_filter($this->getAllModules(), function (array $module) {
            return !empty($module['enabled']);
        });
    }

    /**
     * Check whether the user is authorized for the given module definition.
     * Supports a single permission string, pipe-delimited string, or an array of permissions (OR logic).
     *
     * @param  \App\Models\User|null  $user
     * @param  array<string, mixed>  $module
     * @return bool
     */
    public function userHasModulePermission(?User $user, array $module): bool
    {
        if (!$user) {
            return false;
        }

        $permission = $module['permission'] ?? null;
        if (empty($permission)) {
            return true;
        }

        $permissions = is_array($permission)
            ? $permission
            : explode('|', (string) $permission);

        $permissions = array_values(array_filter(array_map('trim', $permissions)));

        if (empty($permissions)) {
            return true;
        }

        if (!empty($user->is_super_admin)) {
            return true;
        }

        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retrieve enabled import modules that the user is authorized to access.
     *
     * @param  \App\Models\User|null  $user
     * @return array<string, array<string, mixed>>
     */
    public function getAccessibleModules(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $enabled = $this->getEnabledModules();

        if (!$user) {
            return [];
        }

        return array_filter($enabled, function (array $module) use ($user) {
            return $this->userHasModulePermission($user, $module);
        });
    }

    /**
     * Check if the user has access to at least one import module.
     *
     * @param  \App\Models\User|null  $user
     * @return bool
     */
    public function hasAnyAccessibleModule(?User $user = null): bool
    {
        return count($this->getAccessibleModules($user)) > 0;
    }

    /**
     * Resolve a module definition by key if enabled and accessible to the user.
     *
     * @param  string|null  $moduleKey
     * @param  \App\Models\User|null  $user
     * @return array<string, mixed>|null
     */
    public function resolveModule(?string $moduleKey, ?User $user = null): ?array
    {
        if (empty($moduleKey)) {
            return null;
        }

        $accessibleModules = $this->getAccessibleModules($user);

        if (!isset($accessibleModules[$moduleKey])) {
            return null;
        }

        $module = $accessibleModules[$moduleKey];
        $module['key'] = $moduleKey;
        $module['has_template'] = $this->hasTemplate($moduleKey, $user);
        $module['template_download_name'] = $this->getTemplateDownloadFilename($moduleKey, $user);

        return $module;
    }

    /**
     * Get the default module key for the user (the first accessible module).
     *
     * @param  \App\Models\User|null  $user
     * @return string|null
     */
    public function getDefaultModuleKey(?User $user = null): ?string
    {
        $keys = array_keys($this->getAccessibleModules($user));

        return $keys[0] ?? null;
    }

    /**
     * Resolve the verified absolute path of a module's import template file.
     * Ensures the file exists within public_path and prevents directory traversal.
     *
     * @param  string|null  $moduleKey
     * @param  \App\Models\User|null  $user
     * @return string|null
     */
    public function getTemplateAbsolutePath(?string $moduleKey, ?User $user = null): ?string
    {
        if (empty($moduleKey)) {
            return null;
        }

        $accessibleModules = $this->getAccessibleModules($user);
        if (!isset($accessibleModules[$moduleKey])) {
            return null;
        }

        $module = $accessibleModules[$moduleKey];
        $relativePath = $module['template_path'] ?? null;

        if (empty($relativePath)) {
            return null;
        }

        $targetPath = public_path($relativePath);
        $realPath = realpath($targetPath);
        $realPublic = realpath(public_path());

        if (!$realPath || !$realPublic) {
            return null;
        }

        if (!str_starts_with($realPath, $realPublic) || !is_file($realPath)) {
            return null;
        }

        return $realPath;
    }

    /**
     * Get the user-friendly download filename for a module template.
     *
     * @param  string|null  $moduleKey
     * @param  \App\Models\User|null  $user
     * @return string|null
     */
    public function getTemplateDownloadFilename(?string $moduleKey, ?User $user = null): ?string
    {
        if (empty($moduleKey)) {
            return null;
        }

        $accessibleModules = $this->getAccessibleModules($user);
        if (!isset($accessibleModules[$moduleKey])) {
            return null;
        }

        $module = $accessibleModules[$moduleKey];

        return $module['template_filename'] ?? (isset($module['template_path']) ? basename($module['template_path']) : null);
    }

    /**
     * Check if a valid import template exists for the specified module.
     *
     * @param  string|null  $moduleKey
     * @param  \App\Models\User|null  $user
     * @return bool
     */
    public function hasTemplate(?string $moduleKey, ?User $user = null): bool
    {
        return $this->getTemplateAbsolutePath($moduleKey, $user) !== null;
    }

    /**
     * Resolve the module-specific customer import handler instance.
     *
     * @throws \InvalidArgumentException
     */
    public function resolveImportHandler(string $moduleKey): CustomerImportHandlerInterface
    {
        $enabled = $this->getEnabledModules();

        if (! isset($enabled[$moduleKey])) {
            throw new \InvalidArgumentException("Import module '{$moduleKey}' is not recognized or is disabled.");
        }

        $handlerClass = $enabled[$moduleKey]['handler_class'] ?? null;

        if (! $handlerClass || ! class_exists($handlerClass)) {
            throw new \InvalidArgumentException("No valid import handler class found for module '{$moduleKey}'.");
        }

        $handler = app($handlerClass);

        if (! $handler instanceof CustomerImportHandlerInterface) {
            throw new \InvalidArgumentException("Handler class '{$handlerClass}' must implement CustomerImportHandlerInterface.");
        }

        return $handler;
    }
}
