<?php

declare(strict_types=1);

use Illuminate\Console\Command;

arch()->preset()->php();

arch()->preset()->security();

arch('the package source declares strict types')
    ->expect('AlexVanSteenhoven\BoostExtended')
    ->toUseStrictTypes();

arch('commands live in Console/Commands')
    ->expect('AlexVanSteenhoven\BoostExtended\Console\Commands')
    ->toExtend(Command::class)
    ->toHaveSuffix('Command');

arch('only commands extend Command')
    ->expect('AlexVanSteenhoven\BoostExtended')
    ->not->toExtend(Command::class)
    ->ignoring('AlexVanSteenhoven\BoostExtended\Console\Commands');
