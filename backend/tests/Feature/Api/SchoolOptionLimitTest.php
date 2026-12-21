<?php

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
