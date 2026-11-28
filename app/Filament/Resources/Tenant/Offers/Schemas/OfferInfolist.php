<?php

namespace App\Filament\Resources\Tenant\Offers\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class OfferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            TextEntry::make('name')->label('اسم العرض'),
            TextEntry::make('offer_type')->label('نوع العرض')->formatStateUsing(fn ($state, $record): string => $record->offerTypeLabel()),
            TextEntry::make('price')->label('السعر / الخصم')->formatStateUsing(fn ($state, $record): string => number_format((float) $state, 2).match ($record->discount_type) {
                'percentage' => ' %',
                'fixed_amount' => ' خصم ج.م',
                default => ' ج.م',
            }),
            TextEntry::make('priority')->label('الأولوية'),
            TextEntry::make('starts_on')->label('من تاريخ')->date('Y-m-d')->placeholder('—'),
            TextEntry::make('ends_on')->label('إلى تاريخ')->date('Y-m-d')->placeholder('—'),
            TextEntry::make('time_from')->label('من وقت')->time(),
            TextEntry::make('time_to')->label('إلى وقت')->time(),
            TextEntry::make('remark')->label('ملاحظات')->placeholder('—'),
            IconEntry::make('is_active')->label('مفعّل')->boolean(),
            TextEntry::make('created_at')->label('تاريخ الإضافة')->dateTime('Y-m-d h:i A'),
        ]);
    }
}
