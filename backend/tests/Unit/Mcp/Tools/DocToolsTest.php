<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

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

    public function testEsiDelegatesToResource(): void
    {
        self::assertSame($this->docResources->esi(), $this->docTools->esi());
    }

    public function testGlobalRateLimitsDelegatesToResource(): void
    {
        $toolData = $this->docTools->globalRateLimits();
        $resourceData = $this->docResources->globalRateLimits();
        self::assertSame($resourceData, $toolData);
    }

    public function testEsiRateLimitsDelegatesToResource(): void
    {
        self::assertSame($this->docResources->esiRateLimits(), $this->docTools->esiRateLimits());
    }

    public function testEsiPaginationDelegatesToResource(): void
    {
        self::assertSame($this->docResources->esiPagination(), $this->docTools->esiPagination());
    }

    public function testEsiAssetsDelegatesToResource(): void
    {
        self::assertSame($this->docResources->esiAssets(), $this->docTools->esiAssets());
    }

    public function testSdeDelegatesToResource(): void
    {
        self::assertSame($this->docResources->sde(), $this->docTools->sde());
    }
}
