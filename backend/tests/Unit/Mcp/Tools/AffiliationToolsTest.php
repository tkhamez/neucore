<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Mcp\Exception\ToolCallException;
use Neucore\Entity\Alliance;
use Neucore\Entity\Corporation;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\AffiliationTools;
use Neucore\Repository\AllianceRepository;
use Neucore\Repository\CorporationRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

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
