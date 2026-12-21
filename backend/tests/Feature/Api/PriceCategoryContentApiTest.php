<?php

use App\Models\PriceCategory;

it('exposes editable edition content fields on public price categories', function () {
    PriceCategory::query()->where('slug', 'reguler')->firstOrFail()->update([
        'description' => 'Deskripsi edisi reguler.',
        'benefits' => ['Manfaat A', 'Manfaat B'],
        'invitation' => null,
    ]);

    $data = $this->getJson('/api/price-categories')
        ->assertSuccessful()
        ->json('data');

    $reguler = collect($data)->firstWhere('slug', 'reguler');
    $vip = collect($data)->firstWhere('slug', 'vip');

    expect($reguler)->toHaveKeys(['description', 'benefits', 'invitation'])
        ->and($reguler['description'])->toBe('Deskripsi edisi reguler.')
        ->and($reguler['benefits'])->toBe(['Manfaat A', 'Manfaat B'])
        ->and($reguler['invitation'])->toBeNull()
        ->and($vip)->toHaveKeys(['description', 'benefits', 'invitation'])
        ->and($vip['invitation'])->toBeArray()
        ->and($vip['invitation']['title'] ?? null)->not->toBeEmpty();
});
