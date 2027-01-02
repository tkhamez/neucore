<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use Neucore\Exception\RuntimeException;
use Neucore\Service\Config;
use Neucore\Service\TokenCrypt;
use PHPUnit\Framework\TestCase;

class TokenCryptTest extends TestCase
{
    private static string $encodedKey;

    /**
     * @throws \Exception
     */
    public static function setUpBeforeClass(): void
    {
        self::$encodedKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    private static function getCrypt(bool $withKey = true): TokenCrypt
    {
        return new TokenCrypt(new Config([
            'eve' => $withKey ? ['token_encryption_key' => self::$encodedKey] : [],
        ]), null);
    }

    public function testEncryptDecryptRoundtrip(): void
    {
        $crypt = self::getCrypt();

        $encrypted = $crypt->encrypt('my-token');

        self::assertStringStartsWith('enc:v1:', $encrypted);
        self::assertNotSame('my-token', $encrypted);
        self::assertSame('my-token', $crypt->decrypt($encrypted));
    }

    public function testEncryptEmptyString(): void
    {
        $crypt = self::getCrypt();

        self::assertSame('', $crypt->encrypt(''));
        self::assertSame('', $crypt->decrypt(''));
    }

    public function testDecryptPlaintext(): void
    {
        // tokens stored before encryption was enabled keep working
        self::assertSame('plain-token', self::getCrypt()->decrypt('plain-token'));
    }

    public function testEncryptionDisabledWithoutKey(): void
    {
        $crypt = self::getCrypt(false);

        self::assertSame('plain-token', $crypt->encrypt('plain-token'));
        self::assertSame('plain-token', $crypt->decrypt('plain-token'));
    }

    public function testEncryptionDisabledButDecryptionRemainsAvailable(): void
    {
        $encrypted = self::getCrypt()->encrypt('my-token');
        $crypt = new TokenCrypt(new Config([
            'eve' => [
                'token_encryption_key' => self::$encodedKey,
                'token_encryption_enabled' => '0',
            ],
        ]), null);

        self::assertTrue($crypt->hasKey());
        self::assertFalse($crypt->isEnabled());
        self::assertSame('plain-token', $crypt->encrypt('plain-token'));
        self::assertSame('my-token', $crypt->encrypt($encrypted));
        self::assertSame('my-token', $crypt->decrypt($encrypted));
    }

    public function testDecryptEncryptedWithoutKeyThrows(): void
    {
        $encrypted = self::getCrypt()->encrypt('my-token');

        $this->expectException(RuntimeException::class);
        self::getCrypt(false)->decrypt($encrypted);
    }

    /**
     * @throws \Exception
     */
    public function testDecryptWithWrongKeyThrows(): void
    {
        $encrypted = self::getCrypt()->encrypt('my-token');

        $otherCrypt = new TokenCrypt(new Config([
            'eve' => ['token_encryption_key' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))],
        ]), null);

        $this->expectException(RuntimeException::class);
        $otherCrypt->decrypt($encrypted);
    }

    public function testDecryptTamperedCiphertextThrows(): void
    {
        $crypt = self::getCrypt();
        $encrypted = $crypt->encrypt('my-token');

        $raw = base64_decode(substr($encrypted, strlen('enc:v1:')), true);
        self::assertIsString($raw);
        $raw[20] = chr(ord($raw[20]) ^ 1); // flip one bit in the ciphertext
        $tampered = 'enc:v1:' . base64_encode($raw);

        $this->expectException(RuntimeException::class);
        $crypt->decrypt($tampered);
    }

    public function testDecryptInvalidPayloadThrows(): void
    {
        $this->expectException(RuntimeException::class);
        self::getCrypt()->decrypt('enc:v1:!!!');
    }

    public function testInvalidKeyConfigThrows(): void
    {
        $this->expectException(RuntimeException::class);
        new TokenCrypt(new Config(['eve' => ['token_encryption_key' => 'not-base64!']]), null);
    }

    public function testKeyWithWrongLengthThrows(): void
    {
        $this->expectException(RuntimeException::class);
        new TokenCrypt(new Config(['eve' => ['token_encryption_key' => base64_encode('too-short')]]), null);
    }
}
