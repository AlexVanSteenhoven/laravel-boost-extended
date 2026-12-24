<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended;

use AlexVanSteenhoven\BoostExtended\Listeners\SyncAfterBoost;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class BoostExtendedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/boost-extended.php', 'boost-extended');

        // One instance, as it remembers settings between the two events.
        $this->app->singleton(SyncAfterBoost::class);
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/boost-extended.php' => config_path('boost-extended.php'),
        ], 'boost-extended-config');

        Event::listen(CommandStarting::class, [SyncAfterBoost::class, 'starting']);
        Event::listen(CommandFinished::class, [SyncAfterBoost::class, 'finished']);
    }
}
