<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages\Tables;

use App\Models\Tenant\SalonPackage;
use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantLocale;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SalonPackagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('اسم الباكدج')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('category')
                    ->label('التصنيف')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::categoryLabel($state))
                    ->badge(),
                TextColumn::make('package_services_count')
                    ->label('عدد الخدمات')
                    ->counts('packageServices')
                    ->badge()
                    ->color('info'),
                TextColumn::make('price')
                    ->label('سعر الباكدج')
                    ->money(fn (): string => TenantLocale::currencyCode())
                    ->sortable(),
                TextColumn::make('estimated_materials_cost')
                    ->label('تكلفة الخامات')
                    ->state(fn (SalonPackage $record): string => TenantLocale::formatMoney($record->estimatedMaterialsCost())),
                TextColumn::make('estimated_margin')
                    ->label('الهامش التقديري')
                    ->state(fn (SalonPackage $record): string => TenantLocale::formatMoney((float) $record->price - $record->estimatedMaterialsCost()))
                    ->color(fn (SalonPackage $record): string => ((float) $record->price - $record->estimatedMaterialsCost()) >= 0 ? 'success' : 'danger'),
                TextColumn::make('duration_minutes')
                    ->label('المدة')
                    ->suffix(' دقيقة')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('متاح')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('التصنيف')
                    ->options(SalonCatalog::serviceCategories()),
                SelectFilter::make('gender_scope')
                    ->label('الفئة')
                    ->options(SalonCatalog::genderScopes()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('name');
    }
}
