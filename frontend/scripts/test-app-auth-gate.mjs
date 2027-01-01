import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  GUEST_ENTRY_STORAGE_KEY,
  canBypassWhatsAppLogin,
  clearGuestEntry,
  readGuestEntry,
  saveGuestEntry,
  shouldShowAuthGate,
} from '../src/lib/appAuthGate.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

function memoryStorage(initial = {}) {
  const values = new Map(Object.entries(initial))

  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  }
}

test('auth gate shows at the app entry only, without a session or guest entry', () => {
  assert.equal(
    shouldShowAuthGate({ pathname: '/', hasSession: false }),
    true,
    'tanpa sesi di root, gate login tampil',
  )
  assert.equal(
    shouldShowAuthGate({ pathname: '/', hasSession: true }),
    false,
    'dengan sesi tersimpan, gate tidak tampil lagi',
  )
  assert.equal(
    shouldShowAuthGate({ pathname: '/', hasSession: false, guestEntry: true }),
    false,
    'bypass sementara melewati gate sampai app ditutup',
  )
  assert.equal(
    shouldShowAuthGate({ pathname: '/booking/details', hasSession: false }),
    false,
    'tautan langsung cek kode tidak dihadang gate',
  )
  assert.equal(
    shouldShowAuthGate({ pathname: '/', search: '?code=REG-1', hasSession: false }),
    false,
    'root dengan query bukan pintu masuk gate',
  )
})

test('guest bypass is only offered while WhatsApp is not configured', () => {
  assert.equal(canBypassWhatsAppLogin({ configured: false }), true)
  assert.equal(canBypassWhatsAppLogin({ configured: true }), false)
  assert.equal(canBypassWhatsAppLogin({ configured: null }), false)
})

test('guest entry marker lives in session storage and never throws', () => {
  const storage = memoryStorage()

  assert.equal(readGuestEntry(storage), false)
  saveGuestEntry(storage)
  assert.equal(storage.getItem(GUEST_ENTRY_STORAGE_KEY), '1')
  assert.equal(readGuestEntry(storage), true)
  clearGuestEntry(storage)
  assert.equal(readGuestEntry(storage), false)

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

  assert.equal(readGuestEntry(broken), false)
  assert.doesNotThrow(() => saveGuestEntry(broken))
  assert.doesNotThrow(() => clearGuestEntry(broken))
})

test('welcome screen keeps the brand look without a standalone WhatsApp button', async () => {
  const welcomeSource = await read('src/components/AppWelcomeScreen.tsx')

  assert.match(welcomeSource, /SealEmblem/, 'menggunakan SealEmblem yang sama dengan splash')
  assert.match(welcomeSource, /bg-cream/, 'background senada dengan splash')
  assert.match(welcomeSource, /Cek Kode/, 'tautan Cek Kode ada')
  assert.match(welcomeSource, /Peserta/, 'pilihan Peserta ada')
  assert.match(welcomeSource, /Mitra/, 'pilihan Mitra ada')
  assert.doesNotMatch(
    welcomeSource,
    /Masuk dengan WhatsApp/,
    'tombol WhatsApp berdiri sendiri sudah dihapus dari layar sambutan',
  )
  assert.match(welcomeSource, /rounded-full|rounded-2xl|rounded-xl/)
  assert.match(welcomeSource, /focus-visible:ring/)
  assert.match(welcomeSource, /transition/)
  assert.match(welcomeSource, /m\.div|motion\.div/)
  assert.match(welcomeSource, /useReducedMotion/)
})

test('auth gate enters the app directly for each role without WhatsApp login', async () => {
  const gateSource = await read('src/components/AppAuthGate.tsx')

  assert.match(gateSource, /AppWelcomeScreen/)
  assert.match(gateSource, /onBypass\('peserta'\)/)
  assert.match(gateSource, /onBypass\('mitra'\)/)
  assert.match(gateSource, /onCheckCode/)
  assert.doesNotMatch(gateSource, /WhatsAppLoginForm/)
  assert.doesNotMatch(gateSource, /getWhatsAppLoginStatus/)
  assert.doesNotMatch(gateSource, /Lanjut tanpa WhatsApp/)
})

test('App renders the auth gate instead of the routes, driven by the stored session', async () => {
  const appSource = await read('src/App.tsx')

  assert.match(appSource, /AppAuthGate/)
  assert.match(appSource, /shouldShowAuthGate/)
  assert.match(appSource, /readMitraToken/)
  assert.match(appSource, /getAuthMe/)
  assert.doesNotMatch(appSource, /hasEntered/, 'gate tidak lagi memakai state hasEntered')
  assert.doesNotMatch(appSource, /AppWelcomeScreen/, 'layar sambutan dirender lewat gate')
  assert.match(appSource, /showAuthGate \?/, 'gate dan rute dirender bergantian')
})

test('api client exposes the session check and WhatsApp status endpoints', async () => {
  const source = await read('src/lib/api.ts')

  assert.match(source, /\/auth\/me/)
  assert.match(source, /\/auth\/whatsapp\/status/)
})

test('boot renews the session token when the backend asks for a refresh', async () => {
  const app = await readFile(new URL('../src/App.tsx', import.meta.url), 'utf8')
  const api = await readFile(new URL('../src/lib/api.ts', import.meta.url), 'utf8')

  assert.match(api, /export async function refreshAuthToken/)
  assert.match(app, /should_refresh/)
  assert.match(app, /refreshAuthToken/)
})

test('entering as mitra opens the mitra dashboard and peserta goes straight to akun', async () => {
  const app = await readFile(new URL('../src/App.tsx', import.meta.url), 'utf8')

  assert.match(app, /navigate\(role === 'mitra' \? '\/mitra' : '\/akun'\)/)
  assert.doesNotMatch(app, /handleAuthenticated/, 'tidak ada langkah login WhatsApp di gate')
})
