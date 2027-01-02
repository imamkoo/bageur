import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  canTakeRegistrationTicket,
  registrationQrUrl,
  splitRegistrationCode,
  ticketDownloadFilename,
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

test('downloaded ticket filename and code wrapping include the registration code', () => {
  assert.deepEqual(
    splitRegistrationCode('BAGEUR-3273020-REGULER-UMUM-MUSHAF4-001-MASJID-0KB4'),
    ['BAGEUR-3273020-REGULER-UMUM', 'MUSHAF4-001-MASJID-0KB4'],
  )
  assert.deepEqual(splitRegistrationCode('KODE-PANJANG-SEKALI'), ['KODE-PANJANG-SEKALI'])
  assert.equal(
    ticketDownloadFilename('BAGEUR-3273020-REGULER-UMUM-MUSHAF4-001-MASJID-0KB4'),
    'tiket-BAGEUR-3273020-REGULER-UMUM-MUSHAF4-001-MASJID-0KB4.png',
  )
})

test('ticket image builder draws QR, code, and brand into a downloadable PNG', async () => {
  const source = await read('src/lib/registrationTicketImage.ts')

  assert.match(source, /document\.createElement\('canvas'\)/)
  assert.match(source, /toBlob/)
  assert.match(source, /Kode Pendaftaran/i)
  assert.match(source, /splitRegistrationCode/)
  assert.match(source, /fillText/)
  assert.match(source, /brandName/)
  assert.match(source, /brandColor/)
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
  assert.match(source, /Unduh Tiket/)
  assert.match(source, /QR dan kode pendaftaran/)
  assert.match(source, /buildRegistrationTicketPng/)
  assert.match(source, /Lihat Detail Pendaftaran/)
  assert.match(source, /onClick=\{onClose\}/)
  assert.match(source, /Salin Kode/)
  assert.match(source, /Tersalin/)
})

test('booking finished page offers Ambil Tiket after payment succeeds', async () => {
  const source = await read('src/pages/BookingFinishedPage.tsx')

  assert.match(source, /RegistrationTicketModal/)
  assert.match(source, /getRegistrationQrUrl/)
  assert.match(source, /canTakeRegistrationTicket/)
  assert.match(source, /Ambil Tiket/)
  assert.match(source, /Tiket siap diambil/)
  assert.match(source, /status === 'success'/)
})

test('booking details success card offers Ambil Tiket through the status modal', async () => {
  const source = await read('src/pages/BookingDetailsPage.tsx')

  assert.match(source, /RegistrationTicketModal/)
  assert.match(source, /getRegistrationQrUrl/)
  assert.match(source, /canTakeRegistrationTicket/)
  assert.match(source, /Ambil Tiket/)
  assert.match(source, /onTakeTicket/)
  assert.match(source, /status\.registration_code/)
})
