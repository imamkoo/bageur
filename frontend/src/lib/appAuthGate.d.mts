export type StorageLike = {
  getItem(key: string): string | null
  setItem(key: string, value: string): void
  removeItem(key: string): void
}

export const GUEST_ENTRY_STORAGE_KEY: string
export const GUEST_ENTRY_CHANGE_EVENT: string

export function shouldShowAuthGate(params: {
  pathname: string
  search?: string
  hasSession: boolean
  guestEntry?: boolean
}): boolean

export function canBypassWhatsAppLogin(params: { configured: boolean | null }): boolean

export function readGuestEntry(storage?: StorageLike): boolean
export function saveGuestEntry(storage?: StorageLike): void
export function clearGuestEntry(storage?: StorageLike): void
