<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Schema\ToolAnnotations;
use Neucore\Mcp\Resources\DocResources;

class DocTools
{
    private DocResources $resources;

    public function __construct()
    {
        $this->resources = new DocResources();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_esi',
        title: DocResources::TITLE_ESI,
        description: DocResources::DESC_ESI,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function esi(): array
    {
        return $this->resources->esi();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_global_rate_limits',
        title: DocResources::TITLE_GLOBAL_RATE_LIMITS,
        description: DocResources::DESC_GLOBAL_RATE_LIMITS,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function globalRateLimits(): array
    {
        return $this->resources->globalRateLimits();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_esi_rate_limits',
        title: DocResources::TITLE_ESI_RATE_LIMITS,
        description: DocResources::DESC_ESI_RATE_LIMITS,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function esiRateLimits(): array
    {
        return $this->resources->esiRateLimits();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_esi_pagination',
        title: DocResources::TITLE_ESI_PAGINATION,
        description: DocResources::DESC_ESI_PAGINATION,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function esiPagination(): array
    {
        return $this->resources->esiPagination();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_esi_assets',
        title: DocResources::TITLE_ESI_ASSETS,
        description: DocResources::DESC_ESI_ASSETS,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function esiAssets(): array
    {
        return $this->resources->esiAssets();
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'doc_sde',
        title: DocResources::TITLE_SDE,
        description: DocResources::DESC_SDE,
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function sde(): array
    {
        return $this->resources->sde();
    }
}
