# Sesi Mitra Persisten + Role Picker (Mobile/APK)

## Tujuan

Mitra tidak perlu memasukkan HP dan PIN lagi setiap kali APK ditutup, dan pengguna
APK/PWA memilih peran (Peserta atau Mitra) sekali di awal. Desktop tidak berubah.

## Lingkup

- Mobile view/APK dan PWA standalone: role picker + sesi persisten.
- Desktop: alur lama tetap.
- Tidak menyimpan PIN di device. Yang disimpan hanya bearer token dan pilihan peran.

## Alur Pengguna

1. Buka pertama kali (belum ada pilihan peran): layar awal menampilkan
   "Daftar sebagai Peserta", "Masuk sebagai Mitra", dan "Cek Kode".
2. Peserta -> beranda seperti sekarang.
3. Mitra -> `/mitra`. Bila token valid, dashboard voucher langsung tampil.
4. Bila token tidak ada/kedaluwarsa -> form login HP + PIN.
5. "Mode peserta" di halaman Mitra menghapus pilihan peran Mitra dan kembali ke beranda.
6. Logout -> token direvoke dari server dan dihapus dari device; form login tampil lagi.

## Autentikasi

- Login Mitra (`POST /api/mitra/login`) tetap memvalidasi HP + PIN, lalu membuat
  Sanctum personal access token (`mitra-app`, ability `mitra`, berlaku 90 hari).
- Response: `data.token`, `data.name`, `data.phone_number`.
- Endpoint baru:
  - `GET /api/mitra/me` (auth:sanctum) -> identitas Mitra.
  - `POST /api/mitra/logout` (auth:sanctum) -> hapus token saat ini.
- `/mitra/my-vouchers` dan `/mitra/bulk-register` menerima `Authorization: Bearer`
  ATAU HP + PIN lama. Jalur lama dipertahankan agar APK yang sudah beredar tidak rusak,
  dan dapat dihapus setelah adopsi APK baru.
- Token tidak dirotasi otomatis pada fase ini; setelah 90 hari Mitra login sekali lagi.

## Penyimpanan di Device

- `localStorage` WebView Capacitor: `bageur:mitra-token` dan `bageur:audience`
  (`mitra` | `peserta`).
- Tanpa dependency baru. Secure storage (Keystore) dapat menjadi fase lanjutan.
- Nilai korup/tidak dikenal diabaikan (dianggap belum ada).

## Keputusan

- Role picker memakai layar awal yang sudah ada (`AppWelcomeScreen`), bukan layar baru.
- Pilihan peran diingat dan dipakai untuk landing awal; navigasi bawah tetap tersedia.
- APK harus di-build ulang lewat CI `android` karena JS dibundel di dalam APK.
