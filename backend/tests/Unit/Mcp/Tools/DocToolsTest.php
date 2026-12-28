<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Mcp\Exception\ToolCallException;
use Neucore\Mcp\Resources\DocResources;
use Neucore\Mcp\Tools\DocTools;
use PHPUnit\Framework\TestCase;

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
}
