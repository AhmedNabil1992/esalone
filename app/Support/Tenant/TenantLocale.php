<?php

declare(strict_types=1);

namespace App\Support\Tenant;

use App\Models\Tenant\SystemConfig;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class TenantLocale
{
    /**
     * @var array<string, array{name: string, currency: string, dial_code: string, timezone: string}>
     */
    private const array COUNTRY_META = [
        'EG' => ['name' => 'مصر', 'currency' => 'EGP', 'dial_code' => '20', 'timezone' => 'Africa/Cairo'],
        'SA' => ['name' => 'السعودية', 'currency' => 'SAR', 'dial_code' => '966', 'timezone' => 'Asia/Riyadh'],
        'AE' => ['name' => 'الإمارات', 'currency' => 'AED', 'dial_code' => '971', 'timezone' => 'Asia/Dubai'],
        'KW' => ['name' => 'الكويت', 'currency' => 'KWD', 'dial_code' => '965', 'timezone' => 'Asia/Kuwait'],
        'QA' => ['name' => 'قطر', 'currency' => 'QAR', 'dial_code' => '974', 'timezone' => 'Asia/Qatar'],
        'BH' => ['name' => 'البحرين', 'currency' => 'BHD', 'dial_code' => '973', 'timezone' => 'Asia/Bahrain'],
        'OM' => ['name' => 'عُمان', 'currency' => 'OMR', 'dial_code' => '968', 'timezone' => 'Asia/Muscat'],
        'JO' => ['name' => 'الأردن', 'currency' => 'JOD', 'dial_code' => '962', 'timezone' => 'Asia/Amman'],
        'IQ' => ['name' => 'العراق', 'currency' => 'IQD', 'dial_code' => '964', 'timezone' => 'Asia/Baghdad'],
        'LB' => ['name' => 'لبنان', 'currency' => 'LBP', 'dial_code' => '961', 'timezone' => 'Asia/Beirut'],
        'SY' => ['name' => 'سوريا', 'currency' => 'USD', 'dial_code' => '963', 'timezone' => 'Asia/Damascus'],
        'LY' => ['name' => 'ليبيا', 'currency' => 'LYD', 'dial_code' => '218', 'timezone' => 'Africa/Tripoli'],
        'TN' => ['name' => 'تونس', 'currency' => 'TND', 'dial_code' => '216', 'timezone' => 'Africa/Tunis'],
        'DZ' => ['name' => 'الجزائر', 'currency' => 'DZD', 'dial_code' => '213', 'timezone' => 'Africa/Algiers'],
        'MA' => ['name' => 'المغرب', 'currency' => 'MAD', 'dial_code' => '212', 'timezone' => 'Africa/Casablanca'],
        'SD' => ['name' => 'السودان', 'currency' => 'SDG', 'dial_code' => '249', 'timezone' => 'Africa/Khartoum'],
        'TR' => ['name' => 'تركيا', 'currency' => 'TRY', 'dial_code' => '90', 'timezone' => 'Europe/Istanbul'],
        'GB' => ['name' => 'المملكة المتحدة', 'currency' => 'GBP', 'dial_code' => '44', 'timezone' => 'Europe/London'],
        'DE' => ['name' => 'ألمانيا', 'currency' => 'EUR', 'dial_code' => '49', 'timezone' => 'Europe/Berlin'],
        'FR' => ['name' => 'فرنسا', 'currency' => 'EUR', 'dial_code' => '33', 'timezone' => 'Europe/Paris'],
        'US' => ['name' => 'الولايات المتحدة', 'currency' => 'USD', 'dial_code' => '1', 'timezone' => 'America/New_York'],
    ];

    /**
     * @var array<string, array{name: string, symbol: string}>
     */
    private const array CURRENCIES = [
        'EGP' => ['name' => 'جنيه مصري (EGP)', 'symbol' => 'ج.م'],
        'SAR' => ['name' => 'ريال سعودي (SAR)', 'symbol' => 'ر.س'],
        'AED' => ['name' => 'درهم إماراتي (AED)', 'symbol' => 'د.إ'],
        'KWD' => ['name' => 'دينار كويتي (KWD)', 'symbol' => 'د.ك'],
        'QAR' => ['name' => 'ريال قطري (QAR)', 'symbol' => 'ر.ق'],
        'BHD' => ['name' => 'دينار بحريني (BHD)', 'symbol' => 'د.ب'],
        'OMR' => ['name' => 'ريال عُماني (OMR)', 'symbol' => 'ر.ع'],
        'JOD' => ['name' => 'دينار أردني (JOD)', 'symbol' => 'د.أ'],
        'IQD' => ['name' => 'دينار عراقي (IQD)', 'symbol' => 'د.ع'],
        'LBP' => ['name' => 'ليرة لبنانية (LBP)', 'symbol' => 'ل.ل'],
        'MAD' => ['name' => 'درهم مغربي (MAD)', 'symbol' => 'د.م'],
        'TND' => ['name' => 'دينار تونسي (TND)', 'symbol' => 'د.ت'],
        'DZD' => ['name' => 'دينار جزائري (DZD)', 'symbol' => 'د.ج'],
        'LYD' => ['name' => 'دينار ليبي (LYD)', 'symbol' => 'د.ل'],
        'SDG' => ['name' => 'جنيه سوداني (SDG)', 'symbol' => 'ج.س'],
        'TRY' => ['name' => 'ليرة تركية (TRY)', 'symbol' => '₺'],
        'USD' => ['name' => 'دولار أمريكي (USD)', 'symbol' => '$'],
        'EUR' => ['name' => 'يورو (EUR)', 'symbol' => '€'],
        'GBP' => ['name' => 'جنيه إسترليني (GBP)', 'symbol' => '£'],
    ];

    public static function currencyCode(): string
    {
        $code = self::readSetting('sys_locale_currency', 'EGP');
        $normalized = strtoupper(trim($code));

        return $normalized !== '' ? $normalized : 'EGP';
    }

    public static function currencySymbol(?string $code = null): string
    {
        $resolved = strtoupper(trim((string) ($code ?? self::currencyCode())));

        return self::CURRENCIES[$resolved]['symbol'] ?? ($resolved !== '' ? $resolved : 'EGP');
    }

    public static function formatMoney(float|int|string $amount, int $decimals = 2, ?string $currencyCode = null): string
    {
        return number_format((float) $amount, $decimals).' '.self::currencySymbol($currencyCode);
    }

    public static function countryCode(): string
    {
        $country = strtoupper(trim(self::readSetting('sys_country', 'EG')));

        return isset(self::COUNTRY_META[$country]) ? $country : 'EG';
    }

    public static function dialCode(): string
    {
        $configured = preg_replace('/\D+/', '', self::readSetting('sys_country_code', '')) ?? '';
        if ($configured !== '') {
            return $configured === '2' ? '20' : $configured;
        }

        return self::COUNTRY_META[self::countryCode()]['dial_code'] ?? '20';
    }

    public static function timezone(): string
    {
        return app(TenantClock::class)->timezone();
    }

    public static function salonAudience(): string
    {
        $audience = self::readSetting('sys_salon_audience', 'unisex');

        return in_array($audience, ['men', 'women', 'unisex'], true) ? $audience : 'unisex';
    }

    /**
     * @return array<string, string>
     */
    public static function countries(): array
    {
        $options = [];
        foreach (self::COUNTRY_META as $iso => $meta) {
            $options[$iso] = $meta['name'];
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function currencies(): array
    {
        $options = [];
        foreach (self::CURRENCIES as $code => $meta) {
            $options[$code] = $meta['name'];
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function timezones(): array
    {
        return [
            'Africa/Cairo' => 'مصر - القاهرة (UTC+2)',
            'Asia/Riyadh' => 'السعودية - الرياض (UTC+3)',
            'Asia/Dubai' => 'الإمارات - دبي (UTC+4)',
            'Asia/Kuwait' => 'الكويت - العاصمة (UTC+3)',
            'Asia/Qatar' => 'قطر - الدوحة (UTC+3)',
            'Asia/Bahrain' => 'البحرين - المنامة (UTC+3)',
            'Asia/Muscat' => 'عُمان - مسقط (UTC+4)',
            'Asia/Baghdad' => 'العراق - بغداد (UTC+3)',
            'Asia/Amman' => 'الأردن - عمّان (UTC+3)',
            'Asia/Beirut' => 'لبنان - بيروت (UTC+2/+3)',
            'Asia/Damascus' => 'سوريا - دمشق (UTC+3)',
            'Africa/Tripoli' => 'ليبيا - طرابلس (UTC+2)',
            'Africa/Tunis' => 'تونس - العاصمة (UTC+1)',
            'Africa/Algiers' => 'الجزائر - العاصمة (UTC+1)',
            'Africa/Casablanca' => 'المغرب - الدار البيضاء (UTC+1)',
            'Africa/Khartoum' => 'السودان - الخرطوم (UTC+2)',
            'Europe/Istanbul' => 'تركيا - إسطنبول (UTC+3)',
            'Europe/London' => 'المملكة المتحدة - لندن (UTC+0/+1)',
            'Europe/Paris' => 'فرنسا - باريس (UTC+1/+2)',
            'Europe/Berlin' => 'ألمانيا - برلين (UTC+1/+2)',
            'America/New_York' => 'الولايات المتحدة - نيويورك (UTC-5/-4)',
            'America/Los_Angeles' => 'الولايات المتحدة - لوس أنجلوس (UTC-8/-7)',
            'Asia/Karachi' => 'باكستان - كراتشي (UTC+5)',
            'Asia/Kolkata' => 'الهند - مومباي/دلهي (UTC+5:30)',
            'Asia/Kuala_Lumpur' => 'ماليزيا - كوالالمبور (UTC+8)',
            'UTC' => 'التوقيت العالمي المنسق (UTC)',
        ];
    }

    /**
     * @return array{currency: string, dial_code: string, timezone: string}
     */
    public static function countryDefaults(string $iso): array
    {
        $normalized = strtoupper(trim($iso));
        $meta = self::COUNTRY_META[$normalized] ?? self::COUNTRY_META['EG'];

        return [
            'currency' => $meta['currency'],
            'dial_code' => $meta['dial_code'],
            'timezone' => $meta['timezone'],
        ];
    }

    private static function readSetting(string $key, string $default): string
    {
        try {
            $connection = tenancy()->initialized ? 'tenant' : config('database.default');
            if (! Schema::connection($connection)->hasTable('system_configs')) {
                return $default;
            }

            $value = SystemConfig::get($key, $default);

            return is_scalar($value) ? (string) $value : $default;
        } catch (Throwable) {
            return $default;
        }
    }
}
