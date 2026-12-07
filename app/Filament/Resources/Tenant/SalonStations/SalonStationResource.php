<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations;

use App\Filament\Resources\Tenant\SalonStations\Pages\CreateSalonStation;
use App\Filament\Resources\Tenant\SalonStations\Pages\EditSalonStation;
use App\Filament\Resources\Tenant\SalonStations\Pages\ListSalonStations;
use App\Filament\Resources\Tenant\SalonStations\Schemas\SalonStationForm;
use App\Filament\Resources\Tenant\SalonStations\Tables\SalonStationsTable;
use App\Models\Tenant\SalonStation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SalonStationResource extends Resource
{
    protected static ?string $model = SalonStation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'إدارة الصالون';

    protected static ?string $navigationLabel = 'الكراسي والغرف';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'كرسي / غرفة';

    protected static ?string $pluralModelLabel = 'الكراسي والغرف';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return SalonStationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalonStationsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['branch', 'defaultStaffMember']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalonStations::route('/'),
            'create' => CreateSalonStation::route('/create'),
            'edit' => EditSalonStation::route('/{record}/edit'),
        ];
    }
}
