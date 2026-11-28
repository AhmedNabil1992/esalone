<?php

namespace App\Models\Tenant;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'address',
        'balance',
        'points',
        'customer_level_id',
        'is_active',
        'password',
        'wallet_token',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'wallet_token',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'points' => 'decimal:2',
        'customer_level_id' => 'integer',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    /** @return BelongsTo<CustomerLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(CustomerLevel::class, 'customer_level_id');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CustomerCredit::class);
    }

    public function playSessions(): HasMany
    {
        return $this->hasMany(PlaySessions::class, 'customer_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'customer_id');
    }

    public function ensureWalletToken(): string
    {
        if (is_string($this->wallet_token) && preg_match('/^[a-f0-9]{64}$/', $this->wallet_token) === 1) {
            return $this->wallet_token;
        }

        $token = bin2hex(random_bytes(32));
        $this->forceFill(['wallet_token' => $token])->save();

        return $token;
    }

    public static function normalizePhone(string $phone): string
    {
        $trimmed = trim($phone);
        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        return ($hasPlus && $digits !== '' ? '+' : '').$digits;
    }
}
