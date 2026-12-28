<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp;

use Mcp\Capability\RegistryInterface;
use Mcp\Schema\ResourceDefinition;
use Mcp\Schema\Tool;
use Mcp\Server\Handler\Request\ListToolsHandler;
use Mcp\Server\Stateless\StatelessProtocol;
use Neucore\Entity\Role;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\McpServer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class McpServerTest extends TestCase
{
    private McpServer $mcpServer;

    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->mcpServer = new McpServer(
            $this->createMock(ContainerInterface::class),
            $this->createMock(RepositoryFactory::class),
            $this->logger,
        );
    }

    #[Test]
    public function testCreateServer_returnsStatelessProtocol(): void
    {
        $server = $this->mcpServer->createServer($this->getMcpRoles());

        /** @noinspection PhpConditionAlreadyCheckedInspection */
        self::assertInstanceOf(StatelessProtocol::class, $server);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetLogger_filtersLogLevels(): void
    {
        $reflection = new \ReflectionClass($this->mcpServer);
        $method = $reflection->getMethod('getLogger');
        $filteredLogger = $method->invoke($this->mcpServer);

        self::assertInstanceOf(LoggerInterface::class, $filteredLogger);

        $this->logger
            ->expects(self::once())
            ->method('emergency')
            ->with('emergency', []);

        $this->logger
            ->expects(self::once())
            ->method('alert')
            ->with('alert', []);

        $this->logger
            ->expects(self::once())
            ->method('critical')
            ->with('critical', []);

        $this->logger
            ->expects(self::once())
            ->method('error')
            ->with('error', []);

        $this->logger
            ->expects(self::once())
            ->method('warning')
            ->with('warning', []);

        $filteredLogger->emergency('emergency', []);
        $filteredLogger->alert('alert', []);
        $filteredLogger->critical('critical', []);
        $filteredLogger->error('error', []);
        $filteredLogger->warning('warning', []);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetLogger_filtersInfoAndDebug(): void
    {
        $reflection = new \ReflectionClass($this->mcpServer);
        $method = $reflection->getMethod('getLogger');
        $filteredLogger = $method->invoke($this->mcpServer);

        $this->logger
            ->expects(self::never())
            ->method('log');

        $this->logger
            ->expects(self::never())
            ->method('info');

        $this->logger
            ->expects(self::never())
            ->method('notice');

        $this->logger
            ->expects(self::never())
            ->method('debug');

        $filteredLogger->info('should be filtered', []);
        $filteredLogger->notice('should be filtered', []);
        $filteredLogger->debug('should be filtered', []);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetLogger_passesThroughLogLevels(): void
    {
        $reflection = new \ReflectionClass($this->mcpServer);
        $method = $reflection->getMethod('getLogger');
        $filteredLogger = $method->invoke($this->mcpServer);

        $this->logger
            ->expects(self::once())
            ->method('log')
            ->with(LogLevel::WARNING, 'test warning', ['context' => 'data']);

        $filteredLogger->log(LogLevel::WARNING, 'test warning', ['context' => 'data']);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testCreateServer_registersAllExpectedToolsAndResources(): void
    {
        $registry = $this->getRegistry($this->getMcpRoles());

        $toolNames = array_map(
            static fn(Tool $tool): string => $tool->name,
            $registry->getTools()->references,
        );
        sort($toolNames);

        $resourceUris = array_map(
            static fn(ResourceDefinition $resource): string => $resource->uri,
            $registry->getResources()->references,
        );
        sort($resourceUris);

        self::assertSame([
            'doc_esi',
            'doc_esi_assets',
            'doc_esi_pagination',
            'doc_esi_rate_limits',
            'doc_global_rate_limits',
            'doc_sde',
            'esi_request',
            'find_characters',
            'find_players',
            'get_alliance',
            'get_character',
            'get_corporation',
            'get_group_members',
            'get_groups',
            'get_member_tracking',
            'get_player',
            'get_rate_limits',
            'get_service_accounts',
        ], $toolNames);

        self::assertSame([
            'neucore://doc/esi',
            'neucore://doc/esi-assets',
            'neucore://doc/esi-pagination',
            'neucore://doc/esi-rate-limits',
            'neucore://doc/global-rate-limits',
            'neucore://doc/sde',
        ], $resourceUris);
    }

    /**
     * Without the additional MCP roles, only tools that do not require a role are registered.
     * @throws \ReflectionException
     */
    #[Test]
    public function testCreateServer_registersOnlyUnrestrictedToolsWithoutRoles(): void
    {
        $registry = $this->getRegistry([]);

        $toolNames = array_map(
            static fn(Tool $tool): string => $tool->name,
            $registry->getTools()->references,
        );
        sort($toolNames);

        self::assertSame([
            'doc_esi',
            'doc_esi_assets',
            'doc_esi_pagination',
            'doc_esi_rate_limits',
            'doc_global_rate_limits',
            'doc_sde',
            'get_alliance',
            'get_corporation',
            'get_rate_limits',
        ], $toolNames);

        $resourceUris = array_map(
            static fn(ResourceDefinition $resource): string => $resource->uri,
            $registry->getResources()->references,
        );
        sort($resourceUris);

        self::assertSame([
            'neucore://doc/esi',
            'neucore://doc/esi-assets',
            'neucore://doc/esi-pagination',
            'neucore://doc/esi-rate-limits',
            'neucore://doc/global-rate-limits',
            'neucore://doc/sde',
        ], $resourceUris);
    }

    /**
     * Only the tools of the classes that require one of the assigned roles are registered
     * in addition to the unrestricted tools.
     * @throws \ReflectionException
     */
    #[Test]
    public function testCreateServer_registersOnlyToolsOfAssignedRoles(): void
    {
        $registry = $this->getRegistry([Role::APP_MCP_CHARS, Role::APP_MCP_TRACKING]);

        $toolNames = array_map(
            static fn(Tool $tool): string => $tool->name,
            $registry->getTools()->references,
        );
        sort($toolNames);

        self::assertSame([
            'doc_esi',
            'doc_esi_assets',
            'doc_esi_pagination',
            'doc_esi_rate_limits',
            'doc_global_rate_limits',
            'doc_sde',
            'find_characters',
            'find_players',
            'get_alliance',
            'get_character',
            'get_corporation',
            'get_member_tracking',
            'get_player',
            'get_rate_limits',
        ], $toolNames);
    }

    /**
     * The limit parameter of the paginated tools declares its valid range in the input schema,
     * so clients can validate arguments before the call and out-of-range values are rejected
     * with a clear error instead of being silently clamped.
     *
     * @throws \ReflectionException
     */
    #[Test]
    public function testCreateServer_paginatedToolsDeclareLimitBounds(): void
    {
        $registry = $this->getRegistry([Role::APP_MCP_CHARS]);

        $limitSchemas = [];
        foreach ($registry->getTools()->references as $tool) {
            if (in_array($tool->name, ['find_players', 'find_characters'], true)) {
                $limitSchemas[$tool->name] = $tool->inputSchema['properties']['limit'] ?? null;
            }
        }

        self::assertSame(['find_players', 'find_characters'], array_keys($limitSchemas));

        foreach ($limitSchemas as $limitSchema) {
            self::assertIsArray($limitSchema);
            self::assertSame('integer', $limitSchema['type']);
            self::assertSame(1, $limitSchema['minimum']);
            self::assertSame(100, $limitSchema['maximum']);
            self::assertSame(20, $limitSchema['default']);
        }
    }

    /**
     * @return string[]
     */
    private function getMcpRoles(): array
    {
        return [
            Role::APP_MCP_CHARS,
            Role::APP_MCP_GROUPS,
            Role::APP_MCP_SERVICES,
            Role::APP_MCP_TRACKING,
            Role::APP_MCP_ESI_PROXY,
        ];
    }

    /**
     * @param string[] $roles
     * @throws \ReflectionException
     */
    private function getRegistry(array $roles): RegistryInterface
    {
        $protocol = $this->mcpServer->createServer($roles);
        $handlers = (new \ReflectionProperty($protocol, 'requestHandlers'))->getValue($protocol);
        foreach ($handlers as $handler) {
            if ($handler instanceof ListToolsHandler) {
                return (new \ReflectionProperty($handler, 'registry'))->getValue($handler);
            }
        }

        self::fail('ListToolsHandler not found in StatelessProtocol.');
    }
}
