<?php

declare(strict_types=1);

use AlexVanSteenhoven\BoostExtended\BoostExtendedServiceProvider;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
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
    setUpBoost($this, 'opencode');
    $this->putFile('boost.json', '{"agents": ["claude_code", "opencode"]}');
    config()->set('boost-extended.agents', ['opencode' => ['models' => ['high' => ['model' => 'x/y']]]]);
    finish();

    expect($this->markdown('.opencode/agents/reviewer.md')[0]['model'])->toBe('x/y')
        ->and($this->markdown('.claude/agents/reviewer.md')[0]['model'])->toBe('opus');
});

it('deletes nothing when the config is not usable', function (string $key, mixed $value): void {
    setUpBoost($this);
    finish();
    unlink("{$this->root}/.ai/subagents/reviewer.md");
    config()->set("boost-extended.{$key}", $value);

    expect(finish())->toContain('could not be synced')
        ->and($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull();
})->with([['packages', 'broken'], ['packages', [['nested']]], ['agents', 'broken']]);

it('changes nothing without a usable boost.json', function (?string $json): void {
    setUpBoost($this);
    finish();
    $json === null ? unlink("{$this->root}/boost.json") : $this->putFile('boost.json', $json);
    unlink("{$this->root}/.ai/subagents/reviewer.md");
    finish();

    expect($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull()
        ->and($this->readFile('boost.json'))->toBe($json);
})->with([null, '{broken', '{"agents": []}', '{"agents": "claude_code"}']);

it('reports notices, warnings, skipped files and errors', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    $this->putFile('boost.json', '{"agents": ["claude_code", "zed"]}');
    $this->putFile('.claude/agents/reviewer.md', 'Mine.');
    $this->putFile('.ai/subagents/broken.md', "---\ndescription: <b>\n---");
    $this->putFile('.ai/commands/team/fix.md', 'Fix it.');

    expect(finish())->toContain('.claude/agents/reviewer.md')->toContain('.ai/subagents/broken.md')->toContain('.ai/commands/team')->toContain('No subagents for Zed')
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBe('Mine.');
});

it('does not listen in web requests', function (): void {
    $listeners = count(Event::getRawListeners()[CommandFinished::class]);
    $app = Mockery::mock(Application::class);
    $app->shouldReceive('runningInConsole')->once()->andReturnFalse();
    (new BoostExtendedServiceProvider($app))->boot();

    expect(Event::getRawListeners()[CommandFinished::class])->toHaveCount($listeners);
});

it('can publish the config', function (): void {
    expect(array_keys(BoostExtendedServiceProvider::pathsToPublish(BoostExtendedServiceProvider::class, 'boost-extended-config'))[0])
        ->toBeFile();
});
