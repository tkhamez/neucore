<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Exception\ToolCallException;
use Neucore\Factory\RepositoryFactory;

class AffiliationTools
{
    public const SCHEMA_CORPORATION = [
        'type' => 'object',
        'properties' => self::SCHEMA_CORPORATION_PROPERTIES,
        'required' => ['id', 'name', 'ticker'],
    ];

    public const SCHEMA_CORPORATION_NULLABLE = [
        'type' => ['object', 'null'],
        'properties' => self::SCHEMA_CORPORATION_PROPERTIES,
        'required' => ['id', 'name', 'ticker'],
    ];

    public const SCHEMA_ALLIANCE = [
        'type' => 'object',
        'properties' => self::SCHEMA_ALLIANCE_PROPERTIES,
        'required' => ['id', 'name', 'ticker'],
    ];

    public const SCHEMA_ALLIANCE_NULLABLE = [
        'type' => ['object', 'null'],
        'properties' => self::SCHEMA_ALLIANCE_PROPERTIES,
        'required' => ['id', 'name', 'ticker'],
    ];

    private const SCHEMA_CORPORATION_PROPERTIES = [
        'id' => ['type' => 'integer'],
        'name' => ['type' => 'string'],
        'ticker' => ['type' => 'string'],
        'alliance' => self::SCHEMA_ALLIANCE_NULLABLE,
    ];

    private const SCHEMA_ALLIANCE_PROPERTIES = [
        'id' => ['type' => 'integer'],
        'name' => ['type' => 'string'],
        'ticker' => ['type' => 'string'],
    ];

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
        outputSchema: self::SCHEMA_CORPORATION,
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
        outputSchema: self::SCHEMA_ALLIANCE,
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
