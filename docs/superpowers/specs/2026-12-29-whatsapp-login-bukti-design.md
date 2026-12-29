# Design Document: Login WhatsApp (OTP) dan Bukti Pendaftaran Ber-QR

Tanggal: 29 Desember 2026
Aplikasi: bageur, gemma449, jejaka500
Status: Draft untuk review

---

## 1. Latar Belakang dan Tujuan

Saat ini peserta tidak punya login dan hanya bisa mengecek status lewat kode pendaftaran. Mitra masuk dengan nomor HP + PIN. Pengiriman WhatsApp sudah berjalan lewat Green API untuk notifikasi pendaftaran dan pembayaran sukses, tetapi belum mengirim bukti pendaftaran ber-QR. Scan QR baru ada untuk voucher di aplikasi Mitra.

Tujuan tahap 1:

- Pengguna (peserta dan Mitra) bisa masuk dengan nomor WhatsApp dan kode OTP 6 digit yang dikirim ke WhatsApp.
- Satu nomor WhatsApp mewakili satu akun; akun dibuat otomatis bila belum ada.
- Setelah pembayaran sukses, peserta menerima bukti pendaftaran berisi data penting dan QR sederhana lewat WhatsApp.
- Peserta yang sudah login bisa melihat pendaftaran miliknya, status pembayaran, bukti/QR, dan melanjutkan pembayaran yang masih pending.
- Mitra tetap bisa masuk dengan PIN sebagai cadangan.

Tahap 2 (di luar spek ini): tiket acara penuh dan scan QR check-in kehadiran oleh panitia.

---

## 2. Persyaratan Fungsional

| ID | Persyaratan | Prioritas |
|----|-------------|-----------|
| F1 | Pengguna bisa meminta OTP 6 digit ke nomor WhatsApp-nya | Wajib |
| F2 | OTP berlaku 5 menit, maksimal 5 percobaan, sekali pakai | Wajib |
| F3 | Permintaan OTP dibatasi per nomor dan per IP; kirim ulang punya jeda 60 detik | Wajib |
| F4 | Verifikasi OTP yang benar menerbitkan token sesi; nomor baru otomatis dibuatkan akun | Wajib |
| F5 | Mitra lama dengan nomor yang sama langsung tersambung ke akun Mitra dan mendapat akses Mitra | Wajib |
| F6 | Login PIN Mitra yang sekarang tetap berfungsi | Wajib |
| F7 | Akun admin tidak pernah mendapat hak admin lewat login OTP | Wajib |
| F8 | Peserta melihat daftar pendaftaran milik nomor WhatsApp-nya: kode, nama peserta, jenjang, batch, status pembayaran, jadwal | Wajib |
| F9 | Peserta bisa melanjutkan pembayaran pendaftaran yang masih pending dari halaman akun | Wajib |
| F10 | Setelah pembayaran sukses, WhatsApp mengirim bukti pendaftaran: kode, nama, jenjang, batch, halaman, jadwal/lokasi, dan gambar QR | Wajib |
| F11 | QR berisi payload bertanda tangan HMAC `BAGEUR:<kode>:<tanda tangan>` | Wajib |
| F12 | Bila pengiriman gambar QR gagal, bukti tetap terkirim sebagai pesan teks berisi kode | Wajib |
| F13 | Logout mencabut token dan mengembalikan aplikasi ke mode peserta | Wajib |
| F14 | Respons permintaan OTP tidak membocorkan apakah nomor terdaftar atau belum | Wajib |

---

## 3. Persyaratan Non-Fungsional

- Semua perubahan perilaku diuji dengan Pest (backend) dan tes frontend yang ada.
- Tidak ada kode OTP yang ditulis ke log produksi.
- Pengirim WhatsApp dapat diganti dari Green API ke WhatsApp Cloud API tanpa mengubah alur OTP maupun notifikasi.
- Perubahan harus bisa direplikasi ke `bageur`, `gemma449`, `jejaka500` (jejaka500 memakai versi frontend lebih lama, perubahan ditempel manual).
- Tidak ada migrasi/perapian data pendaftaran lama; pencocokan memakai nomor WhatsApp ternormalisasi.

---

## 4. Keputusan Desain

1. **Akun terpadu di tabel `users`.** Satu baris per nomor WhatsApp ternormalisasi format `62…` memakai `IndonesianPhone::normalizeWhatsAppTarget`.
   - Nomor yang sudah ada sebagai Mitra (`role = mitra`) dipakai apa adanya.
   - Nomor baru dibuat dengan `role = buyer` (peran peserta yang sudah ada).
   - Akun admin tidak dijadikan jalur OTP; token OTP hanya diberi ability `peserta` dan `mitra` (bila user mitra), tidak pernah ability admin.
2. **Pendaftaran dicocokkan lewat nomor WA ternormalisasi**, bukan relasi baru, sehingga pendaftaran lama otomatis muncul tanpa migrasi data.
3. **OTP disimpan di tabel `whatsapp_otp_codes`** (hash kode, kedaluwarsa, jumlah percobaan, waktu pakai), bukan cache, agar tahan restart dan bisa diaudit.
4. **Adapter pengirim WhatsApp.** Interface `WhatsAppSender` dengan implementasi `GreenApiSender` yang membungkus `GreenApiClient`. Binding di service provider, driver dipilih lewat config.
5. **QR bertanda tangan HMAC** memakai secret aplikasi (`APP_KEY` turunan atau env khusus), sehingga kode pendaftaran tidak bisa dikarang. QR tahap 1 adalah bukti verifikasi; QR tiket acara penuh menyusul di tahap 2.
6. **Satu jenis token sesi** untuk peserta dan Mitra (Sanctum, 90 hari). Endpoint Mitra yang ada tetap menerima token ini selama user-nya mitra.

---

## 5. Arsitektur

### 5.1 Backend

Komponen baru:

- `App\Services\WhatsApp\WhatsAppSender` (interface: `sendText`, `sendImage`)
- `App\Services\WhatsApp\GreenApiSender` (implementasi, membungkus `GreenApiClient`; `GreenApiClient` ditambah `sendImage`)
- `App\Services\Auth\WhatsAppOtpService` (buat kode, hash, verifikasi, batas percobaan)
- `App\Http\Controllers\Api\WhatsAppAuthController` (`requestOtp`, `verifyOtp`, `logout`)
- `App\Http\Controllers\Api\ParticipantController` (`registrations`)
- `App\Services\Registration\RegistrationProofQr` (payload HMAC + generator gambar QR)
- `App\Models\WhatsAppOtpCode`

Notifier yang diubah:

- `PaymentSuccessWhatsAppNotifier` + `PaymentSuccessMessageBuilder` menjadi pengirim bukti pendaftaran ber-QR.
- `RegistrationSuccessWhatsAppNotifier` (menunggu pembayaran) tidak berubah.

### 5.2 Data

Tabel `whatsapp_otp_codes`:

| Kolom | Keterangan |
|-------|------------|
| `id` | primary key |
| `phone_number` | nomor ternormalisasi `62…` |
| `code_hash` | hash kode OTP |
| `attempts` | jumlah percobaan (default 0) |
| `expires_at` | 5 menit setelah dibuat |
| `consumed_at` | terisi saat berhasil dipakai |
| `created_at`, `updated_at` | timestamp |

Index pada `phone_number`, `expires_at`.

### 5.3 API

| Method | Path | Keterangan |
|--------|------|------------|
| POST | `/api/auth/whatsapp/request-otp` | Body `{phone}`. Selalu balas 200 dengan pesan netral. Throttle per nomor + IP. |
| POST | `/api/auth/whatsapp/verify-otp` | Body `{phone, code}`. Sukses: token + `{name, phone_number, is_mitra}`. Gagal: 422 pesan umum. |
| POST | `/api/auth/logout` | Bearer token. Cabut token aktif. |
| GET | `/api/participant/registrations` | Bearer token. Daftar pendaftaran milik nomor user: `registration_code`, `name`, `education_level`, `batch`, `district`, `payment_status`, `page_number`, `schedule` (bila ada), `qr_image` (data URL PNG, hanya bila lunas), maksimal 100 baris. |

Endpoint Mitra yang ada (`/api/mitra/me`, `/api/mitra/my-vouchers`, `/api/mitra/participants`, dll.) tetap berlaku untuk token OTP milik user mitra.

### 5.4 Alur OTP

1. `request-otp`: normalisasi nomor → validasi format → cek cooldown 60 detik → buat kode 6 digit acak → simpan hash + kedaluwarsa 5 menit → kirim lewat `WhatsAppSender::sendText`.
2. `verify-otp`: normalisasi nomor → ambil OTP aktif terbaru → tolak bila kedaluwarsa/terpakai/percobaan ≥ 5 → cocokkan hash → tandai terpakai → cari/buat `users` → terbitkan Sanctum token abilities `['peserta']` + `['mitra']` bila mitra.
3. `logout`: hapus token aktif. Frontend mengembalikan peran ke peserta.

### 5.5 Bukti Pendaftaran

- Dipicu saat pembayaran sukses (jalur yang sama dengan `PaymentSuccessWhatsAppNotifier` sekarang).
- Isi pesan: kode pendaftaran, nama, jenjang, kategori/edisi, kecamatan, batch, halaman, jadwal/lokasi bila tersedia, dan kalimat bahwa QR adalah bukti pendaftaran.
- QR: payload `BAGEUR:<kode>:<HMAC-SHA256(kode, secret)>` (heksadesimal huruf besar agar seluruh payload memakai mode alfanumerik QR), dibuat sebagai PNG di server dengan `bacon/bacon-qr-code` + encoder PNG zlib PHP (tanpa ekstensi GD/Imagick/iconv) lalu dikirim lewat `sendImage` dengan caption pesan. Bila `sendImage` gagal, kirim `sendText` tanpa gambar. Generator yang sama dipakai untuk `qr_image` di API pendaftaran peserta.
- Penanda `whatsapp_payment_notified_at` tetap dipakai agar tidak kirim ganda.

---

## 6. Frontend

- **Layar masuk WhatsApp** (komponen bersama): input nomor → tombol kirim kode → input 6 digit → verifikasi. Menampilkan status kirim ulang dengan jeda 60 detik dan pesan galat umum.
- **Halaman Mitra**: cara masuk utama memakai WhatsApp OTP; tautan "Masuk dengan PIN" tetap ada untuk cadangan. Setelah sukses, sesi Mitra tersimpan seperti sekarang.
- **Halaman Akun Peserta**: daftar pendaftaran milik nomor WA (kode, nama peserta, jenjang, batch, status pembayaran, jadwal), tombol "Lanjutkan pembayaran" untuk status pending, dan gambar QR dari `qr_image` untuk yang sudah lunas (tanpa dependency QR baru di frontend).
- **Routing sesi**: setelah OTP sukses, user mitra diarahkan ke beranda Mitra; peserta ke halaman akun/beranda. Logout kembali ke mode peserta.
- Pilihan peran di layar sambutan tetap ada; login WhatsApp bisa dibuka dari sana dan dari halaman Mitra.

---

## 7. Keamanan

- Kode OTP 6 digit acak kriptografis, disimpan sebagai hash.
- Batas percobaan 5 kali per kode; batas permintaan per nomor dan IP; cooldown kirim ulang 60 detik.
- Respons `request-otp` selalu sama untuk nomor terdaftar maupun tidak.
- Token OTP tidak pernah membawa ability admin; panel Filament tetap memakai login email/password.
- Secret HMAC QR tidak boleh dikirim ke klien; verifikasi payload hanya di server.
- Kode OTP tidak ditulis ke log produksi; di environment test pengiriman memakai fake.

---

## 8. Pengujian

Backend (Pest):
- OTP benar, salah, kedaluwarsa, terpakai, dan melebihi 5 percobaan.
- Throttle/cooldown kirim ulang.
- Verifikasi membuat user baru (`buyer`), menyambungkan Mitra lama, dan tidak memberi ability admin.
- PIN Mitra lama tetap berhasil login.
- `WhatsAppSender` dipanggil untuk OTP; fake dipakai di tes.
- Bukti pendaftaran berisi kode + QR; fallback teks bila kirim gambar gagal; tidak kirim ganda.
- Endpoint pendaftaran peserta hanya mengembalikan milik nomor yang login.

Frontend:
- Tes unit helper sesi/OTP, tes komponen teks kunci.
- `tsc`, `eslint`, `vite build` bersih.

---

## 9. Rollout dan Kompatibilitas

- Config baru: secret HMAC QR (`WHATSAPP_PROOF_QR_SECRET`, default turunan `APP_KEY`), jadwal/lokasi acara opsional (`EVENT_SCHEDULE`, `EVENT_LOCATION`).
- Tidak ada perubahan wajib pada `.env` selain bila ingin memakai secret terpisah.
- Replikasi ke `gemma449` dan `jejaka500`; di jejaka500 perubahan frontend ditempel manual karena basis kode lebih lama.
- Bila `WHATSAPP_NOTIFICATIONS_ENABLED` mati, OTP tidak terkirim dan endpoint tetap membalas pesan netral (sama seperti perilaku notifikasi sekarang).

---

## 10. Di Luar Ruang Lingkup Tahap 1

- Tiket acara penuh (jenis tiket, kuota, desain tiket).
- Scan QR check-in kehadiran oleh panitia dan dasbor kehadiran.
- Katalog acara multi-penyelenggara.
- Pindah ke WhatsApp Cloud API resmi (cukup siap lewat adapter).
