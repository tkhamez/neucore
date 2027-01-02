<?php

declare(strict_types=1);

namespace Neucore\Command;

use Doctrine\ORM\EntityManagerInterface;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Repository\EsiTokenRepository;
use Neucore\Repository\SystemVariableRepository;
use Neucore\Service\TokenCrypt;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Encrypts or decrypts all existing ESI tokens in the database.
 *
 * In encrypt mode, already encrypted token fields are skipped. In decrypt mode, plain text fields
 * are skipped. Empty fields are counted separately, so the command can be executed multiple times.
 * Requires NEUCORE_TOKEN_ENCRYPTION_KEY to be set. The default mode requires
 * NEUCORE_TOKEN_ENCRYPTION_ENABLED=1; --decrypt also works with it set to 0.
 * The --decrypt option stores tokens as plain text.
 */
class EncryptTokens extends Command
{
    private const BATCH_SIZE = 500;

    private EsiTokenRepository $tokenRepo;

    private SystemVariableRepository $sysVarRepo;

    public function __construct(
        RepositoryFactory $repositoryFactory,
        private readonly EntityManagerInterface $em,
        private readonly TokenCrypt $tokenCrypt,
    ) {
        parent::__construct();

        $this->tokenRepo = $repositoryFactory->getEsiTokenRepository();
        $this->sysVarRepo = $repositoryFactory->getSystemVariableRepository();
    }

    protected function configure(): void
    {
        $this->setName('encrypt-tokens')
            ->setDescription('Encrypt or decrypt all existing ESI tokens in the database.')
            ->addOption(
                'decrypt',
                null,
                InputOption::VALUE_NONE,
                'Decrypt encrypted tokens instead of encrypting plain text tokens.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $decrypt = (bool) $input->getOption('decrypt');
        if (!$this->tokenCrypt->hasKey()) {
            $output->writeln('Error: NEUCORE_TOKEN_ENCRYPTION_KEY is not set, token encryption is disabled.');
            return Command::FAILURE;
        }
        if (!$decrypt && !$this->tokenCrypt->isEnabled()) {
            $output->writeln('Error: NEUCORE_TOKEN_ENCRYPTION_ENABLED is 0, token encryption is disabled.');
            return Command::FAILURE;
        }

        $changed = 0;
        $skipped = 0;
        $empty = 0;

        $ids = $this->tokenRepo->createQueryBuilder('t')
            ->select('t.id')
            ->getQuery()
            ->getSingleColumnResult();

        foreach (array_chunk($ids, self::BATCH_SIZE) as $idChunk) {
            $tokens = $this->tokenRepo->findBy(['id' => $idChunk]);
            foreach ($tokens as $esiToken) {
                $accessToken = $esiToken->getAccessToken();
                if ($accessToken === '') {
                    $empty++;
                } elseif ($this->tokenCrypt->isEncrypted($accessToken) === $decrypt) {
                    $esiToken->setAccessToken($this->transformToken($accessToken, $decrypt));
                    $changed++;
                } else {
                    $skipped++;
                }

                $refreshToken = $esiToken->getRefreshToken();
                if ($refreshToken === '') {
                    $empty++;
                } elseif ($this->tokenCrypt->isEncrypted($refreshToken) === $decrypt) {
                    $esiToken->setRefreshToken($this->transformToken($refreshToken, $decrypt));
                    $changed++;
                } else {
                    $skipped++;
                }
            }

            $this->em->flush();
            $this->em->clear(); // keep memory usage low for large token sets
        }

        $output->writeln(sprintf(
            'ESI token fields: %d %s, %d %s, %d empty.',
            $changed,
            $decrypt ? 'decrypted' : 'encrypted',
            $skipped,
            $decrypt ? 'already decrypted' : 'already encrypted',
            $empty,
        ));
        $output->writeln($this->processMailToken($decrypt));

        return Command::SUCCESS;
    }

    private function transformToken(string $token, bool $decrypt): string
    {
        return $decrypt ? $this->tokenCrypt->decrypt($token) : $this->tokenCrypt->encrypt($token);
    }

    private function processMailToken(bool $decrypt): string
    {
        $varToken = $this->sysVarRepo->find(SystemVariable::MAIL_TOKEN);
        $value = $varToken?->getValue();
        if ($value === null || $value === '') {
            return 'No mail token found.';
        }

        $values = json_decode($value, true);
        if (!is_array($values)) {
            return 'Mail token skipped (invalid data).';
        }

        $changed = false;
        foreach ([SystemVariable::TOKEN_ACCESS, SystemVariable::TOKEN_REFRESH] as $field) {
            $fieldValue = $values[$field] ?? null;
            if (
                is_string($fieldValue)
                && $fieldValue !== ''
                && $this->tokenCrypt->isEncrypted($fieldValue) === $decrypt
            ) {
                $values[$field] = $this->transformToken($fieldValue, $decrypt);
                $changed = true;
            }
        }

        if (!$changed) {
            return $decrypt ? 'Mail token already decrypted.' : 'Mail token already encrypted.';
        }

        $varToken->setValue((string) json_encode($values));
        $this->em->flush();

        return $decrypt ? 'Mail token decrypted.' : 'Mail token encrypted.';
    }
}
