<?php

declare(strict_types=1);

namespace App\Support\Tenant;

final class SalonCatalog
{
    /**
     * @return array<string, string>
     */
    public static function serviceCategories(): array
    {
        return [
            'barber' => 'الحلاقة والذقن',
            'hair' => 'تصفيف وعناية بالشعر',
            'massage' => 'المساج والاسترخاء',
            'spa' => 'السبا والحمام المغربي والساونا',
            'skin' => 'العناية بالبشرة وتنظيف الوجه',
            'nails' => 'العناية بالأظافر والبديكير',
            'makeup' => 'المكياج والتجميل',
            'laser' => 'الليزر وإزالة الشعر',
            'groom_bride' => 'تجهيز العرسان والعرائس',
            'other' => 'خدمات أخرى',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function stationTypes(): array
    {
        return [
            'barber_chair' => 'كرسي حلاقة',
            'hair_chair' => 'كرسي تصفيف وصبغة',
            'massage_room' => 'غرفة مساج',
            'spa_bath_room' => 'غرفة سبا / حمام مغربي',
            'skin_room' => 'غرفة عناية بالبشرة',
            'nails_station' => 'محطة أظافر وبديكير',
            'makeup_station' => 'محطة مكياج',
            'laser_room' => 'غرفة ليزر',
            'groom_suite' => 'جناح عرسان / عرائس',
            'other' => 'محطة خدمة أخرى',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function genderScopes(): array
    {
        return [
            'unisex' => 'مشترك (رجالي وحريمي)',
            'men' => 'رجالي',
            'women' => 'حريمي',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function stationStatuses(): array
    {
        return [
            'available' => 'متاح',
            'occupied' => 'مشغول',
            'maintenance' => 'صيانة / متوقف',
        ];
    }

    public static function categoryLabel(?string $key): string
    {
        return self::serviceCategories()[$key ?? ''] ?? ($key ?: '—');
    }

    public static function stationTypeLabel(?string $key): string
    {
        return self::stationTypes()[$key ?? ''] ?? ($key ?: '—');
    }

    public static function genderScopeLabel(?string $key): string
    {
        return self::genderScopes()[$key ?? ''] ?? 'مشترك (رجالي وحريمي)';
    }

    public static function stationStatusLabel(?string $key): string
    {
        return self::stationStatuses()[$key ?? ''] ?? ($key ?: 'متاح');
    }
}
