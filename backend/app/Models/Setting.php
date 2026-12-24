<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const KEY_MIN_VOUCHER_QTY = 'mitra.min_voucher_qty';

    public const KEY_CASHBACK_PER_VOUCHER = 'mitra.cashback_per_voucher';

    public const KEY_MIN_CASHBACK_QTY = 'mitra.min_cashback_qty';

    public const DEFAULT_MIN_VOUCHER_QTY = 5;

    public const DEFAULT_CASHBACK_PER_VOUCHER = 2500;

    public const DEFAULT_MIN_CASHBACK_QTY = 5;

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getInt(string $key, int $default): int
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public static function put(string $key, int|string|null $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value],
        );
    }

    public static function minVoucherQty(): int
    {
        return max(1, static::getInt(self::KEY_MIN_VOUCHER_QTY, self::DEFAULT_MIN_VOUCHER_QTY));
    }

    public static function cashbackPerVoucher(): int
    {
        return max(0, static::getInt(self::KEY_CASHBACK_PER_VOUCHER, self::DEFAULT_CASHBACK_PER_VOUCHER));
    }

    public static function minCashbackQty(): int
    {
        return max(1, static::getInt(self::KEY_MIN_CASHBACK_QTY, self::DEFAULT_MIN_CASHBACK_QTY));
    }
}
