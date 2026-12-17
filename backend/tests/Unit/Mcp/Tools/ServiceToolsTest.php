<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Mcp\Exception\ToolCallException;
use Neucore\Data\ServiceAccount;
use Neucore\Entity\App;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\ServiceTools;
use Neucore\Repository\PlayerRepository;
use Neucore\Service\AppAuth;
use Neucore\Service\PluginService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ServiceToolsTest extends TestCase
{
    private ServiceTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    private PluginService&MockObject $pluginService;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->pluginService = $this->createMock(PluginService::class);
        $app = $this->createMock(App::class);
        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(true);
        $appAuth->method('isCorporationAllowed')->willReturn(true);
        $appAuth->method('filterAllowedPlayers')->willReturnArgument(0);
        $appAuth->method('filterAllowedCharacters')->willReturnArgument(0);
        $appAuth->method('getCurrentApp')->willReturn($app);

        $this->tools = $this->createTools($appAuth);
    }

    #[Test]
    public function testGetServiceAccounts_forbidden(): void
    {
        $player = $this->createMock(Player::class);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(false);
        $tools = $this->createTools($appAuth);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Forbidden');

        $tools->getServiceAccounts(1);
    }

    #[Test]
    public function testGetServiceAccounts_success(): void
    {
        $player = $this->createMock(Player::class);

        $account1 = new ServiceAccount(1, 'S1', 4, 101, 'u1', 'Active', 'Account 1');
        $account2 = new ServiceAccount(2, 'S2', 4, 102, 'u2', 'Pending', 'Account 2');

        $this->pluginService
            ->method('getActiveServiceAccounts')
            ->willReturn([$account1, $account2]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getServiceAccounts(4);

        self::assertEquals([
            ['serviceId' => 1, 'serviceName' => 'S1', 'playerId' => 4, 'characterId' => 101,
                'username' => 'u1', 'status' => 'Active', 'name' => 'Account 1'],
            ['serviceId' => 2, 'serviceName' => 'S2', 'playerId' => 4, 'characterId' => 102,
                'username' => 'u2', 'status' => 'Pending', 'name' => 'Account 2'],
        ], $result);
    }

    #[Test]
    public function testGetServiceAccounts_empty(): void
    {
        $player = $this->createMock(Player::class);

        $this->pluginService
            ->method('getActiveServiceAccounts')
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getServiceAccounts(1);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetServiceAccounts_playerNotFound(): void
    {
        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Player not found');

        $this->tools->getServiceAccounts(99999);
    }

    private function createTools(AppAuth $appAuth): ServiceTools
    {
        return new ServiceTools(
            $this->repositoryFactory,
            $this->pluginService,
            $appAuth,
        );
    }

    private function createPlayerRepository(?Player $player): PlayerRepository
    {
        $repository = $this->createMock(PlayerRepository::class);
        $repository->method('find')->willReturn($player);
        return $repository;
    }
}
