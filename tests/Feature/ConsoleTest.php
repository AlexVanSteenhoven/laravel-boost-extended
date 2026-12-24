<?php

declare(strict_types=1);

use AlexVanSteenhoven\BoostExtended\BoostExtendedServiceProvider;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

function finish(string $command = 'boost:update', int $exitCode = 0): string
{
    event(new CommandFinished($command, new ArrayInput([]), $output = new BufferedOutput, $exitCode));

    return $output->fetch();
}

function setUpBoost(object $test, string $agent = 'claude_code'): void
{
    $test->putFile('boost.json', json_encode(['agents' => [$agent]]));
    $test->putFile('.ai/subagents/reviewer.md', REVIEWER);
}

it('syncs after Boost has succeeded', function (string $command): void {
    setUpBoost($this);

    expect(finish($command))->toContain('1 written')
        ->and($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull()
        ->and($this->readFile('boost.json'))->toBe('{"agents":["claude_code"]}');
})->with(['boost:update', 'boost:install']);

it('does nothing after a failed or another command', function (string $command, int $exitCode): void {
    setUpBoost($this);

    expect(finish($command, $exitCode))->toBe('')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBeNull();
})->with([['boost:update', 1], ['boost:install', 1], ['migrate', 0]]);

it('adds no commands', function (): void {
    expect(preg_grep('/extended/', array_keys(Artisan::all())))->toBe([]);
});

it('uses the models and packages in the config', function (): void {
    setUpBoost($this, 'opencode');
    $this->putFile('composer.json', '{"require-dev": {"acme/tools": "*"}}');
    $this->putFile('vendor/acme/tools/resources/boost/commands/fix.md', 'Fix it.');
    config()->set('boost-extended.agents.opencode.models.high.model', 'x/y');
    config()->set('boost-extended.packages', ['acme/tools']);
    finish();

    expect($this->markdown('.opencode/agents/reviewer.md')[0]['model'])->toBe('x/y')
        ->and($this->readFile('.opencode/commands/fix.md'))->toContain('Fix it.');
});

it('keeps the defaults of the agents a project leaves out of its config', function (): void {
    $defaults = require __DIR__.'/../../config/boost-extended.php';
    config()->set('boost-extended', ['agents' => ['opencode' => ['models' => ['high' => ['model' => 'x/y']]]]]);
    (new BoostExtendedServiceProvider($this->app))->register();

    expect(config('boost-extended.agents.opencode'))->toBe(['models' => ['high' => ['model' => 'x/y']]])
        ->and(config('boost-extended.agents.claude_code'))->toBe($defaults['agents']['claude_code'])
        ->and(config('boost-extended.packages'))->toBe([]);
});

it('deletes nothing when the config is not usable', function (string $key): void {
    setUpBoost($this);
    finish();
    unlink("{$this->root}/.ai/subagents/reviewer.md");
    config()->set("boost-extended.{$key}", 'broken');

    expect(finish())->toContain('could not be synced')
        ->and($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull();
})->with(['packages', 'agents']);

it('changes nothing without a usable boost.json', function (?string $json): void {
    setUpBoost($this);
    finish();
    $json === null ? unlink("{$this->root}/boost.json") : $this->putFile('boost.json', $json);
    unlink("{$this->root}/.ai/subagents/reviewer.md");
    finish();

    expect($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull()
        ->and($this->readFile('boost.json'))->toBe($json);
})->with([null, '{broken', '{"agents": []}', '{"agents": "claude_code"}']);

it('reports skipped files and errors', function (): void {
    setUpBoost($this);
    $this->putFile('.claude/agents/reviewer.md', 'Mine.');
    $this->putFile('.ai/subagents/broken.md', "---\ndescription: <b>\n---");

    expect(finish())->toContain('.claude/agents/reviewer.md')->toContain('.ai/subagents/broken.md')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBe('Mine.');
});
