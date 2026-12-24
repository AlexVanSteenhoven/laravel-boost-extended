<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use AlexVanSteenhoven\BoostExtended\Exceptions\SourceException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** One subagent or command, read from .ai/ or from a package. */
final class Source
{
    public const TIERS = ['cheapest', 'medium', 'high', 'strongest'];

    public const EFFORTS = ['low', 'medium', 'high', 'xhigh', 'max'];

    /** Packages may not set anything that runs code or skips approval, such as hooks. */
    private const PACKAGE_KEYS = [
        'model', 'effort', 'reasoningEffort', 'reasoning-effort', 'reasoningLevel', 'model_reasoning_effort',
        'tools', 'disallowedTools', 'excludedTools', 'readonly', 'skills', 'steps', 'maxTurns', 'mode', 'color',
    ];

    /** @param  array<string, array<array-key, mixed>>  $blocks */
    private function __construct(
        public readonly string $label,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?string $argumentHint,
        public readonly ?string $tier,
        public readonly ?string $effort,
        public readonly array $blocks,
        public readonly string $prompt,
    ) {}

    public static function parse(string $kind, string $slug, string $label, string $content, bool $fromPackage = false): self
    {
        [$meta, $prompt] = self::split($content);

        $shared = $kind === 'subagents' ? ['name', 'description', 'model', 'effort'] : ['description', 'argument-hint'];
        $blocks = array_intersect_key($meta, AgentFormat::all());

        foreach (array_keys(array_diff_key($meta, $blocks, array_flip($shared))) as $key) {
            throw new SourceException("Unknown key \"{$key}\". Move it into the block of the agent it is for, such as \"claude_code:\".");
        }

        foreach ($blocks as $agent => $block) {
            if (! is_array($block) || ($block !== [] && array_is_list($block))) {
                throw new SourceException("\"{$agent}\" must contain settings, such as \"tools: Read\".");
            }

            // OpenCode's "tools" grants access instead of limiting it.
            $allowed = $agent === 'opencode' ? array_diff(self::PACKAGE_KEYS, ['tools']) : self::PACKAGE_KEYS;
            $forbidden = $fromPackage ? array_diff(array_keys($block), $allowed) : [];

            if ($forbidden !== []) {
                throw new SourceException("Packages may not set \"{$agent}.".implode(', ', $forbidden).'".');
            }
        }

        if ($prompt === '') {
            throw new SourceException('The prompt is empty.');
        }

        $name = self::text($meta, 'name') ?? $slug;

        if ($kind === 'subagents') {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $name) !== 1) {
                throw new SourceException("The name \"{$name}\" may only contain letters, digits, \"-\" and \"_\".");
            }

            if (self::text($meta, 'description') === null) {
                throw new SourceException('A subagent needs a "description".');
            }
        }

        $tier = self::text($meta, 'model');

        return new self(
            label: $label,
            name: $name,
            description: self::text($meta, 'description'),
            argumentHint: self::text($meta, 'argument-hint'),
            tier: $tier === 'inherit' ? null : self::oneOf('model', $tier, self::TIERS),
            effort: self::oneOf('effort', self::text($meta, 'effort'), self::EFFORTS),
            blocks: $blocks,
            prompt: $prompt,
        );
    }

    /** @return array{array<array-key, mixed>, string} */
    private static function split(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", (string) preg_replace('/^\xEF\xBB\xBF/', '', $content));
        $content = ltrim($content, "\n");

        if (preg_match('/\A---[ \t]*(?:\n|\z)/', $content) !== 1) {
            return [[], trim($content)];
        }

        if (preg_match('/\A---[ \t]*\n(?:(.*?)\n)??---[ \t]*(?:\n(.*))?\z/s', $content, $matches) !== 1) {
            throw new SourceException('The frontmatter has no closing "---".');
        }

        try {
            $meta = Yaml::parse($matches[1] ?? '') ?? [];
        } catch (ParseException $e) {
            throw new SourceException('The frontmatter is not valid YAML: '.$e->getMessage().' Values that contain "[", "{" or ": " need quotes.');
        }

        if (! is_array($meta) || ($meta !== [] && array_is_list($meta))) {
            throw new SourceException('The frontmatter must contain "key: value" lines.');
        }

        return [$meta, trim($matches[2] ?? '')];
    }

    /** @param  array<array-key, mixed>  $meta */
    private static function text(array $meta, string $key): ?string
    {
        $value = $meta[$key] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw new SourceException("\"{$key}\" must be text. Put quotes around it, such as {$key}: \"[file]\".");
        }

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** @param  array<int, string>  $allowed */
    private static function oneOf(string $key, ?string $value, array $allowed): ?string
    {
        if ($value !== null && ! in_array($value, $allowed, true)) {
            throw new SourceException("Unknown {$key} \"{$value}\". Use ".implode(', ', $allowed).'. For an exact model, set it in the block of the agent it is for.');
        }

        return $value;
    }
}
