<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\Config;
use Neucore\Service\RateLimitState;

class RateLimitTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly RateLimitState $rateLimitState,
        private readonly Config $config,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    #[McpTool(
        name: 'get_rate_limits',
        description: 'Get the current Neucore API rate limit status: remaining requests and reset '
            . 'countdown for the app-level limit, the IP-level limit and the effective limit '
            . '(the strictest of both). The counters already include the request that serves '
            . 'this tool call. Use this to plan bulk operations (e.g. multi-page ESI fetches) '
            . 'instead of hitting a limit mid-batch. Null means the limit is not configured '
            . 'or not currently tracked.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'object',
            'properties' => [
                'app' => [
                    'type' => 'object',
                    'properties' => [
                        'configured' => ['type' => 'boolean'],
                        'active' => ['type' => 'boolean'],
                        'max_requests_per_window' => ['type' => ['integer', 'null']],
                        'window_seconds' => ['type' => ['integer', 'null']],
                        'remain' => ['type' => ['integer', 'null']],
                        'reset_seconds' => ['type' => ['number', 'null']],
                    ],
                    'required' => ['configured', 'active', 'max_requests_per_window', 'window_seconds', 'remain', 'reset_seconds'],
                ],
                'ip' => [
                    'type' => 'object',
                    'properties' => [
                        'configured' => ['type' => 'boolean'],
                        'max_requests_per_window' => ['type' => ['integer', 'null']],
                        'window_seconds' => ['type' => ['integer', 'null']],
                        'remain' => ['type' => ['integer', 'null']],
                        'reset_seconds' => ['type' => ['number', 'null']],
                    ],
                    'required' => ['configured', 'max_requests_per_window', 'window_seconds', 'remain', 'reset_seconds'],
                ],
                'effective' => [
                    'type' => 'object',
                    'properties' => [
                        'remain' => ['type' => ['integer', 'null']],
                        'reset_seconds' => ['type' => ['number', 'null']],
                    ],
                    'required' => ['remain', 'reset_seconds'],
                ],
            ],
            'required' => ['app', 'ip', 'effective'],
        ],
    )]
    public function getRateLimits(): array
    {
        $sysRepo = $this->repositoryFactory->getSystemVariableRepository();

        $maxRequestsVar = $sysRepo->find(SystemVariable::RATE_LIMIT_APP_MAX_REQUESTS);
        $resetTimeVar = $sysRepo->find(SystemVariable::RATE_LIMIT_APP_RESET_TIME);
        $activeVar = $sysRepo->find(SystemVariable::RATE_LIMIT_APP_ACTIVE);

        $appMax = $maxRequestsVar ? abs((int) $maxRequestsVar->getValue()) : 0;
        $appWindow = $resetTimeVar ? abs((int) $resetTimeVar->getValue()) : 0;
        $appActive = $activeVar !== null && $activeVar->getValue();
        $appConfigured = $appMax > 0 && $appWindow > 0;

        $ipLimit = $this->config['rate_limit'];
        $ipMax = (int) ($ipLimit['max'] ?? 0);
        $ipWindow = (int) ($ipLimit['time'] ?? 0);
        $ipConfigured = $ipMax > 0 && $ipWindow > 0;

        $app = $this->rateLimitState->getApp();
        $ip = $this->rateLimitState->getIp();
        $effective = $this->rateLimitState->get();

        return [
            'app' => [
                'configured' => $appConfigured,
                'active' => $appConfigured && $appActive,
                'max_requests_per_window' => $appConfigured ? $appMax : null,
                'window_seconds' => $appConfigured ? $appWindow : null,
                'remain' => $appConfigured ? $app['remain'] : null,
                'reset_seconds' => $appConfigured ? $app['reset'] : null,
            ],
            'ip' => [
                'configured' => $ipConfigured,
                'max_requests_per_window' => $ipConfigured ? $ipMax : null,
                'window_seconds' => $ipConfigured ? $ipWindow : null,
                'remain' => $ipConfigured ? $ip['remain'] : null,
                'reset_seconds' => $ipConfigured ? $ip['reset'] : null,
            ],
            'effective' => [
                'remain' => $effective['remain'],
                'reset_seconds' => $effective['reset'],
            ],
        ];
    }
}
