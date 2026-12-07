<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations\Tables;

use App\Support\Tenant\SalonCatalog;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SalonStationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('الكود')
                    ->placeholder('—')
                    ->badge(),
                TextColumn::make('station_type')
                    ->label('النوع')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::stationTypeLabel($state))
                    ->badge(),
                TextColumn::make('gender_scope')
                    ->label('الفئة')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::genderScopeLabel($state))
                    ->toggleable(),
                TextColumn::make('defaultStaffMember.name')
                    ->label('الموظف الافتراضي')
                    ->placeholder('غير محدد')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::stationStatusLabel($state))
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'available' => 'success',
                        'occupied' => 'warning',
                        'maintenance' => 'danger',
                        default => 'gray',
                    }),
                IconColumn::make('is_active')
                    ->label('مفعّل')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('station_type')
                    ->label('النوع')
                    ->options(SalonCatalog::stationTypes()),
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(SalonCatalog::stationStatuses()),
                SelectFilter::make('gender_scope')
                    ->label('الفئة')
                    ->options(SalonCatalog::genderScopes()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('sort_order');
    }
}
