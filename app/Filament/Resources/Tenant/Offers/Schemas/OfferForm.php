<?php

namespace App\Filament\Resources\Tenant\Offers\Schemas;

use App\Models\Tenant\CustomerLevel;
use App\Models\Tenant\SalonService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class OfferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Select::make('branch_id')
                ->relationship('branch', 'name')
                ->label('الفرع')
                ->required()
                ->live()
                ->default(fn () => session('active_branch_id') !== 'all' ? (int) session('active_branch_id') : null)
                ->searchable()
                ->preload(),

            TextInput::make('name')
                ->label('اسم العرض / الباكدج')
                ->required()
                ->maxLength(255),

            Select::make('offer_type')
                ->label('نوع العرض')
                ->options([
                    'service_discount' => 'عرض على خدمة / خدمات',
                    'service_combo' => 'عرض متعدد الخدمات (خصم على خدمة)',
                    'bundle_price' => 'باكدج متكامل (أكثر من خدمة بسعر خاص)',
                ])
                ->default('service_discount')
                ->required()
                ->live(),

            Select::make('salon_service_ids')
                ->label(fn (Get $get): string => match ($get('offer_type')) {
                    'bundle_price' => 'خدمات الباكدج المطلوبة (اختر خدمتين فأكثر)',
                    'service_combo' => 'الخدمات المؤهلة للعرض متعدد الخدمات',
                    default => 'خدمات الصالون المشمولة',
                })
                ->options(function (Get $get): array {
                    $branchId = $get('branch_id');

                    return SalonService::query()
                        ->when($branchId, fn ($query) => $query->where('branch_id', (int) $branchId))
                        ->where('is_active', true)
                        ->orderBy('name', 'asc')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->multiple()
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('offer_type') === 'bundle_price')
                ->minItems(fn (Get $get): ?int => $get('offer_type') === 'bundle_price' ? 2 : null)
                ->helperText(fn (Get $get): string => match ($get('offer_type')) {
                    'bundle_price' => 'يتطبق سعر الباكدج تلقائياً عند حجز جميع هذه الخدمات معاً.',
                    'service_combo' => 'اتركها فارغة لتشمل أي خدمات بالفرع، أو حدد الخدمات التي يؤهل حجزها للحصول على الخصم.',
                    default => 'اتركها فارغة ليشمل العرض جميع خدمات الفرع.',
                }),

            TextInput::make('min_services_count')
                ->label('أقل عدد خدمات لتفعيل العرض')
                ->integer()
                ->minValue(2)
                ->default(2)
                ->required(fn (Get $get): bool => $get('offer_type') === 'service_combo')
                ->visible(fn (Get $get): bool => $get('offer_type') === 'service_combo')
                ->helperText('مثلاً: 2 يعني عند حجز خدمتين أو أكثر يُطبّق الخصم على إحدى الخدمات.'),

            Select::make('reward_salon_service_id')
                ->label('الخدمة التي يُطبّق عليها الخصم (اختياري)')
                ->options(function (Get $get): array {
                    $branchId = $get('branch_id');

                    return SalonService::query()
                        ->when($branchId, fn ($query) => $query->where('branch_id', (int) $branchId))
                        ->where('is_active', true)
                        ->orderBy('name', 'asc')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->searchable()
                ->preload()
                ->nullable()
                ->visible(fn (Get $get): bool => $get('offer_type') === 'service_combo')
                ->helperText('اتركها فارغة ليُطبّق الخصم تلقائياً على أقل خدمة سعراً بين الخدمات المختارة.'),

            Select::make('customer_level_ids')
                ->label('فئات العملاء المستهدفة')
                ->multiple()
                ->searchable()
                ->options(fn (): array => CustomerLevel::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('اتركها فارغة ليشمل العرض كل العميلات.'),

            Select::make('discount_type')
                ->label('طريقة الخصم / التسعير')
                ->options(fn (Get $get): array => match ($get('offer_type')) {
                    'bundle_price' => [
                        'fixed_price' => 'سعر إجمالي خاص للباكدج (ج.م)',
                        'percentage' => 'نسبة خصم على إجمالي الباكدج (%)',
                    ],
                    'service_combo' => [
                        'percentage' => 'نسبة خصم على الخدمة المشمولة (%)',
                        'fixed_amount' => 'خصم مبلغ ثابت من الخدمة (ج.م)',
                        'fixed_price' => 'سعر خاص للخدمة المشمولة (ج.م)',
                    ],
                    default => [
                        'fixed_price' => 'سعر خاص للخدمة (ج.م)',
                        'percentage' => 'نسبة خصم مئوية (%)',
                        'fixed_amount' => 'خصم مبلغ ثابت (ج.م)',
                    ],
                })
                ->default('fixed_price')
                ->required()
                ->live(),

            TextInput::make('price')
                ->label(fn (Get $get): string => match ($get('discount_type')) {
                    'percentage' => 'نسبة الخصم (%)',
                    'fixed_amount' => 'قيمة الخصم (ج.م)',
                    default => $get('offer_type') === 'bundle_price' ? 'سعر الباكدج الكامل (ج.م)' : 'سعر العرض (ج.م)',
                })
                ->numeric()
                ->minValue(0)
                ->maxValue(fn (Get $get): ?int => $get('discount_type') === 'percentage' ? 100 : null)
                ->step('0.01')
                ->required(),

            TextInput::make('priority')
                ->label('الأولوية')
                ->integer()
                ->minValue(1)
                ->default(100)
                ->required()
                ->helperText('الرقم الأصغر له أولوية أعلى عند تداخل العروض.'),

            DatePicker::make('starts_on')->label('تاريخ بداية العرض'),
            DatePicker::make('ends_on')->label('تاريخ نهاية العرض')->afterOrEqual('starts_on'),

            Select::make('weekdays')
                ->label('أيام العرض')
                ->multiple()
                ->options([
                    0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء',
                    4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت',
                ])
                ->helperText('اتركها فارغة ليشمل كل أيام الأسبوع.'),

            TimePicker::make('time_from')
                ->label('من وقت')
                ->seconds(),

            TimePicker::make('time_to')
                ->label('إلى وقت')
                ->seconds(),

            Textarea::make('remark')
                ->label('تفاصيل العرض (تظهر في تنبيهات Wallet)')
                ->rows(3)
                ->maxLength(255),

            Toggle::make('is_active')
                ->label('مفعّل')
                ->default(true),
        ]);
    }
}
