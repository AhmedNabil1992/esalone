<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages\Pages;

use App\Actions\Tenant\SaveSalonPackageAction;
use App\Filament\Resources\Tenant\SalonPackages\SalonPackageResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSalonPackage extends CreateRecord
{
    protected static string $resource = SalonPackageResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveSalonPackageAction::class)->execute($data);
    }
}
