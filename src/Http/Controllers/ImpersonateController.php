<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Http\Controllers;

use AIArmada\Authz\Features\Impersonation\Api\ImpersonationApi;
use AIArmada\Authz\Features\Impersonation\Queries\ImpersonationScopeGuard;
use AIArmada\Authz\Features\Impersonation\Support\BackToUrlSanitizer;
use AIArmada\Authz\Support\UserRoleChecker;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ImpersonateController
{
    public function __invoke(Request $request, string $userId): RedirectResponse
    {
        abort_unless(config('filament-authz.impersonate.enabled', true), 404);

        $currentUser = $request->user();
        $guard = (string) config('authz.impersonate.guard', 'web');

        if (! $currentUser instanceof Authenticatable) {
            abort(403, 'Not authenticated');
        }

        if (app(ImpersonationApi::class)->isImpersonating()) {
            abort(403, 'Already impersonating');
        }

        if (! self::isAuthorizedImpersonator($currentUser)) {
            abort(403, 'Not authorized to impersonate users');
        }

        /** @var class-string<Model&Authenticatable> $userModelClass */
        $userModelClass = self::resolveUserModelClass($guard);

        /** @var Authenticatable|null $targetUser */
        $targetUser = ImpersonationScopeGuard::applyScopeToUserQuery(
            $userModelClass::query()->whereKey($userId)
        )->first();

        if ($targetUser === null) {
            abort(404, 'User not found');
        }

        if ($currentUser::class === $targetUser::class && (string) $currentUser->getAuthIdentifier() === (string) $targetUser->getAuthIdentifier()) {
            abort(403, 'Cannot impersonate yourself');
        }

        if (method_exists($targetUser, 'canBeImpersonated') && ! $targetUser->canBeImpersonated()) {
            abort(403, 'This user cannot be impersonated');
        }

        $backTo = BackToUrlSanitizer::sanitize($request->header('referer') ?? self::resolveFallbackBackTo());
        $impersonateManager = app(ImpersonationApi::class);

        if (! $impersonateManager->take($currentUser, $targetUser, $guard, $backTo)) {
            abort(500, 'Unable to start impersonation');
        }

        $redirectTo = self::sanitizeRedirectPath($request->input('redirect_to', '/'));

        return redirect($redirectTo)->with('status', __('filament-authz::filament-authz.impersonate.started_message', ['name' => $targetUser->name ?? $targetUser->email ?? 'User']));
    }

    private static function resolveFallbackBackTo(): string
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel) {
            $panels = Filament::getPanels();

            foreach ($panels as $candidate) {
                if ($candidate->isDefault()) {
                    $panel = $candidate;

                    break;
                }
            }

            if (! $panel instanceof Panel && count($panels) === 1) {
                $panel = reset($panels);
            }
        }

        if (! $panel instanceof Panel) {
            return '/';
        }

        return $panel->getUrl() ?? '/';
    }

    private static function isAuthorizedImpersonator(Authenticatable $actor): bool
    {
        if (method_exists($actor, 'canImpersonate')) {
            return (bool) $actor->canImpersonate();
        }

        $superAdminRole = (string) config('authz.super_admin_role', '');

        if ($superAdminRole === '') {
            return false;
        }

        return UserRoleChecker::hasGlobalRole($actor, $superAdminRole);
    }

    /**
     * @return class-string<Model&Authenticatable>
     */
    private static function resolveUserModelClass(string $guard): string
    {
        $provider = config("auth.guards.{$guard}.provider");

        if (! is_string($provider) || $provider === '') {
            throw new RuntimeException("Auth guard [{$guard}] has no configured provider.");
        }

        $userModelClass = config("auth.providers.{$provider}.model");

        if (! is_string($userModelClass) || $userModelClass === '') {
            throw new RuntimeException("Auth provider [{$provider}] has no configured user model class.");
        }

        if (! class_exists($userModelClass) || ! is_a($userModelClass, Model::class, true) || ! is_a($userModelClass, Authenticatable::class, true)) {
            throw new RuntimeException("Auth provider [{$provider}] model [{$userModelClass}] must implement Model and Authenticatable.");
        }

        return $userModelClass;
    }

    private static function sanitizeRedirectPath(mixed $path): string
    {
        if (! is_string($path) || $path === '') {
            return '/';
        }

        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*:\/\//', $path) === 1) {
            return '/';
        }

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/';
        }

        $normalizedPath = '/' . mb_ltrim($path, '/');
        $allowedPaths = self::allowedRedirectPaths();

        return in_array($normalizedPath, $allowedPaths, true) ? $normalizedPath : '/';
    }

    /**
     * @return list<string>
     */
    private static function allowedRedirectPaths(): array
    {
        $paths = ['/'];

        foreach (Filament::getPanels() as $panel) {
            $paths[] = '/' . mb_ltrim((string) $panel->getPath(), '/');
        }

        return array_values(array_unique($paths));
    }
}
