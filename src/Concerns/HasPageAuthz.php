<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Concerns;

use AIArmada\CommerceSupport\Authorization\FilamentGate;
use AIArmada\FilamentAuthz\Facades\FilamentAuthz;
use Filament\Facades\Filament;

/**
 * Add this trait to Filament Pages to enforce permission checks.
 *
 * This trait automatically checks if the current user has the required
 * permission to access the page. Super admin users bypass all checks.
 *
 * Features:
 * - Uses discovered permissions (not hardcoded names)
 * - Uses the request-scoped discovery cache for performance
 * - Super admin bypass built-in via Gate::before
 * - Falls back gracefully if permission not found
 *
 * @example
 * ```php
 * class SettingsPage extends Page
 * {
 *     use HasPageAuthz;
 * }
 * ```
 *
 * The page will require the permission: `page.settingsPage` (canonical `kebab(subject) + separator + camel(action)`)
 */
trait HasPageAuthz
{
    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return false;
        }

        $permission = static::getAuthzPermission();

        if ($permission === null) {
            return parent::canAccess();
        }

        return FilamentGate::allowsFor($user, $permission);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && parent::shouldRegisterNavigation();
    }

    /**
     * Get the permission for this page from discovered entities.
     */
    public static function getAuthzPermission(): ?string
    {
        $customPermission = static::authzPermission();

        if (is_string($customPermission) && $customPermission !== '') {
            return $customPermission;
        }

        return FilamentAuthz::getPagePermission(static::class);
    }

    /**
     * Override to use a custom permission key.
     */
    public static function authzPermission(): ?string
    {
        return null;
    }
}
