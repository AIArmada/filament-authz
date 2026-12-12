<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Console;

use AIArmada\Authz\EntryPoints\Console\Concerns\Prohibitable;
use AIArmada\FilamentAuthz\Facades\FilamentAuthz;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\select;
use function Laravel\Prompts\warning;

/**
 * Generate Laravel policies for Filament resources.
 *
 * Features:
 * - Cleaner policy stubs
 * - Support for UUID models
 * - Proper type hints
 */
class GeneratePoliciesCommand extends Command
{
    use Prohibitable;

    protected $signature = 'authz:policies
        {--panel= : The panel ID}
        {--resource=* : Specific resources (class basenames)}
        {--path= : Custom policy path}
        {--force : Overwrite existing policies}';

    protected $description = 'Generate Laravel policies for Filament resources.';

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->initializeProhibitable()) {
            return self::FAILURE;
        }

        $panelId = $this->getPanelId();

        if ($panelId === null) {
            return self::FAILURE;
        }

        $panel = Filament::getPanel($panelId);

        if ($panel === null) {
            warning("Panel '{$panelId}' not found.");

            return self::FAILURE;
        }

        Filament::setCurrentPanel($panel);

        $resources = $this->getTargetResources($panel);

        if ($resources->isEmpty()) {
            warning('No resources found to generate policies for.');

            return self::SUCCESS;
        }

        $path = $this->option('path') ?: app_path('Policies');
        $force = (bool) $this->option('force');

        $this->files->ensureDirectoryExists($path);

        $generated = 0;
        $skipped = 0;

        foreach ($resources as $resource) {
            $modelClass = $resource['model'] ?? null;

            if ($modelClass === null) {
                continue;
            }

            $policyPath = $path . '/' . class_basename($modelClass) . 'Policy.php';

            if ($this->files->exists($policyPath) && ! $force) {
                $skipped++;

                continue;
            }

            $this->generatePolicy($modelClass, $resource['permissions'], $policyPath);
            $generated++;
        }

        $this->newLine();
        note('<fg=green;options=bold>Policy Generation Summary:</>');
        info("Generated: {$generated} policies");

        if ($skipped > 0) {
            info("Skipped: {$skipped} (already exist, use --force to overwrite)");
        }

        info("Path: {$path}");

        return self::SUCCESS;
    }

    protected function getPanelId(): ?string
    {
        $panelId = $this->input->getOption('panel');

        if ($panelId !== null) {
            return is_string($panelId) || is_int($panelId) ? (string) $panelId : null;
        }

        $panels = collect(Filament::getPanels())->keys()->all();

        if (count($panels) === 0) {
            warning('No Filament panels found.');

            return null;
        }

        if (count($panels) === 1) {
            return (string) $panels[0];
        }

        return (string) select(
            label: 'Which panel?',
            options: $panels,
        );
    }

    /**
     * @return Collection<int, array{type: string, class: class-string, subject: string, permissions: array<string, string>, actions: array<string, string>, label: string, model: class-string<Model>|null}>
     */
    protected function getTargetResources(Panel $panel): Collection
    {
        $resources = FilamentAuthz::getResources($panel);
        $targetNames = $this->option('resource');

        if (empty($targetNames)) {
            return $resources;
        }

        return $resources->filter(function (array $resource) use ($targetNames): bool {
            $basename = class_basename($resource['class']);

            return in_array($basename, $targetNames, true)
                || in_array(str_replace('Resource', '', $basename), $targetNames, true);
        });
    }

    /**
     * @param  class-string  $modelClass
     * @param  array<string, string>  $permissions
     */
    protected function generatePolicy(string $modelClass, array $permissions, string $path): void
    {
        $modelBasename = class_basename($modelClass);
        $userModel = $this->getUserModel();
        $userBasename = class_basename($userModel);

        $stub = $this->getPolicyStub();

        $methods = $this->generatePolicyMethods($modelClass, $permissions);

        $content = str_replace(
            ['{{ namespace }}', '{{ class }}', '{{ userModel }}', '{{ userClass }}', '{{ model }}', '{{ modelVariable }}', '{{ methods }}'],
            [mb_rtrim(app()->getNamespace(), '\\') . '\\Policies', $modelBasename . 'Policy', $userModel, $userBasename, $modelClass, Str::camel($modelBasename), $methods],
            $stub
        );

        $this->files->put($path, $content);
    }

    /**
     * @param  class-string  $modelClass
     * @param  array<string, string>  $permissions
     */
    protected function generatePolicyMethods(string $modelClass, array $permissions): string
    {
        $modelBasename = class_basename($modelClass);
        $modelVariable = Str::camel($modelBasename);
        $userModel = class_basename($this->getUserModel());

        $methods = [];

        foreach ($permissions as $permission => $label) {
            $action = Str::afterLast($permission, config('authz.permissions.separator', '.'));
            $methodName = Str::camel($action);

            $needsModel = in_array($methodName, ['view', 'update', 'delete', 'restore', 'forceDelete', 'replicate'], true);

            // Permission names are discovery-derived but can contain quotes;
            // var_export() keeps the generated string literal valid PHP.
            $permissionLiteral = var_export($permission, true);

            if ($needsModel) {
                $methods[] = <<<PHP
    /**
     * Determine whether the user can {$action} the model.
     */
    public function {$methodName}({$userModel} \$user, {$modelBasename} \${$modelVariable}): bool
    {
        if (! \$this->isRecordInCurrentOwnerScope(\${$modelVariable})) {
            return false;
        }

        return \$user->can({$permissionLiteral});
    }
PHP;
            } else {
                $methods[] = <<<PHP
    /**
     * Determine whether the user can {$action}.
     */
    public function {$methodName}({$userModel} \$user): bool
    {
        return \$user->can({$permissionLiteral});
    }
PHP;
            }
        }

        return implode("\n\n", $methods);
    }

    protected function getPolicyStub(): string
    {
        return <<<'STUB'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use {{ userModel }};
use {{ model }};
use AIArmada\CommerceSupport\Exceptions\NoCurrentOwnerException;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class {{ class }}
{
    use HandlesAuthorization;

    private function isRecordInCurrentOwnerScope(Model $model): bool
    {
        if (method_exists($model, 'ownerScopeConfig') && ! $model::ownerScopeConfig()->enabled) {
            return true;
        }

        if (! method_exists($model, 'scopeForOwner')) {
            return true;
        }

        try {
            OwnerWriteGuard::findOrFailForOwner($model::class, $model->getKey());
        } catch (AuthorizationException|InvalidArgumentException|NoCurrentOwnerException) {
            return false;
        }

        return true;
    }

{{ methods }}
}
STUB;
    }

    protected function getUserModel(): string
    {
        $guard = config('authz.guards.0', 'web');
        $provider = config("auth.guards.{$guard}.provider");
        $configured = config("auth.providers.{$provider}.model");

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return mb_rtrim(app()->getNamespace(), '\\') . '\\Models\\User';
    }
}
