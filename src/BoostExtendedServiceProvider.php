<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended;

use AlexVanSteenhoven\BoostExtended\Console\Commands\InstallCommand;
use AlexVanSteenhoven\BoostExtended\Console\Commands\SyncCommand;
use AlexVanSteenhoven\BoostExtended\Support\Settings;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

class BoostExtendedServiceProvider extends ServiceProvider
{
    private mixed $settings = null;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/boost-extended.php', 'boost-extended');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([InstallCommand::class, SyncCommand::class]);

        $this->publishes([
            __DIR__.'/../config/boost-extended.php' => config_path('boost-extended.php'),
        ], 'boost-extended-config');

        Event::listen(CommandStarting::class, $this->rememberSettings(...));
        Event::listen(CommandFinished::class, $this->syncAfterBoost(...));
    }

    private function rememberSettings(CommandStarting $event): void
    {
        if ($event->command === 'boost:install') {
            $this->settings = Settings::raw(base_path());
        }
    }

    private function syncAfterBoost(CommandFinished $event): void
    {
        if (! in_array($event->command, ['boost:install', 'boost:update'], true)) {
            return;
        }

        // Boost has done its work by now, so a problem here must not make it fail.
        try {
            // Also when Boost failed, as it may have deleted boost.json before that.
            if ($event->command === 'boost:install') {
                Settings::restore(base_path(), $this->settings);
            }

            if ($event->exitCode !== 0) {
                return;
            }

            Artisan::call('boost-extended:sync', [], $event->output);

            if ($event->command === 'boost:install' && Settings::raw(base_path()) === null) {
                $event->output->writeln('Run "php artisan boost-extended:install" to choose models and packages for subagents.');
            }
        } catch (Throwable $e) {
            $event->output->writeln("<error>Subagents and commands could not be synced: {$e->getMessage()}</error>");
        }
    }
}
