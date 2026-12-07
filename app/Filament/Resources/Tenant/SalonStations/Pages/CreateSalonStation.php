<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonStations\Pages;

use App\Filament\Resources\Tenant\SalonStations\SalonStationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSalonStation extends CreateRecord
{
    protected static string $resource = SalonStationResource::class;
}
