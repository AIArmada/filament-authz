<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Concerns;

use AIArmada\CommerceSupport\Authorization\FilamentGate;
use AIArmada\CommerceSupport\Authorization\PermissionKey;
use Filament\Panel;

trait HasPanelAuthz
{
    public function canAccessPanel(Panel $panel): bool
    {
        $prefix = (string) config('filament-authz.panels.prefix', 'panel');
        $panelPermission = PermissionKey::for($prefix, $panel->getId());

        return FilamentGate::allowsFor($this, $panelPermission);
    }
}
