<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Neucore\Factory\RepositoryFactory;

class AffiliationTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
    ) {}

    /**
     * @param int $corporationId The corporation ID
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_corporation',
        description: 'Get a corporation with its alliance, if it is available on Neucore.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: ['type' => 'object'],
    )]
    public function getCorporation(int $corporationId): array
    {
        $corporation = $this->repositoryFactory->getCorporationRepository()->find($corporationId);
        if ($corporation === null) {
            throw new ToolCallException('Corporation not found');
        }

        return $corporation->jsonSerialize();
    }

    /**
     * @param int $allianceId The alliance ID
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_alliance',
        description: 'Get an alliance, if it is available on Neucore.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: ['type' => 'object'],
    )]
    public function getAlliance(int $allianceId): array
    {
        $alliance = $this->repositoryFactory->getAllianceRepository()->find($allianceId);
        if ($alliance === null) {
            throw new ToolCallException('Alliance not found');
        }

        return $alliance->jsonSerialize();
    }
}
