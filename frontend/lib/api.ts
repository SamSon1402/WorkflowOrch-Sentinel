// lib/api.ts
//
// Typed fetch wrapper. Same shape as project 1 (ScreenFlow-Replay) —
// kept here as a copy rather than imported, because the two frontends
// are independently deployable and one shouldn't be coupled to the
// other's build.

import type { Portal, Run } from './types';

const BASE = '/api/v1';

export class ApiError extends Error {
  constructor(public readonly status: number, public readonly body: unknown, message: string) {
    super(message);
    this.name = 'ApiError';
  }
}

interface FetchOptions extends Omit<RequestInit, 'body'> {
  body?: unknown;
  token?: string;
  revalidate?: number | false;
  tags?: string[];
}

async function request<T>(path: string, opts: FetchOptions = {}): Promise<T> {
  const { body, token, revalidate, tags, headers, ...rest } = opts;

  const init: RequestInit & { next?: { revalidate?: number | false; tags?: string[] } } = {
    ...rest,
    headers: {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(headers ?? {}),
    },
    ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
  };

  if (revalidate !== undefined || tags !== undefined) {
    init.next = {
      ...(revalidate !== undefined ? { revalidate } : {}),
      ...(tags ? { tags } : {}),
    };
  }

  const res = await fetch(`${BASE}${path}`, init);
  if (!res.ok) {
    throw new ApiError(res.status, await res.json().catch(() => null), `${rest.method ?? 'GET'} ${path} → ${res.status}`);
  }
  if (res.status === 204) return undefined as T;
  return (await res.json()) as T;
}

export const api = {
  portals: {
    async list(token: string): Promise<{ data: Portal[] }> {
      return request<{ data: Portal[] }>('/portals', {
        token,
        revalidate: 10,
        tags: ['portals'],
      });
    },
    async health(id: string, token: string): Promise<unknown> {
      return request(`/portals/${id}/health`, { token, revalidate: 5 });
    },
  },
  runs: {
    async get(id: string, token: string): Promise<{ data: Run }> {
      return request<{ data: Run }>(`/runs/${id}`, {
        token,
        revalidate: 5,
        tags: [`run:${id}`],
      });
    },
    async retry(id: string, token: string): Promise<{ id: string; status: string }> {
      return request(`/runs/${id}/retry`, { method: 'POST', token });
    },
    async escalate(id: string, token: string): Promise<{ id: string; status: string }> {
      return request(`/runs/${id}/escalate`, { method: 'POST', token });
    },
  },
  telemetry: {
    async costs(token: string, since?: string): Promise<unknown> {
      const q = since ? `?since=${encodeURIComponent(since)}` : '';
      return request(`/telemetry/costs${q}`, { token, revalidate: 30 });
    },
    async runs(token: string, since?: string): Promise<unknown> {
      const q = since ? `?since=${encodeURIComponent(since)}` : '';
      return request(`/telemetry/runs${q}`, { token, revalidate: 30 });
    },
  },
  intake: {
    async submit(po: {
      external_id: string;
      portal_slug: string;
      payload: { lines: Array<{ sku: string; qty: number }> };
      amount_gbp: number;
      priority?: 'low' | 'normal' | 'high' | 'urgent';
    }, token: string): Promise<{ data: { id: string; external_id: string } }> {
      return request('/intake/purchase-orders', {
        method: 'POST',
        body: po,
        token,
      });
    },
  },
};
