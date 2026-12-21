<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

final class Crypto
{
    private const PREFIX = 'enc:v1:';
    private const CIPHER = 'aes-256-gcm';

    public static function hasKey(): bool
    {
        return strlen(self::rawAppKey()) >= 16;
    }

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = self::deriveKey();
        if (!function_exists('openssl_encrypt') || $key === null) {
            throw new \RuntimeException('APP_KEY and OpenSSL are required to encrypt credentials.');
        }

        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLen === false || $ivLen < 12) {
            $ivLen = 12;
        }
        $iv = random_bytes($ivLen);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('Failed to encrypt credential.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(?string $stored): string
    {
        if ($stored === null || $stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            return $stored;
        }
        $key = self::deriveKey();
        if (!function_exists('openssl_decrypt') || $key === null) {
            Logger::warning('Cannot decrypt stored secret: APP_KEY or OpenSSL missing.');
            return '';
        }

        $blob = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLen === false || $ivLen < 12) {
            $ivLen = 12;
        }
        if ($blob === false || strlen($blob) <= $ivLen + 16) {
            return '';
        }

        $iv = substr($blob, 0, $ivLen);
        $tag = substr($blob, $ivLen, 16);
        $ciphertext = substr($blob, $ivLen + 16);

        $plain = openssl_decrypt($ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            Logger::warning('Failed to decrypt stored credential (APP_KEY mismatch?).');
            return '';
        }
        return $plain;
    }

    public static function mask(?string $secret): string
    {
        if ($secret === null || $secret === '') {
            return '';
        }
        $len = strlen($secret);
        if ($len <= 4) {
            return str_repeat('•', max(8, $len));
        }
        return str_repeat('•', min(20, max(8, $len - 4))) . substr($secret, -4);
    }

    private static function rawAppKey(): string
    {
        return trim(Env::get('APP_KEY', ''));
    }

    private static function deriveKey(): ?string
    {
        $raw = self::rawAppKey();
        if (strlen($raw) < 16) {
            return null;
        }
        if (ctype_xdigit($raw) && strlen($raw) === 64) {
            $bin = hex2bin($raw);
            if ($bin !== false) {
                return hash('sha256', $bin . ':reelzy-creds', true);
            }
        }
        return hash('sha256', $raw . ':reelzy-creds', true);
    }
}
