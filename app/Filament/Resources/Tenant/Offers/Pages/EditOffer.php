<?php

namespace App\Filament\Resources\Tenant\Offers\Pages;

use App\Filament\Resources\Tenant\Offers\OfferResource;
use App\Jobs\Tenant\PublishWalletOffer;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\OfferResults;
use App\Services\Tenant\SalonOfferConflictValidator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;

class EditOffer extends EditRecord
{
    protected static string $resource = OfferResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Offer
    {
        abort_unless($record instanceof Offer, 404);

        return app(SalonOfferConflictValidator::class)->save($record->fill($data));
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            Action::make('offerResults')
                ->label('نتائج العرض')
                ->icon('heroicon-o-chart-bar-square')
                ->modalHeading(fn (Offer $record): string => 'نتائج عرض '.$record->name)
                ->modalWidth(Width::FourExtraLarge)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('إغلاق')
                ->modalContent(function (Offer $record) {
                    abort_unless(auth()->user()?->can('view', $record), 403);

                    return view('filament.offers.results', ['results' => app(OfferResults::class)->forOffer($record)]);
                }),
            Action::make('publishWallet')
                ->label('نشر العرض في Wallet')
                ->requiresConfirmation()
                ->visible(fn (): bool => filled(config('services.google_wallet.issuer_id')) || filled(config('services.apple_wallet.pass_type_id')))
                ->action(function (Offer $record): void {
                    abort_unless(tenant() && auth()->user()?->can('update', $record), 403);
                    abort_unless($record->is_active && (string) SystemConfig::get('sys_wallet_offer_alerts', '0') === '1', 422);
                    PublishWalletOffer::dispatch((string) tenant()->getTenantKey(), (int) $record->getKey());
                    Notification::make()->title('تمت جدولة نشر العرض')->success()->send();
                }),
            DeleteAction::make(),
        ];
    }
}
