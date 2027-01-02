import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  canTakeRegistrationTicket,
  registrationQrUrl,
} from '../src/lib/registrationTicket.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('registration ticket helpers build the public QR URL and gate paid registrations', () => {
  assert.equal(
    registrationQrUrl('https://bageur.followtheline.id/api/', 'BAGEUR-3273020-REGULER-UMUM-MUSHAF4-001-MASJID-0KB4'),
    'https://bageur.followtheline.id/api/registrations/BAGEUR-3273020-REGULER-UMUM-MUSHAF4-001-MASJID-0KB4/qr.png',
  )
  assert.equal(
    registrationQrUrl('https://gemma449.followtheline.id/api', 'KODE/UJI'),
    'https://gemma449.followtheline.id/api/registrations/KODE%2FUJI/qr.png',
  )
  assert.equal(canTakeRegistrationTicket('success', 'BAGEUR-1'), true)
  assert.equal(canTakeRegistrationTicket('pending', 'BAGEUR-1'), false)
  assert.equal(canTakeRegistrationTicket('success', null), false)
  assert.equal(canTakeRegistrationTicket('success', '  '), false)
})

test('participant account offers Ambil Tiket for paid registrations without email', async () => {
  const [page, api] = await Promise.all([
    read('src/pages/ParticipantAccountPage.tsx'),
    read('src/lib/api.ts'),
  ])

  assert.match(page, /RegistrationTicketModal/)
  assert.match(page, /getRegistrationQrUrl/)
  assert.match(page, /canTakeRegistrationTicket/)
  assert.match(page, /Ambil Tiket/)
  assert.match(api, /export function getRegistrationQrUrl/)
})

test('registration ticket modal shows QR, download link, and detail link', async () => {
  const source = await read('src/components/RegistrationTicketModal.tsx')

  assert.match(source, /role="dialog"/)
  assert.match(source, /aria-modal="true"/)
  assert.match(source, /qrUrl/)
  assert.match(source, /detailHref/)
  assert.match(source, /Unduh QR/)
  assert.match(source, /download=/)
  assert.match(source, /Lihat Detail Pendaftaran/)
  assert.match(source, /onClick=\{onClose\}/)
})
