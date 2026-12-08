<?php

declare(strict_types=1);

namespace App\Services\Tenant\AgentBooking;

use App\Models\Tenant\SystemConfig;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class AgentBookingSettings
{
    public static function isEnabled(): bool
    {
        return self::readBool('sys_ai_agent_booking_enabled', true);
    }

    public static function allowPinMethod(): bool
    {
        return self::readBool('sys_ai_agent_allow_pin', true);
    }

    public static function allowOtpMethod(): bool
    {
        return self::readBool('sys_ai_agent_allow_otp', true);
    }

    public static function allowOAuthMethod(): bool
    {
        return self::readBool('sys_ai_agent_allow_oauth', true);
    }

    public static function defaultBookingStatus(): string
    {
        $status = self::readSetting('sys_ai_agent_default_status', 'requested');

        return in_array($status, ['requested', 'confirmed'], true) ? $status : 'requested';
    }

    public static function maxActiveBookingsPerCustomer(): int
    {
        $max = (int) self::readSetting('sys_ai_agent_max_active_bookings', '3');

        return max(1, min(20, $max));
    }

    public static function notifyCustomerOnWhatsApp(): bool
    {
        return self::readBool('sys_ai_agent_whatsapp_notify', true);
    }

    public static function customChatGptUrl(): ?string
    {
        return self::readHttpsUrl('sys_ai_agent_chatgpt_url');
    }

    public static function customGeminiUrl(): ?string
    {
        return self::readHttpsUrl('sys_ai_agent_gemini_url');
    }

    public static function pinSessionTtlMinutes(): int
    {
        return 30;
    }

    public static function otpTtlMinutes(): int
    {
        return 10;
    }

    /**
     * @return list<string>
     */
    public static function supportedAuthMethods(): array
    {
        if (! self::isEnabled()) {
            return [];
        }

        $methods = [];
        if (self::allowPinMethod()) {
            $methods[] = 'pin';
        }
        if (self::allowOtpMethod()) {
            $methods[] = 'otp';
        }
        if (self::allowOAuthMethod()) {
            $methods[] = 'oauth';
        }

        return $methods;
    }

    private static function readBool(string $key, bool $default): bool
    {
        $raw = self::readRaw($key);
        if ($raw === null || $raw === '') {
            return $default;
        }

        return in_array($raw, ['1', 1, true, 'true', 'on'], true);
    }

    private static function readSetting(string $key, string $default): string
    {
        $raw = self::readRaw($key);

        return is_scalar($raw) && (string) $raw !== '' ? (string) $raw : $default;
    }

    private static function readHttpsUrl(string $key): ?string
    {
        $raw = self::readRaw($key);
        if (! is_scalar($raw)) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '' || ! str_starts_with($trimmed, 'https://')) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : null;
    }

    private static function readRaw(string $key): mixed
    {
        try {
            $connection = tenancy()->initialized ? 'tenant' : config('database.default');
            if (! Schema::connection($connection)->hasTable('system_configs')) {
                return null;
            }

            return SystemConfig::get($key);
        } catch (Throwable) {
            return null;
        }
    }
}
