<?php

declare(strict_types=1);

namespace Neucore\Mcp\Tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Service\CursorPager;
use Neucore\Util\Database;

class CharacterTools
{
    private const SCHEMA_CHARACTER_SHORT = [
        'type' => 'object',
        'properties' => [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'corporation' => AffiliationTools::SCHEMA_CORPORATION_NULLABLE,
            'playerId' => ['type' => 'integer'],
        ],
        'required' => ['id', 'name'],
    ];

    public function __construct(
        private readonly RepositoryFactory $repositoryFactory,
        private readonly AppAuth $appAuth,
        private readonly CursorPager $pager,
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
        outputSchema: [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'characters' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'main' => ['type' => 'boolean'],
                            'created' => ['type' => ['string', 'null']],
                            'lastUpdate' => ['type' => ['string', 'null']],
                            'validToken' => ['type' => 'boolean'],
                            'validTokenTime' => ['type' => ['string', 'null']],
                            'tokenLastChecked' => ['type' => ['string', 'null']],
                            'corporation' => AffiliationTools::SCHEMA_CORPORATION_NULLABLE,
                        ],
                        'required' => ['id', 'name'],
                    ],
                ],
                'groups' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'description' => ['type' => ['string', 'null']],
                            'visibility' => ['type' => 'integer'],
                            'autoAccept' => ['type' => 'boolean'],
                            'isDefault' => ['type' => 'boolean'],
                            'isAutoManaged' => ['type' => 'boolean'],
                        ],
                        'required' => ['id', 'name'],
                    ],
                ],
            ],
            'required' => ['id', 'name'],
        ],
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
     * @param string|null $cursor The nextCursor of a previous page
     * @param int $limit The maximum number of players per page (1–100, default 20)
     * @return array{items: array<string, mixed>[], nextCursor: string|null}
     */
    #[McpTool(
        name: 'find_players',
        description: 'Find players (Neucore accounts) by their name '
            . '(which usually matches their main character\'s name). '
            . 'Returns the Neucore player ID and name for each player found. '
            . 'The result is paginated: pass the returned nextCursor as cursor '
            . 'to get the next page. nextCursor is null when there are no more results.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'object',
            'properties' => [
                'items' => [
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
                'nextCursor' => ['type' => ['string', 'null']],
            ],
            'required' => ['items', 'nextCursor'],
        ],
    )]
    public function findPlayers(
        string $name,
        ?string $cursor = null,
        #[Schema(minimum: 1, maximum: CursorPager::MAX_LIMIT)]
        int $limit = 20,
    ): array {
        if (mb_strlen($name) < 3) {
            throw new ToolCallException('Name must be at least 3 characters long');
        }

        try {
            $result = $this->pager->paginate(
                $cursor,
                $limit,
                fn(int $afterId, int $batchSize): array => $this->fetchPlayerBatch($name, $afterId, $batchSize),
                $this->filterAllowedPlayersKeyed(...),
            );
        } catch (\InvalidArgumentException|\JsonException $e) {
            throw new ToolCallException($e->getMessage());
        }

        return [
            'items' => array_map(fn(Player $player) => $player->jsonSerialize(true), $result['items']),
            'nextCursor' => $result['nextCursor'],
        ];
    }

    /**
     * @param string $name The character name to search for (minimum 3 characters)
     * @param string|null $cursor The nextCursor of a previous page
     * @param int $limit The maximum number of characters per page (1–100, default 20)
     * @return array{items: array<string, mixed>[], nextCursor: string|null}
     */
    #[McpTool(
        name: 'find_characters',
        description: 'Find characters that were added to Neucore by their name. Returns the '
            . 'character ID and name and the Neucore player ID for each character found. '
            . 'The result is paginated: pass the returned nextCursor as cursor '
            . 'to get the next page. nextCursor is null when there are no more results.',
        annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true, openWorldHint: false),
        outputSchema: [
            'type' => 'object',
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'items' => self::SCHEMA_CHARACTER_SHORT,
                ],
                'nextCursor' => ['type' => ['string', 'null']],
            ],
            'required' => ['items', 'nextCursor'],
        ],
    )]
    public function findCharacters(
        string $name,
        ?string $cursor = null,
        #[Schema(minimum: 1, maximum: CursorPager::MAX_LIMIT)]
        int $limit = 20,
    ): array {
        if (mb_strlen($name) < 3) {
            throw new ToolCallException('Name must be at least 3 characters long');
        }

        try {
            $result = $this->pager->paginate(
                $cursor,
                $limit,
                fn(int $afterId, int $batchSize): array => $this->fetchCharacterBatch($name, $afterId, $batchSize),
                $this->filterAllowedCharactersKeyed(...),
            );
        } catch (\InvalidArgumentException|\JsonException $e) {
            throw new ToolCallException($e->getMessage());
        }

        return [
            'items' => array_map(
                fn(Character $character) => $character->jsonSerialize(true, withPlayerId: true),
                $result['items'],
            ),
            'nextCursor' => $result['nextCursor'],
        ];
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
        outputSchema: self::SCHEMA_CHARACTER_SHORT,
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
     * Fetches one batch of players matching the name after the given id, ordered by id ascending,
     * limited to at most $batchSize records. The pager requests batch size + 1 records as a
     * look-ahead record to detect whether more records exist.
     *
     * @return array<int, Player> map of player id => player
     */
    private function fetchPlayerBatch(string $name, int $afterId, int $batchSize): array
    {
        $qb = $this->repositoryFactory->getPlayerRepository()->createQueryBuilder('p');
        $qb->andWhere("p.name LIKE :name ESCAPE '!'")
            ->andWhere('p.id > :afterId')
            ->setParameter('name', '%' . Database::escapeForLike($name) . '%')
            ->setParameter('afterId', $afterId)
            ->orderBy('p.id', 'ASC')
            ->setMaxResults($batchSize);

        /** @var list<Player> $players */
        $players = $qb->getQuery()->getResult();

        $keyed = [];
        foreach ($players as $player) {
            $keyed[$player->getId()] = $player;
        }

        return $keyed;
    }

    /**
     * @param array<int, Player> $keyed
     * @return array<int, Player>
     */
    private function filterAllowedPlayersKeyed(array $keyed): array
    {
        $allowedIds = $this->appAuth->filterAllowedPlayerIds(array_map('intval', array_keys($keyed)));

        return array_intersect_key($keyed, array_flip($allowedIds));
    }

    /**
     * Fetches one batch of characters matching the name after the given id, ordered by id ascending,
     * limited to at most $batchSize records. The pager requests batch size + 1 records as a
     * look-ahead record to detect whether more records exist.
     *
     * @return array<int, Character> map of character id => character
     */
    private function fetchCharacterBatch(string $name, int $afterId, int $batchSize): array
    {
        $qb = $this->repositoryFactory->getCharacterRepository()->createQueryBuilder('c');
        $qb->andWhere("c.name LIKE :name ESCAPE '!'")
            ->andWhere('c.id > :afterId')
            ->setParameter('name', '%' . Database::escapeForLike($name) . '%')
            ->setParameter('afterId', $afterId)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults($batchSize);

        /** @var list<Character> $characters */
        $characters = $qb->getQuery()->getResult();

        $keyed = [];
        foreach ($characters as $character) {
            $keyed[$character->getId()] = $character;
        }

        return $keyed;
    }

    /**
     * @param array<int, Character> $keyed
     * @return array<int, Character>
     */
    private function filterAllowedCharactersKeyed(array $keyed): array
    {
        $allowedIds = $this->appAuth->filterAllowedCharacterIds(array_map('intval', array_keys($keyed)));

        return array_intersect_key($keyed, array_flip($allowedIds));
    }
}
