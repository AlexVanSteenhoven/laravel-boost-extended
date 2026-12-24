# Release Notes

## v1.0.0 - 2026-12-24

The first release. Install it with `composer require --dev alexvansteenhoven/laravel-boost-extended`.

### Syncing

- Sync subagents from `.ai/subagents` and commands from `.ai/commands` to every agent in `boost.json`
- Run along with `boost:install` and `boost:update`, without commands or questions of its own
- Recognise all 13 agents of Laravel Boost, and write the folder, format and settings each one needs. Agents that do not support subagents or commands are skipped with a notice
- Translate `$ARGUMENTS` in commands for Junie, Copilot and Cursor, and warn about numbered arguments such as `$1`

### Subagents and commands

- Model tiers (`cheapest`, `medium`, `high` and `strongest`) and effort levels that become the right model and effort for each agent
- Blocks with settings for one agent, such as `tools` or an exact model
- A notice when a subagent is limited for one agent but not for another
- Blade templates in `.blade.php` files, with Boost's `$assist`
- Subagents and commands from Composer and npm packages, only for the packages you allow in the config

### Configuration

- A config file for the allowed packages, and the models and effort levels per agent. Agents you leave out keep the defaults of this package

### Safety

- Never change or delete files that this package did not generate
- Delete generated files when their source or agent is gone, and keep the last working version when a source has an error
- Limit the settings a package may use in its agent blocks, so it cannot add hooks, MCP servers or permission modes
- Only read `boost.json`, never change it
- Show problems after Boost's own output, without making the Boost command fail

### Requirements

- PHP 8.2 or newer, Laravel 12 or 13, and Laravel Boost 2.7 or a newer 2.x version
- Tested on Linux and Windows, with the lowest and newest supported dependencies
