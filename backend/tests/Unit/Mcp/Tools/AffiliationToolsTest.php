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
use Neucore\Entity\Alliance;
use Neucore\Entity\Corporation;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\AffiliationTools;
use Neucore\Repository\AllianceRepository;
use Neucore\Repository\CorporationRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

class AffiliationToolsTest extends TestCase
{
    private AffiliationTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->tools = $this->createTools();
    }

    #[Test]
    public function testGetCorporation_success(): void
    {
        $corporation = $this->createMock(Corporation::class);
        $corporation->method('jsonSerialize')->willReturn([
            'id' => 101,
            'name' => 'Test Corporation',
            'ticker' => 'TEST',
            'alliance' => null,
        ]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));

        $result = $this->tools->getCorporation(101);

        self::assertSame('Test Corporation', $result['name']);
    }

    #[Test]
    public function testGetCorporation_notFound(): void
    {
        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Corporation not found');

        $this->tools->getCorporation(99999);
    }

    #[Test]
    public function testGetAlliance_success(): void
    {
        $alliance = $this->createMock(Alliance::class);
        $alliance->method('jsonSerialize')->willReturn([
            'id' => 201,
            'name' => 'Test Alliance',
            'ticker' => 'TA',
        ]);

        $this->repositoryFactory
            ->method('getAllianceRepository')
            ->willReturn($this->createAllianceRepository($alliance));

        $result = $this->tools->getAlliance(201);

        self::assertSame('Test Alliance', $result['name']);
    }

    #[Test]
    public function testGetAlliance_notFound(): void
    {
        $this->repositoryFactory
            ->method('getAllianceRepository')
            ->willReturn($this->createAllianceRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Alliance not found');

        $this->tools->getAlliance(99999);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetCorporation_outputSchemaValidationViaCallToolHandler(): void
    {
        $corporation = $this->createMock(Corporation::class);
        $corporation->method('jsonSerialize')->willReturn([
            'id' => 101,
            'name' => 'Test Corporation',
            'ticker' => 'TEST',
            'alliance' => null,
        ]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));

        $this->assertOutputSchemaValid('getCorporation', 'get_corporation', ['corporationId' => 101]);
    }

    /**
     * @throws \ReflectionException
     */
    #[Test]
    public function testGetAlliance_outputSchemaValidationViaCallToolHandler(): void
    {
        $alliance = $this->createMock(Alliance::class);
        $alliance->method('jsonSerialize')->willReturn([
            'id' => 201,
            'name' => 'Test Alliance',
            'ticker' => 'TA',
        ]);

        $this->repositoryFactory
            ->method('getAllianceRepository')
            ->willReturn($this->createAllianceRepository($alliance));

        $this->assertOutputSchemaValid('getAlliance', 'get_alliance', ['allianceId' => 201]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @throws \ReflectionException
     */
    private function assertOutputSchemaValid(string $methodName, string $toolName, array $arguments): void
    {
        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(AffiliationTools::class, $methodName);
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

    private function createTools(): AffiliationTools
    {
        return new AffiliationTools(
            $this->repositoryFactory,
        );
    }

    private function createCorporationRepository(?Corporation $corporation): CorporationRepository
    {
        $repository = $this->createMock(CorporationRepository::class);
        $repository->method('find')->willReturn($corporation);
        return $repository;
    }

    private function createAllianceRepository(?Alliance $alliance): AllianceRepository
    {
        $repository = $this->createMock(AllianceRepository::class);
        $repository->method('find')->willReturn($alliance);
        return $repository;
    }
}
