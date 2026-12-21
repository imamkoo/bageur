<?php

use App\Filament\Resources\PriceCategories\Pages\EditPriceCategory;
use App\Models\PriceCategory;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lets an admin set the trial pin without storing it in plain text', function () {
    $trial = PriceCategory::query()->where('slug', 'uji_coba')->firstOrFail();

    Livewire::test(EditPriceCategory::class, ['record' => $trial->getRouteKey()])
        ->fillForm([
            'access_pin' => 'PIN123',
            'requires_pin' => true,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $trial->refresh();

    expect($trial->verifyPin('PIN123'))->toBeTrue()
        ->and($trial->access_pin)->not->toBe('PIN123')
        ->and($trial->requires_pin)->toBeTrue();
});

it('keeps the existing pin when the pin field is left blank', function () {
    $trial = PriceCategory::query()->where('slug', 'uji_coba')->firstOrFail();
    $trial->update(['access_pin' => 'PIN123']);

    Livewire::test(EditPriceCategory::class, ['record' => $trial->getRouteKey()])
        ->fillForm(['name' => 'Mushaf Uji Coba'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($trial->fresh()->verifyPin('PIN123'))->toBeTrue();
});
