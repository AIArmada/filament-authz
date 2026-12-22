<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Facades;

use AIArmada\FilamentAuthz\Authz;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Illuminate\Support\Collection getResources(?\Filament\Panel $panel = null)
 * @method static \Illuminate\Support\Collection getPages(?\Filament\Panel $panel = null)
 * @method static \Illuminate\Support\Collection getWidgets(?\Filament\Panel $panel = null)
 * @method static \Illuminate\Support\Collection getPanels(?\Filament\Panel $panel = null)
 * @method static list<string> getAllPermissions(?\Filament\Panel $panel = null)
 * @method static string|null getPagePermission(string $pageClass, ?\Filament\Panel $panel = null)
 * @method static string|null getWidgetPermission(string $widgetClass, ?\Filament\Panel $panel = null)
 * @method static array<string, string> getResourcePermissions(string $resourceClass, ?\Filament\Panel $panel = null)
 * @method static string getResourceSubject(string $resourceClass)
 * @method static string getResourcePermission(string $resourceClass, string $action)
 * @method static array<string, string> getCustomPermissions()
 * @method static string buildPermissionKey(string $subject, string $action)
 */
class FilamentAuthz extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Authz::class;
    }
}
