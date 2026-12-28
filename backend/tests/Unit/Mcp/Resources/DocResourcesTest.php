<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Resources;

use Neucore\Mcp\Resources\DocResources;
use PHPUnit\Framework\TestCase;

class DocResourcesTest extends TestCase
{
    private DocResources $docResources;

    protected function setUp(): void
    {
        $this->docResources = new DocResources();
    }

    public function testEsi(): void
    {
        $data = $this->docResources->esi();

        self::assertSame('https://developers.eveonline.com/docs/services/esi/overview/', $data['documentation']);
        self::assertArrayHasKey('authentication', $data);
        self::assertArrayHasKey('openapi', $data);
        self::assertArrayHasKey('related_documentation', $data);
        self::assertSame('neucore://doc/sde', $data['related_documentation']['sde']);
    }

    public function testGlobalRateLimits(): void
    {
        $data = $this->docResources->globalRateLimits();

        self::assertArrayHasKey('headers', $data);
        self::assertArrayHasKey('location', $data);
        self::assertArrayHasKey('description', $data);
        self::assertArrayHasKey('calculation', $data);
    }

    public function testEsiRateLimits(): void
    {
        $data = $this->docResources->esiRateLimits();

        self::assertArrayHasKey('new_rate_limits', $data);
        self::assertArrayHasKey('legacy_rate_limits', $data);
        self::assertArrayHasKey('advice', $data);
    }

    public function testEsiPagination(): void
    {
        $data = $this->docResources->esiPagination();

        self::assertArrayHasKey('location', $data);
        self::assertArrayHasKey('offset_based', $data);
        self::assertArrayHasKey('token_based', $data);
    }

    public function testSde(): void
    {
        $data = $this->docResources->sde();

        self::assertSame('https://sde.evetech.net/tranquility/latest', $data['base_url']);
    }

    public function testEsiAssets(): void
    {
        $data = $this->docResources->esiAssets();

        self::assertArrayHasKey('static_data', $data);
        self::assertArrayHasKey('endpoint', $data);
        self::assertArrayHasKey('response_schema', $data);
        self::assertArrayHasKey('build_algorithm', $data);
        self::assertArrayHasKey('chain_walk', $data);
        self::assertArrayHasKey('location_flag_decoding', $data);
        self::assertArrayHasKey('asset_safety', $data);
        self::assertArrayHasKey('classification', $data);
        self::assertArrayHasKey('final_locations', $data);
        self::assertArrayHasKey('related_endpoints', $data);
    }
}
