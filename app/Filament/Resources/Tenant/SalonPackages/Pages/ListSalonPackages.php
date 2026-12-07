<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages\Pages;

use App\Filament\Resources\Tenant\SalonPackages\SalonPackageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSalonPackages extends ListRecords
{
    protected static string $resource = SalonPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
