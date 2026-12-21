export type CountdownTone = 'none' | 'normal' | 'urgent' | 'expired'

export const PAYMENT_WINDOW_MINUTES: number

export const URGENT_THRESHOLD_MS: number

export function parseServerDate(value?: string | null): number

export function remainingMs(expiresAt?: string | null, now?: number): number | null

export function resolveDeadline(
  expiresAt?: string | null,
  createdAt?: string | null,
  windowMinutes?: number,
): string | null

export function formatCountdown(ms: number): string

export function countdownTone(ms: number | null): CountdownTone
