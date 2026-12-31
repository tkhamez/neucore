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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Encrypts all existing plain text ESI tokens in the database.
 *
 * Already encrypted token fields are skipped and empty fields are counted separately,
 * so the command can be executed multiple times.
 * Requires NEUCORE_TOKEN_ENCRYPTION_KEY to be set.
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
            ->setDescription('Encrypt all existing plain text ESI tokens in the database.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->tokenCrypt->isEnabled()) {
            $output->writeln('Error: NEUCORE_TOKEN_ENCRYPTION_KEY is not set, token encryption is disabled.');
            return Command::FAILURE;
        }

        $encrypted = 0;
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
                } elseif (!$this->tokenCrypt->isEncrypted($accessToken)) {
                    $esiToken->setAccessToken($this->tokenCrypt->encrypt($accessToken));
                    $encrypted++;
                } else {
                    $skipped++;
                }

                $refreshToken = $esiToken->getRefreshToken();
                if ($refreshToken === '') {
                    $empty++;
                } elseif (!$this->tokenCrypt->isEncrypted($refreshToken)) {
                    $esiToken->setRefreshToken($this->tokenCrypt->encrypt($refreshToken));
                    $encrypted++;
                } else {
                    $skipped++;
                }
            }

            $this->em->flush();
            $this->em->clear(); // keep memory usage low for large token sets
        }

        $output->writeln(sprintf(
            'ESI token fields: %d encrypted, %d already encrypted, %d empty.',
            $encrypted,
            $skipped,
            $empty
        ));
        $output->writeln($this->encryptMailToken());

        return Command::SUCCESS;
    }

    private function encryptMailToken(): string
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
            if (is_string($fieldValue) && $fieldValue !== '' && !$this->tokenCrypt->isEncrypted($fieldValue)) {
                $values[$field] = $this->tokenCrypt->encrypt($fieldValue);
                $changed = true;
            }
        }

        if (!$changed) {
            return 'Mail token already encrypted.';
        }

        $varToken->setValue((string) json_encode($values));
        $this->em->flush();

        return 'Mail token encrypted.';
    }
}
