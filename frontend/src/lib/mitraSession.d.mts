export type Audience = 'mitra' | 'peserta'

export type StorageLike = {
  getItem(key: string): string | null
  setItem(key: string, value: string): void
  removeItem(key: string): void
}

export const MITRA_TOKEN_STORAGE_KEY: string
export const AUDIENCE_STORAGE_KEY: string

export function readMitraToken(storage?: StorageLike): string | null
export function saveMitraToken(token: string, storage?: StorageLike): void
export function clearMitraToken(storage?: StorageLike): void
export function readAudience(storage?: StorageLike): Audience | null
export function saveAudience(audience: Audience, storage?: StorageLike): void
export function clearAudience(storage?: StorageLike): void
export function finishMitraSession(storage?: StorageLike): void
export function shouldClearMitraToken(error: unknown): boolean
