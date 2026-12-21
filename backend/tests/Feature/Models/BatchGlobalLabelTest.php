<?php

use App\Models\Batch;
use App\Models\District;

it('labels global batches by their program', function () {
    $district = District::query()->create(['name' => 'Label District', 'code' => '3273010']);

    $vip = Batch::query()->create([
        'name' => 'Mushaf VIP I',
        'district_id' => null,
        'batch_number' => 'V1',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    $trial = Batch::query()->create([
        'name' => 'Mushaf Uji Coba I',
        'district_id' => null,
        'batch_number' => 'U1',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    $regular = Batch::query()->create([
        'name' => 'Mushaf SMA Label District I',
        'district_id' => $district->id,
        'batch_number' => '1',
        'education_level' => 'SMA',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    expect($vip->globalLabel())->toBe('VIP Global')
        ->and($trial->globalLabel())->toBe('Uji Coba Global')
        ->and($regular->globalLabel())->toBeNull()
        ->and($trial->isTrialGlobal())->toBeTrue()
        ->and($vip->isTrialGlobal())->toBeFalse();
});

it('keeps vip and trial global scopes apart', function () {
    Batch::query()->create([
        'name' => 'Mushaf VIP I',
        'district_id' => null,
        'batch_number' => 'V1',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    Batch::query()->create([
        'name' => 'Mushaf Uji Coba I',
        'district_id' => null,
        'batch_number' => 'U1',
        'max_capacity' => 10,
        'is_full' => false,
    ]);

    expect(Batch::query()->vipGlobal()->pluck('name')->all())->toBe(['Mushaf VIP I'])
        ->and(Batch::query()->trialGlobal()->pluck('name')->all())->toBe(['Mushaf Uji Coba I']);
});
