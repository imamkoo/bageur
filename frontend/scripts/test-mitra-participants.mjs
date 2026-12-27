import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

const [api, page, app, nav, shell] = await Promise.all([
  read('src/lib/api.ts'),
  read('src/pages/MitraParticipantsPage.tsx'),
  read('src/App.tsx'),
  read('src/components/MitraBottomNav.tsx'),
  read('src/lib/mitraShell.mjs'),
])

test('api exposes participants for the logged in mitra', () => {
  assert.match(api, /export type MitraParticipant = \{/)
  assert.match(api, /registration_code/)
  assert.match(api, /voucher_code/)
  assert.match(api, /voucher_type/)
  assert.match(api, /export async function getMitraParticipants\(\): Promise<MitraParticipant\[\]>/)
  assert.match(api, /apiRequest<MitraParticipant\[\]>\('\/mitra\/participants'\)/)
})

test('participants page lists cards with voucher details and search', () => {
  assert.match(page, /getMitraParticipants\(\)/)
  assert.match(page, /Cari nama, kode pendaftaran, atau kode voucher/)
  assert.match(page, /participant\.name/)
  assert.match(page, /participant\.registration_code/)
  assert.match(page, /participant\.voucher_code/)
  assert.match(page, /participant\.voucher_type/)
  assert.match(page, /participant\.payment_status/)
  assert.match(page, /participant\.education_level/)
  assert.match(page, /Muat ulang/)
  assert.match(page, /MitraLoginForm/)
})

test('participants route is reachable from the mitra navigation', () => {
  assert.match(app, /pages\/MitraParticipantsPage/)
  assert.match(app, /<Route path="peserta" element=\{<MitraParticipantsPage \/>\} \/>/)
  assert.match(nav, /tab\.to === '\/mitra\/peserta'/)
  assert.match(shell, /'\/mitra\/peserta'/)
})
