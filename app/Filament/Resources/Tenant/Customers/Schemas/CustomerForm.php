<?php

namespace App\Filament\Resources\Tenant\Customers\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            TextInput::make('name')
                ->label('اسم المستخدم / العميل')
                ->required()
                ->maxLength(60),

            TextInput::make('phone')
                ->label('رقم الهاتف')
                ->tel()
                ->maxLength(20),

            TextInput::make('password')
                ->label('رمز الدخول السريع (PIN)')
                ->password()
                ->revealable()
                ->nullable()
                ->rule('regex:/^\d{4,6}$/')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->extraInputAttributes(['inputmode' => 'numeric', 'maxlength' => 6, 'dir' => 'ltr'])
                ->helperText('4 إلى 6 أرقام لتسجيل دخول العميل برقم الهاتف — اتركه فارغاً للإبقاء على الرمز الحالي.'),

            TextInput::make('email')
                ->label('البريد الإلكتروني (اختياري)')
                ->email()
                ->maxLength(100)
                ->helperText('اختياري بالكامل — تسجيل دخول العميل وبوابة الولاء يعملان برقم الهاتف ورمز PIN.'),

            Textarea::make('address')
                ->label('العنوان')
                ->rows(2),

            Toggle::make('is_active')
                ->label('مفعّل')
                ->default(true),

            Select::make('customer_level_id')
                ->label('فئة العميل (المستوى)')
                ->relationship('level', 'name')
                ->placeholder('بدون فئة (عميل عادي)')
                ->nullable()
                ->searchable()
                ->preload(),
        ]);
    }
}
