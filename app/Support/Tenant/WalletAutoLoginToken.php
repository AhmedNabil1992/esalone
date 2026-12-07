<?php

declare(strict_types=1);

namespace App\Support\Tenant;

use App\Models\Tenant\Customer;
use RuntimeException;
use Throwable;

final class WalletAutoLoginToken
{
    private const string CIPHER = 'aes-256-gcm';

    private const int IV_LENGTH = 12;

    private const int TAG_LENGTH = 16;

    public static function make(Customer $customer): string
    {
        if (! tenancy()->initialized) {
            throw new RuntimeException('Tenant context must be initialized to generate a wallet auto-login token.');
        }

        $walletToken = $customer->ensureWalletToken();
        $plaintext = json_encode([
            'c' => (int) $customer->getKey(),
            'w' => $walletToken,
        ], JSON_THROW_ON_ERROR);

        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            self::tenantKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH,
        );

        if (! is_string($ciphertext) || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('Failed to encrypt wallet auto-login payload.');
        }

        return self::base64UrlEncode($iv.$tag.$ciphertext);
    }

    public static function resolve(string $payload): ?Customer
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $decoded = self::base64UrlDecode($payload);
        if (! is_string($decoded) || strlen($decoded) <= (self::IV_LENGTH + self::TAG_LENGTH)) {
            return null;
        }

        $iv = substr($decoded, 0, self::IV_LENGTH);
        $tag = substr($decoded, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($decoded, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::tenantKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );

        if (! is_string($plaintext) || $plaintext === '') {
            return null;
        }

        try {
            $data = json_decode($plaintext, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data)) {
            return null;
        }

        $customerId = $data['c'] ?? null;
        $walletToken = $data['w'] ?? null;

        if (! is_int($customerId) || $customerId <= 0 || ! is_string($walletToken) || preg_match('/^[a-f0-9]{64}$/', $walletToken) !== 1) {
            return null;
        }

        $customer = Customer::on('tenant')
            ->where('is_active', true)
            ->find($customerId);

        if (! $customer instanceof Customer || ! is_string($customer->wallet_token)) {
            return null;
        }

        if (! hash_equals($customer->wallet_token, $walletToken)) {
            return null;
        }

        return $customer;
    }

    private static function tenantKey(): string
    {
        return hash_hmac(
            'sha256',
            'wallet-auto-login:v1:'.(string) tenant()->getTenantKey(),
            (string) config('app.key'),
            true,
        );
    }

    private static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): ?string
    {
        if ($encoded === '' || preg_match('/^[A-Za-z0-9_-]+$/', $encoded) !== 1) {
            return null;
        }

        $padding = strlen($encoded) % 4;
        if ($padding > 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : null;
    }
}
