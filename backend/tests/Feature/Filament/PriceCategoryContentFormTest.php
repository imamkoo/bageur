<?php

use App\Filament\Resources\PriceCategories\Pages\EditPriceCategory;
use App\Models\PriceCategory;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lets an admin edit edition benefits and description', function () {
    $reguler = PriceCategory::query()->where('slug', 'reguler')->firstOrFail();

    Livewire::test(EditPriceCategory::class, ['record' => $reguler->getRouteKey()])
        ->fillForm([
            'description' => 'Deskripsi dari admin.',
            'benefits' => [['value' => 'Manfaat A'], ['value' => 'Manfaat B']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $reguler->refresh();

    expect($reguler->description)->toBe('Deskripsi dari admin.')
        ->and($reguler->benefits)->toBe(['Manfaat A', 'Manfaat B']);
});

it('lets an admin edit the vip invitation content', function () {
    $vip = PriceCategory::query()->where('slug', 'vip')->firstOrFail();

    Livewire::test(EditPriceCategory::class, ['record' => $vip->getRouteKey()])
        ->fillForm([
            'invitation.kicker' => 'Kicker admin',
            'invitation.title' => 'Judul admin',
            'invitation.description' => 'Deskripsi undangan admin.',
            'invitation.notes' => [['value' => 'Catatan A'], ['value' => 'Catatan B']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $vip->refresh();

    expect($vip->invitation)->toMatchArray([
        'kicker' => 'Kicker admin',
        'title' => 'Judul admin',
        'description' => 'Deskripsi undangan admin.',
        'notes' => ['Catatan A', 'Catatan B'],
    ]);
});
