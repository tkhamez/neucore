<?php

declare(strict_types=1);

namespace Neucore\Service {

    /**
     * Test doubles for the global PHP functions used by TokenCrypt. They delegate to the
     * global functions unless the corresponding $GLOBALS flag is set by a test, so they
     * do not affect other tests.
     * @throws \Exception
     */
    function random_bytes(int $length): string
    {
        if (!empty($GLOBALS['token_crypt_test_throw_nonce'])) {
            throw new \Exception('Simulated random_bytes() failure.');
        }
        if ($length < 1) {
            throw new \ValueError('Argument #1 ($length) must be greater than 0');
        }

        return \random_bytes($length);
    }

    /**
     * @throws \SodiumException
     */
    function sodium_crypto_secretbox(string $message, string $nonce, string $key): string
    {
        if (!empty($GLOBALS['token_crypt_test_throw_encrypt'])) {
            throw new \SodiumException('Simulated sodium_crypto_secretbox() failure.');
        }

        return \sodium_crypto_secretbox($message, $nonce, $key);
    }

    /**
     * @throws \SodiumException
     */
    function sodium_crypto_secretbox_open(string $ciphertext, string $nonce, string $key): string|false
    {
        if (!empty($GLOBALS['token_crypt_test_throw_decrypt'])) {
            throw new \SodiumException('Simulated sodium_crypto_secretbox_open() failure.');
        }

        return \sodium_crypto_secretbox_open($ciphertext, $nonce, $key);
    }
}

namespace Tests\Unit\Service {
    use Neucore\Exception\RuntimeException;
    use Neucore\Service\Config;
    use Neucore\Service\TokenCrypt;
    use PHPUnit\Framework\TestCase;
    use Psr\Log\LoggerInterface;

    class TokenCryptExceptionTest extends TestCase
    {
        protected function tearDown(): void
        {
            unset(
                $GLOBALS['token_crypt_test_throw_nonce'],
                $GLOBALS['token_crypt_test_throw_encrypt'],
                $GLOBALS['token_crypt_test_throw_decrypt'],
            );
        }

        private function getCrypt(LoggerInterface $logger): TokenCrypt
        {
            return new TokenCrypt(new Config([
                'eve' => ['token_encryption_key' => base64_encode(str_repeat('k', 32))],
            ]), $logger);
        }

        public function testEncryptNonceFailureThrows(): void
        {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('error');
            $crypt = $this->getCrypt($logger);

            $GLOBALS['token_crypt_test_throw_nonce'] = true;

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Failed to generate nonce');
            $crypt->encrypt('my-token');
        }

        public function testEncryptFailureThrows(): void
        {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('error');
            $crypt = $this->getCrypt($logger);

            $GLOBALS['token_crypt_test_throw_encrypt'] = true;

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Failed to encrypt the plain text.');
            $crypt->encrypt('my-token');
        }

        public function testDecryptFailureThrows(): void
        {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('error');
            $crypt = $this->getCrypt($logger);
            $encrypted = $crypt->encrypt('my-token');

            $GLOBALS['token_crypt_test_throw_decrypt'] = true;

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Could not decrypt token, the encryption key may have changed.');
            $crypt->decrypt($encrypted);
        }
    }
}
