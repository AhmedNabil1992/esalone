<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations\Pages;

use App\Filament\Resources\Tenant\SalonStations\SalonStationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSalonStation extends EditRecord
{
    protected static string $resource = SalonStationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
