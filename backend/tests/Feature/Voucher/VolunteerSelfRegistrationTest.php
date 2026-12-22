<?php

use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('registers a volunteer that cannot log in before admin approval', function () {
    $this->postJson('/api/vouchers/volunteer/register', [
        'name' => 'Relawan Baru',
        'volunteer_phone' => '6281200000099',
        'pin' => '4321',
    ])->assertCreated()->assertJsonPath('success', true);

    $volunteer = User::query()->where('phone_number', '6281200000099')->firstOrFail();

    expect($volunteer->volunteer_approved_at)->toBeNull()
        ->and($volunteer->role)->toBe('volunteer')
        ->and(Hash::check('4321', $volunteer->volunteer_pin_hash))->toBeTrue();

    $this->postJson('/api/vouchers/volunteer/login', [
        'volunteer_phone' => '6281200000099',
        'pin' => '4321',
    ])->assertStatus(403)->assertJsonPath('message', 'Akun relawan menunggu persetujuan admin.');

    $volunteer->forceFill(['volunteer_approved_at' => now()])->save();

    $this->postJson('/api/vouchers/volunteer/login', [
        'volunteer_phone' => '6281200000099',
        'pin' => '4321',
    ])->assertOk()->assertJsonPath('success', true);
});

it('rejects self registration with an already registered phone', function () {
    User::factory()->create(['phone_number' => '6281200000099']);

    $this->postJson('/api/vouchers/volunteer/register', [
        'name' => 'Relawan Baru',
        'volunteer_phone' => '6281200000099',
        'pin' => '4321',
    ])->assertStatus(422)->assertJsonValidationErrors('volunteer_phone');
});

it('lets an admin approve a pending volunteer from the user edit page', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $volunteer = User::factory()->create(['volunteer_pin_hash' => '4321']);

    Livewire::test(EditUser::class, ['record' => $volunteer->getRouteKey()])
        ->callAction('setujuiRelawan');

    expect($volunteer->fresh()->volunteer_approved_at)->not->toBeNull();
});
