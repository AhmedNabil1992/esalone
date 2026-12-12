<?php

namespace App\Filament\Resources\Tenant\StaffMembers\Schemas;

use App\Models\Tenant\StaffMember;
use App\Support\Tenant\WeeklySchedule;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class StaffMemberInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name')
                    ->label('الاسم'),
                TextEntry::make('job_title')
                    ->label('التخصص')
                    ->placeholder('—'),
                TextEntry::make('phone')
                    ->label('الهاتف')
                    ->placeholder('—'),
                TextEntry::make('email')
                    ->label('البريد الإلكتروني')
                    ->placeholder('—'),
                TextEntry::make('commission_rate')
                    ->label('نسبة العمولة')
                    ->suffix('%'),
                TextEntry::make('weekly_schedule')
                    ->label('الدوام الأسبوعي')
                    ->state(fn (StaffMember $record): string => WeeklySchedule::formatSummary($record->weekly_schedule))
                    ->columnSpanFull(),
                IconEntry::make('is_active')
                    ->label('يستقبل الحجوزات')
                    ->boolean(),
            ]);
    }
}
