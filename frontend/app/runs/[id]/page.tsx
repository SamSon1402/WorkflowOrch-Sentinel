// app/runs/[id]/page.tsx
//
// Live run timeline. Server Component fetches the initial Run state
// for fast first paint, then hands off to ControlTower (Client Component)
// which subscribes to the WebSocket channel and streams updates.

import { notFound } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import { getServerToken } from '@/lib/auth-stub';
import { ControlTower } from '@/components/ControlTower';

interface PageProps {
  params: Promise<{ id: string }>;
}

export default async function RunPage({ params }: PageProps) {
  const { id } = await params;
  const token = await getServerToken();

  try {
    const { data: run } = await api.runs.get(id, token);
    return (
      <main className="mx-auto max-w-7xl px-6 py-8">
        <ControlTower initialRun={run} authToken={token} />
      </main>
    );
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
}
