<?php

use App\Exceptions\VoucherException;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Voucher\VoucherService;
use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => Http::fake());

function qaRegistrationPayload(array $extra = []): array
{
    $suffix = (string) random_int(100000, 999999);
    $district = District::query()->create([
        'name' => 'QA District '.$suffix,
        'code' => $suffix,
    ]);

    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta QA '.$suffix,
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'email' => 'peserta@example.com',
        'school_name' => 'SMAN QA',
    ], $extra);
}

function qaMitra(string $phone = '081299990001'): User
{
    return User::factory()->create([
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($phone),
        'pin_hash' => '654321',
    ]);
}

it('normalizes lowercase and padded codes on verify', function () {
    $voucher = Voucher::factory()->create();

    $this->postJson('/api/vouchers/verify', ['code' => '  '.strtolower($voucher->code).' '])
        ->assertOk()
        ->assertJsonPath('data.code', $voucher->code);
});

it('rejects a voucher for a different edition on verify', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'reguler']);

    $this->postJson('/api/vouchers/verify', ['code' => $voucher->code, 'edition' => 'vip'])
        ->assertStatus(422)
        ->assertJsonPath('errors.code.0', 'Voucher jenis Reguler hanya bisa dipakai untuk peserta VIP.');
});

it('rejects malformed verify input', function () {
    $this->postJson('/api/vouchers/verify', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');

    $this->postJson('/api/vouchers/verify', ['code' => 'ABCDEFGHJKM'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');
});

it('throttles verify attempts', function () {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/vouchers/verify', ['code' => 'ZZZZZZ'])->assertStatus(422);
    }

    $this->postJson('/api/vouchers/verify', ['code' => 'ZZZZZZ'])->assertStatus(429);
});

it('rejects an unknown voucher code at registration without side effects', function () {
    $countBefore = Registration::query()->count();

    $this->postJson('/api/register', qaRegistrationPayload(['voucher_code' => 'ZZZZZZ']))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Kode voucher tidak ditemukan');

    expect(Registration::query()->count())->toBe($countBefore);
});

it('rejects an edition-specific voucher on another edition without consuming it', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);
    $countBefore = Registration::query()->count();

    $this->postJson('/api/register', qaRegistrationPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Voucher jenis VIP hanya bisa dipakai untuk peserta Reguler.');

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA)
        ->and(Registration::query()->count())->toBe($countBefore);
});

it('rejects an expired voucher at registration', function () {
    $voucher = Voucher::factory()->create(['expired_at' => now()->subMinute()]);

    $this->postJson('/api/register', qaRegistrationPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Voucher sudah kedaluwarsa');

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA);
});

it('refuses to attach a second voucher to a registration that already used one', function () {
    $payload = qaRegistrationPayload();
    $first = Voucher::factory()->create();

    $this->postJson('/api/register', $payload + ['voucher_code' => $first->code])
        ->assertCreated();

    $registration = Registration::query()->latest('id')->firstOrFail();

    // Simulasikan pendaftaran yang sudah memakai voucher lalu status bayarnya
    // kembali pending (mis. koreksi manual / webhook gagal).
    $registration->update(['payment_status' => 'pending']);

    $second = Voucher::factory()->create();

    // Aturan satu identitas satu pendaftaran menolak lebih dulu lewat API.
    $this->postJson('/api/register', $payload + ['voucher_code' => $second->code])
        ->assertStatus(409);

    // Guard khusus voucher tetap berlaku di level service.
    expect(fn () => app(VoucherService::class)->redeemVoucher($second->code, $registration->fresh()))
        ->toThrow(VoucherException::class);

    expect($second->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA);
});

it('unlocks the mitra pin after fifteen minutes', function () {
    qaMitra();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/mitra/login', [
            'phone' => '081299990001',
            'pin' => '000000',
        ])->assertStatus(401);
    }

    $this->travel(16)->minutes();

    $this->postJson('/api/mitra/login', [
        'phone' => '081299990001',
        'pin' => '654321',
    ])->assertOk()->assertJsonPath('success', true);
});

it('rejects bulk register with a wrong pin without creating registrations', function () {
    qaMitra();
    $voucher = Voucher::factory()->create();
    $countBefore = Registration::query()->count();

    $this->postJson('/api/mitra/bulk-register', [
        'phone' => '081299990001',
        'pin' => '000000',
        'idempotency_key' => 'qa-wrong-pin',
        'registrations' => [
            ['voucher_code' => $voucher->code] + qaRegistrationPayload(),
        ],
    ])->assertStatus(401);

    expect(Registration::query()->count())->toBe($countBefore)
        ->and($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA);
});

it('rejects bulk register payloads above fifty items', function () {
    qaMitra();

    $this->postJson('/api/mitra/bulk-register', [
        'phone' => '081299990001',
        'pin' => '654321',
        'idempotency_key' => 'qa-too-many',
        'registrations' => array_fill(0, 51, ['voucher_code' => 'ZZZZZZ']),
    ])->assertStatus(422)->assertJsonValidationErrors('registrations');
});

it('creates many vouchers from one admin save', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(CreateVoucher::class)
        ->fillForm([
            'quantity' => 3,
            'status' => Voucher::STATUS_TERSEDIA,
            'price_category_slug' => 'reguler',
            'notes' => 'QA bulk create',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(VoucherResource::getUrl('index'));

    expect(Voucher::query()->where('notes', 'QA bulk create')->count())->toBe(3);
});

it('clamps the voucher quantity to a minimum of one without an upper bound', function () {
    $service = app(VoucherService::class);

    expect($service->createVouchers(['quantity' => 0, 'price_category_slug' => 'reguler', 'notes' => 'QA clamp low'])->count())->toBe(1)
        ->and($service->createVouchers(['quantity' => 501, 'price_category_slug' => 'reguler', 'notes' => 'QA no upper bound'])->count())->toBe(501);
});

it('accepts lowercase and padded voucher codes at registration', function () {
    $voucher = Voucher::factory()->create();

    $this->postJson('/api/register', qaRegistrationPayload([
        'voucher_code' => '  '.strtolower($voucher->code).' ',
    ]))->assertCreated();

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});

it('rejects a cancelled voucher at registration', function () {
    $voucher = Voucher::factory()->cancelled()->create();

    $this->postJson('/api/register', qaRegistrationPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Voucher sudah dibatalkan');
});

it('rejects a soft deleted voucher at registration', function () {
    $voucher = Voucher::factory()->create();
    $voucher->delete();

    $this->postJson('/api/register', qaRegistrationPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Kode voucher tidak ditemukan');
});

it('lists only the logged in mitra own vouchers', function () {
    $mitra = qaMitra();
    $other = User::factory()->create([
        'phone_number' => '6281299990002',
        'pin_hash' => '111111',
    ]);

    $own = Voucher::factory()->create(['mitra_id' => $mitra->id]);
    Voucher::factory()->create(['mitra_id' => $other->id]);

    $response = $this->postJson('/api/mitra/my-vouchers', [
        'phone' => '081299990001',
        'pin' => '654321',
    ])->assertOk();

    expect(collect($response->json('data'))->pluck('code')->all())->toBe([$own->code]);
});
