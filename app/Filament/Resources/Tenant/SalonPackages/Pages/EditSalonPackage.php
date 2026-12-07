<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tenant\SalonPackages\Pages;

use App\Actions\Tenant\SaveSalonPackageAction;
use App\Filament\Resources\Tenant\SalonPackages\SalonPackageResource;
use App\Models\Tenant\SalonPackage;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSalonPackage extends EditRecord
{
    protected static string $resource = SalonPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof SalonPackage) {
            throw new \LogicException('Unexpected record type for salon package resource.');
        }

        return app(SaveSalonPackageAction::class)->execute($data, $record);
    }
}
