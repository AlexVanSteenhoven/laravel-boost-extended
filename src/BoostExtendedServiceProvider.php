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
        $path = __DIR__.'/../config/boost-extended.php';
        $this->mergeConfigFrom($path, 'boost-extended');

        // Merged per agent, so that a project only has to keep the agents it changes.
        config()->set('boost-extended.agents', [...(require $path)['agents'], ...config('boost-extended.agents')]);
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
