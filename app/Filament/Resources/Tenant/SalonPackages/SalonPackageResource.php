<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages;

use App\Filament\Resources\Tenant\SalonPackages\Pages\CreateSalonPackage;
use App\Filament\Resources\Tenant\SalonPackages\Pages\EditSalonPackage;
use App\Filament\Resources\Tenant\SalonPackages\Pages\ListSalonPackages;
use App\Filament\Resources\Tenant\SalonPackages\Schemas\SalonPackageForm;
use App\Filament\Resources\Tenant\SalonPackages\Tables\SalonPackagesTable;
use App\Models\Tenant\SalonPackage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SalonPackageResource extends Resource
{
    protected static ?string $model = SalonPackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'إدارة الصالون';

    protected static ?string $navigationLabel = 'الباكدجات';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'باكدج';

    protected static ?string $pluralModelLabel = 'الباكدجات';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return SalonPackageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalonPackagesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['branch', 'packageServices.salonService.catalogItem.components.component', 'catalogItem.components.component']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalonPackages::route('/'),
            'create' => CreateSalonPackage::route('/create'),
            'edit' => EditSalonPackage::route('/{record}/edit'),
        ];
    }
}
