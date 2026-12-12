<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Support;

use AIArmada\FilamentAuthz\FilamentAuthzPlugin;
use Filament\Panel;

/**
 * Resolve entity exclusions for a panel.
 *
 * An explicit per-panel fluent setting wins; otherwise global config
 * applies. This keeps multi-panel apps isolated: unlike the old
 * last-registered-panel-wins global writes, one panel's exclusions never
 * leak into another panel's discovery.
 */
final class PanelExclusions
{
    /**
     * @param  'resources'|'pages'|'widgets'|'panels'  $type
     * @return list<string>
     */
    public static function resolve(?Panel $panel, string $type): array
    {
        $override = null;

        if ($type === 'resources') {
            $override = FilamentAuthzPlugin::resolveForPanel($panel)?->getExcludedResourcesOverride();
        } elseif ($type === 'pages') {
            $override = FilamentAuthzPlugin::resolveForPanel($panel)?->getExcludedPagesOverride();
        } elseif ($type === 'widgets') {
            $override = FilamentAuthzPlugin::resolveForPanel($panel)?->getExcludedWidgetsOverride();
        } elseif ($type === 'panels') {
            $override = FilamentAuthzPlugin::resolveForPanel($panel)?->getExcludedPanelsOverride();
        }

        if ($override !== null) {
            return $override;
        }

        $configured = config("filament-authz.{$type}.exclude", []);

        return is_array($configured) ? array_values($configured) : [];
    }
}
