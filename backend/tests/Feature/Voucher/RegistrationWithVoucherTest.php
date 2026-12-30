<?php

use App\Exceptions\BatchCapacityExceededException;
use App\Models\District;
use App\Models\Registration;
use App\Models\Voucher;
use App\Services\Allocation\PageAllocationService;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;

beforeEach(fn () => Http::fake());

function voucherRegPayload(array $extra = []): array
{
    $suffix = (string) random_int(100000, 999999);
    $district = District::query()->create([
        'name' => 'Voucher Reg '.$suffix,
        'code' => $suffix,
    ]);

    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta Voucher',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'email' => 'peserta@example.com',
        'school_name' => 'SMAN Voucher',
    ], $extra);
}

it('registers a participant with a voucher and marks it redeemed', function () {
    $voucher = Voucher::factory()->create();

    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))
        ->assertCreated();

    $registration = Registration::query()->latest('id')->firstOrFail();

    expect($registration->payment_status)->toBe('success')
        ->and($registration->payment_method)->toBe('cash_voucher')
        ->and($registration->voucher_id)->toBe($voucher->id)
        ->and($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});

it('rejects a voucher that was already used', function () {
    $voucher = Voucher::factory()->redeemed()->create();

    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422)
        ->assertJsonPath('errors.voucher_code.0', 'Voucher sudah digunakan');
});

it('rolls the voucher back when the registration fails inside the transaction', function () {
    $voucher = Voucher::factory()->create();

    $this->mock(PageAllocationService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('claim')->andThrow(new BatchCapacityExceededException('Batch capacity exceeded'));
    });

    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(409);

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA)
        ->and(Registration::query()->where('voucher_id', $voucher->id)->exists())->toBeFalse();
});

it('keeps a voucher redeemed after its registration is soft deleted', function () {
    $voucher = Voucher::factory()->create();
    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))->assertCreated();
    Registration::query()->latest('id')->firstOrFail()->delete();

    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422);

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});

it('only lets one of two sequential registrations use the same voucher', function () {
    $voucher = Voucher::factory()->create();

    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))->assertCreated();
    $this->postJson('/api/register', voucherRegPayload(['voucher_code' => $voucher->code]))
        ->assertStatus(422);

    expect(Registration::query()->where('voucher_id', $voucher->id)->count())->toBe(1);
});
