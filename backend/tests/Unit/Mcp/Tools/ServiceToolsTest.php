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
use Neucore\Data\ServiceAccount;
use Neucore\Entity\App;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\ServiceTools;
use Neucore\Repository\PlayerRepository;
use Neucore\Service\AppAuth;
use Neucore\Service\PluginLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

class ServiceToolsTest extends TestCase
{
    private ServiceTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    private PluginLoader&MockObject $pluginService;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->pluginService = $this->createMock(PluginLoader::class);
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

    #[Test]
    public function testGetServiceAccounts_outputSchemaValidationViaCallToolHandler(): void
    {
        $player = $this->createMock(Player::class);
        $account = new ServiceAccount(1, 'S1', 4, 101, 'u1', 'Active', 'Account 1');

        $this->pluginService
            ->method('getActiveServiceAccounts')
            ->willReturn([$account]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(ServiceTools::class, 'getServiceAccounts');
        $attributes = $reflection->getAttributes(McpTool::class);
        self::assertNotEmpty($attributes, 'getServiceAccounts has no McpTool attribute');
        $toolAttribute = $attributes[0]->newInstance();
        self::assertNotNull($toolAttribute->outputSchema, 'getServiceAccounts has no outputSchema');

        // Build a registry with the tool registered
        $registry = new Registry(logger: new NullLogger());
        $tool = new Tool(
            name: 'get_service_accounts',
            title: null,
            inputSchema: ['type' => 'object', 'properties' => []],
            description: null,
            annotations: null,
            outputSchema: $toolAttribute->outputSchema,
        );
        $registry->registerTool($tool, [$this->tools, 'getServiceAccounts']);

        // Create the CallToolHandler and invoke it
        $handler = new CallToolHandler(
            registry: $registry,
            referenceHandler: new ReferenceHandler(),
            logger: new NullLogger(),
        );

        $request = (new CallToolRequest('get_service_accounts', ['playerId' => 4]))
            ->withId(1)
            ->withMeta(['io.modelcontextprotocol/protocolVersion' => '2026-07-28']);
        $session = $this->createMock(SessionInterface::class);
        $session->method('getId')->willReturn(Uuid::v4());

        $response = $handler->handle($request, $session);

        // If output validation fails, the SDK returns an error CallToolResult
        self::assertInstanceOf(Response::class, $response);
        $result = $response->result;
        self::assertInstanceOf(CallToolResult::class, $result);
        self::assertFalse($result->isError, 'Tool call should not be an error. Content: ' . json_encode($result->content));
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
