<?php

namespace App\Filament\Resources\Tenant\Offers\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('branch.name')
                    ->label('الفرع')
                    ->badge()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('name')
                    ->label('اسم العرض')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('offer_type')
                    ->label('النوع')
                    ->formatStateUsing(fn ($state, $record): string => $record->offerTypeLabel())
                    ->badge(),

                TextColumn::make('price')
                    ->label('السعر / الخصم')
                    ->formatStateUsing(fn ($state, $record): string => number_format((float) $state, 2).match ($record->discount_type) {
                        'percentage' => ' %',
                        'fixed_amount' => ' خصم ج.م',
                        default => ' ج.م',
                    })
                    ->sortable(),

                TextColumn::make('priority')
                    ->label('الأولوية')
                    ->sortable()
                    ->placeholder('100'),

                TextColumn::make('starts_on')
                    ->label('من تاريخ')
                    ->date('Y-m-d')
                    ->placeholder('—'),

                TextColumn::make('ends_on')
                    ->label('إلى تاريخ')
                    ->date('Y-m-d')
                    ->placeholder('—'),

                IconColumn::make('is_active')
                    ->label('مفعّل')
                    ->boolean(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
