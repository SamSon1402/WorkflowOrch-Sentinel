// components/EventStream.tsx
'use client';

import clsx from 'clsx';
import type { RunEvent } from '@/lib/types';

interface Props {
  events: RunEvent[];
}

export function EventStream({ events }: Props) {
  if (events.length === 0) {
    return (
      <div className="rounded-xl border border-zinc-800 bg-zinc-900/50 p-10 text-center text-sm text-zinc-500">
        Awaiting events…
      </div>
    );
  }

  return (
    <div className="rounded-xl border border-zinc-800 bg-zinc-900/60 p-4">
      <h2 className="mb-3 text-sm font-bold">📡 Event Stream</h2>
      <ol className="max-h-[420px] space-y-1 overflow-y-auto pr-1">
        {events.map((e) => (
          <EventRow key={e.id} event={e} />
        ))}
      </ol>
    </div>
  );
}

function EventRow({ event }: { event: RunEvent }) {
  const tone = {
    info:    'border-l-zinc-500 text-zinc-300',
    warn:    'border-l-amber-500 text-amber-200',
    error:   'border-l-rose-500 text-rose-200',
    success: 'border-l-emerald-500 text-emerald-200',
  }[event.level];

  const time = new Date(event.at);
  const hh = String(time.getHours()).padStart(2, '0');
  const mm = String(time.getMinutes()).padStart(2, '0');
  const ss = String(time.getSeconds()).padStart(2, '0');

  return (
    <li className={clsx('flex gap-2 rounded-r border-l-2 bg-zinc-950 px-2.5 py-1.5 text-xs', tone)}>
      <span className="shrink-0 font-mono text-zinc-500">{hh}:{mm}:{ss}</span>
      {event.step_ordinal !== null && (
        <span className="shrink-0 font-mono text-zinc-500">#{event.step_ordinal}</span>
      )}
      <span className="font-mono text-zinc-500">{event.event_type}</span>
      <span className="min-w-0 truncate">{event.message}</span>
    </li>
  );
}
