<?php

declare(strict_types=1);

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Artisan;
use Laravel\Boost\Support\Config;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

function finish(string $command = 'boost:update', int $exitCode = 0): string
{
    event(new CommandFinished($command, new ArrayInput([]), $output = new BufferedOutput, $exitCode));

    return $output->fetch();
}

function setUpBoost(object $test, mixed $settings = null, array $agents = ['claude_code']): void
{
    $test->putFile('boost.json', json_encode(array_filter(['agents' => $agents, 'extended' => $settings], fn (mixed $value): bool => $value !== null)));
    $test->putFile('.ai/subagents/reviewer.md', REVIEWER);
}

function savedSettings(object $test): mixed
{
    return json_decode($test->readFile('boost.json'), true)['extended'] ?? null;
}

it('syncs after Boost has succeeded', function (string $command): void {
    setUpBoost($this);

    expect(finish($command))->toContain('1 written')
        ->and($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull()
        ->and(savedSettings($this))->toBe(['models' => [], 'packages' => []]);
})->with(['boost:update', 'boost:install']);

it('does nothing after a failed or another command', function (string $command, int $exitCode): void {
    setUpBoost($this);

    expect(finish($command, $exitCode))->toBe('')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBeNull()
        ->and(savedSettings($this))->toBeNull();
})->with([['boost:update', 1], ['boost:install', 1], ['migrate', 0]]);

it('adds no commands', function (): void {
    expect(preg_grep('/extended/', array_keys(Artisan::all())))->toBe([]);
});

it('uses the settings in boost.json and leaves them alone', function (): void {
    setUpBoost($this, $settings = ['packages' => ['acme/tools'], 'models' => ['opencode' => ['high' => 'x/y']]], ['opencode']);
    $this->putFile('composer.json', '{"require-dev": {"acme/tools": "*"}}');
    $this->putFile('vendor/acme/tools/resources/boost/commands/fix.md', 'Fix it.');
    finish();

    expect($this->markdown('.opencode/agents/reviewer.md')[0]['model'])->toBe('x/y')
        ->and($this->readFile('.opencode/commands/fix.md'))->toContain('Fix it.')
        ->and(savedSettings($this))->toBe($settings);
});

it('puts the settings back after boost:install rebuilt boost.json', function (int $exitCode): void {
    setUpBoost($this, $settings = ['models' => ['opencode' => ['high' => 'x/y']], 'packages' => ['acme/tools']]);

    event(new CommandStarting('boost:install', new ArrayInput([]), new BufferedOutput));
    app(Config::class)->flush();
    app(Config::class)->setAgents(['junie']);
    expect(savedSettings($this))->toBeNull();
    finish('boost:install', $exitCode);

    expect(savedSettings($this))->toBe($settings)
        ->and(app(Config::class)->getAgents())->toBe(['junie']);
})->with([0, 1]);

it('keeps the format when Boost writes its own settings', function (): void {
    setUpBoost($this);
    app(Config::class)->setAgents(['claude_code']);
    finish();
    $before = $this->readFile('boost.json');
    app(Config::class)->setAgents(['claude_code']);

    expect($this->readFile('boost.json'))->toBe($before);
});

it('changes nothing without a usable boost.json', function (?string $json): void {
    setUpBoost($this);
    finish();
    $json === null ? unlink("{$this->root}/boost.json") : $this->putFile('boost.json', $json);
    unlink("{$this->root}/.ai/subagents/reviewer.md");
    finish();

    expect($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull()
        ->and($this->readFile('boost.json'))->toBe($json);
})->with([null, '{broken', '{"agents": []}', '{"agents": "claude_code"}']);

it('stops on settings of the wrong type', function (mixed $settings): void {
    setUpBoost($this, $settings);

    expect(finish())->toContain('not valid')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBeNull()
        ->and(savedSettings($this))->toBe($settings);
})->with([
    'text' => ['broken'],
    'model without tier' => [['models' => ['opencode' => 'x/y']]],
    'nested package' => [['packages' => [['a']]]],
]);

it('reports skipped files and errors', function (): void {
    setUpBoost($this);
    $this->putFile('.claude/agents/reviewer.md', 'Mine.');
    $this->putFile('.ai/subagents/broken.md', "---\ndescription: <b>\n---");

    expect(finish())->toContain('.claude/agents/reviewer.md')->toContain('.ai/subagents/broken.md')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBe('Mine.');
});
