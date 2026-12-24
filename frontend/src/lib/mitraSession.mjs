export const MITRA_TOKEN_STORAGE_KEY = 'bageur:mitra-token'
export const AUDIENCE_STORAGE_KEY = 'bageur:audience'

function safeStorage(storage) {
  return storage ?? (typeof globalThis.localStorage === 'undefined' ? null : globalThis.localStorage)
}

export function readMitraToken(storage) {
  try {
    return safeStorage(storage)?.getItem(MITRA_TOKEN_STORAGE_KEY) || null
  } catch {
    return null
  }
}

export function saveMitraToken(token, storage) {
  try {
    safeStorage(storage)?.setItem(MITRA_TOKEN_STORAGE_KEY, token)
  } catch {
    // Penyimpanan ditolak (mode privat): sesi tetap berjalan sampai app ditutup.
  }
}

export function clearMitraToken(storage) {
  try {
    safeStorage(storage)?.removeItem(MITRA_TOKEN_STORAGE_KEY)
  } catch {
    // Tidak ada yang bisa dilakukan bila penyimpanan ditolak.
  }
}

export function readAudience(storage) {
  try {
    const value = safeStorage(storage)?.getItem(AUDIENCE_STORAGE_KEY)

    return value === 'mitra' || value === 'peserta' ? value : null
  } catch {
    return null
  }
}

export function saveAudience(audience, storage) {
  try {
    safeStorage(storage)?.setItem(AUDIENCE_STORAGE_KEY, audience)
  } catch {
    // Pilihan peran hanya hilang saat app ditutup.
  }
}

export function shouldClearMitraToken(error) {
  return Boolean(error) && typeof error === 'object' && error.status === 401
}
