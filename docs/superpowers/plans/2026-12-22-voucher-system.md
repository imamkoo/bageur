# Voucher System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sistem voucher sekali-pakai untuk pembayaran tunai peserta daerah 3T, dengan bulk registration relawan via PIN, dikerjakan di bageur lalu direplikasi ke gemma449 dan jejaka500.

**Architecture:** Tabel `vouchers` (kode 6 karakter unik) + `voucher_uses` (audit). Redeem tunggal diintegrasikan ke dalam `POST /api/register` dalam satu DB transaction dengan row lock voucher, lalu menandai lunas lewat `PaymentTransitionService::apply()` (jalur resmi yang sudah menangani alokasi halaman, outbox hub, dan notifikasi WhatsApp). Bulk registration relawan memanggil ulang jalur register yang sama per item dengan idempotency key.

**Tech Stack:** PHP 8.5, Laravel 13, Filament 4, Pest 4, React 19 (bageur/jejaka500 SPA; gemma449 Inertia).

**Spec:** `docs/superpowers/specs/2026-12-22-voucher-system-design.md`

## Global Constraints

- Kode voucher: 6 karakter dari alfabet `ABCDEFGHJKMNPQRSTUVWXYZ23456789` (31 karakter), uppercase.
- Status voucher: `tersedia`, `terbit`, `terpakai`, `batal`.
- Semua mutasi voucher di dalam `DB::transaction` dengan `lockForUpdate()` pada baris voucher DULU, baru baris registrasi (urutan lock konsisten untuk mencegah deadlock).
- Timestamp disimpan UTC; tampilan Asia/Jakarta.
- PIN relawan di-hash (bcrypt via cast `hashed`), TIDAK pernah plaintext. Lockout: 5 percobaan gagal → terkunci 15 menit.
- Endpoint relawan mengautentikasi dengan `volunteer_phone` + `pin` di body JSON (tidak ada session relawan). Ini menyempurnakan spec §4.4: `GET /vouchers/my-vouchers` menjadi `POST /vouchers/my-vouchers`.
- Tidak menambah dependency composer/npm baru.
- Setiap edit PHP diakhiri `vendor/bin/pint --dirty --format agent`.
- Test: `php artisan test --compact` (filter per file bila perlu). Backend working dir tiap app: `<app>/backend`; frontend bageur/jejaka500: `<app>/frontend`.
- Reuse jalur register yang ada (`RegistrationController::store` → `createRegistrationWithDuplicateGuard` → `RegistrationService::register`); jangan menulis ulang aturan validasi.
- Kode error voucher (spec §6): `VOUCHER_NOT_FOUND`, `VOUCHER_ALREADY_USED`, `VOUCHER_EXPIRED`, `VOUCHER_CANCELLED`, `VOUCHER_INVALID_FOR_EDITION`, `VOUCHER_AMOUNT_INSUFFICIENT`, `VOUCHER_TARGET_ALREADY_PAID`, `INVALID_PIN`, `PIN_LOCKED`, `IDEMPOTENCY_KEY_REUSED`.

## Review Focus

Failure mode yang tidak otomatis tercakup test biasa dan paling mungkin menggigit pengguna (masing-masing diberi test di task pemiliknya):

1. Dua request `/register` bersamaan dengan voucher sama → tepat satu sukses (Task 4).
2. Batch penuh setelah voucher terkunci → voucher kembali `tersedia`, tidak ada registrasi (Task 4).
3. Retry bulk-register dengan idempotency key sama → tidak ada registrasi ganda (Task 6).
4. `expired_at` tepat sama dengan sekarang → ditolak (Task 3).
5. PIN salah 5 kali → terkunci walau PIN benar berikutnya (Task 6).
6. Nominal voucher < harga edisi → ditolak (Task 3).
7. Registrasi di-soft-delete lalu voucher dicoba dipakai lagi → tetap `terpakai` (Task 4).

---

### Task 1: Migration skema voucher

**Files:**
- Create: `backend/database/migrations/2026_12_22_100000_create_vouchers_table.php`
- Create: `backend/database/migrations/2026_12_22_100001_create_voucher_uses_table.php`
- Create: `backend/database/migrations/2026_12_22_100002_add_voucher_fields_to_registrations_table.php`
- Create: `backend/database/migrations/2026_12_22_100003_add_volunteer_pin_to_users_table.php`
- Test: `backend/tests/Feature/Voucher/VoucherSchemaTest.php`

**Interfaces:**
- Produces: tabel `vouchers`, `voucher_uses`; kolom `registrations.voucher_id`, `registrations.payment_method`; kolom `users.volunteer_pin_hash`, `users.pin_failed_attempts`, `users.pin_locked_until`.

- [ ] **Step 1: Buat 4 file migration**

```bash
php artisan make:migration create_vouchers_table --no-interaction
php artisan make:migration create_voucher_uses_table --no-interaction
php artisan make:migration add_voucher_fields_to_registrations_table --no-interaction
php artisan make:migration add_volunteer_pin_to_users_table --no-interaction
```

Isi `create_vouchers_table`:

```php
Schema::create('vouchers', function (Blueprint $table) {
    $table->id();
    $table->string('code', 10)->unique();
    $table->foreignId('volunteer_id')->nullable()->constrained('users')->nullOnDelete();
    $table->foreignId('batch_id')->nullable()->constrained('batches')->nullOnDelete();
    $table->string('price_category_slug', 50)->nullable()->index();
    $table->unsignedInteger('amount')->nullable();
    $table->string('status', 20)->default('tersedia')->index();
    $table->foreignId('used_by_registration_id')->nullable()->unique()
        ->constrained('registrations')->nullOnDelete();
    $table->timestamp('used_at')->nullable();
    $table->timestamp('expired_at')->nullable();
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->text('notes')->nullable();
    $table->timestamps();
    $table->softDeletes();
    $table->index(['status', 'expired_at']);
    $table->index(['volunteer_id', 'status']);
});
```

Isi `create_voucher_uses`:

```php
Schema::create('voucher_uses', function (Blueprint $table) {
    $table->id();
    $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
    $table->foreignId('registration_id')->nullable()->constrained('registrations')->nullOnDelete();
    $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('used_at');
    $table->text('notes')->nullable();
    $table->timestamps();
});
```

Isi `add_voucher_fields_to_registrations_table`:

```php
Schema::table('registrations', function (Blueprint $table) {
    $table->foreignId('voucher_id')->nullable()->after('batch_id')
        ->constrained('vouchers')->restrictOnDelete();
    $table->string('payment_method', 20)->nullable()->after('payment_status');
});
```

Isi `add_volunteer_pin_to_users_table`:

```php
Schema::table('users', function (Blueprint $table) {
    $table->string('volunteer_pin_hash')->nullable();
    $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
    $table->timestamp('pin_locked_until')->nullable();
});
```

Down method masing-masing membalik operasinya (`dropConstrainedForeignId`, `dropColumn`, `drop`).

- [ ] **Step 2: Tulis test skema yang gagal**

```php
it('creates voucher schema', function () {
    expect(Schema::hasTable('vouchers'))->toBeTrue()
        ->and(Schema::hasColumns('vouchers', ['code', 'status', 'expired_at', 'used_by_registration_id']))->toBeTrue()
        ->and(Schema::hasTable('voucher_uses'))->toBeTrue()
        ->and(Schema::hasColumn('registrations', 'voucher_id'))->toBeTrue()
        ->and(Schema::hasColumn('registrations', 'payment_method'))->toBeTrue()
        ->and(Schema::hasColumns('users', ['volunteer_pin_hash', 'pin_failed_attempts', 'pin_locked_until']))->toBeTrue();
});
```

- [ ] **Step 3: Jalankan, pastikan gagal dulu** (sebelum migrate)

Run: `php artisan test --compact --filter=VoucherSchemaTest`
Expected: FAIL (tabel belum ada).

- [ ] **Step 4: Jalankan migration**

Run: `php artisan migrate --no-interaction`
Expected: 4 migration sukses.

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=VoucherSchemaTest`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add database/migrations tests/Feature/Voucher/VoucherSchemaTest.php
git commit -m "feat(voucher): add voucher schema migrations"
```

---

### Task 2: Model Voucher & VoucherUse + generator kode + factory

**Files:**
- Create: `backend/app/Models/Voucher.php`
- Create: `backend/app/Models/VoucherUse.php`
- Create: `backend/database/factories/VoucherFactory.php`
- Test: `backend/tests/Unit/VoucherTest.php`

**Interfaces:**
- Produces:
  - `Voucher::STATUS_TERSEDIA|STATUS_TERBIT|STATUS_TERPAKAI|STATUS_BATAL` (string const)
  - `Voucher::CODE_ALPHABET` (string), `Voucher::CODE_LENGTH` (int)
  - `Voucher::generateCode(): string`
  - `Voucher::isAvailable(?string $edition = null): bool`
  - `Voucher::markAsIssued(?User $volunteer = null): void`
  - `Voucher::markAsRedeemed(Registration $registration, ?User $user = null): void`
  - `Voucher::markAsCancelled(?string $notes = null): void`
  - Relasi: `volunteer()`, `batch()`, `usedByRegistration()`, `createdBy()`, `uses()`
  - Scopes: `available()`, `issued()`, `redeemed()`, `cancelled()`, `notExpired()`
  - `VoucherFactory` states: `available()`, `expired()`, `redeemed()`, `cancelled()`

- [ ] **Step 1: Tulis test unit yang gagal**

```php
it('generates a six character code from the unambiguous alphabet', function () {
    $code = Voucher::generateCode();
    expect($code)->toHaveLength(6)
        ->and(str_split($code))->each->toBeIn(str_split(Voucher::CODE_ALPHABET))
        ->and($code)->not->toMatch('/[ILO01]/');
});

it('generates distinct codes', function () {
    $codes = collect(range(1, 500))->map(fn () => Voucher::generateCode());
    expect($codes->unique())->toHaveCount(500);
});

it('is not available when expired, cancelled or redeemed', function () {
    expect(Voucher::factory()->available()->make()->isAvailable())->toBeTrue()
        ->and(Voucher::factory()->expired()->make()->isAvailable())->toBeFalse()
        ->and(Voucher::factory()->cancelled()->make()->isAvailable())->toBeFalse()
        ->and(Voucher::factory()->redeemed()->make()->isAvailable())->toBeFalse();
});
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --compact --filter=VoucherTest`
Expected: FAIL (class Voucher tidak ada).

- [ ] **Step 3: Implementasi `Voucher`**

- `use HasFactory, SoftDeletes;`
- `$fillable`: `code, volunteer_id, batch_id, price_category_slug, amount, status, used_by_registration_id, used_at, expired_at, created_by, notes`
- `casts()`: `amount => integer`, `used_at/expired_at/deleted_at => datetime`
- `generateCode()`:

```php
public static function generateCode(): string
{
    $alphabet = self::CODE_ALPHABET;
    $max = strlen($alphabet) - 1;
    do {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }
    } while (self::withTrashed()->where('code', $code)->exists());

    return $code;
}
```

- `isAvailable(?string $edition = null): bool`: status `tersedia`, `expired_at` null atau `isFuture()`, dan `price_category_slug` null atau sama dengan `$edition`.
- `markAsRedeemed(Registration $registration, ?User $user = null): void`: update status terpakai, `used_by_registration_id`, `used_at = now()`, lalu `uses()->create(['registration_id' => $registration->id, 'used_by' => $user?->id, 'used_at' => now()])`.
- `markAsIssued`, `markAsCancelled` sesuai status.
- Relasi dan scope standar Eloquent.

- [ ] **Step 4: Implementasi `VoucherUse`** (fillable `voucher_id, registration_id, used_by, used_at, notes`, relasi `voucher/registration/user`, cast `used_at => datetime`).

- [ ] **Step 5: Buat `VoucherFactory`**

```php
public function definition(): array
{
    return [
        'code' => Voucher::generateCode(),
        'status' => Voucher::STATUS_TERSEDIA,
        'amount' => 35000,
        'expired_at' => now()->addMonth(),
    ];
}

public function expired(): static { return $this->state(['expired_at' => now()->subDay()]); }
public function cancelled(): static { return $this->state(['status' => Voucher::STATUS_BATAL]); }
public function redeemed(): static { return $this->state(['status' => Voucher::STATUS_TERPAKAI, 'used_at' => now()]); }
public function available(): static { return $this->state(['status' => Voucher::STATUS_TERSEDIA]); }
```

- [ ] **Step 6: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=VoucherTest`
Expected: PASS.

- [ ] **Step 7: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Models/Voucher.php app/Models/VoucherUse.php database/factories/VoucherFactory.php tests/Unit/VoucherTest.php
git commit -m "feat(voucher): add Voucher and VoucherUse models with code generator"
```

---

### Task 3: VoucherException + VoucherService (validate & redeem terkunci)

**Files:**
- Create: `backend/app/Exceptions/VoucherException.php`
- Create: `backend/app/Services/Voucher/VoucherService.php`
- Test: `backend/tests/Feature/Voucher/VoucherServiceTest.php`

**Interfaces:**
- Consumes: `Voucher` dari Task 2.
- Produces:
  - `VoucherException::__construct(string $errorCode, string $message)` + `errorCode(): string`
  - `VoucherService::validateVoucher(string $code, ?string $edition = null): Voucher`
  - `VoucherService::redeemVoucher(string $code, Registration $registration, ?User $user = null): Voucher`
  - `VoucherService::createVouchers(array $data, ?User $admin = null): Collection`

- [ ] **Step 1: Tulis test yang gagal (termasuk Review Focus #4 dan #6)**

```php
it('rejects an expired voucher even at the exact boundary', function () {
    $voucher = Voucher::factory()->create(['expired_at' => now()]);
    expect(fn () => app(VoucherService::class)->validateVoucher($voucher->code))
        ->toThrow(VoucherException::class, 'Voucher sudah kedaluwarsa');
});

it('rejects an unknown code', function () {
    expect(fn () => app(VoucherService::class)->validateVoucher('ZZZZZZ'))
        ->toThrow(VoucherException::class);
});

it('rejects a voucher whose amount is below the edition price', function () {
    PriceCategory::factory()->create(['slug' => 'reguler', 'price' => 50000, 'is_active' => true]);
    $voucher = Voucher::factory()->create(['amount' => 35000]);
    expect(fn () => app(VoucherService::class)->validateVoucher($voucher->code, 'reguler'))
        ->toThrow(VoucherException::class);
});

it('redeems a voucher once and records the audit trail', function () {
    $voucher = Voucher::factory()->create();
    $registration = Registration::factory()->create();
    app(VoucherService::class)->redeemVoucher($voucher->code, $registration, null);
    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI)
        ->and($voucher->fresh()->used_by_registration_id)->toBe($registration->id)
        ->and(VoucherUse::where('voucher_id', $voucher->id)->count())->toBe(1);
    expect(fn () => app(VoucherService::class)->redeemVoucher($voucher->code, Registration::factory()->create()))
        ->toThrow(VoucherException::class, 'Voucher sudah digunakan');
});
```

Catatan: `PriceCategory::factory()` - cek apakah factory ada; jika tidak, `PriceCategory::create([...])` dengan kolom sesuai migration yang sudah ada.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --compact --filter=VoucherServiceTest`
Expected: FAIL.

- [ ] **Step 3: Implementasi `VoucherException`**

```php
final class VoucherException extends Exception
{
    public function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function errorCode(): string { return $this->errorCode; }
}
```

- [ ] **Step 4: Implementasi `VoucherService`**

`validateVoucher` (dipakai di dalam maupun luar transaction; pemanggil yang mengunci):

```php
public function validateVoucher(string $code, ?string $edition = null): Voucher
{
    $voucher = Voucher::query()->where('code', strtoupper(trim($code)))->first();
    if ($voucher === null) {
        throw new VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
    }
    if ($voucher->status === Voucher::STATUS_BATAL) {
        throw new VoucherException('VOUCHER_CANCELLED', 'Voucher sudah dibatalkan');
    }
    if ($voucher->status === Voucher::STATUS_TERPAKAI) {
        throw new VoucherException('VOUCHER_ALREADY_USED', 'Voucher sudah digunakan');
    }
    if ($voucher->expired_at !== null && $voucher->expired_at->lessThanOrEqualTo(now())) {
        throw new VoucherException('VOUCHER_EXPIRED', 'Voucher sudah kedaluwarsa');
    }
    if ($voucher->price_category_slug !== null && $edition !== null && $voucher->price_category_slug !== $edition) {
        throw new VoucherException('VOUCHER_INVALID_FOR_EDITION', 'Voucher tidak berlaku untuk edisi ini');
    }
    if ($voucher->amount !== null && $edition !== null) {
        $price = (int) PriceCategory::query()->where('slug', $edition)->value('price');
        if ($price > 0 && $voucher->amount < $price) {
            throw new VoucherException('VOUCHER_AMOUNT_INSUFFICIENT', 'Nominal voucher tidak mencukupi untuk edisi ini');
        }
    }

    return $voucher;
}
```

`redeemVoucher` (lock voucher DULU, validasi ulang, tandai terpakai; dipanggil di dalam transaction milik pemanggil - gunakan `DB::transaction` di sini agar aman berdiri sendiri, nested transaction Laravel memakai savepoint):

```php
public function redeemVoucher(string $code, Registration $registration, ?User $user = null): Voucher
{
    return DB::transaction(function () use ($code, $registration, $user) {
        $voucher = Voucher::query()->where('code', strtoupper(trim($code)))->lockForUpdate()->first();
        if ($voucher === null) {
            throw new VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
        }
        $this->validateVoucher($voucher->code, $registration->edition);
        $voucher->markAsRedeemed($registration, $user);

        return $voucher->fresh();
    });
}
```

`createVouchers(array $data, ?User $admin = null)`: loop `quantity` kali, `Voucher::create(['code' => Voucher::generateCode(), 'status' => tersedia, 'amount' => $data['amount'] ?? null, 'expired_at' => $data['expired_at'] ?? null, 'volunteer_id' => $data['volunteer_id'] ?? null, 'batch_id' => $data['batch_id'] ?? null, 'price_category_slug' => $data['price_category_slug'] ?? null, 'created_by' => $admin?->id, 'notes' => $data['notes'] ?? null])` di dalam satu transaction; kembalikan Collection.

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=VoucherServiceTest`
Expected: PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Exceptions/VoucherException.php app/Services/Voucher/VoucherService.php tests/Feature/Voucher/VoucherServiceTest.php
git commit -m "feat(voucher): add VoucherService with locked validation and redemption"
```

---

### Task 4: Integrasi redeem tunggal ke POST /api/register

**Files:**
- Modify: `backend/app/Http/Controllers/Api/RegistrationController.php` (validasi + alur store)
- Test: `backend/tests/Feature/Voucher/RegistrationWithVoucherTest.php`

**Interfaces:**
- Consumes: `VoucherService::redeemVoucher()` (Task 3), `PaymentTransitionService::apply()` (existing).
- Produces: `POST /api/register` menerima field opsional `voucher_code` (string, max 10). Registrasi dengan voucher mendapat `payment_status = success`, `payment_method = cash_voucher`, `voucher_id` terisi.

- [ ] **Step 1: Tulis test yang gagal (termasuk Review Focus #1, #2, #7)**

Gunakan helper register payload yang sudah dipakai `PublicRegistrationApiTest` (salin payload minimal valid dari sana, tambah `voucher_code`).

```php
it('registers a participant with a voucher and marks it redeemed', function () {
    $voucher = Voucher::factory()->create();
    $response = $this->postJson('/api/register', validPayload(['voucher_code' => $voucher->code]));
    $response->assertCreated();
    $registration = Registration::latest('id')->first();
    expect($registration->payment_status)->toBe('success')
        ->and($registration->payment_method)->toBe('cash_voucher')
        ->and($registration->voucher_id)->toBe($voucher->id)
        ->and($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});

it('rejects a voucher that was already used', function () {
    $voucher = Voucher::factory()->redeemed()->create();
    $this->postJson('/api/register', validPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Voucher sudah digunakan');
});

it('rolls the voucher back when the registration fails', function () {
    $voucher = Voucher::factory()->create();
    // batch penuh: buat kondisi kapasitas penuh sesuai helper yang ada di test lain
    // (lihat BatchCapacityExceededException di RegistrationService)
    $this->postJson('/api/register', validPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422);
    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA)
        ->and(Registration::where('voucher_id', $voucher->id)->exists())->toBeFalse();
});

it('keeps a voucher redeemed after its registration is soft deleted', function () {
    $voucher = Voucher::factory()->create();
    $this->postJson('/api/register', validPayload(['voucher_code' => $voucher->code]))->assertCreated();
    Registration::latest('id')->first()->delete();
    $this->postJson('/api/register', validPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422);
});
```

Untuk #1 (race): tandai dengan catatan bahwa DB test SQLite tidak benar-benar paralel; verifikasi perilaku lewat lock: buat voucher, redeem sekali via service, lalu redeem kedua harus gagal (sudah dicakup test Task 3). Tambahkan test bahwa dua request berurutan dengan voucher sama: request pertama 201, kedua 422.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --compact --filter=RegistrationWithVoucherTest`
Expected: FAIL.

- [ ] **Step 3: Tambah aturan validasi**

Di array rules `store()` tambahkan:

```php
'voucher_code' => ['sometimes', 'nullable', 'string', 'max:10'],
```

- [ ] **Step 4: Integrasi di `store()`**

Setelah blok validasi edition PIN dan sebelum `createRegistrationWithDuplicateGuard`, bungkus alur pembuatan dalam transaction bila `voucher_code` terisi:

```php
$voucherCode = $validated['voucher_code'] ?? null;
unset($validated['voucher_code']);
$voucherService = app(\App\Services\Voucher\VoucherService::class);

if ($voucherCode !== null) {
    // Lock voucher DULU, lalu buat registrasi, tandai lunas, redeem - satu transaction.
    try {
        $registration = DB::transaction(function () use ($voucherCode, $validated, $isCommunityEnrollment, $voucherService) {
            $voucher = Voucher::query()->where('code', strtoupper(trim($voucherCode)))->lockForUpdate()->first();
            if ($voucher === null) {
                throw new \App\Exceptions\VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
            }
            $voucherService->validateVoucher($voucher->code, $validated['edition'] ?? null);

            $registration = $this->createRegistrationWithDuplicateGuard($validated, $isCommunityEnrollment);

            if ($registration->payment_status === 'success') {
                throw new \App\Exceptions\VoucherException('VOUCHER_TARGET_ALREADY_PAID', 'Voucher tidak dapat dipakai untuk pendaftaran yang sudah lunas');
            }

            app(\App\Services\Payments\PaymentTransitionService::class)
                ->apply($registration, 'success', 'voucher', null, 'voucher', $registration->paymentOrderId(), 'voucher:'.$voucher->code);

            $registration->update(['voucher_id' => $voucher->id, 'payment_method' => 'cash_voucher']);
            $voucherService->redeemVoucher($voucher->code, $registration);

            return $registration->fresh();
        });
    } catch (\App\Exceptions\VoucherException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Data pendaftaran tidak valid.',
            'errors' => ['voucher_code' => [$e->getMessage()]],
        ], 422);
    }
} else {
    $registration = $this->createRegistrationWithDuplicateGuard($validated, $isCommunityEnrollment);
}
```

Lalu hapus baris `$registration = $this->createRegistrationWithDuplicateGuard(...)` yang lama. (Variabel `$registration` tetap dipakai untuk response di bawah.)

Catatan implementer: `PaymentTransitionService::apply()` memakai `DB::transaction` sendiri (savepoint) dan memuat relasi yang diperlukan; pastikan exception `BatchCapacityExceededException` dari `createRegistrationWithDuplicateGuard` tetap ditangkap oleh blok `catch` yang sudah ada di `store()` (baca sisa method store, baris 199-240, dan pertahankan penanganannya).

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=RegistrationWithVoucherTest`
Expected: PASS.

- [ ] **Step 6: Jalankan seluruh test registrasi untuk regresi**

Run: `php artisan test --compact --filter=PublicRegistrationApiTest`
Expected: PASS (semua).

- [ ] **Step 7: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/Api/RegistrationController.php tests/Feature/Voucher/RegistrationWithVoucherTest.php
git commit -m "feat(voucher): redeem voucher within registration transaction"
```

---

### Task 5: Endpoint verifikasi voucher publik

**Files:**
- Create: `backend/app/Http/Controllers/Api/VoucherController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Voucher/VoucherVerifyEndpointTest.php`

**Interfaces:**
- Produces: `POST /api/vouchers/verify` body `{code, edition?}` → 200 `{success: true, data: {code, status, expired_at, price_category_slug}}` atau 422 `{success: false, errors: {code: [pesan]}}`. Throttle `10,1,voucher-verify`.

- [ ] **Step 1: Tulis test gagal**

```php
it('verifies a valid voucher', function () {
    $voucher = Voucher::factory()->create();
    $this->postJson('/api/vouchers/verify', ['code' => $voucher->code])
        ->assertOk()->assertJsonPath('success', true)
        ->assertJsonPath('data.code', $voucher->code);
});

it('reports an invalid voucher with a clear message', function () {
    $this->postJson('/api/vouchers/verify', ['code' => 'ZZZZZZ'])
        ->assertStatus(422)->assertJsonPath('success', false);
});

it('does not leak personal data', function () {
    $voucher = Voucher::factory()->create();
    $response = $this->postJson('/api/vouchers/verify', ['code' => $voucher->code]);
    expect($response->json('data'))->not->toHaveKeys(['used_by_registration_id', 'volunteer_id', 'created_by']);
});
```

- [ ] **Step 2: Jalankan, pastikan gagal** - `php artisan test --compact --filter=VoucherVerifyEndpointTest` → FAIL (404).

- [ ] **Step 3: Implementasi controller `verify()`**

```php
public function verify(Request $request, VoucherService $service): JsonResponse
{
    $validated = $request->validate([
        'code' => ['required', 'string', 'max:10'],
        'edition' => ['sometimes', 'nullable', 'string', 'max:32'],
    ]);

    try {
        $voucher = $service->validateVoucher($validated['code'], $validated['edition'] ?? null);
    } catch (VoucherException $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
            'errors' => ['code' => [$e->getMessage()]],
        ], 422);
    }

    return response()->json([
        'success' => true,
        'message' => 'Voucher valid.',
        'data' => [
            'code' => $voucher->code,
            'status' => $voucher->status,
            'expired_at' => $voucher->expired_at?->toIso8601String(),
            'price_category_slug' => $voucher->price_category_slug,
        ],
    ]);
}
```

- [ ] **Step 4: Tambah route** di `routes/api.php`:

```php
Route::middleware('throttle:10,1,voucher-verify')->post('/vouchers/verify', [VoucherController::class, 'verify']);
```

- [ ] **Step 5: Jalankan test, pastikan lulus** - `php artisan test --compact --filter=VoucherVerifyEndpointTest` → PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/Api/VoucherController.php routes/api.php tests/Feature/Voucher/VoucherVerifyEndpointTest.php
git commit -m "feat(voucher): add public voucher verification endpoint"
```

---

### Task 6: PIN relawan + bulk registration idempoten

**Files:**
- Modify: `backend/app/Models/User.php`
- Modify: `backend/app/Http/Controllers/Api/VoucherController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Voucher/VolunteerBulkRegisterTest.php`

**Interfaces:**
- Consumes: `POST /api/register` dengan voucher (Task 4).
- Produces:
  - `User::verifyVolunteerPin(string $pin): bool` (hash check + lockout 5 gagal/15 menit)
  - `User::isPinLocked(): bool`
  - `POST /api/vouchers/volunteer/login` body `{volunteer_phone, pin}` → `{success, data: {name, phone_number}}`
  - `POST /api/vouchers/bulk-register` body `{volunteer_phone, pin, idempotency_key, registrations: [...]}` → `{success, data: {results: [{index, success, registration_code?, error?}]}}`
  - `POST /api/vouchers/my-vouchers` body `{volunteer_phone, pin}` → daftar voucher milik relawan

- [ ] **Step 1: Tulis test gagal (termasuk Review Focus #3 dan #5)**

```php
it('locks the volunteer after five wrong pins', function () {
    $user = User::factory()->create(['phone_number' => '081200000001', 'volunteer_pin_hash' => '123456']);
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/vouchers/volunteer/login', ['volunteer_phone' => '081200000001', 'pin' => '000000']);
    }
    $this->postJson('/api/vouchers/volunteer/login', ['volunteer_phone' => '081200000001', 'pin' => '123456'])
        ->assertStatus(423);
});

it('bulk registers and is idempotent on retry', function () {
    $user = User::factory()->create(['phone_number' => '081200000001', 'volunteer_pin_hash' => '123456']);
    $vouchers = Voucher::factory()->count(2)->create();
    $payload = [
        'volunteer_phone' => '081200000001',
        'pin' => '123456',
        'idempotency_key' => '9f8c-test-key',
        'registrations' => [
            ['voucher_code' => $vouchers[0]->code] + validPayload(),
            ['voucher_code' => $vouchers[1]->code] + validPayload(['phone_number' => '081299990002']),
        ],
    ];
    $first = $this->postJson('/api/vouchers/bulk-register', $payload)->assertOk();
    expect($first->json('data.results'))->toHaveCount(2)
        ->and(collect($first->json('data.results'))->every(fn ($r) => $r['success']))->toBeTrue();
    $countBefore = Registration::count();
    $second = $this->postJson('/api/vouchers/bulk-register', $payload)->assertOk();
    expect($second->json('data.results'))->toBe($first->json('data.results'))
        ->and(Registration::count())->toBe($countBefore);
});

it('reports per-item failures without aborting the rest', function () {
    $user = User::factory()->create(['phone_number' => '081200000001', 'volunteer_pin_hash' => '123456']);
    $voucher = Voucher::factory()->create();
    $payload = [
        'volunteer_phone' => '081200000001', 'pin' => '123456',
        'idempotency_key' => 'key-partial',
        'registrations' => [
            ['voucher_code' => $voucher->code] + validPayload(),
            ['voucher_code' => 'ZZZZZZ'] + validPayload(['phone_number' => '081299990003']),
        ],
    ];
    $results = $this->postJson('/api/vouchers/bulk-register', $payload)->json('data.results');
    expect($results[0]['success'])->toBeTrue()
        ->and($results[1]['success'])->toBeFalse()
        ->and($results[1]['error'])->toContain('tidak ditemukan');
});
```

`User::factory()->create(['volunteer_pin_hash' => '123456'])` bekerja karena cast `hashed` menyimpan bcrypt otomatis (pastikan `volunteer_pin_hash` masuk `$fillable` dan cast `'volunteer_pin_hash' => 'hashed'`).

- [ ] **Step 2: Jalankan, pastikan gagal** - `php artisan test --compact --filter=VolunteerBulkRegisterTest` → FAIL (404/class error).

- [ ] **Step 3: Implementasi `User`**

```php
public function isPinLocked(): bool
{
    return $this->pin_locked_until !== null && $this->pin_locked_until->isFuture();
}

public function verifyVolunteerPin(string $pin): bool
{
    if ($this->isPinLocked()) {
        throw new VoucherException('PIN_LOCKED', 'PIN terkunci sementara. Coba lagi nanti.');
    }
    if ($this->volunteer_pin_hash !== null && Hash::check($pin, $this->volunteer_pin_hash)) {
        $this->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();

        return true;
    }
    $attempts = $this->pin_failed_attempts + 1;
    $this->forceFill([
        'pin_failed_attempts' => $attempts,
        'pin_locked_until' => $attempts >= 5 ? now()->addMinutes(15) : null,
    ])->save();

    throw new VoucherException('INVALID_PIN', 'PIN salah');
}
```

Tambah `volunteer_pin_hash`, `pin_failed_attempts`, `pin_locked_until` ke `$fillable` dan cast `'volunteer_pin_hash' => 'hashed'`, `'pin_locked_until' => 'datetime'`.

- [ ] **Step 4: Implementasi controller**

- `volunteerLogin()`: cari user by `phone_number`, `verifyVolunteerPin`, kembalikan nama + phone. 404 → `INVALID_PIN` (jangan bocorkan apakah nomor terdaftar).
- `bulkRegister()`:
  1. Validasi `volunteer_phone` (required string), `pin` (required string), `idempotency_key` (required string max 64), `registrations` (required array 1..50), `registrations.*` minimal berisi `voucher_code`.
  2. Auth PIN seperti di atas.
  3. Cache: `$cacheKey = 'voucher:bulk:'.$user->id.':'.$idempotencyKey;` jika `Cache::has`, kembalikan isi cache (`success: true`).
  4. Loop tiap item: `$itemRequest = Request::create('/api/register', 'POST', $item); $response = app(RegistrationController::class)->store($itemRequest);` simpan `{index, success: $response->getStatusCode() < 300, registration_code: ..., error: ...}` dari JSON response (`data.registration_code` atau `errors`). Tidak ada exception yang boleh menggagalkan seluruh loop.
  5. `Cache::put($cacheKey, $results, now()->addDay())`.
  6. Kembalikan `{success: true, data: {results: $results}}`.
- `myVouchers()`: auth PIN lalu kembalikan voucher milik user (`volunteer_id = user->id`), 50 terbaru.

Tambahkan route:

```php
Route::middleware('throttle:10,1,voucher-pin')->group(function () {
    Route::post('/vouchers/volunteer/login', [VoucherController::class, 'volunteerLogin']);
    Route::post('/vouchers/my-vouchers', [VoucherController::class, 'myVouchers']);
});
Route::middleware('throttle:5,1,voucher-bulk')->post('/vouchers/bulk-register', [VoucherController::class, 'bulkRegister']);
```

- [ ] **Step 5: Jalankan test, pastikan lulus** - `php artisan test --compact --filter=VolunteerBulkRegisterTest` → PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Models/User.php app/Http/Controllers/Api/VoucherController.php routes/api.php tests/Feature/Voucher/VolunteerBulkRegisterTest.php
git commit -m "feat(voucher): add volunteer PIN auth and idempotent bulk registration"
```

---

### Task 7: Filament VoucherResource (admin)

**Files:**
- Create: `backend/app/Filament/Resources/Vouchers/VoucherResource.php`
- Create: `backend/app/Filament/Resources/Vouchers/Schemas/VoucherForm.php`
- Create: `backend/app/Filament/Resources/Vouchers/Tables/VouchersTable.php`
- Create: `backend/app/Filament/Resources/Vouchers/Pages/{ListVouchers,CreateVoucher,ViewVoucher}.php`
- Test: `backend/tests/Feature/Filament/VoucherResourceTest.php`

**Interfaces:**
- Consumes: `Voucher`, `VoucherService::createVouchers()`.
- Produces: halaman admin list/create/view; action `batalkan` (isi `notes`, panggil `markAsCancelled`) dan `cetak` (URL print, cukup tampilkan kode besar).

- [ ] **Step 1: Scaffold resource**

```bash
php artisan make:filament-resource Voucher --generate --no-interaction
```

Sesuaikan hasil generate mengikuti pola `app/Filament/Resources/PriceCategories/` (Resource + Schemas + Tables + Pages). Resource harus punya `canAccessPanel` admin (mewarisi perilaku User yang sudah ada).

- [ ] **Step 2: Tulis test yang gagal**

```php
it('lists vouchers for admins', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->get('/admin/vouchers')->assertOk();
});

it('marks a voucher cancelled from the admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $voucher = Voucher::factory()->create();
    livewire(VoucherResource\Pages\ViewVoucher::class, ['record' => $voucher->getRouteKey()])
        ->callAction('batalkan', ['notes' => 'ganti nominal']);
    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_BATAL);
});

it('denies non-admins', function () {
    $user = User::factory()->create(['role' => 'volunteer']);
    $this->actingAs($user)->get('/admin/vouchers')->assertForbidden();
});
```

- [ ] **Step 3: Jalankan, pastikan gagal** - `php artisan test --compact --filter=VoucherResourceTest` → FAIL.

- [ ] **Step 4: Implementasi form & table**

- `VoucherForm`: TextInput `code` (disabled on create, di-generate), Select `status`, TextInput `amount` (numeric), DateTimePicker `expired_at`, Select `volunteer_id` (relationship users), Select `batch_id`, Select `price_category_slug` (opsi dari PriceCategory aktif), Textarea `notes`.
- `VouchersTable`: TextColumn `code` (copyable), BadgeColumn `status` (warna: tersedia gray, terbit info, terpakai success, batal danger), `amount` money, `expired_at` date, `volunteer.name`, filter status + date range.
- `ViewVoucher`: infolist + relation manager/tabel `uses` (voucher_uses: used_at, registration.registration_code, user.name) + Action `batalkan` (form notes, requiresConfirmation).
- `CreateVoucher`: form dengan `quantity` (numeric, default 1) → pada create panggil `VoucherService::createVouchers()` lalu redirect ke list dengan notifikasi jumlah voucher dibuat.

- [ ] **Step 5: Jalankan test, pastikan lulus** - `php artisan test --compact --filter=VoucherResourceTest` → PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Resources/Vouchers tests/Feature/Filament/VoucherResourceTest.php
git commit -m "feat(voucher): add Filament voucher management resource"
```

---

### Task 8: Frontend bageur (form voucher + halaman relawan)

**Files:**
- Modify: `frontend/src/pages/BookingPage.tsx`
- Create: `frontend/src/pages/RelawanPage.tsx`
- Modify: `frontend/src/App.tsx` (route `/relawan`)
- Create: `frontend/src/lib/voucher.ts` (normalisasi kode + API helper)
- Test: `frontend/src/lib/__tests__/voucher.test.ts` (mengikuti setup test frontend yang sudah ada)

**Interfaces:**
- Consumes: `POST /api/vouchers/verify`, `POST /api/vouchers/bulk-register`, `POST /api/vouchers/volunteer/login`.
- Produces:
  - `normalizeVoucherCode(input: string): string` → uppercase, hanya karakter alfabet voucher, maks 6.
  - Field `voucher_code` di payload registrasi BookingPage (opsional).

- [ ] **Step 1: Tulis test lib yang gagal**

```ts
import { normalizeVoucherCode } from '../voucher';

test('normalizes voucher input', () => {
  expect(normalizeVoucherCode(' ab-cd1e ')).toBe('ABCDE');
  expect(normalizeVoucherCode('a3f9k2')).toBe('A3F9K2');
  expect(normalizeVoucherCode('1234567890')).toHaveLength(6);
});
```

- [ ] **Step 2: Jalankan, pastikan gagal** - `npm run test -- voucher` di `frontend/` → FAIL.

- [ ] **Step 3: Implementasi `frontend/src/lib/voucher.ts`**

```ts
const VOUCHER_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

export function normalizeVoucherCode(input: string): string {
  return input
    .toUpperCase()
    .split('')
    .filter((char) => VOUCHER_ALPHABET.includes(char))
    .join('')
    .slice(0, 6);
}
```

Tambahkan `verifyVoucher(code: string)` dan `bulkRegister(payload)` memakai helper fetch yang sudah dipakai halaman lain (ikuti pola import di BookingPage).

- [ ] **Step 4: Integrasi BookingPage**

- Tambah state `voucherCode`, input teks (maxLength 6, `onChange` → `normalizeVoucherCode`), helper text "Kode 6 karakter dari relawan".
- Tombol "Cek voucher" memanggil `verifyVoucher`; tampilkan pesan sukses/gagal.
- Sertakan `voucher_code` di body submit registrasi bila tidak kosong; tampilkan error `errors.voucher_code` dari server.

- [ ] **Step 5: Halaman `RelawanPage`**

- Form PIN gate: `volunteer_phone` + `pin` → login.
- Setelah login: daftar baris peserta (voucher_code, name, phone_number, edition select, district select, education_level select, school_name, nik, address). Tombol tambah/hapus baris.
- Generate `idempotency_key` sekali per submit (`crypto.randomUUID()`), simpan sampai submit berikutnya.
- Submit → tampil hasil per item (badge sukses/gagal + alasan); tombol "ulangi yang gagal" mengirim ulang hanya item gagal dengan key baru.

- [ ] **Step 6: Jalankan test + build**

```bash
cd frontend && npm run test && npm run build
```

Expected: PASS dan build sukses.

- [ ] **Step 7: Commit**

```bash
git add frontend/src/lib/voucher.ts frontend/src/lib/__tests__/voucher.test.ts frontend/src/pages/BookingPage.tsx frontend/src/pages/RelawanPage.tsx frontend/src/App.tsx
git commit -m "feat(voucher): add voucher field and volunteer bulk page"
```

---

### Task 9: Replikasi ke gemma449

**Files:**
- Modify: seluruh file backend dari Task 1-7 di `/Users/followthevoice/orca/workspaces/gemma449/backend`
- Modify: form registrasi Inertia di `/Users/followthevoice/orca/workspaces/gemma449/backend/resources/js`

**Interfaces:**
- Consumes: struktur identik dari bageur.
- Produces: fitur voucher setara di gemma449.

- [ ] **Step 1: Bandingkan struktur** - pastikan `RegistrationController`, `RegistrationService`, `PaymentTransitionService`, `User`, dan pola Filament sama di gemma449 (`diff` file terkait bageur vs gemma449). Catat perbedaan (mis. kolom `price` vs `amount` di PriceCategory).
- [ ] **Step 2: Salin migration** Task 1 (jika tabel `registrations`/`users` gemma449 identik; sesuaikan nama kolom yang berbeda).
- [ ] **Step 3: Salin model, exception, service, controller, route, Filament resource** dari bageur, sesuaikan namespace/prefix (kode app `GMA` hanya untuk display).
- [ ] **Step 4: Salin test** `tests/Feature/Voucher/*` dan `tests/Unit/VoucherTest.php`; sesuaikan payload helper dengan test registrasi gemma449.
- [ ] **Step 5: Jalankan test voucher**

Run: `php artisan test --compact --filter=Voucher` (di gemma449/backend)
Expected: PASS (hindari full suite yang OOM; filter saja).

- [ ] **Step 6: Frontend Inertia** - tambah field `voucher_code` di halaman form registrasi (`resources/js/pages/...`), plus halaman relawan ringan. Jalankan `npm run build`.
- [ ] **Step 7: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "feat(voucher): replicate voucher system to gemma449"
```

---

### Task 10: Replikasi ke jejaka500

**Files:**
- Modify: seluruh file backend dari Task 1-7 di `/Users/followthevoice/orca/workspaces/jejaka500/backend`
- Modify: frontend React SPA di `/Users/followthevoice/orca/workspaces/jejaka500/frontend` (BookingPage + RelawanPage)

**Interfaces:**
- Consumes: struktur identik dari bageur.
- Produces: fitur voucher setara di jejaka500.

- [ ] **Step 1: Bandingkan struktur** bageur vs jejaka500 untuk file terkait (controller, service, model, Filament).
- [ ] **Step 2: Salin backend** Task 1-7 sesuai perbedaan yang ditemukan (kode app `JJK` hanya display).
- [ ] **Step 3: Salin test backend**, jalankan `php artisan test --compact --filter=Voucher`. Expected: PASS.
- [ ] **Step 4: Salin frontend** dari bageur (BookingPage voucher field, RelawanPage, voucher.ts) sesuai perbedaan halaman jejaka500.
- [ ] **Step 5: Jalankan test + build frontend**

```bash
cd frontend && npm run test && npm run build
```

Expected: PASS.

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "feat(voucher): replicate voucher system to jejaka500"
```

---

### Task 11: Deploy & verifikasi produksi

**Files:**
- Modify (opsional): `.circleci/config.yml` bila perlu memastikan job deploy-cpanel menjalankan migration sebelum request voucher pertama.

**Interfaces:**
- Consumes: migration Task 1 (sudah ada step POST `/api/maintenance/migrate` dengan `DEPLOY_MAINTENANCE_TOKEN` di deploy-cpanel dari pekerjaan sebelumnya).

- [ ] **Step 1: Push ketiga repo**, tunggu pipeline deploy-cpanel sukses.
- [ ] **Step 2: Verifikasi migration jalan**

```bash
curl -s -X POST https://bageur.followtheline.id/api/maintenance/migrate \
  -H "Authorization: Bearer $DEPLOY_MAINTENANCE_TOKEN"
```

Expected: JSON sukses migrate (ulangi untuk domain gemma449 dan jejaka500).

- [ ] **Step 3: Smoke test verify endpoint**

```bash
curl -s -X POST https://bageur.followtheline.id/api/vouchers/verify \
  -H "Content-Type: application/json" -d '{"code":"ZZZZZZ"}'
```

Expected: HTTP 422 dengan pesan "Kode voucher tidak ditemukan" (menandakan route + tabel aktif).

- [ ] **Step 4: Buat voucher uji di Filament admin** lalu verifikasi lewat endpoint dan catat hasilnya.

---

## Self-Review

- **Spec coverage:** F1-F12 → Task 2-8 (single-use: Task 3/4; edisi apa pun: Task 3; kode 6 char: Task 2; 250k: kode 31^6; hybrid: Filament print Task 7 + field HP Task 8; bulk: Task 6; PIN: Task 6; status: Task 2; expiry/cancel: Task 2/3/7; Filament: Task 7; error jelas: Task 5/6/8). E1-E14 → lihat kolom mitigasi spec, test di Review Focus.
- **Type consistency:** `markAsRedeemed`, `validateVoucher`, `redeemVoucher`, `verifyVolunteerPin` dipakai dengan nama sama di seluruh task.
- **Review Focus:** 7 failure mode, masing-masing punya test di task pemilik.
