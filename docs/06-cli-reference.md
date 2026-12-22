---
title: CLI Reference
---

# CLI Reference

Filament Authz provides the Filament discovery and policy commands below. The
`authz:super-admin` and `authz:sync` commands belong to the `authz` core
package but are included here because they are commonly used alongside the
Filament adapter.

## authz:discover

Discover Filament entities and optionally create permissions.

```bash
php artisan authz:discover [options]
```

| Option | Description |
|--------|-------------|
| `--panel=` | The panel ID to discover entities from |
| `--create` | Create discovered permissions in database |
| `--dry-run` | Show what would be created without creating |

**Examples:**
```bash
# Preview discoveries for admin panel
php artisan authz:discover --panel=admin

# Create permissions for all discovered entities
php artisan authz:discover --panel=admin --create

# See what would be created without actually creating
php artisan authz:discover --dry-run
```

When saving a role through `RoleResource`, selected permissions offered by the
active panel's enabled discovered, catalog, and custom tabs are persisted
atomically for the role's guard if they do not exist yet. Excluded permissions
are never auto-persisted; unpersisted excluded, hidden-tab, or arbitrary
permission names are rejected. Existing direct permissions for the guard remain
selectable when the direct permissions tab is enabled. `authz:discover --create`
remains available for optional bulk pre-seeding and auditing, and `authz:sync`
remains for syncing config/catalog roles.

## authz:policies

Generate Laravel policies for Filament resources.

Generated record policies check the model's current owner scope with
OwnerWriteGuard before performing the permission check. Keep that guard in
place when customizing generated policies for tenant-owned models.

```bash
php artisan authz:policies [options]
```

| Option | Description |
|--------|-------------|
| `--panel=` | The panel ID to scan for resources |
| `--resource=*` | Specific resources to generate (class basenames) |
| `--path=` | Custom policy output path (default: `app/Policies`) |
| `--force` | Overwrite existing policy files |

**Examples:**
```bash
# Generate policies for all resources in admin panel
php artisan authz:policies --panel=admin

# Generate policy for specific resources
php artisan authz:policies --resource=User --resource=Order

# Generate to custom path
php artisan authz:policies --path=app/Authorization/Policies --force
```

## authz:super-admin

Create or assign the Super Admin role to a user.

```bash
php artisan authz:super-admin [options]
```

| Option | Description |
|--------|-------------|
| `--user=` | ID of existing user to assign the role |
| `--create` | Create a new user interactively |
| `--panel=` | Panel ID for guard configuration |

**Examples:**
```bash
# Interactive: search for existing user
php artisan authz:super-admin

# Assign to specific user by ID
php artisan authz:super-admin --user=1

# Create new user and assign super admin
php artisan authz:super-admin --create
```

## authz:sync

Sync roles and permissions from configuration.

```bash
php artisan authz:sync [options]
```

| Option | Description |
|--------|-------------|
| `--flush-cache` | Flush permission cache after sync |

Configure in `config/authz.php`:
```php
'sync' => [
    'permissions' => [
        'export-reports',
        'view-analytics',
    ],
    'roles' => [
        'editor' => ['post.create', 'post.update'],
        'viewer' => ['post.viewAny', 'post.view'],
    ],
],
```

**Example:**
```bash
php artisan authz:sync --flush-cache
```

## authz:seeder

Generate a production-ready seeder from existing roles and permissions.

```bash
php artisan authz:seeder [options]
```

| Option | Description |
|--------|-------------|
| `--option=` | What to include: `all`, `permissions`, or `roles` (default: `all`) |
| `--panel=` | Panel ID to discover from |
| `--generate` | Generate permissions from entities first |
| `--force` | Overwrite existing seeder file |

**Examples:**
```bash
# Generate seeder from existing database records
php artisan authz:seeder

# Generate permissions first, then create seeder
php artisan authz:seeder --generate --panel=admin

# Only include roles in seeder
php artisan authz:seeder --option=roles --force
```

The seeder is created at `database/seeders/AuthzSeeder.php` and can be run with:
```bash
php artisan db:seed --class=AuthzSeeder
```
