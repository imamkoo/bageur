import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { isTextEntryField, shouldHideMobileNavigation } from '../src/lib/mobileKeyboard.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('keyboard hides mobile navigation while a text field is focused', () => {
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'text' }), true)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'tel' }), true)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'number' }), true)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'password' }), true)
  assert.equal(isTextEntryField({ tagName: 'input', type: 'email' }), true)
  assert.equal(isTextEntryField({ tagName: 'TEXTAREA' }), true)
  assert.equal(isTextEntryField({ tagName: 'SELECT' }), true)

  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'button' }), false)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'checkbox' }), false)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'text', readOnly: true }), false)
  assert.equal(isTextEntryField({ tagName: 'INPUT', type: 'tel', disabled: true }), false)
  assert.equal(isTextEntryField({ tagName: 'BUTTON' }), false)
  assert.equal(isTextEntryField({ tagName: 'DIV', isContentEditable: true }), true)
  assert.equal(isTextEntryField(null), false)
})

test('mobile navigation hides for focused fields or a shrunken viewport', () => {
  assert.equal(
    shouldHideMobileNavigation({
      activeElement: { tagName: 'INPUT', type: 'password' },
      viewportHeight: 800,
      visualViewportHeight: 800,
    }),
    true,
    'kolom PIN fokus: navigasi bawah harus menyingkir',
  )

  assert.equal(
    shouldHideMobileNavigation({
      activeElement: { tagName: 'BUTTON' },
      viewportHeight: 800,
      visualViewportHeight: 800,
    }),
    false,
    'tanpa kolom teks dan tanpa keyboard, navigasi tetap tampil',
  )

  assert.equal(
    shouldHideMobileNavigation({
      activeElement: null,
      viewportHeight: 800,
      visualViewportHeight: 520,
    }),
    true,
    'visual viewport menyusut (keyboard web) juga menyingkirkan navigasi',
  )

  assert.equal(
    shouldHideMobileNavigation({
      activeElement: null,
      viewportHeight: 400,
      visualViewportHeight: 380,
    }),
    false,
    'selisih kecil (bar browser) bukan keyboard',
  )

  assert.equal(
    shouldHideMobileNavigation({
      activeElement: { tagName: 'INPUT', type: 'password' },
      viewportHeight: 900,
      visualViewportHeight: 900,
      isSmallScreen: false,
    }),
    false,
    'fokus di desktop tidak pernah menyembunyikan navigasi responsif',
  )

  assert.equal(
    shouldHideMobileNavigation({
      activeElement: { tagName: 'INPUT', type: 'password' },
      viewportHeight: 800,
      visualViewportHeight: 800,
      keyboardDismissed: true,
    }),
    false,
    'Back menutup keyboard meski kolom masih fokus, navigasi harus muncul kembali',
  )
})

test('keyboard hides the mitra header and bottom navigation to free the viewport', async () => {
  const shell = await read('src/components/MitraShell.tsx')

  assert.match(shell, /useMobileKeyboardOpen|isKeyboardOpen/, 'shell memantau keyboard')
  assert.match(shell, /identity/, 'shell tahu status login mitra')
  assert.match(shell, /isKeyboardOpen/, 'shell menyesuaikan padding ketika keyboard terbuka')
  const nav = await read('src/components/MitraBottomNav.tsx')
  assert.match(nav, /hidden=\{isKeyboardOpen\}/, 'navigasi tidak bertumpuk saat PIN/nomor diketik')
  assert.match(
    shell,
    /<MitraBottomNav\s*\/>/,
    'navigasi Mitra tetap dipasang, perilaku visibilitasnya diatur internal',
  )
})

test('login forms keep secondary actions in one compact wrap row', async () => {
  const [mitraForm, gate] = await Promise.all([
    read('src/components/MitraLoginForm.tsx'),
    read('src/components/AppAuthGate.tsx'),
  ])

  assert.match(mitraForm, /flex-wrap/, 'aksi sekunder mitra tidak menumpuk satu per baris')
  assert.match(mitraForm, /p-5/, 'padding kartu login mitra lebih ringkas di layar kecil')
  assert.doesNotMatch(gate, /WhatsAppLoginForm/, 'gate langsung masuk tanpa form WhatsApp')
  assert.match(gate, /onBypass\('peserta'\)/, 'peserta langsung masuk')
  assert.match(gate, /onBypass\('mitra'\)/, 'mitra langsung ke halaman Mitra')
  assert.match(mitraForm, /Jadi Mitra/, 'ajakan panjang disingkat tanpa hilang fungsinya')
  assert.match(mitraForm, /aria-label="Belum punya akun\? Beli voucher untuk menjadi Mitra"/, 'nama aksi tetap jelas bagi pembaca layar')
  assert.match(mitraForm, /Mode peserta/, 'tautan kembali ke peserta singkat')
})

test('WhatsApp login states use the compact shared form and action layout', async () => {
  const reverse = await read('src/components/WhatsAppLoginForm.tsx')
  const otp = await read('src/components/WhatsAppOtpFallbackForm.tsx')

  assert.match(reverse, /const inputClass = 'auth-input'/, 'nomor WA memakai ukuran input ramah mobile')
  assert.match(reverse, /className="auth-primary-action mt-5"/, 'aksi utama lebih ringkas dan konsisten')
  assert.match(reverse, /flex-wrap[^\n]*>[\s\S]*?Salin kode[\s\S]*?Ganti nomor/, 'opsi menunggu dibungkus dalam baris responsif')
  assert.match(otp, /const inputClass = 'auth-input'/, 'nomor WA dan OTP memakai ukuran input ramah mobile')
  assert.match(otp, /className="auth-primary-action mt-5"/, 'verifikasi OTP punya satu aksi utama konsisten')
  assert.match(otp, /flex-wrap[^\n]*>[\s\S]*?Kirim ulang kode[\s\S]*?Ganti nomor/, 'opsi OTP dibungkus dalam baris responsif')
})

test('welcome screen keeps a scrollable, safe-area aware layout', async () => {
  const welcome = await read('src/components/AppWelcomeScreen.tsx')

  assert.match(welcome, /--app-safe-top/, 'menghormati safe area atas')
  assert.match(welcome, /--app-safe-bottom/, 'menghormati safe area bawah')
})

test('booking requires an email and explains it delivers the ticket', async () => {
  const page = await read('src/pages/BookingPage.tsx')

  assert.doesNotMatch(page, /Alamat Email \(Opsional\)/)
  assert.match(page, /Email dipakai untuk mengirim tiket & QR pendaftaran\./)
  assert.match(page, /label="Alamat Email"[\s\S]{0,240}required/)
})
