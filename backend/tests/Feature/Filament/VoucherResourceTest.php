<?php

use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Models\User;
use App\Models\Voucher;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('requires a voucher type when creating from admin', function () {
    Livewire::test(CreateVoucher::class)
        ->fillForm(['quantity' => 1, 'status' => Voucher::STATUS_TERSEDIA])
        ->call('create')
        ->assertHasFormErrors(['price_category_slug' => 'required']);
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
    $user = User::factory()->create(['role' => 'mitra']);

    $this->actingAs($user)->get('/admin/vouchers')->assertForbidden();
});

it('locks the status field once a voucher is redeemed', function () {
    $voucher = Voucher::factory()->redeemed()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->assertFormFieldIsDisabled('status');
});

it('keeps the status field editable for an available voucher', function () {
    $voucher = Voucher::factory()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->assertFormFieldIsEnabled('status');
});

it('hides the cancel action for a redeemed voucher', function () {
    $voucher = Voucher::factory()->redeemed()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->assertActionHidden('batalkan');
});

it('offers the cancel action for an available voucher', function () {
    $voucher = Voucher::factory()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->assertActionVisible('batalkan');
});

it('does not offer force delete for vouchers', function () {
    $voucher = Voucher::factory()->create();

    Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
        ->assertActionDoesNotExist('forceDelete');
});
