<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz;

use AIArmada\Authz\Features\Authorization\Authz as BaseAuthz;
use AIArmada\Authz\Services\PermissionKeyBuilder;
use AIArmada\Authz\Support\UserRoleChecker;
use AIArmada\Authz\Support\UserWildcardPermissions;
use AIArmada\FilamentAuthz\Services\EntityDiscoveryService;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Permission\PermissionRegistrar;

class Authz extends BaseAuthz
{
    /** @var array<string, Collection<int, mixed>> */
    protected array $discoveryCache = [];

    /** @var array<string, array<string, string|null>> */
    protected array $permissionCache = [];

    public function __construct(
        protected EntityDiscoveryService $discoveryService
    ) {
        parent::__construct(new PermissionKeyBuilder);
    }

    public function getResources(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();
        $key = $panel?->getId() ?? 'default';

        if (! isset($this->discoveryCache[$key . '_resources'])) {
            $this->discoveryCache[$key . '_resources'] = $this->discoveryService->discoverResourceEntities($panel);
        }

        /** @var Collection<int, array{type: string, class: class-string<resource>, subject: string, permissions: array<string, string>, actions: array<string, string>, label: string, model: class-string<Model>}> $resources */
        $resources = $this->discoveryCache[$key . '_resources'];

        return $resources;
    }

    public function getPages(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();
        $key = $panel?->getId() ?? 'default';

        if (! isset($this->discoveryCache[$key . '_pages'])) {
            $this->discoveryCache[$key . '_pages'] = $this->discoveryService->discoverPages($panel);
        }

        /** @var Collection<int, array{type: string, class: class-string<Page>, permission: string, label: string}> $pages */
        $pages = $this->discoveryCache[$key . '_pages'];

        return $pages;
    }

    public function getWidgets(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();
        $key = $panel?->getId() ?? 'default';

        if (! isset($this->discoveryCache[$key . '_widgets'])) {
            $this->discoveryCache[$key . '_widgets'] = $this->discoveryService->discoverWidgets($panel);
        }

        /** @var Collection<int, array{type: string, class: class-string<Widget>, permission: string, label: string}> $widgets */
        $widgets = $this->discoveryCache[$key . '_widgets'];

        return $widgets;
    }

    public function getPanels(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();
        $key = $panel?->getId() ?? 'default';

        if (! isset($this->discoveryCache[$key . '_panels'])) {
            $this->discoveryCache[$key . '_panels'] = $this->discoveryService->discoverPanels($panel);
        }

        /** @var Collection<int, array{type: string, class: class-string<Panel>, id: string, permission: string, label: string}> $panels */
        $panels = $this->discoveryCache[$key . '_panels'];

        return $panels;
    }

    /** @return list<string> */
    public function getAllPermissions(?Panel $panel = null): array
    {
        $permissions = [];

        foreach ($this->getResources($panel) as $resource) {
            $permissions = array_merge($permissions, array_keys($resource['permissions']));
        }

        foreach ($this->getPages($panel) as $page) {
            $permissions[] = $page['permission'];
        }

        foreach ($this->getWidgets($panel) as $widget) {
            $permissions[] = $widget['permission'];
        }

        foreach ($this->getPanels($panel) as $p) {
            $permissions[] = $p['permission'];
        }

        $permissions = array_merge($permissions, array_keys($this->getCustomPermissions()));

        return array_values(array_unique($permissions));
    }

    public function getPagePermission(string $pageClass, ?Panel $panel = null): ?string
    {
        $cacheKey = $pageClass . '_' . ($panel?->getId() ?? 'default');

        if (array_key_exists($cacheKey, $this->permissionCache['page'] ?? [])) {
            return $this->permissionCache['page'][$cacheKey];
        }

        $page = $this->getPages($panel)->first(fn (array $p): bool => $p['class'] === $pageClass);

        $permission = $page['permission'] ?? null;
        $this->permissionCache['page'][$cacheKey] = $permission;

        return $permission;
    }

    public function getWidgetPermission(string $widgetClass, ?Panel $panel = null): ?string
    {
        $cacheKey = $widgetClass . '_' . ($panel?->getId() ?? 'default');

        if (array_key_exists($cacheKey, $this->permissionCache['widget'] ?? [])) {
            return $this->permissionCache['widget'][$cacheKey];
        }

        $widget = $this->getWidgets($panel)->first(fn (array $w): bool => $w['class'] === $widgetClass);

        $permission = $widget['permission'] ?? null;
        $this->permissionCache['widget'][$cacheKey] = $permission;

        return $permission;
    }

    /** @return array<string, string> */
    public function getResourcePermissions(string $resourceClass, ?Panel $panel = null): array
    {
        $resource = $this->getResources($panel)->first(fn (array $r): bool => $r['class'] === $resourceClass);

        return $resource['permissions'] ?? [];
    }

    /** @param class-string<resource> $resourceClass */
    public function getResourceSubject(string $resourceClass): string
    {
        return $this->discoveryService->getResourceSubject($resourceClass);
    }

    /** @param class-string<resource> $resourceClass */
    public function getResourcePermission(string $resourceClass, string $action): string
    {
        return $this->discoveryService->getResourcePermission($resourceClass, $action);
    }

    public function clearCache(): void
    {
        parent::clearCache();
        $this->discoveryCache = [];
        $this->permissionCache = [];
    }

    public function clearRequestCaches(): void
    {
        $this->discoveryCache = [];
        $this->permissionCache = [];
        app(PermissionRegistrar::class)->clearPermissionsCollection();
        UserRoleChecker::flushGlobalRoleCache();
        UserWildcardPermissions::flushCache();
    }
}
