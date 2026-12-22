<?php

namespace App\Models;

use App\Exceptions\VoucherException;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone_number',
        'avatar',
        'role',
        'volunteer_pin_hash',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
        'volunteer_pin_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'volunteer_pin_hash' => 'hashed',
            'pin_failed_attempts' => 'integer',
            'pin_locked_until' => 'datetime',
            'volunteer_approved_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    // Top 1% Logic: Satu orang, satu tiket event
    public function registration(): HasOne
    {
        return $this->hasOne(Registration::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isPinLocked(): bool
    {
        return $this->pin_locked_until !== null && $this->pin_locked_until->isFuture();
    }

    /**
     * Verifikasi PIN relawan dengan penguncian sementara setelah 5 kali gagal.
     *
     * @throws VoucherException
     */
    public function verifyVolunteerPin(string $pin): bool
    {
        if ($this->isPinLocked()) {
            throw new VoucherException('PIN_LOCKED', 'PIN terkunci sementara. Coba lagi nanti.');
        }

        if ($this->volunteer_pin_hash !== null && Hash::check($pin, $this->volunteer_pin_hash)) {
            $this->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null])->save();

            return true;
        }

        $attempts = $this->pin_failed_attempts + 1;
        $this->forceFill([
            'pin_failed_attempts' => $attempts,
            'pin_locked_until' => $attempts >= 5 ? now()->addMinutes(15) : null,
        ])->save();

        throw new VoucherException('INVALID_PIN', 'PIN salah');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }
}
