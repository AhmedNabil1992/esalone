<?php

declare(strict_types=1);

namespace App\Support\Tenant;

use Carbon\CarbonInterface;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Utilities\Get;

final class WeeklySchedule
{
    /** @return array<int, string> */
    public static function dayOptions(): array
    {
        return [
            0 => 'الأحد',
            1 => 'الاثنين',
            2 => 'الثلاثاء',
            3 => 'الأربعاء',
            4 => 'الخميس',
            5 => 'الجمعة',
            6 => 'السبت',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $schedule
     */
    public static function isAvailableDuring(?array $schedule, CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        $slots = $schedule ?? [];

        if ($slots === []) {
            return true;
        }

        if (! $startsAt->isSameDay($endsAt)) {
            return false;
        }

        $dayOfWeek = $startsAt->dayOfWeek;
        $startTime = $startsAt->format('H:i');
        $endTime = $endsAt->format('H:i');

        foreach ($slots as $slot) {
            if ((int) ($slot['day_of_week'] ?? -1) !== $dayOfWeek) {
                continue;
            }

            $opensAt = $slot['opens_at'] ?? null;
            $closesAt = $slot['closes_at'] ?? null;

            if (! is_string($opensAt)
                || ! is_string($closesAt)
                || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $opensAt)
                || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $closesAt)
                || $opensAt >= $closesAt) {
                continue;
            }

            if ($startTime >= $opensAt && $endTime <= $closesAt) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $schedule
     * @return array{open: int, close: int}|null
     */
    public static function dayWindowMinutes(
        ?array $schedule,
        int $dayOfWeek,
        int $defaultOpenMinutes = 540,
        int $defaultCloseMinutes = 1260,
    ): ?array {
        $slots = $schedule ?? [];
        if ($slots === []) {
            return [
                'open' => $defaultOpenMinutes,
                'close' => $defaultCloseMinutes,
            ];
        }

        $opens = [];
        $closes = [];

        foreach ($slots as $slot) {
            if ((int) ($slot['day_of_week'] ?? -1) !== $dayOfWeek) {
                continue;
            }

            $opensAt = $slot['opens_at'] ?? null;
            $closesAt = $slot['closes_at'] ?? null;

            if (! is_string($opensAt)
                || ! is_string($closesAt)
                || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $opensAt)
                || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $closesAt)
                || $opensAt >= $closesAt) {
                continue;
            }

            $opens[] = self::toMinutes($opensAt);
            $closes[] = self::toMinutes($closesAt);
        }

        if ($opens === [] || $closes === []) {
            return null;
        }

        return [
            'open' => min($opens),
            'close' => max($closes),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $schedule
     */
    public static function formatSummary(?array $schedule, string $emptyLabel = 'غير محدد'): string
    {
        $slots = $schedule ?? [];
        if ($slots === []) {
            return $emptyLabel;
        }

        $days = self::dayOptions();
        $formatted = [];

        foreach ($slots as $slot) {
            $opensAt = is_string($slot['opens_at'] ?? null) ? $slot['opens_at'] : '';
            $closesAt = is_string($slot['closes_at'] ?? null) ? $slot['closes_at'] : '';
            $dayName = $days[(int) ($slot['day_of_week'] ?? -1)] ?? '—';

            $formatted[] = sprintf('%s %s–%s', $dayName, $opensAt, $closesAt);
        }

        return implode('، ', $formatted);
    }

    public static function repeater(
        string $name = 'weekly_schedule',
        string $label = 'فترات العمل',
        string $addLabel = 'إضافة فترة',
    ): Repeater {
        return Repeater::make($name)
            ->label($label)
            ->schema([
                Select::make('day_of_week')
                    ->label('اليوم')
                    ->options(self::dayOptions())
                    ->required(),
                TimePicker::make('opens_at')
                    ->label('من')
                    ->seconds(false)
                    ->format('H:i')
                    ->required()
                    ->rules(['date_format:H:i']),
                TimePicker::make('closes_at')
                    ->label('إلى')
                    ->seconds(false)
                    ->format('H:i')
                    ->required()
                    ->rules([
                        'date_format:H:i',
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $opensAt = $get('opens_at');

                            if (is_string($value) && is_string($opensAt) && $value <= $opensAt) {
                                $fail('يجب أن يكون وقت الإغلاق بعد وقت الفتح.');
                            }
                        },
                    ]),
            ])
            ->columns(3)
            ->maxItems(14)
            ->reorderable(false)
            ->addActionLabel($addLabel);
    }

    private static function toMinutes(string $hhmm): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $hhmm));

        return ($hours * 60) + $minutes;
    }
}
