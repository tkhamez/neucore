<?php

declare(strict_types=1);

namespace Neucore\Data;

use OpenApi\Spec as OAS;

#[OAS\Schema(required: ['characterId', 'characterName', 'playerId', 'playerName'])]
class SearchResult implements \JsonSerializable
{
    public function __construct(
        #[OAS\Property]
        public int $characterId,
        #[OAS\Property]
        public string $characterName,
        #[OAS\Property]
        public int $playerId,
        #[OAS\Property]
        public string $playerName,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'characterId' => $this->characterId,
            'characterName' => $this->characterName,
            'playerId' => $this->playerId,
            'playerName' => $this->playerName,
        ];
    }
}
