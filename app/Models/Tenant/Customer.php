<?php

namespace App\Models\Tenant;

use App\Support\Tenant\TenantLocale;
use App\Support\Tenant\WalletAutoLoginToken;
use App\Support\Tenant\WhatsAppPhoneNumber;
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
        'allow_ai_agent_booking',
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
        'allow_ai_agent_booking' => 'boolean',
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

    /** @return HasMany<CustomerAgentToken, $this> */
    public function agentTokens(): HasMany
    {
        return $this->hasMany(CustomerAgentToken::class, 'customer_id');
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

    public static function findByNormalizedPhone(string $rawPhone): ?self
    {
        $trimmed = trim($rawPhone);
        if ($trimmed === '') {
            return null;
        }

        $normalized = self::normalizePhone($trimmed);
        $digits = preg_replace('/\D+/', '', $normalized) ?? '';
        if ($digits === '') {
            return null;
        }

        $dialCode = TenantLocale::dialCode();
        $intlDigits = WhatsAppPhoneNumber::resolve($trimmed, $dialCode);
        $localDigits = $dialCode !== '' && str_starts_with($digits, $dialCode)
            ? substr($digits, strlen($dialCode))
            : $digits;
        $localWithZero = $localDigits !== '' && ! str_starts_with($localDigits, '0')
            ? '0'.$localDigits
            : $localDigits;

        $candidates = array_values(array_unique(array_filter([
            $trimmed,
            $normalized,
            $digits,
            '+'.$digits,
            $intlDigits,
            $intlDigits ? '+'.$intlDigits : null,
            $localDigits,
            $localWithZero,
        ])));

        $direct = self::on('tenant')
            ->whereIn('phone', $candidates)
            ->first();

        if ($direct instanceof self) {
            return $direct;
        }

        $targetTail = strlen($localDigits) >= 8 ? ltrim($localDigits, '0') : ltrim($digits, '0');

        return self::on('tenant')
            ->whereNotNull('phone')
            ->get()
            ->first(function (self $candidate) use ($digits, $intlDigits, $targetTail): bool {
                $candidateDigits = preg_replace('/\D+/', '', (string) $candidate->phone) ?? '';
                if ($candidateDigits === '') {
                    return false;
                }

                if ($candidateDigits === $digits || ($intlDigits !== null && $candidateDigits === $intlDigits)) {
                    return true;
                }

                $candidateIntl = WhatsAppPhoneNumber::resolve($candidateDigits, TenantLocale::dialCode());
                if ($candidateIntl !== null && $intlDigits !== null && $candidateIntl === $intlDigits) {
                    return true;
                }

                return $targetTail !== '' && strlen($targetTail) >= 8 && str_ends_with($candidateDigits, $targetTail);
            });
    }

    public function hasPin(): bool
    {
        return filled($this->password);
    }

    public function walletAutoLoginUrl(?string $target = null): string
    {
        $parameters = ['payload' => WalletAutoLoginToken::make($this)];
        if ($target !== null) {
            $parameters['target'] = $target;
        }

        return route('tenant.wallet.auto-login', $parameters, absolute: false);
    }
}
