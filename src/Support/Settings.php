<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** The choices made in the wizard, stored in boost-extended.json. */
final class Settings
{
    private const FILE = 'boost-extended.json';

    /**
     * @param  array<int, string>  $packages
     * @param  array<string, array<string, string>>  $models  agent => tier => model
     */
    public function __construct(public array $packages = [], public array $models = []) {}

    public static function exists(string $root): bool
    {
        return is_file($root.'/'.self::FILE);
    }

    public static function load(string $root): self
    {
        if (! self::exists($root)) {
            return new self;
        }

        $data = json_decode((string) file_get_contents($root.'/'.self::FILE), true);

        // Treating a broken file as empty would delete the files of every package.
        if (Validator::make(['settings' => $data], [
            'settings' => 'array',
            'settings.packages' => 'array',
            'settings.packages.*' => 'string',
            'settings.models' => 'array',
            'settings.models.*' => 'array',
            'settings.models.*.*' => 'string',
        ])->fails() || ! is_array($data)) {
            throw new RuntimeException(self::FILE.' is not valid. Fix it, or delete it and run boost-extended:install.');
        }

        return new self($data['packages'] ?? [], $data['models'] ?? []);
    }

    public function save(string $root): void
    {
        $json = json_encode(
            ['models' => (object) $this->models, 'packages' => array_values($this->packages)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        if (@file_put_contents($root.'/'.self::FILE, $json."\n") === false) {
            throw new RuntimeException('Could not write '.self::FILE.'.');
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $agents
     * @return array<string, array<string, mixed>>
     */
    public function applyTo(array $agents): array
    {
        foreach ($this->models as $agent => $tiers) {
            foreach ($tiers as $tier => $model) {
                $agents[$agent]['models'][$tier]['model'] = $model;
            }
        }

        return $agents;
    }
}
