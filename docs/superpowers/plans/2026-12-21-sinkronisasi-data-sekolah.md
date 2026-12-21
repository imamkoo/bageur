# Sinkronisasi Data Sekolah Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menyatukan seluruh sumber data sekolah (Open Data Bandung, inventaris Sumedang, API nasional) ke katalog `school_suggestions` yang lengkap, non-destruktif, dan bisa di-refresh bulanan di ketiga app.

**Architecture:** Satu service `SchoolCatalogSynchronizer` per app yang mengambil sumber sesuai konfigurasi, memetakan semua jenis sekolah ke SD/SMP/SMA, dedupe berdasarkan NPSN, lalu upsert. Command `school:sync` dan `SchoolSuggestionSeeder` sama-sama memakai service ini. Endpoint autocomplete dinaikkan limitnya ke 500.

**Tech Stack:** PHP 8.4, Laravel 13, Pest 4, Laravel Pint, SQLite in-memory untuk test.

**Spec:** `docs/superpowers/specs/2026-12-21-sinkronisasi-data-sekolah-design.md`

## Global Constraints

- Form tetap 3 jenjang: `SD`, `SMP`, `SMA` (plus `UMUM` untuk universitas). Tidak ada jenjang baru di UI.
- Mapping: `SD`+`MI` → `SD`; `SMP`+`MTS` → `SMP`; `SMA`+`MA`+`SMK` → `SMA`; `SLB` dilewati.
- Default sync **non-destruktif**: tidak pernah menghapus tanpa `--prune`.
- NPSN di-trim dan leading zero dipertahankan.
- Jangan commit `.env`, kredensial, `PROD-ENV-SETUP.md`, font Filament, atau perubahan Midtrans di bageur.
- Setiap app: jalankan `php artisan test --compact` dan `vendor/bin/pint --dirty --format agent` sebelum commit.
- Path file di bawah relatif terhadap `backend/` masing-masing repo.

## Review Focus

1. **Baris API dengan nama kecamatan yang tidak cocok** → harus dilaporkan sebagai `unmapped_district`, tidak hilang diam-diam (peserta tidak akan menemukan sekolahnya).
2. **Sekolah sama dari dua sumber dengan penulisan nama berbeda** → harus jadi satu baris (dedupe NPSN), bukan dua entri di dropdown.
3. **Sumber gagal/timeout di tengah sync** → katalog lama harus tetap utuh.
4. **Nama yang sudah dipakai baris lain pada unique index `(district_id, education_level, name)`** → upsert tidak boleh crash atau menimpa baris lain.
5. **NPSN kosong di salah satu sumber** → fallback nama ternormalisasi harus menggabungkan, bukan menduplikasi.
6. **Kecamatan dengan lebih dari 100 sekolah** → semua opsi tampil di endpoint (limit 500).

---

### Task 1: bageur — service, command, dan config sumber

**Files:**
- Modify: `config/services.php` (blok `bandung_school_sources` diganti `school_sources`)
- Create: `app/Services/SchoolCatalogSynchronizer.php`
- Create: `app/Console/Commands/SyncSchoolCatalog.php`
- Test: `tests/Feature/Commands/SchoolSyncTest.php`

**Interfaces:**
- Consumes: `App\Models\District`, `App\Models\SchoolSuggestion`, `App\Support\SchoolNameNormalizer`.
- Produces: `SchoolCatalogSynchronizer::sync(bool $dryRun = false, bool $prune = false, bool $refresh = false): array` (statistik), dan command `school:sync {--dry-run} {--prune} {--refresh}`.

- [ ] **Step 1: Tulis test gagal untuk merge + dedupe NPSN**

Di `tests/Feature/Commands/SchoolSyncTest.php`:

```php
use App\Models\District;
use App\Models\SchoolSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function fakeSchoolSources(array $overrides = []): void
{
    Http::fake(array_merge([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response(
            "npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n"
            ."111,SDN SUKASARI,3273010,SUKASARI,JL A,-6.8,107.5\n", 200),
        'opendata.bandung.go.id/*sekolah_menengah_pertama*' => Http::response(
            "npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n", 200),
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [[
            'npsn' => '111', 'sekolah' => 'SD NEGERI SUKASARI', 'bentuk' => 'SD',
            'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari',
            'alamat_jalan' => 'JL B', 'lintang' => '-6.8', 'bujur' => '107.5',
        ]], 'total_data' => 1], 200),
        'api-sekolah-indonesia.vercel.app/sekolah/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ], $overrides));
}

it('merges sources and dedupes by npsn, keeping the official name', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeSchoolSources();

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1)
        ->and(SchoolSuggestion::first()->name)->toBe('SDN SUKASARI')
        ->and(SchoolSuggestion::first()->npsn)->toBe('111');
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `cd backend && php artisan test --compact --filter='merges sources'`
Expected: FAIL karena command `school:sync` belum ada.

- [ ] **Step 3: Implementasi config + service + command**

`config/services.php`:

```php
'school_sources' => [
    'province_code' => env('SCHOOL_SOURCES_PROVINSI_CODE', '020000'),
    'city' => env('SCHOOL_SOURCES_CITY', 'Kota Bandung'),
    'national_api_url' => env('SCHOOL_DIRECTORY_API_URL', 'https://api-sekolah-indonesia.vercel.app'),
    'per_page' => (int) env('SCHOOL_DIRECTORY_PER_PAGE', 1000),
    'max_pages' => (int) env('SCHOOL_SOURCES_MAX_PAGES', 50),
    'open_data' => [
        'SD' => env('OPEN_DATA_BANDUNG_SD_URL', 'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_dasar_di_kota_bandung?download=csv'),
        'SMP' => env('OPEN_DATA_BANDUNG_SMP_URL', 'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_menengah_pertama_di_kota_bandung?download=csv'),
    ],
    'local_json' => null,
],
```

`app/Services/SchoolCatalogSynchronizer.php`:

```php
class SchoolCatalogSynchronizer
{
    private const LEVEL_MAP = [
        'SD' => 'SD', 'MI' => 'SD',
        'SMP' => 'SMP', 'MTS' => 'SMP',
        'SMA' => 'SMA', 'MA' => 'SMA', 'SMK' => 'SMA',
    ];

    private const NATIONAL_SEGMENTS = ['SD' => 'sd', 'SMP' => 'smp', 'SMA' => 'sma', 'SMK' => 'smk'];

    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('services.school_sources', []);
    }

    /** @return array<string, int> */
    public function sync(bool $dryRun = false, bool $prune = false, bool $refresh = false): array;
}
```

Implementasi wajib:
- `fetchOpenData(string $level, string $url): array` — CSV via `Http::withoutVerifying()`, kolom `npsn`, `nama_sekolah`, `bps_kode_kecamatan`, `bps_nama_kecamatan`, `alamat`, `latitude`, `longitude`; priority 20.
- `fetchLocalJson(): array` — baca `base_path($path)`, mapping `education_level`, `district_code`, priority 20.
- `fetchNationalApi(): array` — untuk tiap segmen (`sd/smp/sma/smk`) halaman 1..max_pages dengan `provinsi`, `perPage`, `page`; filter `kabupaten_kota` persis (case-insensitive) bila `city` tidak null; priority 10.
- Resolusi kecamatan: cocokkan `district_code` ke `districts.code`, fallback slug nama. Tidak cocok → `unmapped_district++` dan skip.
- Level tidak dikenal/SLB → `unmapped_level++` dan skip.
- Merge key: `npsn` bila ada, else `district_id|level|SchoolNameNormalizer::normalize(name)`.
- Merge field: sumber prioritas lebih tinggi menang untuk nama; field kosong diisi dari sumber lain.
- Upsert: cari by `npsn`, lalu by `district_id + education_level + school_name_normalized`; insert bila tidak ada; default hanya isi field kosong; `--refresh` menimpa tetapi tidak mengubah nama bila nama baru sudah dipakai baris lain (hitung `conflicts`).
- `--prune`: kumpulkan id yang cocok/dibuat, hapus sisanya, kembalikan `pruned` (juga dihitung saat dry-run tanpa menulis).
- `--dry-run`: tidak ada write apa pun.
- Sumber gagal: `Log::warning`, `sources_failed++`; jika semua sumber gagal, command exit `FAILURE`.
- Statistik minimum: `sources_ok`, `sources_failed`, `rows`, `inserted`, `updated`, `unmapped_district`, `unmapped_level`, `merged_duplicates`, `conflicts`, `pruned`.

`app/Console/Commands/SyncSchoolCatalog.php`:

```php
protected $signature = 'school:sync {--dry-run} {--prune} {--refresh}';
protected $description = 'Sinkronkan katalog saran sekolah dari semua sumber yang dikonfigurasi.';

public function handle(SchoolCatalogSynchronizer $synchronizer): int
{
    $stats = $synchronizer->sync(
        dryRun: (bool) $this->option('dry-run'),
        prune: (bool) $this->option('prune'),
        refresh: (bool) $this->option('refresh'),
    );

    $this->table(['Metrik', 'Jumlah'], collect($stats)->map(fn ($v, $k) => [$k, $v])->values()->all());

    return ($stats['sources_ok'] === 0 && $stats['sources_failed'] > 0) ? self::FAILURE : self::SUCCESS;
}
```

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `cd backend && php artisan test --compact --filter='merges sources'`
Expected: PASS.

- [ ] **Step 5: Tambah test untuk dry-run, sumber gagal, NPSN kosong, dan konflik unik**

```php
it('writes nothing on dry run', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeSchoolSources();

    $this->artisan('school:sync', ['--dry-run' => true])->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(0);
});

it('keeps existing data when a source fails', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    SchoolSuggestion::create(['district_id' => $district->id, 'education_level' => 'SD', 'name' => 'SD LAMA']);
    fakeSchoolSources(['opendata.bandung.go.id/*' => Http::response('', 500)]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::where('name', 'SD LAMA')->exists())->toBeTrue();
});

it('falls back to normalized name when npsn is missing', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeSchoolSources([
        'opendata.bandung.go.id/*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n,SDN SUKASARI,3273010,SUKASARI,JL A,,\n", 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1);
});

it('never creates a duplicate when the unique name is taken', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    SchoolSuggestion::create(['district_id' => $district->id, 'education_level' => 'SD', 'name' => 'SDN SUKASARI']);
    fakeSchoolSources([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n222,SDN SUKASARI,3273010,SUKASARI,JL A,,\n", 200),
    ]);

    $this->artisan('school:sync', ['--refresh' => true])->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1)
        ->and(SchoolSuggestion::first()->npsn)->toBe('222');
});

it('reports rows whose district cannot be matched', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeSchoolSources([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n333,SD ANTAPANI,9999999,ANTAPANI,JL X,,\n", 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(0);
});
```

- [ ] **Step 6: Jalankan seluruh test file dan perbaiki sampai lulus**

Run: `cd backend && php artisan test --compact tests/Feature/Commands/SchoolSyncTest.php`
Expected: semua PASS.

- [ ] **Step 7: Commit**

```bash
git add backend/config/services.php backend/app/Services/SchoolCatalogSynchronizer.php backend/app/Console/Commands/SyncSchoolCatalog.php backend/tests/Feature/Commands/SchoolSyncTest.php
git commit -m "feat(school): add merged school catalog synchronizer command"
```

---

### Task 2: bageur — seeder aman, limit endpoint, dan hapus import lama

**Files:**
- Modify: `database/seeders/SchoolSuggestionSeeder.php`
- Modify: `app/Http/Controllers/Api/SchoolOptionController.php`
- Modify: `deploy/cpanel/fix-bageur-data.sh` (ganti `school:import-bandung` → `school:sync`)
- Modify: `deploy/cpanel/CPANEL-DEPLOY.md` dan `.env.example` (sesuaikan perintah/komentar)
- Delete: `app/Console/Commands/ImportBandungSchools.php`
- Delete: `tests/Feature/Commands/ImportBandungSchoolsTest.php`
- Test: `tests/Feature/Api/SchoolOptionLimitTest.php`

**Interfaces:**
- Consumes: `SchoolCatalogSynchronizer` dari Task 1.
- Produces: seeder yang tidak menghapus data; endpoint mengembalikan maksimal 500 opsi.

- [ ] **Step 1: Tulis test gagal untuk limit endpoint**

```php
use App\Models\District;
use App\Models\SchoolSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns more than one hundred options for a district', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    foreach (range(1, 120) as $i) {
        SchoolSuggestion::create([
            'district_id' => $district->id,
            'education_level' => 'SD',
            'name' => sprintf('SD UJI %03d', $i),
        ]);
    }

    $this->getJson("/api/school-options?district_id={$district->id}&education_level=SD")
        ->assertOk()
        ->assertJsonCount(120, 'data');
});
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `cd backend && php artisan test --compact --filter='more than one hundred'`
Expected: FAIL (hanya 100).

- [ ] **Step 3: Ubah `limit(100)` menjadi `limit(500)` dan rewrite seeder**

`SchoolSuggestionSeeder::run()`:

```php
public function run(): void
{
    $stats = app(SchoolCatalogSynchronizer::class)->sync();
    $this->command?->info('SchoolSuggestionSeeder: '.json_encode($stats));
}
```

Hapus `ImportBandungSchools.php` dan test lamanya; hapus blok config/`school_directory` yang sudah tidak dipakai.

- [ ] **Step 4: Jalankan test endpoint + seluruh test sekolah**

Run: `cd backend && php artisan test --compact --filter='school'`
Expected: semua PASS.

- [ ] **Step 5: Pint + commit**

```bash
cd backend && vendor/bin/pint --dirty --format agent
git add -A backend/app backend/config backend/database/seeders backend/tests
git commit -m "feat(school): delegate seeding to synchronizer and raise option limit"
```

---

### Task 3: gemma449 — service, command, seeder, limit, cleanup district uji

**Files:**
- Modify: `config/services.php`
- Create: `app/Services/SchoolCatalogSynchronizer.php`
- Create: `app/Console/Commands/SyncSchoolCatalog.php`
- Modify: `database/seeders/SchoolSuggestionSeeder.php`
- Modify: `app/Http/Controllers/Api/SchoolOptionController.php`
- Create: `database/migrations/2026_12_21_000100_remove_uji_order_garut_district.php`
- Test: `tests/Feature/Commands/SchoolSyncTest.php`, `tests/Feature/Api/SchoolOptionLimitTest.php`

**Interfaces:**
- Consumes: pola dan perilaku service dari Task 1.
- Produces: `school:sync` untuk Sumedang; district uji terhapus bila aman.

- [ ] **Step 1: Tulis test gagal merge inventaris + API nasional**

```php
it('merges the sumedang inventory with the national api', function () {
    $this->seed(\Database\Seeders\DistrictSeeder::class);
    config(['services.school_sources' => [
        'province_code' => '020000',
        'city' => 'Kab. Sumedang',
        'national_api_url' => 'https://api-sekolah-indonesia.vercel.app',
        'per_page' => 1000,
        'max_pages' => 5,
        'open_data' => [],
        'local_json' => 'database/data/sumedang_schools.json',
    ]]);
    Http::fake([
        'api-sekolah-indonesia.vercel.app/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(858);
});
```

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Port service + command dari bageur, config Sumedang, dan seeder delegasi**
- [ ] **Step 4: Jalankan test, pastikan lulus**
- [ ] **Step 5: Tulis test limit endpoint (120 opsi) dan test migration cleanup**

```php
it('removes the empty test district', function () {
    $district = District::create(['code' => '99', 'name' => 'Uji Order Garut', 'slug' => 'uji-order-garut']);
    $migration = require database_path('migrations/2026_12_21_000100_remove_uji_order_garut_district.php');
    $migration->up();
    expect(District::find($district->id))->toBeNull();
});
```

Catatan: gunakan `RefreshDatabase`; guard migration hanya menghapus bila tidak ada `school_suggestions` dan tidak ada `registrations.district_id`.

- [ ] **Step 6: Jalankan semua test sekolah + migration + pint + commit**

```bash
cd backend && php artisan test --compact --filter='school|uji order'
vendor/bin/pint --dirty --format agent
git add -A backend/app backend/config backend/database backend/tests
git commit -m "feat(school): sync sumedang catalog from inventory and national api"
```

---

### Task 4: jejaka500 — service, command, seeder, limit

**Files:**
- Modify: `config/services.php`
- Create: `app/Services/SchoolCatalogSynchronizer.php`
- Create: `app/Console/Commands/SyncSchoolCatalog.php`
- Modify: `database/seeders/SchoolSuggestionSeeder.php`
- Modify: `app/Http/Controllers/Api/SchoolOptionController.php`
- Test: `tests/Feature/Commands/SchoolSyncTest.php`, `tests/Feature/Api/SchoolOptionLimitTest.php`

**Interfaces:**
- Consumes: pola service dari Task 1.
- Produces: `school:sync` untuk DKI; semua kecamatan tercakup.

- [ ] **Step 1: Tulis test gagal mapping jenjang**

```php
it('maps sd smp sma and smk into the three form levels', function () {
    District::create(['code' => '3171010', 'name' => 'Gambir', 'slug' => 'gambir']);
    config(['services.school_sources' => [
        'province_code' => '010000',
        'city' => null,
        'national_api_url' => 'https://api-sekolah-indonesia.vercel.app',
        'per_page' => 1000,
        'max_pages' => 5,
        'open_data' => [],
        'local_json' => null,
    ]]);
    Http::fake([
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [['npsn'=>'1','sekolah'=>'SD A','bentuk'=>'SD','kabupaten_kota'=>'Kota Jakarta Pusat','kecamatan'=>'Kec. Gambir']], 'total_data'=>1], 200),
        'api-sekolah-indonesia.vercel.app/sekolah/smk*' => Http::response(['dataSekolah' => [['npsn'=>'2','sekolah'=>'SMK B','bentuk'=>'SMK','kabupaten_kota'=>'Kota Jakarta Pusat','kecamatan'=>'Kec. Gambir']], 'total_data'=>1], 200),
        'api-sekolah-indonesia.vercel.app/sekolah/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::where('education_level', 'SD')->count())->toBe(1)
        ->and(SchoolSuggestion::where('education_level', 'SMA')->count())->toBe(1);
});
```

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Port service + command, config DKI, seeder delegasi, limit 500**
- [ ] **Step 4: Jalankan semua test sekolah + pint + commit**

```bash
cd backend && php artisan test --compact --filter='school'
vendor/bin/pint --dirty --format agent
git add -A backend/app backend/config backend/database backend/tests
git commit -m "feat(school): sync dki catalog from national api"
```

---

### Task 5: Verifikasi lintas app

**Files:** tidak ada file baru.

- [ ] **Step 1: Jalankan seluruh test suite tiap app**

```bash
for d in bageur gemma449 jejaka500; do (cd /Users/followthevoice/orca/workspaces/$d/backend && php artisan test --compact); done
```

Expected: semua lulus (kecuali test yang memang sudah gagal sebelum perubahan; catat bila ada).

- [ ] **Step 2: Bandingkan katalog lokal setelah sync dengan sumber**

Gunakan `php artisan school:sync --dry-run` di tiap app dan pastikan laporan menunjukkan:
- bageur: SD ≥ 818 baris gabungan, SMP ≥ 269, SMA ≥ 134.
- gemma449: total ≥ 858.
- jejaka500: SD 2.616, SMP 1.043, SMA 456 + SMK.

- [ ] **Step 3: Commit plan + laporkan status**

Tidak ada commit kode di step ini; laporkan hasil test dan angka katalog ke pengguna sebelum deploy.

---

### Task 6: Deploy dan cron bulanan

**Files:** tidak ada file di repo app; perubahan operasional di server.

- [ ] **Step 1: Push branch dan buat PR per app**

```bash
for d in bageur gemma449 jejaka500; do (cd /Users/followthevoice/orca/workspaces/$d && git push -u origin feat/school-sync && gh pr create --fill); done
```

- [ ] **Step 2: Merge PR lalu bump pointer submodule di jejak-tulisan-qu**

```bash
cd /Users/followthevoice/orca/workspaces/jejak-tulisan-qu
git submodule update --remote apps/bageur apps/gemma449 apps/jejaka500
git add apps/bageur apps/gemma449 apps/jejaka500
git commit -m "chore: bump school sync submodules"
git push
```

- [ ] **Step 3: Deploy via pipeline CircleCI yang sudah ada, tunggu sampai sukses**
- [ ] **Step 4: Jalankan sync sekali di produksi dan verifikasi**

```bash
# lewat cron satu kali (atau terminal cPanel yang tersedia)
/usr/local/bin/ea-php84 /home/permatat/followtheline.id/bageur/api/artisan school:sync
/usr/local/bin/ea-php84 /home/permatat/followtheline.id/gemma449/api/artisan school:sync
/usr/local/bin/ea-php84 /home/permatat/followtheline.id/jejaka500/api/artisan school:sync
```

Verifikasi lewat API produksi: bageur SD ≥ 818, gemma449 total ≥ 858, jejaka500 SD 2.616 (semua tampil), dan tidak ada district "Uji Order Garut".

- [ ] **Step 5: Daftarkan cron bulanan via cPanel (jam berbeda per app) dan pastikan log dibuat**

```cron
17 3 1 * * /usr/local/bin/ea-php84 /home/permatat/followtheline.id/bageur/api/artisan school:sync >> /home/permatat/logs/school-sync-bageur.log 2>&1
27 3 1 * * /usr/local/bin/ea-php84 /home/permatat/followtheline.id/gemma449/api/artisan school:sync >> /home/permatat/logs/school-sync-gemma449.log 2>&1
37 3 1 * * /usr/local/bin/ea-php84 /home/permatat/followtheline.id/jejaka500/api/artisan school:sync >> /home/permatat/logs/school-sync-jejaka500.log 2>&1
```
