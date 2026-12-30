<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Exception\ToolCallException;
use Neucore\Entity\Group;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;

class GroupTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly AppAuth $appAuth,
    ) {}

    /**
     * @param int $playerId The Neucore player ID
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_groups',
        description: 'Get groups a player belongs to.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ],
                'required' => ['id', 'name'],
            ],
        ],
    )]
    public function getGroups(int $playerId): array
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find($playerId);
        if ($player === null) {
            throw new ToolCallException('Player not found');
        }

        if (!$this->appAuth->isPlayerAllowed($playerId)) {
            throw new ToolCallException('Forbidden');
        }

        $app = $this->appAuth->getCurrentApp();
        if ($app === null) {
            // This should not happen, isPlayerAllowed() requires an app.
            throw new ToolCallException('Forbidden');
        }

        // Only groups that are assigned to the app are returned (same as the REST endpoint).
        $appGroupIds = [];
        foreach ($app->getGroups() as $appGroup) {
            $appGroupIds[] = $appGroup->getId();
        }
        $groups = array_values(array_filter(
            $player->getGroups(),
            fn(Group $group) => in_array($group->getId(), $appGroupIds, true),
        ));

        return array_map(fn(Group $group) => $group->jsonSerialize(true), $groups);
    }

    /**
     * @param int $groupId The group ID
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_group_members',
        description: 'Get all players that belong to a group.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                ],
                'required' => ['id', 'name'],
            ],
        ],
    )]
    public function getGroupMembers(int $groupId): array
    {
        $group = $this->repositoryFactory->getGroupRepository()->find($groupId);
        if ($group === null || !$this->isGroupAssignedToApp($group)) {
            throw new ToolCallException('Group not found');
        }

        $players = $group->getPlayers();
        $players = $this->appAuth->filterAllowedPlayers($players);

        return array_map(fn(Player $player) => [
            'id' => $player->getId(),
            'name' => $player->getName(),
        ], $players);
    }

    /**
     * Checks if the group is assigned to the app, same as the REST endpoint.
     */
    private function isGroupAssignedToApp(Group $group): bool
    {
        $app = $this->appAuth->getCurrentApp();
        if ($app === null) {
            return false;
        }

        foreach ($app->getGroups() as $appGroup) {
            if ($appGroup->getId() === $group->getId()) {
                return true;
            }
        }

        return false;
    }
}
