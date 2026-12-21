# Sinkronisasi Data Sekolah SD/SMP/SMA (BAGEUR, GEMMA449, JEJAKA500)

- Tanggal: 21 Desember 2026
- Cakupan repo: `bageur`, `gemma449`, `jejaka500` (superapp `jejak-tulisan-qu`)
- Status: disetujui untuk masuk perencanaan

## 1. Latar belakang

Audit produksi (21 Des 2026, lewat API publik tiap app dan pembanding sumbernya) menemukan:

| App | Wilayah | Kecamatan | SD | SMP | SMA | Temuan |
|---|---|---|---|---|---|---|
| jejaka500 | DKI Jakarta | 44/44 | 2.616 tersimpan (2.560 tampil) | 1.043 | 456 | Cocok 100% per kecamatan dengan API nasional. 3 kecamatan >100 SD sehingga 56 tidak tampil karena `limit(100)`. Hanya 3 jenjang. |
| gemma449 | Kab. Sumedang | 26/26 + 1 kecamatan uji | 482 SD + 46 MI = 528 | 137 SMP + 59 MTs = 196 | 30 SMA + 77 SMK + 27 MA = 134 | Inventaris resmi 858 satuan sudah dipetakan penuh, tetapi ada district uji "Uji Order Garut" (id 27, 0 sekolah) dan 50 sekolah tanpa NPSN. |
| bageur | Kota Bandung | 30/30 | 482 (API nasional: 818) | 269 (API: 236) | 134 (API: 134) | Open Data Bandung hanya ~59% SD dibanding API nasional; data 2020–2024 tanpa filter tahun. `DatabaseSeeder` memanggil seeder destruktif ber-default provinsi DKI. |

Semua kecamatan sudah terwakili, tetapi kelengkapan per sekolah belum merata dan beberapa proses berisiko menimpa data.

## 2. Tujuan

1. Setiap peserta dapat menemukan nama sekolahnya di salah satu dari tiga jenjang form (SD/SMP/SMA), termasuk jenis MI, MTs, MA, dan SMK.
2. Data tidak duplikat (utamakan NPSN), tidak menimpa koreksi admin secara diam-diam, dan bisa di-refresh berkala.
3. Tersedia laporan yang bisa diaudit setiap kali sinkronisasi berjalan.

Kriteria sukses:
- bageur: katalog SD mencakup gabungan Open Data + API nasional (minimal ~818 SD unik), SMP dan SMA tidak berkurang.
- gemma449: tidak ada district "Uji Order Garut"; katalog tetap 858+ sekolah Sumedang.
- jejaka500: semua sekolah per kecamatan dapat tampil (tidak terpotong `limit(100)`).
- Semua test Pest lulus di ketiga app.

## 3. Non-goals

- Menambah jenjang eksplisit di form (tetap SD/SMP/SMA/UMUM).
- SLB (dikecualikan atas keputusan pengguna).
- Frontend baru (komponen `SearchableSchoolSelect` sudah menyaring di klien).
- Integrasi `apiindonesia.id` (API key kosong di ketiga app).

## 4. Keputusan

- Form tetap 3 jenjang; semua jenis sekolah dipetakan ke jenjang setara.
- Gabungkan semua sumber yang tersedia, dedupe berdasarkan NPSN.
- Refresh lewat cron bulanan di server.
- SLB dikecualikan.
- District uji "Uji Order Garut" dihapus (dengan penjagaan).
- Pendekatan implementasi: service + command `school:sync` per app.

## 5. Desain

### 5.1 Arsitektur (per app)

- `config/services.php` → blok `school_sources`:
  - `province_code` (mis. `020000`),
  - `city` (filter `kabupaten_kota`, null untuk DKI yang sudah satu provinsi),
  - `open_data` (URL CSV per jenjang; hanya bageur),
  - `local_json` (path relatif JSON inventaris; hanya gemma449),
  - `per_page` (default 1000 untuk API nasional).
- `app/Services/SchoolCatalogSynchronizer.php` → orkestrasi: ambil sumber, normalisasi, dedupe, upsert, laporan.
- `app/Console/Commands/SyncSchoolCatalog.php` → signature `school:sync {--dry-run} {--prune} {--refresh}`.
- `database/seeders/SchoolSuggestionSeeder.php` → mendelegasikan ke synchronizer; tidak ada logika sumber sendiri.
- `app/Http/Controllers/Api/SchoolOptionController.php` → `limit(100)` menjadi `limit(500)`.
- bageur: `ImportBandungSchools` dan tesnya digantikan oleh `school:sync`; `DatabaseSeeder` tidak lagi memanggil seeder destruktif.

### 5.2 Sumber data per app

| App | Wilayah | Sumber |
|---|---|---|
| bageur | Kota Bandung (`020000`) | Open Data Bandung SD & SMP (resmi) + API nasional `sd/smp/sma/smk` difilter `kabupaten_kota = Kota Bandung` |
| gemma449 | Kab. Sumedang (`020000`) | Inventaris lokal `database/data/sumedang_schools.json` + API nasional `sd/smp/sma/smk` difilter `Kab. Sumedang` |
| jejaka500 | DKI Jakarta (`010000`) | API nasional `sd/smp/sma/smk` (tanpa filter kota) |

Endpoint `mi/mts/ma` pada API nasional kosong; madrasah hanya berasal dari inventaris lokal Sumedang. SLB tidak diambil.

### 5.3 Normalisasi dan pemetaan jenjang

- Nama: trim dan rapikan spasi.
- Jenjang sumber → jenjang form:
  - `SD`, `MI` → `SD`
  - `SMP`, `MTS` → `SMP`
  - `SMA`, `MA`, `SMK` → `SMA`
  - `SLB` atau tidak dikenal → dilewati dan dihitung di laporan.
- Kecamatan: buang prefix `Kec.`, slugkan, cocokkan dengan `districts.name` yang di-slug. Baris tanpa kecamatan cocok dilaporkan (tidak dibuang diam-diam).
- NPSN: string di-trim; leading zero dipertahankan.
- Nama ternormalisasi memakai `App\Support\SchoolNameNormalizer` yang sudah dipakai model.

### 5.4 Dedupe dan upsert

Untuk setiap record hasil gabungan:

1. Dedupe antar-sumber dengan kunci NPSN (jika ada); jika tidak ada, `jenjang + kecamatan + nama ternormalisasi`.
2. Prioritas field: sumber resmi lokal (Open Data Bandung / inventaris Sumedang) > API nasional. NPSN, alamat, dan koordinat diisi dari sumber mana pun yang punya.
3. Cari baris existing di database:
   - pertama berdasarkan NPSN,
   - lalu berdasarkan `district_id + education_level + school_name_normalized`.
4. Jika tidak ada → insert.
5. Jika ada → isi field yang kosong saja. Dengan `--refresh`, perbarui nama/NPSN/alamat/koordinat, tetapi **jangan** ubah nama jika kombinasi unik `(district_id, education_level, name)` sudah dipakai baris lain; catat sebagai konflik di laporan.
6. Konflik jenjang untuk NPSN yang sama (mis. satu sumber bilang SD, lain SMP) → pakai sumber prioritas tertinggi dan laporkan.

Catatan skema: `school_suggestions` memiliki unique index `(district_id, education_level, name)` dan kolom `school_name_normalized`, `npsn`, `address`, `latitude`, `longitude`.

### 5.5 Semantik opsi

- Default (tanpa opsi): hanya insert + isi field kosong. Tidak pernah menghapus.
- `--dry-run`: seluruh proses dijalankan tanpa menulis ke database.
- `--refresh`: timpa field dengan nilai sumber (dengan penjagaan konflik di 5.4).
- `--prune`: hapus baris yang tidak lagi ada di himpunan hasil gabungan. Wajib dicetak peringatan bahwa ini juga dapat menghapus entri yang ditambahkan admin.
- Upsert dilakukan per batch (500 baris) dalam transaksi.

### 5.6 Error handling

- Sumber gagal (timeout/HTTP error) → sumber dilewati, data lama tidak disentuh, `Log::warning` + baris di laporan.
- Exit code gagal hanya jika **semua** sumber gagal; sebagian gagal tetap exit 0 dengan peringatan.
- Respons API yang formatnya berubah (field hilang) → baris dilewati dan dihitung, bukan exception.
- Batas halaman (mis. 200 halaman) untuk mencegah loop tak berujung.

### 5.7 Laporan

Tabel ringkas di output command:

- per sumber: jumlah baris terbaca / gagal;
- per jenjang: insert, update, dilewati (jenjang tidak dikenal, tanpa kecamatan, konflik);
- per kecamatan: total akhir per jenjang;
- duplikat NPSN yang digabung;
- konflik jenjang/nama.

Ringkasan yang sama ditulis ke log Laravel.

### 5.8 Endpoint autocomplete

`SchoolOptionController` tetap memfilter `district_id` + `education_level`, tetapi limit dinaikkan ke 500 agar seluruh sekolah per kecamatan/jenjang tampil (maksimum saat ini ~130). Tidak ada perubahan kontrak API.

### 5.9 Cleanup district uji

Migration terjaga di gemma449:

- hanya menghapus district dengan nama `Uji Order Garut`,
- jika `school_suggestions` untuk district itu kosong **dan** tidak ada `registrations.district_id` yang mereferensikannya,
- idempoten dan aman di-rollback (tidak ada data yang bisa dipulihkan otomatis; guard memastikan tidak ada yang terhapus jika masih dipakai).

### 5.10 Testing

Pest feature test per app dengan `Http::fake` dan fixture CSV/JSON:

1. Merge dua sumber dan dedupe berdasarkan NPSN.
2. Mapping MI→SD, MTs→SMP, MA/SMK→SMA; SLB dilewati.
3. Non-destruktif: data lama tetap ada tanpa `--prune`.
4. `--prune` menghapus baris yang tidak ada di sumber.
5. `--dry-run` tidak menulis apa pun.
6. NPSN kosong → fallback nama ternormalisasi.
7. Sumber gagal → data lama utuh dan exit code sesuai aturan.
8. Konflik nama unik tidak menimpa baris lain.
9. Controller mengembalikan 120 opsi (bukan 100) saat tersedia 120.

Dijalankan dengan `php artisan test --compact` dan `vendor/bin/pint --dirty --format agent`.

### 5.11 Deployment dan cron

1. Implementasi + tes di masing-masing repo, PR terpisah, lalu merge.
2. Bump pointer submodule `apps/bageur`, `apps/gemma449`, `apps/jejaka500` di `jejak-tulisan-qu`, commit, push.
3. Deploy lewat pipeline CircleCI yang sudah ada.
4. Setelah deploy, jalankan `school:sync` sekali di produksi, lalu verifikasi lewat API produksi.
5. Daftarkan cron bulanan via cPanel (contoh, jam berbeda per app):
   - `17 3 1 * * /usr/local/bin/ea-php84 /home/permatat/followtheline.id/bageur/api/artisan school:sync >> /home/permatat/logs/school-sync-bageur.log 2>&1`
   - `27 3 1 * * ... gemma449 ...`
   - `37 3 1 * * ... jejaka500 ...`
   - Path PHP CLI dan `artisan` diverifikasi dulu di server.

## 6. Risiko dan mitigasi

| Risiko | Mitigasi |
|---|---|
| Sumber API berubah/hilang | Data lama tidak dihapus; laporan + log; `--prune` opt-in. |
| Union memuat sekolah yang sudah tutup | Review laporan berkala; `--prune` setelah sumber terverifikasi. |
| Nama ganda beda penulisan | Dedupe pakai NPSN dan `school_name_normalized`; unique index dijaga. |
| Cron berjalan saat deploy setengah jadi | Cron bulanan di luar jendela deploy; command idempoten. |
| Menghapus data admin | Default non-destruktif; `--prune` mencetak peringatan. |

## 7. Pertanyaan terbuka

Tidak ada.
