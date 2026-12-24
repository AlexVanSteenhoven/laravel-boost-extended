<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** The settings under "extended" in boost.json. */
final class Settings
{
    private const FILE = 'boost.json';

    private const KEY = 'extended';

    public const EMPTY = ['models' => [], 'packages' => []];

    /**
     * @param  array<int, string>  $packages
     * @param  array<string, array<string, string>>  $models  agent => tier => model
     */
    public function __construct(public readonly array $packages = [], public readonly array $models = []) {}

    public static function load(string $root): self
    {
        $data = self::raw($root) ?? [];

        // Treating broken settings as empty would delete the files of every package.
        if (! is_array($data) || Validator::make($data, [
            'packages' => 'array',
            'packages.*' => 'string',
            'models' => 'array',
            'models.*' => 'array',
            'models.*.*' => 'string',
        ])->fails()) {
            throw new RuntimeException('"'.self::KEY.'" in '.self::FILE.' is not valid. Fix it, or remove it to start again.');
        }

        return new self($data['packages'] ?? [], $data['models'] ?? []);
    }

    /** The settings exactly as stored, or null when there are none. */
    public static function raw(string $root): mixed
    {
        return self::file($root)[self::KEY] ?? null;
    }

    /** Adds the settings to boost.json, unless it already has some. */
    public static function add(string $root, mixed $raw): void
    {
        if (self::raw($root) === null) {
            self::write($root, $raw);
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

    /** @return array<string, mixed>|null null when the file is missing or not valid */
    private static function file(string $root): ?array
    {
        $path = $root.'/'.self::FILE;
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : null;
    }

    private static function write(string $root, mixed $raw): void
    {
        $path = $root.'/'.self::FILE;
        $data = self::file($root);

        if ($data === null && is_file($path)) {
            throw new RuntimeException(self::FILE.' is not valid JSON.');
        }

        $data[self::KEY] = $raw;
        // Same order and format as Boost, so the file does not change back and forth.
        ksort($data);
        // Boost 2.7 ends the file with "\r\n" on Windows, newer versions with "\n".
        $end = is_file($path) && str_ends_with((string) file_get_contents($path), "\r\n") ? "\r\n" : "\n";

        if (@file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).$end) === false) {
            throw new RuntimeException('Could not write '.self::FILE.'.');
        }
    }
}
