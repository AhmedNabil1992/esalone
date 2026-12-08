<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations\Schemas;

use App\Models\Tenant\Branch;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\User;
use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\WeeklySchedule;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SalonStationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('branch_id')
                    ->label('الفرع')
                    ->options(fn (): array => self::branchOptions())
                    ->default(fn (): ?int => self::defaultBranchId())
                    ->live()
                    ->required(),
                TextInput::make('name')
                    ->label('اسم الكرسي / الغرفة')
                    ->placeholder('مثال: كرسي حلاقة 1 أو غرفة مساج VIP')
                    ->maxLength(80)
                    ->required(),
                TextInput::make('code')
                    ->label('الكود المختصر')
                    ->placeholder('BAR-01')
                    ->maxLength(20),
                Select::make('station_type')
                    ->label('نوع المحطة')
                    ->options(SalonCatalog::stationTypes())
                    ->default('barber_chair')
                    ->searchable()
                    ->required(),
                Select::make('gender_scope')
                    ->label('الفئة')
                    ->options(SalonCatalog::genderScopes())
                    ->default('unisex')
                    ->required(),
                Select::make('default_staff_member_id')
                    ->label('الموظف الافتراضي (اختياري)')
                    ->options(fn (Get $get): array => StaffMember::query()
                        ->where('branch_id', $get('branch_id'))
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->disabled(fn (Get $get): bool => blank($get('branch_id'))),
                Select::make('status')
                    ->label('الحالة الحالية')
                    ->options(SalonCatalog::stationStatuses())
                    ->default('available')
                    ->required(),
                TextInput::make('sort_order')
                    ->label('الترتيب')
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Textarea::make('notes')
                    ->label('ملاحظات')
                    ->rows(2)
                    ->columnSpanFull(),
                Section::make('جدول تشغيل الكرسي / الغرفة (اختياري)')
                    ->description('إذا تُرك فارغاً يلتزم الكرسي أو الغرفة بمواعيد عمل الفرع تلقائياً.')
                    ->schema([
                        WeeklySchedule::repeater(
                            'weekly_schedule',
                            'أيام وساعات التشغيل',
                            'إضافة فترة تشغيل',
                        )->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('مفعّل')
                    ->default(true)
                    ->required(),
            ]);
    }

    /** @return array<int, string> */
    public static function branchOptions(): array
    {
        $query = Branch::query()->where('is_active', true);
        $user = auth()->user();

        if ($user instanceof User && ! $user->hasAnyRole(['owner', 'super_admin', 'Admin'])) {
            $query->whereIn('id', $user->assignedBranchIds());
        }

        return $query->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function defaultBranchId(): ?int
    {
        $activeBranchId = session('active_branch_id');
        if (is_numeric($activeBranchId) && (int) $activeBranchId > 0) {
            return (int) $activeBranchId;
        }

        $user = auth()->user();
        if ($user instanceof User && $user->assignedBranchIds() !== []) {
            return $user->assignedBranchIds()[0];
        }

        return Branch::query()->where('is_active', true)->orderBy('id')->value('id');
    }
}
