<?php

declare(strict_types=1);

namespace App\Filament\Customer\Pages\Auth;

use App\Models\Tenant\Customer;
use Closure;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

class CustomRegister extends BaseRegister
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getPhoneFormComponent(),
                $this->getPinFormComponent(),
                $this->getPinConfirmationFormComponent(),
            ]);
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')
            ->label('اسم المستخدم')
            ->placeholder('أدخل اسمك')
            ->required()
            ->maxLength(255)
            ->autofocus();
    }

    protected function getPhoneFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('رقم الهاتف')
            ->required()
            ->tel()
            ->maxLength(20)
            ->placeholder('01012345678')
            ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'tel'])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $normalized = Customer::normalizePhone((string) $value);
                $digits = preg_replace('/\D+/', '', $normalized) ?? '';

                if (strlen($digits) < 7) {
                    $fail('يرجى إدخال رقم هاتف صحيح.');

                    return;
                }

                if (Customer::findByNormalizedPhone((string) $value) instanceof Customer) {
                    $fail('رقم الهاتف مسجّل بالفعل. يمكنك تسجيل الدخول برقم الهاتف ورمز PIN.');
                }
            });
    }

    protected function getPinFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('رمز الدخول السريع (PIN)')
            ->password()
            ->revealable()
            ->required()
            ->rule('regex:/^\d{4,6}$/')
            ->extraInputAttributes([
                'inputmode' => 'numeric',
                'maxlength' => 6,
                'autocomplete' => 'new-password',
                'dir' => 'ltr',
            ])
            ->helperText('أدخل من 4 إلى 6 أرقام لتسجيل الدخول السريع بدون بريد إلكتروني.')
            ->validationMessages([
                'regex' => 'رمز الدخول السريع (PIN) يجب أن يتكون من 4 إلى 6 أرقام.',
            ]);
    }

    protected function getPinConfirmationFormComponent(): Component
    {
        return TextInput::make('passwordConfirmation')
            ->label('تأكيد رمز الدخول (PIN)')
            ->password()
            ->revealable()
            ->required()
            ->same('password')
            ->dehydrated(false)
            ->extraInputAttributes([
                'inputmode' => 'numeric',
                'maxlength' => 6,
                'autocomplete' => 'new-password',
                'dir' => 'ltr',
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeRegister(array $data): array
    {
        $data['name'] = trim((string) ($data['name'] ?? ''));
        $data['phone'] = Customer::normalizePhone((string) ($data['phone'] ?? ''));
        $data['email'] = null;
        $data['is_active'] = true;
        $data['wallet_token'] = bin2hex(random_bytes(32));

        return $data;
    }
}
