<?php

declare(strict_types=1);

namespace AIArmada\FilamentAuthz\Console;

use AIArmada\Authz\EntryPoints\Console\Concerns\Prohibitable;
use AIArmada\CommerceSupport\Authorization\PermissionKey;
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

        $stub = $this->getPolicyStub();

        $methods = $this->generatePolicyMethods($modelClass, $permissions);

        $imports = array_values(array_unique([
            $userModel,
            $modelClass,
            'AIArmada\\CommerceSupport\\Exceptions\\NoCurrentOwnerException',
            'AIArmada\\CommerceSupport\\Policies\\AuthorizesModelPermissions',
            'AIArmada\\CommerceSupport\\Support\\OwnerWriteGuard',
            'Illuminate\\Auth\\Access\\AuthorizationException',
            'Illuminate\\Auth\\Access\\HandlesAuthorization',
            'Illuminate\\Database\\Eloquent\\Model',
            'InvalidArgumentException',
        ]));
        sort($imports, SORT_STRING);
        $uses = implode("\n", array_map(static fn (string $class): string => "use {$class};", $imports));

        $content = str_replace(
            ['{{ namespace }}', '{{ uses }}', '{{ class }}', '{{ methods }}'],
            [mb_rtrim(app()->getNamespace(), '\\') . '\\Policies', $uses, $modelBasename . 'Policy', $methods],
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
            $action = Str::after($permission, PermissionKey::SEPARATOR);
            $methodName = Str::camel(Str::afterLast($permission, PermissionKey::SEPARATOR));

            $needsModel = in_array($methodName, ['view', 'update', 'delete', 'restore', 'forceDelete', 'replicate'], true);

            $actionLiteral = var_export($action, true);

            if ($needsModel) {
                $methods[] = <<<PHP
    public function {$methodName}({$userModel} \$user, {$modelBasename} \${$modelVariable}): bool
    {
        if (! \$this->isRecordInCurrentOwnerScope(\${$modelVariable})) {
            return false;
        }

        return \$this->hasModelPermission(\$user, {$modelBasename}::class, {$actionLiteral});
    }
PHP;
            } else {
                $methods[] = <<<PHP
    public function {$methodName}({$userModel} \$user): bool
    {
        return \$this->hasModelPermission(\$user, {$modelBasename}::class, {$actionLiteral});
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

{{ uses }}

class {{ class }}
{
    use AuthorizesModelPermissions;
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
        } catch (AuthorizationException | InvalidArgumentException | NoCurrentOwnerException) {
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
