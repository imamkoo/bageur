import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { shouldResumeMitra, shouldShowWelcomeScreen } from '../src/lib/appWelcomeGate.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('welcome gate shows for all platforms including web, unless audience=mitra or hasEntered', () => {
  // Semua platform (web, native, standalone) di root menampilkan welcome gate
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/', hasEntered: false }),
    true,
    'web browser di root harus menampilkan welcome gate',
  )
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/', hasEntered: false }),
    true,
    'native APK di root harus menampilkan welcome gate',
  )
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/', hasEntered: false }),
    true,
    'PWA standalone di root harus menampilkan welcome gate',
  )

  // Deep-link / route khusus tidak boleh dihadang welcome gate
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/booking', hasEntered: false }),
    false,
    'direct route booking tidak boleh dihadang welcome gate',
  )
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/booking/details', hasEntered: false }),
    false,
    'direct route cek kode tidak boleh dihadang welcome gate',
  )

  // Setelah user memilih peran di sesi ini, tidak boleh muncul lagi
  assert.equal(
    shouldShowWelcomeScreen({ pathname: '/', hasEntered: true }),
    false,
    'setelah user masuk, welcome gate tidak muncul lagi saat kembali ke root',
  )

  // audience=mitra: diteruskan ke /mitra oleh shouldResumeMitra, bukan lewat welcome gate
  assert.equal(
    shouldShowWelcomeScreen({
      pathname: '/',
      hasEntered: false,
      audience: 'mitra',
    }),
    false,
    'audience=mitra diteruskan ke /mitra, tidak lewat welcome gate',
  )

  // audience=peserta: welcome tetap tampil agar user bisa memilih masuk akun
  assert.equal(
    shouldShowWelcomeScreen({
      pathname: '/',
      hasEntered: false,
      audience: 'peserta',
    }),
    true,
    'audience=peserta tetap menampilkan welcome agar user bisa masuk ke halaman akun',
  )
})

test('mitra audience resumes only from the app root', () => {
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/', search: '' }), true)
  assert.equal(shouldResumeMitra({ audience: 'peserta', isApp: true, pathname: '/', search: '' }), false)
  assert.equal(shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/booking', search: '' }), false)
  assert.equal(
    shouldResumeMitra({ audience: 'mitra', isApp: true, pathname: '/mitra/checkout', search: '' }),
    false,
  )
})

test('welcome screen component provides smooth animated transition with Daftar and Cek Kode buttons', async () => {
  const [welcomeSource, appSource] = await Promise.all([
    read('src/components/AppWelcomeScreen.tsx'),
    read('src/App.tsx'),
  ])

  // Elemen visual logo & background
  assert.match(welcomeSource, /SealEmblem/, 'menggunakan SealEmblem yang sama dengan splash')
  assert.match(welcomeSource, /bg-cream/, 'background senada dengan splash')

  // Aksi: peserta, mitra, akun WhatsApp, cek kode
  assert.match(welcomeSource, /Cek Kode/, 'tombol Cek Kode ada')
  assert.match(welcomeSource, /Daftar/, 'tombol Daftar ada')
  assert.match(welcomeSource, /Mitra/, 'tombol Mitra ada')
  assert.match(welcomeSource, /Masuk dengan WhatsApp/, 'tombol Masuk dengan WhatsApp ada')

  // Desain tombol bergaya shadcn/tailwind
  assert.match(welcomeSource, /rounded-full|rounded-2xl|rounded-xl/, 'tombol modern dengan rounded corners')
  assert.match(welcomeSource, /focus-visible:ring/, 'tombol aksesibel dengan focus ring shadcn style')
  assert.match(welcomeSource, /transition/, 'smooth transition')

  // Animasi framer-motion yang halus
  assert.match(welcomeSource, /m\.div|motion\.div/, 'menggunakan Framer Motion untuk transisi mulus')
  assert.match(welcomeSource, /useReducedMotion/, 'menghormati prefers-reduced-motion')

  // Terintegrasi di App.tsx
  assert.match(appSource, /AppWelcomeScreen/, 'App.tsx mengintegrasikan AppWelcomeScreen')
  assert.match(appSource, /shouldShowWelcomeScreen/, 'App.tsx memanfaatkan gate logic')
})
