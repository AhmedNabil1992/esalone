<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\SystemConfig;

final class GoogleWalletDesign
{
    private const THEMES = [
        'plum' => ['بنفسجي ناعم', '#352142', '#D8B4FE'],
        'rose' => ['وردي فاخر', '#4A2331', '#F9A8D4'],
        'sage' => ['أخضر سبا', '#1C3831', '#86EFAC'],
        'champagne' => ['ذهبي دافئ', '#3D2E1E', '#FDE68A'],
    ];

    public const STAMP_LIMIT = 12;

    /** @return array<string, string> */
    public static function themes(): array
    {
        return array_map(fn (array $theme): string => $theme[0], self::THEMES);
    }

    public static function theme(): string
    {
        $theme = (string) SystemConfig::get('sys_google_wallet_theme', 'plum');

        return array_key_exists($theme, self::THEMES) ? $theme : 'plum';
    }

    public static function background(?string $theme = null): string
    {
        return (self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'])[1];
    }

    /** @return array{backgroundColor: string, foregroundColor: string, labelColor: string} */
    public static function appleColors(?string $theme = null): array
    {
        [, $background, $accent] = self::THEMES[$theme ?? self::theme()] ?? self::THEMES['plum'];

        return [
            'backgroundColor' => self::hexToRgb($background),
            'foregroundColor' => 'rgb(255, 255, 255)',
            'labelColor' => self::hexToRgb($accent),
        ];
    }

    private static function hexToRgb(string $hex): string
    {
        return sprintf(
            'rgb(%d, %d, %d)',
            (int) hexdec(substr($hex, 1, 2)),
            (int) hexdec(substr($hex, 3, 2)),
            (int) hexdec(substr($hex, 5, 2)),
        );
    }

    public static function stampStyle(): string
    {
        return SystemConfig::get('sys_google_wallet_stamp_style') === 'rings' ? 'rings' : 'sparkle';
    }

    public static function visitTarget(): int
    {
        return (string) SystemConfig::get('sys_loyalty_visits_enabled', '0') === '1'
            && (int) SystemConfig::get('sys_loyalty_visit_reward_points', 0) > 0
            ? max(0, (int) SystemConfig::get('sys_loyalty_visit_reward_threshold', 0))
            : 0;
    }

    public static function fingerprint(): string
    {
        return implode(':', [self::theme(), self::stampStyle(), self::visitTarget()]);
    }

    /** @return array{slots: int, filled: int} */
    public static function stamps(int $target, int $completed): array
    {
        $slots = min(self::STAMP_LIMIT, $target);

        return ['slots' => $slots, 'filled' => (int) floor($completed * $slots / $target)];
    }

    public function render(string $theme, string $style, int $slots, int $filled): string
    {
        $image = imagecreatetruecolor(1032, 812);
        imageantialias($image, true);
        [, $background, $accent] = self::THEMES[$theme];
        $backgroundColor = $this->color($image, $background);
        $accentColor = $this->color($image, $accent);
        $muted = $this->color($image, '#A799B3');
        $panel = $this->color($image, '#24162E');
        imagefill($image, 0, 0, $backgroundColor);

        $columns = min(4, $slots);
        $rows = (int) ceil($slots / $columns);
        for ($index = 0; $index < $slots; $index++) {
            $row = intdiv($index, $columns);
            $rowSlots = min($columns, $slots - $row * $columns);
            $x = (int) (516 + (($rowSlots - 1) / 2 - $index % $columns) * 205);
            $y = (int) (390 + ($row - ($rows - 1) / 2) * 188);
            $complete = $index < $filled;
            imagefilledellipse($image, $x, $y, 152, 152, $complete ? $accentColor : $muted);
            imagefilledellipse($image, $x, $y, 142, 142, $complete ? $accentColor : $panel);
            $ink = $complete ? $panel : $muted;

            if ($style === 'rings') {
                imagesetthickness($image, 7);
                if ($complete) {
                    imageline($image, $x - 23, $y, $x - 5, $y + 19, $ink);
                    imageline($image, $x - 5, $y + 19, $x + 27, $y - 21, $ink);
                } else {
                    imageellipse($image, $x, $y, 30, 30, $ink);
                }
                imagesetthickness($image, 1);

                continue;
            }

            // Salon 4-point sparkle diamond stamp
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

        imagefilledrectangle($image, 123, 720, 909, 729, $muted);
        if ($filled > 0) {
            imagefilledrectangle($image, 909 - (int) round(786 * $filled / $slots), 720, 909, 729, $accentColor);
        }

        ob_start();
        try {
            imagepng($image);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function color(\GdImage $image, string $hex): int
    {
        $red = max(0, min(255, (int) hexdec(substr($hex, 1, 2))));
        $green = max(0, min(255, (int) hexdec(substr($hex, 3, 2))));
        $blue = max(0, min(255, (int) hexdec(substr($hex, 5, 2))));
        $allocated = imagecolorallocate($image, $red, $green, $blue);
        if ($allocated === false) {
            throw new \RuntimeException('Failed to allocate color.');
        }

        return $allocated;
    }
}
