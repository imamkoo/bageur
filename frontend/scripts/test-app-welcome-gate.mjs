import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { shouldResumeMitra, shouldShowWelcomeScreen } from '../src/lib/appWelcomeGate.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('welcome gate helper correctly identifies standalone/native root sessions', () => {
  // Hanya di native atau standalone
  assert.equal(
    shouldShowWelcomeScreen({ isNative: false, isStandalone: false, pathname: '/', hasEntered: false }),
    false,
    'web browser biasa langsung ke home tanpa welcome gate',
  )

  // Di native saat awal buka root
  assert.equal(
    shouldShowWelcomeScreen({ isNative: true, isStandalone: false, pathname: '/', hasEntered: false }),
    true,
    'native APK di root harus menampilkan welcome gate',
  )

  // Di PWA standalone saat awal buka root
  assert.equal(
    shouldShowWelcomeScreen({ isNative: false, isStandalone: true, pathname: '/', hasEntered: false }),
    true,
    'PWA standalone di root harus menampilkan welcome gate',
  )

  // Deep-link / route khusus tidak boleh dihadang
  assert.equal(
    shouldShowWelcomeScreen({ isNative: true, isStandalone: false, pathname: '/booking', hasEntered: false }),
    false,
    'direct route booking tidak boleh terhadang welcome gate',
  )
  assert.equal(
    shouldShowWelcomeScreen({ isNative: true, isStandalone: false, pathname: '/booking/details', hasEntered: false }),
    false,
    'direct route cek kode tidak boleh terhadang welcome gate',
  )

  // Setelah user menekan Daftar atau Cek Kode di sesi ini, tidak boleh muncul lagi
  assert.equal(
    shouldShowWelcomeScreen({ isNative: true, isStandalone: false, pathname: '/', hasEntered: true }),
    false,
    'setelah user masuk, welcome gate tidak muncul lagi saat kembali ke root',
  )

  // Pilihan peran yang sudah tersimpan tidak menampilkan gate lagi
  assert.equal(
    shouldShowWelcomeScreen({
      isNative: true,
      isStandalone: false,
      pathname: '/',
      hasEntered: false,
      audience: 'mitra',
    }),
    false,
    'pilihan peran yang sudah tersimpan tidak menampilkan gate lagi',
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

  // Tiga aksi: peserta, mitra, cek kode
  assert.match(welcomeSource, /Cek Kode/, 'tombol Cek Kode ada')
  assert.match(welcomeSource, /Daftar/, 'tombol Daftar ada')
  assert.match(welcomeSource, /Mitra/, 'tombol Mitra ada')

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
