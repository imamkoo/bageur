import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import {
  isCompleteOtp,
  normalizeOtpCode,
  OTP_RESEND_COOLDOWN_SECONDS,
  resendCooldownRemaining,
} from '../src/lib/whatsappAuth.mjs'

const root = new URL('../', import.meta.url)
const read = (path) => readFile(new URL(path, root), 'utf8')

test('OTP input is normalized to six digits', () => {
  assert.equal(normalizeOtpCode('12 34-56'), '123456')
  assert.equal(normalizeOtpCode('123456789'), '123456')
  assert.equal(normalizeOtpCode('abc'), '')
  assert.equal(isCompleteOtp('123456'), true)
  assert.equal(isCompleteOtp('12345'), false)
  assert.equal(isCompleteOtp('abcdef'), false)
})

test('resend cooldown counts down from 60 seconds', () => {
  const sentAt = 1_000_000
  assert.equal(OTP_RESEND_COOLDOWN_SECONDS, 60)
  assert.equal(resendCooldownRemaining(sentAt, sentAt), 60)
  assert.equal(resendCooldownRemaining(sentAt, sentAt + 25_000), 35)
  assert.equal(resendCooldownRemaining(sentAt, sentAt + 60_000), 0)
  assert.equal(resendCooldownRemaining(sentAt, sentAt + 120_000), 0)
})

test('WhatsApp login form uses reverse OTP without typing a code', async () => {
  const source = await read('src/components/WhatsAppLoginForm.tsx')

  assert.match(source, /startWhatsAppReverseLogin/)
  assert.match(source, /getWhatsAppReverseLoginStatus/)
  assert.match(source, /saveMitraToken\(/)
  assert.match(source, /saveAuthUser\(/)
  assert.match(source, /saveAudience\(/)
  assert.match(source, /Buka WhatsApp/)
  assert.match(source, /waUrl/)
  assert.match(source, /POLL_INTERVAL_MS/)
  assert.match(source, /Kirim ulang kode/)
  assert.match(source, /Capacitor\.isNativePlatform\(\)/)
  assert.match(source, /shouldShowLoginQr/)
  assert.match(source, /qr_data_url/)
  assert.match(source, /QR login WhatsApp/)
  assert.match(source, /appStateChange/)
  assert.match(source, /visibilitychange/)
  assert.match(source, /WhatsAppOtpFallbackForm/)
  assert.match(source, /Pakai kode OTP/)
  assert.doesNotMatch(source, /Kode OTP/)
  assert.doesNotMatch(source, /inputMode="numeric"/)
})

test('OTP fallback form remains available as a backup login method', async () => {
  const source = await read('src/components/WhatsAppOtpFallbackForm.tsx')

  assert.match(source, /requestWhatsAppOtp/)
  assert.match(source, /verifyWhatsAppOtp/)
  assert.match(source, /Kode OTP/)
  assert.match(source, /Kirim ulang kode/)
  assert.match(source, /onUseReverse/)
})

test('participant account page is a profile with local registrations and optional WhatsApp connect', async () => {
  const source = await read('src/pages/ParticipantAccountPage.tsx')
  const api = await read('src/lib/api.ts')

  assert.match(source, /getParticipantRegistrations/)
  assert.match(source, /getLocalRegistrations/)
  assert.match(source, /getWhatsAppLoginStatus/)
  assert.doesNotMatch(source, /BookingDetailsPage/, 'akun peserta bukan duplikat halaman cek kode')
  assert.match(source, /Sambungkan WhatsApp/)
  assert.match(source, /<WhatsAppLoginForm/, 'login WhatsApp opsional lewat tombol sambungkan')
  assert.match(source, /disabled=\{!whatsappConfigured\}/, 'tombol sambung nonaktif selama WhatsApp belum siap')
  assert.match(source, /<MobileAppNavigation \/>/, 'akun peserta punya navigasi bawah di APK')
  // QR besar tidak lagi dirender inline di kartu; akses QR lewat modal tiket.
  assert.doesNotMatch(source, /registration\.qr_image/, 'QR besar dihapus dari kartu /akun')
  assert.match(source, /setTicket\(\{ name: registration\.name, code \}\)/, 'Ambil Tiket membuka modal tiket ber-QR')
  assert.match(source, /RegistrationTicketModal/, 'modal tiket tersedia di halaman akun')
  assert.match(source, /Lanjutkan pembayaran/)
  assert.match(source, /\/booking\/details\?code=/)
  assert.match(source, /educationLevelLabel/)
  assert.match(source, /logoutWhatsAppSession/)
  assert.match(api, /export function getLocalRegistrations/)
  assert.match(api, /export function saveLocalRegistration/)
  assert.match(api, /saveLocalRegistration\(registration\)/, 'setiap pendaftaran tersimpan ikut masuk profil perangkat')
})

test('app exposes /akun route and the auth gate no longer asks for WhatsApp login', async () => {
  const [app, welcome, navbar, gate] = await Promise.all([
    read('src/App.tsx'),
    read('src/components/AppWelcomeScreen.tsx'),
    read('src/components/AppNavbar.tsx'),
    read('src/components/AppAuthGate.tsx'),
  ])

  assert.match(app, /path="\/akun"/)
  assert.match(app, /ParticipantAccountPage/)
  assert.match(app, /AppAuthGate/)
  assert.doesNotMatch(welcome, /Masuk dengan WhatsApp/)
  assert.match(navbar, /to: '\/akun', label: 'Akun'/)
  assert.doesNotMatch(gate, /WhatsAppLoginForm/)
})

test('mitra login uses PIN directly without WhatsApp login', async () => {
  const source = await read('src/components/MitraLoginForm.tsx')

  assert.doesNotMatch(source, /WhatsAppLoginForm/, 'mitra tidak diminta login WhatsApp')
  assert.match(source, /Masuk dengan PIN/)
  assert.match(source, /mitraLogin|login\(/)
})

test('api client exposes WhatsApp reverse OTP and participant endpoints', async () => {
  const source = await read('src/lib/api.ts')

  assert.match(source, /\/auth\/whatsapp\/reverse\/start/)
  assert.match(source, /\/auth\/whatsapp\/reverse\/status/)
  assert.match(source, /\/auth\/whatsapp\/request-otp/)
  assert.match(source, /\/auth\/whatsapp\/verify-otp/)
  assert.match(source, /\/auth\/logout/)
  assert.match(source, /\/participant\/registrations/)
})

test('account page can resend the proof email', async () => {
  const page = await read('src/pages/ParticipantAccountPage.tsx')
  const api = await read('src/lib/api.ts')

  assert.match(api, /export async function resendRegistrationProofEmail/)
  assert.match(page, /Kirim ulang ke email/)
  assert.match(page, /resendRegistrationProofEmail/)
})
