import { clearGuestEntry } from './appAuthGate.mjs'

export const MITRA_TOKEN_STORAGE_KEY = 'bageur:mitra-token'
export const AUDIENCE_STORAGE_KEY = 'bageur:audience'
export const AUTH_USER_STORAGE_KEY = 'bageur:auth-user'
export const SESSION_CHANGE_EVENT = 'bageur:session-change'

// Fallback saat storage ditolak (mode privat/quota): sesi tetap jalan sampai app ditutup.
let memoryToken = null

function notifySessionChange() {
  if (typeof globalThis.window === 'undefined') return
  globalThis.window.dispatchEvent(new Event(SESSION_CHANGE_EVENT))
}

function safeStorage(storage) {
  return storage ?? (typeof globalThis.localStorage === 'undefined' ? null : globalThis.localStorage)
}

function normalizeToken(value) {
  if (typeof value !== 'string') return null
  const token = value.trim()
  return token === '' || token === 'undefined' || token === 'null' ? null : token
}

export function readMitraToken(storage) {
  if (memoryToken !== null) return memoryToken

  try {
    return normalizeToken(safeStorage(storage)?.getItem(MITRA_TOKEN_STORAGE_KEY))
  } catch {
    return null
  }
}

export function saveMitraToken(token, storage) {
  const normalized = normalizeToken(token)
  if (normalized === null) return

  memoryToken = normalized

  try {
    safeStorage(storage)?.setItem(MITRA_TOKEN_STORAGE_KEY, normalized)
  } catch {
    // Penyimpanan ditolak: token tetap dipakai dari memori sampai app ditutup.
  }

  notifySessionChange()
}

export function clearMitraToken(storage) {
  memoryToken = null

  try {
    safeStorage(storage)?.removeItem(MITRA_TOKEN_STORAGE_KEY)
  } catch {
    // Tidak ada yang bisa dilakukan bila penyimpanan ditolak.
  }

  notifySessionChange()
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

export function clearAudience(storage) {
  try {
    safeStorage(storage)?.removeItem(AUDIENCE_STORAGE_KEY)
  } catch {
    // Pilihan peran hanya hilang saat app ditutup.
  }
}

export function readAuthUser(storage) {
  try {
    const raw = safeStorage(storage)?.getItem(AUTH_USER_STORAGE_KEY)
    if (!raw) return null

    const parsed = JSON.parse(raw)

    if (!parsed || typeof parsed !== 'object') return null

    return {
      name: typeof parsed.name === 'string' ? parsed.name : null,
      phone_number: typeof parsed.phone_number === 'string' ? parsed.phone_number : null,
      is_mitra: Boolean(parsed.is_mitra),
    }
  } catch {
    return null
  }
}

export function saveAuthUser(user, storage) {
  try {
    safeStorage(storage)?.setItem(
      AUTH_USER_STORAGE_KEY,
      JSON.stringify({
        name: user?.name ?? null,
        phone_number: user?.phone_number ?? null,
        is_mitra: Boolean(user?.is_mitra),
      }),
    )
  } catch {
    // Data tampilan sesi hanya hilang saat app ditutup.
  }
}

export function clearAuthUser(storage) {
  try {
    safeStorage(storage)?.removeItem(AUTH_USER_STORAGE_KEY)
  } catch {
    // Data tampilan sesi hanya hilang saat app ditutup.
  }
}

// Keluar dari Mitra bukan sekadar menghapus peran: app kembali ke mode peserta
// supaya pengguna tidak terjebak di layar masuk Mitra.
export function finishMitraSession(storage) {
  clearMitraToken(storage)
  clearAuthUser(storage)
  saveAudience('peserta', storage)
  // Bypass sementara ikut berakhir agar logout selalu kembali ke gate login.
  clearGuestEntry()
}

export function shouldClearMitraToken(error) {
  return Boolean(error) && typeof error === 'object' && error.status === 401
}

// Pesan pemulihan sesi dibedakan per status: 401 = sesi habis, 403 = akun
// bukan Mitra. Tanpa ini akun Peserta disuruh "periksa koneksi" saat masuk /mitra.
export function mitraRestoreErrorMessage(error) {
  const status = error && typeof error === 'object' && 'status' in error ? error.status : null

  if (status === 401) {
    return 'Sesi Mitra berakhir. Silakan masuk kembali dengan PIN Anda.'
  }

  if (status === 403) {
    return 'Akun ini belum terdaftar sebagai Mitra. Masuk dengan PIN Mitra atau daftar lewat halaman Mitra.'
  }

  return 'Tidak dapat memeriksa sesi. Periksa koneksi lalu masuk kembali.'
}
