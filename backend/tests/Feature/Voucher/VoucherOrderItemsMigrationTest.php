<?php

use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Support\VoucherDataBackfill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('backfills one reguler item per legacy order and defaults legacy voucher types', function () {
    $order = VoucherOrder::factory()->create(['quantity' => 5]);
    $order->items()->delete();
    DB::table('voucher_orders')->where('id', $order->id)->update([
        'unit_price' => 35000,
        'cashback_per_voucher' => 2500,
    ]);

    $voucher = Voucher::factory()->create();
    DB::table('vouchers')->where('id', $voucher->id)->update(['price_category_slug' => null]);

    app(VoucherDataBackfill::class)->handle();

    $item = $order->items()->sole();

    expect($item->price_category_slug)->toBe('reguler')
        ->and($item->quantity)->toBe(5)
        ->and($item->unit_price)->toBe(35000)
        ->and($item->cashback_per_voucher)->toBe(2500)
        ->and($voucher->fresh()->price_category_slug)->toBe('reguler');
});

it('does not duplicate items or overwrite existing voucher types when run twice', function () {
    $order = VoucherOrder::factory()->create();
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);

    app(VoucherDataBackfill::class)->handle();
    app(VoucherDataBackfill::class)->handle();

    expect($order->items()->count())->toBe(1)
        ->and($voucher->fresh()->price_category_slug)->toBe('vip');
});

it('allows the legacy order price columns to be null', function () {
    $columns = collect(Schema::getColumns('voucher_orders'));

    expect($columns->firstWhere('name', 'unit_price')['nullable'])->toBeTrue()
        ->and($columns->firstWhere('name', 'cashback_per_voucher')['nullable'])->toBeTrue();
});
