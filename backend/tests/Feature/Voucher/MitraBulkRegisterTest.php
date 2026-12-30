<?php

use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::fake());

function bulkRegPayload(array $extra = []): array
{
    $suffix = (string) random_int(100000, 999999);
    $district = District::query()->create([
        'name' => 'Bulk Reg '.$suffix,
        'code' => $suffix,
    ]);

    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta Bulk '.$suffix,
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'email' => 'peserta@example.com',
        'school_name' => 'SMAN Bulk',
    ], $extra);
}

function mitraUser(string $phone = '081200000001'): User
{
    return User::factory()->create([
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($phone),
        'pin_hash' => '123456',
    ]);
}

it('logs a mitra in with the correct pin', function () {
    mitraUser();

    $this->postJson('/api/mitra/login', [
        'phone' => '081200000001',
        'pin' => '123456',
    ])->assertOk()->assertJsonPath('success', true);
});

it('locks the mitra after five wrong pins', function () {
    mitraUser();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/mitra/login', [
            'phone' => '081200000001',
            'pin' => '000000',
        ])->assertStatus(401);
    }

    $this->postJson('/api/mitra/login', [
        'phone' => '081200000001',
        'pin' => '123456',
    ])->assertStatus(423);
});

it('bulk registers and is idempotent on retry', function () {
    mitraUser();
    $vouchers = Voucher::factory()->count(2)->create();

    $payload = [
        'phone' => '081200000001',
        'pin' => '123456',
        'idempotency_key' => '9f8c-test-key',
        'registrations' => [
            ['voucher_code' => $vouchers[0]->code] + bulkRegPayload(),
            ['voucher_code' => $vouchers[1]->code] + bulkRegPayload(),
        ],
    ];

    $first = $this->postJson('/api/mitra/bulk-register', $payload)->assertOk();

    expect($first->json('data.results'))->toHaveCount(2)
        ->and(collect($first->json('data.results'))->every(fn ($r) => $r['success']))->toBeTrue();

    $countBefore = Registration::query()->count();
    $second = $this->postJson('/api/mitra/bulk-register', $payload)->assertOk();

    expect($second->json('data.results'))->toBe($first->json('data.results'))
        ->and(Registration::query()->count())->toBe($countBefore);
});

it('reports per-item failures without aborting the rest', function () {
    mitraUser();
    $voucher = Voucher::factory()->create();

    $payload = [
        'phone' => '081200000001',
        'pin' => '123456',
        'idempotency_key' => 'key-partial',
        'registrations' => [
            ['voucher_code' => $voucher->code] + bulkRegPayload(),
            ['voucher_code' => 'ZZZZZZ'] + bulkRegPayload(),
        ],
    ];

    $results = $this->postJson('/api/mitra/bulk-register', $payload)->assertOk()->json('data.results');

    expect($results[0]['success'])->toBeTrue()
        ->and($results[1]['success'])->toBeFalse()
        ->and($results[1]['error'])->toContain('tidak ditemukan');
});
