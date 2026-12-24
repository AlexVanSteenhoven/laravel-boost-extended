<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended;

use AlexVanSteenhoven\BoostExtended\Exceptions\SourceException;
use AlexVanSteenhoven\BoostExtended\Support\BladeRenderer;
use AlexVanSteenhoven\BoostExtended\Support\PackageSources;
use Illuminate\Support\Str;

/** Turns .ai/subagents and .ai/commands into the files each agent reads. */
final class Syncer
{
    private SyncResult $result;

    /** @var array<string, string> path => content */
    private array $files;

    /** @var array<int, string> existing output of a source that has an error */
    private array $kept;

    /** @var array<int, string> packages that are switched on, but not installed right now */
    private array $missing;

    /** @param  array<string, array<string, mixed>>  $config  the "agents" part of the config */
    public function __construct(private readonly string $root, private readonly array $config) {}

    /**
     * @param  array<int, string>  $agents  names as used in boost.json
     * @param  array<int, string>  $packages  packages that are switched on
     * @param  bool|array<int, string>  $replace  handwritten files that may be replaced; true for all
     */
    public function sync(array $agents, array $packages = [], bool|array $replace = false): SyncResult
    {
        $this->result = new SyncResult;
        $this->files = [];
        $this->kept = [];

        $formats = [];

        foreach (array_unique($agents) as $agent) {
            if (isset(AgentFormat::all()[$agent])) {
                $formats[$agent] = AgentFormat::all()[$agent];
            } else {
                $this->result->notices[] = "{$agent} is not supported, so it gets no subagents or commands.";
            }
        }

        $packageSources = new PackageSources($this->root);
        $available = $packageSources->available();
        $this->missing = $packageSources->missing($packages);

        foreach ($this->missing as $package) {
            $this->result->warnings[] = "{$package} is not installed, so its files stay as they are.";
        }

        $unused = array_diff(array_keys($available), $packages);

        if ($unused !== []) {
            $this->result->notices[] = 'These packages offer subagents or commands: '.implode(', ', $unused).'. Run boost-extended:install to use them.';
        }

        foreach (['subagents', 'commands'] as $kind) {
            $folders = array_filter(array_map(
                fn (array $kinds): ?string => $kinds[$kind] ?? null,
                array_intersect_key($available, array_flip($packages)),
            ));

            $this->render($kind, $formats, $this->sources($kind, $folders, $formats));
        }

        // Delete first: on macOS "Review.md" and "review.md" are one file, so the other way around would delete the new one.
        $this->deleteStale();

        foreach ($this->files as $path => $content) {
            $this->write($path, $content, $replace === true || in_array($path, (array) $replace, true));
        }

        return $this->result;
    }

    /**
     * @param  array<string, string>  $folders  package => folder
     * @param  array<string, AgentFormat>  $formats
     * @return array<string, Source>
     */
    private function sources(string $kind, array $folders, array $formats): array
    {
        $sources = $names = $origins = [];

        foreach (['' => "{$this->root}/.ai/{$kind}", ...$folders] as $package => $folder) {
            $prefix = $package === '' ? ".ai/{$kind}/" : "{$package}:{$kind}/";
            $files = [];

            foreach (is_dir($folder) ? scandir($folder) : [] as $file) {
                if (is_dir("{$folder}/{$file}")) {
                    if (! str_starts_with($file, '.')) {
                        $this->result->warnings[] = "{$prefix}{$file}: files in subfolders are not used.";
                    }
                } elseif (! str_starts_with($file, '.') && preg_match('/^(.+?)(\.blade\.php|\.md)$/', $file, $matches) === 1) {
                    $files[$matches[1]][] = $file;
                }
            }

            foreach ($files as $slug => $variants) {
                $slug = (string) $slug;
                $label = $prefix.$variants[0];

                // The name ends up in comments and code, where a line break in it could add settings or run something.
                if (preg_match('/\A\w[\w. -]*\z/u', $slug) !== 1) {
                    $this->result->errors[] = $prefix.json_encode($slug, JSON_INVALID_UTF8_SUBSTITUTE).': a filename may only contain letters, digits, spaces, ".", "-" and "_".';

                    continue;
                }

                // Case is ignored, because Windows and macOS see "Fix.md" and "fix.md" as one file.
                $origin = $origins[mb_strtolower($slug)] ?? null;

                if ($origin !== null) {
                    if ($origin === (string) $package) {
                        $this->result->errors[] = "{$label}: there is another file with the same name in different case.";
                    } elseif ($origin !== '') {
                        $this->result->warnings[] = "{$label} is not used, because {$origin} has one with the same name.";
                    }

                    continue;
                }

                $origins[mb_strtolower($slug)] = (string) $package;

                try {
                    if (count($variants) > 1) {
                        throw new SourceException('There is also a '.$variants[1].'. Keep only one of them.');
                    }

                    $path = "{$folder}/{$variants[0]}";
                    $content = str_ends_with($path, '.blade.php') ? (new BladeRenderer)->render($path) : (string) file_get_contents($path);
                    $source = Source::parse($kind, $slug, $label, $content, $package !== '');

                    if ($kind === 'subagents' && isset($names[strtolower($source->name)])) {
                        if ($package !== '') {
                            $this->result->warnings[] = "{$label} is not used, because {$names[strtolower($source->name)]} has the same name.";

                            continue;
                        }

                        throw new SourceException("The name \"{$source->name}\" is already used by {$names[strtolower($source->name)]}.");
                    }

                    $names[strtolower($source->name)] = $label;
                    $sources[$slug] = $source;
                } catch (SourceException $e) {
                    $this->result->errors[] = "{$label}: {$e->getMessage()}";

                    foreach ($formats as $format) {
                        $this->kept[] = (string) $format->path($kind, $slug);
                    }
                }
            }
        }

        return $sources;
    }

    /**
     * @param  array<string, AgentFormat>  $formats
     * @param  array<string, Source>  $sources
     */
    private function render(string $kind, array $formats, array $sources): void
    {
        if ($sources === []) {
            return;
        }

        $supported = array_filter($formats, fn (AgentFormat $format): bool => $format->path($kind, 'x') !== null);

        $skipped = array_map(fn (AgentFormat $format): string => $format->label, array_diff_key($formats, $supported));

        if ($skipped !== []) {
            $this->result->notices[] = "No {$kind} for ".implode(', ', $skipped).': not supported inside a project.';
        }

        foreach ($sources as $slug => $source) {
            $slug = (string) $slug;

            foreach ($supported as $agent => $format) {
                $path = (string) $format->path($kind, $slug);

                try {
                    $this->files[$path] = $kind === 'subagents'
                        ? $format->subagent($source, $agent, $this->config[$agent] ?? [])
                        : $format->command($source, $agent);
                } catch (SourceException $e) {
                    $this->result->errors[] = "{$source->label}: {$e->getMessage()}";
                    $this->kept[] = $path;
                }
            }

            if ($kind === 'commands' && preg_match('/\$(?:\d(?!\d)|ARGUMENTS\[)/', $source->prompt) === 1) {
                $this->result->warnings[] = "{$source->label}: numbered arguments such as \$1 mean something else in each agent. Use \$ARGUMENTS.";
            }

            if ($kind === 'subagents') {
                $this->noteRestrictions($source, $supported);
            }
        }
    }

    /** @param  array<string, AgentFormat>  $formats */
    private function noteRestrictions(Source $source, array $formats): void
    {
        $wanted = array_filter(AgentFormat::all(), fn (string $agent): bool => AgentFormat::isLimited($agent, $source->blocks[$agent] ?? []), ARRAY_FILTER_USE_KEY);
        $unlimited = array_filter($formats, fn (AgentFormat $format, string $agent): bool => ! isset($wanted[$agent]) || ! $format->enforcesLimits, ARRAY_FILTER_USE_BOTH);

        if ($wanted !== [] && $unlimited !== []) {
            $labels = fn (array $formats): string => implode(', ', array_map(fn (AgentFormat $format): string => $format->label, $formats));

            $this->result->notices[] = "{$source->label} limits its tools for {$labels($wanted)}, but not for {$labels($unlimited)}.";
        }
    }

    private function write(string $path, string $content, bool $replace): void
    {
        $target = "{$this->root}/{$path}";

        if ($this->isInsideSources($target)) {
            $this->result->errors[] = "{$path} points to a file inside .ai/, so it is not written.";

            return;
        }

        if (is_link($target) && ! file_exists($target)) {
            $this->result->errors[] = "{$path} is a link to a file that does not exist, so it is not written.";

            return;
        }

        $current = is_file($target) ? (string) file_get_contents($target) : null;

        if ($current !== null && str_replace("\r\n", "\n", $current) === $content) {
            $this->result->unchanged++;

            return;
        }

        if (! $replace && ($current !== null ? ! AgentFormat::isGenerated($current) : file_exists($target))) {
            $this->result->blocked[] = $path;

            return;
        }

        if ((! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true)) || @file_put_contents($target, $content) === false) {
            $this->result->errors[] = "{$path} could not be written.";

            return;
        }

        $this->result->written[] = $path;
    }

    private function deleteStale(): void
    {
        // Compared by real path, as "Review.md" and "review.md" can be the same file.
        $current = array_filter(array_map(
            fn (string $path): string|false => realpath("{$this->root}/{$path}"),
            [...array_keys($this->files), ...$this->kept],
        ));

        foreach (AgentFormat::all() as $format) {
            foreach (['subagents', 'commands'] as $kind) {
                $pattern = $format->path($kind, '*');

                foreach ($pattern === null ? [] : $this->files($pattern) as $path) {
                    $target = "{$this->root}/{$path}";
                    $content = (string) file_get_contents($target);

                    if (in_array(realpath($target), $current, true)
                        || $this->isInsideSources($target)
                        || ! AgentFormat::isGenerated($content)
                        || Str::contains($content, array_map(fn (string $package): string => AgentFormat::MARKER." from {$package}:", $this->missing))) {
                        continue;
                    }

                    if (@unlink($target)) {
                        $this->result->deleted[] = $path;
                    } else {
                        $this->result->errors[] = "{$path} could not be deleted.";
                    }
                }
            }
        }
    }

    /** @return array<int, string> */
    private function files(string $pattern): array
    {
        $folder = dirname($pattern);
        $extension = substr(basename($pattern), 1);
        $entries = is_dir("{$this->root}/{$folder}") ? (scandir("{$this->root}/{$folder}") ?: []) : [];

        return array_values(array_map(
            fn (string $file): string => "{$folder}/{$file}",
            array_filter($entries, fn (string $file): bool => str_ends_with($file, $extension) && is_file("{$this->root}/{$folder}/{$file}")),
        ));
    }

    private function isInsideSources(string $target): bool
    {
        $sources = realpath("{$this->root}/.ai");

        while (($real = realpath($target)) === false && dirname($target) !== $target) {
            $target = dirname($target);
        }

        // Case is ignored, because a Windows junction can point to "c:" while the project is on "C:".
        return $sources !== false && $real !== false
            && str_starts_with(mb_strtolower($real).DIRECTORY_SEPARATOR, mb_strtolower($sources).DIRECTORY_SEPARATOR);
    }
}
