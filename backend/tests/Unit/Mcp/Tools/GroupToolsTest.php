<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Mcp\Exception\ToolCallException;
use Neucore\Entity\App;
use Neucore\Entity\Group;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\GroupTools;
use Neucore\Repository\GroupRepository;
use Neucore\Repository\PlayerRepository;
use Neucore\Service\AppAuth;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GroupToolsTest extends TestCase
{
    private GroupTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    private App&MockObject $app;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->app = $this->createMock(App::class);
        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(true);
        $appAuth->method('isCorporationAllowed')->willReturn(true);
        $appAuth->method('filterAllowedPlayers')->willReturnArgument(0);
        $appAuth->method('filterAllowedCharacters')->willReturnArgument(0);
        $appAuth->method('getCurrentApp')->willReturn($this->app);

        $this->tools = $this->createTools($appAuth);
    }

    #[Test]
    public function testGetGroups_success(): void
    {
        $player = $this->createMock(Player::class);
        $group1 = $this->createMock(Group::class);
        $group2 = $this->createMock(Group::class);
        $group1->method('getId')->willReturn(1);
        $group2->method('getId')->willReturn(2);
        $group1->method('jsonSerialize')->with(true)->willReturn(['id' => 1, 'name' => 'Group 1']);
        $group2->method('jsonSerialize')->with(true)->willReturn(['id' => 2, 'name' => 'Group 2']);
        $player->method('getGroups')->willReturn([$group1, $group2]);
        $this->app->method('getGroups')->willReturn([$group1, $group2]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getGroups(1);

        self::assertCount(2, $result);
        self::assertSame('Group 1', $result[0]['name']);
        self::assertSame('Group 2', $result[1]['name']);
    }

    #[Test]
    public function testGetGroups_emptyGroups(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getGroups')->willReturn([]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getGroups(1);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetGroups_playerNotFound(): void
    {
        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Player not found');

        $this->tools->getGroups(99999);
    }

    #[Test]
    public function testGetGroupMembers_success(): void
    {
        $player1 = $this->createMock(Player::class);
        $player2 = $this->createMock(Player::class);
        $player1->method('getId')->willReturn(1);
        $player1->method('getName')->willReturn('Player One');
        $player2->method('getId')->willReturn(2);
        $player2->method('getName')->willReturn('Player Two');

        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(1);
        $group->method('getPlayers')->willReturn([$player1, $player2]);
        $this->app->method('getGroups')->willReturn([$group]);

        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository($group));

        $result = $this->tools->getGroupMembers(1);

        self::assertSame([
            ['id' => 1, 'name' => 'Player One'],
            ['id' => 2, 'name' => 'Player Two'],
        ], $result);
    }

    #[Test]
    public function testGetGroupMembers_empty(): void
    {
        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(1);
        $group->method('getPlayers')->willReturn([]);
        $this->app->method('getGroups')->willReturn([$group]);

        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository($group));

        $result = $this->tools->getGroupMembers(1);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetGroupMembers_notFound(): void
    {
        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Group not found');

        $this->tools->getGroupMembers(99999);
    }

    #[Test]
    public function testGetGroups_forbidden(): void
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

        $tools->getGroups(1);
    }

    #[Test]
    public function testGetGroupMembers_filtersDisallowed(): void
    {
        $player1 = $this->createMock(Player::class);
        $player2 = $this->createMock(Player::class);
        $player1->method('getId')->willReturn(1);
        $player1->method('getName')->willReturn('Player One');
        $player2->method('getId')->willReturn(2);
        $player2->method('getName')->willReturn('Player Two');

        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(1);
        $group->method('getPlayers')->willReturn([$player1, $player2]);
        $this->app->method('getGroups')->willReturn([$group]);

        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository($group));

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('filterAllowedPlayers')->willReturn([$player1]);
        $appAuth->method('getCurrentApp')->willReturn($this->app);
        $tools = $this->createTools($appAuth);

        $result = $tools->getGroupMembers(1);

        self::assertSame([
            ['id' => 1, 'name' => 'Player One'],
        ], $result);
    }

    #[Test]
    public function testGetGroups_onlyAppGroups(): void
    {
        $player = $this->createMock(Player::class);
        $group1 = $this->createMock(Group::class);
        $group2 = $this->createMock(Group::class);
        $group3 = $this->createMock(Group::class);
        $group1->method('getId')->willReturn(1);
        $group2->method('getId')->willReturn(2);
        $group3->method('getId')->willReturn(3);
        $group1->method('jsonSerialize')->with(true)->willReturn(['id' => 1, 'name' => 'Group 1']);
        $group3->method('jsonSerialize')->with(true)->willReturn(['id' => 3, 'name' => 'Group 3']);
        $player->method('getGroups')->willReturn([$group1, $group2, $group3]);
        $this->app->method('getGroups')->willReturn([$group1, $group3]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getGroups(1);

        self::assertSame([
            ['id' => 1, 'name' => 'Group 1'],
            ['id' => 3, 'name' => 'Group 3'],
        ], $result);
    }

    #[Test]
    public function testGetGroupMembers_notAssignedToApp(): void
    {
        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(5);

        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository($group));

        $this->app->method('getGroups')->willReturn([]);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Group not found');

        $this->tools->getGroupMembers(5);
    }

    private function createTools(AppAuth $appAuth): GroupTools
    {
        return new GroupTools(
            $this->repositoryFactory,
            $appAuth,
        );
    }

    private function createPlayerRepository(?Player $player): PlayerRepository
    {
        $repository = $this->createMock(PlayerRepository::class);
        $repository->method('find')->willReturn($player);
        return $repository;
    }

    private function createGroupRepository(?Group $group): GroupRepository
    {
        $repository = $this->createMock(GroupRepository::class);
        $repository->method('find')->willReturn($group);
        return $repository;
    }
}
