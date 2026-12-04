<?php

namespace Idei\Usim\Console\Commands\Support;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\UsimUserInterface;
use Idei\Usim\Models\Concerns\InteractsWithUsim;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Idei\Usim\Support\CodeModifier\ClassModifier;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InstallAppScaffoldingManager
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    /**
     * @param  array<string, string|bool>  $context
     */
    public function installCoreScreens(
        array $context,
        callable $publishStub,
        callable $line,
        callable $installTranslationManagerScaffolding,
        callable $installActorsManagerScaffolding
    ): void {
        $this->installLayout('MainLayout.php.stub', 'MainLayout.php', $context, $publishStub, $line);
        $this->installLayout('WorkbenchLayout.php.stub', 'WorkbenchLayout.php', $context, $publishStub, $line);
        $this->installLayout('workbench-layout.layout.yaml.stub', 'workbench-layout.layout.yaml', $context, $publishStub, $line);
        $this->installNavigation('Menus/MainMenu.php.stub', 'MainMenu.php', 'Menus', $context, $publishStub, $line);
        $this->installScreen('Concerns/HandlesShellActions.php.stub', 'HandlesShellActions.php', 'Concerns', $context, $publishStub, $line);
        $this->installScreen('HomeStub.php.stub', 'Home.php', null, $context, $publishStub, $line);
        $this->installScreen('MenuStub.php.stub', 'Menu.php', null, $context, $publishStub, $line);
        $this->installScreen('SidebarMenu.php.stub', 'SidebarMenu.php', null, $context, $publishStub, $line);
        $this->installScreen('SidebarSubmenuPanel.php.stub', 'SidebarSubmenuPanel.php', null, $context, $publishStub, $line);
        $this->installScreen('StatusBar.php.stub', 'StatusBar.php', null, $context, $publishStub, $line);
        $this->installScreen('Registered.php.stub', 'Registered.php', null, $context, $publishStub, $line);

        $installActorsManagerScaffolding();
        $installTranslationManagerScaffolding();
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    public function installAuthScaffolding(
        array $context,
        callable $publishStub,
        callable $line,
        callable $info,
        callable $newLine,
        callable $installMigrations,
        callable $installUsersConfigNotice
    ): void {
        $newLine();
        $info('Installing Auth services...');
        $this->installAuthServices($context, $publishStub, $line);

        $newLine();
        $info('Installing Auth screens...');
        $this->installScreen('Auth/Login.php.stub', 'Login.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/Register.php.stub', 'Register.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/LegalTerms.php.stub', 'LegalTerms.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/ForgotPassword.php.stub', 'ForgotPassword.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/ResetPassword.php.stub', 'ResetPassword.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/EmailVerified.php.stub', 'EmailVerified.php', 'Auth', $context, $publishStub, $line);
        $this->installScreen('Auth/Profile.php.stub', 'Profile.php', 'Auth', $context, $publishStub, $line);

        $newLine();
        $info('Installing Form Requests...');
        $this->installRequest('Auth/LoginRequest.php.stub', 'LoginRequest.php', 'Auth', $context, $publishStub, $line);

        $newLine();
        $info('Installing AuthController...');
        $this->installAuthController($context, $publishStub, $line);

        $newLine();
        $info('Configuring User model...');
        $this->configureUserModel($context, $publishStub, $line);

        $newLine();
        $info('Installing EventServiceProvider...');
        $this->installEventServiceProvider($context, $publishStub, $line);
        $this->registerBootstrapProviders($line);

        $newLine();
        $info('Publishing migrations...');
        $installMigrations();

        $newLine();
        $info('Publishing users config...');
        $installUsersConfigNotice();

        $newLine();
        $info('Publishing test stubs...');
        $this->installTestStubs($context, $publishStub, $line);
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installScreen(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $screensPath = (string) $context['screensPath'];
        $screensNamespace = (string) $context['screensNamespace'];
        $componentsNamespace = (string) $context['componentsNamespace'];
        $navigationNamespace = (string) ($context['navigationNamespace'] ?? 'App\\UI\\Navigation');
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $stubPath = $stubsBasePath.'/screens/'.$stubName;
        $targetDir = $subdirectory ? $screensPath.'/'.$subdirectory : $screensPath;
        $targetFile = $targetDir.'/'.$targetName;
        $namespace = $subdirectory
            ? $screensNamespace.'\\'.str_replace('/', '\\', $subdirectory)
            : $screensNamespace;

        $publishStub($stubPath, $targetFile, false, [
            '{{ namespace }}' => $namespace,
            '{{ screensNamespace }}' => $screensNamespace,
            '{{ componentsNamespace }}' => $componentsNamespace,
            '{{ navigationNamespace }}' => $navigationNamespace,
            '{{ userModel }}' => $userModelImport,
            '{{ userModelClass }}' => $userModelClass,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installNavigation(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $navigationPath = (string) ($context['navigationPath'] ?? app_path('UI/Navigation'));
        $navigationNamespace = (string) ($context['navigationNamespace'] ?? 'App\\UI\\Navigation');
        $screensNamespace = (string) $context['screensNamespace'];
        $componentsNamespace = (string) $context['componentsNamespace'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $stubPath = $stubsBasePath.'/navigation/'.$stubName;
        $targetDir = $subdirectory ? $navigationPath.'/'.$subdirectory : $navigationPath;
        $targetFile = $targetDir.'/'.$targetName;
        $namespace = $subdirectory
            ? $navigationNamespace.'\\'.str_replace('/', '\\', $subdirectory)
            : $navigationNamespace;

        $publishStub($stubPath, $targetFile, false, [
            '{{ namespace }}' => $namespace,
            '{{ navigationNamespace }}' => $navigationNamespace,
            '{{ screensNamespace }}' => $screensNamespace,
            '{{ componentsNamespace }}' => $componentsNamespace,
            '{{ userModel }}' => $userModelImport,
            '{{ userModelClass }}' => $userModelClass,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installLayout(
        string $stubName,
        string $targetName,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $layoutsPath = (string) ($context['layoutsPath'] ?? app_path('UI/Layouts'));
        $layoutsNamespace = (string) ($context['layoutsNamespace'] ?? 'App\\UI\\Layouts');
        $screensNamespace = (string) $context['screensNamespace'];
        $componentsNamespace = (string) $context['componentsNamespace'];
        $userModelImport = (string) $context['userModelImport'];

        $stubPath = $stubsBasePath.'/layouts/'.$stubName;
        $targetFile = $layoutsPath.'/'.$targetName;

        $publishStub($stubPath, $targetFile, false, [
            '{{ namespace }}' => $layoutsNamespace,
            '{{ layoutsNamespace }}' => $layoutsNamespace,
            '{{ screensNamespace }}' => $screensNamespace,
            '{{ componentsNamespace }}' => $componentsNamespace,
            '{{ userModel }}' => $userModelImport,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    protected function installComponent(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $componentsPath = (string) $context['componentsPath'];
        $componentsNamespace = (string) $context['componentsNamespace'];

        $stubPath = $stubsBasePath.'/components/'.$stubName;
        $targetDir = $subdirectory ? $componentsPath.'/'.$subdirectory : $componentsPath;
        $targetFile = $targetDir.'/'.$targetName;
        $namespace = $subdirectory
            ? $componentsNamespace.'\\'.str_replace('/', '\\', $subdirectory)
            : $componentsNamespace;

        $publishStub($stubPath, $targetFile, false, [
            '{{ componentsNamespace }}' => $namespace,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installRequest(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];

        $stubPath = $stubsBasePath.'/requests/'.$stubName;
        $targetDir = $subdirectory ? app_path('Http/Requests/'.$subdirectory) : app_path('Http/Requests');
        $targetFile = $targetDir.'/'.$targetName;
        $namespace = $subdirectory
            ? 'App\\Http\\Requests\\'.str_replace('/', '\\', $subdirectory)
            : 'App\\Http\\Requests';

        $publishStub($stubPath, $targetFile, false, [
            '{{ namespace }}' => $namespace,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installAuthServices(array $context, callable $publishStub, callable $line): void
    {
        if (! PackageMigrationPathResolver::isEloquentDriver(config('usim.repositories.users', 'eloquent'))) {
            $line('  <fg=blue>→</> Non-Eloquent users driver active; skipping Eloquent auth service stubs');

            return;
        }

        $this->installService('Auth/AuthSessionService.php.stub', 'AuthSessionService.php', 'Auth', $context, $publishStub, $line);
        $this->installService('Auth/LoginService.php.stub', 'LoginService.php', 'Auth', $context, $publishStub, $line);
        $this->installService('Auth/RegisterService.php.stub', 'RegisterService.php', 'Auth', $context, $publishStub, $line);
        $this->installService('Auth/PasswordService.php.stub', 'PasswordService.php', 'Auth', $context, $publishStub, $line);
        $this->installService('Auth/PasswordResetAction.php.stub', 'PasswordResetAction.php', 'Auth', $context, $publishStub, $line);
        $this->installService('User/UserService.php.stub', 'UserService.php', 'User', $context, $publishStub, $line);
        $this->installService('User/UsimUserService.php.stub', 'UsimUserService.php', 'User', $context, $publishStub, $line);
        $this->installService('Role/RoleService.php.stub', 'RoleService.php', 'Role', $context, $publishStub, $line);
        $this->installService('Units/UnitContextResolver.php.stub', 'UnitContextResolver.php', 'Units', $context, $publishStub, $line);
        $this->installService('Units/UsimUnitsService.php.stub', 'UsimUnitsService.php', 'Units', $context, $publishStub, $line);
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installService(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $stubPath = $stubsBasePath.'/services/'.$stubName;
        $targetDir = $subdirectory ? app_path('Services/'.$subdirectory) : app_path('Services');
        $targetFile = $targetDir.'/'.$targetName;
        $namespace = $subdirectory
            ? 'App\\Services\\'.str_replace('/', '\\', $subdirectory)
            : 'App\\Services';

        $publishStub($stubPath, $targetFile, false, [
            '{{ namespace }}' => $namespace,
            '{{ userModel }}' => $userModelImport,
            '{{ userModelClass }}' => $userModelClass,
        ]);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installTestStubs(array $context, callable $publishStub, callable $line): void
    {
        $this->installTestFile('Support/usim_bootstrap.php.stub', 'usim_bootstrap.php', 'Support', $context, $publishStub, $line);
        $this->installTestFile('Traits/UsimTestHelpers.php.stub', 'UsimTestHelpers.php', 'Traits', $context, $publishStub, $line);
        $this->installTestFile(
            'Pest.php.stub',
            'Pest.php',
            null,
            $context,
            $publishStub,
            $line,
            function (string $path): void {
                $this->addRequireToPest($path);
            }
        );
        $this->installTestFile(
            'TestCase.php.stub',
            'TestCase.php',
            null,
            $context,
            $publishStub,
            $line,
            function (string $path) use ($line): void {
                $this->addUsimTestHelpersToTestCase($path, $line);
            }
        );

        $this->installTestFile('Support/UiScreenTestHelpers.php.stub', 'UiScreenTestHelpers.php', 'Support', $context, $publishStub, $line);
        $this->installTestFile('Support/UiMemoryRenderer.php.stub', 'UiMemoryRenderer.php', 'Support', $context, $publishStub, $line);
        $this->installTestFile('Support/UiComponentRef.php.stub', 'UiComponentRef.php', 'Support', $context, $publishStub, $line);
        $this->installTestFile('Support/UiScenario.php.stub', 'UiScenario.php', 'Support', $context, $publishStub, $line);
        $this->installTestFile('Support/UiPayloadHelpers.php.stub', 'UiPayloadHelpers.php', 'Support', $context, $publishStub, $line);

        $this->installTestFile('Feature/HomeMenuScreenTest.php.stub', 'HomeMenuScreenTest.php', 'Feature', $context, $publishStub, $line);
        $this->installTestFile('Feature/LoginScreenTest.php.stub', 'LoginScreenTest.php', 'Feature', $context, $publishStub, $line);
        $this->installTestFile('Feature/PasswordRecoveryUiTest.php.stub', 'PasswordRecoveryUiTest.php', 'Feature', $context, $publishStub, $line);
        $this->installTestFile('Feature/UiAuthEventsContractTest.php.stub', 'UiAuthEventsContractTest.php', 'Feature', $context, $publishStub, $line);
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installTestFile(
        string $stubName,
        string $targetName,
        ?string $subdirectory,
        array $context,
        callable $publishStub,
        callable $line,
        ?callable $postInstallCallback = null
    ): void {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];
        $screensNamespace = (string) $context['screensNamespace'];

        $stubPath = $stubsBasePath.'/tests/'.$stubName;
        $targetDir = $subdirectory ? base_path('tests/'.$subdirectory) : base_path('tests');
        $targetFile = $targetDir.'/'.$targetName;

        $publishStub($stubPath, $targetFile, false, [
            '{{ userModel }}' => $userModelImport,
            '{{ userModelClass }}' => $userModelClass,
            '{{ screensNamespace }}' => $screensNamespace,
        ], $postInstallCallback);

        $relativePath = $this->toRelativePath($targetFile);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    private function addUsimTestHelpersToTestCase(string $path, callable $line): void
    {
        $line('  <fg=green>✓</> Adding traits to TestCase.php...');
        ClassModifier::addTraitToClass($path, 'TestCase', RefreshDatabase::class);
        ClassModifier::addTraitToClass($path, 'TestCase', 'Tests\\Traits\\UsimTestHelpers');
    }

    private function addRequireToPest(string $path): void
    {
        if (! $this->files->exists($path)) {
            return;
        }

        $content = $this->files->get($path);
        $line = "require_once __DIR__ . '/Support/usim_bootstrap.php';";
        if (str_contains($content, $line)) {
            return;
        }

        $updated = preg_replace('/<\?php\s*/', "<?php\n\n{$line}\n\n", $content, 1);
        if (is_string($updated)) {
            $this->files->put($path, $updated);
        }
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installAuthController(array $context, callable $publishStub, callable $line): void
    {
        $stubsBasePath = (string) $context['stubsBasePath'];
        $userModelImport = (string) $context['userModelImport'];
        $userModelClass = (string) $context['userModelClass'];

        $controllerPath = app_path('Http/Controllers/Api/AuthController.php');
        $stubPath = $stubsBasePath.'/controllers/Api/AuthController.php.stub';

        $publishStub($stubPath, $controllerPath, false, [
            '{{ namespace }}' => 'App\\Http\\Controllers\\Api',
            '{{ userModel }}' => $userModelImport,
            '{{ userModelClass }}' => $userModelClass,
        ]);

        $relativePath = $this->toRelativePath($controllerPath);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    /**
     * Configures the User model for USIM auth requirements using InteractsWithUsim.
     *
     * @param  array<string, string|bool>  $context
     */
    public function configureUserModel(
        array $context,
        callable $publishStub,
        callable $line,
        ?string $targetUserModelPath = null,
    ): void {
        if (! PackageMigrationPathResolver::isEloquentDriver(config('usim.repositories.users', 'eloquent'))) {
            $line('  <fg=blue>→</> Non-Eloquent users driver active; skipping User model configuration');

            return;
        }

        $stubsBasePath = (string) $context['stubsBasePath'];
        $stubPath = $stubsBasePath.'/models/User.php.stub';
        $userModelPath = $targetUserModelPath ?? app_path('Models/User.php');
        $userModelClass = (string) ($context['userModelClass'] ?? 'User');

        if (! $this->files->exists($userModelPath)) {
            $publishStub($stubPath, $userModelPath, false, [
                '{{ namespace }}' => 'App\\Models',
            ]);

            $line('  <fg=green>✓</> User model created with InteractsWithUsim');

            return;
        }

        ClassModifier::addTraitToClass($userModelPath, $userModelClass, InteractsWithUsim::class);
        ClassModifier::addInterface($userModelPath, $userModelClass, AuthorizableActorInterface::class);
        ClassModifier::addInterface($userModelPath, $userModelClass, UsimUserInterface::class);
        ClassModifier::addInterface($userModelPath, $userModelClass, MustVerifyEmail::class);
        ClassModifier::addInterface($userModelPath, $userModelClass, CanResetPassword::class);

        $line('  <fg=green>✓</> User model configured with InteractsWithUsim');
    }

    /**
     * @param  array<string, string|bool>  $context
     */
    private function installEventServiceProvider(array $context, callable $publishStub, callable $line): void
    {
        $stubsBasePath = (string) $context['stubsBasePath'];

        $targetPath = app_path('Providers/EventServiceProvider.php');
        $stubPath = $stubsBasePath.'/providers/EventServiceProvider.php.stub';

        $publishStub($stubPath, $targetPath, false, [
            '{{ namespace }}' => 'App\\Providers',
        ]);

        $relativePath = $this->toRelativePath($targetPath);
        $line("  <fg=green>✓</> {$relativePath}");
    }

    private function registerBootstrapProviders(callable $line): void
    {
        $providersPath = base_path('bootstrap/providers.php');

        if (! $this->files->exists($providersPath)) {
            $line('  <fg=yellow>!</> bootstrap/providers.php not found, skipping');

            return;
        }

        $contents = $this->files->get($providersPath);

        if (str_contains($contents, 'EventServiceProvider')) {
            $line('  <fg=blue>→</> EventServiceProvider already in bootstrap/providers.php');

            return;
        }

        $pos = strrpos($contents, '];');
        if ($pos !== false) {
            $contents = substr($contents, 0, $pos)
                ."    App\\Providers\\EventServiceProvider::class,\n];"
                .substr($contents, $pos + 2);

            $this->files->put($providersPath, $contents);
            $line('  <fg=green>✓</> EventServiceProvider registered in bootstrap/providers.php');
        }
    }

    private function toRelativePath(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $normalized = str_replace('\\', '/', $path);

        return str_starts_with($normalized, $base)
            ? substr($normalized, strlen($base))
            : $path;
    }
}
