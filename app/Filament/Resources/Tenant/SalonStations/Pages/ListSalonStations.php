<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations\Pages;

use App\Actions\Tenant\BulkCreateSalonStationsAction;
use App\Filament\Resources\Tenant\SalonStations\SalonStationResource;
use App\Filament\Resources\Tenant\SalonStations\Schemas\SalonStationForm;
use App\Support\Tenant\SalonCatalog;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSalonStations extends ListRecords
{
    protected static string $resource = SalonStationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('إضافة عدة كراسي / غرف')
                ->icon('heroicon-o-squares-plus')
                ->color('gray')
                ->form([
                    Select::make('branch_id')
                        ->label('الفرع')
                        ->options(fn (): array => SalonStationForm::branchOptions())
                        ->default(fn (): ?int => SalonStationForm::defaultBranchId())
                        ->required(),
                    Select::make('station_type')
                        ->label('نوع المحطة')
                        ->options(SalonCatalog::stationTypes())
                        ->default('barber_chair')
                        ->required(),
                    TextInput::make('name_prefix')
                        ->label('الاسم الأساسي (سيتم الترقيم تلقائياً)')
                        ->default('كرسي حلاقة')
                        ->maxLength(60)
                        ->required(),
                    TextInput::make('count')
                        ->label('العدد')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(50)
                        ->default(4)
                        ->required(),
                    Select::make('gender_scope')
                        ->label('الفئة')
                        ->options(SalonCatalog::genderScopes())
                        ->default('unisex')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $created = app(BulkCreateSalonStationsAction::class)->execute($data);

                    Notification::make()
                        ->title("تم إضافة {$created->count()} كرسي / غرفة بنجاح")
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
