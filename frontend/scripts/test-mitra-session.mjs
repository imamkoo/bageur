import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  AUDIENCE_STORAGE_KEY,
  AUTH_USER_STORAGE_KEY,
  MITRA_TOKEN_STORAGE_KEY,
  clearAudience,
  clearAuthUser,
  clearMitraToken,
  finishMitraSession,
  mitraRestoreErrorMessage,
  readAudience,
  readAuthUser,
  readMitraToken,
  saveAudience,
  saveAuthUser,
  saveMitraToken,
  shouldClearMitraToken,
} from '../src/lib/mitraSession.mjs'

function memoryStorage(initial = {}) {
  const values = new Map(Object.entries(initial))

  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  }
}

test('saves, reads, and clears the mitra token', () => {
  const storage = memoryStorage()

  assert.equal(readMitraToken(storage), null)
  saveMitraToken('tok_123', storage)
  assert.equal(storage.getItem(MITRA_TOKEN_STORAGE_KEY), 'tok_123')
  assert.equal(readMitraToken(storage), 'tok_123')
  clearMitraToken(storage)
  assert.equal(readMitraToken(storage), null)
})

test('saves, reads, and clears the WhatsApp auth user', () => {
  const storage = memoryStorage()

  assert.equal(readAuthUser(storage), null)
  saveAuthUser({ name: 'Aisyah', phone_number: '6281234567890', is_mitra: false }, storage)
  assert.deepEqual(readAuthUser(storage), {
    name: 'Aisyah',
    phone_number: '6281234567890',
    is_mitra: false,
  })
  clearAuthUser(storage)
  assert.equal(readAuthUser(storage), null)

  storage.setItem(AUTH_USER_STORAGE_KEY, 'not-json')
  assert.equal(readAuthUser(storage), null)
})

test('only accepts known audience values', () => {
  const storage = memoryStorage()

  assert.equal(readAudience(storage), null)
  saveAudience('mitra', storage)
  assert.equal(readAudience(storage), 'mitra')
  storage.setItem(AUDIENCE_STORAGE_KEY, 'admin')
  assert.equal(readAudience(storage), null)
})

test('storage failures and garbage values never throw', () => {
  const broken = {
    getItem() {
      throw new Error('denied')
    },
    setItem() {
      throw new Error('denied')
    },
    removeItem() {
      throw new Error('denied')
    },
  }

  assert.equal(readMitraToken(broken), null)
  assert.equal(readAudience(broken), null)
  assert.doesNotThrow(() => saveMitraToken('tok', broken))
  assert.doesNotThrow(() => saveAudience('mitra', broken))
  assert.doesNotThrow(() => clearMitraToken(broken))
})

test('keeps the token in memory when storage rejects writes', () => {
  const broken = {
    getItem() {
      return null
    },
    setItem() {
      throw new Error('denied')
    },
    removeItem() {
      throw new Error('denied')
    },
  }

  saveMitraToken('tok_mem', broken)
  assert.equal(readMitraToken(broken), 'tok_mem')
  clearMitraToken(broken)
  assert.equal(readMitraToken(broken), null)
})

test('rejects missing or serialized-undefined tokens', () => {
  const storage = memoryStorage()

  saveMitraToken(undefined, storage)
  assert.equal(readMitraToken(storage), null)

  storage.setItem(MITRA_TOKEN_STORAGE_KEY, 'undefined')
  assert.equal(readMitraToken(storage), null)

  storage.setItem(MITRA_TOKEN_STORAGE_KEY, 'null')
  assert.equal(readMitraToken(storage), null)
})

test('clearAudience removes the stored audience and tolerates failing storage', () => {
  const storage = memoryStorage()
  saveAudience('mitra', storage)
  clearAudience(storage)
  assert.equal(readAudience(storage), null)

  const broken = {
    removeItem() {
      throw new Error('denied')
    },
  }
  assert.doesNotThrow(() => clearAudience(broken))
})

test('only a 401 clears the stored token', () => {
  assert.equal(shouldClearMitraToken({ status: 401 }), true)
  assert.equal(shouldClearMitraToken({ status: 500 }), false)
  assert.equal(shouldClearMitraToken(new Error('offline')), false)
})

test('logout ends the mitra session and returns the app to peserta mode', async () => {
  const storage = memoryStorage({
    [MITRA_TOKEN_STORAGE_KEY]: 'tok_123',
    [AUDIENCE_STORAGE_KEY]: 'mitra',
  })

  finishMitraSession(storage)

  assert.equal(readMitraToken(storage), null, 'token Mitra dicabut saat keluar')
  assert.equal(readAudience(storage), 'peserta', 'setelah keluar app kembali ke mode peserta')
  assert.equal(readAuthUser(storage), null, 'data pengguna sesi ikut dibersihkan')

  const [pageSource, akunSource, loginFormSource] = await Promise.all([
    readFile(new URL('../src/pages/MitraPage.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/MitraAkunPage.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/components/MitraLoginForm.tsx', import.meta.url), 'utf8'),
  ])

  assert.match(pageSource, /window\.location\.assign\('\/'\)/, 'beranda Mitra pindah ke mode peserta setelah keluar')
  assert.match(akunSource, /window\.location\.assign\('\/akun'\)/, 'Mode peserta mengarah ke akun peserta')
  assert.match(loginFormSource, /window\.location\.assign\('\/akun'\)/, 'form masuk Mitra punya jalan kembali ke akun peserta')
  assert.match(loginFormSource, /Kembali ke mode peserta/, 'form masuk Mitra punya jalan kembali ke mode peserta')
})

test('mitra session restores before showing the login form', async () => {
  const [contextSource, pageSource, akunSource, apiSource] = await Promise.all([
    readFile(new URL('../src/hooks/MitraSessionProvider.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/MitraPage.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/MitraAkunPage.tsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8'),
  ])

  assert.match(contextSource, /readMitraToken/, 'provider membaca token tersimpan')
  assert.match(contextSource, /isRestoringSession/, 'ada state pemulihan sesi')
  assert.match(contextSource, /mitraLogout/, 'logout memanggil backend')
  assert.match(contextSource, /finishMitraSession/, 'logout mengakhiri sesi dan kembali ke peran peserta')
  assert.match(pageSource, /isRestoringSession/, 'beranda menunggu pemulihan sesi')

  const sessionGuards = contextSource.match(/shouldClearMitraToken\(/g) ?? []
  assert.ok(sessionGuards.length >= 2, 'restore dan voucher load menangani sesi kedaluwarsa')
  assert.match(contextSource, /mitraRestoreErrorMessage/, 'status 403 dibedakan dari sesi habis')
  assert.match(contextSource, /saveAudience\('mitra'\)/, 'login sukses mengingat peran Mitra')
  assert.match(akunSource, /saveAudience\('peserta'\)/, 'Mode peserta mengingat peran peserta')
  assert.match(apiSource, /readMitraToken/, 'API client memakai token tersimpan')
  assert.match(apiSource, /Authorization/, 'API client mengirim header Authorization')
})

test('mitra restore errors are distinguished by status', () => {
  assert.match(mitraRestoreErrorMessage({ status: 401 }), /Sesi Mitra berakhir/)
  assert.match(mitraRestoreErrorMessage({ status: 403 }), /belum terdaftar sebagai Mitra/)
  assert.match(mitraRestoreErrorMessage(new Error('network')), /Periksa koneksi/)
  assert.match(mitraRestoreErrorMessage(null), /Periksa koneksi/)
})
