<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\Tool;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Registry;
use Mcp\Server\Capability\Registry\ReferenceHandler;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Handler\Request\CallToolHandler;
use Mcp\Server\Session\SessionInterface;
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
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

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

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetGroups_outputSchemaValidationViaCallToolHandler(): void
    {
        $player = $this->createMock(Player::class);
        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(1);
        $group->method('jsonSerialize')->with(true)->willReturn(['id' => 1, 'name' => 'Group 1']);
        $player->method('getGroups')->willReturn([$group]);
        $this->app->method('getGroups')->willReturn([$group]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $this->assertOutputSchemaValid('getGroups', 'get_groups', ['playerId' => 1]);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetGroupMembers_outputSchemaValidationViaCallToolHandler(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);
        $player->method('getName')->willReturn('Player One');

        $group = $this->createMock(Group::class);
        $group->method('getId')->willReturn(1);
        $group->method('getPlayers')->willReturn([$player]);
        $this->app->method('getGroups')->willReturn([$group]);

        $this->repositoryFactory
            ->method('getGroupRepository')
            ->willReturn($this->createGroupRepository($group));

        $this->assertOutputSchemaValid('getGroupMembers', 'get_group_members', ['groupId' => 1]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @throws \ReflectionException
     */
    private function assertOutputSchemaValid(string $methodName, string $toolName, array $arguments): void
    {
        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(GroupTools::class, $methodName);
        $attributes = $reflection->getAttributes(McpTool::class);
        self::assertNotEmpty($attributes, "$methodName has no McpTool attribute");
        $toolAttribute = $attributes[0]->newInstance();
        self::assertNotNull($toolAttribute->outputSchema, "$methodName has no outputSchema");

        // Build a registry with the tool registered
        $registry = new Registry(logger: new NullLogger());
        $tool = new Tool(
            name: $toolName,
            title: null,
            inputSchema: ['type' => 'object', 'properties' => []],
            description: null,
            annotations: null,
            outputSchema: $toolAttribute->outputSchema,
        );
        $registry->registerTool($tool, [$this->tools, $methodName]);

        // Create the CallToolHandler and invoke it
        $handler = new CallToolHandler(
            registry: $registry,
            referenceHandler: new ReferenceHandler(),
            logger: new NullLogger(),
        );

        $request = (new CallToolRequest($toolName, $arguments))
            ->withId(1)
            ->withMeta(['io.modelcontextprotocol/protocolVersion' => '2026-07-28']);
        $session = $this->createMock(SessionInterface::class);
        $session->method('getId')->willReturn(Uuid::v4());

        $response = $handler->handle($request, $session);

        // If output validation fails, the SDK returns an error CallToolResult
        self::assertInstanceOf(Response::class, $response);
        $result = $response->result;
        self::assertInstanceOf(CallToolResult::class, $result);
        self::assertFalse($result->isError, "Tool call should not be an error. Content: " . json_encode($result->content));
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
