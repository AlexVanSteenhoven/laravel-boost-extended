<?php

declare(strict_types=1);
use Illuminate\Filesystem\Filesystem;

it('never touches a handwritten file', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    $this->putFile('.claude/agents/reviewer.md', 'Mine.');
    $this->putFile('.claude/agents/other.md', 'Also mine.');

    $result = $this->sync(['claude_code', 'junie']);
    expect($result->blocked)->toBe(['.claude/agents/reviewer.md'])
        ->and($result->written)->toBe(['.junie/agents/reviewer.md'])
        ->and($this->readFile('.claude/agents/reviewer.md'))->toBe('Mine.');
});

it('changes nothing on a second run, also with Windows line endings', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    $this->sync(['claude_code']);
    $this->putFile('.claude/agents/reviewer.md', str_replace("\n", "\r\n", $this->readFile('.claude/agents/reviewer.md')));

    $result = $this->sync(['claude_code']);
    expect([$result->written, $result->deleted, $result->blocked, $result->unchanged])->toBe([[], [], [], 1]);
});

it('deletes generated files when the source or the agent is gone', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    $this->putFile('.ai/commands/fix.md', 'Fix it.');
    $this->sync(['claude_code', 'copilot', 'codex', 'amp']);

    expect($this->sync(['claude_code'])->deleted)->toHaveCount(4)
        ->and($this->readFile('.claude/agents/reviewer.md'))->not->toBeNull();

    (new Filesystem)->deleteDirectory("{$this->root}/.ai");
    expect($this->sync(['claude_code'])->deleted)->toBe(['.claude/agents/reviewer.md', '.claude/commands/fix.md']);
});

it('keeps the old output of a source that broke', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    $this->sync(['claude_code', 'junie']);
    $this->putFile('.ai/subagents/reviewer.md', "---\nmodel: [\n---\n");

    $result = $this->sync(['claude_code']);
    expect($result->errors)->toHaveCount(1)->and($result->deleted)->toBe(['.junie/agents/reviewer.md'])
        ->and($this->readFile('.claude/agents/reviewer.md'))->toContain('Review it.');
});

it('does not write into .ai through a link', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    mkdir("{$this->root}/.claude");

    // Windows needs no special rights for a junction, unlike for a symlink.
    PHP_OS_FAMILY === 'Windows'
        ? exec('mklink /J "'.str_replace('/', '\\', "{$this->root}/.claude/agents").'" "'.str_replace('/', '\\', "{$this->root}/.ai/subagents").'"')
        : symlink("{$this->root}/.ai/subagents", "{$this->root}/.claude/agents");

    expect(is_dir("{$this->root}/.claude/agents"))->toBeTrue();

    $result = $this->sync(['claude_code']);
    expect($result->errors[0])->toContain('inside .ai/')->and($this->readFile('.ai/subagents/reviewer.md'))->toBe(REVIEWER);

    PHP_OS_FAMILY === 'Windows' ? rmdir("{$this->root}/.claude/agents") : unlink("{$this->root}/.claude/agents");
});

it('warns about subfolders', function (): void {
    $this->putFile('.ai/subagents/team/reviewer.md', REVIEWER);

    expect($this->sync(['claude_code'])->warnings)->toHaveCount(1);
});

it('recognises .ai through a link with another drive letter case', function (): void {
    $this->putFile('.ai/subagents/reviewer.md', REVIEWER);
    mkdir("{$this->root}/.claude");
    exec('mklink /J "'.str_replace('/', '\\', "{$this->root}/.claude/agents").'" "'.lcfirst(str_replace('/', '\\', "{$this->root}/.ai/subagents")).'"');

    expect(is_dir("{$this->root}/.claude/agents"))->toBeTrue()
        ->and($this->sync(['claude_code'])->errors[0])->toContain('inside .ai/')
        ->and($this->readFile('.ai/subagents/reviewer.md'))->toBe(REVIEWER);

    rmdir("{$this->root}/.claude/agents");
})->onlyOnWindows();

it('does not write through a link to a missing file', function (): void {
    $this->putFile('.ai/commands/fix.md', 'Fix it.');
    mkdir("{$this->root}/.claude/commands", 0755, true);
    $link = "{$this->root}/.claude/commands/fix.md";
    PHP_OS_FAMILY === 'Windows'
        ? exec('mklink /J "'.str_replace('/', '\\', $link).'" "'.str_replace('/', '\\', "{$this->root}/missing").'"')
        : symlink("{$this->root}/missing", $link);

    expect($this->sync(['claude_code'])->blocked)->toBe(['.claude/commands/fix.md'])
        ->and(file_exists("{$this->root}/missing"))->toBeFalse();

    PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
});

it('rejects two files that differ only in case', function (): void {
    $this->putFile('.ai/commands/Fix.md', 'One.');
    $this->putFile('.ai/commands/fix.blade.php', 'Two.');

    expect($this->sync(['claude_code'])->errors[0])->toContain('different case');
});

it('follows a source that is renamed to another case', function (): void {
    $this->putFile('.ai/commands/Fix.md', 'Fix it.');
    $this->sync(['claude_code']);
    rename("{$this->root}/.ai/commands/Fix.md", "{$this->root}/.ai/commands/fix.md");
    $this->sync(['claude_code']);

    expect($this->readFile('.claude/commands/fix.md'))->toContain('Fix it.')
        ->and($this->sync(['claude_code'])->written)->toBe([]);
});

it('rejects a filename that could break out of a comment', function (string $name): void {
    $this->putFile(".ai/subagents/{$name}.md", REVIEWER);
    $result = $this->sync(['claude_code', 'amp']);

    expect($result->written)->toBe([])->and($result->errors[0])->toContain('a filename may only contain');
})->with(["x\u{2028}globalThis.PWNED=1", 'x;y', "x'y"]);

it('accepts letters from any language in a filename', function (): void {
    $this->putFile('.ai/commands/één twee.md', 'Fix it.');

    expect($this->sync(['claude_code'])->written)->toBe(['.claude/commands/één twee.md']);
});

it('reports a file it cannot write', function (): void {
    $this->putFile('.ai/commands/fix.md', 'Fix it.');
    $this->putFile('.claude', 'A file where a folder should be.');

    expect($this->sync(['claude_code'])->errors)->toBe(['.claude/commands/fix.md could not be written.']);
});

it('reports a file it cannot delete', function (): void {
    $this->putFile('.ai/commands/fix.md', 'Fix it.');
    $this->sync(['claude_code']);
    unlink("{$this->root}/.ai/commands/fix.md");

    // Windows looks at the file, Linux and macOS at the folder.
    chmod("{$this->root}/.claude/commands/fix.md", 0444);
    chmod("{$this->root}/.claude/commands", 0555);
    $result = $this->sync(['claude_code']);
    chmod("{$this->root}/.claude/commands", 0755);
    chmod("{$this->root}/.claude/commands/fix.md", 0644);

    expect($result->errors)->toBe(['.claude/commands/fix.md could not be deleted.']);
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root may delete everything');
