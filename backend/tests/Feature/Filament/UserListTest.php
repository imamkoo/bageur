<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('renders the user list when a self-registered mitra exists', function () {
    $mitra = User::factory()->create([
        'role' => 'mitra',
        'pin_hash' => '123456',
    ]);

    Livewire::test(ListUsers::class)
        ->assertSuccessful()
        ->assertSee($mitra->name);
});
