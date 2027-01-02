<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use Doctrine\ORM\EntityManagerInterface;
use Neucore\Command\EncryptTokens;
use Neucore\Entity\EveLogin;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\Config;
use Neucore\Service\TokenCrypt;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Helper;

class EncryptTokensTest extends TestCase
{
    private Helper $helper;

    private EntityManagerInterface $em;

    private RepositoryFactory $repoFactory;

    private TokenCrypt $crypt;

    protected function setUp(): void
    {
        $this->helper = new Helper();
        $this->helper->emptyDb();
        $this->em = $this->helper->getEm();
        $this->repoFactory = new RepositoryFactory($this->em, null);
        $this->crypt = new TokenCrypt(new Config([
            'eve' => ['token_encryption_key' => base64_encode(str_repeat('k', 32))],
        ]), null);
    }

    public function testExecute_NoEncryptionKey(): void
    {
        $this->helper->addCharacterMain('Name', 1); // token 'at'/'rt'

        $tester = $this->getTester(Helper::getTokenCrypt()); // encryption disabled
        $exitCode = $tester->execute([]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('NEUCORE_TOKEN_ENCRYPTION_KEY is not set', $tester->getDisplay());

        $this->em->clear();
        $token = $this->repoFactory->getEsiTokenRepository()->findOneBy([]);
        self::assertNotNull($token);
        self::assertSame('at', $token->getAccessToken());
        self::assertSame('rt', $token->getRefreshToken());
    }

    public function testExecute_EncryptsTokens(): void
    {
        $this->helper->addCharacterMain('Name', 1); // token 'at'/'rt', plain text

        $char2 = $this->helper->addCharacterMain('Name2', 2);
        $esiToken2 = $char2->getEsiToken(EveLogin::NAME_DEFAULT);
        $alreadyEncrypted = $this->crypt->encrypt('already');
        $esiToken2->setAccessToken($alreadyEncrypted); // access already encrypted, refresh plain text

        $char3 = $this->helper->addCharacterMain('Name3', 3);
        $esiToken3 = $char3->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken3->setAccessToken('');
        $esiToken3->setRefreshToken(''); // empty values stay empty

        $char4 = $this->helper->addCharacterMain('Name4', 4);
        $esiToken4 = $char4->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken4->setAccessToken(''); // only one field empty, refresh stays plain text

        $this->em->flush();

        $tester = $this->getTester();
        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString(
            'ESI token fields: 4 encrypted, 1 already encrypted, 3 empty.',
            $tester->getDisplay(),
        );

        $this->em->clear();
        $tokens = $this->repoFactory->getEsiTokenRepository()->findBy([], ['id' => 'ASC']);
        self::assertCount(4, $tokens);

        self::assertStringStartsWith('enc:v1:', $tokens[0]->getAccessToken());
        self::assertSame('at', $this->crypt->decrypt($tokens[0]->getAccessToken()));
        self::assertSame('rt', $this->crypt->decrypt($tokens[0]->getRefreshToken()));

        self::assertSame($alreadyEncrypted, $tokens[1]->getAccessToken()); // unchanged
        self::assertStringStartsWith('enc:v1:', $tokens[1]->getRefreshToken());
        self::assertSame('rt', $this->crypt->decrypt($tokens[1]->getRefreshToken()));

        self::assertSame('', $tokens[2]->getAccessToken());
        self::assertSame('', $tokens[2]->getRefreshToken());

        self::assertSame('', $tokens[3]->getAccessToken()); // empty field stays empty
        self::assertStringStartsWith('enc:v1:', $tokens[3]->getRefreshToken());
        self::assertSame('rt', $this->crypt->decrypt($tokens[3]->getRefreshToken()));
    }

    public function testExecute_MailToken(): void
    {
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => 'access-token',
            'refresh' => 'refresh-token',
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $exitCode = $tester->execute([]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Mail token encrypted.', $tester->getDisplay());

        $this->em->clear();
        $actual = $this->repoFactory->getSystemVariableRepository()->find(SystemVariable::MAIL_TOKEN);
        $values = json_decode($actual?->getValue() ?? '', true);
        self::assertSame(123, $values['id']);
        self::assertSame(1542546430, $values['expires']);
        self::assertSame('access-token', $this->crypt->decrypt($values['access']));
        self::assertSame('refresh-token', $this->crypt->decrypt($values['refresh']));
    }

    public function testExecute_MailTokenAlreadyEncrypted(): void
    {
        $encryptedAccess = $this->crypt->encrypt('access-token');
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => $encryptedAccess,
            'refresh' => 'refresh-token',
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $tester->execute([]);

        self::assertStringContainsString('Mail token encrypted.', $tester->getDisplay());

        $this->em->clear();
        $actual = $this->repoFactory->getSystemVariableRepository()->find(SystemVariable::MAIL_TOKEN);
        $values = json_decode($actual?->getValue() ?? '', true);
        self::assertSame($encryptedAccess, $values['access']); // unchanged, not double encrypted
        self::assertSame('refresh-token', $this->crypt->decrypt($values['refresh']));
    }

    public function testExecute_MailTokenAlreadyEncryptedComplete(): void
    {
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => $this->crypt->encrypt('access-token'),
            'refresh' => $this->crypt->encrypt('refresh-token'),
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $tester->execute([]);

        self::assertStringContainsString('Mail token already encrypted.', $tester->getDisplay());
    }

    public function testExecute_NoMailToken(): void
    {
        $tester = $this->getTester();
        $tester->execute([]);

        self::assertStringContainsString('No mail token found.', $tester->getDisplay());
    }

    public function testExecute_DecryptsTokens(): void
    {
        $char1 = $this->helper->addCharacterMain('Name', 1);
        $esiToken1 = $char1->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken1->setAccessToken($this->crypt->encrypt('at'));
        $esiToken1->setRefreshToken($this->crypt->encrypt('rt'));

        $char2 = $this->helper->addCharacterMain('Name2', 2);
        $esiToken2 = $char2->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken2->setAccessToken('already'); // plain text, remains unchanged
        $esiToken2->setRefreshToken($this->crypt->encrypt('rt'));

        $char3 = $this->helper->addCharacterMain('Name3', 3);
        $esiToken3 = $char3->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken3->setAccessToken('');
        $esiToken3->setRefreshToken(''); // empty values stay empty

        $char4 = $this->helper->addCharacterMain('Name4', 4);
        $esiToken4 = $char4->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken4->setAccessToken(''); // only one field empty, refresh is encrypted
        $esiToken4->setRefreshToken($this->crypt->encrypt('rt'));

        $this->em->flush();

        $tester = $this->getTester();
        $exitCode = $tester->execute(['--decrypt' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString(
            'ESI token fields: 4 decrypted, 1 already decrypted, 3 empty.',
            $tester->getDisplay(),
        );

        $this->em->clear();
        $tokens = $this->repoFactory->getEsiTokenRepository()->findBy([], ['id' => 'ASC']);
        self::assertCount(4, $tokens);

        self::assertSame('at', $tokens[0]->getAccessToken());
        self::assertSame('rt', $tokens[0]->getRefreshToken());

        self::assertSame('already', $tokens[1]->getAccessToken()); // unchanged
        self::assertSame('rt', $tokens[1]->getRefreshToken());

        self::assertSame('', $tokens[2]->getAccessToken());
        self::assertSame('', $tokens[2]->getRefreshToken());

        self::assertSame('', $tokens[3]->getAccessToken()); // empty field stays empty
        self::assertSame('rt', $tokens[3]->getRefreshToken());
    }

    public function testExecute_DecryptMailToken(): void
    {
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => $this->crypt->encrypt('access-token'),
            'refresh' => $this->crypt->encrypt('refresh-token'),
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $exitCode = $tester->execute(['--decrypt' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Mail token decrypted.', $tester->getDisplay());

        $this->em->clear();
        $actual = $this->repoFactory->getSystemVariableRepository()->find(SystemVariable::MAIL_TOKEN);
        $values = json_decode($actual?->getValue() ?? '', true);
        self::assertSame(123, $values['id']);
        self::assertSame(1542546430, $values['expires']);
        self::assertSame('access-token', $values['access']);
        self::assertSame('refresh-token', $values['refresh']);
    }

    public function testExecute_DecryptMailTokenAlreadyDecrypted(): void
    {
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => 'access-token',
            'refresh' => $this->crypt->encrypt('refresh-token'),
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $tester->execute(['--decrypt' => true]);

        self::assertStringContainsString('Mail token decrypted.', $tester->getDisplay());

        $this->em->clear();
        $actual = $this->repoFactory->getSystemVariableRepository()->find(SystemVariable::MAIL_TOKEN);
        $values = json_decode($actual?->getValue() ?? '', true);
        self::assertSame('access-token', $values['access']); // unchanged, not double decrypted
        self::assertSame('refresh-token', $values['refresh']);
    }

    public function testExecute_DecryptMailTokenAlreadyDecryptedComplete(): void
    {
        $varToken = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $varToken->setValue((string) json_encode([
            'id' => 123,
            'access' => 'access-token',
            'refresh' => 'refresh-token',
            'expires' => 1542546430,
        ]));
        $this->em->persist($varToken);
        $this->em->flush();

        $tester = $this->getTester();
        $tester->execute(['--decrypt' => true]);

        self::assertStringContainsString('Mail token already decrypted.', $tester->getDisplay());
    }

    public function testExecute_EncryptionDisabled(): void
    {
        $this->helper->addCharacterMain('Name', 1); // token 'at'/'rt'

        $tester = $this->getTester($this->getCryptWithEncryptionEnabled());
        $exitCode = $tester->execute([]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('NEUCORE_TOKEN_ENCRYPTION_ENABLED is 0', $tester->getDisplay());

        $this->em->clear();
        $token = $this->repoFactory->getEsiTokenRepository()->findOneBy([]);
        self::assertNotNull($token);
        self::assertSame('at', $token->getAccessToken());
        self::assertSame('rt', $token->getRefreshToken());
    }

    public function testExecute_DecryptWithEncryptionDisabled(): void
    {
        $char = $this->helper->addCharacterMain('Name', 1);
        $esiToken = $char->getEsiToken(EveLogin::NAME_DEFAULT);
        $esiToken->setAccessToken($this->crypt->encrypt('at'));
        $esiToken->setRefreshToken($this->crypt->encrypt('rt'));
        $this->em->flush();

        $tester = $this->getTester($this->getCryptWithEncryptionEnabled());
        $exitCode = $tester->execute(['--decrypt' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('ESI token fields: 2 decrypted', $tester->getDisplay());

        $this->em->clear();
        $token = $this->repoFactory->getEsiTokenRepository()->findOneBy([]);
        self::assertNotNull($token);
        self::assertSame('at', $token->getAccessToken());
        self::assertSame('rt', $token->getRefreshToken());
    }

    private function getTester(?TokenCrypt $crypt = null): CommandTester
    {
        return new CommandTester(new EncryptTokens($this->repoFactory, $this->em, $crypt ?? $this->crypt));
    }

    private function getCryptWithEncryptionEnabled(): TokenCrypt
    {
        return new TokenCrypt(new Config([
            'eve' => [
                'token_encryption_key' => base64_encode(str_repeat('k', 32)),
                'token_encryption_enabled' => '0',
            ],
        ]), null);
    }
}
