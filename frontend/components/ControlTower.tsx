// components/ControlTower.tsx
'use client';

import { useEffect, useState } from 'react';
import clsx from 'clsx';
import { api } from '@/lib/api';
import { subscribeToRun } from '@/lib/echo';
import type {
  Run, RunEvent, RunException,
  RunStartedEvent, RunStepCompletedEvent,
  RunExceptionRaisedEvent, RunCompletedEvent,
  RunStatus,
} from '@/lib/types';
import { EventStream } from './EventStream';
import { CostTelemetry } from './CostTelemetry';

interface Props {
  initialRun: Run;
  authToken: string;
}

export function ControlTower({ initialRun, authToken }: Props) {
  const [run, setRun]               = useState<Run>(initialRun);
  const [events, setEvents]         = useState<RunEvent[]>(initialRun.events ?? []);
  const [exceptions, setExceptions] = useState<RunException[]>(initialRun.exceptions ?? []);
  const [acting, setActing]         = useState(false);

  // Subscribe to the run channel. Each broadcast type maps to a
  // narrow state update — we never blow away whole state trees.
  useEffect(() => {
    const off = subscribeToRun(authToken, run.id, {
      onStarted: (raw) => {
        const e = raw as RunStartedEvent;
        setRun((r) => ({ ...r, status: 'running', attempt: e.attempt, total_steps: e.total_steps }));
      },
      onStepCompleted: (raw) => {
        const e = raw as RunStepCompletedEvent;
        setRun((r) => ({
          ...r,
          progress: { current_step: e.step_ordinal, total_steps: e.total_steps, percent: e.percent },
        }));
      },
      onExceptionRaised: (raw) => {
        const e = raw as RunExceptionRaisedEvent;
        // Optimistic local addition; the canonical row arrives on the
        // next /runs/{id} refresh. Marked unresolved until then.
        setExceptions((xs) => [{
          id: `tmp-${e.at}`,
          type: e.exception_type,
          type_label: e.exception_label,
          step_ordinal: e.step_ordinal,
          detail: '',
          auto_recovered: e.is_auto_recoverable,
          resolved_at: null,
        }, ...xs]);
      },
      onCompleted: (raw) => {
        const e = raw as RunCompletedEvent;
        setRun((r) => ({
          ...r,
          status: e.status,
          is_terminal: true,
          cost: { ...r.cost, usd: e.cost_usd, model_usage: e.model_usage },
          timing: { ...r.timing, finished_at: e.finished_at, duration_ms: e.duration_ms },
          failure_reason: e.failure_reason,
        }));
      },
    });
    return off;
  }, [authToken, run.id]);

  async function handleRetry() {
    if (acting) return;
    setActing(true);
    try {
      await api.runs.retry(run.id, authToken);
      setRun((r) => ({ ...r, status: 'queued', failure_reason: null }));
    } finally {
      setActing(false);
    }
  }

  async function handleEscalate() {
    if (acting) return;
    setActing(true);
    try {
      await api.runs.escalate(run.id, authToken);
      setRun((r) => ({ ...r, status: 'blocked' }));
    } finally {
      setActing(false);
    }
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
      <section>
        <header className="mb-6">
          <div className="flex items-center justify-between">
            <div>
              <h1 className="text-2xl font-bold">
                Run <span className="font-mono text-xl text-amber-400">{run.id.slice(-12)}</span>
              </h1>
              {run.purchase_order && (
                <p className="mt-1 text-sm text-zinc-400">
                  PO <span className="font-mono">{run.purchase_order.external_id}</span>
                  {' · '}£{run.purchase_order.amount_gbp.toLocaleString()}
                  {run.portal && <> · {run.portal.name}</>}
                </p>
              )}
            </div>
            <div className="flex gap-2">
              <StatusBadge status={run.status} attempt={run.attempt} />
            </div>
          </div>

          <ProgressBar percent={run.progress.percent} current={run.progress.current_step} total={run.progress.total_steps} />

          {run.needs_attention && (
            <div className="mt-4 flex items-center justify-between rounded-lg border border-amber-700 bg-amber-950/40 p-3">
              <div>
                <p className="text-sm font-semibold text-amber-200">⚠ Run blocked — needs human attention</p>
                {run.failure_reason && (
                  <p className="mt-1 text-xs text-amber-300/80">{run.failure_reason}</p>
                )}
              </div>
              <button
                onClick={handleRetry}
                disabled={acting}
                className="rounded-md bg-amber-500 px-3 py-1.5 text-sm font-semibold text-zinc-950 hover:bg-amber-400 disabled:opacity-50"
              >
                {acting ? '…' : 'Retry'}
              </button>
            </div>
          )}

          {!run.is_terminal && !run.needs_attention && (
            <div className="mt-4">
              <button
                onClick={handleEscalate}
                disabled={acting}
                className="rounded-md border border-zinc-700 px-3 py-1.5 text-xs text-zinc-300 hover:border-rose-500 hover:text-rose-300 disabled:opacity-50"
              >
                Escalate to ops
              </button>
            </div>
          )}
        </header>

        <ExceptionPanel exceptions={exceptions} />
        <EventStream events={events} />
      </section>

      <aside>
        <CostTelemetry cost={run.cost} timing={run.timing} attempt={run.attempt} />
      </aside>
    </div>
  );
}

function StatusBadge({ status, attempt }: { status: RunStatus; attempt: number }) {
  const tone: Record<RunStatus, string> = {
    queued:    'bg-zinc-700 text-zinc-300',
    running:   'bg-amber-500/20 text-amber-300',
    retrying:  'bg-orange-500/20 text-orange-300',
    blocked:   'bg-rose-500/20 text-rose-300',
    success:   'bg-emerald-500/20 text-emerald-300',
    failed:    'bg-rose-500/20 text-rose-300',
    cancelled: 'bg-zinc-700 text-zinc-400',
  };

  return (
    <span className={clsx('rounded-md px-2.5 py-1 font-mono text-xs font-bold uppercase', tone[status])}>
      {status} · att {attempt}
    </span>
  );
}

function ProgressBar({ percent, current, total }: { percent: number; current: number; total: number }) {
  return (
    <div className="mt-4">
      <div className="mb-1 flex justify-between font-mono text-xs text-zinc-500">
        <span>step {current} of {total}</span>
        <span>{percent}%</span>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-zinc-800">
        <div
          className="h-full bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500 transition-all duration-500"
          style={{ width: `${percent}%` }}
        />
      </div>
    </div>
  );
}

function ExceptionPanel({ exceptions }: { exceptions: RunException[] }) {
  if (exceptions.length === 0) return null;

  return (
    <div className="mb-4 rounded-xl border border-zinc-800 bg-zinc-900/60 p-4">
      <h2 className="mb-2 text-sm font-bold">⚠ Exceptions</h2>
      <ul className="space-y-1.5">
        {exceptions.slice(0, 8).map((ex) => (
          <li key={ex.id} className="flex items-center justify-between rounded border-l-2 border-amber-500 bg-zinc-950 px-2.5 py-1.5 text-xs">
            <span className="text-amber-200">
              <span className="font-mono">step {ex.step_ordinal}</span> · {ex.type_label}
            </span>
            <span className={clsx(
              'rounded px-1.5 py-0.5 font-mono text-[10px]',
              ex.auto_recovered ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300',
            )}>
              {ex.auto_recovered ? 'recovered' : 'escalated'}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
