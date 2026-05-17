// components/CostTelemetry.tsx
'use client';

import type { Run } from '@/lib/types';

interface Props {
  cost: Run['cost'];
  timing: Run['timing'];
  attempt: number;
}

export function CostTelemetry({ cost, timing, attempt }: Props) {
  const usage = cost.model_usage;
  const totalCalls = Object.values(usage).reduce<number>((s, c) => s + c, 0);

  return (
    <div className="space-y-4">
      <Section title="💰 Cost">
        <div className="font-mono text-3xl font-bold text-amber-400">
          ${cost.usd.toFixed(4)}
        </div>
        <div className="mt-1 font-mono text-xs text-zinc-500">
          this run, attempt {attempt}
        </div>
      </Section>

      <Section title="🧠 Model Usage">
        {totalCalls === 0 ? (
          <p className="text-xs text-zinc-500">No model calls yet</p>
        ) : (
          <ul className="space-y-2">
            {Object.entries(usage).map(([tier, calls]) => {
              const pct = (calls / totalCalls) * 100;
              return (
                <li key={tier} className="text-xs">
                  <div className="mb-1 flex justify-between">
                    <span className="font-mono text-zinc-300">{tier}</span>
                    <span className="font-mono text-zinc-500">{calls}</span>
                  </div>
                  <div className="h-1 overflow-hidden rounded bg-zinc-800">
                    <div
                      className="h-full bg-gradient-to-r from-amber-500 to-rose-500"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </Section>

      <Section title="⏱ Timing">
        <Row label="Started" value={fmt(timing.started_at)} />
        <Row label="Finished" value={fmt(timing.finished_at)} />
        <Row label="Duration" value={timing.duration_ms ? `${(timing.duration_ms / 1000).toFixed(1)}s` : '—'} />
      </Section>
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div className="rounded-xl border border-zinc-800 bg-zinc-900/60 p-4">
      <h3 className="mb-2 text-xs font-bold uppercase tracking-wider text-zinc-400">{title}</h3>
      {children}
    </div>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between py-1 text-xs">
      <span className="text-zinc-500">{label}</span>
      <span className="font-mono text-zinc-300">{value}</span>
    </div>
  );
}

function fmt(iso: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  return d.toLocaleTimeString();
}
