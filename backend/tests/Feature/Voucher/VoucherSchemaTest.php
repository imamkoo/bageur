<?php

use Illuminate\Support\Facades\Schema;

it('creates voucher schema', function () {
    expect(Schema::hasTable('vouchers'))->toBeTrue()
        ->and(Schema::hasColumns('vouchers', ['code', 'status', 'expired_at', 'used_by_registration_id']))->toBeTrue()
        ->and(Schema::hasTable('voucher_uses'))->toBeTrue()
        ->and(Schema::hasColumn('registrations', 'voucher_id'))->toBeTrue()
        ->and(Schema::hasColumn('registrations', 'payment_method'))->toBeTrue()
        ->and(Schema::hasColumns('users', ['volunteer_pin_hash', 'pin_failed_attempts', 'pin_locked_until', 'volunteer_approved_at']))->toBeTrue();
});
