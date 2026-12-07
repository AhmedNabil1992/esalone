<?php

namespace App\Filament\Resources\Tenant\SalonServices\Schemas;

use App\Models\Tenant\CatalogItem;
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

class SalonServiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('اسم الخدمة')
                    ->maxLength(120)
                    ->required(),
                Select::make('category')
                    ->label('التصنيف')
                    ->options(SalonCatalog::serviceCategories())
                    ->native(false)
                    ->searchable(),
                Select::make('required_station_type')
                    ->label('نوع الكرسي / الغرفة المطلوبة (اختياري)')
                    ->options(SalonCatalog::stationTypes())
                    ->native(false)
                    ->searchable()
                    ->nullable(),
                Select::make('gender_scope')
                    ->label('الفئة')
                    ->options(SalonCatalog::genderScopes())
                    ->default('unisex')
                    ->required(),
                Textarea::make('description')
                    ->label('وصف الخدمة')
                    ->rows(3)
                    ->columnSpanFull(),
                TextInput::make('duration_minutes')
                    ->label('المدة بالدقائق')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1440)
                    ->required(),
                TextInput::make('price')
                    ->label('السعر')
                    ->numeric()
                    ->minValue(0)
                    ->prefix(fn (): string => TenantLocale::currencySymbol())
                    ->live(onBlur: true)
                    ->required(),
                Section::make('الخامات المستهلكة')
                    ->description('تُخصم الكميات المحددة من المخزون عند تحصيل الموعد، ولا تُضاف كقيمة منفصلة على الفاتورة.')
                    ->schema([
                        Repeater::make('component_usages')
                            ->label('الخامات لكل تنفيذ للخدمة')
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
                                    ->required(),
                                TextInput::make('quantity')
                                    ->label('الكمية لكل خدمة')
                                    ->numeric()
                                    ->minValue(0.001)
                                    ->step(0.001)
                                    ->required(),
                                TextInput::make('notes')
                                    ->label('ملاحظات')
                                    ->maxLength(100),
                            ])
                            ->columns(3)
                            ->maxItems(30)
                            ->reorderable(false)
                            ->addActionLabel('إضافة خامة')
                            ->live()
                            ->afterStateHydrated(function (Repeater $component, ?SalonService $record): void {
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
                Placeholder::make('service_economics')
                    ->label('ملخص تكلفة الخامات وهامش الربح التقديري')
                    ->content(function (Get $get): string {
                        $price = (float) ($get('price') ?? 0);
                        $usages = is_array($get('component_usages')) ? $get('component_usages') : [];
                        $ids = collect($usages)->pluck('component_id')->filter()->map(fn ($id): int => (int) $id)->unique()->all();
                        $cost = 0.0;
                        if ($ids !== []) {
                            $items = CatalogItem::query()->whereIn('id', $ids)->get()->keyBy('id');
                            foreach ($usages as $row) {
                                $comp = $items->get((int) ($row['component_id'] ?? 0));
                                if ($comp) {
                                    $cost += (float) $comp->purchase_price * (float) ($row['quantity'] ?? 0);
                                }
                            }
                        }

                        return sprintf(
                            'تكلفة الخامات التقديرية: %s | صافي الهامش قبل عمولة الموظف: %s',
                            TenantLocale::formatMoney($cost),
                            TenantLocale::formatMoney($price - $cost),
                        );
                    })
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('متاحة للحجز')
                    ->default(true)
                    ->required(),
            ]);
    }
}
