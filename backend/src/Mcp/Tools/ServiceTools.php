<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Exception\ToolCallException;
use Neucore\Data\ServiceAccount;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Service\PluginLoader;

class ServiceTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly PluginLoader $pluginLoader,
        private readonly AppAuth $appAuth,
    ) {}

    /**
     * @param int $playerId The Neucore player ID
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_service_accounts',
        description: 'Get all service accounts from active Neucore plugins for a player.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'serviceId' => ['type' => 'integer'],
                    'se.envrviceName' => ['type' => 'string'],
                    'playerId' => ['type' => 'integer'],
                    'characterId' => ['type' => 'integer'],
                    'username' => ['type' => 'string'],
                    'status' => ['type' => ['string', 'null']],
                    'name' => ['type' => ['string', 'null']],
                ],
                'required' => ['serviceId', 'serviceName', 'playerId', 'characterId', 'username', 'status', 'name'],
            ],
        ],
    )]
    public function getServiceAccounts(int $playerId): array
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find($playerId);
        if ($player === null) {
            throw new ToolCallException('Player not found');
        }

        if (!$this->appAuth->isPlayerAllowed($playerId)) {
            throw new ToolCallException('Forbidden');
        }

        $accounts = $this->pluginLoader->getActiveServiceAccounts($player, true);

        return array_map(fn(ServiceAccount $account) => $account->jsonSerialize(), $accounts);
    }
}
