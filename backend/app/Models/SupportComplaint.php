<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SupportComplaint extends Model
{
    public const CATEGORY_REGISTRATION = 'registration';

    public const CATEGORY_PAYMENT = 'payment';

    public const CATEGORY_DATA = 'data';

    public const CATEGORY_OTHER = 'other';

    protected $fillable = [
        'name',
        'email',
        'category',
        'registration_code',
        'message',
        'handled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allowedCategories(): array
    {
        return [
            self::CATEGORY_REGISTRATION,
            self::CATEGORY_PAYMENT,
            self::CATEGORY_DATA,
            self::CATEGORY_OTHER,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            self::CATEGORY_REGISTRATION => 'Pendaftaran',
            self::CATEGORY_PAYMENT => 'Pembayaran',
            self::CATEGORY_DATA => 'Data pribadi',
            self::CATEGORY_OTHER => 'Lainnya',
        ];
    }

    public function isHandled(): bool
    {
        return $this->handled_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnhandled(Builder $query): Builder
    {
        return $query->whereNull('handled_at');
    }
}
