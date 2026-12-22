# Spec: Satu Identitas, Satu Pendaftaran

Tanggal: 2026-12-22
Status: Draft untuk direview
Terkait: sistem voucher (guard voucher kedua yang sudah diimplementasikan)

## 1. Konteks

Aturan bisnis yang disepakati: satu peserta hanya boleh punya **satu** pendaftaran
di satu database program. Identitas peserta adalah:

- `NIK` bila diisi, atau
- `nomor HP + nama` bila NIK kosong.

Jika sudah mendaftar di edisi reguler, peserta tidak boleh mendaftar lagi di VIP
atau edisi lain. Pendaftaran kolektif diarahkan ke jalur voucher/relawan.

Kondisi saat ini: guard anti-duplikat hanya berlaku **10 menit** dan hanya untuk
pendaftaran berstatus `pending`, dengan sidik jari yang memasukkan edisi. Setelah
pendaftaran lunas, orang yang sama bisa mendaftar lagi dan menghabiskan voucher
kedua.

Database belum terpusat: bageur, gemma449, dan jejaka500 memiliki database
masing-masing. Aturan lintas program akan diputuskan nanti. Reset database
dilakukan nanti setelah program stabil; perubahan ini tidak menghapus data.

## 2. Tujuan dan non-tujuan

Tujuan:

- Menegakkan aturan identitas secara permanen di dalam satu database.
- Berlaku di semua jalur: pendaftaran publik, voucher/relawan, dan admin Filament.
- Tetap mengizinkan lanjut bayar selama jendela pembayaran masih ada.
- Melepas identitas ketika pembayaran expired/gagal/dibatalkan. Halaman dan kuota
  sudah dilepas oleh `UnpaidRegistrationExpiryService`; spec ini menyambungkan
  statusnya ke aturan identitas.
- Percobaan duplikat tidak boleh menghanguskan voucher.

Non-tujuan:

- Prefill form dan diskon untuk peserta lama (spec terpisah).
- Sinkronisasi identitas antar-deployment.
- Reset database atau pembersihan data.
- Perubahan kebijakan NIK: NIK tetap wajib hanya untuk UMUM, Kampung, dan
  institusi non-sekolah (masjid/komunitas/universitas/perorangan).

## 3. Kunci identitas

Dua hash disimpan di setiap pendaftaran:

| Kolom | Nilai | Kapan diisi |
|---|---|---|
| `nik_hash` | `sha256('nik:'.$nik)` | hanya bila NIK 16 digit diisi |
| `phone_name_hash` | `sha256('phone_name:'.$hp.'|'.$nama)` | selalu |

- HP dinormalisasi dengan `IndonesianPhone::normalizeWhatsAppTarget`.
- Nama dinormalisasi: lowercase, trim, spasi beruntun dirapikan.
- Kedua hash dicek dengan OR.
- Hash **tidak** memuat edisi, sekolah, atau kecamatan.

Dengan dua hash:

- NIK sama tetapi nama/HP berbeda tetap terblokir.
- HP + nama sama meski salah satu pendaftaran tidak mengisi NIK tetap terblokir.
- Kakak/adik yang berbagi HP tetapi namanya berbeda tetap boleh.
- Dua peserta bernama sama dengan HP sama akan terblokir kecuali salah satunya
  mengisi NIK.

## 4. Perilaku

Pendaftaran lama yang cocok dianggap **memblokir** bila status pembayarannya
`pending`, `success`, atau `payment_exception_needs_review`, dan tidak
soft-deleted.

| Pendaftaran lama | Jalur publik | Jalur voucher/relawan | Admin Filament |
|---|---|---|---|
| `pending`, belum expired | 200 + kode lama (`duplicate=true`), lanjut bayar | 409, voucher tetap utuh | Ditolak dengan kode lama |
| `pending`, sudah lewat expiry | 200 + kode lama sampai job expiry melepas (maks ~10 menit) | 409, voucher utuh | Ditolak |
| `success` | 409 + kode lama | 409 + kode lama | Ditolak |
| `payment_exception_needs_review` | 409 + kode lama, hubungi admin | 409 + kode lama | Ditolak |
| `canceled` / `failed` | Boleh daftar baru | Boleh | Boleh |
| Soft-deleted | Diabaikan | Diabaikan | Diabaikan |

Guard anti-submit ganda yang lama (10 menit, sidik jari termasuk edisi) tetap
dipertahankan; aturan identitas ini berjalan setelahnya dan mencakup kasus yang
lebih luas.

Catatan:

- Jalur voucher tidak otomatis melunasi pendaftaran lama yang masih pending.
  Relawan diminta menyelesaikan atau membatalkan pendaftaran lama agar voucher
  tidak menimpa data lama.
- Admin tidak mendapat override duplikat pada versi ini.
- Saat `payment_status` berubah menjadi `canceled`/`failed`, hash dilepas
  sehingga identitas bebas lagi. Ini sudah sejalan dengan pelepasan halaman dan
  kuota.

## 5. Model data dan siklus hidup

- Migration menambah `nik_hash` (nullable, unique) dan `phone_name_hash`
  (nullable, unique) di `registrations`.
- Invariant: **hash non-null berarti pendaftaran itu memblokir** (satu arah).
  Hash diisi saat pendaftaran dibuat dan dilepas saat status berubah menjadi
  non-blocking atau saat soft delete. Status `payment_exception_needs_review`
  yang berasal dari late settlement bisa saja tidak memegang hash karena
  identitasnya sudah dilepas saat cancelled; kasus ini diselesaikan admin.
  Restore akan mencoba mengambil hash lagi; bila sudah dipakai pendaftaran
  lain, restore ditolak dengan pesan jelas.
- Lifecycle dijaga di event model `Registration` (bukan tersebar di controller),
  sehingga perubahan status dari Filament juga ikut terjaga.
- Unique index memberi jaminan terakhir saat dua request bersamaan lolos
  pengecekan aplikasi.

## 6. Penegakan dan pesan error

- Pengecekan aplikasi dijalankan di awal `RegistrationService::register` dan
  `CommunityRegistrationService::register`, di bawah `CriticalSection` dengan
  kunci `register-identity:'.$hash`.
- `DuplicateRegistrationException` membawa pendaftaran lama.
- `/api/register` memetakan: pending → respons duplikat lama; status lain → 409
  dengan `errors.identity`, `message`, `data.registration_code`, dan
  `data.payment_status`.
- `/api/vouchers/bulk-register` menampilkan pesan tersebut per item tanpa
  menghanguskan voucher.
- Admin Filament menampilkan validation error berisi kode lama.

## 7. Migrasi dan rollout

- Tidak ada data yang dihapus dan tidak bergantung pada reset.
- Backfill berjalan per chunk, urut id: hanya pendaftaran `blocking` yang
  mendapat hash, dan hanya bila hash tersebut belum dipakai. Baris duplikat lama
  dibiarkan `NULL`.
- Unique index dipasang setelah backfill.
- Data uji coba yang sekarang tetap aman; reset database dilakukan terpisah
  setelah program stabil.

## 8. Kasus tepi

- Nomor HP berbeda, nama sama → boleh (dua orang berbeda).
- HP sama, nama berbeda → boleh (keluarga/guru mendaftarkan banyak murid).
- NIK salah ketik → tidak terdeteksi; NIK tetap divalidasi 16 digit.
- Pendaftaran yang sudah lunas lalu di-refund/dibatalkan → identitas bebas.
- Late settlement setelah cancelled → masuk `payment_exception_needs_review`
  dan diselesaikan admin; identitas baru mungkin sudah dipegang pendaftaran
  lain, sehingga admin harus memilih salah satu.
- Voucher untuk identitas yang sudah terdaftar → ditolak, voucher tetap
  `tersedia`.
- Pendaftaran lewat voucher yang sukses memblokir pendaftaran berikutnya, sama
  seperti jalur lain.

## 9. Pengujian

Feature test wajib mencakup:

1. Edisi berbeda tetap terblokir (reguler → VIP).
2. NIK sama dengan HP/nama berbeda terblokir.
3. HP + nama sama, salah satu tanpa NIK, terblokir.
4. HP sama dengan nama berbeda tetap boleh.
5. `pending` belum expired mengembalikan kode lama di jalur publik.
6. `success` mengembalikan 409 + kode lama.
7. Voucher tidak terpakai saat percobaan duplikat.
8. Setelah expiry job melepas pendaftaran, identitas bisa dipakai lagi.
9. Soft-deleted diabaikan.
10. Admin Filament tidak bisa membuat duplikat.
11. Insert langsung dengan hash yang sama melanggar unique index.
12. Backfill data lama yang berisi duplikat tidak gagal dan menyisakan satu hash
    kanonik per identitas.
