<?php

use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Models\User;
use App\Models\Voucher;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lists vouchers for admins', function () {
    Voucher::factory()->create();

    $this->get('/admin/vouchers')->assertOk();
});

it('marks a voucher cancelled from the admin', function () {
    $voucher = Voucher::factory()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->callAction('batalkan', data: ['notes' => 'ganti nominal']);

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_BATAL);
});

it('denies non-admins', function () {
    $user = User::factory()->create(['role' => 'volunteer']);

    $this->actingAs($user)->get('/admin/vouchers')->assertForbidden();
});
