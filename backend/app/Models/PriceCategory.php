<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class PriceCategory extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_pin' => 'boolean',
            'amount' => 'integer',
            'sort_order' => 'integer',
            'benefits' => 'array',
            'invitation' => 'array',
        ];
    }

    protected $fillable = [
        'slug',
        'name',
        'amount',
        'is_active',
        'requires_pin',
        'access_pin',
        'sort_order',
        'description',
        'benefits',
        'invitation',
    ];

    /**
     * PIN tidak boleh pernah ikut terserialisasi ke API/JSON.
     *
     * @var list<string>
     */
    protected $hidden = ['access_pin'];

    /**
     * Hash PIN saat diisi dari admin, sehingga nilai rahasia tidak pernah
     * tersimpan sebagai teks biasa.
     */
    protected function accessPin(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => filled($value) ? Hash::make($value) : null,
        );
    }

    public function pinIsConfigured(): bool
    {
        return filled($this->access_pin);
    }

    public function verifyPin(?string $pin): bool
    {
        return filled($pin)
            && $this->pinIsConfigured()
            && Hash::check((string) $pin, (string) $this->access_pin);
    }

    /**
     * @param  Builder<PriceCategory>  $query
     * @return Builder<PriceCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Kategori yang punya jenis voucher sendiri: aktif dan tanpa PIN.
     *
     * @param  Builder<PriceCategory>  $query
     * @return Builder<PriceCategory>
     */
    public function scopeVoucherEligible(Builder $query): Builder
    {
        return $query->active()->where('requires_pin', false);
    }
}
