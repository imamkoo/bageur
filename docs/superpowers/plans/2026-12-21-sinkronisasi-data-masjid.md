# Sinkronisasi Katalog Masjid — Implementation Plan

**Goal:** Semua kecamatan di bageur, gemma449, dan jejaka500 memiliki katalog masjid aktif dari DMI (plus SIMAS untuk 10 kecamatan Sumedang yang kosong di DMI), dengan endpoint/UI limit 500.

**Architecture:** `MosqueCatalogSynchronizer` + source `DmiMosqueSource`/`SimasMosqueSource` + `MosqueDistrictMatcher` + command `mosque:sync`. Fetch penuh tervalidasi sebelum satu transaksi tulis.

**Tech Stack:** Laravel 13, PHP 8.4, Pest, React/TypeScript (Vite).

## Global Constraints

- Jangan menyentuh perubahan pengguna yang tidak terkait di worktree asal.
- SIMAS hanya dipakai gemma449 dan hanya untuk kecamatan tanpa entri DMI.
- Source manual tidak pernah dihapus; prune default off; refresh default off.
- Limit endpoint/frontend masjid = 500.
- Sync gagal tidak boleh menulis sebagian.

## Tasks

### Task 1: Kontrak bersama dan tes inti (bageur)
- Files: create `backend/app/Services/Mosques/MosqueDistrictMatcher.php`, `DmiMosqueSource.php`, `SimasMosqueSource.php`, `backend/app/Services/MosqueCatalogSynchronizer.php`, `backend/app/Console/Commands/SyncMosqueCatalog.php`, `backend/tests/Feature/Commands/MosqueSyncTest.php`, `backend/tests/Feature/Api/MosqueOptionLimitTest.php`.
- Tulis tes gagal dulu untuk: filter kota DMI, pemetaan kompak/alias/override, dedupe + restore, default vs refresh/prune, kegagalan sumber, dry-run, limit 500.
- Implementasi minimal sampai hijau; jalankan `php artisan test --filter='Mosque'` dan seluruh suite bageur.

### Task 2: Port backend + config ke gemma449 dan jejaka500
- Copy kelas/tes dengan config kota dan alias masing-masing; tambah fallback SIMAS untuk gemma449.
- Tes gemma449 mencakup: SIMAS hanya untuk kecamatan uncovered, kab/kecamatan resolution, paginasi SIMAS, invariant cleanup, kegagalan SIMAS membatalkan seluruh sync.
- Tes jejaka500 mencakup alias DKI (`Tanjung Priuk`, `Kb. Jeruk`, `Grogol Perambutan`) dan cakupan 44 kecamatan.
- Jalankan suite tes relevan di kedua repo.

### Task 3: Frontend trio
- Modify `frontend/src/pages/BookingPage.tsx` di tiap app: `limit: 500`; label/helper/empty text netral "katalog masjid" (tidak mengklaim DMI saja).
- Verifikasi `npm run build` (atau `tsc -b && vite build`).

### Task 4: Review, commit, deploy, produksi
- Self-review diff ketiga branch; commit terpisah per repo.
- Push, buat/merge PR tiap repo ke main.
- Deploy backend+frontend ketiga app; jalankan `mosque:sync --dry-run`, lalu `mosque:sync --refresh --prune`.
- Verifikasi `/api/mosques` per kecamatan via API produksi: tidak ada kecamatan kosong; cek jumlah dan sampling SIMAS di 10 kecamatan Sumedang.
- Pasang cron bulanan `mosque:sync` (dengan `-d memory_limit=1G`), verifikasi log; halaman publik/frontend terbarui.
