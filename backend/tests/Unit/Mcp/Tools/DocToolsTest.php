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
use Neucore\Mcp\Resources\DocResources;
use Neucore\Mcp\Tools\DocTools;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

class DocToolsTest extends TestCase
{
    private DocTools $docTools;

    private DocResources $docResources;

    protected function setUp(): void
    {
        $this->docTools = new DocTools();
        $this->docResources = new DocResources();
    }

    public function testOverviewListsAllTopics(): void
    {
        $result = $this->docTools->getDocumentation();

        self::assertArrayHasKey('topics', $result);
        self::assertSame(
            ['esi', 'esi-rate-limits', 'esi-pagination', 'esi-assets', 'sde', 'global-rate-limits'],
            array_keys($result['topics']),
        );

        foreach ($result['topics'] as $topic) {
            self::assertArrayHasKey('title', $topic);
            self::assertArrayHasKey('description', $topic);
            self::assertArrayHasKey('resource', $topic);
        }
    }

    public function testEsiDelegatesToResource(): void
    {
        self::assertSame($this->docResources->esi(), $this->docTools->getDocumentation('esi'));
    }

    public function testGlobalRateLimitsDelegatesToResource(): void
    {
        self::assertSame(
            $this->docResources->globalRateLimits(),
            $this->docTools->getDocumentation('global-rate-limits'),
        );
    }

    public function testEsiRateLimitsDelegatesToResource(): void
    {
        self::assertSame(
            $this->docResources->esiRateLimits(),
            $this->docTools->getDocumentation('esi-rate-limits'),
        );
    }

    public function testEsiPaginationDelegatesToResource(): void
    {
        self::assertSame(
            $this->docResources->esiPagination(),
            $this->docTools->getDocumentation('esi-pagination'),
        );
    }

    public function testEsiAssetsDelegatesToResource(): void
    {
        self::assertSame(
            $this->docResources->esiAssets(),
            $this->docTools->getDocumentation('esi-assets'),
        );
    }

    public function testSdeDelegatesToResource(): void
    {
        self::assertSame($this->docResources->sde(), $this->docTools->getDocumentation('sde'));
    }

    public function testUnknownTopicThrows(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Unknown documentation topic "unknown"');

        $this->docTools->getDocumentation('unknown');
    }

    #[Test]
    public function testGetDocumentation_outputSchemaValidationViaCallToolHandler(): void
    {
        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(DocTools::class, 'getDocumentation');
        $attributes = $reflection->getAttributes(McpTool::class);
        self::assertNotEmpty($attributes, 'getDocumentation has no McpTool attribute');
        $toolAttribute = $attributes[0]->newInstance();
        self::assertNotNull($toolAttribute->outputSchema, 'getDocumentation has no outputSchema');

        // Build a registry with the tool registered
        $registry = new Registry(logger: new NullLogger());
        $tool = new Tool(
            name: 'get_documentation',
            title: null,
            inputSchema: ['type' => 'object', 'properties' => []],
            description: null,
            annotations: null,
            outputSchema: $toolAttribute->outputSchema,
        );
        $registry->registerTool($tool, [$this->docTools, 'getDocumentation']);

        // Create the CallToolHandler and invoke it
        $handler = new CallToolHandler(
            registry: $registry,
            referenceHandler: new ReferenceHandler(),
            logger: new NullLogger(),
        );

        $request = (new CallToolRequest('get_documentation', []))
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
}
