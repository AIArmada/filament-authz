<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Resources;

use AIArmada\Authz\Features\Authorization\Api\RoleAdministrationApi;
use AIArmada\Authz\Features\Authorization\Concerns\ScopesAuthzTenancy;
use AIArmada\Authz\Features\Authorization\Models\AuthzScope;
use AIArmada\Authz\Features\Authorization\Models\Permission;
use AIArmada\Authz\Support\UserRoleChecker;
use AIArmada\FilamentAuthz\Resources\PermissionResource\Pages;
use AIArmada\FilamentAuthz\Support\DeleteAuthzDefinitions;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;

class PermissionResource extends Resource
{
    use ScopesAuthzTenancy;

    protected static ?string $model = null;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        // Spatie permissions are global records; the model has no tenant scope to opt out of.
        return parent::getEloquentQuery();
    }

    public static function getModel(): string
    {
        return config('permission.models.permission', Permission::class);
    }

    public static function canViewAny(): bool
    {
        return static::checkAbility('permission.viewAny');
    }

    public static function canCreate(): bool
    {
        return static::checkAbility('permission.create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::checkAbility('permission.update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::checkAbility('permission.delete');
    }

    /** @param array<string, mixed> $data */
    public static function saveDefinition(array $data, ?Model $record = null): Model
    {
        if ($record === null ? ! static::canCreate() : ! static::canEdit($record)) {
            throw new AuthorizationException;
        }

        $id = app(RoleAdministrationApi::class)->savePermissionDefinition(
            $record === null ? null : (string) $record->getKey(),
            (string) $data['name'],
            (string) $data['guard_name'],
        );

        return $record === null ? static::getEloquentQuery()->whereKey($id)->firstOrFail() : $record->refresh();
    }

    public static function deleteDefinition(Model $record): bool
    {
        if (! static::canDelete($record)) {
            throw new AuthorizationException;
        }

        return app(RoleAdministrationApi::class)->deletePermissionDefinition((string) $record->getKey());
    }

    protected static function checkAbility(string $ability): bool
    {
        $user = Auth::user();

        if (! $user instanceof Authorizable) {
            return false;
        }

        $superAdminRole = (string) config('authz.super_admin_role', '');

        if ($superAdminRole !== '' && UserRoleChecker::hasGlobalRole($user, $superAdminRole)) {
            return true;
        }

        return $user->can($ability);
    }

    public static function getNavigationGroup(): ?string
    {
        return config('filament-authz.navigation.group');
    }

    public static function getNavigationIcon(): ?string
    {
        return config('filament-authz.navigation.icons.permissions');
    }

    public static function getNavigationSort(): ?int
    {
        $sort = config('filament-authz.navigation.sort');

        return is_int($sort) ? $sort + 1 : null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) config('filament-authz.navigation.register', true) && static::canViewAny();
    }

    public static function form(Schema $form): Schema
    {
        $guards = config('authz.guards', ['web']);

        return $form->schema([
            Section::make('Permission Details')
                ->description('Create a permission name and guard.')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('guard_name', $get('guard_name')))
                        ->placeholder('e.g. orders.viewAny')
                        ->helperText('Names should follow your permission naming convention.')
                        ->autocomplete(false),
                    Forms\Components\Select::make('guard_name')
                        ->options(array_combine($guards, $guards))
                        ->default($guards[0] ?? 'web')
                        ->required()
                        ->preload()
                        ->helperText('Guards map to auth drivers (web, api, etc.).'),
                ])->columns(2),
            Section::make('Assignment Overview')
                ->description('Shows where this permission is currently assigned.')
                ->visible(fn (?Model $record): bool => $record !== null)
                ->schema([
                    Placeholder::make('assignment_summary')
                        ->label('Summary')
                        ->content(fn (?Model $record): string => static::getAssignmentSummaryText($record)),
                    Placeholder::make('assigned_roles')
                        ->label('Assigned Roles')
                        ->content(fn (?Model $record): Htmlable | string => static::renderAssignedRoles($record)),
                    Placeholder::make('direct_users')
                        ->label('Users With Direct Permission')
                        ->content(fn (?Model $record): Htmlable | string => static::renderDirectUsers($record)),
                ])->columns(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        $guards = config('authz.guards', ['web']);

        return $table->columns([
            TextColumn::make('name')->searchable()->sortable()->copyable(),
            TextColumn::make('guard_name')->badge()->sortable(),
            TextColumn::make('created_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('guard_name')
                ->label('Guard')
                ->options(array_combine($guards, $guards))
                ->placeholder('All guards')
                ->searchable(),
            Filter::make('assigned')
                ->label('Assigned to roles')
                ->query(fn (Builder $query): Builder => $query->has('roles'))
                ->indicator('Assigned'),
        ])->actions([
            Actions\EditAction::make(),
            Actions\DeleteAction::make()->using(fn (Model $record): bool => static::deleteDefinition($record)),
        ])->bulkActions([
            DeleteAuthzDefinitions::bulk(static::deleteDefinition(...)),
        ])->defaultSort('name')
            ->striped()
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->deferFilters()
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No permissions yet')
            ->emptyStateDescription('Create permissions to grant access across the panel.')
            ->emptyStateIcon('heroicon-o-key');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPermissions::route('/'),
            'create' => Pages\CreatePermission::route('/create'),
            'edit' => Pages\EditPermission::route('/{record}/edit'),
        ];
    }

    protected static function getAssignmentSummaryText(?Model $record): string
    {
        if (! $record instanceof SpatiePermission) {
            return '-';
        }

        $roleCount = static::scopedRolesQuery($record)->count();
        $directUserCount = static::scopedDirectUsersQuery($record)->count();

        return "Assigned to {$roleCount} role(s), and {$directUserCount} user(s) directly.";
    }

    protected static function renderAssignedRoles(?Model $record): Htmlable | string
    {
        if (! $record instanceof SpatiePermission) {
            return '-';
        }

        $registrar = app(PermissionRegistrar::class);
        $teamsEnabled = (bool) $registrar->teams;
        $teamsKey = $registrar->teamsKey;

        $columns = ['id', 'name'];

        if ($teamsEnabled) {
            $columns[] = $teamsKey;
        }

        /** @var Collection<int, Model> $roles */
        $roles = static::scopedRolesQuery($record)
            ->orderBy('name')
            ->limit(21)
            ->get($columns);

        if ($roles->count() <= 20) {
            $total = $roles->count();
        } else {
            $roles = $roles->take(20);
            $total = static::scopedRolesQuery($record)->count();
        }

        $scopeLabels = static::resolveScopeLabels($roles, $teamsKey, $teamsEnabled);

        $items = $roles
            ->map(function (Model $role) use ($teamsEnabled, $teamsKey, $scopeLabels): string {
                $name = (string) $role->getAttribute('name');
                $scopeId = $teamsEnabled ? $role->getAttribute($teamsKey) : null;

                return static::formatRoleLabel($name, $scopeId, $scopeLabels, $teamsEnabled);
            })
            ->all();

        return static::renderBulletedList(array_values($items), $total);
    }

    protected static function renderDirectUsers(?Model $record): Htmlable | string
    {
        if (! $record instanceof SpatiePermission) {
            return '-';
        }

        $usersQuery = static::scopedDirectUsersQuery($record)->limit(21);

        /** @var Collection<int, Model> $users */
        $users = $usersQuery->get(static::directUserColumns($usersQuery->getRelated()));

        if ($users->count() <= 20) {
            $total = $users->count();
        } else {
            $users = $users->take(20);
            $total = static::scopedDirectUsersQuery($record)->count();
        }

        $items = $users
            ->map(static function (Model $user): string {
                $name = mb_trim((string) $user->getAttribute('name'));
                $email = mb_trim((string) $user->getAttribute('email'));

                if ($name !== '' && $email !== '') {
                    return "{$name} <{$email}>";
                }

                if ($name !== '') {
                    return $name;
                }

                if ($email !== '') {
                    return $email;
                }

                return (string) $user->getKey();
            })
            ->all();

        return static::renderBulletedList(array_values($items), $total);
    }

    /**
     * Only the displayed attributes are selected so password hashes and other
     * sensitive columns are never hydrated. Columns are probed because host
     * user tables are not guaranteed to have name/email attributes.
     *
     * @return list<string>
     */
    protected static function directUserColumns(Model $related): array
    {
        $table = $related->getTable();
        $columns = ["{$table}.{$related->getKeyName()}"];
        $listing = SchemaFacade::getColumnListing($table);

        foreach (['name', 'email'] as $attribute) {
            if (in_array($attribute, $listing, true)) {
                $columns[] = "{$table}.{$attribute}";
            }
        }

        return $columns;
    }

    /**
     * @param  list<string>  $items
     */
    protected static function renderBulletedList(array $items, int $total): Htmlable | string
    {
        if ($total === 0) {
            return '-';
        }

        $list = implode('', array_map(static fn (string $item): string => '<li>' . e($item) . '</li>', $items));
        $remaining = max($total - count($items), 0);
        $suffix = $remaining > 0 ? '<p>+' . e((string) $remaining) . ' more</p>' : '';

        return new HtmlString('<ul class="list-disc list-inside space-y-1">' . $list . '</ul>' . $suffix);
    }

    /**
     * @param  Collection<int, Model>  $roles
     * @return array<string, string>
     */
    protected static function resolveScopeLabels(Collection $roles, string $teamsKey, bool $teamsEnabled): array
    {
        if (! $teamsEnabled || ! config('authz.scopes.enabled', false)) {
            return [];
        }

        $scopeIds = $roles
            ->pluck($teamsKey)
            ->filter(static fn (mixed $scopeId): bool => is_scalar($scopeId) && (string) $scopeId !== '')
            ->map(static fn (mixed $scopeId): string => (string) $scopeId)
            ->unique()
            ->values()
            ->all();

        if ($scopeIds === []) {
            return [];
        }

        return AuthzScope::query()
            ->whereIn('id', $scopeIds)
            ->pluck('label', 'id')
            ->mapWithKeys(static fn (mixed $label, mixed $id): array => [(string) $id => (string) $label])
            ->all();
    }

    /**
     * @param  array<string, string>  $scopeLabels
     */
    protected static function formatRoleLabel(string $name, mixed $scopeId, array $scopeLabels, bool $teamsEnabled): string
    {
        if (! $teamsEnabled || ! config('authz.scopes.enabled', false)) {
            return $name;
        }

        if (! is_scalar($scopeId) || (string) $scopeId === '') {
            return "{$name} (Global)";
        }

        $scopeLabel = $scopeLabels[(string) $scopeId] ?? null;

        if (! is_string($scopeLabel) || $scopeLabel === '') {
            return "{$name} (Scoped)";
        }

        return "{$name} ({$scopeLabel})";
    }

    protected static function shouldRestrictToCurrentTeam(): bool
    {
        $registrar = app(PermissionRegistrar::class);

        return (bool) $registrar->teams
            && config('filament-authz.scoped_to_tenant', true)
            && ! config('filament-authz.central_app', false);
    }

    protected static function scopedRolesQuery(SpatiePermission $record): BelongsToMany
    {
        $query = $record->roles();

        if (! static::shouldRestrictToCurrentTeam()) {
            return $query;
        }

        $registrar = app(PermissionRegistrar::class);
        $teamsKey = (string) $registrar->teamsKey;
        $teamId = getPermissionsTeamId();
        $roleTable = config('permission.table_names.roles', 'roles');

        if (! is_string($roleTable) || $roleTable === '') {
            $roleTable = 'roles';
        }

        if ($teamId === null) {
            return $query->whereNull("{$roleTable}.{$teamsKey}");
        }

        return $query->where("{$roleTable}.{$teamsKey}", $teamId);
    }

    protected static function scopedDirectUsersQuery(SpatiePermission $record): BelongsToMany
    {
        $query = $record->users();

        if (! static::shouldRestrictToCurrentTeam()) {
            return $query;
        }

        $registrar = app(PermissionRegistrar::class);
        $teamsKey = (string) $registrar->teamsKey;
        $teamId = getPermissionsTeamId();

        if ($teamId === null) {
            return $query->wherePivot($teamsKey, null);
        }

        return $query->wherePivot($teamsKey, $teamId);
    }
}
