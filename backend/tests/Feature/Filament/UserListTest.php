<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('renders the user list when a self-registered volunteer exists', function () {
    $volunteer = User::factory()->create([
        'role' => 'volunteer',
        'volunteer_pin_hash' => '123456',
    ]);

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertSee($volunteer->name);
});
