<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Packages
    |--------------------------------------------------------------------------
    |
    | The Composer and npm packages that may add subagents and commands, such
    | as "acme/tools". Only list packages you trust: their Blade files run PHP
    | during a sync, and their commands can contain shell snippets.
    |
    */

    'packages' => [],

    /*
    |--------------------------------------------------------------------------
    | Models and Effort per Agent
    |--------------------------------------------------------------------------
    |
    | "models" maps the tiers used in .ai/subagents to a model and a default
    | effort. A null model inherits the model of the session.
    |
    | "efforts" lists the levels an agent accepts, from low to high. A level
    | that is not listed drops to the nearest lower one, or is left out.
    |
    | You can remove the agents you do not change. They then use the defaults
    | of this package, also when a new version has newer models.
    |
    */

    'agents' => [

        'claude_code' => [
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'models' => [
                'cheapest' => ['model' => 'haiku', 'effort' => 'low'],
                'medium' => ['model' => 'sonnet', 'effort' => 'medium'],
                'high' => ['model' => 'opus', 'effort' => 'high'],
                'strongest' => ['model' => 'fable', 'effort' => 'high'],
            ],
        ],

        'codex' => [
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'models' => [
                'cheapest' => ['model' => 'gpt-6-luna', 'effort' => 'low'],
                'medium' => ['model' => 'gpt-6.2-sol', 'effort' => 'medium'],
                'high' => ['model' => 'gpt-6.2-sol', 'effort' => 'high'],
                'strongest' => ['model' => 'gpt-6.3-astra', 'effort' => 'high'],
            ],
        ],

        // OpenCode works with any provider. Example: 'anthropic/claude-sonnet-5-5'.
        // Only list efforts that all your models have a variant for, as OpenCode
        // fails on an unknown one. You can also write it out: '...-5-5#high'.
        'opencode' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => null, 'effort' => 'low'],
                'medium' => ['model' => null, 'effort' => 'medium'],
                'high' => ['model' => null, 'effort' => 'high'],
                'strongest' => ['model' => null, 'effort' => 'high'],
            ],
        ],

        // Junie fails on an effort the model does not support, and its
        // documentation does not list them, so none are enabled here.
        'junie' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => 'small', 'effort' => 'low'],
                'medium' => ['model' => 'sonnet', 'effort' => 'medium'],
                'high' => ['model' => 'opus', 'effort' => 'high'],
                'strongest' => ['model' => 'opus', 'effort' => 'high'],
            ],
        ],

        'copilot' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => null, 'effort' => 'low'],
                'medium' => ['model' => null, 'effort' => 'medium'],
                'high' => ['model' => null, 'effort' => 'high'],
                'strongest' => ['model' => null, 'effort' => 'high'],
            ],
        ],

        'factory' => [
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'models' => [
                'cheapest' => ['model' => 'claude-haiku-5-5', 'effort' => 'low'],
                'medium' => ['model' => 'claude-sonnet-5-6', 'effort' => 'medium'],
                'high' => ['model' => 'claude-opus-5-6', 'effort' => 'high'],
                'strongest' => ['model' => 'claude-fable-5.2', 'effort' => 'high'],
            ],
        ],

        // Effort is written as part of the model: 'claude-opus-5[effort=high]'.
        'cursor' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => null, 'effort' => 'low'],
                'medium' => ['model' => null, 'effort' => 'medium'],
                'high' => ['model' => null, 'effort' => 'high'],
                'strongest' => ['model' => null, 'effort' => 'high'],
            ],
        ],

        'grok_build' => [
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'models' => [
                'cheapest' => ['model' => null, 'effort' => 'low'],
                'medium' => ['model' => null, 'effort' => 'medium'],
                'high' => ['model' => null, 'effort' => 'high'],
                'strongest' => ['model' => null, 'effort' => 'high'],
            ],
        ],

        // Kiro, Pi and Antigravity have no effort setting per subagent.
        'kiro' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => null],
                'medium' => ['model' => null],
                'high' => ['model' => null],
                'strongest' => ['model' => null],
            ],
        ],

        'pi' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => null],
                'medium' => ['model' => null],
                'high' => ['model' => null],
                'strongest' => ['model' => null],
            ],
        ],

        'antigravity' => [
            'efforts' => [],
            'models' => [
                'cheapest' => ['model' => 'flash'],
                'medium' => ['model' => 'flash'],
                'high' => ['model' => 'pro'],
                'strongest' => ['model' => 'pro'],
            ],
        ],

        // Amp cannot inherit a model, so subagents without a tier use "medium".
        // Run "amp plugins show-agent-options" to list the available models.
        'amp' => [
            'efforts' => ['low', 'medium', 'high', 'xhigh', 'max'],
            'models' => [
                'cheapest' => ['model' => 'anthropic/claude-sonnet-4-6', 'effort' => 'low'],
                'medium' => ['model' => 'openai/gpt-6.1-sol', 'effort' => 'medium'],
                'high' => ['model' => 'anthropic/claude-opus-5-5', 'effort' => 'high'],
                'strongest' => ['model' => 'anthropic/claude-opus-5-5', 'effort' => 'high'],
            ],
        ],

    ],

];
