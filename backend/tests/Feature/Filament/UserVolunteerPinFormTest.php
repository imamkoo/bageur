<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lets an admin set a volunteer pin when creating a user', function () {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Relawan QA',
            'email' => 'relawan-qa@example.com',
            'phone_number' => '6281200000001',
            'role' => 'buyer',
            'password' => 'password-baru',
            'pin' => '4321',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $volunteer = User::query()->where('email', 'relawan-qa@example.com')->firstOrFail();

    expect($volunteer->volunteer_pin_hash)->not->toBe('4321')
        ->and(Hash::check('4321', $volunteer->volunteer_pin_hash))->toBeTrue()
        ->and($volunteer->volunteer_approved_at)->not->toBeNull();
});

it('lets an admin replace a volunteer pin and unlocks it', function () {
    $volunteer = User::factory()->create(['volunteer_pin_hash' => '123456']);
    $volunteer->forceFill([
        'pin_failed_attempts' => 5,
        'pin_locked_until' => now()->addMinutes(15),
    ])->save();

    Livewire::test(EditUser::class, ['record' => $volunteer->getRouteKey()])
        ->fillForm([
            'pin' => '9999',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $volunteer->refresh();

    expect(Hash::check('9999', $volunteer->volunteer_pin_hash))->toBeTrue()
        ->and($volunteer->pin_failed_attempts)->toBe(0)
        ->and($volunteer->pin_locked_until)->toBeNull()
        ->and($volunteer->volunteer_approved_at)->not->toBeNull();
});

it('keeps the existing volunteer pin when the pin field is left blank', function () {
    $volunteer = User::factory()->create(['volunteer_pin_hash' => '123456']);

    Livewire::test(EditUser::class, ['record' => $volunteer->getRouteKey()])
        ->fillForm(['name' => $volunteer->name])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('123456', $volunteer->fresh()->volunteer_pin_hash))->toBeTrue();
});
