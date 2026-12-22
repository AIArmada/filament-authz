<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Forms\Components;

use AIArmada\FilamentAuthz\Facades\FilamentAuthz;
use AIArmada\FilamentAuthz\FilamentAuthzPlugin;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use WeakMap;

final class PermissionTabFactory
{
    /** @var WeakMap<Collection<int, Model>, array<string, true>>|null */
    private static ?WeakMap $recordPermissionSets = null;

    public static function getAuthzFormComponents(): Tabs
    {
        return Tabs::make('Permissions')
            ->contained()
            ->persistTabInQueryString()
            ->tabs(static::getPermissionTabs());
    }

    public static function isTabEnabled(string $tab): bool
    {
        $plugin = static::getPlugin();

        return (bool) match ($tab) {
            'resources' => $plugin?->getResourcesTabOverride() ?? config('filament-authz.role_resource.tabs.resources', true),
            'pages' => $plugin?->getPagesTabOverride() ?? config('filament-authz.role_resource.tabs.pages', true),
            'widgets' => $plugin?->getWidgetsTabOverride() ?? config('filament-authz.role_resource.tabs.widgets', true),
            'custom_permissions' => $plugin?->getCustomPermissionsTabOverride() ?? config('filament-authz.role_resource.tabs.custom_permissions', true),
            'panels' => $plugin?->getPanelsTabOverride() ?? config('filament-authz.role_resource.tabs.panels', true),
            'direct_permissions' => config('filament-authz.role_resource.tabs.direct_permissions', true),
            default => false,
        };
    }

    /**
     * @return array<Tab>
     */
    public static function getPermissionTabs(): array
    {
        $tabs = [];

        if (static::isTabEnabled('resources')) {
            $tabs[] = static::getResourcesTab();
        }

        if (static::isTabEnabled('pages')) {
            $tabs[] = static::getPagesTab();
        }

        if (static::isTabEnabled('widgets')) {
            $tabs[] = static::getWidgetsTab();
        }

        if (static::isTabEnabled('custom_permissions')) {
            $tabs[] = static::getCustomPermissionsTab();
        }

        if (static::isTabEnabled('panels')) {
            $tabs[] = static::getPanelsTab();
        }

        if (static::isTabEnabled('direct_permissions')) {
            $tabs[] = static::getDirectPermissionsTab();
        }

        return $tabs;
    }

    protected static function getResourcesTab(): Tab
    {
        /** @var Collection<int, array{class: class-string, permissions: array<string, string>, label: string}> $resources */
        $resources = FilamentAuthz::getResources();
        $count = $resources->sum(fn (array $r): int => count($r['permissions']));
        $plugin = static::getPlugin();

        $grouped = static::groupByPackage($resources);

        return Tab::make('resources')
            ->label(__('filament-authz::filament-authz.tabs.resources'))
            ->icon('heroicon-o-cube')
            ->badge($count)
            ->visible($resources->isNotEmpty())
            ->schema([
                TextInput::make('resource_search')
                    ->label(__('filament-authz::filament-authz.search.resources'))
                    ->placeholder(__('filament-authz::filament-authz.search.resources_placeholder'))
                    ->prefixIcon('heroicon-o-magnifying-glass')
                    ->suffixAction(
                        Action::make('clearResourceSearch')
                            ->label(__('filament-authz::filament-authz.search.clear_resources'))
                            ->icon('heroicon-o-x-mark')
                            ->actionJs("\$set('resource_search', '')")
                    )
                    ->autocomplete(false)
                    ->dehydrated(false),
                ...static::getGroupedResourceSections($grouped, $plugin),
            ]);
    }

    /**
     * @param  Collection<string, Collection<int, array{class: class-string, permissions: array<string, string>, label: string}>>  $grouped
     * @return array<Section>
     */
    protected static function getGroupedResourceSections(Collection $grouped, ?FilamentAuthzPlugin $plugin): array
    {
        $sections = [];

        foreach ($grouped as $packageName => $resources) {
            $resourceCount = $resources->count();
            $searchableLabels = $resources->map(fn (array $r): string => Str::lower(static::normalizeLabel($r['label'])))->values()->all();
            $searchTerms = static::escapeForVisibleJs(implode('|', $searchableLabels));

            $sections[] = Section::make($packageName)
                ->description(trans_choice('filament-authz::filament-authz.section.resources_count', $resourceCount, ['count' => $resourceCount]))
                ->icon('heroicon-o-cube-transparent')
                ->collapsible()
                ->collapsed()
                ->visibleJs("!\$get('resource_search')?.trim() || '{$searchTerms}'.includes(\$get('resource_search').toLowerCase().trim())")
                ->schema([
                    Grid::make()
                        ->schema(
                            $resources
                                ->sortBy('label')
                                ->map(fn (array $resource): Section => static::getResourceSection($resource))
                                ->values()
                                ->all()
                        )
                        ->columns($plugin?->getGridColumnsOverride() ?? config('filament-authz.role_resource.grid_columns', 2)),
                ]);
        }

        return $sections;
    }

    /**
     * @param  array{class: class-string, permissions: array<string, string>, label: string}  $resource
     */
    protected static function getResourceSection(array $resource): Section
    {
        $permissions = $resource['permissions'];
        $plugin = static::getPlugin();
        $label = $resource['label'];
        $displayLabel = static::normalizeLabel($label);

        $checkboxColumns = $plugin?->getResourceCheckboxListColumnsOverride()
            ?? $plugin?->getCheckboxListColumnsOverride()
            ?? config('filament-authz.role_resource.checkbox_columns', 3);

        $sectionColumnSpan = $plugin?->getSectionColumnSpanOverride()
            ?? config('filament-authz.role_resource.section_column_span', 1);

        $lowerLabel = static::escapeForVisibleJs(Str::lower($displayLabel));
        $safeKey = 'permissions_resource_' . md5($resource['class']);

        return Section::make($displayLabel)
            ->icon('heroicon-o-rectangle-stack')
            ->collapsible()
            ->compact()
            ->columnSpan($sectionColumnSpan)
            ->visibleJs("!\$get('resource_search')?.trim() || '{$lowerLabel}'.includes(\$get('resource_search').toLowerCase().trim())")
            ->schema([
                CheckboxList::make($safeKey)
                    ->label('')
                    ->hiddenLabel()
                    ->options(static::localizePermissions($permissions))
                    ->columns($checkboxColumns)
                    ->bulkToggleable()
                    ->gridDirection('row')
                    ->default([])
                    ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
            ]);
    }

    protected static function getPagesTab(): Tab
    {
        /** @var Collection<int, array{class: class-string, permission: string, label: string}> $pages */
        $pages = FilamentAuthz::getPages();
        $plugin = static::getPlugin();

        $checkboxColumns = $plugin?->getCheckboxListColumnsOverride()
            ?? config('filament-authz.role_resource.checkbox_columns', 3);

        $grouped = static::groupByPackage($pages);

        return Tab::make('pages')
            ->label(__('filament-authz::filament-authz.tabs.pages'))
            ->icon('heroicon-o-document-text')
            ->badge($pages->count())
            ->visible($pages->isNotEmpty())
            ->schema([
                TextInput::make('page_search')
                    ->label(__('filament-authz::filament-authz.search.pages'))
                    ->placeholder(__('filament-authz::filament-authz.search.pages_placeholder'))
                    ->prefixIcon('heroicon-o-magnifying-glass')
                    ->suffixAction(
                        Action::make('clearPageSearch')
                            ->label(__('filament-authz::filament-authz.search.clear_pages'))
                            ->icon('heroicon-o-x-mark')
                            ->actionJs("\$set('page_search', '')")
                    )
                    ->autocomplete(false)
                    ->dehydrated(false),
                ...static::getGroupedPageSections($grouped, $checkboxColumns),
            ]);
    }

    /**
     * @param  Collection<string, Collection<int, array{class: class-string, permission: string, label: string}>>  $grouped
     * @return array<Section>
     */
    protected static function getGroupedPageSections(Collection $grouped, int $checkboxColumns): array
    {
        $sections = [];

        foreach ($grouped as $packageName => $pages) {
            $searchTerms = static::escapeForVisibleJs($pages->pluck('label')->map(fn (string $l): string => Str::lower($l))->implode('|'));
            $safeKey = 'permissions_pages_' . md5($packageName);

            $sections[] = Section::make($packageName)
                ->description(trans_choice('filament-authz::filament-authz.section.pages_count', $pages->count(), ['count' => $pages->count()]))
                ->icon('heroicon-o-folder')
                ->collapsible()
                ->collapsed()
                ->visibleJs("!\$get('page_search')?.trim() || '{$searchTerms}'.includes(\$get('page_search').toLowerCase().trim())")
                ->schema([
                    CheckboxList::make($safeKey)
                        ->label('')
                        ->hiddenLabel()
                        ->options(
                            $pages
                                ->sortBy('label')
                                ->mapWithKeys(fn (array $p): array => [$p['permission'] => $p['label']])
                                ->all()
                        )
                        ->columns($checkboxColumns)
                        ->bulkToggleable()
                        ->gridDirection('row')
                        ->default([])
                        ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
                ]);
        }

        return $sections;
    }

    protected static function getWidgetsTab(): Tab
    {
        /** @var Collection<int, array{class: class-string, permission: string, label: string}> $widgets */
        $widgets = FilamentAuthz::getWidgets();
        $plugin = static::getPlugin();

        $checkboxColumns = $plugin?->getCheckboxListColumnsOverride()
            ?? config('filament-authz.role_resource.checkbox_columns', 3);

        $grouped = static::groupByPackage($widgets);

        return Tab::make('widgets')
            ->label(__('filament-authz::filament-authz.tabs.widgets'))
            ->icon('heroicon-o-squares-2x2')
            ->badge($widgets->count())
            ->visible($widgets->isNotEmpty())
            ->schema([
                TextInput::make('widget_search')
                    ->label(__('filament-authz::filament-authz.search.widgets'))
                    ->placeholder(__('filament-authz::filament-authz.search.widgets_placeholder'))
                    ->prefixIcon('heroicon-o-magnifying-glass')
                    ->suffixAction(
                        Action::make('clearWidgetSearch')
                            ->label(__('filament-authz::filament-authz.search.clear_widgets'))
                            ->icon('heroicon-o-x-mark')
                            ->actionJs("\$set('widget_search', '')")
                    )
                    ->autocomplete(false)
                    ->dehydrated(false),
                ...static::getGroupedWidgetSections($grouped, $checkboxColumns),
            ]);
    }

    /**
     * @param  Collection<string, Collection<int, array{class: class-string, permission: string, label: string}>>  $grouped
     * @return array<Section>
     */
    protected static function getGroupedWidgetSections(Collection $grouped, int $checkboxColumns): array
    {
        $sections = [];

        foreach ($grouped as $packageName => $widgets) {
            $searchTerms = static::escapeForVisibleJs($widgets->pluck('label')->map(fn (string $l): string => Str::lower($l))->implode('|'));
            $safeKey = 'permissions_widgets_' . md5($packageName);

            $sections[] = Section::make($packageName)
                ->description(trans_choice('filament-authz::filament-authz.section.widgets_count', $widgets->count(), ['count' => $widgets->count()]))
                ->icon('heroicon-o-square-3-stack-3d')
                ->collapsible()
                ->collapsed()
                ->visibleJs("!\$get('widget_search')?.trim() || '{$searchTerms}'.includes(\$get('widget_search').toLowerCase().trim())")
                ->schema([
                    CheckboxList::make($safeKey)
                        ->label('')
                        ->hiddenLabel()
                        ->options(
                            $widgets
                                ->sortBy('label')
                                ->mapWithKeys(fn (array $w): array => [$w['permission'] => $w['label']])
                                ->all()
                        )
                        ->columns($checkboxColumns)
                        ->bulkToggleable()
                        ->gridDirection('row')
                        ->default([])
                        ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
                ]);
        }

        return $sections;
    }

    protected static function getCustomPermissionsTab(): Tab
    {
        $custom = FilamentAuthz::getCustomPermissions();
        $plugin = static::getPlugin();

        $checkboxColumns = $plugin?->getCheckboxListColumnsOverride()
            ?? config('filament-authz.role_resource.checkbox_columns', 3);

        return Tab::make('custom')
            ->label(__('filament-authz::filament-authz.tabs.custom'))
            ->icon('heroicon-o-cog-6-tooth')
            ->badge(count($custom))
            ->visible(empty($custom) === false)
            ->schema([
                Section::make(__('filament-authz::filament-authz.section.custom'))
                    ->description(__('filament-authz::filament-authz.section.custom_description'))
                    ->collapsible()
                    ->schema([
                        CheckboxList::make('permissions_custom')
                            ->label('')
                            ->options(static::localizePermissions($custom))
                            ->columns($checkboxColumns)
                            ->bulkToggleable()
                            ->searchable()
                            ->gridDirection('row')
                            ->default([])
                            ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
                    ]),
            ]);
    }

    protected static function getPanelsTab(): Tab
    {
        $panels = FilamentAuthz::getPanels();
        $plugin = static::getPlugin();

        $checkboxColumns = $plugin?->getCheckboxListColumnsOverride()
            ?? config('filament-authz.role_resource.checkbox_columns', 3);

        return Tab::make('panels')
            ->label(__('filament-authz::filament-authz.tabs.panels'))
            ->icon('heroicon-o-window')
            ->badge($panels->count())
            ->visible($panels->isNotEmpty())
            ->schema([
                Section::make(__('filament-authz::filament-authz.section.panels'))
                    ->description(__('filament-authz::filament-authz.section.panels_description'))
                    ->collapsible()
                    ->schema([
                        CheckboxList::make('permissions_panels')
                            ->label('')
                            ->options(
                                $panels
                                    ->sortBy('label')
                                    ->mapWithKeys(fn (array $p): array => [$p['permission'] => $p['label']])
                                    ->all()
                            )
                            ->columns($checkboxColumns)
                            ->bulkToggleable()
                            ->gridDirection('row')
                            ->default([])
                            ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
                    ]),
            ]);
    }

    protected static function getDirectPermissionsTab(): Tab
    {
        return Tab::make('direct_permissions')
            ->label(__('filament-authz::filament-authz.tabs.direct_permissions'))
            ->icon('heroicon-o-key')
            ->schema([
                Section::make(__('filament-authz::filament-authz.section.direct_permissions'))
                    ->description(__('filament-authz::filament-authz.section.direct_permissions_description'))
                    ->schema([
                        CheckboxList::make('permissions_direct')
                            ->label(__('filament-authz::filament-authz.form.direct_permissions'))
                            ->helperText(__('filament-authz::filament-authz.form.direct_permissions_helper'))
                            ->options(fn (Get $get): array => static::getDirectPermissionOptions($get('guard_name')))
                            ->searchable()
                            ->columns(3)
                            ->bulkToggleable()
                            ->gridDirection('row')
                            ->default([])
                            ->afterStateHydrated(fn (CheckboxList $component, ?Model $record) => static::setPermissionStateForRecord($component, $record)),
                    ]),
            ]);
    }

    /**
     * Maximum direct-permission options rendered in the role editor. The
     * checkbox list renders every option into the DOM, so the pluck is
     * bounded; direct (non-discovered) permissions beyond this indicate a
     * modeling problem — discovered resource permissions should be used.
     */
    public const int MAX_DIRECT_PERMISSION_OPTIONS = 500;

    /**
     * @return array<string, string>
     */
    public static function getDirectPermissionOptions(mixed $guard): array
    {
        $guards = (array) config('authz.guards', ['web']);
        $guardName = is_string($guard) && $guard !== '' ? $guard : ($guards[0] ?? 'web');

        $registrar = app(PermissionRegistrar::class);

        /** @var class-string<Model> $permissionClass */
        $permissionClass = $registrar->getPermissionClass();

        $names = $permissionClass::query()
            ->where('guard_name', $guardName)
            ->orderBy('name')
            ->limit(self::MAX_DIRECT_PERMISSION_OPTIONS)
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();

        $directNames = array_values(array_diff($names, static::getDiscoveredPermissionNames()));

        if ($directNames === []) {
            return [];
        }

        $options = array_combine($directNames, $directNames);

        return static::localizePermissions($options);
    }

    /**
     * @return list<string>
     */
    public static function getDiscoveredPermissionNames(): array
    {
        return static::collectDiscoveredPermissionNames(false);
    }

    /**
     * @return list<string>
     */
    public static function getOfferedDiscoveredPermissionNames(): array
    {
        return static::collectDiscoveredPermissionNames(true);
    }

    /**
     * @return list<string>
     */
    private static function collectDiscoveredPermissionNames(bool $onlyEnabledTabs): array
    {
        $permissions = [];

        if (! $onlyEnabledTabs || static::isTabEnabled('resources')) {
            /** @var list<string> $resourcePermissions */
            $resourcePermissions = FilamentAuthz::getResources()
                ->flatMap(static fn (array $resource): array => array_keys($resource['permissions'] ?? []))
                ->map(static fn (mixed $name): string => (string) $name)
                ->all();

            $permissions = [...$permissions, ...$resourcePermissions];
        }

        if (! $onlyEnabledTabs || static::isTabEnabled('pages')) {
            /** @var list<string> $pagePermissions */
            $pagePermissions = FilamentAuthz::getPages()
                ->pluck('permission')
                ->map(static fn (mixed $name): string => (string) $name)
                ->all();

            $permissions = [...$permissions, ...$pagePermissions];
        }

        if (! $onlyEnabledTabs || static::isTabEnabled('widgets')) {
            /** @var list<string> $widgetPermissions */
            $widgetPermissions = FilamentAuthz::getWidgets()
                ->pluck('permission')
                ->map(static fn (mixed $name): string => (string) $name)
                ->all();

            $permissions = [...$permissions, ...$widgetPermissions];
        }

        if (! $onlyEnabledTabs || static::isTabEnabled('panels')) {
            /** @var list<string> $panelPermissions */
            $panelPermissions = FilamentAuthz::getPanels()
                ->pluck('permission')
                ->map(static fn (mixed $name): string => (string) $name)
                ->all();

            $permissions = [...$permissions, ...$panelPermissions];
        }

        if (! $onlyEnabledTabs || static::isTabEnabled('custom_permissions')) {
            /** @var list<string> $customPermissions */
            $customPermissions = array_map('strval', array_keys(FilamentAuthz::getCustomPermissions()));

            $permissions = [...$permissions, ...$customPermissions];
        }

        return array_values(Collection::make($permissions)
            ->filter(static fn (string $name): bool => $name !== '')
            ->unique()
            ->all());
    }

    /**
     * Set permission state from record for edit/view operations.
     *
     * Every checkbox section calls this during hydration, so the relation is
     * loaded once and reused instead of issuing one pluck per section.
     */
    public static function setPermissionStateForRecord(CheckboxList $component, ?Model $record): void
    {
        if ($record === null || method_exists($record, 'permissions') === false) {
            return;
        }

        if ($record->relationLoaded('permissions') === false) {
            $record->load('permissions');
        }

        $permissions = $record->getRelationValue('permissions');

        if (($permissions instanceof Collection) === false) {
            return;
        }

        $permissionSet = static::recordPermissionSet($permissions);
        $filteredPermissions = [];

        foreach (array_keys($component->getOptions()) as $option) {
            if (isset($permissionSet[(string) $option])) {
                $filteredPermissions[] = (string) $option;
            }
        }

        $component->state($filteredPermissions);
    }

    /**
     * @param  Collection<int, Model>  $permissions
     * @return array<string, true>
     */
    private static function recordPermissionSet(Collection $permissions): array
    {
        $sets = self::$recordPermissionSets ??= new WeakMap;

        if (isset($sets[$permissions]) === false) {
            $names = $permissions->pluck('name')
                ->filter(static fn (mixed $name): bool => is_string($name))
                ->values()
                ->all();

            $sets[$permissions] = array_fill_keys($names, true);
        }

        return $sets[$permissions];
    }

    /**
     * Localize permission labels if configured.
     *
     * @param  array<string, string>  $permissions
     * @return array<string, string>
     */
    public static function localizePermissions(array $permissions): array
    {
        $plugin = static::getPlugin();

        if ($plugin?->hasLocalizedPermissionLabels() !== true) {
            return $permissions;
        }

        $localized = [];

        foreach ($permissions as $key => $label) {
            $translationKey = 'filament-authz::filament-authz.permissions.' . str_replace(['_', '.'], '_', $key);

            if (trans()->has($translationKey)) {
                $localized[$key] = __($translationKey);
            } else {
                $localized[$key] = $label;
            }
        }

        return $localized;
    }

    public static function normalizeLabel(string $label): string
    {
        return Str::headline($label);
    }

    /**
     * Escape a value interpolated into a single-quoted visibleJs expression.
     */
    public static function escapeForVisibleJs(string $value): string
    {
        return str_replace(
            ['\\', "'", "\r", "\n", "\u{2028}", "\u{2029}", '<', '>'],
            ['\\\\', "\\'", '\\r', '\\n', '\\u2028', '\\u2029', '\\u003C', '\\u003E'],
            $value
        );
    }

    /**
     * Group items by their package namespace.
     *
     * @template T of array<string, mixed>
     *
     * @param  Collection<int, T>  $items
     * @return Collection<string, Collection<int, T>>
     */
    public static function groupByPackage(Collection $items): Collection
    {
        return $items
            ->groupBy(fn (array $item): string => static::extractPackageName($item['class']))
            ->sortKeys();
    }

    public static function extractPackageName(string $class): string
    {
        $namespace = Str::beforeLast($class, '\\');

        $parts = explode('\\', $namespace);

        if (count($parts) >= 2) {
            $vendor = $parts[0];
            $package = $parts[1];

            if (Str::startsWith($package, 'Filament')) {
                $package = Str::after($package, 'Filament');
            }

            return Str::headline($package) ?: Str::headline($vendor);
        }

        return Str::headline($parts[0]);
    }

    protected static function getPlugin(): ?FilamentAuthzPlugin
    {
        return FilamentAuthzPlugin::resolveForPanel(Filament::getCurrentOrDefaultPanel());
    }
}
