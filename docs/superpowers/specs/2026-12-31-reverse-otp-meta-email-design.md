# Reverse OTP Meta + Email Bukti Pendaftaran — Design Spec

**Tanggal:** 2026-12-31 (revisi 2)
**Status:** Draft untuk review user
**Repo:** `bageur` (replikasi ke `gemma449`, `jejaka500`)

## Tujuan

Login Peserta & Mitra via **Reverse OTP WhatsApp resmi Meta (Cloud API)**, di semua
perangkat (APK Android, PWA HP, Web/PWA PC, APK tablet), plus **bukti pendaftaran
(kode + QR) via email**. Login **sekali**, sesi awet, dan peserta langsung melihat
pesanannya. Target biaya **Rp 0** meski menampung **500.000++ peserta**.

## Alur inti (satu bahasa untuk semua perangkat)

1. Aplikasi menampilkan **tautan `wa.me` ke nomor WhatsApp Business resmi** (token
   sudah terisi) dan/atau **QR** berisi tautan yang sama.
2. Peserta membuka WhatsApp (ketuk tautan / pindai QR) dan **mengirim token**
   (pesan `MASUK <token>`).
3. **Webhook WhatsApp Business Platform Meta** menerima pesan masuk.
4. Backend **memverifikasi nomor pengirim + token** (hash cocok, belum kedaluwarsa,
   belum terpakai).
5. Peserta **login otomatis** (aplikasi polling mendeteksi verifikasi) dan langsung
   **melihat pesanan/pendaftarannya**.

## Prinsip biaya (gratis di skala 500rb+)

| Kanal | Sumber biaya | Keputusan agar gratis |
|---|---|---|
| WhatsApp (login) | Meta menagih pesan **bisnis→pengguna** saja | Pakai pesan **user→bisnis** (Reverse OTP) yang **gratis**. Balasan bisnis opsional, **default OFF** → biaya WhatsApp Rp 0. |
| Email (bukti+QR) | Provider email per-email | **SMTP hosting sendiri (cPanel)** → tanpa biaya per-email. Limit kirim diatasi **queue + throttle**. |
| QR | Layanan render berbayar | Render **server-side** (`QrPng`, BaconQrCode + zlib) → gratis, tanpa dependency baru. |
| Notifikasi | WhatsApp *template* (marketing/utility/auth) | **Tidak pakai template**; bukti+QR lewat email. |

> Balasan konfirmasi WhatsApp (`service message`) bila dinyalakan: gratis
> 1.000/bulan/nomor lalu per-pesan. Default OFF agar tetap Rp 0.

## Skenario perangkat

| # | Perangkat | Cara masuk | Kembali ke aplikasi | QR? |
|---|---|---|---|---|
| 1 | **APK Android** (HP yang sama dengan WhatsApp) | Ketuk "Login dengan WhatsApp" → APK membuka WhatsApp dengan token terisi → ketuk **Kirim** | **Manual** (Back / pindah aplikasi). Saat APK aktif kembali, ia langsung memeriksa status → login otomatis | Tidak perlu |
| 2 | **PWA di HP** | Seperti web mobile: ketuk login → WhatsApp terbuka → kirim token | Manual kembali ke PWA; PWA mendeteksi `visibilitychange` → login otomatis | Tidak perlu |
| 3 | **Web/PWA di PC** | PC menampilkan **QR** berisi tautan `wa.me` + token | Pindai QR dengan kamera HP → WhatsApp di HP terbuka → kirim → **browser PC** yang menunggu langsung login | **Ya** |
| 4 | **APK di tablet tanpa WhatsApp** | Seperti PC: APK menampilkan **QR** | Pindai dengan HP yang punya WhatsApp → kirim → APK menunggu lalu login | **Ya** |

Catatan penting: WhatsApp **tidak bisa** otomatis mengembalikan peserta ke APK/PWA.
Karena itu aplikasi **mendeteksi saat pengguna kembali** lalu memeriksa status
seketika (`@capacitor/app` `appStateChange` di APK; `visibilitychange` di web) —
peserta tidak perlu menekan tombol "Cek status" lagi. QR di PC/tablet **hanya jalan
pintas** agar HP membuka WhatsApp dengan token yang benar; PC tidak membuka APK.

## QR lintas perangkat

- QR berisi URL yang sama dengan tombol: `https://wa.me/<business_phone>?text=MASUK%20<token>`.
- Render **server-side**: ekstrak helper generik `App\Support\QrPng::render(string $text)`
  dari `RegistrationProofQr` (Bacon + zlib). `start()` mengembalikan `wa_url` **dan**
  `qr_data_url` (PNG data URL).
- Tampilkan QR bila konteksnya **bukan HP**, lewat fungsi murni
  `shouldShowLoginQr({ isNative, platform, screenWidth, pointerCoarse })`:
  - web desktop (pointer fine / lebar ≥ 1024) → QR;
  - APK tablet (lebar ≥ 600dp) → QR (mungkin tanpa WhatsApp);
  - HP (APK/PWA) → tombol saja (QR disembunyikan; tombol tetap ada sebagai fallback).
- Tombol "Buka WhatsApp" tetap tersedia di semua konteks; "Salin token" sebagai fallback.

## Sesi persisten (tidak minta OTP berulang)

- Token Sanctum disimpan di **localStorage** → sesi bertahan lintas restart aplikasi/browser.
- **TTL token 90 hari** (`AUTH_TOKEN_TTL_DAYS`, default 90) dan **sliding renewal**:
  `/auth/me` menandai `should_refresh` bila token berumur > 30 hari
  (`AUTH_TOKEN_REFRESH_AFTER_DAYS`); frontend memanggil `POST /auth/refresh` untuk
  menerbitkan token 90 hari baru dan menghapus yang lama.
  (Standar industri sesi konsumen: 30–90 hari sliding.)
  → Pengguna aktif **tidak pernah** diminta OTP lagi; hanya sesi tak aktif > 90 hari
  (atau token dicabut) yang perlu OTP ulang.
- Saat aplikasi dibuka: cek `/auth/me`. Valid → langsung masuk (tanpa gate).
  401 → bersihkan sesi → gate muncul.
- Login di perangkat baru → token baru; perangkat lama **tetap** login (Sanctum
  multi-token). Tidak ada logout paksa.
- Logout eksplisit menghapus token. Mitra: PIN tetap cadangan, sesi sama-sama persisten.
- Setelah login: **Peserta → `/akun`** (daftar pendaftaran/pesanan + bukti/QR),
  **Mitra → `/mitra`** (dasbor) / `/mitra/akun`.

## Arsitektur

### 1. Login — Reverse OTP Meta (sudah ada, dipoles)

1. Peserta isi nomor WhatsApp → `WhatsAppReverseOtpService::start()` generate token
   6 huruf (alfabet tanpa ambigu), simpan `code_hash` + `poll_token_hash`, kembalikan
   `wa_url` + `qr_data_url`.
2. `WhatsAppWebhookController::receive` verifikasi `X-Hub-Signature-256`, cocokkan
   nomor pengirim + token → set `confirmed_at`.
3. Frontend polling `getWhatsAppReverseLoginStatus` → saat `confirmed`, terbitkan sesi
   (token Sanctum, abilities `peserta` + `mitra`).

**Config Meta:** `WHATSAPP_META_BUSINESS_PHONE`, `_VERIFY_TOKEN`, `_APP_SECRET`,
`_PHONE_NUMBER_ID`, `_ACCESS_TOKEN`, `WHATSAPP_META_CONFIRM_REPLY_ENABLED` (default false).

### 2. Bukti + QR — Email (baru)

- **Field email wajib** di form pendaftaran (`BookingPage`), note:
  *"Email dipakai untuk mengirim tiket & QR pendaftaran."*
- **Mailable** `RegistrationProofMail`: kode pendaftaran, nama, kategori, jenjang,
  + **QR inline** (`RegistrationProofQr::png()` sebagai CID di body email).
- **Trigger otomatis:** `RegistrationController@store` → dispatch job queue
  `SendRegistrationProofEmail` (`ShouldQueue`).
- **Tombol "Kirim ulang ke email"** di `ParticipantAccountPage` → endpoint
  `POST /api/registrations/{id}/resend-proof-email` (auth) → job yang sama.
- **Transport:** SMTP cPanel. Queue database + cron `queue:work` + throttle per menit.

## Komponen yang disentuh

**Backend (Laravel):**

- `app/Support/QrPng.php` (baru; refactor dari `RegistrationProofQr`).
- `WhatsAppReverseOtpService::start()` → tambah `qr_data_url`.
- `WhatsAppOtpService::issueSession()` → TTL dari config (90 hari).
- `GET /auth/me` → tambah `should_refresh`; `POST /auth/refresh` (baru) rotasi token.
- `app/Mail/RegistrationProofMail.php` + `resources/views/mail/registration-proof.blade.php` (baru).
- `app/Jobs/SendRegistrationProofEmail.php` (baru, `ShouldQueue`).
- Endpoint + rute resend bukti email (baru).
- `config/whatsapp.php` → blok `proof_email` + `meta.confirm_reply_enabled`.
- Scheduled cleanup OTP kedaluwarsa/terpakai (baru).

**Frontend (React SPA):**

- `WhatsAppLoginForm.tsx`: tombol + QR device-aware, resume detection, salin token.
- `lib/loginDevice.mjs` (baru): `shouldShowLoginQr(...)`.
- `MitraLoginForm.tsx` / `AppAuthGate.tsx`: redirect pasca-login ke `/akun` atau `/mitra`.
- `BookingPage.tsx`: email wajib + note.
- `ParticipantAccountPage.tsx`: tombol "Kirim ulang ke email".
- `api.ts`: `resendRegistrationProofEmail`, `refreshAuthToken`, tipe `qr_data_url`.

## Skala & infrastruktur (500rb+)

- `registrations.email` tetap `nullable` di DB; wajib di **level aplikasi** untuk
  pendaftaran baru (data lama tidak dipaksa).
- `whatsapp_otp_codes`: index `(channel, phone_number)` sudah ada; cleanup > 7 hari.
- Webhook Meta: volume 500rb aman (Meta batching); `AfterResponse` tidak memblokir.
- Email: queue database + cron cPanel; throttle `WHATSAPP_PROOF_EMAIL_THROTTLE_PER_MINUTE`
  (default 60).
- Token Sanctum: banyak token per user (multi-perangkat) tanpa masalah di 500rb user.

## Error handling

- Email gagal → retry 3x → `failed_jobs`; resend manual tetap bisa.
- WhatsApp Meta belum terkonfigurasi → fallback OTP 6 digit teks / bypass tamu (sudah ada).
- Webhook signature invalid → `403` (sudah ada).
- Token kedaluwarsa/dicabut → 401 → gate; sesi dibersihkan.

## Testing

- **Pure (node --test):** `shouldShowLoginQr` per perangkat; `shouldShowAuthGate`; OTP.
- **Backend (Pest):** `start()` mengembalikan `qr_data_url`; `/auth/me` menandai
  `should_refresh`; `POST /auth/refresh` merotasi token; mailable (QR terlampir);
  trigger job registrasi; resend (auth + kepemilikan); cleanup; confirm webhook + polling.
- **Frontend:** email wajib + note; QR tampil di desktop & APK tablet, tidak di HP;
  resume memicu cek status; redirect pasca-login.
- Jalankan `php artisan test --compact` + `pnpm test` + `tsc` + `eslint` + `vite build`
  di ketiga repo sebelum push.

## Rollout

- Env baru: `MAIL_MAILER=smtp`, `MAIL_HOST/PORT/USERNAME/PASSWORD`, `MAIL_FROM_ADDRESS`,
  `WHATSAPP_META_CONFIRM_REPLY_ENABLED`, `WHATSAPP_PROOF_EMAIL_THROTTLE_PER_MINUTE`,
  `AUTH_TOKEN_TTL_DAYS`, `AUTH_TOKEN_REFRESH_AFTER_DAYS`.
- Meta: webhook terdaftar + verify token cocok.
- Cron cPanel: `* * * * * php /path/artisan queue:work --stop-when-empty`.
- Replikasi ke `gemma449` & `jejaka500`, push, cek CircleCI.

## Di luar cakupan

- Notifikasi WhatsApp lama (RegistrationSuccess/PaymentSuccess via Green API) tidak diubah.
- Return-to-app otomatis lewat deep link (butuh interaksi tambahan / balasan bisnis berbayar).
- Migrasi data lama.