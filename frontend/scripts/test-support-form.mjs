import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  SUPPORT_CATEGORY_OPTIONS,
  buildSupportPayload,
  initialSupportFormValues,
  validateSupportForm,
} from '../src/lib/support-form.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const app = await read('src/App.tsx')
const api = await read('src/lib/api.ts')
const navbar = await read('src/components/AppNavbar.tsx')
const mobileNav = await read('src/components/MobileAppNavigation.tsx')
const home = await read('src/pages/HomePage.tsx')
const legal = await read('src/pages/LegalPages.tsx')
const supportPage = await read('src/pages/SupportPage.tsx')

test('support page is reachable at /support', () => {
  assert.match(app, /path="\/support"\s+element=\{<SupportPage\s*\/>\}/)
  assert.match(app, /lazy\(\(\) =>\s*import\('.\/pages\/SupportPage'\)/)
})

test('support page renders the standard complaint form', () => {
  assert.match(supportPage, /Kategori Masalah/)
  assert.match(supportPage, /Nama Pelapor/)
  assert.match(supportPage, /Email/)
  assert.match(supportPage, /Kode Pendaftaran/)
  assert.match(supportPage, /Pesan/)
  assert.match(supportPage, /support@followtheline\.id/)
  assert.match(supportPage, /bg-cream/)
  assert.match(supportPage, /rounded-3xl/)
  assert.match(supportPage, /required/)
  assert.match(supportPage, /Pengaduan Anda sudah kami terima/)
  assert.match(supportPage, /Bantuan & Pengaduan/)
})

test('support page submits through the backend complaint endpoint', () => {
  assert.match(api, /export async function createSupportComplaint/)
  assert.match(api, /'\/support-complaints'/)
  assert.match(supportPage, /createSupportComplaint/)
  assert.match(supportPage, /aria-live="polite"/)
})

test('every former WhatsApp help entry now points at the support page', () => {
  for (const source of [app, navbar, mobileNav, home, legal, supportPage]) {
    assert.doesNotMatch(source, /api\.whatsapp\.com/)
    assert.doesNotMatch(source, /6287756877484/)
  }

  assert.match(navbar, /to="\/support"/)
  assert.match(navbar, /Bantuan/)
  assert.match(mobileNav, /to="\/support"/)
  assert.match(mobileNav, /Bantuan/)
  assert.match(home, /to="\/support"/)
  assert.match(home, /Hubungi Kami/)
  assert.match(legal, /to="\/support"/)
  assert.doesNotMatch(legal, /Hubungi Layanan Bantuan \(WhatsApp\)/)
})

test('support form validation rejects empty and malformed input', () => {
  const errors = validateSupportForm(initialSupportFormValues())

  assert.equal(errors.name, 'Nama pelapor wajib diisi.')
  assert.equal(errors.email, 'Email wajib diisi.')
  assert.equal(errors.category, 'Pilih kategori masalah.')
  assert.equal(errors.message, 'Pesan wajib diisi.')

  const malformed = validateSupportForm({
    ...initialSupportFormValues(),
    name: 'Budi',
    email: 'bukan-email',
    category: 'payment',
    message: 'Pembayaran belum masuk.',
  })

  assert.equal(malformed.email, 'Format email belum benar.')
  assert.equal(malformed.name, undefined)
  assert.equal(malformed.message, undefined)
})

test('support form validation enforces field limits', () => {
  const errors = validateSupportForm({
    name: 'A'.repeat(101),
    email: `${'B'.repeat(250)}@example.com`,
    category: 'other',
    registration_code: 'C'.repeat(61),
    message: 'D'.repeat(2001),
  })

  assert.equal(errors.name, 'Nama pelapor maksimal 100 karakter.')
  assert.equal(errors.email, 'Email maksimal 255 karakter.')
  assert.equal(errors.registration_code, 'Kode pendaftaran maksimal 60 karakter.')
  assert.equal(errors.message, 'Pesan maksimal 2000 karakter.')
})

test('support form accepts a complete complaint and an optional registration code', () => {
  assert.deepEqual(
    validateSupportForm({
      name: 'Budi Santoso',
      email: 'budi@example.com',
      category: 'payment',
      registration_code: 'J500-AB123',
      message: 'Pembayaran sudah terkirim tetapi status masih pending.',
    }),
    {},
  )

  assert.deepEqual(
    validateSupportForm({
      name: 'Siti Aminah',
      email: 'siti@example.com',
      category: 'registration',
      registration_code: '',
      message: 'Saya tidak menemukan kode pendaftaran saya.',
    }),
    {},
  )
})

test('support payload trims input and omits an empty registration code', () => {
  assert.deepEqual(
    buildSupportPayload({
      name: '  Budi Santoso ',
      email: ' budi@example.com ',
      category: 'payment',
      registration_code: '  ',
      message: '  Sudah bayar.  ',
    }),
    {
      name: 'Budi Santoso',
      email: 'budi@example.com',
      category: 'payment',
      message: 'Sudah bayar.',
    },
  )
})

test('support categories cover registration, payment, data, and other', () => {
  assert.deepEqual(
    SUPPORT_CATEGORY_OPTIONS.map((option) => option.value),
    ['registration', 'payment', 'data', 'other'],
  )
  for (const option of SUPPORT_CATEGORY_OPTIONS) {
    assert.ok(option.label.length > 0)
  }
})
