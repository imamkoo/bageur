# Skenario QA Manual: Voucher & Aturan Satu Identitas

Tanggal: 22 Desember 2026
Berlaku untuk: bageur, gemma449, jejaka500 (ulangi di ketiga domain produksi)
Status fitur: sudah deploy. Voucher belum pernah QA manual; aturan identitas baru.

Referensi:
- `docs/superpowers/specs/2026-12-22-voucher-system-design.md`
- `docs/superpowers/specs/2026-12-22-registration-identity-uniqueness-design.md`

## Cara memakai dokumen ini

- Kerjakan berurutan per bagian; banyak skenario bergantung pada data dari skenario sebelumnya.
- Tandai hasil: `[ ]` belum, `[x]` lulus, `[!]` gagal, `[~]` terblokir/tidak bisa diuji.
- Setiap kegagalan: catat ID skenario, langkah, hasil yang diharapkan vs terjadi, screenshot, dan jam.
- Gunakan NIK/HP fiktif khusus QA. Jangan memakai data peserta asli.

## Persiapan

### Akun dan akses

1. Admin Filament: `https://<domain>/admin` (akun admin program).
2. Halaman relawan: `https://<domain>/relawan`.
3. Form pendaftaran publik: `https://<domain>/booking`.
4. Akses server/DB (untuk mengisi PIN relawan, menjalankan expiry, cek hash).

### User relawan + PIN

PIN relawan belum punya menu di admin. Buat user relawan di `/admin/users`
(nama + nomor HP), lalu set PIN dari server. Simpan nomor HP dalam format
`628...` (tanpa `+`, spasi, atau `0` di depan) karena login relawan mencocokkan
nomor persis.

```bash
php artisan tinker --execute '$u = App\Models\User::where("phone_number", "6281200000001")->firstOrFail(); $u->volunteer_pin_hash = "123456"; $u->save();'
```

Catat: HP relawan = `6281200000001`, PIN = `123456`.

### Voucher uji

Buat di `/admin/vouchers` (menu Voucher → New):

| Alias | Pengaturan | Dipakai untuk |
|---|---|---|
| V-UMUM | tanpa edisi, tanpa nominal, tanpa expiry | B1, C1, D4 |
| V-REG | khusus edisi `reguler` | B7, C3 |
| V-KURANG | nominal di bawah harga reguler | B8, C5 |
| V-EXP | expiry sudah lewat | B6, C4 |
| V-BATAL | dibuat lalu dibatalkan admin | B5, C4 |
| V-CETAK | jumlah 25 sekali simpan | A3 |

### Data peserta uji

Siapkan NIK fiktif 16 digit dan HP fiktif per skenario. Contoh pola:

| Skenario | NIK | HP | Nama |
|---|---|---|---|
| E1 | 3273010101010001 | 6281299900001 | Peserta E1 |
| E2 | 3273010101010002 | 6281299900002 | Peserta E2 |
| E3 | (kosong / 3273010101010003) | 6281299900003 | Peserta E3 |
| E4 | 3273010101010004 | 6281299900004 | Nama Berbeda A / B |
| E5 | 3273010101010005 | 6281299900005 / 6281299900006 | Nama Sama |

Gunakan NIK/HP berbeda untuk setiap skenario, atau bersihkan setelah selesai:
di `/admin/registrations`, ubah `payment_status` menjadi `canceled` (identitas
langsung dilepas) atau hapus (soft delete).

### Alat

- Dua browser: normal + incognito (untuk uji submit bersamaan).
- HP untuk uji halaman relawan dan koneksi lambat.
- Akses tinker/DB untuk cek hash, menjalankan expiry, dan mereset PIN.
- Catatan: jendela bayar default 60 menit; job expiry berjalan tiap 10 menit
  (`registrations:expire-unpaid`).

### Smoke test cepat (5–10 menit)

- [ ] A2 membuat 1 voucher
- [ ] B1 verifikasi voucher valid
- [ ] C1 daftar dengan voucher
- [ ] D4 bulk register 1 peserta
- [ ] E1 NIK sama di edisi berbeda ditolak
- [ ] F1 voucher kedua untuk identitas yang sama tidak terpakai
- [ ] G1 hash terisi untuk pendaftaran blocking

---

## A. Admin voucher (Filament)

- [ ] **A1 Akses menu**
  Buka `/admin/vouchers` sebagai admin → daftar tampil.
  Buka sebagai user non-admin/relawan → ditolak (tidak bisa masuk panel admin).

- [ ] **A2 Buat satu voucher**
  New voucher, jumlah = 1, status Tersedia, simpan.
  Harapan: 1 baris baru; kode otomatis 6 karakter; hanya huruf `A-Z` tanpa
  `I/L/O` dan angka `2-9`; status `tersedia`; `created_by` = admin.

- [ ] **A3 Buat 25 voucher sekali simpan (V-CETAK)**
  Jumlah = 25 → simpan.
  Harapan: 25 baris baru dengan pengaturan sama dan kode semuanya unik.

- [ ] **A4 Batas jumlah**
  Isi jumlah 0 dan 501 → ditolak validasi; helper text menyebut maksimum 500.

- [ ] **A5 Voucher khusus edisi**
  Buat voucher dengan "Khusus edisi" = Reguler → simpan.
  Harapan: tersimpan; dipakai untuk uji B7 dan C3.

- [ ] **A6 Voucher bernominal**
  Buat voucher nominal di bawah harga Reguler → untuk uji B8 dan C5.

- [ ] **A7 Voucher kedaluwarsa**
  Buat voucher dengan expiry kemarin → untuk uji B6 dan C4.

- [ ] **A8 Batalkan voucher**
  Buka voucher tersedia → aksi "Batalkan voucher" + alasan → status `batal`.
  Harapan: aksi tidak muncul untuk voucher `terpakai`; voucher batal tidak bisa
  dipakai mendaftar.

- [ ] **A9 Soft delete dan restore**
  Hapus voucher → hilang dari daftar default. Buka filter trashed → restore.
  Harapan: saat terhapus, verifikasi kode menghasilkan "tidak ditemukan";
  setelah restore bisa dipakai lagi.

- [ ] **A10 Voucher terpakai terkunci**
  Setelah C1, buka voucher yang terpakai di admin.
  Harapan: status `terpakai` dan tidak bisa diubah kembali menjadi tersedia;
  `used_at` dan relasi pendaftaran pemakai terlihat.

- [ ] **A11 Filter dan badge**
  Coba filter status/relawan/batch/tanggal (sesuai yang tersedia) dan badge warna.
  Harapan: hasil filter konsisten dengan status voucher.

---

## B. Verifikasi voucher publik

API: `POST /api/vouchers/verify` (batas 10 percobaan/menit per IP).

Contoh:

```bash
curl -s -X POST https://bageur.followtheline.id/api/vouchers/verify \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"ABC234","edition":"reguler"}'
```

- [ ] **B1 Voucher valid (V-UMUM)**
  Harapan: HTTP 200, `success=true`, `data` hanya berisi `code`, `status`,
  `expired_at`, `price_category_slug`. Tidak ada nama/HP relawan atau peserta.

- [ ] **B2 Normalisasi input**
  Kirim kode huruf kecil dan berspasi (mis. `" abc234 "`).
  Harapan: tetap valid (trim + uppercase).

- [ ] **B3 Kode tidak dikenal**
  Harapan: HTTP 422, pesan "Kode voucher tidak ditemukan".

- [ ] **B4 Voucher terpakai**
  Pakai kode dari C1 lalu verifikasi lagi.
  Harapan: HTTP 422, pesan "Voucher sudah digunakan".

- [ ] **B5 Voucher dibatalkan (V-BATAL)**
  Harapan: HTTP 422, pesan "Voucher sudah dibatalkan".

- [ ] **B6 Voucher kedaluwarsa (V-EXP)**
  Harapan: HTTP 422, pesan "Voucher sudah kedaluwarsa".

- [ ] **B7 Edisi tidak cocok (V-REG untuk VIP)**
  Kirim `edition` = VIP.
  Harapan: HTTP 422, pesan "Voucher tidak berlaku untuk edisi ini".

- [ ] **B8 Nominal kurang**
  Voucher bernominal rendah + `edition` Reguler.
  Harapan: HTTP 422, pesan "Nominal voucher tidak mencukupi untuk edisi ini".

- [ ] **B9 Voucher soft-deleted**
  Hapus voucher, verifikasi kodenya.
  Harapan: HTTP 422 "Kode voucher tidak ditemukan".

- [ ] **B10 Rate limit**
  Kirim 11 permintaan dalam satu menit dari IP yang sama.
  Harapan: permintaan ke-11 mendapat HTTP 429.

- [ ] **B11 UX di halaman booking**
  Di `/booking`: input voucher menerima huruf kecil, otomatis uppercase,
  maksimal 6 karakter, tombol cek menampilkan pesan sukses/gagal spesifik.
  Matikan internet setelah mengisi kode: form tetap bisa dikirim dan validasi
  final terjadi di server saat online.

---

## C. Pendaftaran tunggal dengan voucher

Lakukan lewat `/booking` dengan kode voucher (atau API `POST /api/register`
dengan field `voucher_code`).

- [ ] **C1 Pendaftaran sukses dengan voucher (V-UMUM)**
  Harapan:
  - pendaftaran dibuat, `payment_status = success`, `payment_method = cash_voucher`;
  - `voucher_id` terisi; harga/total pembayaran tidak berubah (bukan diskon);
  - voucher menjadi `terpakai`, `used_at` terisi, `used_by_registration_id` = pendaftaran baru;
  - ada baris audit di `voucher_uses`;
  - kode pendaftaran tampil ke peserta.

- [ ] **C2 Voucher dipakai ulang**
  Daftar lagi memakai kode C1 (peserta berbeda).
  Harapan: HTTP 422 "Voucher sudah digunakan"; tidak ada pendaftaran baru;
  voucher tetap terpakai pada pendaftaran pertama.

- [ ] **C3 Voucher khusus edisi dipakai di edisi lain (V-REG ke VIP)**
  Harapan: ditolak 422; voucher tetap tersedia.

- [ ] **C4 Voucher kedaluwarsa / dibatalkan**
  Harapan: ditolak 422; voucher tetap pada statusnya; tidak ada pendaftaran.

- [ ] **C5 Nominal voucher kurang**
  Harapan: ditolak 422; voucher tetap tersedia.

- [ ] **C6 Data pendaftaran tidak valid + voucher**
  Kosongkan field wajib (mis. NIK untuk UMUM).
  Harapan: 422 validasi field; voucher tetap tersedia (tidak ikut terpakai).

- [ ] **C7 Voucher + identitas masih pending**
  Buat pendaftaran pending tanpa voucher dengan identitas X, lalu daftar lagi
  dengan voucher memakai identitas X.
  Harapan: HTTP 409 berisi kode lama dan pesan agar pendaftaran lama
  diselesaikan/dibatalkan; voucher tetap tersedia; tidak ada pendaftaran baru.

- [ ] **C8 Voucher + identitas sudah lunas**
  Identitas X sudah success → daftar lagi dengan voucher baru.
  Harapan: HTTP 409 + kode lama + `payment_status`; voucher baru tetap tersedia.

- [ ] **C9 Double submit (dua tab bersamaan)**
  Dua tab, data dan voucher sama, submit hampir bersamaan.
  Harapan: hanya satu pendaftaran dibuat dan voucher terpakai tepat sekali;
  tab lain mendapat respons duplikat/kesalahan voucher yang wajar (bukan 500).

- [ ] **C10 Voucher untuk edisi VIP**
  Harapan: berhasil (voucher berlaku untuk semua edisi bila tidak dibatasi).

- [ ] **C11 Tampilan selesai**
  Setelah sukses, halaman selesai menampilkan kode pendaftaran; tidak ada
  permintaan pembayaran Midtrans/Snap untuk pendaftaran voucher.

- [ ] **C12 Voucher tetap terpakai setelah pendaftaran dihapus**
  Soft delete pendaftaran C1 di admin.
  Harapan: voucher tetap `terpakai`, tidak bisa dipakai ulang.

---

## D. Halaman relawan dan bulk register

Persiapan: user relawan dengan PIN (lihat bagian Persiapan).

- [ ] **D1 Login relawan**
  HP benar + PIN benar → berhasil, nama relawan tampil.
  HP tidak dikenal → 401 "PIN salah" (tidak membocorkan apakah HP terdaftar).

- [ ] **D2 Lockout PIN**
  5 kali PIN salah → lima percobaan pertama tetap 401 "PIN salah"; percobaan
  berikutnya (termasuk dengan PIN benar) mendapat HTTP 423 "PIN terkunci
  sementara". Setelah 15 menit (atau admin mengosongkan `pin_locked_until`) →
  PIN benar berhasil lagi.

- [ ] **D3 Daftar voucher relawan**
  Harapan: hanya voucher milik relawan tersebut, maksimal 50 terbaru, field
  `code/status/amount/expired_at/used_at`; tidak ada data pribadi peserta.

- [ ] **D4 Bulk 1 peserta**
  Isi 1 baris valid dengan voucher → submit.
  Harapan: hasil per item `success=true` + kode pendaftaran; voucher terpakai.

- [ ] **D5 Bulk campuran**
  3 baris: 2 voucher valid, 1 voucher salah/terpakai.
  Harapan: 2 sukses, 1 gagal dengan alasan spesifik; voucher gagal tetap
  tersedia; item sukses tetap dibuat.

- [ ] **D6 Idempotency**
  Simpan `idempotency_key`, submit, lalu submit ulang dengan key dan payload sama.
  Harapan: respons sama ("Hasil sebelumnya (idempoten)"), jumlah pendaftaran
  tidak bertambah, voucher tidak terpakai dua kali.

- [ ] **D7 Key sama, payload berbeda**
  Submit ulang dengan key sama tetapi isi baris berbeda.
  Harapan saat ini: sistem mengembalikan hasil cache lama (belum ada error
  `IDEMPOTENCY_KEY_REUSED`). Catat apakah ini dapat diterima atau perlu diperbaiki.

- [ ] **D8 Batas 50 item**
  Kirim 51 baris → HTTP 422.

- [ ] **D9 Duplikat identitas di bulk**
  Dua baris dengan NIK/HP+nama sama (voucher berbeda).
  Harapan: baris pertama sukses, baris kedua gagal dengan pesan identitas;
  voucher baris kedua tetap tersedia.

- [ ] **D10 Rate limit bulk**
  Lebih dari 5 submit bulk dalam satu menit → HTTP 429.

- [ ] **D11 Koneksi putus saat submit**
  Matikan koneksi tepat setelah submit, lalu ulangi dengan key sama.
  Harapan: tidak ada pendaftaran ganda; hasil sama seperti D6.

- [ ] **D12 Tampilan HP**
  Halaman `/relawan` ringan dan bisa dipakai di layar kecil; error per baris
  mudah dibaca; tombol retry item gagal (bila tersedia) bekerja.

---

## E. Aturan satu identitas satu pendaftaran

Identitas = NIK (bila diisi), atau HP + nama (selalu dicek juga).

- [ ] **E1 NIK sama, edisi berbeda**
  Daftar Reguler dengan NIK X sukses, lalu daftar VIP dengan NIK X.
  Harapan: ditolak (edisi tidak menjadi bagian kunci identitas).

- [ ] **E2 NIK sama, nama dan HP berbeda**
  Harapan: ditolak.

- [ ] **E3 HP + nama sama, salah satu tanpa NIK**
  a) Pertama tanpa NIK (jenjang sekolah), kedua dengan NIK; b) sebaliknya.
  Harapan: keduanya ditolak karena `phone_name_hash` sama.

- [ ] **E4 HP sama, nama berbeda**
  Harapan: boleh (mis. kakak/adik atau guru mendaftarkan murid).

- [ ] **E5 Nama sama, HP berbeda**
  Harapan: boleh (dua orang berbeda).

- [ ] **E6 Normalisasi**
  - NIK dengan spasi di awal/akhir vs tanpa spasi
  - Nama `Budi` vs `  BUDI  ` (huruf/spasi berbeda)
  - HP `0812...` vs `62812...` vs `+62 812...`
  Harapan: semuanya dianggap identitas yang sama → ditolak.
  Catatan: NIK dengan spasi/titik di tengah tetap ditolak validasi `digits:16`,
  jadi yang bisa diuji hanya perbedaan yang dinormalisasi (trim, casing nama,
  format HP).

- [ ] **E7 Pending belum kedaluwarsa**
  Daftar pending dengan identitas Y, lalu daftar lagi tanpa voucher.
  Harapan: HTTP 200 `duplicate=true` + data pendaftaran lama (kode lama);
  tidak ada pendaftaran/halaman baru; halaman bayar lama masih bisa dilanjutkan.

- [ ] **E8 Pending sudah lewat expiry**
  Tunggu melewati 60 menit (atau set deadline lampau di DB), coba daftar sebelum job berjalan → masih ditolak. Jalankan:
  `php artisan registrations:expire-unpaid` (atau tunggu ≤10 menit).
  Harapan setelah job: pendaftaran lama `canceled`, halaman/kuota dilepas,
  identitas bisa dipakai daftar baru.

- [ ] **E9 Sudah lunas**
  Harapan: HTTP 409, `errors.identity`, `data.registration_code` = kode lama,
  `data.payment_status` = `success`; UI menampilkan pesan jelas.

- [ ] **E10 Perlu tinjau pembayaran**
  Set status lama `payment_exception_needs_review` (admin/DB), lalu daftar lagi.
  Harapan: 409 + kode lama + pesan menghubungi admin.

- [ ] **E11 Status gagal (`failed`)**
  Harapan: boleh daftar baru.

- [ ] **E12 Status batal (`canceled`)**
  Harapan: boleh daftar baru.

- [ ] **E13 Soft delete lalu restore**
  Hapus pendaftaran lama (soft delete) → identitas bebas, daftar baru sukses.
  Restore pendaftaran lama di admin.
  Harapan: restore ditolak dengan pesan jelas karena identitas sudah dipakai.

- [ ] **E14 Admin membuat duplikat**
  Di `/admin/registrations` → New, isi identitas yang sudah ada.
  Harapan: validation error pada field nama berisi kode pendaftaran lama;
  tidak ada baris baru.

- [ ] **E15 Admin mengedit menjadi duplikat**
  Edit pendaftaran A, ubah NIK/HP+nama menjadi milik B yang masih blocking.
  Harapan: ditolak dengan pesan jelas, bukan error 500 / bukan tersimpan diam-diam.
  (Bila 500 → catat sebagai bug.)

- [ ] **E16 Pendaftaran komunitas**
  Jalur komunitas (community enrollment) dengan identitas yang sudah ada.
  Harapan: ditolak dengan aturan yang sama.

- [ ] **E17 Submit bersamaan**
  Dua tab/device mengirim identitas sama (edisi berbeda) hampir bersamaan.
  Harapan: satu sukses; yang lain mendapat pesan duplikat/409 atau menunggu;
  tidak ada 500 dan tidak ada dua baris blocking dengan identitas sama.

- [ ] **E18 Lintas program (diharapkan boleh)**
  NIK sama didaftarkan di bageur dan gemma449.
  Harapan: keduanya boleh karena database terpisah (aturan lintas program
  belum diberlakukan).

- [ ] **E19 Duplikat lama (opsional, butuh DB)**
  Cari baris lama dengan NIK sama: satu memegang hash, sisanya `NULL`.
  Harapan: tidak ada error; hanya satu identitas kanonik yang memblokir.

- [ ] **E20 Late settlement**
  Pendaftaran lama dibatalkan/expired lalu identitas dipakai pendaftaran baru,
  kemudian pembayaran lama masuk sukses (simulasi admin/DB).
  Harapan: status lama menjadi `payment_exception_needs_review` tanpa memegang
  hash; admin menyelesaikan kasusnya; tidak ada 500.

---

## F. Interaksi voucher × identitas

- [ ] **F1 Voucher kedua untuk identitas yang sama (BUG ASAL)**
  Voucher V1 dipakai peserta X sampai sukses. Coba daftar lagi dengan voucher V2
  memakai identitas X.
  Harapan: ditolak 409; **V2 tetap `tersedia`** (tidak hangus).

- [ ] **F2 Pendaftaran voucher dibatalkan**
  Batalkan pendaftaran sukses ber-voucher di admin.
  Harapan: identitas dilepas (bisa daftar lagi), voucher tetap `terpakai`
  (tidak kembali tersedia).

- [ ] **F3 Bulk dengan voucher terpakai**
  Baris bulk memakai voucher yang sudah terpakai → item gagal dengan pesan
  voucher; voucher tidak berubah; item lain tetap diproses.

- [ ] **F4 Verifikasi voucher identitas terdaftar**
  Verifikasi voucher valid dulu (B1), lalu coba daftar dengan identitas terdaftar.
  Harapan: verify boleh sukses (voucher memang valid), tetapi pendaftaran
  ditolak dan voucher tidak terpakai.

---

## G. Pemeriksaan data (opsional, butuh DB)

Jalankan di server/DB program yang diuji.

- [ ] **G1 Hash konsisten dengan status**
  ```sql
  SELECT payment_status, deleted_at IS NOT NULL AS soft_deleted,
         COUNT(*) AS total,
         SUM(nik_hash IS NOT NULL OR phone_name_hash IS NOT NULL) AS punya_hash
  FROM registrations
  GROUP BY payment_status, soft_deleted;
  ```
  Harapan: hanya `pending`, `success`, `payment_exception_needs_review` yang
  (umumnya) punya hash; `canceled`/`failed`/soft-deleted tidak.

- [ ] **G2 Unique index ada**
  ```sql
  SHOW INDEX FROM registrations WHERE Key_name IN
    ('registrations_nik_hash_unique','registrations_phone_name_hash_unique');
  ```

- [ ] **G3 Tidak ada hash ganda**
  ```sql
  SELECT nik_hash, COUNT(*) FROM registrations
  WHERE nik_hash IS NOT NULL GROUP BY nik_hash HAVING COUNT(*) > 1;
  SELECT phone_name_hash, COUNT(*) FROM registrations
  WHERE phone_name_hash IS NOT NULL GROUP BY phone_name_hash HAVING COUNT(*) > 1;
  ```
  Harapan: kosong.

- [ ] **G4 Audit voucher**
  ```sql
  SELECT v.code, v.status, v.used_by_registration_id, vu.registration_id
  FROM vouchers v LEFT JOIN voucher_uses vu ON vu.voucher_id = v.id
  WHERE v.status = 'terpakai';
  ```
  Harapan: setiap voucher terpakai punya pendaftaran dan baris audit yang cocok.

- [ ] **G5 Pendaftaran voucher**
  ```sql
  SELECT COUNT(*) FROM registrations
  WHERE voucher_id IS NOT NULL AND payment_method <> 'cash_voucher';
  ```
  Harapan: 0.

- [ ] **G6 Migrasi sudah jalan**
  ```sql
  SELECT migration FROM migrations WHERE migration LIKE '%add_identity_hashes%';
  ```
  Harapan: satu baris `2026_12_22_030000_add_identity_hashes_to_registrations_table`.

---

## H. Catatan: di luar cakupan / celah yang diketahui

- Identitas lintas program (bageur ↔ gemma449 ↔ jejaka500) belum diberlakukan
  karena database masih terpisah.
- Tidak ada override duplikat untuk admin pada versi ini.
- Prefill form dan diskon peserta lama adalah fitur terpisah.
- PIN relawan belum bisa diatur dari panel admin (harus tinker/DB).
- Cetak/export voucher dan retry per item bulk perlu dikonfirmasi apakah sudah
  tersedia di UI.
- Idempotency bulk belum membedakan payload berbeda untuk key yang sama.
- Reset database dilakukan nanti setelah program stabil.
- Workflow GitHub Actions lama masih merah karena billing; CI/CD sebenarnya
  berjalan di CircleCI.

## Lembar hasil

| ID | Hasil (Lulus/Gagal/Blocked) | Catatan / bukti | Penguji | Tanggal |
|---|---|---|---|---|
| A1 | | | | |
| A2 | | | | |
| B1 | | | | |
| C1 | | | | |
| D4 | | | | |
| E1 | | | | |
| F1 | | | | |
| G1 | | | | |
