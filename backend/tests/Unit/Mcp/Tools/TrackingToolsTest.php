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
use Neucore\Entity\Corporation;
use Neucore\Entity\CorporationMember;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\TrackingTools;
use Neucore\Repository\CorporationMemberRepository;
use Neucore\Repository\CorporationRepository;
use Neucore\Service\AppAuth;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

class TrackingToolsTest extends TestCase
{
    private TrackingTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);

        // The app has no corporation restriction by default.
        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isCorporationAllowed')->willReturn(true);

        $this->tools = new TrackingTools(
            $this->repositoryFactory,
            $appAuth,
        );
    }

    #[Test]
    public function testGetMemberTracking_success_noFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);
        $member1 = $this->createMock(CorporationMember::class);
        $member2 = $this->createMock(CorporationMember::class);
        $member1->method('jsonSerialize')->willReturn(['id' => 1, 'name' => 'Member 1']);
        $member2->method('jsonSerialize')->willReturn(['id' => 2, 'name' => 'Member 2']);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([$member1, $member2]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100);

        self::assertCount(2, $result);
        self::assertSame('Member 1', $result[0]['name']);
    }

    #[Test]
    public function testGetMemberTracking_success_withActiveFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setActive')
            ->with(30);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['active' => 30]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withInactiveFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setInactive')
            ->with(90);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['inactive' => 90]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withAccountFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setAccount')
            ->with(true);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['account' => true]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withAccountFilterFalse(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setAccount')
            ->with(false);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['account' => false]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withAccountFilterNull(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::never())
            ->method('setAccount');
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['account' => null]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withTokenStatusFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setTokenStatus')
            ->with(1);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['tokenStatus' => 1]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withTokenChangedFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setTokenChanged')
            ->with(14);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['tokenChanged' => 14]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withMailCountFilter(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setMailCount')
            ->with(3);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, ['mailCount' => 3]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_success_withMultipleFilters(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('setActive')
            ->with(30);
        $repository->expects(self::once())
            ->method('setInactive')
            ->with(90);
        $repository->expects(self::once())
            ->method('setAccount')
            ->with(true);
        $repository->expects(self::once())
            ->method('setTokenStatus')
            ->with(1);
        $repository->expects(self::once())
            ->method('setTokenChanged')
            ->with(14);
        $repository->expects(self::once())
            ->method('setMailCount')
            ->with(3);
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, [
            'active' => 30,
            'inactive' => 90,
            'account' => true,
            'tokenStatus' => 1,
            'tokenChanged' => 14,
            'mailCount' => 3,
        ]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_corporationNotFound(): void
    {
        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository(null));

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::never())
            ->method('resetCriteria');
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Corporation not found');

        $this->tools->getMemberTracking(99999);
    }

    #[Test]
    public function testGetMemberTracking_forbidden(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::never())
            ->method('resetCriteria');

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isCorporationAllowed')->willReturn(false);
        $tools = new TrackingTools(
            $this->repositoryFactory,
            $appAuth,
        );

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Forbidden');

        $tools->getMemberTracking(100);
    }

    #[Test]
    public function testGetMemberTracking_emptyFilterDoesNotSetCriteria(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::never())
            ->method('setActive');
        $repository->expects(self::never())
            ->method('setInactive');
        $repository->expects(self::never())
            ->method('setAccount');
        $repository->expects(self::never())
            ->method('setTokenStatus');
        $repository->expects(self::never())
            ->method('setTokenChanged');
        $repository->expects(self::never())
            ->method('setMailCount');
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_zeroValuesIgnored(): void
    {
        $corporation = $this->createMock(Corporation::class);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        // 0 values should be treated as falsy and not set
        $repository->expects(self::never())
            ->method('setActive');
        $repository->expects(self::never())
            ->method('setInactive');
        $repository->expects(self::never())
            ->method('setTokenStatus');
        $repository->expects(self::never())
            ->method('setTokenChanged');
        $repository->expects(self::never())
            ->method('setMailCount');
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100, [
            'active' => 0,
            'inactive' => 0,
            'tokenStatus' => 0,
            'tokenChanged' => 0,
            'mailCount' => 0,
        ]);

        self::assertEmpty($result);
    }

    #[Test]
    public function testGetMemberTracking_resultsSerialized(): void
    {
        $corporation = $this->createMock(Corporation::class);
        $member1 = $this->createMock(CorporationMember::class);
        $member2 = $this->createMock(CorporationMember::class);
        $member1->method('jsonSerialize')->willReturn(['id' => 1, 'name' => 'Member 1']);
        $member2->method('jsonSerialize')->willReturn(['id' => 2, 'name' => 'Member 2']);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->expects(self::once())
            ->method('resetCriteria');
        $repository->expects(self::once())
            ->method('findMatching')
            ->with(100)
            ->willReturn([$member1, $member2]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        $result = $this->tools->getMemberTracking(100);

        self::assertSame([
            ['id' => 1, 'name' => 'Member 1'],
            ['id' => 2, 'name' => 'Member 2'],
        ], $result);
    }

    #[Test]
    public function testGetMemberTracking_outputSchemaValidationViaCallToolHandler(): void
    {
        $corporation = $this->createMock(Corporation::class);
        $member = $this->createMock(CorporationMember::class);
        // Fully populated data covering every field of the output schema,
        // so the schema validation exercises the complete schema.
        $member->method('jsonSerialize')->willReturn([
            'id' => 1,
            'name' => 'Member 1',
            'location' => [
                'id' => 30000142,
                'category' => 'station',
                'name' => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant',
            ],
            'logoffDate' => '2026-12-30T12:00:00Z',
            'logonDate' => '2026-12-30T10:00:00Z',
            'shipType' => [
                'id' => 587,
                'name' => 'Retribution',
            ],
            'startDate' => '2020-01-01T00:00:00Z',
            'missingCharacterMailSentDate' => '2026-12-01T00:00:00Z',
            'missingCharacterMailSentResult' => 'success',
            'missingCharacterMailSentNumber' => 2,
            'character' => [
                'id' => 123,
                'name' => 'Char 1',
                'main' => true,
                'created' => '2020-01-01T00:00:00Z',
                'lastUpdate' => '2026-12-30T00:00:00Z',
                'validToken' => null,
                'validTokenTime' => null,
                'tokenLastChecked' => null,
            ],
            'player' => [
                'id' => 456,
                'name' => 'Player 1',
            ],
        ]);

        $repository = $this->createMock(CorporationMemberRepository::class);
        $repository->method('resetCriteria');
        $repository->method('findMatching')->willReturn([$member]);

        $this->repositoryFactory
            ->method('getCorporationRepository')
            ->willReturn($this->createCorporationRepository($corporation));
        $this->repositoryFactory
            ->method('getCorporationMemberRepository')
            ->willReturn($repository);

        // Extract outputSchema from the McpTool attribute
        $reflection = new \ReflectionMethod(TrackingTools::class, 'getMemberTracking');
        $attributes = $reflection->getAttributes(McpTool::class);
        self::assertNotEmpty($attributes, 'getMemberTracking has no McpTool attribute');
        $toolAttribute = $attributes[0]->newInstance();
        self::assertNotNull($toolAttribute->outputSchema, 'getMemberTracking has no outputSchema');

        // Build a registry with the tool registered
        $registry = new Registry(logger: new NullLogger());
        $tool = new Tool(
            name: 'get_member_tracking',
            title: null,
            inputSchema: ['type' => 'object', 'properties' => []],
            description: null,
            annotations: null,
            outputSchema: $toolAttribute->outputSchema,
        );
        $registry->registerTool($tool, [$this->tools, 'getMemberTracking']);

        // Create the CallToolHandler and invoke it
        $handler = new CallToolHandler(
            registry: $registry,
            referenceHandler: new ReferenceHandler(),
            logger: new NullLogger(),
        );

        $request = (new CallToolRequest('get_member_tracking', ['corporationId' => 100]))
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

    private function createCorporationRepository(?Corporation $corporation): CorporationRepository
    {
        $repository = $this->createMock(CorporationRepository::class);
        $repository->method('find')->willReturn($corporation);
        return $repository;
    }
}
