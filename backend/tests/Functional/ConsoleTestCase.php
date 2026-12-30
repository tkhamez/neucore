<?php

declare(strict_types=1);

namespace Tests\Functional;

use Neucore\Application;
use Neucore\Command\Traits\Argv;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Helper;

/**
 * Runs the application.
 */
abstract class ConsoleTestCase extends TestCase
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $mocks
     * @param array{string, string}[] $envVars
     * @param string[] $argv
     */
    protected function runConsoleApp(
        string $name,
        array $input = [],
        array $mocks = [],
        array $envVars = [],
        bool $forceDevMode = false,
        array $argv = [],
    ): string {
        $app = new Application();
        $app->loadSettings(true, $forceDevMode);

        foreach ($envVars as $envVar) {
            $_ENV[$envVar[0]] = $envVar[1];
        }

        // Add existing db connection
        $mocks = (new Helper())->addEm($mocks);

        try {
            $console = $app->getConsoleApp($mocks);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        $command = $console->find($name);
        if (in_array(Argv::class, class_uses($command))) {
            /* @var Argv $command */
            // @phpstan-ignore method.notFound
            $command->setArgv($argv);
        }
        $commandTester = new CommandTester($command);
        $commandTester->execute($input);

        $app->shutdown();

        return $commandTester->getDisplay();
    }
}
