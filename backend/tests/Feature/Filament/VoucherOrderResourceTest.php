<?php

use App\Filament\Resources\VoucherOrders\Pages\ListVoucherOrders;
use App\Filament\Resources\VoucherOrders\Pages\ViewVoucherOrder;
use App\Filament\Resources\VoucherOrders\RelationManagers\VouchersRelationManager;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('lists voucher orders for admins', function () {
    $order = VoucherOrder::factory()->create();

    $this->get('/admin/voucher-orders')->assertOk();

    Livewire::test(ListVoucherOrders::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$order]);
});

it('shows the voucher order detail with its vouchers', function () {
    $order = VoucherOrder::factory()->paid()->create(['quantity' => 5]);
    $voucher = Voucher::factory()->create([
        'voucher_order_id' => $order->id,
        'mitra_id' => $order->user_id,
    ]);

    Livewire::test(ViewVoucherOrder::class, ['record' => $order->getRouteKey()])
        ->assertOk()
        ->assertSee($order->order_code);

    Livewire::test(VouchersRelationManager::class, [
        'ownerRecord' => $order,
        'pageClass' => ViewVoucherOrder::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$voucher]);
});

it('shows the type and item breakdown on the voucher order page', function () {
    $order = VoucherOrder::factory()->paid()->create(['quantity' => 5]);

    Livewire::test(ViewVoucherOrder::class, ['record' => $order->getRouteKey()])
        ->assertOk()
        ->assertSee('Reguler');
});

it('denies non-admins from the voucher orders admin', function () {
    $this->actingAs(User::factory()->mitra()->create());

    $this->get('/admin/voucher-orders')->assertForbidden();
});
