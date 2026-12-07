<?php

namespace App\Filament\Resources\Tenant\SalonServices\Schemas;

use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantLocale;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class SalonServiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name')
                    ->label('اسم الخدمة'),
                TextEntry::make('category')
                    ->label('التصنيف')
                    ->formatStateUsing(fn (?string $state): string => SalonCatalog::categoryLabel($state)),
                TextEntry::make('duration_minutes')
                    ->label('المدة بالدقائق'),
                TextEntry::make('price')
                    ->label('السعر')
                    ->money(fn (): string => TenantLocale::currencyCode()),
                TextEntry::make('description')
                    ->label('الوصف')
                    ->placeholder('—')
                    ->columnSpanFull(),
                IconEntry::make('is_active')
                    ->label('متاحة للحجز')
                    ->boolean(),
            ]);
    }
}
