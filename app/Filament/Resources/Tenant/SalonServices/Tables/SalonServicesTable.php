<?php

namespace App\Filament\Resources\Tenant\SalonServices\Tables;

use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantLocale;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SalonServicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الخدمة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label('التصنيف')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::categoryLabel($state))
                    ->badge(),
                TextColumn::make('required_station_type')
                    ->label('المحطة المناسبة')
                    ->formatStateUsing(fn (?string $state): string => $state ? SalonCatalog::stationTypeLabel($state) : '—')
                    ->toggleable(),
                TextColumn::make('duration_minutes')
                    ->label('المدة')
                    ->suffix(' دقيقة')
                    ->sortable(),
                TextColumn::make('price')
                    ->label('السعر')
                    ->money(fn (): string => TenantLocale::currencyCode())
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('متاحة')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('التصنيف')
                    ->options(SalonCatalog::serviceCategories()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->defaultSort('name');
    }
}
