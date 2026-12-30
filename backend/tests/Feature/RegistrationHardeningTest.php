<?php

use App\Exceptions\BatchCapacityExceededException;
use App\Models\District;
use App\Models\Registration;
use App\Services\Allocation\PageAllocationService;
use App\Support\RetryOnUniqueViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

function makeHardeningDistrict(string $name, string $code): District
{
    return District::query()->create([
        'name' => $name,
        'code' => $code,
    ]);
}

/**
 * @return array<string, mixed>
 */
function hardeningRegistrationPayload(District $district, array $overrides = []): array
{
    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMP',
        'edition' => 'reguler',
        'name' => 'Nadia Duplikat',
        'phone_number' => '6281200000100',
        'email' => 'peserta@example.com',
        'school_name' => 'SMPN 2 Bandung',
    ], $overrides);
}

it('returns the existing registration when the same submission is sent twice', function () {
    Queue::fake();

    $district = makeHardeningDistrict('Bandung Wetan', '327302');
    $payload = hardeningRegistrationPayload($district);

    $first = $this->postJson('/api/register', $payload)->assertCreated();

    $second = $this->postJson('/api/register', $payload)
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $first->json('data.registration_code'));

    expect(Registration::query()->count())->toBe(1)
        ->and($second->json('data.registration_code'))->toBe($first->json('data.registration_code'));
});

it('still creates a separate registration for a different phone number', function () {
    Queue::fake();

    $district = makeHardeningDistrict('Bandung Kidul', '327303');

    $this->postJson('/api/register', hardeningRegistrationPayload($district))->assertCreated();
    $this->postJson('/api/register', hardeningRegistrationPayload($district, [
        'phone_number' => '6281200000101',
    ]))->assertCreated();

    expect(Registration::query()->count())->toBe(2);
});

it('blocks a second registration from a different school with the same identity', function () {
    Queue::fake();

    $district = makeHardeningDistrict('Bandung Timur', '327304');

    $first = $this->postJson('/api/register', hardeningRegistrationPayload($district))->assertCreated();
    $this->postJson('/api/register', hardeningRegistrationPayload($district, [
        'school_name' => 'SMPN 3 Bandung',
    ]))
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $first->json('data.registration_code'));

    expect(Registration::query()->count())->toBe(1);
});

it('keeps the identity blocked after the duplicate window until the old registration is released', function () {
    Queue::fake();

    $district = makeHardeningDistrict('Bandung Selatan', '327305');
    $payload = hardeningRegistrationPayload($district);

    $first = $this->postJson('/api/register', $payload)->assertCreated();

    Registration::query()->update([
        'created_at' => now()->subMinutes(11),
    ]);

    // Jendela anti-submit-ganda sudah lewat, tetapi identitas tetap dipegang
    // pendaftaran pending sampai job expiry melepasnya.
    $this->postJson('/api/register', $payload)
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $first->json('data.registration_code'));

    Registration::query()->whereKey($first->json('data.id'))->firstOrFail()
        ->update(['payment_status' => 'canceled']);

    $this->postJson('/api/register', $payload)->assertCreated();

    expect(Registration::query()->count())->toBe(2);
});

it('returns a conflict instead of a server error when batch capacity is exhausted', function () {
    Queue::fake();

    $district = makeHardeningDistrict('Bandung Utara', '327306');

    $this->mock(PageAllocationService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('claim')->andThrow(new BatchCapacityExceededException('Batch capacity exceeded'));
    });

    $this->postJson('/api/register', hardeningRegistrationPayload($district))
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    expect(Registration::query()->count())->toBe(0);
});

it('retries a batch creation that collides on a unique index', function () {
    $attempts = 0;

    $result = RetryOnUniqueViolation::run(function () use (&$attempts): string {
        $attempts++;

        if ($attempts < 3) {
            throw new QueryException(
                'sqlite',
                'insert into "batches" ("slug") values (?)',
                ['mushaf-reguler-smp-bandung-1'],
                new PDOException('UNIQUE constraint failed: batches.slug', '23000'),
            );
        }

        return 'created';
    }, 4);

    expect($result)->toBe('created')
        ->and($attempts)->toBe(3);
});

it('does not retry a database error that is not a unique violation', function () {
    $attempts = 0;

    expect(function () use (&$attempts): void {
        RetryOnUniqueViolation::run(function () use (&$attempts): void {
            $attempts++;

            throw new QueryException(
                'sqlite',
                'select * from missing_table',
                [],
                new PDOException('no such table: missing_table', 42),
            );
        }, 4);
    })->toThrow(QueryException::class);

    expect($attempts)->toBe(1);
});
