<?php

declare(strict_types=1);

namespace App\Filament\Customer\Pages\Auth;

use App\Models\Tenant\Customer;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class CustomLogin extends BaseLogin
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getPhoneFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getRememberFormComponent(),
            ]);
    }

    protected function getPhoneFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('رقم الهاتف')
            ->tel()
            ->required()
            ->autocomplete('tel')
            ->autofocus()
            ->placeholder('أدخل رقم الهاتف المسجل')
            ->extraInputAttributes(['dir' => 'ltr', 'tabindex' => 1]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('رمز الدخول السريع (PIN)')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required()
            ->extraInputAttributes([
                'inputmode' => 'numeric',
                'tabindex' => 2,
                'dir' => 'ltr',
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $identifier = trim((string) ($data['phone'] ?? ''));

        if (str_contains($identifier, '@')) {
            return [
                'email' => $identifier,
                'password' => $data['password'] ?? '',
            ];
        }

        $matchedCustomer = Customer::findByNormalizedPhone($identifier);

        return [
            'phone' => $matchedCustomer?->phone ?? Customer::normalizePhone($identifier),
            'password' => $data['password'] ?? '',
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.phone' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }
}
