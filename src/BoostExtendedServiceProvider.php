<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended;

use AlexVanSteenhoven\BoostExtended\Listeners\SyncAfterBoost;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class BoostExtendedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/boost-extended.php', 'boost-extended');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/boost-extended.php' => config_path('boost-extended.php'),
        ], 'boost-extended-config');

        Event::listen(CommandFinished::class, SyncAfterBoost::class);
    }
}
