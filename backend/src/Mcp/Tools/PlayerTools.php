<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Neucore\Data\ServiceAccount;
use Neucore\Entity\Character;
use Neucore\Entity\Group;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Service\PluginService;

class PlayerTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly PluginService $pluginService,
        private readonly AppAuth $appAuth,
    ) {}

    /**
     * @param int $playerId The Neucore player ID
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_player',
        description: 'Get a player (Neucore account) with all characters that they added '
            . '(including their corporation and its alliance) and Neucore their groups.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function getPlayer(int $playerId): array
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find($playerId);
        if ($player === null) {
            throw new ToolCallException('Player not found');
        }

        if (!$this->appAuth->isPlayerAllowed($playerId)) {
            throw new ToolCallException('Forbidden');
        }

        return $player->jsonSerialize(withoutInternalInfo: true);
    }

    /**
     * @param string $name The player name to search for (minimum 3 characters)
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'find_players',
        description: 'Find players (Neucore accounts) by their name '
            . '(which usually matches their main character\'s name). '
            . 'Returns the Neucore player ID and name for each player found.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function findPlayers(string $name): array
    {
        if (mb_strlen($name) < 3) {
            throw new ToolCallException('Name must be at least 3 characters long');
        }

        $repository = $this->repositoryFactory->getPlayerRepository();
        $qb = $repository->createQueryBuilder('p');
        $qb->andWhere('p.name LIKE :name')
           ->setParameter('name', '%' . $name . '%');

        $players = $qb->getQuery()->getResult();
        $players = $this->appAuth->filterAllowedPlayers($players);

        return array_map(fn(Player $player) => $player->jsonSerialize(true), $players);
    }

    /**
     * @param string $name The character name to search for (minimum 3 characters)
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'find_characters',
        description: 'Find characters that were added to Neucore by their name. Returns the '
            . 'character ID and name and the Neucore player ID for each character found.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function findCharacters(string $name): array
    {
        if (mb_strlen($name) < 3) {
            throw new ToolCallException('Name must be at least 3 characters long');
        }

        $repository = $this->repositoryFactory->getCharacterRepository();
        $qb = $repository->createQueryBuilder('c');
        $qb->andWhere('c.name LIKE :name')
           ->setParameter('name', '%' . $name . '%');

        $characters = $qb->getQuery()->getResult();
        $characters = $this->appAuth->filterAllowedCharacters($characters);

        return array_map(
            fn(Character $character) => $character->jsonSerialize(true, withPlayerId: true),
            $characters,
        );
    }

    /**
     * @param int $characterId The character ID
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_character',
        description: 'Get a character with their ID and name, '
            . 'their corporation and its alliance and the Neucore player ID, '
            . ' if it is available on Neucore.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
    )]
    public function getCharacter(int $characterId): array
    {
        $character = $this->repositoryFactory->getCharacterRepository()->find($characterId);
        if ($character === null) {
            throw new ToolCallException('Character not found');
        }

        if (!$this->appAuth->isPlayerAllowed($character->getPlayer()->getId())) {
            throw new ToolCallException('Forbidden');
        }

        return $character->jsonSerialize(true, withPlayerId: true);
    }

    /**
     * @param int $corporationId The corporation ID
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_corporation',
        description: 'Get a corporation with its alliance, if it is available on Neucore.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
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
    )]
    public function getAlliance(int $allianceId): array
    {
        $alliance = $this->repositoryFactory->getAllianceRepository()->find($allianceId);
        if ($alliance === null) {
            throw new ToolCallException('Alliance not found');
        }

        return $alliance->jsonSerialize();
    }

    /**
     * @param int $playerId The Neucore player ID
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_groups',
        description: 'Get groups a player belongs to.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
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
     * @param int $playerId The Neucore player ID
     * @return array<string, mixed>[]
     */
    #[McpTool(
        name: 'get_service_accounts',
        description: 'Get all service accounts from active Neucore plugins for a player.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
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

        $accounts = $this->pluginService->getActiveServiceAccounts($player, true);

        return array_map(fn(ServiceAccount $account) => $account->jsonSerialize(), $accounts);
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
