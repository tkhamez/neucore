<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Neucore\Controller\BaseController;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Service\ObjectManager;
use Neucore\Service\PluginLoader;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application - Characters')]
#[OAS\Schema(
    component: 'PlayerWithCharacterId',
    required: ['id', 'name', 'characterId'],
    properties: [
        new OAS\Property(property: 'id', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string')),
        new OAS\Property(property: 'characterId', schema: new OAS\Schema(type: 'integer')),
    ],
)]
class CharController extends BaseController
{
    public const ERROR_CHARACTER_NOT_FOUND = 'Character not found.';

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        private readonly AppAuth $appAuth,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/main/{cid}',
        operationId: 'mainV1',
        description: 'Needs role: app-chars.<br>It is possible that an account has no main character.',
        summary: 'Returns the main character of the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'cid',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The main character',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Character'),
            ),
            new OAS\Response(response: '204', description: 'No main character found.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found. (default reason phrase)'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
        deprecated: true,
    )]
    public function mainV1(string $cid): ResponseInterface
    {
        $char = $this->repositoryFactory->getCharacterRepository()->find((int) $cid);
        if ($char === null) {
            return $this->response->withStatus(404);
        }

        if (!$this->appAuth->isPlayerAllowed($char->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        $main = $char->getPlayer()->getMain();
        if ($main === null) {
            return $this->response->withStatus(204);
        }

        return $this->withJson($main);
    }

    #[OAS\Operation\Get(
        path: '/app/v2/main/{cid}',
        operationId: 'mainV2',
        description: 'Needs role: app-chars.<br>It is possible that an account has no main character.',
        summary: 'Returns the main character of the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'cid',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The main character',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Character'),
            ),
            new OAS\Response(response: '204', description: 'No main character found.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Reason phrase: Character not found.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function mainV2(string $cid): ResponseInterface
    {
        $this->response = $this->mainV1($cid);

        if ($this->response->getStatusCode() === 404) {
            $this->response = $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        return $this->response;
    }

    #[OAS\Operation\Get(
        path: '/app/v1/player/{characterId}',
        operationId: 'playerV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player, only id and name properties are returned.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Player'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function playerV1(string $characterId): ResponseInterface
    {
        $character = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($character === null) {
            return $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        if (!$this->appAuth->isPlayerAllowed($character->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        return $this->withJson($character->getPlayer()->jsonSerialize(true));
    }

    #[OAS\Operation\Post(
        path: '/app/v1/players',
        operationId: 'playersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns player accounts identified by character IDs. Can contain the same player several times.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'EVE character IDs array.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Characters'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'One entry for each character ID that was provided and found.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/PlayerWithCharacterId'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function playersV1(ServerRequestInterface $request): ResponseInterface
    {
        $ids = $this->getIntegerArrayFromBody($request);
        if ($ids === null) {
            return $this->response->withStatus(400);
        }

        $players = $this->repositoryFactory->getCharacterRepository()->findPlayersByCharacters($ids);

        $allowedPlayerIds = $this->appAuth->filterAllowedPlayerIds(array_column($players, 'id'));
        $players = array_values(array_filter(
            $players,
            fn(array $player) => in_array($player['id'], $allowedPlayerIds, true),
        ));

        return $this->withJson($players);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/characters/{characterId}',
        operationId: 'charactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all characters of the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'All characters from the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Character'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function charactersV1(string $characterId): ResponseInterface
    {
        $char = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($char === null) {
            return $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        if (!$this->appAuth->isPlayerAllowed($char->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        return $this->withJson($char->getPlayer()->getCharacters());
    }

    #[OAS\Operation\Post(
        path: '/app/v1/characters',
        operationId: 'charactersBulkV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all characters from multiple player accounts identified by character IDs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'EVE character IDs array.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Characters'],
        responses: [
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(
                response: '200',
                description: 'All characters from the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(
                        type: 'array',
                        items: new OAS\Schema(type: 'integer'),
                    ),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function charactersBulk(ServerRequestInterface $request): ResponseInterface
    {
        $ids = $this->getIntegerArrayFromBody($request);
        if ($ids === null) {
            return $this->response->withStatus(400);
        }

        $playerIds = $this->repositoryFactory->getPlayerRepository()->findPlayersOfCharacters($ids);
        $playerIds = $this->appAuth->filterAllowedPlayerIds($playerIds);
        $characters = $this->repositoryFactory->getCharacterRepository()->getAllCharactersFromPlayers($playerIds);

        $result = [];
        foreach ($characters as $character) {
            $result[$character['playerId']][] = $character['id'];
        }

        return $this->withJson(array_values($result));
    }

    #[OAS\Operation\Post(
        path: '/app/v1/character-list',
        operationId: 'characterListV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all known characters from the parameter list.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'Array with EVE character IDs.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Characters'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'A list of characters (does not include the corporation property).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Character'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function characterListV1(ServerRequestInterface $request): ResponseInterface
    {
        $ids = $this->getIntegerArrayFromBody($request);
        if ($ids === null) {
            return $this->response->withStatus(400);
        }

        $ids = $this->appAuth->filterAllowedCharacterIds($ids);
        if (count($ids) === 0) {
            return $this->withJson([]);
        }

        $characters = $this->repositoryFactory->getCharacterRepository()->findBy(['id' => $ids]);

        return $this->withJson(array_map(function (Character $character) {
            return $character->jsonSerialize(false, false);
        }, $characters));
    }

    #[OAS\Operation\Get(
        path: '/app/v1/player-chars/{playerId}',
        operationId: 'playerCharactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all characters from the player account.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'playerId',
                description: 'Player ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'All characters from the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Character'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function playerCharactersV1(string $playerId): ResponseInterface
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $playerId);
        if ($player === null) {
            return $this->response->withStatus(404, 'Player not found.');
        }

        if (!$this->appAuth->isPlayerAllowed($player->getId())) {
            return $this->response->withStatus(403);
        }

        return $this->withJson($player->getCharacters());
    }

    #[OAS\Operation\Get(
        path: '/app/v1/player-with-characters/{characterId}',
        operationId: 'playerWithCharactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns the player account to which the character ID belongs with all characters.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player, only id, name and characters properties are returned.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Player'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function playerWithCharactersV1(string $characterId): ResponseInterface
    {
        $character = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($character === null) {
            return $this->response->withStatus(404, CharController::ERROR_CHARACTER_NOT_FOUND);
        }

        if (!$this->appAuth->isPlayerAllowed($character->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        $player = $character->getPlayer();

        return $this->withJson([
            'id' => $player->getId(),
            'name' => $player->getName(),
            'characters' => $player->getCharacters(),
        ]);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/service-accounts/{characterId}',
        operationId: 'serviceAccountsV1',
        description: 'Needs role: app-services.<br>'
            . 'Only accounts from active service plugins are returned, which can be none.',
        summary: 'Returns the service accounts of the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID of any character of the player account.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The service accounts of the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/ServiceAccount'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function serviceAccountsV1(string $characterId, PluginLoader $pluginLoader): ResponseInterface
    {
        $character = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($character === null) {
            return $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        $player = $character->getPlayer();
        if (!$this->appAuth->isPlayerAllowed($player->getId())) {
            return $this->response->withStatus(403);
        }

        return $this->withJson($pluginLoader->getActiveServiceAccounts($player, true));
    }

    #[OAS\Operation\Get(
        path: '/app/v1/removed-characters/{characterId}',
        operationId: 'removedCharactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all characters that were removed from the player account to which the character ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'All removed characters from the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/RemovedCharacter'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function removedCharactersV1(string $characterId): ResponseInterface
    {
        $char = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($char === null) {
            return $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        if (!$this->appAuth->isPlayerAllowed($char->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        $result = [];
        foreach ($char->getPlayer()->getRemovedCharacters() as $character) {
            $result[] = $character;
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/incoming-characters/{characterId}',
        operationId: 'incomingCharactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns all characters that were moved from another account to the player account to '
            . 'which the ID belongs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                description: 'EVE character ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'All incoming characters from the player account.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/RemovedCharacter'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function incomingCharactersV1(string $characterId): ResponseInterface
    {
        $char = $this->repositoryFactory->getCharacterRepository()->find((int) $characterId);
        if ($char === null) {
            return $this->response->withStatus(404, self::ERROR_CHARACTER_NOT_FOUND);
        }

        if (!$this->appAuth->isPlayerAllowed($char->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        $result = [];
        foreach ($char->getPlayer()->getIncomingCharacters() as $character) {
            $result[] = $character;
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/corp-players/{corporationId}',
        operationId: 'corporationPlayersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns a list of all players that have a character in the corporation.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'corporationId',
                description: 'EVE corporation ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players, only id and name properties are returned.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function corporationPlayersV1(string $corporationId): ResponseInterface
    {
        $players = $this->repositoryFactory->getPlayerRepository()->findInCorporation((int) $corporationId);
        $players = $this->appAuth->filterAllowedPlayers($players);

        return $this->withJson(array_map(function (Player $player) {
            return $player->jsonSerialize(true);
        }, $players));
    }

    #[OAS\Operation\Get(
        path: '/app/v1/corp-characters/{corporationId}',
        operationId: 'corporationCharactersV1',
        description: 'Needs role: app-chars.',
        summary: 'Returns a list of all known characters from the corporation.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Characters'],
        parameters: [
            new OAS\Parameter(
                name: 'corporationId',
                description: 'EVE corporation ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of characters (does not include the corporation property).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Character'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function corporationCharactersV1(string $corporationId): ResponseInterface
    {
        $corporation = $this->repositoryFactory->getCorporationRepository()->find((int) $corporationId);
        if ($corporation === null) {
            return $this->withJson([]);
        }

        $characters = $corporation->getCharacters();
        $characters = $this->appAuth->filterAllowedCharacters($characters);

        return $this->withJson(array_map(function (Character $character) {
            return $character->jsonSerialize(false, false);
        }, $characters));
    }
}
