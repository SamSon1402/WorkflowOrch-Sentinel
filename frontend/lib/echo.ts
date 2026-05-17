// lib/echo.ts
//
// Laravel Echo over Reverb. Two channel types in this app:
//   • run.{id}    — owner-scoped, individual run timeline
//   • portal.{id} — tenant-scoped, all runs on a portal (control tower)

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
  // eslint-disable-next-line no-var
  var __echo: Echo<'reverb'> | undefined;
}

export function getEcho(token: string): Echo<'reverb'> {
  if (typeof window === 'undefined') {
    throw new Error('getEcho() must only be called on the client.');
  }
  if (globalThis.__echo) return globalThis.__echo;

  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

  globalThis.__echo = new Echo({
    broadcaster: 'reverb',
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY ?? '',
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? 'localhost',
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 8080),
    forceTLS: (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/broadcasting/auth',
    auth: { headers: { Authorization: `Bearer ${token}` } },
  });

  return globalThis.__echo;
}

interface RunChannelHandlers {
  onStarted?:        (payload: unknown) => void;
  onStepCompleted?:  (payload: unknown) => void;
  onExceptionRaised?:(payload: unknown) => void;
  onCompleted?:      (payload: unknown) => void;
}

export function subscribeToRun(token: string, runId: string, handlers: RunChannelHandlers): () => void {
  const echo = getEcho(token);
  const ch = echo.private(`run.${runId}`);

  if (handlers.onStarted)         ch.listen('.run.started',         handlers.onStarted);
  if (handlers.onStepCompleted)   ch.listen('.run.step.completed',  handlers.onStepCompleted);
  if (handlers.onExceptionRaised) ch.listen('.run.exception.raised', handlers.onExceptionRaised);
  if (handlers.onCompleted)       ch.listen('.run.completed',       handlers.onCompleted);

  return () => echo.leave(`run.${runId}`);
}

/**
 * Control-tower subscription — listens for ALL runs on a portal.
 * Useful for the per-portal card to update without polling.
 */
export function subscribeToPortal(token: string, portalId: string, handlers: RunChannelHandlers): () => void {
  const echo = getEcho(token);
  const ch = echo.private(`portal.${portalId}`);

  if (handlers.onStarted)         ch.listen('.run.started',         handlers.onStarted);
  if (handlers.onStepCompleted)   ch.listen('.run.step.completed',  handlers.onStepCompleted);
  if (handlers.onExceptionRaised) ch.listen('.run.exception.raised', handlers.onExceptionRaised);
  if (handlers.onCompleted)       ch.listen('.run.completed',       handlers.onCompleted);

  return () => echo.leave(`portal.${portalId}`);
}
