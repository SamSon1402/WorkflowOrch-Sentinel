<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Per-portal concurrency
    |--------------------------------------------------------------------------
    | Each portal gets its own Redis queue (`portal:{slug}`). The defaults
    | here are applied unless a portal record overrides them. Tuning is
    | a runtime concern — load can shift hour by hour — so the override
    | lives on the Portal model, not in config.
    */
    'queue_prefix'        => 'portal:',
    'default_queue'       => 'portal:default',
    'default_concurrent'  => (int) env('ORCH_DEFAULT_MAX_CONCURRENT', 3),

    'max_retries_per_run' => (int) env('ORCH_MAX_RETRIES_PER_RUN', 4),
    'run_timeout_seconds' => (int) env('ORCH_RUN_TIMEOUT_SECONDS', 600),

    /*
    |--------------------------------------------------------------------------
    | Circuit breaker
    |--------------------------------------------------------------------------
    | Per-portal state machine: closed → open (after N consecutive fails) →
    | half-open (after cooldown) → closed (after K successful probes) or
    | back to open (on any failure during probe).
    */
    'circuit_breaker' => [
        'failure_threshold'  => (int) env('CB_FAILURE_THRESHOLD', 5),
        'open_seconds'       => (int) env('CB_OPEN_DURATION_SECONDS', 180),
        'half_open_probes'   => (int) env('CB_HALF_OPEN_PROBES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Drift detection
    |--------------------------------------------------------------------------
    | When a step's expected fingerprint mismatches what's on-screen by
    | more than `threshold`, we trigger re-anchoring. Above
    | `re_anchor_failed_then_escalate`, we give up on re-anchor and
    | escalate to a human.
    */
    'drift' => [
        'threshold'                       => (float) env('ORCH_DRIFT_THRESHOLD', 0.70),
        're_anchor_failed_then_escalate'  => 0.90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry policy
    |--------------------------------------------------------------------------
    | Per exception type: max attempts and base backoff (seconds). Backoff
    | is exponential with jitter; this is the base value.
    | `auto` = retried in-band, `escalated` = thrown to the ops queue.
    */
    'retry' => [
        'captcha'        => ['mode' => 'escalated', 'max' => 0,  'backoff' => 0],
        'login_expired'  => ['mode' => 'auto',      'max' => 1,  'backoff' => 5],
        'popup_modal'    => ['mode' => 'auto',      'max' => 2,  'backoff' => 2],
        'rate_limit'     => ['mode' => 'auto',      'max' => 4,  'backoff' => 15],
        'layout_drift'   => ['mode' => 'auto',      'max' => 2,  'backoff' => 5],
        'unknown_dom'    => ['mode' => 'escalated', 'max' => 0,  'backoff' => 0],
        'network'        => ['mode' => 'auto',      'max' => 3,  'backoff' => 8],
    ],

];
