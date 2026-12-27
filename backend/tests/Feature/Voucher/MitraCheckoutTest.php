<?php

use App\Models\PriceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherOrder;
use Illuminate\Support\Facades\Hash;

it('creates a mitra account and voucher order at checkout', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.quantity', 5)
        ->assertJsonPath('data.created_user', true)
        ->assertJsonPath('data.items.0.price_category_slug', 'reguler')
        ->assertJsonPath('data.items.0.unit_price', $reguler)
        ->assertJsonPath('data.total_amount', 5 * ($reguler - Setting::DEFAULT_CASHBACK_PER_VOUCHER));

    $mitra = User::query()->where('phone_number', '6281200000099')->firstOrFail();

    expect($mitra->role)->toBe('mitra')
        ->and(Hash::check('4321', $mitra->pin_hash))->toBeTrue();

    $this->assertDatabaseHas('voucher_orders', [
        'user_id' => $mitra->id,
        'quantity' => 5,
        'total_amount' => 5 * ($reguler - Setting::DEFAULT_CASHBACK_PER_VOUCHER),
        'status' => VoucherOrder::STATUS_MENUNGGU,
    ]);

    $this->assertDatabaseHas('voucher_order_items', [
        'price_category_slug' => 'reguler',
        'quantity' => 5,
        'unit_price' => $reguler,
    ]);

    $this->postJson('/api/mitra/login', [
        'phone' => '081200000099',
        'pin' => '4321',
    ])->assertOk()->assertJsonPath('data.name', 'Mitra Baru');
});

it('rejects a first purchase below the mitra minimum', function () {
    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY - 1,
    ])->assertStatus(422)->assertJsonValidationErrors('items');

    expect(User::query()->where('phone_number', '6281200000099')->exists())->toBeFalse();
});

it('rejects a purchase below the mitra minimum for an existing account', function () {
    $mitra = User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => Setting::minVoucherQty() - 1,
    ])->assertStatus(422)->assertJsonValidationErrors('items');

    expect(VoucherOrder::query()->where('user_id', $mitra->id)->exists())->toBeFalse();
});

it('applies the configured minimum to existing accounts', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 7);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 6,
    ])->assertStatus(422)->assertJsonValidationErrors('items');

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 7,
    ])->assertCreated()->assertJsonPath('data.quantity', 7);
});

it('exposes the mitra settings for the checkout form', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 6);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 1500);
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 4);

    $this->getJson('/api/mitra/settings')
        ->assertOk()
        ->assertJsonPath('data.min_voucher_qty', 6)
        ->assertJsonPath('data.cashback_per_voucher', 1500)
        ->assertJsonPath('data.min_cashback_qty', 4);
});

it('exposes voucher types in the mitra settings', function () {
    $response = $this->getJson('/api/mitra/settings')->assertOk();
    $types = collect($response->json('data.voucher_types'));

    expect($types->pluck('slug'))->toContain('reguler')
        ->and($types->firstWhere('slug', 'reguler')['price'])->toBe((int) PriceCategory::query()->where('slug', 'reguler')->value('amount'));
});

it('rejects checkout with a wrong pin for an existing account', function () {
    User::factory()->mitra()->create(['phone_number' => '6281200000099']);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '0000',
        'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY,
    ])->assertStatus(401);
});

it('uses the configured minimum and cashback for new orders', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 3);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 1000);
    Setting::put('mitra.min_cashback_qty', 3);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000098',
        'pin' => '4321',
        'quantity' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.total_amount', 3 * ($reguler - 1000));
});

it('gives no cashback below the cashback minimum', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 6);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.items.0.cashback_per_voucher', 0)
        ->assertJsonPath('data.total_amount', 5 * $reguler);

    $this->assertDatabaseHas('voucher_order_items', [
        'quantity' => 5,
        'cashback_per_voucher' => 0,
    ]);
});

it('gives cashback from the configured cashback minimum', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');
    Setting::put('mitra.min_cashback_qty', 5);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.items.0.cashback_per_voucher', Setting::DEFAULT_CASHBACK_PER_VOUCHER)
        ->assertJsonPath('data.total_amount', 5 * ($reguler - Setting::DEFAULT_CASHBACK_PER_VOUCHER));
});

it('creates a mixed order with a per-type breakdown', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');
    $vip = (int) PriceCategory::query()->where('slug', 'vip')->value('amount');
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 5);
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 5);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Campuran',
        'phone' => '081200000097',
        'pin' => '4321',
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => 5],
            ['price_category_slug' => 'vip', 'quantity' => 5],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.quantity', 10)
        ->assertJsonPath('data.items.0.price_category_slug', 'reguler')
        ->assertJsonPath('data.items.1.price_category_slug', 'vip')
        ->assertJsonPath('data.total_amount', 5 * ($reguler - Setting::DEFAULT_CASHBACK_PER_VOUCHER) + 5 * ($vip - Setting::DEFAULT_CASHBACK_PER_VOUCHER));

    $this->assertDatabaseHas('voucher_order_items', ['price_category_slug' => 'reguler', 'quantity' => 5, 'unit_price' => $reguler]);
});

it('rejects an order when one type is below the minimum', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 5);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000096',
        'pin' => '4321',
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => 5],
            ['price_category_slug' => 'vip', 'quantity' => 2],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('items');
});

it('still accepts the legacy single quantity payload as reguler', function () {
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama Payload',
        'phone' => '081200000095',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.items.0.price_category_slug', 'reguler')
        ->assertJsonPath('data.items.0.unit_price', $reguler);
});

it('rejects an order where every type has zero quantity', function () {
    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Nol',
        'phone' => '081200000094',
        'pin' => '4321',
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => 0],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('items');
});

it('never gives cashback larger than the type price', function () {
    PriceCategory::query()->create([
        'slug' => 'murah',
        'name' => 'Murah',
        'amount' => 1000,
        'is_active' => true,
        'requires_pin' => false,
        'sort_order' => 98,
    ]);
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 5);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 2500);
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 5);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Murah',
        'phone' => '081200000093',
        'pin' => '4321',
        'items' => [['price_category_slug' => 'murah', 'quantity' => 5]],
    ])->assertCreated()
        ->assertJsonPath('data.total_amount', 5)
        ->assertJsonPath('data.items.0.cashback_per_voucher', 999);
});
