<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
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
use Neucore\Data\EsiErrorLimit;
use Neucore\Data\EsiRateLimit;
use Neucore\Entity\Character;
use Neucore\Entity\EsiToken;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Player;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\EsiTools;
use Neucore\Plugin\Core\EsiClientInterface;
use Neucore\Repository\CharacterRepository;
use Neucore\Service\AppAuth;
use Neucore\Service\EsiClient;
use Neucore\Storage\Interface\EsiHeaderStorage;
use Neucore\Storage\Variables;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

class EsiToolsTest extends TestCase
{
    private EsiTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    private EsiClient&MockObject $esiClient;

    private EsiHeaderStorage&MockObject $storage;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->esiClient = $this->createMock(EsiClient::class);
        $this->storage = $this->createMock(EsiHeaderStorage::class);

        // The app has no corporation restriction by default.
        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(true);

        $this->tools = new EsiTools(
            $this->repositoryFactory,
            $this->esiClient,
            $appAuth,
            $this->storage,
        );
    }

    #[Test]
    public function testEsiRequest_success(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects(self::once())
            ->method('getContents')
            ->willReturn(json_encode(['result' => 'data']));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->with(
                '/characters/12345',
                'GET',
                null,
                12345,
                EveLogin::NAME_DEFAULT,
                false,
                self::callback(fn($date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1),
            )
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345');

        self::assertSame(['body' => ['result' => 'data']], $result);
        self::assertArrayNotHasKey('x-pages', $result);
    }

    #[Test]
    public function testEsiRequest_success_withCustomMethodAndBody(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn(json_encode(['created' => true]));
        $response->method('getStatusCode')->willReturn(201);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->with(
                '/corporations/1/blueprints',
                'POST',
                (string) json_encode(['count' => 5]),
                12345,
                EveLogin::NAME_DEFAULT,
                false,
                self::callback(fn($date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1),
            )
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/corporations/1/blueprints', 'POST', (string) json_encode(['count' => 5]));

        self::assertSame(['body' => ['created' => true]], $result);
    }

    #[Test]
    public function testEsiRequest_success_withCustomCompatibilityDate(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn(json_encode([]));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->with('/characters/12345', 'GET', null, 12345, EveLogin::NAME_DEFAULT, false, '2025-06-15')
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345', 'GET', null, '2025-06-15');

        self::assertSame(['body' => []], $result);
    }

    #[Test]
    public function testEsiRequest_success_withArrayResponse(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn(json_encode([1, 2, 3]));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->method('request')
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345/assets');

        self::assertSame(['body' => [1, 2, 3]], $result);
    }

    #[Test]
    public function testEsiRequest_success_withPagePagination(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn(json_encode(['result' => 'data']));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')
            ->willReturnCallback(fn(string $headerName) => $headerName === EsiClient::HEADER_PAGES ? ['5'] : []);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345');

        self::assertSame([
            'body' => ['result' => 'data'],
            'x-pages' => 5,
        ], $result);
    }

    #[Test]
    public function testEsiRequest_success_numericResponse(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('1234567.89');
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345/wallet');

        self::assertSame(['body' => 1234567.89], $result);
    }

    #[Test]
    public function testEsiRequest_success_nullResponse(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        // Valid JSON "null" must be wrapped, not treated as a decode error.
        $stream->method('getContents')->willReturn('null');
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        $result = $this->tools->esiRequest(12345, '/characters/12345/wallet');

        self::assertSame(['body' => null], $result);
    }

    #[Test]
    public function testEsiRequest_invalidCharacterId(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character ID must be a positive integer');

        $this->tools->esiRequest(0, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_negativeCharacterId(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character ID must be a positive integer');

        $this->tools->esiRequest(-1, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_characterNotFound(): void
    {
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character not found');

        $this->tools->esiRequest(99999, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_invalidPath(): void
    {
        $character = $this->createCharacterWithToken(valid: true);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willThrowException(new RuntimeException(EsiClientInterface::ERROR_INVALID_ESI_PATH, 568422));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage(EsiClientInterface::ERROR_INVALID_ESI_PATH);

        $this->tools->esiRequest(12345, 'evil.com/characters/12345/');
    }

    #[Test]
    public function testEsiRequest_characterNotFoundInRequest(): void
    {
        $character = $this->createCharacterWithToken(valid: true);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willThrowException(new RuntimeException(EsiClientInterface::ERROR_CHARACTER_NOT_FOUND, 568420));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage(EsiClientInterface::ERROR_CHARACTER_NOT_FOUND);

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_forbidden(): void
    {
        $character = $this->createMock(Character::class);
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(false);
        $tools = new EsiTools(
            $this->repositoryFactory,
            $this->esiClient,
            $appAuth,
            $this->storage,
        );

        $this->esiClient
            ->expects(self::never())
            ->method('request');

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Forbidden');

        $tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_errorLimitReached(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->storage
            ->method('get')
            ->willReturnCallback(
                fn(string $key) => $key === Variables::ESI_ERROR_LIMIT
                    ? (string) json_encode(new EsiErrorLimit(time(), 10, 60))
                    : '',
            );

        $this->esiClient
            ->expects(self::never())
            ->method('request');

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Maximum permissible ESI error limit reached. Retry after ');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_rateLimitGroupReached(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->storage
            ->method('get')
            ->willReturnCallback(
                fn(string $key) => $key === Variables::ESI_RATE_LIMIT
                    ? EsiRateLimit::toJson([
                        'char-detail:12345' => new EsiRateLimit('char-detail', '600/15m', 100, 2, time() - 3),
                    ])
                    : '',
            );

        $this->esiClient
            ->expects(self::never())
            ->method('request');

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage(
            "Maximum permissible ESI rate limit reached for group 'char-detail'. Retry after ",
        );

        $this->tools->esiRequest(12345, '/characters/12345/roles');
    }

    #[Test]
    public function testEsiRequest_noValidToken(): void
    {
        $character = $this->createCharacterWithToken(valid: false);
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character has no valid ESI token for the default login');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_noTokenAtAll(): void
    {
        $character = $this->createMock(Character::class);
        $character->method('getPlayer')->willReturn($this->createPlayer(7));
        $character->expects(self::once())
            ->method('getEsiToken')
            ->with(EveLogin::NAME_DEFAULT)
            ->willReturn(null);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character has no valid ESI token for the default login');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_clientException(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $exception = new ConnectException('Connection refused', $this->createMock(Request::class));

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($this->createMock(ResponseInterface::class))
            ->willThrowException($exception);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('ESI request failed: Connection refused');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_serverError(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('Internal Server Error');
        $response->method('getStatusCode')->willReturn(500);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('ESI error (500): Internal Server Error');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_clientError(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('Not found');
        $response->method('getStatusCode')->willReturn(404);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('ESI error (404): Not found');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_error_withRetryAfter(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('Too many requests');
        $response->method('getStatusCode')->willReturn(429);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')
            ->willReturnCallback(fn(string $headerName) => $headerName === EsiClient::HEADER_RETRY_AFTER ? ['60'] : []);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('ESI error (429): Too many requests Retry After 60 seconds.');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_invalidJsonResponse(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('not valid json {{{');
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Failed to decode body.');

        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_emptyBodyResponse(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn('');
        $response->method('getStatusCode')->willReturn(204);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->expects(self::once())
            ->method('request')
            ->willReturn($response);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Failed to decode body.');

        // Empty body should fail to decode
        $this->tools->esiRequest(12345, '/characters/12345');
    }

    #[Test]
    public function testEsiRequest_outputSchemaValidationViaCallToolHandler(): void
    {
        $character = $this->createCharacterWithToken(valid: true);
        $response = $this->createMock(ResponseInterface::class);
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn(json_encode(['result' => 'data']));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($stream);
        $response->method('getHeader')->willReturn([]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $this->esiClient
            ->method('request')
            ->willReturn($response);

        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(EsiTools::class, 'esiRequest');
        $attributes = $reflection->getAttributes(McpTool::class);
        self::assertNotEmpty($attributes, 'esiRequest has no McpTool attribute');
        $toolAttribute = $attributes[0]->newInstance();
        self::assertNotNull($toolAttribute->outputSchema, 'esiRequest has no outputSchema');

        // Build a registry with the tool registered
        $registry = new Registry(logger: new NullLogger());
        $tool = new Tool(
            name: 'esi_request',
            title: null,
            inputSchema: ['type' => 'object', 'properties' => []],
            description: null,
            annotations: null,
            outputSchema: $toolAttribute->outputSchema,
        );
        $registry->registerTool($tool, [$this->tools, 'esiRequest']);

        // Create the CallToolHandler and invoke it
        $handler = new CallToolHandler(
            registry: $registry,
            referenceHandler: new ReferenceHandler(),
            logger: new NullLogger(),
        );

        $request = (new CallToolRequest('esi_request', [
            'characterId' => 12345,
            'path' => '/characters/12345',
        ]))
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

    private function createCharacterWithToken(bool $valid): Character
    {
        $character = $this->createMock(Character::class);
        $character->method('getPlayer')->willReturn($this->createPlayer(8));
        $token = $this->createMock(EsiToken::class);
        $token->method('getValidToken')->willReturn($valid);
        $character->expects(self::once())
            ->method('getEsiToken')
            ->with(EveLogin::NAME_DEFAULT)
            ->willReturn($token);
        return $character;
    }

    private function createPlayer(int $id): Player
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn($id);
        return $player;
    }

    private function createCharacterRepository(?Character $character): CharacterRepository
    {
        $repository = $this->createMock(CharacterRepository::class);
        $repository->expects(self::once())
            ->method('find')
            ->willReturn($character);
        return $repository;
    }
}
