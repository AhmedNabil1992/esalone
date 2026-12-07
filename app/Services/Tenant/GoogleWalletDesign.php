<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\SystemConfig;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class GoogleWalletDesign
{
    /**
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    private const array THEMES = [
        'obsidian_gold' => ['أسود ملكي وذهبي (حلاقة وVIP)', '#111318', '#1F2430', '#D4AF37', '#FFFFFF', '#F6F4EF'],
        'midnight_copper' => ['كحلي ليلي ونحاسي (عصري)', '#0F172A', '#1E293B', '#F59E0B', '#FFFFFF', '#F3F6FA'],
        'emerald_luxe' => ['زمردي فاخر (سبا ومساج)', '#0D2B24', '#164237', '#34D399', '#FFFFFF', '#F1F7F5'],
        'plum' => ['بنفسجي ناعم (صالون تجميل)', '#352142', '#4D3161', '#D8B4FE', '#FFFFFF', '#F8F4FB'],
        'rose' => ['وردي فاخر (تجميل وعناية)', '#4A2331', '#693246', '#F9A8D4', '#FFFFFF', '#FDF5F8'],
        'champagne' => ['شامبين ودافئ (عرائس)', '#3D2E1E', '#57422B', '#FDE68A', '#FFFFFF', '#FBF8F3'],
        'sage' => ['أخضر سبا هادئ', '#1C3831', '#2B5449', '#86EFAC', '#FFFFFF', '#F3F8F6'],
        'slate_minimal' => ['رمادي عصري (مينيمال للجنسين)', '#18181B', '#27272A', '#38BDF8', '#FFFFFF', '#F4F4F5'],
    ];

    /**
     * @var array<string, string>
     */
    private const array STAMP_STYLES = [
        'sparkle' => 'نجوم عناية وجمال',
        'rings' => 'دوائر إنجاز عصرية',
        'crown' => 'تاج VIP (حلاقة وعرسان)',
        'diamond' => 'ماسات فاخرة',
        'hexagon' => 'سداسي هندسي عصري',
    ];

    /**
     * @var array<string, string>
     */
    private const array CARD_SURFACES = [
        'mesh' => 'تدرج عصري متوهج (Mesh)',
        'metallic' => 'معدني فاخر (Metallic)',
        'glass' => 'زجاجي شفاف (Glass)',
        'minimal' => 'مسطّح أنيق (Minimal)',
    ];

    /**
     * @var array<string, string>
     */
    private const array PAGE_MODES = [
        'light' => 'وضع فاتح أنيق',
        'dark' => 'وضع داكن فاخر',
    ];

    public const int STAMP_LIMIT = 12;

    /** @return array<string, string> */
    public static function themes(): array
    {
        return array_map(static fn (array $theme): string => $theme[0], self::THEMES);
    }

    /** @return array<string, string> */
    public static function stampStyles(): array
    {
        return self::STAMP_STYLES;
    }

    /** @return array<string, string> */
    public static function cardSurfaceStyles(): array
    {
        return self::CARD_SURFACES;
    }

    /** @return array<string, string> */
    public static function pageModes(): array
    {
        return self::PAGE_MODES;
    }

    public static function theme(): string
    {
        $theme = self::readSetting('sys_google_wallet_theme', 'plum');

        return array_key_exists($theme, self::THEMES) ? $theme : 'plum';
    }

    public static function background(?string $theme = null): string
    {
        if ($theme === null) {
            $custom = self::normalizeHex(self::readSetting('sys_wallet_custom_bg', ''));
            if ($custom !== null) {
                return $custom;
            }
        }

        return (self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'])[1];
    }

    public static function secondaryBackground(?string $theme = null): string
    {
        if ($theme === null) {
            $custom = self::normalizeHex(self::readSetting('sys_wallet_custom_bg_secondary', ''));
            if ($custom !== null) {
                return $custom;
            }
        }

        return (self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'])[2];
    }

    public static function accent(?string $theme = null): string
    {
        if ($theme === null) {
            $custom = self::normalizeHex(self::readSetting('sys_wallet_custom_accent', ''));
            if ($custom !== null) {
                return $custom;
            }
        }

        return (self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'])[3];
    }

    public static function foreground(?string $theme = null): string
    {
        if ($theme === null) {
            $custom = self::normalizeHex(self::readSetting('sys_wallet_custom_text', ''));
            if ($custom !== null) {
                return $custom;
            }
        }

        return (self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'])[4];
    }

    /** @return array{backgroundColor: string, foregroundColor: string, labelColor: string} */
    public static function appleColors(?string $theme = null): array
    {
        if ($theme !== null) {
            $preset = self::THEMES[$theme] ?? self::THEMES['plum'];

            return [
                'backgroundColor' => self::hexToRgb($preset[1]),
                'foregroundColor' => self::hexToRgb($preset[4]),
                'labelColor' => self::hexToRgb($preset[3]),
            ];
        }

        return [
            'backgroundColor' => self::hexToRgb(self::background()),
            'foregroundColor' => self::hexToRgb(self::foreground()),
            'labelColor' => self::hexToRgb(self::accent()),
        ];
    }

    public static function stampStyle(): string
    {
        $style = self::readSetting('sys_google_wallet_stamp_style', 'sparkle');

        return array_key_exists($style, self::STAMP_STYLES) ? $style : 'sparkle';
    }

    public static function cardSurfaceStyle(): string
    {
        $surface = self::readSetting('sys_wallet_card_surface', 'mesh');

        return array_key_exists($surface, self::CARD_SURFACES) ? $surface : 'mesh';
    }

    public static function pageMode(): string
    {
        $mode = self::readSetting('sys_wallet_page_mode', 'light');

        return array_key_exists($mode, self::PAGE_MODES) ? $mode : 'light';
    }

    public static function programTitle(): string
    {
        $custom = trim(self::readSetting('sys_wallet_program_title', ''));
        if ($custom !== '') {
            return $custom;
        }

        $shop = trim(self::readSetting('sys_shop_name', ''));

        return $shop !== '' ? $shop : 'بطاقة الولاء';
    }

    public static function cardSubtitle(): string
    {
        $subtitle = trim(self::readSetting('sys_wallet_card_subtitle', ''));

        return $subtitle !== '' ? $subtitle : 'بطاقة العضوية والولاء';
    }

    public static function defaultTierLabel(): string
    {
        $tier = trim(self::readSetting('sys_wallet_default_tier_label', ''));

        return $tier !== '' ? $tier : 'عضو مميز';
    }

    public static function welcomeHeading(): string
    {
        $heading = trim(self::readSetting('sys_wallet_join_heading', ''));

        return $heading !== '' ? $heading : 'بطاقة ولائك الخاصة في ثوانٍ';
    }

    public static function welcomeSubtitle(): string
    {
        $subtitle = trim(self::readSetting('sys_wallet_join_subtitle', ''));

        return $subtitle !== ''
            ? $subtitle
            : 'سجّل اسمك ورقم هاتفك ورمز PIN السريع لإضافة بطاقتك إلى Apple Wallet أو Google Wallet والدخول لحسابك وحجز مواعيدك بلمسة واحدة.';
    }

    public static function logoPath(): ?string
    {
        foreach (['sys_wallet_logo', 'landing_logo', 'print_logo_path'] as $key) {
            $path = self::extractSingleFilePath(self::readRawSetting($key));
            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    public static function heroImagePath(): ?string
    {
        foreach (['sys_wallet_hero_image', 'print_logo_path'] as $key) {
            $path = self::extractSingleFilePath(self::readRawSetting($key));
            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }

    public static function showBalance(): bool
    {
        return self::readBoolSetting('sys_wallet_show_balance', true);
    }

    public static function showPoints(): bool
    {
        return self::readBoolSetting('sys_wallet_show_points', true);
    }

    public static function showVisits(): bool
    {
        return self::readBoolSetting('sys_wallet_show_visits', true);
    }

    public static function showUpcoming(): bool
    {
        return self::readBoolSetting('sys_wallet_show_upcoming', true);
    }

    public static function showTier(): bool
    {
        return self::readBoolSetting('sys_wallet_show_tier', true);
    }

    public static function showQr(): bool
    {
        return self::readBoolSetting('sys_wallet_show_qr', true);
    }

    public static function showAutoLoginLink(): bool
    {
        return self::readBoolSetting('sys_wallet_link_auto_login', true);
    }

    public static function showQuickBookLink(): bool
    {
        return self::readBoolSetting('sys_wallet_link_quick_book', true);
    }

    public static function showMenuLink(): bool
    {
        return self::readBoolSetting('sys_wallet_link_menu', true);
    }

    public static function customLinkLabel(): string
    {
        $label = trim(self::readSetting('sys_wallet_custom_link_label', ''));

        return $label !== '' ? $label : 'رابط إضافي';
    }

    public static function customLinkUrl(): ?string
    {
        $url = trim(self::readSetting('sys_wallet_custom_link_url', ''));

        return self::sanitizeHttpUrl($url);
    }

    public static function supportPhone(): string
    {
        return trim(self::readSetting('sys_wallet_support_phone', ''));
    }

    public static function cardTerms(): string
    {
        return trim(self::readSetting('sys_wallet_card_terms', ''));
    }

    public static function visitTarget(): int
    {
        return self::readSetting('sys_loyalty_visits_enabled', '0') === '1'
            && (int) self::readSetting('sys_loyalty_visit_reward_points', '0') > 0
            ? max(0, (int) self::readSetting('sys_loyalty_visit_reward_threshold', '0'))
            : 0;
    }

    public static function fingerprint(): string
    {
        return hash('sha256', json_encode(self::resolveConfig(), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>|null  $overrides
     * @return array<string, mixed>
     */
    public static function resolveConfig(?array $overrides = null): array
    {
        $rawTheme = $overrides !== null
            ? (string) ($overrides['sys_google_wallet_theme'] ?? self::theme())
            : self::theme();
        $theme = array_key_exists($rawTheme, self::THEMES) ? $rawTheme : 'plum';
        $preset = self::THEMES[$theme];

        $customBg = self::normalizeHex($overrides !== null ? ($overrides['sys_wallet_custom_bg'] ?? null) : self::readSetting('sys_wallet_custom_bg', ''));
        $customBg2 = self::normalizeHex($overrides !== null ? ($overrides['sys_wallet_custom_bg_secondary'] ?? null) : self::readSetting('sys_wallet_custom_bg_secondary', ''));
        $customAccent = self::normalizeHex($overrides !== null ? ($overrides['sys_wallet_custom_accent'] ?? null) : self::readSetting('sys_wallet_custom_accent', ''));
        $customText = self::normalizeHex($overrides !== null ? ($overrides['sys_wallet_custom_text'] ?? null) : self::readSetting('sys_wallet_custom_text', ''));

        $cardBg = $customBg ?? $preset[1];
        $cardBg2 = $customBg2 ?? ($customBg !== null ? self::shiftHex($customBg, 18) : $preset[2]);
        $accent = $customAccent ?? $preset[3];
        $cardInk = $customText ?? $preset[4];

        $rawSurface = $overrides !== null
            ? (string) ($overrides['sys_wallet_card_surface'] ?? self::cardSurfaceStyle())
            : self::cardSurfaceStyle();
        $cardSurface = array_key_exists($rawSurface, self::CARD_SURFACES) ? $rawSurface : 'mesh';

        $rawStamp = $overrides !== null
            ? (string) ($overrides['sys_google_wallet_stamp_style'] ?? self::stampStyle())
            : self::stampStyle();
        $stampStyle = array_key_exists($rawStamp, self::STAMP_STYLES) ? $rawStamp : 'sparkle';

        $rawMode = $overrides !== null
            ? (string) ($overrides['sys_wallet_page_mode'] ?? self::pageMode())
            : self::pageMode();
        $pageMode = array_key_exists($rawMode, self::PAGE_MODES) ? $rawMode : 'light';

        $isDark = $pageMode === 'dark';
        $pageBg = $isDark ? '#0B0D12' : $preset[5];
        $surface = $isDark ? '#141821' : '#FFFFFF';
        $surfaceAlt = $isDark ? '#1B202C' : '#F8FAFC';
        $ink = $isDark ? '#F8FAFC' : '#18181B';
        $muted = $isDark ? '#94A3B8' : '#52525B';
        $line = $isDark ? 'rgba(255,255,255,0.12)' : 'rgba(24,24,27,0.10)';
        $pageAccent = self::readablePageAccent($accent, $isDark, $cardBg);

        $programTitle = trim((string) ($overrides['sys_wallet_program_title'] ?? ''));
        if ($programTitle === '') {
            $shopName = trim((string) ($overrides['sys_shop_name'] ?? ''));
            $programTitle = $overrides !== null
                ? ($shopName !== '' ? $shopName : self::programTitle())
                : self::programTitle();
        }

        $cardSubtitle = trim((string) ($overrides['sys_wallet_card_subtitle'] ?? ''));
        if ($cardSubtitle === '') {
            $cardSubtitle = $overrides !== null ? 'بطاقة العضوية والولاء' : self::cardSubtitle();
        }

        $defaultTier = trim((string) ($overrides['sys_wallet_default_tier_label'] ?? ''));
        if ($defaultTier === '') {
            $defaultTier = $overrides !== null ? 'عضو مميز' : self::defaultTierLabel();
        }

        $welcomeHeading = trim((string) ($overrides['sys_wallet_join_heading'] ?? ''));
        if ($welcomeHeading === '') {
            $welcomeHeading = $overrides !== null ? 'بطاقة ولائك الخاصة في ثوانٍ' : self::welcomeHeading();
        }

        $welcomeSubtitle = trim((string) ($overrides['sys_wallet_join_subtitle'] ?? ''));
        if ($welcomeSubtitle === '') {
            $welcomeSubtitle = $overrides !== null
                ? 'سجّل اسمك ورقم هاتفك ورمز PIN السريع لإضافة بطاقتك إلى Apple Wallet أو Google Wallet والدخول لحسابك وحجز مواعيدك بلمسة واحدة.'
                : self::welcomeSubtitle();
        }

        $logoPath = $overrides !== null
            ? (self::extractSingleFilePath($overrides['sys_wallet_logo'] ?? null)
                ?? self::extractSingleFilePath($overrides['landing_logo'] ?? null)
                ?? self::extractSingleFilePath($overrides['print_logo_path'] ?? null)
                ?? self::logoPath())
            : self::logoPath();

        $logoUrl = $logoPath !== null && function_exists('tenant_asset')
            ? tenant_asset($logoPath)
            : null;

        $customLinkLabel = trim((string) ($overrides['sys_wallet_custom_link_label'] ?? ''));
        if ($customLinkLabel === '') {
            $customLinkLabel = $overrides !== null ? 'رابط إضافي' : self::customLinkLabel();
        }

        $customLinkUrl = $overrides !== null
            ? self::sanitizeHttpUrl(trim((string) ($overrides['sys_wallet_custom_link_url'] ?? '')))
            : self::customLinkUrl();

        $supportPhone = $overrides !== null
            ? trim((string) ($overrides['sys_wallet_support_phone'] ?? ''))
            : self::supportPhone();

        $cardTerms = $overrides !== null
            ? trim((string) ($overrides['sys_wallet_card_terms'] ?? ''))
            : self::cardTerms();

        $boolFrom = static function (string $key, bool $default) use ($overrides): bool {
            if ($overrides !== null && array_key_exists($key, $overrides)) {
                return in_array($overrides[$key], [true, 1, '1', 'true', 'on'], true);
            }

            return self::readBoolSetting($key, $default);
        };

        $artworkParams = [
            'theme' => $theme,
            'style' => $stampStyle,
        ];
        if ($customBg !== null) {
            $artworkParams['bg'] = ltrim($cardBg, '#');
        }
        if ($customBg2 !== null || $customBg !== null) {
            $artworkParams['bg2'] = ltrim($cardBg2, '#');
        }
        if ($customAccent !== null) {
            $artworkParams['accent'] = ltrim($accent, '#');
        }

        return [
            'theme' => $theme,
            'stamp_style' => $stampStyle,
            'card_surface' => $cardSurface,
            'page_mode' => $pageMode,
            'is_dark' => $isDark,
            'card_bg' => $cardBg,
            'card_bg_2' => $cardBg2,
            'card_accent' => $accent,
            'card_ink' => $cardInk,
            'page_bg' => $pageBg,
            'surface' => $surface,
            'surface_alt' => $surfaceAlt,
            'ink' => $ink,
            'muted' => $muted,
            'line' => $line,
            'page_accent' => $pageAccent,
            'program_title' => $programTitle,
            'card_subtitle' => $cardSubtitle,
            'default_tier_label' => $defaultTier,
            'welcome_heading' => $welcomeHeading,
            'welcome_subtitle' => $welcomeSubtitle,
            'logo_path' => $logoPath,
            'logo_url' => $logoUrl,
            'show_balance' => $boolFrom('sys_wallet_show_balance', true),
            'show_points' => $boolFrom('sys_wallet_show_points', true),
            'show_visits' => $boolFrom('sys_wallet_show_visits', true),
            'show_upcoming' => $boolFrom('sys_wallet_show_upcoming', true),
            'show_tier' => $boolFrom('sys_wallet_show_tier', true),
            'show_qr' => $boolFrom('sys_wallet_show_qr', true),
            'show_auto_login_link' => $boolFrom('sys_wallet_link_auto_login', true),
            'show_quick_book_link' => $boolFrom('sys_wallet_link_quick_book', true),
            'show_menu_link' => $boolFrom('sys_wallet_link_menu', true),
            'custom_link_label' => $customLinkLabel,
            'custom_link_url' => $customLinkUrl,
            'support_phone' => $supportPhone,
            'card_terms' => $cardTerms,
            'visit_target' => self::visitTarget(),
            'artwork_params' => $artworkParams,
        ];
    }

    /** @return array{slots: int, filled: int} */
    public static function stamps(int $target, int $completed): array
    {
        $slots = min(self::STAMP_LIMIT, $target);

        return ['slots' => $slots, 'filled' => (int) floor($completed * $slots / $target)];
    }

    public function render(
        string $theme,
        string $style,
        int $slots,
        int $filled,
        ?string $customBg = null,
        ?string $customAccent = null,
        ?string $customBg2 = null,
    ): string {
        $width = 1032;
        $height = 812;
        $image = imagecreatetruecolor($width, $height);
        imageantialias($image, true);

        $preset = self::THEMES[$theme] ?? self::THEMES['plum'];
        $bg1Hex = self::normalizeHex($customBg) ?? $preset[1];
        $bg2Hex = self::normalizeHex($customBg2) ?? ($customBg !== null ? self::shiftHex($bg1Hex, 18) : $preset[2]);
        $accentHex = self::normalizeHex($customAccent) ?? $preset[3];

        $this->fillVerticalGradient($image, $width, $height, $bg1Hex, $bg2Hex);

        $accentColor = $this->color($image, $accentHex);
        $muted = $this->color($image, self::blendHex($bg1Hex, '#FFFFFF', 0.32));
        $ringFill = $this->color($image, self::shiftHex($bg1Hex, -10));
        $inkDark = $this->color($image, self::shiftHex($bg1Hex, -28));
        $softGlow = $this->color($image, self::blendHex($bg2Hex, $accentHex, 0.14));

        // Subtle modern decorative arcs
        imagefilledellipse($image, 930, 80, 420, 420, $softGlow);
        imagefilledellipse($image, 90, 760, 360, 360, $softGlow);

        $columns = min(4, $slots);
        $rows = (int) ceil($slots / $columns);
        for ($index = 0; $index < $slots; $index++) {
            $row = intdiv($index, $columns);
            $rowSlots = min($columns, $slots - $row * $columns);
            $x = (int) (516 + (($rowSlots - 1) / 2 - $index % $columns) * 205);
            $y = (int) (375 + ($row - ($rows - 1) / 2) * 188);
            $complete = $index < $filled;

            imagefilledellipse($image, $x, $y, 154, 154, $complete ? $accentColor : $muted);
            imagefilledellipse($image, $x, $y, 140, 140, $complete ? $accentColor : $ringFill);
            $ink = $complete ? $inkDark : $muted;

            match ($style) {
                'rings' => $this->drawRingGlyph($image, $x, $y, $complete, $ink),
                'crown' => $this->drawCrownGlyph($image, $x, $y, $ink),
                'diamond' => $this->drawDiamondGlyph($image, $x, $y, $ink),
                'hexagon' => $this->drawHexagonGlyph($image, $x, $y, $complete, $ink, $ringFill),
                default => $this->drawSparkleGlyph($image, $x, $y, $ink),
            };
        }

        // Sleek progress bar
        imagefilledrectangle($image, 123, 718, 909, 730, $muted);
        if ($filled > 0) {
            $fillWidth = (int) round(786 * $filled / $slots);
            imagefilledrectangle($image, 909 - $fillWidth, 718, 909, 730, $accentColor);
        }

        ob_start();
        try {
            imagepng($image);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function drawRingGlyph(\GdImage $image, int $x, int $y, bool $complete, int $ink): void
    {
        imagesetthickness($image, 7);
        if ($complete) {
            imageline($image, $x - 23, $y, $x - 5, $y + 19, $ink);
            imageline($image, $x - 5, $y + 19, $x + 27, $y - 21, $ink);
        } else {
            imageellipse($image, $x, $y, 34, 34, $ink);
        }
        imagesetthickness($image, 1);
    }

    private function drawSparkleGlyph(\GdImage $image, int $x, int $y, int $ink): void
    {
        imagefilledpolygon($image, [
            $x, $y - 34,
            $x + 10, $y - 10,
            $x + 34, $y,
            $x + 10, $y + 10,
            $x, $y + 34,
            $x - 10, $y + 10,
            $x - 34, $y,
            $x - 10, $y - 10,
        ], $ink);
    }

    private function drawCrownGlyph(\GdImage $image, int $x, int $y, int $ink): void
    {
        imagefilledpolygon($image, [
            $x - 32, $y + 22,
            $x - 36, $y - 16,
            $x - 16, $y + 2,
            $x, $y - 28,
            $x + 16, $y + 2,
            $x + 36, $y - 16,
            $x + 32, $y + 22,
        ], $ink);
    }

    private function drawDiamondGlyph(\GdImage $image, int $x, int $y, int $ink): void
    {
        imagefilledpolygon($image, [
            $x - 22, $y - 24,
            $x + 22, $y - 24,
            $x + 36, $y - 4,
            $x, $y + 32,
            $x - 36, $y - 4,
        ], $ink);
    }

    private function drawHexagonGlyph(\GdImage $image, int $x, int $y, bool $complete, int $ink, int $inner): void
    {
        $radius = 32;
        $points = [];
        for ($i = 0; $i < 6; $i++) {
            $angle = deg2rad(60 * $i - 30);
            $points[] = (int) round($x + $radius * cos($angle));
            $points[] = (int) round($y + $radius * sin($angle));
        }
        imagefilledpolygon($image, $points, $ink);

        if (! $complete) {
            $innerPoints = [];
            for ($i = 0; $i < 6; $i++) {
                $angle = deg2rad(60 * $i - 30);
                $innerPoints[] = (int) round($x + 20 * cos($angle));
                $innerPoints[] = (int) round($y + 20 * sin($angle));
            }
            imagefilledpolygon($image, $innerPoints, $inner);
        }
    }

    private function fillVerticalGradient(\GdImage $image, int $width, int $height, string $topHex, string $bottomHex): void
    {
        [$r1, $g1, $b1] = self::hexChannels($topHex);
        [$r2, $g2, $b2] = self::hexChannels($bottomHex);

        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / max(1, $height - 1);
            $r = (int) round($r1 + ($r2 - $r1) * $ratio);
            $g = (int) round($g1 + ($g2 - $g1) * $ratio);
            $b = (int) round($b1 + ($b2 - $b1) * $ratio);
            $lineColor = imagecolorallocate($image, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
            if ($lineColor !== false) {
                imageline($image, 0, $y, $width - 1, $y, $lineColor);
            }
        }
    }

    private function color(\GdImage $image, string $hex): int
    {
        [$red, $green, $blue] = self::hexChannels($hex);
        $allocated = imagecolorallocate($image, max(0, min(255, $red)), max(0, min(255, $green)), max(0, min(255, $blue)));
        if ($allocated === false) {
            throw new \RuntimeException('Failed to allocate color.');
        }

        return $allocated;
    }

    private static function hexToRgb(string $hex): string
    {
        [$r, $g, $b] = self::hexChannels($hex);

        return sprintf('rgb(%d, %d, %d)', $r, $g, $b);
    }

    /** @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} */
    private static function hexChannels(string $hex): array
    {
        $clean = ltrim($hex, '#');
        if (strlen($clean) !== 6) {
            return [53, 33, 66];
        }

        return [
            max(0, min(255, (int) hexdec(substr($clean, 0, 2)))),
            max(0, min(255, (int) hexdec(substr($clean, 2, 2)))),
            max(0, min(255, (int) hexdec(substr($clean, 4, 2)))),
        ];
    }

    public static function normalizeHex(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^#?[0-9A-Fa-f]{6}$/', $trimmed) !== 1) {
            return null;
        }

        return '#'.strtoupper(ltrim($trimmed, '#'));
    }

    private static function shiftHex(string $hex, int $delta): string
    {
        [$r, $g, $b] = self::hexChannels($hex);

        return sprintf(
            '#%02X%02X%02X',
            max(0, min(255, $r + $delta)),
            max(0, min(255, $g + $delta)),
            max(0, min(255, $b + $delta)),
        );
    }

    private static function blendHex(string $hexA, string $hexB, float $ratio): string
    {
        [$r1, $g1, $b1] = self::hexChannels($hexA);
        [$r2, $g2, $b2] = self::hexChannels($hexB);

        return sprintf(
            '#%02X%02X%02X',
            max(0, min(255, (int) round($r1 + ($r2 - $r1) * $ratio))),
            max(0, min(255, (int) round($g1 + ($g2 - $g1) * $ratio))),
            max(0, min(255, (int) round($b1 + ($b2 - $b1) * $ratio))),
        );
    }

    private static function readablePageAccent(string $accent, bool $isDark, string $fallbackDark): string
    {
        if ($isDark) {
            return $accent;
        }

        [$r, $g, $b] = self::hexChannels($accent);
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.62 ? $fallbackDark : $accent;
    }

    private static function sanitizeHttpUrl(string $url): ?string
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }

    private static function extractSingleFilePath(mixed $value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            $trimmed = trim($value);
            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            } else {
                return $trimmed;
            }
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if (is_string($item) && trim($item) !== '') {
                    return trim($item);
                }
            }
        }

        return null;
    }

    private static function readSetting(string $key, string $default): string
    {
        $raw = self::readRawSetting($key);

        return is_scalar($raw) && (string) $raw !== '' ? (string) $raw : $default;
    }

    private static function readBoolSetting(string $key, bool $default): bool
    {
        $raw = self::readRawSetting($key);
        if ($raw === null || $raw === '') {
            return $default;
        }

        return in_array($raw, ['1', 1, true, 'true', 'on'], true);
    }

    private static function readRawSetting(string $key): mixed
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
