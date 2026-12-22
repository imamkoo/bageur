# QA Manual Voucher & Aturan Satu Identitas: Panduan Langkah demi Langkah

Tanggal: 22 Desember 2026
Berlaku untuk: bageur, gemma449, jejaka500 (ulangi seluruh panduan di ketiga domain produksi)
Status fitur: voucher belum pernah QA manual; aturan identitas baru.

Referensi:
- `docs/superpowers/specs/2026-12-22-voucher-system-design.md`
- `docs/superpowers/specs/2026-12-22-registration-identity-uniqueness-design.md`

## 0. Cara memakai panduan ini

1. Kerjakan berurutan per bagian, satu domain sampai selesai, lalu ulangi untuk domain berikutnya.
2. Ganti `<domain>` dengan domain yang sedang diuji (mis. `bageur.followtheline.id`).
3. Catat hasil tiap ID di **Lembar Hasil** paling bawah: `[x]` lulus, `[!]` gagal, `[~]` tidak bisa diuji, kosong = belum.
4. Setiap kegagalan: catat ID, nomor langkah, hasil yang diharapkan vs terjadi, jam, dan screenshot.
5. Gunakan NIK/HP/nama fiktif khusus QA. Jangan memakai data peserta asli dan jangan menyelesaikan pembayaran asli.

### Peringatan produksi

- QA ini **menulis data uji ke database produksi**. Bersihkan setelah selesai (bagian 1.7).
- Jangan mengubah atau menghapus data peserta asli.
- Server produksi kadang memutus koneksi (timeout). Bila halaman/API gagal koneksi: tunggu 10 detik, ulangi maksimal 3 kali, baru catat gagal.
- Teks tombol bisa sedikit berbeda antar program; yang penting alurnya sama.

---

## 1. Persiapan (sekali per domain, per sesi QA)

### 1.1 Halaman yang dibuka

| Halaman | URL |
|---|---|
| Panel admin | `https://<domain>/admin` |
| Halaman relawan | `https://<domain>/relawan` |
| Form pendaftaran | `https://<domain>/booking` |
| Terminal (curl/SQL) | di komputer Anda |

Siapkan juga satu jendela **incognito** untuk uji "tanpa login".

### 1.2 Catat edisi aktif

1. Buka `/admin` → menu **Harga & kategori** (`/admin/price-categories`), atau jalankan:
   ```bash
   curl -s https://<domain>/api/price-categories
   ```
2. Catat tiap edisi aktif: **slug**, nama, harga, dan apakah **butuh PIN**.
3. Tentukan dua edisi aktif yang **tidak** butuh PIN:
   - **Edisi Murah** = yang harganya paling rendah.
   - **Edisi Lain** = edisi aktif lainnya (mis. VIP).

   Panduan ini menulis contoh `reguler` dan `vip`; ganti dengan slug asli tiap program.

| Edisi | Slug | Harga | Butuh PIN? |
|---|---|---|---|
| Edisi Murah | | | |
| Edisi Lain | | | |

> Jika hanya ada satu edisi aktif, skenario yang butuh dua edisi berbeda tandai `[~]`.

### 1.3 Buat relawan QA (admin)

1. Buka `/admin/users` → **New user**.
2. Isi:

| Field | Nilai |
|---|---|
| Nama | Relawan QA |
| Email | `qa-relawan@contoh.id` (harus unik) |
| WhatsApp | `6281200000001` |
| Hak akses (role) | Relawan |
| Password | `QaRelawan123!` |
| PIN relawan | `123456` |

3. Simpan.
   **Harapan:** user muncul di daftar; setting PIN otomatis menyetujui akun (`volunteer_approved_at` terisi).
4. Catat: **HP relawan = `6281200000001`, PIN = `123456`**.

> Nomor HP harus format `628...` tanpa `+`, spasi, atau `0` di depan: login relawan mencocokkan nomor persis.
> PIN disimpan sebagai hash dan tidak bisa dilihat lagi; bila lupa, admin cukup mengisi PIN baru di form edit user.

### 1.4 Rencana voucher uji

Buat tiap voucher di bagian A sesuai tabel. Kode dibuat otomatis, **catat kodenya di kolom kanan setelah simpan**.

| Alias | Dibuat di | Jumlah | Status | Nominal | Kadaluarsa | Khusus edisi | Relawan | Kode (isi sendiri) |
|---|---|---|---|---|---|---|---|---|
| V-UMUM | A2 | 1 | Tersedia | kosong | kosong | Semua edisi | - | |
| V-REG | A5 | 1 | Tersedia | kosong | kosong | Edisi Murah | - | |
| V-KURANG | A6 | 1 | Tersedia | 1 | kosong | Edisi Murah | - | |
| V-EXP | A7 | 1 | Tersedia | kosong | kemarin | Semua edisi | - | |
| V-BATAL | A8 | 1 | Tersedia lalu jadi Batal | kosong | kosong | Semua edisi | - | |
| V-CETAK | A3 | 25 | Tersedia | kosong | kosong | Semua edisi | - | (25 kode; catat beberapa) |
| V-HAPUS | A9 | 1 | Tersedia | kosong | kosong | Semua edisi | - | |
| V-RELAWAN-1 | D3 | 1 | Tersedia | kosong | kosong | Semua edisi | Relawan QA | |
| V-RELAWAN-2 | D3 | 1 | Tersedia | kosong | kosong | Semua edisi | Relawan QA | |

Catatan:
- **Nominal** = batas harga edisi yang bisa ditutup voucher. Harga edisi biasanya ribuan rupiah, jadi nominal `1` pasti kurang.
- **V-CETAK** adalah stok "voucher kerja" untuk semua skenario yang butuh pendaftaran sukses atau voucher tersedia. 25 cukup untuk seluruh panduan.
- Jangan pakai voucher asli peserta untuk QA.

### 1.5 Data peserta uji

Semua fiktif. Gunakan identitas berbeda per skenario agar tidak saling memblokir.

| Skenario | NIK | HP | Nama |
|---|---|---|---|
| Identitas X (C7, C8, F1) | 3273010101010010 | 6281299900010 | Peserta X |
| E1 | 3273010101010001 | 6281299900001 | Peserta E1 |
| E2 | 3273010101010002 | 6281299900002 | Peserta E2 |
| E3 | (kosong) / 3273010101010003 | 6281299900003 | Peserta E3 |
| E4 | (kosong) | 6281299900004 | Nama Berbeda A / B |
| E5 | (kosong) | 6281299900005 / 6281299900006 | Nama Sama |
| D4 | - | 6281299900021 | Peserta D4 |
| D6 | - | 6281299900022 | Peserta D6 |

### 1.6 Alat bantu

- Dua browser (normal + incognito) untuk uji submit bersamaan.
- HP untuk menguji `/relawan` di layar kecil.
- Akses server/DB (SSH atau cPanel/phpMyAdmin + `php artisan tinker`) untuk: menjalankan job expiry, cek hash, set status khusus (E8, E10, E19, E20, G).
  **Tanpa akses server:** tandai `[~]` hanya skenario yang benar-benar butuh DB; sisanya tetap jalan lewat admin.
- Terminal untuk perintah `curl` di bagian B dan D6–D11.

### 1.7 Bersih-bersih setelah QA satu domain

1. `/admin/registrations`: semua pendaftaran QA → ubah `payment_status` ke **canceled** atau hapus (soft delete).
2. `/admin/vouchers`: semua voucher QA → hapus (soft delete).
3. `/admin/users`: hapus akun Relawan QA (pastikan hanya akun QA).
4. Pastikan tidak ada data peserta asli yang berubah.

### Smoke test cepat (5-10 menit, boleh dulu sebelum panduan panjang)

- [ ] A2 membuat 1 voucher
- [ ] B1 verifikasi voucher valid
- [ ] C1 daftar dengan voucher
- [ ] D4 bulk register 1 peserta
- [ ] E1 NIK sama di edisi berbeda ditolak
- [ ] F1 voucher kedua untuk identitas yang sama tidak terpakai
- [ ] G1 hash terisi untuk pendaftaran blocking

---

## A. Admin voucher (Filament)

### A1 Akses menu

1. Login `/admin` dengan akun admin.
2. Buka menu **Vouchers** (`/admin/vouchers`).
   **Harapan:** daftar voucher tampil dengan kolom Kode, Status, Nominal, Edisi, Relawan, Kadaluarsa.
3. Buka `/admin` di jendela incognito tanpa login.
   **Harapan:** diarahkan ke halaman login.
4. Login di incognito dengan akun Relawan QA (HP/email + password).
   **Harapan:** ditolak (relawan tidak punya akses panel admin).

Catat: sesuai / tidak.

### A2 Buat satu voucher (V-UMUM)

1. `/admin/vouchers` → **New voucher**.
2. Isi: **Jumlah voucher = 1**, **Status = Tersedia**; biarkan Nominal, Kadaluarsa, Khusus edisi, Relawan, Batch, Catatan kosong.
3. Simpan.
4. **Harapan:**
   - 1 baris baru muncul;
   - kode otomatis 6 karakter dari alfabet `A-Z` tanpa `I/L/O` + angka `2-9` (tanpa `0/1`);
   - status badge `Tersedia`;
   - nominal kosong tampil "Semua edisi".
5. Catat kode sebagai **V-UMUM** di tabel 1.4.
6. (Opsional, bila ada DB) cek `created_by` = id admin: `SELECT code, created_by FROM vouchers WHERE code='<kode>';`

### A3 Buat 25 voucher sekali simpan (V-CETAK)

1. New voucher → **Jumlah voucher = 25**, status Tersedia, lainnya kosong → Simpan.
2. **Harapan:** 25 baris baru dengan pengaturan sama; semua kode unik.
3. Catat minimal 6 kode V-CETAK untuk dipakai nanti (sisanya cadangan).

### A4 Batas jumlah

1. New voucher → isi Jumlah `0` → Simpan.
   **Harapan:** ditolak validasi pada field Jumlah voucher.
2. Ulangi dengan Jumlah `501` → ditolak.
3. **Harapan:** helper text menyebut sekali simpan membuat banyak voucher; batas 1-500.

### A5 Voucher khusus edisi (V-REG)

1. New voucher → Jumlah 1, Status Tersedia, **Khusus edisi = Edisi Murah** → Simpan.
2. **Harapan:** tersimpan; kolom Edisi menampilkan edisi tersebut.
3. Catat kode sebagai **V-REG**.

### A6 Voucher bernominal (V-KURANG)

1. New voucher → Jumlah 1, Status Tersedia, **Nominal = 1**, **Khusus edisi = Edisi Murah** → Simpan.
2. Catat kode sebagai **V-KURANG**.

### A7 Voucher kedaluwarsa (V-EXP)

1. New voucher → Jumlah 1, Status Tersedia, **Kadaluarsa = kemarin** (tanggal lampau, jam berapa saja) → Simpan.
2. Catat kode sebagai **V-EXP**.

### A8 Batalkan voucher (V-BATAL)

> Catatan: UI saat ini **tidak punya aksi khusus "Batalkan voucher"**; pembatalan dilakukan lewat Edit → Status = Batal. Catat bila menurut Anda aksi khusus dibutuhkan.

1. Buat voucher baru (Jumlah 1, lainnya kosong) → catat kode sebagai **V-BATAL**.
2. Edit voucher itu → **Status = Batal** → Simpan.
3. **Harapan:** badge menjadi `Batal`; voucher tidak bisa dipakai mendaftar (dibuktikan di B5/C4).
4. Setelah C1 (ada voucher terpakai), buka edit voucher terpakai.
   **Harapan:** pilihan status **terkunci/disabled** dengan helper text bahwa voucher sudah terpakai.

### A9 Soft delete dan restore (V-HAPUS)

1. Buat voucher baru (Jumlah 1) → catat kode sebagai **V-HAPUS**.
2. Centang voucher tersebut → aksi **Delete** → konfirmasi.
   **Harapan:** hilang dari daftar default.
3. Verifikasi kodenya di API (langkah B9): **Harapan:** "Kode voucher tidak ditemukan".
4. Di daftar voucher, buka filter **Trashed** → voucher muncul → **Restore**.
5. Verifikasi lagi: **Harapan:** valid kembali.

### A10 Voucher terpakai terkunci

Prasyarat: C1 sudah dikerjakan.

1. Buka voucher V-UMUM (yang dipakai C1) di admin.
2. **Harapan:**
   - status `Terpakai` (badge hijau);
   - status tidak bisa diubah kembali (disabled);
   - kolom **Terpakai** (used_at) terisi - aktifkan kolom lewat menu kolom bila tersembunyi;
   - relasi ke pendaftaran pemakai terlihat (bila tidak ada di UI, cek DB: `SELECT used_by_registration_id FROM vouchers WHERE code='<kode>';`).

### A11 Filter, pencarian, badge

1. Filter **Status** = Tersedia / Terpakai / Batal: hasil harus konsisten.
2. Filter **Trashed**: hanya voucher terhapus.
3. Cari kode V-UMUM lewat kotak pencarian; klik ikon copy pada kolom Kode → paste di catatan, harus sama.
4. Perhatikan warna badge: Tersedia abu, Terbit biru, Terpakai hijau, Batal merah.
5. (Bila ada filter relawan/batch) uji filter relawan dengan Relawan QA.

---

## B. Verifikasi voucher publik (API)

Template perintah (ganti `<domain>`, `<KODE>`, `<edisi>`):

```bash
D=https://<domain>
curl -s -X POST $D/api/vouchers/verify \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"<KODE>","edition":"<edisi>"}'
```

Batas: 10 percobaan/menit per IP. Jangan mengulang terlalu cepat, atau kena 429 sendiri.

### B1 Voucher valid (V-UMUM)

```bash
curl -s -X POST $D/api/vouchers/verify -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"<kode V-UMUM>","edition":"<slug Edisi Murah>"}'
```

**Harapan:** HTTP 200, `success=true`, `message` "Voucher valid.", `data` **hanya** berisi `code`, `status`, `expired_at`, `price_category_slug`. Tidak ada nama/HP relawan atau peserta. Ulangi tanpa `edition` → juga valid.

### B2 Normalisasi input

```bash
curl -s -X POST $D/api/vouchers/verify -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":" <kode v-umum huruf kecil> ","edition":"<slug Edisi Murah>"}'
```

**Harapan:** tetap 200 valid (trim + uppercase).

### B3 Kode tidak dikenal

```bash
curl -s -X POST $D/api/vouchers/verify -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"QAXXX1","edition":"<slug Edisi Murah>"}'
```

**Harapan:** HTTP 422, pesan "Kode voucher tidak ditemukan".

### B4 Voucher terpakai

Prasyarat: C1. Verifikasi kode V-UMUM lagi.
**Harapan:** HTTP 422, pesan "Voucher sudah digunakan".

### B5 Voucher dibatalkan (V-BATAL)

**Harapan:** HTTP 422, pesan "Voucher sudah dibatalkan".

### B6 Voucher kedaluwarsa (V-EXP)

**Harapan:** HTTP 422, pesan "Voucher sudah kedaluwarsa".

### B7 Edisi tidak cocok (V-REG untuk Edisi Lain)

```bash
... -d '{"code":"<kode V-REG>","edition":"<slug Edisi Lain>"}'
```

**Harapan:** HTTP 422, pesan "Voucher tidak berlaku untuk edisi ini".

### B8 Nominal kurang (V-KURANG)

```bash
... -d '{"code":"<kode V-KURANG>","edition":"<slug Edisi Murah>"}'
```

**Harapan:** HTTP 422, pesan "Nominal voucher tidak mencukupi untuk edisi ini".

### B9 Voucher soft-deleted

Pakai kode **V-HAPUS** saat masih terhapus (sebelum restore di A9).
**Harapan:** HTTP 422 "Kode voucher tidak ditemukan".

### B10 Rate limit

```bash
for i in $(seq 1 11); do
  curl -s -o /dev/null -m 20 -w "%{http_code}\n" -X POST $D/api/vouchers/verify \
    -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d '{"code":"QAXXX1"}'
done
```

**Harapan:** 10 pertama 422, ke-11 **429**.
Jika muncul `000`/timeout (server tidak stabil), hasil tidak valid: ulangi saat server stabil, jangan catat gagal.

### B11 UX di halaman booking

1. Buka `/booking`.
2. Ketik kode voucher huruf kecil → otomatis jadi HURUF BESAR; tidak bisa lebih dari 6 karakter.
3. Klik **Cek voucher** dengan kode valid (V-CETAK) → pesan hijau sukses.
4. Ganti dengan kode salah → pesan merah spesifik.
5. Matikan internet lalu klik Cek voucher → muncul pesan gagal koneksi, tetapi form tidak rusak/permanen; nyalakan internet lagi.

---

## C. Pendaftaran tunggal dengan voucher

Semua lewat `/booking` (atau API `POST /api/register` dengan field `voucher_code`).

**Isian standar form `/booking`** (dipakai C dan E; ubah hanya yang disebut skenario):

| Field | Isi |
|---|---|
| Edisi | klik kartu edisi yang ditentukan skenario |
| Nama Lengkap | Nama peserta skenario |
| Nomor WhatsApp | HP skenario |
| Kecamatan Aktif | sembarang kecamatan aktif |
| Asal Peserta | Sekolah |
| Jenjang Pendidikan | SMA |
| Nama Sekolah | ketik `SMA QA` (atau pilih "Lainnya" lalu ketik) |
| NIK | kosong (tidak muncul untuk jenjang sekolah) |
| Alamat Lengkap | kosong |
| Email | kosong |
| Kode Voucher | sesuai skenario (opsional) |
| Tombol | **Konfirmasi Pendaftaran** |

> Untuk skenario yang butuh NIK: **Asal Peserta = Umum / Lembaga**, **Jenjang = UMUM** → field NIK dan Alamat muncul dan wajib.

### C1 Pendaftaran sukses dengan voucher (V-UMUM)

1. Isi form standar, Edisi = Edisi Murah, Nama/HP = Peserta E1 (atau nama QA baru), Kode Voucher = V-UMUM.
2. Klik Cek voucher → valid → **Konfirmasi Pendaftaran**.
3. **Harapan:**
   - halaman selesai menampilkan **kode pendaftaran**;
   - tidak ada permintaan pembayaran Midtrans/Snap;
   - di `/admin/registrations`: pendaftaran baru, `payment_status = success`, `payment_method = cash_voucher`, harga/total tidak berubah (voucher bukan diskon);
   - di `/admin/vouchers`: V-UMUM menjadi **Terpakai**, kolom Terpakai terisi;
   - di DB: `voucher_id` terisi, `used_by_registration_id` = id pendaftaran, dan ada baris di `voucher_uses`.
4. Catat kode pendaftaran dan kode voucher.

### C2 Voucher dipakai ulang

1. Isi form baru (peserta berbeda, mis. Peserta E2), voucher = kode C1 → Konfirmasi.
2. **Harapan:** ditolak 422 "Voucher sudah digunakan"; tidak ada pendaftaran baru; voucher tetap terpakai di pendaftaran pertama.

### C3 Voucher khusus edisi dipakai di edisi lain (V-REG ke Edisi Lain)

1. Form dengan Edisi Lain, voucher V-REG → Konfirmasi.
2. **Harapan:** ditolak 422 "Voucher tidak berlaku untuk edisi ini"; voucher tetap **Tersedia**.

### C4 Voucher kedaluwarsa / dibatalkan

1. Coba daftar dengan V-EXP → ditolak 422 "Voucher sudah kedaluwarsa".
2. Coba dengan V-BATAL → ditolak 422 "Voucher sudah dibatalkan".
3. **Harapan:** status voucher tidak berubah; tidak ada pendaftaran baru.

### C5 Nominal voucher kurang (V-KURANG)

1. Daftar di Edisi Murah dengan V-KURANG → Konfirmasi.
2. **Harapan:** ditolak 422 "Nominal voucher tidak mencukupi untuk edisi ini"; voucher tetap Tersedia.

### C6 Data pendaftaran tidak valid + voucher

1. Pakai satu V-CETAK sebagai voucher, tetapi kosongkan field wajib (mis. Nama Lengkap atau NIK untuk jenjang UMUM).
2. **Harapan:** 422 validasi field (merah di form); voucher **tetap Tersedia** (tidak ikut terpakai).

### C7 Voucher + identitas masih pending

1. Daftar **tanpa voucher** dengan Identitas X (form standar) → sampai halaman pembayaran (jangan bayar). Catat kode lama.
2. Daftar lagi **dengan voucher** (V-CETAK) memakai Identitas X yang sama.
3. **Harapan:** HTTP 409 berisi kode lama dan pesan agar pendaftaran lama diselesaikan/dibatalkan; voucher tetap Tersedia; tidak ada pendaftaran baru.

### C8 Voucher + identitas sudah lunas

1. Buat Identitas X sukses memakai voucher V-CETAK.
2. Daftar lagi dengan voucher V-CETAK lain memakai Identitas X.
3. **Harapan:** HTTP 409 + kode lama + `payment_status`; voucher baru tetap Tersedia.

### C9 Double submit

1. Dua tab (normal + incognito), isi form identik + voucher sama (V-CETAK).
2. Klik Konfirmasi hampir bersamaan.
3. **Harapan:** hanya satu pendaftaran dibuat dan voucher terpakai tepat sekali; tab lain mendapat respons duplikat/voucher yang wajar, **bukan 500**.

### C10 Voucher untuk Edisi Lain

1. Daftar di Edisi Lain dengan voucher umum (V-CETAK).
2. **Harapan:** berhasil (voucher tanpa batas edisi berlaku di semua edisi).

### C11 Tampilan selesai

Setelah sukses:
- halaman selesai menampilkan kode pendaftaran;
- tidak ada permintaan pembayaran Midtrans/Snap untuk pendaftaran voucher.

### C12 Voucher tetap terpakai setelah pendaftaran dihapus

1. Soft delete pendaftaran C1 di `/admin/registrations` (Delete).
2. Verifikasi voucher V-UMUM (B4) dan coba pakai lagi.
3. **Harapan:** voucher tetap **Terpakai**, tidak bisa dipakai ulang.

---

## D. Halaman relawan dan bulk register

Prasyarat: relawan QA dari 1.3.

### D1 Login relawan

1. Buka `/relawan` → form login (**Nomor HP Relawan**, **PIN Relawan**).
2. Isi `6281200000001` + PIN `123456` → Masuk.
   **Harapan:** berhasil; nama relawan tampil; daftar voucher tampil.
3. Logout/refresh → login dengan HP `6289999999999` + PIN apa saja.
   **Harapan:** 401 "PIN salah" (bukan "nomor tidak terdaftar" - jangan bocorkan apakah HP terdaftar).
4. Login HP benar + PIN salah → juga "PIN salah".

### D2 Lockout PIN

1. Logout, lalu masukkan PIN salah 5 kali.
   **Harapan:** lima percobaan pertama tetap pesan "PIN salah".
2. Percobaan ke-6, masukkan **PIN benar**.
   **Harapan:** HTTP 423 "PIN terkunci sementara. Coba lagi nanti." (termasuk untuk PIN benar).
3. Buka kunci dengan salah satu cara:
   - tunggu 15 menit, atau
   - admin: `/admin/users` → edit Relawan QA → isi **PIN relawan** baru → Simpan (ini juga mereset hitungan salah).
4. Login dengan PIN baru/benar.
   **Harapan:** berhasil.

### D3 Daftar voucher relawan

1. Admin: `/admin/vouchers` → buat 2 voucher baru dengan **Relawan pemegang = Relawan QA** (V-RELAWAN-1 dan V-RELAWAN-2).
2. Pakai salah satunya untuk pendaftaran sukses (atau tunggu dipakai di D4).
3. Login `/relawan` → daftar voucher.
4. **Harapan:**
   - hanya voucher milik Relawan QA;
   - maksimal 50 terbaru;
   - tiap item menampilkan kode, status, dan metadata (nominal, berlaku s.d., dipakai tanggal) bila ada;
   - **tidak ada** data pribadi peserta;
   - ringkasan di atas daftar menghitung Tersedia / Terpakai / Tidak aktif dengan benar.

### D4 Bulk 1 peserta

1. Login `/relawan` → form **Daftarkan peserta** → 1 baris:
   - Kode Voucher: salah satu V-CETAK
   - Nama Peserta: Peserta D4
   - Nomor WhatsApp: `6281299900021`
   - Kecamatan: sembarang
   - Kategori Pendaftaran: Edisi Murah
   - Jenjang: SMA
   - Asal Peserta: Sekolah → Nama Sekolah `SMA QA`
2. Submit.
3. **Harapan:** hasil per item `success=true` + kode pendaftaran; voucher menjadi Terpakai.

### D5 Bulk campuran

1. Tambah 3 baris: dua dengan V-CETAK valid, satu dengan voucher yang sudah terpakai/kode salah.
2. Submit.
3. **Harapan:** 2 sukses, 1 gagal dengan alasan spesifik (voucher); voucher gagal tetap Tersedia; item sukses tetap dibuat.

### D6 Idempotency (lewat API)

```bash
curl -s -X POST $D/api/vouchers/bulk-register \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"volunteer_phone":"6281200000001","pin":"123456","idempotency_key":"qa-d6-20261222",
       "registrations":[{"name":"Peserta D6","phone_number":"6281299900022","district_id":<ID>,
       "edition":"<slug Edisi Murah>","education_level":"SMA","institution_type":"SEKOLAH",
       "school_name":"SMA QA","voucher_code":"<kode V-CETAK>"}]}'
```

Cari `<ID>` kecamatan: `curl -s $D/api/districts | head -c 400`.

1. Jalankan sekali, catat hasil.
2. Jalankan lagi dengan key dan payload sama.
3. **Harapan:** respons kedua `message` "Hasil sebelumnya (idempoten)."; jumlah pendaftaran tidak bertambah; voucher tidak terpakai dua kali.

### D7 Key sama, payload berbeda

1. Jalankan lagi dengan `idempotency_key` sama tetapi nama/HP/voucher berbeda.
2. **Harapan saat ini:** sistem mengembalikan hasil cache lama (belum ada error `IDEMPOTENCY_KEY_REUSED`).
3. Catat apakah perilaku ini dapat diterima atau perlu diperbaiki.

### D8 Batas 50 item

Kirim `registrations` berisi 51 baris → **Harapan:** HTTP 422 (maksimal 50).

### D9 Duplikat identitas di bulk

1. Dua baris dengan NIK/HP+nama sama, voucher berbeda (dua V-CETAK).
2. **Harapan:** baris pertama sukses; baris kedua gagal dengan pesan identitas; voucher baris kedua tetap Tersedia.

### D10 Rate limit bulk

Kirim lebih dari 5 submit bulk dalam satu menit → **Harapan:** HTTP 429.

### D11 Koneksi putus saat submit

1. Submit bulk, lalu matikan koneksi tepat setelah submit.
2. Ulangi dengan key yang sama.
3. **Harapan:** tidak ada pendaftaran ganda; hasil sama seperti D6.

### D12 Tampilan HP

1. Buka `/relawan` di HP layar kecil.
2. **Harapan:** ringan dan bisa dipakai; error per baris mudah dibaca; tombol retry item gagal (bila tersedia) bekerja.

### D13 (Tambahan) Pendaftaran relawan mandiri + persetujuan admin

1. Di `/relawan`, klik tautan daftar relawan ("Daftar" / "Belum punya akun?").
2. Isi: Nama = `Relawan Mandiri QA`, Nomor HP = `6281200000002`, PIN = `654321` → Daftar.
3. Coba login dengan `6281200000002` + `654321`.
   **Harapan:** ditolak 403 "Akun relawan menunggu persetujuan admin."
4. Admin: `/admin/users` → edit user tersebut.
   **Harapan:** tombol header **Setujui relawan** muncul (karena PIN ada dan belum disetujui).
5. Klik **Setujui relawan** → konfirmasi.
6. Login lagi di `/relawan`.
   **Harapan:** berhasil.
7. (Tambahan) Coba daftar lagi dengan HP yang sama.
   **Harapan:** ditolak "Nomor HP sudah terdaftar."

---

## E. Aturan satu identitas satu pendaftaran

Identitas = NIK (bila diisi) **dan** HP + nama (selalu dicek).
Isian standar sama seperti bagian C. Untuk "sukses" cepat, gunakan voucher V-CETAK sebagai voucher kerja.

### E1 NIK sama, edisi berbeda

1. Daftar Edisi Murah, jenjang UMUM, NIK `3273010101010001` + data E1, dengan voucher → sukses.
2. Daftar Edisi Lain, NIK sama (nama/HP boleh sama), dengan voucher lain.
3. **Harapan:** ditolak (409 identitas). Edisi bukan bagian kunci identitas.

### E2 NIK sama, nama dan HP berbeda

1. Prasyarat: NIK E1 sudah terdaftar.
2. Daftar dengan NIK sama, nama `Orang Lain`, HP `6281299900099`.
3. **Harapan:** ditolak.

### E3 HP + nama sama, salah satu tanpa NIK

Pola a:
1. Daftar **tanpa NIK** (Asal Peserta Sekolah, jenjang SMA) dengan HP `6281299900003`, nama `Peserta E3` → sukses.
2. Daftar lagi dengan **NIK** `3273010101010003`, HP dan nama sama.
3. **Harapan:** ditolak karena `phone_name_hash` sama.

Pola b (identitas baru):
1. Daftar **dengan NIK** dulu (jenjang UMUM) → sukses.
2. Daftar lagi **tanpa NIK** tapi HP+nama sama.
3. **Harapan:** ditolak.

### E4 HP sama, nama berbeda

1. Daftar HP `6281299900004` nama `Nama Berbeda A` (tanpa NIK) → sukses.
2. Daftar HP sama nama `Nama Berbeda B`.
3. **Harapan:** boleh (dua pendaftaran berbeda).

### E5 Nama sama, HP berbeda

1. `Nama Sama` + HP `6281299900005` → sukses.
2. `Nama Sama` + HP `6281299900006`.
3. **Harapan:** boleh.

### E6 Normalisasi

1. **Nama:** daftar `Budi QA` → lalu daftar `  BUDI QA  ` (huruf kecil/spasi).
   **Harapan:** dianggap sama → ditolak.
2. **HP:** daftar `081299990007` → lalu `6281299900007` → lalu `+62 812-9999-0007`.
   **Harapan:** semuanya dianggap sama → ditolak.
3. **NIK:** kirim lewat API dengan spasi di awal/akhir:
   ```bash
   curl -s -X POST $D/api/register -H 'Accept: application/json' -H 'Content-Type: application/json' \
     -d '{"district_id":<ID>,"education_level":"UMUM","institution_type":"UMUM","edition":"<edisi>","name":"Peserta E6","phone_number":"6281299900008","nik":" 3273010101010008 ","address":"Jl QA","school_name":"QA"}'
   ```
   Catat: bila ditolak validasi `digits:16`, itu perilaku yang wajar (bukan bug) karena NIK ber-spasi tidak valid.

### E7 Pending belum kedaluwarsa

1. Daftar pending **tanpa voucher** dengan identitas Y, edisi Edisi Murah, jenjang SMA, Sekolah `SMA QA` (sampai halaman bayar, jangan bayar). Catat kode lama.
2. Isi form **persis sama** (edisi, jenjang, sekolah, nama, HP) lalu submit lagi.
3. **Harapan:** HTTP 200 `duplicate=true` + data pendaftaran lama (kode lama); tidak ada halaman/baris baru; halaman bayar lama masih bisa dilanjutkan.

### E8 Pending sudah lewat expiry

1. Pakai pendaftaran pending E7. Tunggu melewati jendela 60 menit, atau (dengan akses server) set deadline lampau di DB.
2. Coba daftar lagi **sebelum** job berjalan → masih ditolak.
3. Jalankan `php artisan registrations:expire-unpaid` (atau tunggu ≤10 menit job terjadwal).
4. **Harapan setelah job:** pendaftaran lama `canceled`, halaman/kuota dilepas, identitas bisa dipakai daftar baru.
   Tanpa akses server: tandai `[~]`.

### E9 Sudah lunas

1. Buat identitas sukses (voucher).
2. Daftar lagi tanpa voucher.
3. **Harapan:** HTTP 409, `errors.identity`, `data.registration_code` = kode lama, `data.payment_status = success`; UI menampilkan pesan jelas.

### E10 Perlu tinjau pembayaran

1. Admin/DB: ubah status pendaftaran lama menjadi `payment_exception_needs_review`.
2. Daftar lagi dengan identitas yang sama.
3. **Harapan:** 409 + kode lama + pesan menghubungi admin.

### E11 Status gagal (`failed`)

1. Admin/DB: set pendaftaran lama `failed`.
2. Daftar lagi.
3. **Harapan:** boleh daftar baru.

### E12 Status batal (`canceled`)

1. Admin: set pendaftaran lama `canceled`.
2. Daftar lagi.
3. **Harapan:** boleh daftar baru.

### E13 Soft delete lalu restore

1. Soft delete pendaftaran lama di admin → identitas bebas.
2. Daftar baru dengan identitas sama → sukses.
3. Restore pendaftaran lama di admin (filter Trashed → Restore).
4. **Harapan:** restore ditolak dengan pesan jelas karena identitas sudah dipakai (catat `[!]` bila tersimpan diam-diam atau 500).

### E14 Admin membuat duplikat

1. `/admin/registrations` → **New**.
2. Isi NIK/HP+nama milik pendaftaran yang masih blocking.
3. Simpan.
4. **Harapan:** validation error pada field nama berisi kode pendaftaran lama; tidak ada baris baru.

### E15 Admin mengedit menjadi duplikat

1. Edit pendaftaran A → ubah NIK/HP+nama menjadi milik B yang masih blocking → Simpan.
2. **Harapan:** ditolak dengan pesan jelas, bukan 500 dan bukan tersimpan diam-diam.
   Bila 500 → catat `[!]` bug.

### E16 Pendaftaran komunitas

1. Di `/booking`, pilih **Asal Peserta = Komunitas**, pilih komunitas + periode (bila katalog tersedia).
2. Daftar dengan identitas yang sudah ada.
3. **Harapan:** ditolak dengan aturan identitas yang sama.
   Bila komunitas tidak tersedia di program ini → `[~]`.

### E17 Submit bersamaan

1. Dua tab/device mengirim identitas sama (edisi berbeda) hampir bersamaan.
2. **Harapan:** satu sukses; yang lain mendapat pesan duplikat/409 atau menunggu; tidak ada 500; tidak ada dua baris blocking dengan identitas sama.

### E18 Lintas program (diharapkan boleh)

1. Setelah E1 di bageur, daftarkan NIK `3273010101010001` yang sama di gemma449 (dan jejaka500).
2. **Harapan:** keduanya boleh, karena database tiap program terpisah (aturan lintas program belum diberlakukan).

### E19 Duplikat lama (opsional, butuh DB)

```sql
SELECT nik_hash, COUNT(*) FROM registrations WHERE nik_hash IS NOT NULL GROUP BY nik_hash HAVING COUNT(*) > 1;
```

**Harapan:** baris lama dengan NIK sama hanya punya satu pemegang hash; sisanya NULL, tanpa error.

### E20 Late settlement (butuh DB/admin)

1. Pendaftaran lama dibatalkan/expired.
2. Identitas dipakai pendaftaran baru.
3. Simulasikan pembayaran lama masuk sukses (admin/DB).
4. **Harapan:** status lama menjadi `payment_exception_needs_review` tanpa memegang hash; admin menyelesaikan kasusnya; tidak ada 500.

---

## F. Interaksi voucher × identitas

### F1 Voucher kedua untuk identitas yang sama (bug asal)

1. Voucher V1 dipakai Peserta X sampai sukses (pakai V-CETAK).
2. Coba daftar lagi dengan voucher V2 (V-CETAK lain) memakai identitas X.
3. **Harapan:** ditolak 409; **V2 tetap `Tersedia`** (tidak hangus).

### F2 Pendaftaran voucher dibatalkan

1. Batalkan pendaftaran sukses ber-voucher di admin (`payment_status` → canceled).
2. Daftar lagi dengan identitas sama → **Harapan:** boleh (identitas dilepas).
3. Cek voucher → **Harapan:** tetap `Terpakai` (tidak kembali Tersedia).

### F3 Bulk dengan voucher terpakai

1. Baris bulk memakai voucher yang sudah terpakai, plus satu baris valid.
2. **Harapan:** item gagal dengan pesan voucher; voucher tidak berubah; item lain tetap diproses.

### F4 Verifikasi voucher identitas terdaftar

1. Verifikasi voucher valid (B1) → sukses.
2. Coba daftar dengan identitas yang sudah terdaftar memakai voucher itu.
3. **Harapan:** verify boleh sukses (voucher memang valid), tetapi pendaftaran ditolak dan voucher **tidak terpakai**.

---

## G. Pemeriksaan data (opsional, butuh DB)

Jalankan di server/DB program yang diuji (phpMyAdmin, TablePlus, atau `mysql`).

### G1 Hash konsisten dengan status

```sql
SELECT payment_status, deleted_at IS NOT NULL AS soft_deleted,
       COUNT(*) AS total,
       SUM(nik_hash IS NOT NULL OR phone_name_hash IS NOT NULL) AS punya_hash
FROM registrations
GROUP BY payment_status, soft_deleted;
```

**Harapan:** hanya `pending`, `success`, `payment_exception_needs_review` yang (umumnya) punya hash; `canceled`/`failed`/soft-deleted tidak.

### G2 Unique index ada

```sql
SHOW INDEX FROM registrations WHERE Key_name IN
  ('registrations_nik_hash_unique','registrations_phone_name_hash_unique');
```

**Harapan:** dua index unik muncul.

### G3 Tidak ada hash ganda

```sql
SELECT nik_hash, COUNT(*) FROM registrations
WHERE nik_hash IS NOT NULL GROUP BY nik_hash HAVING COUNT(*) > 1;
SELECT phone_name_hash, COUNT(*) FROM registrations
WHERE phone_name_hash IS NOT NULL GROUP BY phone_name_hash HAVING COUNT(*) > 1;
```

**Harapan:** kosong.

### G4 Audit voucher

```sql
SELECT v.code, v.status, v.used_by_registration_id, vu.registration_id
FROM vouchers v LEFT JOIN voucher_uses vu ON vu.voucher_id = v.id
WHERE v.status = 'terpakai';
```

**Harapan:** setiap voucher terpakai punya pendaftaran dan baris audit yang cocok.

### G5 Pendaftaran voucher

```sql
SELECT COUNT(*) FROM registrations
WHERE voucher_id IS NOT NULL AND payment_method <> 'cash_voucher';
```

**Harapan:** 0.

### G6 Migrasi sudah jalan

```sql
SELECT migration FROM migrations WHERE migration LIKE '%add_identity_hashes%';
```

**Harapan:** satu baris `2026_12_22_030000_add_identity_hashes_to_registrations_table`.

---

## H. Di luar cakupan / celah yang diketahui

- Identitas lintas program (bageur ↔ gemma449 ↔ jejaka500) belum diberlakukan karena database masih terpisah.
- Tidak ada override duplikat untuk admin pada versi ini.
- Prefill form dan diskon peserta lama adalah fitur terpisah.
- Voucher tidak punya aksi khusus "Batalkan" di UI; pembatalan lewat Edit → Status = Batal.
- Status `terbit` (`markAsIssued`) tidak dipanggil di alur mana pun.
- Cetak/export voucher dan retry per item bulk perlu dikonfirmasi apakah sudah tersedia di UI.
- Idempotency bulk belum membedakan payload berbeda untuk key yang sama.
- Reset database dilakukan nanti setelah program stabil.
- Workflow GitHub Actions lama masih merah karena billing; CI/CD sebenarnya berjalan di CircleCI.

---

## Lembar hasil

Isi satu kolom per domain: `L` lulus, `G` gagal, `B` blocked/tidak bisa diuji. Catatan untuk kegagalan (langkah, harapan vs terjadi, jam, screenshot).

| ID | bageur | gemma449 | jejaka500 | Catatan |
|---|---|---|---|---|
| A1 | | | | |
| A2 | | | | |
| A3 | | | | |
| A4 | | | | |
| A5 | | | | |
| A6 | | | | |
| A7 | | | | |
| A8 | | | | |
| A9 | | | | |
| A10 | | | | |
| A11 | | | | |
| B1 | | | | |
| B2 | | | | |
| B3 | | | | |
| B4 | | | | |
| B5 | | | | |
| B6 | | | | |
| B7 | | | | |
| B8 | | | | |
| B9 | | | | |
| B10 | | | | |
| B11 | | | | |
| C1 | | | | |
| C2 | | | | |
| C3 | | | | |
| C4 | | | | |
| C5 | | | | |
| C6 | | | | |
| C7 | | | | |
| C8 | | | | |
| C9 | | | | |
| C10 | | | | |
| C11 | | | | |
| C12 | | | | |
| D1 | | | | |
| D2 | | | | |
| D3 | | | | |
| D4 | | | | |
| D5 | | | | |
| D6 | | | | |
| D7 | | | | |
| D8 | | | | |
| D9 | | | | |
| D10 | | | | |
| D11 | | | | |
| D12 | | | | |
| D13 | | | | |
| E1 | | | | |
| E2 | | | | |
| E3 | | | | |
| E4 | | | | |
| E5 | | | | |
| E6 | | | | |
| E7 | | | | |
| E8 | | | | |
| E9 | | | | |
| E10 | | | | |
| E11 | | | | |
| E12 | | | | |
| E13 | | | | |
| E14 | | | | |
| E15 | | | | |
| E16 | | | | |
| E17 | | | | |
| E18 | | | | |
| E19 | | | | |
| E20 | | | | |
| F1 | | | | |
| F2 | | | | |
| F3 | | | | |
| F4 | | | | |
| G1 | | | | |
| G2 | | | | |
| G3 | | | | |
| G4 | | | | |
| G5 | | | | |
| G6 | | | | |
