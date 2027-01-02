<?php

declare(strict_types=1);

namespace Neucore\Service;

use Neucore\Exception\RuntimeException;
use Psr\Log\LoggerInterface;

/**
 * Encrypts and decrypts ESI tokens for storage in the database.
 *
 * Encrypted values are stored with the prefix "enc:v1:". Values without this prefix are
 * treated as plain text, so tokens stored before encryption was enabled keep working.
 * Empty strings are never encrypted.
 *
 * Encryption is disabled if NEUCORE_TOKEN_ENCRYPTION_KEY is not set or
 * NEUCORE_TOKEN_ENCRYPTION_ENABLED is 0 (see doc/Install.md).
 * Use libsodium via ext-sodium or the paragonie/sodium_compat polyfill.
 */
class TokenCrypt
{
    private const PREFIX = 'enc:v1:';

    private ?string $key;

    private bool $encryptionEnabled;

    public function __construct(Config $config, private readonly ?LoggerInterface $logger)
    {
        $eve = $config['eve'];
        $encodedKey = is_array($eve) ? (string) ($eve['token_encryption_key'] ?? '') : '';
        $key = $encodedKey !== '' ? base64_decode($encodedKey, true) : false;
        if ($encodedKey !== '' && (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES)) {
            throw new RuntimeException(
                'NEUCORE_TOKEN_ENCRYPTION_KEY must be base64-encoded, ' . SODIUM_CRYPTO_SECRETBOX_KEYBYTES . ' bytes.',
            );
        }
        $this->key = is_string($key) ? $key : null;

        $encryptionEnabled = is_array($eve) ? ($eve['token_encryption_enabled'] ?? '1') : '1';
        $this->encryptionEnabled = $encryptionEnabled === '' || $encryptionEnabled;
    }

    /**
     * Whether token encryption is enabled (key set and NEUCORE_TOKEN_ENCRYPTION_ENABLED not 0).
     */
    public function isEnabled(): bool
    {
        return $this->hasKey() && $this->encryptionEnabled;
    }

    /**
     * Whether an encryption key is configured, regardless of the encryption switch.
     */
    public function hasKey(): bool
    {
        return $this->key !== null;
    }

    /**
     * Whether the value is stored encrypted (prefix "enc:v1:").
     */
    public function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /**
     * Encrypts a token for storage. If encryption is disabled, encrypted input is decrypted first,
     * so the returned value is always plain text. Empty tokens are returned unchanged.
     */
    public function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return $plaintext;
        }
        if ($this->key === null || !$this->encryptionEnabled) {
            return $this->decrypt($plaintext);
        }

        try {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        } catch (\Exception $e) {
            $this->logger?->error($e->getMessage());
            throw new RuntimeException('Failed to generate nonce');
        }

        try {
            $encrypted = base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $this->key));
        } catch (\SodiumException $e) {
            $this->logger?->error($e->getMessage());
            throw new RuntimeException('Failed to encrypt the plain text.');
        }

        return self::PREFIX . $encrypted;
    }

    /**
     * Decrypts a stored token. Plain text values (without prefix) are returned unchanged.
     *
     * @throws RuntimeException If the value is encrypted but cannot be decrypted.
     */
    public function decrypt(string $value): string
    {
        if ($value === '' || !str_starts_with($value, self::PREFIX)) {
            return $value;
        }
        if ($this->key === null) {
            throw new RuntimeException('Encrypted token found, but NEUCORE_TOKEN_ENCRYPTION_KEY is not set.');
        }

        $decoded = base64_decode(substr($value, strlen(self::PREFIX)), true);
        $minLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
        if (!is_string($decoded) || strlen($decoded) <= $minLength) {
            throw new RuntimeException('Invalid encrypted token.');
        }

        $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        try {
            $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key);
        } catch (\SodiumException $e) {
            $this->logger?->error($e->getMessage());
            $plaintext = false;
        }
        if ($plaintext === false) {
            throw new RuntimeException('Could not decrypt token, the encryption key may have changed.');
        }

        return $plaintext;
    }
}
