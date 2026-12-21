<?php

use App\Models\District;
use App\Models\Mosque;

it('exposes up to 500 active mosque options for a district', function () {
    $district = District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    for ($i = 1; $i <= 60; $i++) {
        Mosque::query()->create([
            'name' => sprintf('Masjid Uji %02d', $i),
            'district_name' => 'sukasari',
            'city' => 'Kota Bandung',
            'province' => 'Jawa Barat',
            'source' => 'manual',
            'is_active' => true,
        ]);
    }

    $this->getJson('/api/mosques?district_id='.$district->id.'&limit=500')
        ->assertOk()
        ->assertJsonCount(60, 'data')
        ->assertJsonPath('meta.count', 60);

    $this->getJson('/api/mosques?district_id='.$district->id.'&limit=501')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('limit');
});
