<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use RuntimeException;

/** Finds direct Composer and npm dependencies that ship subagents or commands. */
final class PackageSources
{
    public function __construct(private readonly string $root) {}

    /** @return array<string, array<string, string>> package name => kind => folder */
    public function available(): array
    {
        $found = [];

        foreach ($this->dependencies() as $name => $folders) {
            foreach ($folders as $folder) {
                foreach (['subagents', 'commands'] as $kind) {
                    if (is_dir("{$folder}/resources/boost/{$kind}")) {
                        $found[$name][$kind] ??= "{$folder}/resources/boost/{$kind}";
                    }
                }
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * The given packages that the project requires, but that are not installed right now.
     *
     * @param  array<int, string>  $packages
     * @return array<int, string>
     */
    public function missing(array $packages): array
    {
        $dependencies = $this->dependencies();

        return array_values(array_filter(
            $packages,
            fn (string $name): bool => isset($dependencies[$name]) && array_filter($dependencies[$name], is_dir(...)) === [],
        ));
    }

    /** @return array<string, array<int, string>> package name => folders where it can be installed */
    private function dependencies(): array
    {
        $composer = $this->json('composer.json');
        $npm = $this->json('package.json');
        $vendor = data_get($composer, 'config.vendor-dir');
        $vendor = is_string($vendor) ? $vendor : 'vendor';
        $folders = [];

        // shortcut: COMPOSER_VENDOR_DIR is not read, add it when someone uses it.
        foreach ([
            [preg_match('~^([A-Za-z]:)?[/\\\\]~', $vendor) === 1 ? $vendor : "{$this->root}/{$vendor}", $composer, ['require', 'require-dev']],
            ["{$this->root}/node_modules", $npm, ['dependencies', 'devDependencies']],
        ] as [$directory, $json, $keys]) {
            foreach ($keys as $key) {
                foreach (is_array($json[$key] ?? null) ? array_keys($json[$key]) : [] as $name) {
                    $folders[(string) $name][] = "{$directory}/{$name}";
                }
            }
        }

        return $folders;
    }

    /** @return array<array-key, mixed> */
    private function json(string $file): array
    {
        $path = "{$this->root}/{$file}";
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];

        // Treating a broken file as empty would delete the files of every package.
        if (! is_array($data)) {
            throw new RuntimeException("{$file} is not valid JSON.");
        }

        return $data;
    }
}
