<?php

namespace App\Filament\Resources\Tenant\Offers\Pages;

use App\Filament\Resources\Tenant\Offers\OfferResource;
use App\Models\Tenant\Offer;
use App\Services\Tenant\SalonOfferConflictValidator;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOffer extends CreateRecord
{
    protected static string $resource = OfferResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SalonOfferConflictValidator::class)->save((new Offer)->fill($data));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
