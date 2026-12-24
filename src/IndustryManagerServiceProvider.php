<?php

namespace IndustryManager;

use IndustryManager\Console\Commands\ImportSdeCommand;
use IndustryManager\Console\Commands\ReleasePricesCommand;
use IndustryManager\Database\Seeders\ScheduleSeeder;
use Seat\Services\AbstractSeatPlugin;

/**
 * Industry Manager service provider.
 *
 * No ESI calls. Blueprints, jobs, structures, rigs and colonies are read from
 * what SeAT already syncs; recipes, names and structure bonuses come from the
 * plugin's own copy of CCP's static data (industry-manager:sde-import). No
 * pricing in v1; that comes later through Manager Core.
 */
class IndustryManagerServiceProvider extends AbstractSeatPlugin
{
    public function boot()
    {
        if (! $this->app->routesAreCached()) {
            include __DIR__ . '/Http/routes.php';
        }

        $this->loadTranslationsFrom(__DIR__ . '/resources/lang/', 'industry-manager');
        $this->loadViewsFrom(__DIR__ . '/resources/views/', 'industry-manager');

        $this->loadMigrationsFrom(__DIR__ . '/Database/migrations/');

        // commands() covers the console. The resolving() fallback registers
        // them when a web request calls Artisan::call(), where commands() has
        // no effect.
        $imCommands = [
            ImportSdeCommand::class,
            ReleasePricesCommand::class,
        ];

        if (! empty($imCommands)) {
            $this->commands($imCommands);

            $this->app->resolving(\Illuminate\Contracts\Console\Kernel::class, function ($kernel) use ($imCommands) {
                foreach ($imCommands as $cmd) {
                    try {
                        $kernel->registerCommand($this->app->make($cmd));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning(
                            'IndustryManager: failed to register command ' . $cmd . ': ' . $e->getMessage()
                        );
                    }
                }
            });
        }

        $this->add_publications();
    }

    private function add_publications()
    {
        $this->publishes([
            __DIR__ . '/Config/industry-manager.config.php' => config_path('industry-manager.php'),
        ], ['config', 'seat']);

        $this->publishes([
            __DIR__ . '/resources/assets' => public_path('vendor/industry-manager'),
        ], ['public', 'seat']);
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/Config/Menu/package.sidebar.php', 'package.sidebar');

        $this->registerPermissions(__DIR__ . '/Config/Permissions/industry-manager.permissions.php', 'industry-manager');
        $this->registerPermissions(__DIR__ . '/Config/Permissions/industry-manager.corporation.permissions.php', 'corporation');

        $this->mergeConfigFrom(__DIR__ . '/Config/industry-manager.config.php', 'industry-manager');

        $this->registerDatabaseSeeders([
            ScheduleSeeder::class,
        ]);
    }

    public function getName(): string
    {
        return 'Industry Manager';
    }

    public function getPackageRepositoryUrl(): string
    {
        return 'https://github.com/MattFalahe/Industry-Manager';
    }

    public function getPackagistPackageName(): string
    {
        return 'industry-manager';
    }

    public function getPackagistVendorName(): string
    {
        return 'mattfalahe';
    }
}
