import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  AUDIENCE_STORAGE_KEY,
  MITRA_TOKEN_STORAGE_KEY,
  clearAudience,
  clearMitraToken,
  readAudience,
  readMitraToken,
  saveAudience,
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
  assert.match(contextSource, /clearAudience/, 'logout menghapus pilihan peran')
  assert.match(pageSource, /isRestoringSession/, 'beranda menunggu pemulihan sesi')

  const sessionGuards = contextSource.match(/shouldClearMitraToken\(/g) ?? []
  assert.ok(sessionGuards.length >= 3, 'restore dan voucher load menangani sesi kedaluwarsa')
  assert.match(contextSource, /saveAudience\('mitra'\)/, 'login sukses mengingat peran Mitra')
  assert.match(akunSource, /saveAudience\('peserta'\)/, 'Mode peserta mengingat peran peserta')
  assert.match(apiSource, /readMitraToken/, 'API client memakai token tersimpan')
  assert.match(apiSource, /Authorization/, 'API client mengirim header Authorization')
})
