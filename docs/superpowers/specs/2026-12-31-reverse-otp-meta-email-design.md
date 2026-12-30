# Reverse OTP Meta + Email Bukti Pendaftaran — Design Spec

**Tanggal:** 2026-12-31
**Status:** Draft untuk review user
**Repo:** `bageur` (replikasi ke `gemma449`, `jejaka500`)

## Tujuan

Login Peserta & Mitra via **Reverse OTP WhatsApp resmi Meta (Cloud API)** yang jalan di
web HP dan desktop, plus pengiriman **bukti pendaftaran (kode + QR) via email**.
Target biaya: **semurah mungkin — idealnya Rp 0 — meski menampung 500.000++ peserta.**

## Prinsip biaya (gratis di skala 500rb+)

| Kanal | Sumber biaya | Keputusan agar gratis |
|---|---|---|
| WhatsApp (login) | Meta menagih pesan **bisnis→pengguna** saja | Pakai pesan **user→bisnis** (Reverse OTP) yang **gratis**. Balasan bisnis opsional, **default OFF** → biaya WhatsApp = Rp 0. |
| Email (bukti+QR) | Provider email per-email | Pakai **SMTP hosting sendiri (cPanel)** → tanpa biaya per-email. Limit kirim diatasi **queue + throttle**. |
| QR | Layanan render berbayar | Render **server-side** (`RegistrationProofQr`, BaconQrCode + zlib) → gratis. |
| Notifikasi | WhatsApp *template* (marketing/utility/auth) | **Tidak pakai template**; bukti+QR lewat email. |

> Jika balasan konfirmasi WhatsApp dinyalakan (`service message`): gratis 1.000/bulan/nomor,
> lalu per-pesan. Default OFF supaya tetap Rp 0; frontend sudah polling & menampilkan sukses.

## Arsitektur

### 1. Login — Reverse OTP Meta (sudah ada, dipoles untuk web)

Alur (user-initiated, jadi gratis):

1. Peserta isi nomor WhatsApp → `WhatsAppReverseOtpService::start()` generate kode 6 huruf
   (alfabet tanpa ambigu), simpan `code_hash` + `poll_token_hash`, kembalikan `wa_url`.
2. Peserta buka `https://wa.me/<business_phone>?text=MASUK%20<kode>` lalu kirim pesan.
3. **Webhook Meta** (`WhatsAppWebhookController::receive`) verifikasi `X-Hub-Signature-256`,
   cocokkan nomor pengirim + kode → set `confirmed_at`.
4. Frontend polling `getWhatsAppReverseLoginStatus` → saat `confirmed`, terbitkan sesi
   (token Sanctum, abilities `peserta` + `mitra`).

**Web HP & desktop:** `wa_url` dibuka di tab baru (web) / `window.location.assign` (native).
Halaman login tetap polling. Fallback "Salin kode" sudah ada. **Polesan kecil:** pastikan
tautan wa.me memakai `target="_blank" rel="noopener"` di web dan polling tidak berhenti saat
tab WhatsApp aktif.

**Config Meta:** `WHATSAPP_META_BUSINESS_PHONE`, `WHATSAPP_META_VERIFY_TOKEN`,
`WHATSAPP_META_APP_SECRET`, `WHATSAPP_META_PHONE_NUMBER_ID`, `WHATSAPP_META_ACCESS_TOKEN`.
Balasan konfirmasi dikendalikan flag baru `WHATSAPP_META_CONFIRM_REPLY_ENABLED` (default `false`).

### 2. Bukti + QR — Email (baru)

- **Field email jadi wajib** di form pendaftaran (`BookingPage`), label dengan note:
  *"Email dipakai untuk mengirim tiket & QR pendaftaran."*
- **Mailable baru** `RegistrationProofMail`: kode pendaftaran, nama, kategori, jenjang,
  + **QR inline** (`RegistrationProofQr::png()` dilampirkan sebagai CID, tampil di body email).
- **Trigger otomatis:** saat pendaftaran sukses (`RegistrationController@store`) →
  dispatch job queue `SendRegistrationProofEmail` (`ShouldQueue`).
- **Tombol "Kirim ulang ke email"** di `ParticipantAccountPage` → endpoint
  `POST /api/registrations/{id}/resend-proof-email` (auth) → dispatch job yang sama.
- **Transport:** SMTP cPanel (`MAIL_MAILER=smtp`). Queue `QUEUE_CONNECTION=database`,
  cron `queue:work` tiap menit. Throttle per-menit agar tidak kena limit SMTP hosting.

## Komponen yang disentuh

**Backend (Laravel):**

- `app/Mail/RegistrationProofMail.php` (baru) + `resources/views/mail/registration-proof.blade.php` (baru).
- `app/Jobs/SendRegistrationProofEmail.php` (baru, `ShouldQueue`).
- `RegistrationController@store`: dispatch job setelah registrasi sukses.
- Endpoint + rute resend bukti email (baru).
- `config/whatsapp.php`: tambah blok `proof_email` (trigger, throttle, from) dan
  `meta.confirm_reply_enabled`.
- Scheduled command cleanup OTP kedaluwarsa/terpakai (baru) agar tabel tetap kecil di 500rb+ login.

**Frontend (React SPA):**

- `BookingPage.tsx`: email wajib + note.
- `ParticipantAccountPage.tsx`: tombol "Kirim ulang ke email".
- `api.ts`: fungsi `resendRegistrationProofEmail`.
- `WhatsAppLoginForm.tsx`: polesan alur web (wa.me tab baru + polling).

## Skala & infrastruktur (500rb+)

- `registrations.email` sudah ada (nullable). Untuk **pendaftaran baru** jadi wajib;
  data lama tidak dipaksa (sesuai aturan "perbaiki kode, data saya rapikan").
- `whatsapp_otp_codes`: index `(channel, phone_number)` sudah ada. Cleanup kode lama
  (> 7 hari, consumed/expired) via scheduled command.
- Webhook Meta: volume pesan masuk 500rb aman (Meta batching). `AfterResponse` tidak boleh
  memblokir respons webhook.
- Email: queue database + cron cPanel. Throttle `WHATSAPP_PROOF_EMAIL_THROTTLE_PER_MINUTE`
  (default **60**) supaya 500rb email mengantre rapi tanpa kena limit SMTP.
- "Email wajib" berlaku di **level aplikasi** (validasi frontend + backend untuk pendaftaran
  baru); kolom `registrations.email` tetap `nullable` agar data lama tidak dipaksa.

## Error handling

- Email gagal → job retry (3x) → masuk `failed_jobs`; tombol resend tetap bisa dipakai manual.
- WhatsApp Meta belum terkonfigurasi → fallback OTP 6 digit teks / bypass tamu (sudah ada).
- Webhook signature invalid → `403` (sudah ada).

## Testing

- **Backend (Pest):** mailable render (QR terlampir), trigger job saat registrasi, endpoint
  resend (auth + kepemilikan), cleanup command, alur confirm Reverse OTP (webhook + polling).
- **Frontend (`node --test`):** validasi email wajib + note, tombol resend ada, fungsi api resend.
- Jalankan `php artisan test --compact` + `pnpm test` + `tsc` + `eslint` + `vite build`
  di ketiga repo sebelum push.

## Rollout

- Env baru: `MAIL_MAILER=smtp`, `MAIL_HOST/PORT/USERNAME/PASSWORD` (cPanel), `MAIL_FROM_ADDRESS`,
  `WHATSAPP_META_CONFIRM_REPLY_ENABLED`, `WHATSAPP_PROOF_EMAIL_THROTTLE_PER_MINUTE`.
- Meta: pastikan webhook terdaftar + verify token cocok.
- Cron cPanel: `* * * * * php /path/artisan queue:work --stop-when-empty`.
- Replikasi ke `gemma449` & `jejaka500`, push, cek CircleCI.

## Di luar cakupan

- Notifikasi WhatsApp lama (RegistrationSuccess/PaymentSuccess via Green API) tidak diubah.
- Perubahan struktur tabel besar / migrasi data lama.