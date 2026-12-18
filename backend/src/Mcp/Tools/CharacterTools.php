<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Util\Database;

class CharacterTools
{
    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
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
        $qb->andWhere("p.name LIKE :name ESCAPE '\'")
           ->setParameter('name', '%' . Database::escapeForLike($name) . '%');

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
        $qb->andWhere("c.name LIKE :name ESCAPE '\'")
           ->setParameter('name', '%' . Database::escapeForLike($name) . '%');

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
            . 'if it is available on Neucore.',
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
}
