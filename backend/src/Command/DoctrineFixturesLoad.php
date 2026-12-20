<?php

declare(strict_types=1);

namespace Neucore\Command;

use Doctrine\Persistence\ObjectManager;
use Neucore\DataFixtures\MiscFixtureLoader;
use Neucore\DataFixtures\RoleFixtureLoader;
use Neucore\DataFixtures\SystemVariablesFixtureLoader;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class DoctrineFixturesLoad extends Command
{
    public function __construct(
        private readonly ObjectManager $objectManager,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('doctrine-fixtures-load')
            ->setDescription(
                'Load data fixtures to the database. '
                . 'Appends the data fixtures instead of deleting all data from the database first.',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('loading Neucore\DataFixtures\RoleFixtureLoader');
        (new RoleFixtureLoader())->load($this->objectManager, $this->logger);

        $output->writeln('loading Neucore\DataFixtures\SystemVariablesFixtureLoader');
        (new SystemVariablesFixtureLoader())->load($this->objectManager, $this->logger);

        $output->writeln('loading Neucore\DataFixtures\MiscFixtureLoader');
        (new MiscFixtureLoader())->load($this->objectManager, $this->logger);

        return 0;
    }
}
