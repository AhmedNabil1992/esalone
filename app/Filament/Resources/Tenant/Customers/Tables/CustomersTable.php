<?php

namespace App\Filament\Resources\Tenant\Customers\Tables;

use App\Actions\Tenant\RedeemCustomerPointsAction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Support\QrSvg;
use App\Support\Tenant\TenantLocale;
use App\Support\Tenant\WhatsAppPhoneNumber;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('phone')
                    ->label('الهاتف')
                    ->searchable(),

                TextColumn::make('level.name')
                    ->label('المستوى / الفئة')
                    ->placeholder('عميل عادي')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                TextColumn::make('email')
                    ->label('البريد')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('balance')
                    ->label('الرصيد')
                    ->money()
                    ->sortable()
                    ->color(fn ($state) => $state < 0 ? 'danger' : ($state > 0 ? 'success' : 'gray')),
                TextColumn::make('points')
                    ->label('النقاط')
                    ->sortable()
                    ->color(fn ($state) => $state < 0 ? 'danger' : ($state > 0 ? 'success' : 'gray')),

                TextColumn::make('invoices_max_issued_at')
                    ->label('آخر زيارة')
                    ->date('Y-m-d')
                    ->placeholder('لا توجد زيارات')
                    ->sortable(),

                ToggleColumn::make('is_active')
                    ->label('مفعّل')
                    ->onColor('success')
                    ->offColor('danger'),

                TextColumn::make('created_at')
                    ->label('تاريخ الإضافة')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name', 'asc')
            ->filters([
                Filter::make('needs_follow_up')
                    ->label('عملاء يحتاجون متابعة')
                    ->form([
                        Select::make('inactive_days')
                            ->label('مدة عدم الزيارة')
                            ->options([
                                30 => '30 يومًا',
                                60 => '60 يومًا',
                                90 => '90 يومًا',
                            ])
                            ->default(60)
                            ->required(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['inactive_days'] ?? null)) {
                            return $query;
                        }

                        $lastVisitCutoff = now()->subDays((int) $data['inactive_days']);

                        return $query
                            ->whereHas('invoices', fn (Builder $invoices): Builder => $invoices
                                ->where('status', 'posted')
                                ->whereNotNull('issued_at'))
                            ->whereDoesntHave('invoices', fn (Builder $invoices): Builder => $invoices
                                ->where('status', 'posted')
                                ->where('issued_at', '>=', $lastVisitCutoff));
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    Action::make('wallet_card')
                        ->label('بطاقة الولاء (Wallet)')
                        ->icon('heroicon-o-wallet')
                        ->color('primary')
                        ->modalHeading(fn (Customer $record): string => 'بطاقة الولاء — '.$record->name)
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('إغلاق')
                        ->modalContent(function (Customer $record) {
                            $token = $record->ensureWalletToken();
                            $hubUrl = url(route('tenant.wallet.hub', ['token' => $token], absolute: false));
                            $phone = WhatsAppPhoneNumber::resolve(
                                $record->phone,
                                (string) SystemConfig::get('sys_country_code', ''),
                            );
                            $whatsappUrl = $phone
                                ? 'https://wa.me/'.$phone.'?text='.rawurlencode('رابط بطاقة الولاء وحجز المواعيد السريع الخاص بك: '.$hubUrl)
                                : null;

                            return view('filament.customers.wallet-share-modal', [
                                'customer' => $record,
                                'hubUrl' => $hubUrl,
                                'whatsappUrl' => $whatsappUrl,
                                'qrSvg' => QrSvg::make($hubUrl, 190),
                            ]);
                        })
                        ->visible(fn (Customer $record): bool => (bool) $record->is_active),
                    Action::make('contactForReturn')
                        ->label('دعوة للعودة عبر واتساب')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        ->url(function (Customer $record): ?string {
                            $phone = WhatsAppPhoneNumber::resolve(
                                $record->phone,
                                (string) SystemConfig::get('sys_country_code', ''),
                            );

                            if (! $phone) {
                                return null;
                            }

                            $shopName = (string) SystemConfig::get('sys_shop_name', 'الصالون');
                            $message = "مرحباً {$record->name}، نشتاق لزيارتك في {$shopName}. يسعدنا مساعدتك في حجز موعدك القادم.";

                            return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
                        })
                        ->openUrlInNewTab()
                        ->visible(fn (Customer $record): bool => filled($record->phone)),
                    Action::make('redeem_points')
                        ->label('استبدال نقاط')
                        ->icon('heroicon-o-gift')
                        ->color('warning')
                        ->form([
                            TextInput::make('points_to_redeem')
                                ->label('عدد النقاط المراد استبدالها')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue(fn ($record) => (float) $record->points)
                                ->helperText(fn ($record) => 'النقاط المتاحة للعميل: '.number_format($record->points, 0)),
                        ])
                        ->action(function ($record, array $data): void {
                            try {
                                $credit = app(RedeemCustomerPointsAction::class)->execute(
                                    (int) $record->id,
                                    (float) $data['points_to_redeem'],
                                    fromAdministration: true,
                                );
                            } catch (ValidationException $exception) {
                                Notification::make()->title($exception->getMessage())->danger()->send();

                                return;
                            }

                            Notification::make()
                                ->title('نجاح العملية')
                                ->body("تم تحويل النقاط بنجاح إلى رصيد بقيمة {$credit->amount} ".TenantLocale::currencySymbol().'!')
                                ->success()
                                ->send();
                        })
                        ->visible(fn ($record) => (float) $record->points > 0),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
