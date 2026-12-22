---
title: Configuration
---

# Configuration

Filament Authz can be configured globally via the config file or per-panel via the fluent Plugin API.

## Fluent Plugin API

The recommended way to configure the package is within your Panel provider. Explicit fluent calls override config file defaults; anything you leave unset falls back to the config file.

Each `FilamentAuthzPlugin::make()` call returns an independent instance, so panels never share fluent settings. Discovery exclusions, role-editor tabs, role-editor layout, and role scope options are resolved per panel. Tenant scoping (`scopeToTenant()` / `centralApp()`), navigation, and permission key format stay global: the tenant guard and permission key builder live in authz core and read global config, and navigation must stay config-driven so runtime navigation overrides keep working. See [Multi-Panel Support](05-multi-panel.md).

```php
use AIArmada\FilamentAuthz\FilamentAuthzPlugin;

$panel->plugins([
    FilamentAuthzPlugin::make()
        // Resource registration
        ->roleResource()                      // Enable Role resource (default: true)
        ->permissionResource(false)           // Disable Permission resource

        // Navigation
        ->navigationGroup('System')           // Sidebar group name
        ->navigationIcon('heroicon-o-lock-closed')
        ->activeNavigationIcon('heroicon-s-lock-closed')
        ->navigationLabel('Access Control')   // Custom nav label
        ->navigationSort(5)
        ->registerNavigation(true)            // Show in navigation
        ->navigationBadge(null)               // Optional badge text
        ->navigationBadgeColor(null)          // Badge color
        ->navigationParentItem(null)          // Nest under parent item
        ->cluster(null)                       // Assign to a cluster

        // Entity exclusions
        ->excludeResources([UserResource::class])
        ->excludePages([Dashboard::class])
        ->excludeWidgets([AccountWidget::class])
        ->excludePanels(['internal'])         // Panel IDs to exclude from discovery

        // UI layout
        ->gridColumns(3)                      // Tab grid columns
        ->checkboxListColumns(5)              // Permissions per row
        ->sectionColumnSpan(1)                // Column span for each section
        ->resourceCheckboxListColumns(2)      // Checkbox columns inside resource sections
        ->resourcesTab(true)                  // Show resources tab
        ->pagesTab(true)                      // Show pages tab
        ->widgetsTab(true)                    // Show widgets tab
        ->panelsTab(true)                     // Show panels tab
        ->customPermissionsTab(true)          // Show custom permissions tab
        ->localizePermissionLabels(false)     // Use lang file for permission labels
        ->userRoleScopeMode('all')            // all, global_only, scoped_only
        ->roleScopeOptionsUsing(null)         // Limit selectable Authz scopes

        // Multitenancy / scopes
        ->scopeToTenant()
        ->centralApp()
]);
```

### Plugin API Reference

| Method | Type | Default | Description |
|--------|------|---------|-------------|
| `roleResource()` | `bool\|Closure` | `true` | Register RoleResource |
| `permissionResource()` | `bool\|Closure` | `true` | Register PermissionResource |
| `navigationGroup()` | `string\|null` | config value | Sidebar group |
| `navigationIcon()` | `string\|null` | config value | Icon override |
| `activeNavigationIcon()` | `string\|null` | `null` | Active state icon |
| `navigationLabel()` | `string\|null` | `null` | Custom nav label |
| `navigationSort()` | `int\|null` | config value | Sort order |
| `registerNavigation()` | `bool` | `true` | Show in sidebar |
| `navigationBadge()` | `string\|null` | `null` | Optional badge text |
| `navigationBadgeColor()` | `string\|array\|null` | `null` | Badge color |
| `navigationParentItem()` | `string\|null` | `null` | Nest under parent item |
| `cluster()` | `class-string\|null` | `null` | Assign to a cluster |
| `excludeResources()` | `array\|Closure` | `[]` | Resources to exclude from discovery |
| `excludePages()` | `array\|Closure` | `[]` | Pages to exclude from discovery |
| `excludeWidgets()` | `array\|Closure` | `[]` | Widgets to exclude from discovery |
| `excludePanels()` | `array\|Closure` | `[]` | Panel IDs to exclude from discovery |
| `gridColumns()` | `int\|array\|Closure` | `2` | Tab form grid columns |
| `checkboxListColumns()` | `int\|array\|Closure` | `3` | Checkboxes per row |
| `sectionColumnSpan()` | `int\|array\|Closure` | `1` | Column span per section |
| `resourceCheckboxListColumns()` | `int\|array\|Closure` | `2` | Checkbox list columns inside resource sections |
| `resourcesTab()` | `bool\|Closure` | `true` | Show resources tab |
| `pagesTab()` | `bool\|Closure` | `true` | Show pages tab |
| `widgetsTab()` | `bool\|Closure` | `true` | Show widgets tab |
| `panelsTab()` | `bool\|Closure` | `true` | Show panels tab |
| `customPermissionsTab()` | `bool\|Closure` | `true` | Show custom permissions tab |
| `localizePermissionLabels()` | `bool\|Closure` | `false` | Use lang files for permission labels |
| `userRoleScopeMode()` | `string\|Closure\|null` | config value (`'all'`) | Limit user role editing: `all`, `global_only`, `scoped_only` |
| `roleScopeOptionsUsing()` | `array\|Closure\|null` | `null` | Override selectable Authz scopes in RoleResource |
| `scopeToTenant()` | `bool\|Closure` | `true` | Enable tenant scoping |
| `centralApp()` | `bool\|Closure` | `false` | Enable central app scope selector |

## Config File Reference

The `config/filament-authz.php` file contains default settings. Publish with:

```bash
php artisan vendor:publish --tag=filament-authz-config
```

### Guards

Authentication guards the package supports. Permissions are created for each guard. Configure this shared list in the core `authz.guards` setting so CLI commands and the Filament UI use the same list.

```php
// config/authz.php
'guards' => ['web'],
```

Every configured guard must also exist in `config/auth.php`.

### Super Admin Role

Role name that bypasses **all** permission checks via `Gate::before`.

```php
// config/authz.php
'super_admin_role' => 'super_admin',
```

### Wildcard Permissions

Enable pattern matching like `orders.*` to match `orders.view`, `orders.create`, etc.

```php
'wildcard_permissions' => true,
```

### Tenant Scoping & Authz Scopes

```php
// config/filament-authz.php
'scoped_to_tenant' => true,
'central_app' => false,
```

```php
// config/authz.php
'scopes' => [
    'enabled' => false,
    'auto_create' => true,
],
```

When using Authz Scopes, enable Spatie teams in `config/permission.php` and set the team key:

```php
'teams' => true,
'team_foreign_key' => 'authz_scope_id',
```

When `authz.scopes.enabled` is true, the core Authz package uses Authz scopes for team resolution instead of Commerce Support's OwnerContext.

### Permission Key Format

Permission keys use one canonical format owned by
`AIArmada\CommerceSupport\Authorization\PermissionKey` (kebab-case subject,
`.`, camelCase action). There is no separator or case configuration.

**Examples:**

| Input | Output |
|-------|--------|
| `OrderItem` + `viewAny` | `order-item.viewAny` |
| `User` + `viewAny` | `user.viewAny` |
| `SavedSignalReport` + `viewAny` | `saved-signal-report.viewAny` |
| `page` + `SettingsPage` | `page.settingsPage` |

### Resource Discovery

Configure how resources are discovered and what actions generate permissions.

```php
'resources' => [
    'subject' => 'model',    // Use model name (not resource name)
    'actions' => ['viewAny', 'view', 'create', 'update', 'delete', 'restore', 'forceDelete'],
    'exclude' => [],         // Classes to exclude
],
```

### Page Discovery

Only pages that use the `HasPageAuthz` trait are discovered. Pages that gate
on a domain capability instead do not generate dead `page.*` permissions.

```php
'pages' => [
    'prefix' => 'page',      // Permission prefix
    'exclude' => [
        \Filament\Pages\Dashboard::class,
    ],
],
```

### Widget Discovery

Only widgets that use the `HasWidgetAuthz` trait are discovered.

```php
'widgets' => [
    'prefix' => 'widget',
    'exclude' => [
        \Filament\Widgets\AccountWidget::class,
        \Filament\Widgets\FilamentInfoWidget::class,
    ],
],
```

### Panel Discovery

Panels registered with Filament are auto-discovered. Each panel generates a permission (`panel.{panelId}`) surfaced in the "Panels" tab of the role editor. Users gain access to a panel when their role includes the corresponding panel permission.

```php
'panels' => [
    'prefix' => 'panel',   // Permission key prefix
    'exclude' => [],        // Panel IDs to exclude (e.g. ['internal'])
],
```

### Custom Permissions

Additional permissions beyond discovered entities. Capabilities registered
in `PermissionCatalog` (commerce-support) are merged with this key; host
labels win for the same permission. The catalog permissions render in the
custom permissions tab and are excluded from the direct permissions tab.
(The Role editor tab itself is toggled by
`filament-authz.role_resource.tabs.custom_permissions`.)

```php
// config/authz.php
'custom_permissions' => [
    'export-reports' => 'Export Reports',     // key => label
    'view-analytics',                          // auto-generates label
],
```

### Navigation

```php
'navigation' => [
    'group' => 'Authz',
    'sort' => 99,
    'icons' => [
        'roles' => 'heroicon-o-shield-check',
        'permissions' => 'heroicon-o-key',
    ],
],
```

### Role Resource UI

```php
'role_resource' => [
    'slug'          => 'authz/roles',
    'scope_options' => null, // null = all AuthzScope rows; pass array or Closure to restrict
    'tabs' => [
        'resources'          => true,
        'pages'              => true,
        'widgets'            => true,
        'panels'             => true,
        'custom_permissions' => true,
        'direct_permissions' => true,
    ],
    'grid_columns'                => 2,
    'checkbox_columns'            => 3,
    'section_column_span'         => 1,
],
```

### User Resource UI

```php
'user_resource' => [
    'enabled'       => true,
    'auto_register' => true,   // auto-register in the panel when enabled
    'model'         => null,   // null = use app's User model; set to a FQCN to override
    'slug'          => 'authz/users',
    'navigation' => [
        'group' => 'Authz',
        'sort'  => 98,
        'icon'  => 'heroicon-o-user-group',
    ],
    'form' => [
        'fields'          => ['name', 'email', 'password'], // supports 'timezone', 'email_verified_at', 'phone_verified_at'
        'roles'           => true,
        'role_scope_mode' => 'all', // all, global_only, scoped_only
        'permissions'     => true,
    ],
    'relation_managers' => [],
],
```

### Sync Configuration

Define roles and permissions to sync from config in `config/authz.php`:

```php
'sync' => [
    'permissions' => [
        'export-reports',
        'view-analytics',
    ],
    'roles' => [
        'editor' => ['post.create', 'post.update', 'post.delete'],
        'viewer' => ['post.viewAny', 'post.view'],
    ],
],
```

Run sync with: `php artisan authz:sync --flush-cache`

### Impersonation

Impersonation is enabled per adapter in `config/filament-authz.php`; the guard it
authenticates against is core config.

```php
// config/filament-authz.php
use AIArmada\FilamentAuthz\Http\Middleware\AuthenticateImpersonation;

'impersonate' => [
    'enabled' => true,
    'middleware' => ['web', AuthenticateImpersonation::class],
],

// config/authz.php
'impersonate' => [
    'guard' => env('AUTHZ_IMPERSONATE_GUARD', 'web'),
],
```

`impersonate.middleware` wraps the `filament-authz.impersonate` and `filament-authz.impersonate.leave` routes. It is applied at route registration, so rebuild Laravel's route cache after changing it. The default `AuthenticateImpersonation` middleware checks the impersonated guard (or the active Filament panel guard when starting impersonation) without calling `canAccessPanel()`, redirects guests to the panel login page when available (falling back to Laravel's `login` route or `401` when none exists), and supports cross-guard sessions.

When impersonation is enabled:
- A modal allows selecting which panel to redirect to after impersonating
- A banner shows at the top of the page while impersonating
- Leaving impersonation returns you to the original panel

### Tenant Scoping

Enable multi-tenant support for roles and permissions.

```php
'scoped_to_tenant' => true,
'central_app' => false,
```

When `scoped_to_tenant` is `true` and `central_app` is `false` (the default), the user role assignment form automatically:

- **Filters role options** to only roles belonging to the current team/tenant.
- **Validates on save** that all submitted role IDs belong to the current tenant scope, throwing an `AuthorizationException` if any cross-tenant role ID is submitted.

Set `central_app => true` to disable this restriction and allow global role management across all tenants (e.g., in a super-admin panel).

Use Filament tenancy with `SyncAuthzTenant` or Authz Scopes with `Authz::withScope()` to set the active team context.

## Environment Variables

The package supports the following environment variables:

| Variable | Config Key | Default |
|----------|------------|---------|
| None | All settings in config file | Various |

Most settings are hardcoded or configured via config file since they are deployment-independent.
