<?php

use App\Models\University;
use Database\Seeders\UniversitySeeder;

function makeUniversity(string $name, string $city, ?string $province, string $type = 'PTS'): University
{
    return University::query()->create([
        'name' => $name,
        'type' => $type,
        'city' => $city,
        'province' => $province,
    ]);
}

it('lists campuses with their province', function () {
    makeUniversity('Universitas Padjadjaran', 'Kab. Sumedang', 'Jawa Barat', 'PTN');

    test()->getJson('/api/universities')
        ->assertSuccessful()
        ->assertJsonPath('data.0.name', 'Universitas Padjadjaran')
        ->assertJsonPath('data.0.province', 'Jawa Barat');
});

it('filters the campus catalog by search term', function () {
    makeUniversity('Universitas Padjadjaran', 'Kab. Sumedang', 'Jawa Barat');
    makeUniversity('Institut Teknologi Bandung', 'Kota Bandung', 'Jawa Barat');

    test()->getJson('/api/universities?search=padjadjaran')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Universitas Padjadjaran');
});

it('orders campuses near the given city first, then same province, then the rest', function () {
    makeUniversity('Kampus Surabaya', 'Kota Surabaya', 'Jawa Timur');
    makeUniversity('Kampus Sumedang', 'Kab. Sumedang', 'Jawa Barat');
    makeUniversity('Kampus Bandung', 'Kota Bandung', 'Jawa Barat');

    $names = collect(test()->getJson('/api/universities?near=Bandung')->json('data'))->pluck('name')->all();

    expect($names)->toBe(['Kampus Bandung', 'Kampus Sumedang', 'Kampus Surabaya']);
});

it('limits the number of campuses returned', function () {
    foreach (range(1, 5) as $i) {
        makeUniversity("Kampus {$i}", 'Kota Bandung', 'Jawa Barat');
    }

    test()->getJson('/api/universities?limit=2')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});

it('seeds the real campus snapshot with city and province', function () {
    $this->seed(UniversitySeeder::class);

    expect(University::query()->count())->toBeGreaterThan(3000);

    $unpad = University::query()->where('name', 'Universitas Padjadjaran')->first();

    expect($unpad)->not->toBeNull()
        ->and($unpad->city)->toBe('Kab. Sumedang')
        ->and($unpad->province)->toBe('Jawa Barat')
        ->and($unpad->type)->toBe('PTN');
});
