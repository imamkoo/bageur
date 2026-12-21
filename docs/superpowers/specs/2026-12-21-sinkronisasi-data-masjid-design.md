# Sinkronisasi Katalog Masjid dari DMI + SIMAS — Design

Tanggal: 2026-12-21

## Tujuan dan cakupan

Peserta di bageur (Kota Bandung), gemma449 (Kabupaten Sumedang), dan jejaka500 (DKI Jakarta) dapat memilih kecamatan lalu memilih masjid dari katalog yang sinkron dengan data publik.

- **Sumber utama:** DMI live (`https://dmi.or.id/data-masjid/`) seluruh halaman provinsi.
  - bageur: provinsi 9, hanya Kota Bandung (30 kecamatan).
  - gemma449: provinsi 9, hanya Kabupaten Sumedang (26 kecamatan).
  - jejaka500: provinsi 6 (DKI Jakarta, 44 kecamatan).
- **Sumber pelengkap khusus gemma449:** SIMAS Kemenag (`https://simas.kemenag.go.id`), hanya untuk kecamatan yang tidak tercakup DMI. Data live menunjukkan DMI mencakup 16/26 kecamatan; 10 kecamatan kosong: Buahdua, Cimalaka, Cisarua, Jatigede, Rancakalong, Sumedang Utara, Surian, Tanjungkerta, Tanjungmedar, Ujung Jaya.
- Kegagalan sumber apa pun setelah retry membatalkan sync tanpa menulis database.
- API `/api/mosques` dan frontend dinaikkan batasnya dari 25 menjadi 500 agar seluruh masjid per kecamatan tampil (maksimum per kecamatan saat ini < 300).

## Arsitektur

- `App\Services\MosqueCatalogSynchronizer` mengorkestrasi fetch, dedupe, perencanaan upsert, prune, dan statistik.
- `App\Services\Mosques\DmiMosqueSource` crawl DMI, filter kota, petakan kecamatan, retry/backoff, validasi total baris/halaman.
- `App\Services\Mosques\SimasMosqueSource` resolve kabupaten, daftar kecamatan, lalu panggil endpoint profil masjid per kecamatan fallback.
- `App\Services\Mosques\MosqueDistrictMatcher` mencocokkan nama kecamatan secara kompak (`Setiabudi` = `Setia Budi`, `Ujungjaya` = `Ujung Jaya`), alias eksplisit (mis. `Tanjung Priuk` → `Tanjung Priok`), dan override kode DMI (`M-46430` → Sumedang Selatan).
- Command `mosque:sync {--dry-run} {--prune} {--refresh}`; cron bulanan per aplikasi.

## Aturan data

- DMI: kunci `dmi_code`; pulihkan baris soft-deleted dengan kode sama; duplikat kode berbeda dengan nama + alamat sama digabung.
- SIMAS: kunci `external_ids.simas_card`; `source=simas`, `dmi_code=null`; nama sama kartu berbeda tetap terpisah.
- Tanpa `--refresh`: hanya isi field kosong. Dengan `--refresh`: timpa field sumber yang berubah; reset `is_verified` jika data sumber berubah; `is_active` admin dipertahankan.
- `--prune`: soft delete hanya baris `source=dmi`/`source=simas` yang tidak ada di hasil sumber; `source=manual` tidak pernah disentuh.
- Invarian SIMAS: baris SIMAS di kecamatan yang sudah tercakup DMI dikeluarkan dari katalog aktif otomatis; dipulihkan/di-upsert lagi bila kecamatan kembali tanpa DMI.
- Baris dengan kecamatan tidak terpetakan tidak disimpan dan dihitung `unmapped_district`.

## API, UI, testing, operasional

- Backend `MosqueController` validasi `limit` max 500; frontend meminta `limit: 500`; label bantuan tidak lagi mengklaim semua data DMI.
- Tes fitur: filter kota, pemetaan kecamatan/alias, paginasi DMI/SIMAS, kegagalan sumber tanpa partial write, default vs `--refresh`/`--prune`, restore soft-delete, invarian SIMAS, dry-run, limit API 500.
- Deploy: merge ke main tiap repo, deploy backend+frontend, one-time `mosque:sync --refresh --prune` di produksi, verifikasi semua kecamatan, pasang cron bulanan `mosque:sync`.
