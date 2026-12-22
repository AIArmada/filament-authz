<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Http\Middleware;

use AIArmada\Authz\Features\Impersonation\Api\ImpersonationApi;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

final class AuthenticateImpersonation extends Authenticate
{
    public function __construct(
        AuthFactory $auth,
        private readonly ImpersonationApi $impersonation,
    ) {
        parent::__construct($auth);
    }

    /**
     * @param  Request  $request
     * @param  array<int, string|null>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        parent::authenticate($request, $guards !== [] ? $guards : $this->resolveGuards($request));
    }

    /**
     * @param  Request  $request
     * @param  array<int, string|null>  $guards
     */
    protected function unauthenticated($request, array $guards): never
    {
        if ($request->expectsJson()) {
            throw new AuthenticationException('Unauthenticated.', $guards);
        }

        $redirectTo = $this->redirectTo($request);

        if ($redirectTo === null) {
            throw new HttpException(401, 'Unauthenticated.');
        }

        throw new AuthenticationException('Unauthenticated.', $guards, $redirectTo);
    }

    protected function redirectTo(Request $request): ?string
    {
        $panel = $this->resolvePanel();

        if ($panel instanceof Panel && $panel->hasLogin()) {
            try {
                $loginUrl = $panel->getLoginUrl();

                if ($loginUrl !== null) {
                    return $loginUrl;
                }
            } catch (RouteNotFoundException) {
            }
        }

        try {
            $redirect = parent::redirectTo($request);

            if ($redirect !== null) {
                return $redirect;
            }
        } catch (RouteNotFoundException) {
        }

        return Route::has('login') ? route('login') : null;
    }

    /**
     * @return list<string|null>
     */
    private function resolveGuards(Request $request): array
    {
        $isLeaveRoute = $request->routeIs('filament-authz.impersonate.leave');

        $candidates = ($isLeaveRoute || $this->impersonation->isImpersonating())
            ? [
                $this->impersonation->getImpersonatedGuardName(),
                config('authz.impersonate.guard', 'web'),
                $this->resolvePanel()?->getAuthGuard(),
            ]
            : [
                $this->resolvePanel()?->getAuthGuard(),
            ];

        $guards = [];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }

            if (! is_array(config("auth.guards.{$candidate}"))) {
                continue;
            }

            if (! in_array($candidate, $guards, true)) {
                $guards[] = $candidate;
            }
        }

        return $guards !== [] ? $guards : [null];
    }

    private function resolvePanel(): ?Panel
    {
        $panel = Filament::getCurrentPanel();

        if ($panel instanceof Panel) {
            return $panel;
        }

        $panels = Filament::getPanels();

        foreach ($panels as $candidate) {
            if ($candidate->isDefault()) {
                return $candidate;
            }
        }

        if (count($panels) === 1) {
            return reset($panels);
        }

        return null;
    }
}
