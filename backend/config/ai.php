<?php

declare(strict_types=1);

return [

    'vision_driver' => env('AI_VISION_DRIVER', 'mock'),
    'default_tier'  => env('AI_DEFAULT_TIER', 'sonnet'),

    /*
    |--------------------------------------------------------------------------
    | Model tiers for the orchestrator workload
    |--------------------------------------------------------------------------
    | The orchestrator hits the model much more often than the parser does,
    | so the task mix here biases harder toward the cheap end. Opus only
    | when we genuinely don't know what to do.
    */
    'tiers' => [
        'haiku_vision' => [
            'provider' => 'anthropic',
            'model'    => 'claude-haiku-4-5',
            'cost_in'  => 0.00025,
            'cost_out' => 0.00125,
            'timeout'  => 10,
            'use_for'  => ['drift_classification', 'element_match', 'captcha_detect'],
        ],
        'sonnet' => [
            'provider' => 'anthropic',
            'model'    => 'claude-sonnet-4-6',
            'cost_in'  => 0.003,
            'cost_out' => 0.015,
            'timeout'  => 30,
            'use_for'  => ['recovery_plan', 'exception_categorise'],
        ],
        'opus' => [
            'provider' => 'anthropic',
            'model'    => 'claude-opus-4-7',
            'cost_in'  => 0.015,
            'cost_out' => 0.075,
            'timeout'  => 60,
            'use_for'  => ['re_anchor_hard', 'unknown_dom_diagnose'],
        ],
        'local_slm' => [
            'provider' => 'local',
            'model'    => 'qwen2.5-vl-7b',
            'cost_in'  => 0.0,
            'cost_out' => 0.0,
            'timeout'  => 6,
            'use_for'  => ['quick_classification'],
        ],
    ],

    'budget_per_run_usd' => (float) env('AI_COST_BUDGET_USD_PER_RUN', 0.30),

];
