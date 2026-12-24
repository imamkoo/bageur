<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lets an admin set a mitra pin when creating a user', function () {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Mitra QA',
            'email' => 'mitra-qa@example.com',
            'phone_number' => '6281200000001',
            'role' => 'buyer',
            'password' => 'password-baru',
            'pin' => '4321',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $mitra = User::query()->where('email', 'mitra-qa@example.com')->firstOrFail();

    expect($mitra->pin_hash)->not->toBe('4321')
        ->and(Hash::check('4321', $mitra->pin_hash))->toBeTrue();
});

it('lets an admin replace a mitra pin and unlocks it', function () {
    $mitra = User::factory()->create(['pin_hash' => '123456']);
    $mitra->forceFill([
        'pin_failed_attempts' => 5,
        'pin_locked_until' => now()->addMinutes(15),
    ])->save();

    Livewire::test(EditUser::class, ['record' => $mitra->getRouteKey()])
        ->fillForm([
            'pin' => '9999',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $mitra->refresh();

    expect(Hash::check('9999', $mitra->pin_hash))->toBeTrue()
        ->and($mitra->pin_failed_attempts)->toBe(0)
        ->and($mitra->pin_locked_until)->toBeNull();
});

it('keeps the existing mitra pin when the pin field is left blank', function () {
    $mitra = User::factory()->create(['pin_hash' => '123456']);

    Livewire::test(EditUser::class, ['record' => $mitra->getRouteKey()])
        ->fillForm(['name' => $mitra->name])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('123456', $mitra->fresh()->pin_hash))->toBeTrue();
});
