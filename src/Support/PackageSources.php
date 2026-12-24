<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

/** Finds direct Composer and npm dependencies that ship subagents or commands. */
final class PackageSources
{
    public function __construct(private readonly string $root) {}

    /** @return array<string, array<string, string>> package name => kind => folder */
    public function available(): array
    {
        $composer = $this->json('composer.json');
        $npm = $this->json('package.json');
        $found = [];

        foreach ([
            [$composer['config']['vendor-dir'] ?? 'vendor', [...$composer['require'] ?? [], ...$composer['require-dev'] ?? []]],
            ['node_modules', [...$npm['dependencies'] ?? [], ...$npm['devDependencies'] ?? []]],
        ] as [$directory, $packages]) {
            foreach (array_keys($packages) as $name) {
                foreach (['subagents', 'commands'] as $kind) {
                    $path = "{$this->root}/{$directory}/{$name}/resources/boost/{$kind}";

                    if (is_dir($path)) {
                        $found[$name][$kind] ??= $path;
                    }
                }
            }
        }

        ksort($found);

        return $found;
    }

    /** @return array<string, mixed> */
    private function json(string $file): array
    {
        $path = "{$this->root}/{$file}";
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }
}
