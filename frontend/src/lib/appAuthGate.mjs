// Penanda "masuk tanpa WhatsApp" hanya berlaku selama app terbuka, jadi
// disimpan di sessionStorage dan dibersihkan saat login atau logout.
export const GUEST_ENTRY_STORAGE_KEY = 'bageur:guest-entry'
export const GUEST_ENTRY_CHANGE_EVENT = 'bageur:guest-entry-change'

function notifyGuestEntryChange() {
  if (typeof globalThis.window === 'undefined') return
  globalThis.window.dispatchEvent(new Event(GUEST_ENTRY_CHANGE_EVENT))
}

function storageOrDefault(storage) {
  if (storage) return storage
  return typeof globalThis.sessionStorage === 'undefined' ? null : globalThis.sessionStorage
}

/**
 * Gate login hanya menghadang pintu masuk aplikasi ("/"), bukan tautan
 * langsung seperti cek kode atau detail pendaftaran.
 */
export function shouldShowAuthGate({ pathname, search = '', hasSession, guestEntry = false }) {
  if (hasSession || guestEntry) return false

  return pathname === '/' && search === ''
}

/**
 * Bypass sementara hanya ditawarkan saat server memastikan WhatsApp belum
 * dikonfigurasi. Status yang belum diketahui (null) dianggap terkunci.
 */
export function canBypassWhatsAppLogin({ configured }) {
  return configured === false
}

export function readGuestEntry(storage) {
  try {
    return storageOrDefault(storage)?.getItem(GUEST_ENTRY_STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

export function saveGuestEntry(storage) {
  try {
    storageOrDefault(storage)?.setItem(GUEST_ENTRY_STORAGE_KEY, '1')
  } catch {
    // Penyimpanan ditolak: gate tetap menunggu login pada pembukaan berikutnya.
  }

  notifyGuestEntryChange()
}

export function clearGuestEntry(storage) {
  try {
    storageOrDefault(storage)?.removeItem(GUEST_ENTRY_STORAGE_KEY)
  } catch {
    // Tidak ada yang bisa dilakukan bila penyimpanan ditolak.
  }

  notifyGuestEntryChange()
}
