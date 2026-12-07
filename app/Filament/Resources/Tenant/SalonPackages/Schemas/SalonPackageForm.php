<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages\Schemas;

use App\Filament\Resources\Tenant\SalonStations\Schemas\SalonStationForm;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantLocale;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SalonPackageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('branch_id')
                    ->label('الفرع')
                    ->options(fn (): array => SalonStationForm::branchOptions())
                    ->default(fn (): ?int => SalonStationForm::defaultBranchId())
                    ->live()
                    ->required(),
                TextInput::make('name')
                    ->label('اسم الباكدج')
                    ->placeholder('مثال: باكدج العريس VIP / باكدج العروسة')
                    ->maxLength(120)
                    ->required(),
                Select::make('category')
                    ->label('التصنيف')
                    ->options(SalonCatalog::serviceCategories())
                    ->default('groom_bride')
                    ->searchable()
                    ->required(),
                Select::make('gender_scope')
                    ->label('الفئة')
                    ->options(SalonCatalog::genderScopes())
                    ->default('unisex')
                    ->required(),
                Textarea::make('description')
                    ->label('وصف الباكدج ومحتوياته')
                    ->rows(2)
                    ->columnSpanFull(),
                Section::make('الخدمات المشمولة في الباكدج')
                    ->description('اختر الخدمات التي يشملها الباكدج. يتم خصم خامات كل خدمة تلقائياً وتوزيع العمولات على الموظفين المنفذين.')
                    ->schema([
                        Repeater::make('package_services')
                            ->label('خدمات الباكدج')
                            ->schema([
                                Select::make('salon_service_id')
                                    ->label('الخدمة')
                                    ->options(fn (Get $get): array => SalonService::query()
                                        ->when($get('../../branch_id'), fn ($q, $branchId) => $q->where('branch_id', (int) $branchId))
                                        ->where('is_active', true)
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->live()
                                    ->required(),
                                TextInput::make('quantity')
                                    ->label('عدد المرات')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(20)
                                    ->default(1)
                                    ->live()
                                    ->required(),
                            ])
                            ->columns(2)
                            ->minItems(1)
                            ->maxItems(30)
                            ->addActionLabel('إضافة خدمة للباكدج')
                            ->afterStateHydrated(function (Repeater $component, ?SalonPackage $record): void {
                                if (! $record) {
                                    $component->state([]);

                                    return;
                                }

                                $component->state(
                                    $record->packageServices()
                                        ->orderBy('sort_order')
                                        ->get()
                                        ->map(fn ($row): array => [
                                            'salon_service_id' => $row->salon_service_id,
                                            'quantity' => $row->quantity,
                                        ])
                                        ->all(),
                                );
                            }),
                    ])
                    ->columnSpanFull(),
                TextInput::make('price')
                    ->label('سعر الباكدج')
                    ->numeric()
                    ->minValue(0)
                    ->prefix(fn (): string => TenantLocale::currencySymbol())
                    ->live(onBlur: true)
                    ->required(),
                TextInput::make('duration_minutes')
                    ->label('إجمالي المدة بالدقائق (اختياري — يُحسب تلقائياً)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1440)
                    ->helperText('اتركه فارغاً ليتم حساب مجموع مدد الخدمات تلقائياً.'),
                TextInput::make('sessions_count')
                    ->label('عدد الجلسات')
                    ->integer()
                    ->minValue(1)
                    ->default(1),
                TextInput::make('validity_days')
                    ->label('صلاحية الباكدج بالأيام (اختياري)')
                    ->integer()
                    ->minValue(1),
                Section::make('الخامات الإضافية الخاصة بالباكدج')
                    ->description('أضف أي مستلزمات إضافية خاصة بهذا الباكدج (مثل شنطة عريس أو طقم مناشف أو أمبولات إضافية) ليتم خصمها من المخزون وحساب تكلفتها.')
                    ->schema([
                        Repeater::make('component_usages')
                            ->label('خامات إضافية للباكدج')
                            ->schema([
                                Select::make('component_id')
                                    ->label('الخامة')
                                    ->options(fn (): array => CatalogItem::query()
                                        ->where('is_component', true)
                                        ->where('is_active', true)
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->live()
                                    ->required(),
                                TextInput::make('quantity')
                                    ->label('الكمية')
                                    ->numeric()
                                    ->minValue(0.001)
                                    ->step(0.001)
                                    ->live(onBlur: true)
                                    ->required(),
                                TextInput::make('notes')
                                    ->label('ملاحظات')
                                    ->maxLength(100),
                            ])
                            ->columns(3)
                            ->maxItems(30)
                            ->reorderable(false)
                            ->addActionLabel('إضافة خامة للباكدج')
                            ->afterStateHydrated(function (Repeater $component, ?SalonPackage $record): void {
                                if (! $record?->catalogItem) {
                                    $component->state([]);

                                    return;
                                }

                                $component->state(
                                    $record->catalogItem
                                        ->components()
                                        ->orderBy('sort_order')
                                        ->get()
                                        ->map(fn ($componentUsage): array => [
                                            'component_id' => $componentUsage->component_id,
                                            'quantity' => $componentUsage->quantity,
                                            'notes' => $componentUsage->notes,
                                        ])
                                        ->all(),
                                );
                            }),
                    ])
                    ->columnSpanFull(),
                Placeholder::make('package_economics')
                    ->label('ملخص التكلفة والربحية التقديرية')
                    ->content(function (Get $get): string {
                        $branchId = is_numeric($get('branch_id')) ? (int) $get('branch_id') : null;
                        $packagePrice = (float) ($get('price') ?? 0);
                        $servicesInput = is_array($get('package_services')) ? $get('package_services') : [];
                        $extraComponentsInput = is_array($get('component_usages')) ? $get('component_usages') : [];

                        $serviceIds = collect($servicesInput)->pluck('salon_service_id')->filter()->map(fn ($id): int => (int) $id)->unique()->all();
                        $services = $serviceIds !== []
                            ? SalonService::query()->whereIn('id', $serviceIds)->with('catalogItem.components.component')->get()->keyBy('id')
                            : collect();

                        $originalTotal = 0.0;
                        $materialsCost = 0.0;

                        foreach ($servicesInput as $row) {
                            $service = $services->get((int) ($row['salon_service_id'] ?? 0));
                            if (! $service) {
                                continue;
                            }
                            $qty = max(1, (int) ($row['quantity'] ?? 1));
                            $originalTotal += (float) $service->price * $qty;
                            $materialsCost += $service->estimatedMaterialsCost($branchId) * $qty;
                        }

                        $extraIds = collect($extraComponentsInput)->pluck('component_id')->filter()->map(fn ($id): int => (int) $id)->unique()->all();
                        if ($extraIds !== []) {
                            $extraItems = CatalogItem::query()->whereIn('id', $extraIds)->get()->keyBy('id');
                            foreach ($extraComponentsInput as $row) {
                                $comp = $extraItems->get((int) ($row['component_id'] ?? 0));
                                if (! $comp) {
                                    continue;
                                }
                                $materialsCost += (float) $comp->purchase_price * (float) ($row['quantity'] ?? 0);
                            }
                        }

                        $savings = max(0.0, $originalTotal - $packagePrice);
                        $margin = $packagePrice - $materialsCost;

                        return sprintf(
                            'قيمة الخدمات منفردة: %s | التوفير للعميل: %s | تكلفة الخامات التقديرية: %s | صافي الهامش قبل العمولات: %s',
                            TenantLocale::formatMoney($originalTotal),
                            TenantLocale::formatMoney($savings),
                            TenantLocale::formatMoney($materialsCost),
                            TenantLocale::formatMoney($margin),
                        );
                    })
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('متاح للبيع والحجز')
                    ->default(true)
                    ->required(),
            ]);
    }
}
