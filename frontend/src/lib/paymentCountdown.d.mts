export type CountdownTone = 'none' | 'normal' | 'urgent' | 'expired'

export const URGENT_THRESHOLD_MS: number

export function remainingMs(expiresAt?: string | null, now?: number): number | null

export function formatCountdown(ms: number): string

export function countdownTone(ms: number | null): CountdownTone
