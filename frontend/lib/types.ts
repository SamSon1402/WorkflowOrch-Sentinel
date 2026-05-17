// lib/types.ts
//
// Wire contract between the Laravel API and this Next.js client.
// Keep this file aligned with the API Resources on the PHP side —
// they're the source of truth.

export type RunStatus =
  | 'queued' | 'running' | 'retrying' | 'blocked'
  | 'success' | 'failed' | 'cancelled';

export type PortalStatus =
  | 'healthy' | 'degraded' | 'circuit_open' | 'half_open' | 'disabled';

export type ExceptionType =
  | 'captcha' | 'login_expired' | 'popup_modal' | 'rate_limit'
  | 'layout_drift' | 'network' | 'unknown_dom';

export type RunStepOutcome =
  | 'success' | 'retried' | 'recovered' | 'escalated' | 'skipped';

export interface Portal {
  id: string;
  slug: string;
  name: string;
  base_url: string;
  status: PortalStatus;
  status_label: string;
  accepts_dispatch: boolean;
  queue_name: string;
  limits: {
    max_concurrent: number;
    max_retries: number | null;
    rate_limit_per_minute: number | null;
  };
  health: {
    current_drift_score: number;
    consecutive_failures: number;
    circuit_opened_at: string | null;
    last_success_at: string | null;
  };
}

export interface RunEvent {
  id: string;
  level: 'info' | 'warn' | 'error' | 'success';
  event_type: string;
  step_ordinal: number | null;
  message: string;
  context: Record<string, unknown> | null;
  at: string;
}

export interface RunException {
  id: string;
  type: ExceptionType;
  type_label: string;
  step_ordinal: number;
  detail: string;
  auto_recovered: boolean;
  resolved_at: string | null;
}

export interface Run {
  id: string;
  status: RunStatus;
  is_terminal: boolean;
  needs_attention: boolean;
  attempt: number;
  progress: {
    current_step: number;
    total_steps: number;
    percent: number;
  };
  portal?: { id: string; slug: string; name: string };
  purchase_order?: { id: string; external_id: string; amount_gbp: number };
  cost: {
    usd: number;
    model_usage: Record<string, number>;
  };
  timing: {
    started_at: string | null;
    finished_at: string | null;
    duration_ms: number | null;
  };
  failure_reason: string | null;
  events?: RunEvent[];
  exceptions?: RunException[];
}

// Broadcast event payloads — must mirror Event::broadcastWith()
export interface RunStartedEvent {
  run_id: string;
  portal_id: string;
  attempt: number;
  total_steps: number;
  started_at: string;
}

export interface RunStepCompletedEvent {
  run_id: string;
  step_ordinal: number;
  total_steps: number;
  outcome: RunStepOutcome;
  percent: number;
}

export interface RunExceptionRaisedEvent {
  run_id: string;
  portal_id: string;
  step_ordinal: number;
  exception_type: ExceptionType;
  exception_label: string;
  is_auto_recoverable: boolean;
  at: string;
}

export interface RunCompletedEvent {
  run_id: string;
  status: RunStatus;
  duration_ms: number | null;
  cost_usd: number;
  model_usage: Record<string, number>;
  failure_reason: string | null;
  finished_at: string | null;
}
