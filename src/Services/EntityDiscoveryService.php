<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Services;

use AIArmada\Authz\Services\PermissionKeyBuilder;
use AIArmada\FilamentAuthz\Support\PanelExclusions;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Discovers Filament entities (Resources, Pages, Widgets) and generates permission names.
 */
class EntityDiscoveryService
{
    public function __construct(
        protected PermissionKeyBuilder $keyBuilder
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
            ->merge($this->discoverPanels());
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<resource>, permission: string, label: string}>
     */
    public function discoverResources(?Panel $panel = null): Collection
    {
        $panel ??= Filament::getCurrentPanel();

        if ($panel === null) {
            return collect();
        }

        $excludedResources = PanelExclusions::resolve($panel, 'resources');

        return collect($panel->getResources())
            ->filter(fn (string $resource): bool => ! in_array($resource, $excludedResources, true))
            ->flatMap(function (string $resource): array {
                /** @var class-string<resource> $resource */
                $subject = $this->getResourceSubject($resource);
                $label = $this->getResourceLabel($resource);

                return collect($this->getResourceActions($resource))
                    ->map(fn (string $action): array => [
                        'type' => 'resource',
                        'class' => $resource,
                        'permission' => $this->keyBuilder->build($subject, $action),
                        'label' => $label . ' - ' . $this->getActionLabel($action),
                    ])
                    ->all();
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
        $prefix = config('filament-authz.pages.prefix', 'page');

        return collect($panel->getPages())
            ->filter(fn (string $page): bool => ! in_array($page, $excludedPages, true))
            ->map(function (string $page) use ($prefix): array {
                /** @var class-string<Page> $page */
                $subject = str(class_basename($page))->toString();

                return [
                    'type' => 'page',
                    'class' => $page,
                    'permission' => $this->keyBuilder->build($prefix, $subject),
                    'label' => str(class_basename($page))->headline()->toString(),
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
        $prefix = config('filament-authz.widgets.prefix', 'widget');

        return collect($panel->getWidgets())
            ->map(static fn ($widget): string => is_string($widget) ? $widget : $widget->widget)
            ->unique()
            ->filter(fn (string $widget): bool => ! in_array($widget, $excludedWidgets, true))
            ->map(function (string $widget) use ($prefix): array {
                /** @var class-string<Widget> $widget */
                $subject = str(class_basename($widget))->toString();

                return [
                    'type' => 'widget',
                    'class' => $widget,
                    'permission' => $this->keyBuilder->build($prefix, $subject),
                    'label' => str(class_basename($widget))->headline()->toString(),
                ];
            })
            ->values();
    }

    /**
     * Get all discovered permission names.
     *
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
     * @return list<string>
     */
    protected function getResourceActions(string $resource): array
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

        return array_values(array_unique(array_merge($actions, $extraActions)));
    }

    protected function getActionLabel(string $action): string
    {
        $labels = (array) config('filament-authz.resources.action_labels', []);

        if (isset($labels[$action])) {
            return (string) $labels[$action];
        }

        return str($action)->headline()->toString();
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getResourceSubject(string $resource): string
    {
        $subject = config('filament-authz.resources.subject', 'model');

        if ($subject === 'model' && method_exists($resource, 'getModel')) {
            return class_basename($resource::getModel());
        }

        return str(class_basename($resource))
            ->beforeLast('Resource')
            ->toString();
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getResourceLabel(string $resource): string
    {
        if (method_exists($resource, 'getModelLabel')) {
            return $resource::getModelLabel();
        }

        return str(class_basename($resource))
            ->beforeLast('Resource')
            ->headline()
            ->toString();
    }

    /**
     * @return Collection<int, array{type: string, class: class-string<Panel>, permission: string, label: string}>
     */
    public function discoverPanels(): Collection
    {
        $excluded = PanelExclusions::resolve(null, 'panels');
        $prefix = (string) config('filament-authz.panels.prefix', 'panel');

        return collect(Filament::getPanels())
            ->filter(fn (Panel $p): bool => ! in_array($p->getId(), $excluded, true))
            ->map(function (Panel $p) use ($prefix): array {
                $permission = $this->keyBuilder->build($prefix, $p->getId());

                return [
                    'type' => 'panel',
                    'class' => $p::class,
                    'permission' => $permission,
                    'label' => Str::headline($p->getId()),
                ];
            })
            ->values();
    }
}
