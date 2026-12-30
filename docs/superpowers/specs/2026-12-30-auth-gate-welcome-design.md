# Gate Login Berbasis Sesi di Layar Sambutan

Tanggal: 2026-12-30
Status: disetujui (desain), siap diimplementasikan

## Tujuan

Layar sambutan menjadi pintu masuk yang benar-benar bergantung pada sesi login
WhatsApp, bukan state React. Login wajib untuk pilihan Peserta maupun Mitra,
dengan bypass sementara selama WhatsApp belum dikonfigurasi. Tombol
"Masuk dengan WhatsApp" dihapus dari layar sambutan.

## Keputusan

- Gate hanya di pintu masuk (`/`). Tautan langsung lain (cek kode, detail
  pendaftaran, booking) tetap terbuka seperti sekarang.
- Sumber kebenaran: token sesi tersimpan (`bageur:mitra-token`) + pengguna
  tersimpan (`bageur:auth-user`), divalidasi ke `GET /api/auth/me`.
- `hasEntered` dihapus; gate tampil bila tidak ada sesi dan tidak ada bypass.
- Alur: pilih peran (Peserta/Mitra) -> form WhatsApp di tempat -> sukses ->
  peserta ke `/`, Mitra ke `/mitra`.
- Bypass "Lanjut tanpa WhatsApp (sementara)" hanya tampil bila server
  melaporkan WhatsApp belum dikonfigurasi (`GET /api/auth/whatsapp/status`).
  Penanda tamu disimpan di `sessionStorage` (hilang saat app ditutup) dan
  dibersihkan saat login sukses atau logout.
- `shouldResumeMitra` hanya berlaku bila ada sesi.
- "Cek Kode Pendaftaran" tetap membuka `/booking/details` tanpa login.

## Perbaikan Glitch

Penyebab: rute/home tetap dirender di bawah overlay sambutan, tombol
menavigasi di bawah overlay yang sedang beranimasi keluar, ditambah efek
resume Mitra dan `hasEntered` yang reset saat kembali ke `/`.

Perbaikan: gate dan rute dirender bergantian (XOR), bukan overlay; transisi
hanya di dalam gate; navigasi baru terjadi setelah login selesai.

## Perubahan Teknis

Backend:
- `GET /api/auth/me` (auth:sanctum) -> `{name, phone_number, is_mitra}`.
- `GET /api/auth/whatsapp/status` (publik) -> `{configured: bool}`.
- `WhatsAppReverseOtpService::isConfigured()`.
- Tes Pest untuk kedua endpoint.

Frontend:
- `src/lib/appAuthGate.mjs`: `shouldShowAuthGate`, `canBypassWhatsAppLogin`,
  helper penanda tamu.
- `src/components/AppAuthGate.tsx`: langkah peran -> login, tautan bypass,
  kembali, cek kode.
- `AppWelcomeScreen.tsx`: tanpa tombol WhatsApp.
- `App.tsx`: gate XOR rute, sesi dari storage, validasi `/auth/me`.
- `api.ts`: `getAuthMe`, `getWhatsAppLoginStatus`.
- Tes node untuk logika gate dan komponen.

## Di Luar Cakupan

- Kunci seluruh rute dalam.
- UI admin untuk config WhatsApp.
- Perapian data produksi.
