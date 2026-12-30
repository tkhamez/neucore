<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Exception\ToolCallException;
use Neucore\Mcp\Resources\DocResources;

/**
 * Single entry point for the documentation, for MCP clients that cannot use resources.
 * The documentation itself is provided as resources (neucore://doc/*) by DocResources.
 */
class DocTools
{
    /**
     * Available documentation topics with their metadata.
     *
     * @var array<string, array{title: string, description: string, resource: string}>
     */
    private const TOPICS = [
        'esi' => [
            'title' => DocResources::TITLE_ESI,
            'description' => DocResources::DESC_ESI,
            'resource' => 'neucore://doc/esi',
        ],
        'esi-rate-limits' => [
            'title' => DocResources::TITLE_ESI_RATE_LIMITS,
            'description' => DocResources::DESC_ESI_RATE_LIMITS,
            'resource' => 'neucore://doc/esi-rate-limits',
        ],
        'esi-pagination' => [
            'title' => DocResources::TITLE_ESI_PAGINATION,
            'description' => DocResources::DESC_ESI_PAGINATION,
            'resource' => 'neucore://doc/esi-pagination',
        ],
        'esi-assets' => [
            'title' => DocResources::TITLE_ESI_ASSETS,
            'description' => DocResources::DESC_ESI_ASSETS,
            'resource' => 'neucore://doc/esi-assets',
        ],
        'sde' => [
            'title' => DocResources::TITLE_SDE,
            'description' => DocResources::DESC_SDE,
            'resource' => 'neucore://doc/sde',
        ],
        'global-rate-limits' => [
            'title' => DocResources::TITLE_GLOBAL_RATE_LIMITS,
            'description' => DocResources::DESC_GLOBAL_RATE_LIMITS,
            'resource' => 'neucore://doc/global-rate-limits',
        ],
    ];

    private DocResources $resources;

    public function __construct()
    {
        $this->resources = new DocResources();
    }

    /**
     * @param string|null $topic Topic key of the documentation; omit for an overview of all topics.
     *        Available topics: esi, esi-rate-limits, esi-pagination, esi-assets, sde, global-rate-limits
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_documentation',
        description: 'Documentation for this server and the EVE API (ESI overview, ESI rate limits, ESI pagination, '
        . 'ESI asset lists, Static Data Export (SDE), Neucore API rate limits). Call without topic for an '
        . 'overview of all topics, or with a topic key for the full documentation of that topic. The same '
        . 'documentation is available as MCP resources under neucore://doc/.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'object',
            'description' => 'Documentation overview (when called without topic) or full documentation content (when called with a topic). The structure varies depending on the topic.',
        ],
    )]
    public function getDocumentation(?string $topic = null): array
    {
        if ($topic === null) {
            return [
                'description' => 'Available documentation topics. Call get_documentation with a topic key '
                    . 'to get the full documentation of that topic.',
                'topics' => self::TOPICS,
            ];
        }

        return match ($topic) {
            'esi' => $this->resources->esi(),
            'esi-rate-limits' => $this->resources->esiRateLimits(),
            'esi-pagination' => $this->resources->esiPagination(),
            'esi-assets' => $this->resources->esiAssets(),
            'sde' => $this->resources->sde(),
            'global-rate-limits' => $this->resources->globalRateLimits(),
            default => throw new ToolCallException(sprintf(
                'Unknown documentation topic "%s". Available topics: %s.',
                $topic,
                implode(', ', array_keys(self::TOPICS)),
            )),
        };
    }
}
