<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\RateLimitTools;
use Neucore\Repository\SystemVariableRepository;
use Neucore\Service\Config;
use Neucore\Service\RateLimitState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RateLimitToolsTest extends TestCase
{
    private RateLimitTools $tools;

    private SystemVariableRepository&MockObject $systemVariableRepository;

    private RateLimitState&MockObject $rateLimitState;

    /** @var array{max: int, time: int} */
    private array $ipLimit = ['max' => 0, 'time' => 0];

    protected function setUp(): void
    {
        $this->ipLimit = ['max' => 0, 'time' => 0];

        $repositoryFactory = $this->createMock(RepositoryFactory::class);
        $this->systemVariableRepository = $this->createMock(SystemVariableRepository::class);
        $repositoryFactory
            ->method('getSystemVariableRepository')
            ->willReturn($this->systemVariableRepository);
        $this->rateLimitState = $this->createMock(RateLimitState::class);
        $config = $this->createMock(Config::class);
        $config->method('offsetGet')->willReturnCallback(
            fn(string $key) => $key === 'rate_limit' ? $this->ipLimit : null,
        );

        $this->tools = new RateLimitTools(
            $repositoryFactory,
            $this->rateLimitState,
            $config,
        );
    }

    #[Test]
    public function testGetRateLimits_appConfiguredAndActive(): void
    {
        $this->givenConfig('1000', '60', '1');
        $this->givenState(['remain' => 42, 'reset' => 12.5]);

        $result = $this->tools->getRateLimits();

        self::assertSame([
            'app' => [
                'configured' => true,
                'active' => true,
                'max_requests_per_window' => 1000,
                'window_seconds' => 60,
                'remain' => 42,
                'reset_seconds' => 12.5,
            ],
            'ip' => [
                'configured' => false,
                'max_requests_per_window' => null,
                'window_seconds' => null,
                'remain' => null,
                'reset_seconds' => null,
            ],
            'effective' => [
                'remain' => 42,
                'reset_seconds' => 12.5,
            ],
        ], $result);
    }

    #[Test]
    public function testGetRateLimits_appInactive(): void
    {
        $this->givenConfig('1000', '60', '0');
        $this->givenState(['remain' => 10, 'reset' => 30.0]);

        $result = $this->tools->getRateLimits();

        self::assertTrue($result['app']['configured']);
        self::assertFalse($result['app']['active']);
        self::assertSame(1000, $result['app']['max_requests_per_window']);
        self::assertSame(60, $result['app']['window_seconds']);
        self::assertSame(10, $result['app']['remain']);
        self::assertSame(30.0, $result['app']['reset_seconds']);
    }

    #[Test]
    public function testGetRateLimits_appNotConfigured(): void
    {
        $this->systemVariableRepository->method('find')->willReturn(null);
        $this->givenIpLimit(200, 60);
        $this->rateLimitState
            ->method('getApp')->willReturn(['remain' => 99, 'reset' => 1.0]);
        $this->rateLimitState
            ->method('getIp')->willReturn(['remain' => 7, 'reset' => 15.0]);
        $this->rateLimitState
            ->method('get')->willReturn(['remain' => 7, 'reset' => 15.0]);

        $result = $this->tools->getRateLimits();

        self::assertFalse($result['app']['configured']);
        self::assertFalse($result['app']['active']);
        self::assertNull($result['app']['max_requests_per_window']);
        self::assertNull($result['app']['remain']);
        self::assertNull($result['app']['reset_seconds']);
        self::assertTrue($result['ip']['configured']);
        self::assertSame(200, $result['ip']['max_requests_per_window']);
        self::assertSame(7, $result['ip']['remain']);
        self::assertSame(15.0, $result['effective']['reset_seconds']);
    }

    #[Test]
    public function testGetRateLimits_ipConfigured(): void
    {
        $this->givenConfig('1000', '60', '1');
        $this->givenIpLimit(100, 30);
        $this->rateLimitState
            ->method('getApp')->willReturn(['remain' => 500, 'reset' => 45.0]);
        $this->rateLimitState
            ->method('getIp')->willReturn(['remain' => 20, 'reset' => 10.0]);
        $this->rateLimitState
            ->method('get')->willReturn(['remain' => 20, 'reset' => 10.0]);

        $result = $this->tools->getRateLimits();

        self::assertTrue($result['ip']['configured']);
        self::assertSame(100, $result['ip']['max_requests_per_window']);
        self::assertSame(30, $result['ip']['window_seconds']);
        self::assertSame(20, $result['ip']['remain']);
        self::assertSame(10.0, $result['ip']['reset_seconds']);
        self::assertSame(20, $result['effective']['remain']);
    }

    #[Test]
    public function testGetRateLimits_effectiveIsStrictest(): void
    {
        $this->givenConfig('1000', '60', '1');
        $this->givenIpLimit(100, 30);
        $this->rateLimitState
            ->method('getApp')->willReturn(['remain' => 10, 'reset' => 5.0]);
        $this->rateLimitState
            ->method('getIp')->willReturn(['remain' => 20, 'reset' => 10.0]);
        $this->rateLimitState
            ->method('get')->willReturn(['remain' => 10, 'reset' => 5.0]);

        $result = $this->tools->getRateLimits();

        self::assertSame(10, $result['effective']['remain']);
        self::assertSame(5.0, $result['effective']['reset_seconds']);
    }

    #[Test]
    public function testGetRateLimits_zeroAppConfigIsNotConfigured(): void
    {
        $this->givenConfig('0', '60', '1');
        $this->givenState(['remain' => 5, 'reset' => 2.0]);

        $result = $this->tools->getRateLimits();

        self::assertFalse($result['app']['configured']);
        self::assertFalse($result['app']['active']);
        self::assertNull($result['app']['remain']);
        self::assertNull($result['app']['reset_seconds']);
    }

    #[Test]
    public function testGetRateLimits_noStateYet(): void
    {
        $this->givenConfig('1000', '60', '1');
        $this->givenIpLimit(100, 30);
        $this->givenState(['remain' => null, 'reset' => null]);

        $result = $this->tools->getRateLimits();

        self::assertTrue($result['app']['configured']);
        self::assertNull($result['app']['remain']);
        self::assertNull($result['ip']['remain']);
        self::assertNull($result['effective']['remain']);
        self::assertNull($result['effective']['reset_seconds']);
    }

    #[Test]
    public function testGetRateLimits_negativeAppConfigValuesAreAbsolut(): void
    {
        $this->givenConfig('-1000', '-60', '1');
        $this->givenState(['remain' => 42, 'reset' => 12.5]);

        $result = $this->tools->getRateLimits();

        self::assertSame(1000, $result['app']['max_requests_per_window']);
        self::assertSame(60, $result['app']['window_seconds']);
    }

    private function givenConfig(string $maxRequests, string $resetTime, string $active): void
    {
        $this->systemVariableRepository->method('find')
            ->willReturnCallback(function (string $name) use ($maxRequests, $resetTime, $active) {
                $values = [
                    SystemVariable::RATE_LIMIT_APP_MAX_REQUESTS => $maxRequests,
                    SystemVariable::RATE_LIMIT_APP_RESET_TIME => $resetTime,
                    SystemVariable::RATE_LIMIT_APP_ACTIVE => $active,
                ];
                if (!isset($values[$name])) {
                    return null;
                }
                $var = $this->createMock(SystemVariable::class);
                $var->method('getValue')->willReturn($values[$name]);
                return $var;
            });
    }

    private function givenIpLimit(int $max, int $time): void
    {
        $this->ipLimit = ['max' => $max, 'time' => $time];
    }

    /**
     * @param array<string, numeric|null> $state
     */
    private function givenState(array $state): void
    {
        $this->rateLimitState->method('getApp')->willReturn($state);
        $this->rateLimitState->method('getIp')->willReturn(['remain' => null, 'reset' => null]);
        $this->rateLimitState->method('get')->willReturn($state);
    }
}
