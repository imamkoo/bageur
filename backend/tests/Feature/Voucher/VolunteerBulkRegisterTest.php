<?php

use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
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
        'school_name' => 'SMAN Bulk',
    ], $extra);
}

function volunteerUser(string $phone = '081200000001'): User
{
    return User::factory()->create([
        'phone_number' => $phone,
        'volunteer_pin_hash' => '123456',
        'volunteer_approved_at' => now(),
    ]);
}

it('logs a volunteer in with the correct pin', function () {
    volunteerUser();

    $this->postJson('/api/vouchers/volunteer/login', [
        'volunteer_phone' => '081200000001',
        'pin' => '123456',
    ])->assertOk()->assertJsonPath('success', true);
});

it('locks the volunteer after five wrong pins', function () {
    volunteerUser();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/vouchers/volunteer/login', [
            'volunteer_phone' => '081200000001',
            'pin' => '000000',
        ])->assertStatus(401);
    }

    $this->postJson('/api/vouchers/volunteer/login', [
        'volunteer_phone' => '081200000001',
        'pin' => '123456',
    ])->assertStatus(423);
});

it('bulk registers and is idempotent on retry', function () {
    volunteerUser();
    $vouchers = Voucher::factory()->count(2)->create();

    $payload = [
        'volunteer_phone' => '081200000001',
        'pin' => '123456',
        'idempotency_key' => '9f8c-test-key',
        'registrations' => [
            ['voucher_code' => $vouchers[0]->code] + bulkRegPayload(),
            ['voucher_code' => $vouchers[1]->code] + bulkRegPayload(),
        ],
    ];

    $first = $this->postJson('/api/vouchers/bulk-register', $payload)->assertOk();

    expect($first->json('data.results'))->toHaveCount(2)
        ->and(collect($first->json('data.results'))->every(fn ($r) => $r['success']))->toBeTrue();

    $countBefore = Registration::query()->count();
    $second = $this->postJson('/api/vouchers/bulk-register', $payload)->assertOk();

    expect($second->json('data.results'))->toBe($first->json('data.results'))
        ->and(Registration::query()->count())->toBe($countBefore);
});

it('reports per-item failures without aborting the rest', function () {
    volunteerUser();
    $voucher = Voucher::factory()->create();

    $payload = [
        'volunteer_phone' => '081200000001',
        'pin' => '123456',
        'idempotency_key' => 'key-partial',
        'registrations' => [
            ['voucher_code' => $voucher->code] + bulkRegPayload(),
            ['voucher_code' => 'ZZZZZZ'] + bulkRegPayload(),
        ],
    ];

    $results = $this->postJson('/api/vouchers/bulk-register', $payload)->assertOk()->json('data.results');

    expect($results[0]['success'])->toBeTrue()
        ->and($results[1]['success'])->toBeFalse()
        ->and($results[1]['error'])->toContain('tidak ditemukan');
});
