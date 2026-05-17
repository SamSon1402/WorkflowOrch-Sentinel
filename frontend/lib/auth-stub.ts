// lib/auth-stub.ts
//
// Server-side token resolution. In production this reads the Sanctum
// bearer from a httpOnly cookie via the configured auth provider.

import { cookies } from 'next/headers';

export async function getServerToken(): Promise<string> {
  const jar = await cookies();
  const token = jar.get('sentinel_token')?.value;
  if (!token) {
    throw new Error('Unauthenticated — wire up the real auth flow.');
  }
  return token;
}
