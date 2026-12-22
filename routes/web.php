<?php

declare(strict_types=1);

use AIArmada\Authz\Features\Impersonation\EntryPoints\Http\LeaveImpersonationController;
use AIArmada\FilamentAuthz\Http\Controllers\ImpersonateController;
use AIArmada\FilamentAuthz\Http\Middleware\AuthenticateImpersonation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;

$middleware = Arr::wrap(config('filament-authz.impersonate.middleware', ['web', AuthenticateImpersonation::class]));

Route::middleware($middleware)
    ->prefix('filament-authz')
    ->group(function (): void {
        Route::post('impersonate/leave', LeaveImpersonationController::class)
            ->name('filament-authz.impersonate.leave');

        Route::post('impersonate/{userId}', ImpersonateController::class)
            ->name('filament-authz.impersonate');
    });
