<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Services;

use AIArmada\CommerceSupport\Authorization\PermissionCatalog;
use AIArmada\CommerceSupport\Authorization\PermissionKey;
use AIArmada\FilamentAuthz\Concerns\HasPageAuthz;
use AIArmada\FilamentAuthz\Concerns\HasWidgetAuthz;
use AIArmada\FilamentAuthz\Support\PanelExclusions;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EntityDiscoveryService
{
    public function __construct(
        protected PermissionCatalog $permissionCatalog
    ) {}

    /**
     * @return Collection<int, array{type: string, class: class-string, permission: string, label: string}>
     */
    public function discover(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();

        if ($panel === null) {
            return collect();
        }

        return collect()
            ->merge($this->discoverResources($panel))
            ->merge($this->discoverPages($panel))
            ->merge($this->discoverWidgets($panel))
            ->merge($this->discoverPanels($panel));
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<resource>, permission: string, label: string}>
     */
    public function discoverResources(?Panel $panel = null): Collection
    {
        return $this->discoverResourceEntities($panel)
            ->flatMap(static fn (array $resource): array => collect($resource['permissions'])
                ->map(static fn (string $actionLabel, string $permission): array => [
                    'type' => 'resource',
                    'class' => $resource['class'],
                    'permission' => $permission,
                    'label' => $resource['label'] . ' - ' . $actionLabel,
                ])
                ->values()
                ->all());
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<resource>, subject: string, permissions: array<string, string>, actions: array<string, string>, label: string, model: class-string<Model>}>
     */
    public function discoverResourceEntities(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();

        if ($panel === null) {
            return collect();
        }

        $excludedResources = PanelExclusions::resolve($panel, 'resources');

        return collect($panel->getResources())
            ->filter(fn (string $resource): bool => ! in_array($resource, $excludedResources, true))
            ->map(function (string $resource): array {
                /** @var class-string<resource> $resource */
                $modelClass = $resource::getModel();
                $subject = $this->getResourceSubject($resource);
                $label = $this->getResourceLabel($resource);
                $actions = $this->getResourceActions($resource, $modelClass);

                $permissions = [];
                $actionMap = [];

                foreach ($actions as $action) {
                    $key = PermissionKey::for($subject, $action);
                    $permissions[$key] = $this->getActionLabel($action);
                    $actionMap[$action] = $key;
                }

                return [
                    'type' => 'resource',
                    'class' => $resource,
                    'subject' => $subject,
                    'permissions' => $permissions,
                    'actions' => $actionMap,
                    'label' => $label,
                    'model' => $modelClass,
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<Page>, permission: string, label: string}>
     */
    public function discoverPages(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();

        if ($panel === null) {
            return collect();
        }

        $excludedPages = PanelExclusions::resolve($panel, 'pages');
        $prefix = (string) config('filament-authz.pages.prefix', 'page');

        return collect($panel->getPages())
            ->filter(fn (string $page): bool => ! in_array($page, $excludedPages, true)
                && in_array(HasPageAuthz::class, class_uses_recursive($page), true))
            ->map(function (string $page) use ($prefix): array {
                /** @var class-string<Page> $page */
                $subject = class_basename($page);

                return [
                    'type' => 'page',
                    'class' => $page,
                    'permission' => PermissionKey::for($prefix, $subject),
                    'label' => Str::headline(str(class_basename($page))->toString()),
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<Widget>, permission: string, label: string}>
     */
    public function discoverWidgets(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();

        if ($panel === null) {
            return collect();
        }

        $excludedWidgets = PanelExclusions::resolve($panel, 'widgets');
        $prefix = (string) config('filament-authz.widgets.prefix', 'widget');

        return collect($panel->getWidgets())
            ->map(static fn ($widget): string => is_string($widget) ? $widget : $widget->widget)
            ->unique()
            ->filter(fn (string $widget): bool => ! in_array($widget, $excludedWidgets, true)
                && in_array(HasWidgetAuthz::class, class_uses_recursive($widget), true))
            ->map(function (string $widget) use ($prefix): array {
                /** @var class-string<Widget> $widget */
                $subject = class_basename($widget);

                return [
                    'type' => 'widget',
                    'class' => $widget,
                    'permission' => PermissionKey::for($prefix, $subject),
                    'label' => Str::headline(str(class_basename($widget))->toString()),
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<Panel>, id: string, permission: string, label: string}>
     */
    public function discoverPanels(?Panel $panel = null): Collection
    {
        $excluded = PanelExclusions::resolve($panel, 'panels');
        $prefix = (string) config('filament-authz.panels.prefix', 'panel');

        return collect(Filament::getPanels())
            ->filter(fn (Panel $p): bool => ! in_array($p->getId(), $excluded, true))
            ->map(static fn (Panel $p): array => [
                'type' => 'panel',
                'class' => $p::class,
                'id' => $p->getId(),
                'permission' => PermissionKey::for($prefix, $p->getId()),
                'label' => Str::headline($p->getId()),
            ])
            ->values();
    }

    /**
     * @return array<string, string>
     */
    public function discoverCapabilities(): array
    {
        $capabilities = [];

        foreach ($this->permissionCatalog->capabilities() as $permission => $capability) {
            $capabilities[$permission] = $capability['label'];
        }

        foreach ((array) config('authz.custom_permissions', []) as $key => $label) {
            if (is_int($key)) {
                $capabilities[(string) $label] = str((string) $label)->headline()->toString();
            } else {
                $capabilities[$key] = (string) $label;
            }
        }

        return $capabilities;
    }

    /**
     * @return list<string>
     */
    public function getPermissions(?Panel $panel = null): array
    {
        return array_values($this->discover($panel)
            ->pluck('permission')
            ->unique()
            ->all());
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return list<string>
     */
    protected function getResourceActions(string $resource, string $modelClass): array
    {
        $actions = (array) config('filament-authz.resources.actions', [
            'viewAny',
            'view',
            'create',
            'update',
            'delete',
            'restore',
            'forceDelete',
        ]);

        $extras = (array) config('filament-authz.resources.extra_actions', []);
        $extraActions = (array) ($extras[$resource] ?? []);

        $catalogActions = $this->permissionCatalog->modelActions($modelClass);

        $merged = array_values(array_filter(
            [...$actions, ...$extraActions, ...$catalogActions],
            static fn (mixed $action): bool => is_string($action) && mb_trim($action) !== '',
        ));

        return array_values(array_unique(array_map(
            static fn (string $action): string => PermissionKey::normalizeAction($action),
            $merged,
        )));
    }

    protected function getActionLabel(string $action): string
    {
        $labels = (array) config('filament-authz.resources.action_labels', []);

        if (isset($labels[$action])) {
            return (string) $labels[$action];
        }

        return Str::headline($action);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public function getResourceSubject(string $resource): string
    {
        $subject = config('filament-authz.resources.subject', 'model');

        if ($subject === 'model') {
            return class_basename($resource::getModel());
        }

        return str(class_basename($resource))
            ->beforeLast('Resource')
            ->toString();
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public function getResourcePermission(string $resource, string $action): string
    {
        return PermissionKey::for($this->getResourceSubject($resource), $action);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getResourceLabel(string $resource): string
    {
        return $resource::getModelLabel();
    }
}
