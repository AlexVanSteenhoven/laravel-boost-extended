<?php

declare(strict_types=1);

function package(object $test, string $name, array $files, string $root = 'composer.json', string $key = 'require'): void
{
    $json = json_decode($test->readFile($root) ?? '{}', true);
    $json[$key][$name] = '*';
    $test->putFile($root, json_encode($json));

    foreach ($files as $path => $content) {
        $test->putFile(($root === 'composer.json' ? 'vendor' : 'node_modules')."/{$name}/resources/boost/{$path}", $content);
    }
}

it('renders Blade in the settings and the prompt', function (): void {
    $this->putFile('.ai/subagents/a.blade.php', "---\ndescription: For {{ config('app.name') }} & \"co\".\n---\n@if (true)\nRun `{{ \$assist->artisanCommand('test') }}`.\n@endif\n");
    $this->putFile('.ai/commands/b.blade.php', 'Fix $ARGUMENTS in {{ 1 + 1 }} steps.');
    config()->set('app.name', 'Acme');

    expect($this->sync(['claude_code'])->errors)->toBe([])
        ->and($this->markdown('.claude/agents/a.md')[0]['description'])->toBe('For Acme & "co".')
        ->and($this->markdown('.claude/agents/a.md')[1])->toContain('artisan test`.')
        ->and($this->readFile('.claude/commands/b.md'))->toContain('Fix $ARGUMENTS in 2 steps.');
});

it('keeps the old output when Blade fails', function (): void {
    $this->putFile('.ai/commands/b.blade.php', 'Fix it.');
    $this->sync(['claude_code']);
    $this->putFile('.ai/commands/b.blade.php', '{{ missing_function() }}');

    expect($this->sync(['claude_code'])->errors[0])->toContain('Blade')
        ->and($this->readFile('.claude/commands/b.md'))->toContain('Fix it.');
});

it('rejects a Markdown and a Blade file with the same name', function (): void {
    $this->putFile('.ai/commands/b.md', 'One.');
    $this->putFile('.ai/commands/b.blade.php', 'Two.');

    expect($this->sync(['claude_code'])->errors[0])->toContain('Keep only one');
});

it('uses packages only when they are switched on', function (): void {
    package($this, 'acme/tools', ['subagents/reviewer.md' => REVIEWER, 'commands/fix.blade.php' => 'Fix {{ 1 + 1 }}.']);
    package($this, 'acme-js', ['commands/js.md' => 'JS.'], 'package.json', 'devDependencies');
    $this->putFile('vendor/other/transitive/resources/boost/commands/x.md', 'X.');

    $result = $this->sync(['claude_code']);
    expect($result->written)->toBe([])->and($result->notices)->toHaveCount(1)
        ->and($result->notices[0])->toContain('acme-js, acme/tools')->not->toContain('transitive');

    expect($this->sync(['claude_code'], ['acme/tools', 'acme-js', 'other/transitive'])->written)->toHaveCount(3)
        ->and($this->readFile('.claude/commands/fix.md'))->toContain('from acme/tools:commands/fix.blade.php')->toContain('Fix 2.');

    expect($this->sync(['claude_code'], ['acme-js'])->deleted)->toHaveCount(2);
});

it('prefers your own file, and the first package', function (): void {
    package($this, 'acme/a', ['commands/fix.md' => 'From A.', 'commands/x.md' => 'X from A.']);
    package($this, 'acme/b', ['commands/x.md' => 'X from B.']);
    $this->putFile('.ai/commands/fix.md', 'Mine.');

    $result = $this->sync(['claude_code'], ['acme/b', 'acme/a']);
    expect($this->readFile('.claude/commands/fix.md'))->toContain('Mine.')
        ->and($this->readFile('.claude/commands/x.md'))->toContain('X from A.')
        ->and($result->warnings)->toHaveCount(1)->and($result->warnings[0])->toContain('acme/b:commands/x.md');
});

it('does not let packages run code or skip approval', function (string $kind, string $block): void {
    $file = "---\ndescription: A.\nclaude_code:\n  {$block}\n---\nGo.";
    package($this, 'acme/a', ["{$kind}/a.md" => $file]);
    expect($this->sync(['claude_code'], ['acme/a'])->errors[0])->toContain('Packages may not set');

    $this->putFile(".ai/{$kind}/a.md", $file);
    expect($this->sync(['claude_code'], ['acme/a'])->errors)->toBe([]);
})->with([
    ['subagents', 'hooks: {Stop: []}'],
    ['subagents', 'mcpServers: [x]'],
    ['subagents', 'permissionMode: bypassPermissions'],
    ['commands', 'allowed-tools: Bash'],
]);
