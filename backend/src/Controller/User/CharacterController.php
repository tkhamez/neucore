<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Data\SearchResult;
use Neucore\Entity\Character;
use Neucore\Entity\Role;
use Neucore\Exception\Exception;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Exception as PluginException;
use Neucore\Service\Account;
use Neucore\Service\EsiData;
use Neucore\Service\ObjectManager;
use Neucore\Service\PluginLoader;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Character', description: 'Character related functions.')]
class CharacterController extends BaseController
{
    private UserAuth $userAuth;

    private EsiData $esiData;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        UserAuth $userAuth,
        EsiData $esiData,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->userAuth = $userAuth;
        $this->esiData = $esiData;
    }

    #[OAS\Operation\Get(
        path: '/user/character/show',
        operationId: 'userCharacterShow',
        summary: 'Return the logged-in EVE character.',
        description: 'Needs role: user',
        tags: ['Character'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The logged-in EVE character.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Character'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function show(): ResponseInterface
    {
        return $this->withJson($this->getUser($this->userAuth));
    }

    #[OAS\Operation\Get(
        path: '/user/character/find-character',
        operationId: 'findCharacter',
        summary: 'Returns a list of characters (together with the name of the player account/main'
            . ' character) that matches the name (partial matching).',
        description: 'Needs role: user-admin, user-manager, user-chars',
        tags: ['Character'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'query',
                description: 'Name of the character (min. 3 characters).',
                required: true,
                schema: new OAS\Schema(type: 'string', minLength: 3),
            ),
            new OAS\Parameter(
                name: 'currentOnly',
                in: 'query',
                description: 'Do not include old character names or moved characters. Defaults to false.',
                schema: new OAS\Schema(type: 'string', enum: ['true', 'false']),
            ),
            new OAS\Parameter(
                name: 'plugin',
                in: 'query',
                description: 'Include results from active service plugins. Defaults to false',
                schema: new OAS\Schema(type: 'string', enum: ['true', 'false']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of characters.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/SearchResult'),
                    schema: new OAS\Schema(maxItems: 800),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function findCharacter(
        ServerRequestInterface $request,
        PluginLoader $pluginLoader,
    ): ResponseInterface {
        $name = trim($this->getQueryParam($request, 'name', ''));
        if (mb_strlen($name) < 3) {
            return $this->withJson([]);
        }

        $currentOnly = $this->getQueryParam($request, 'currentOnly') === 'true';
        $result = $this->repositoryFactory->getPlayerRepository()->findCharacters($name, $currentOnly);

        if ($this->getQueryParam($request, 'plugin') === 'true') {
            $result = $this->searchPlugins($name, $result, $pluginLoader);
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Get(
        path: '/user/character/find-player',
        operationId: 'findPlayer',
        summary: 'Return a list of players that matches the main character name (partial matching).',
        description: 'Needs role: group-manager',
        tags: ['Character'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'query',
                description: 'Name of the main character (min. 3 characters).',
                required: true,
                schema: new OAS\Schema(type: 'string', minLength: 3),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of main characters.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/SearchResult'),
                    schema: new OAS\Schema(maxItems: 800),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function findPlayer(ServerRequestInterface $request): ResponseInterface
    {
        $name = trim($this->getQueryParam($request, 'name', ''));
        if (mb_strlen($name) < 3) {
            return $this->withJson([]);
        }

        $retVal = [];
        $result = $this->repositoryFactory->getCharacterRepository()->findMainByNamePartialMatch($name);
        foreach ($result as $char) {
            $retVal[] = new SearchResult(
                $char->getId(),
                $char->getName(),
                $char->getPlayer()->getId(),
                $char->getPlayer()->getName(),
            );
        }

        return $this->withJson($retVal);
    }

    #[OAS\Operation\Put(
        path: '/user/character/{id}/update',
        operationId: 'update',
        summary: 'Update a character with data from ESI.',
        description: 'Needs role: user to update own characters or user-admin, user-manager, '
            . 'group-admin, app-admin, user-chars, tracking or watchlist to update any character.<br>'
            . 'It also updates groups and verifies the OAuth token.',
        tags: ['Character'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'EVE character ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The character was updated.',
                content: new OAS\MediaType\Json(type: 'integer'),
            ),
            new OAS\Response(
                response: '204',
                description: 'The character was deleted because the owner hash changed.',
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found on this account.'),
            new OAS\Response(response: '503', description: 'ESI request failed.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function update(string $id, Account $accountService): ResponseInterface
    {
        // Note that users with the role tracking or watchlist should only update characters from
        // accounts from the respective lists. But there's no harm allowing them to update all as long as
        // this does not return any data. Otherwise this would need to check permissions like it's done
        // for /user/player/{id}/characters.

        // get player account
        $player = $this->getUser($this->userAuth)->getPlayer();

        // find character
        $char = null;
        if (
            $player->hasRole(Role::USER_ADMIN)
            || $player->hasRole(Role::USER_MANAGER)
            || $player->hasRole(Role::GROUP_ADMIN)
            || $player->hasRole(Role::APP_ADMIN)
            || $player->hasRole(Role::USER_CHARS)
            || $player->hasRole(Role::TRACKING)
            || $player->hasRole(Role::WATCHLIST)
        ) {
            $char = $this->repositoryFactory->getCharacterRepository()->find((int) $id);
        } else {
            foreach ($player->getCharacters() as $c) {
                if ($c->getId() === (int) $id) {
                    $char = $c;
                    break;
                }
            }
        }

        if ($char === null) {
            return $this->response->withStatus(404);
        }

        $updatePlayerId = $char->getPlayer()->getId();

        // update from ESI
        $updatedChar = $this->esiData->fetchCharacterWithCorporationAndAlliance($char->getId());
        if ($updatedChar === null) {
            return $this->response->withStatus(503);
        }

        // check token and character owner hash - this may delete the character!
        $result = $accountService->checkCharacter($updatedChar);
        if ($result === Account::CHECK_CHAR_DELETED) {
            $updatedChar = null;

            // Cannot call flush a second time if a character with a name change was deleted (A new entity was
            // found ...), clearing the entity manager fixes this. Run CharacterControllerTest::testUpdate204
            // to reproduce with the next line is commented out.
            $this->objectManager->clear();
        }

        $accountService->updateGroups($updatePlayerId); // flushes the entity manager

        if ($updatedChar !== null) {
            // Do not return account data because roles tracking and watchlist may execute this.
            return $this->withJson(1); // Status 200
        } else {
            return $this->response->withStatus(204);
        }
    }

    #[OAS\Operation\Post(
        path: '/user/character/add/{id}',
        operationId: 'userCharacterAdd',
        summary: 'Add an EVE character to the database on a new account.',
        description: 'Needs role: user-admin',
        tags: ['Character'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'EVE character ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '201', description: 'Successfully created account with character.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '409', description: 'Character already exists in local database.'),
            new OAS\Response(response: '500', description: 'Role not found or ESI error.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function add(
        string $id,
        Account $accountService,
    ): ResponseInterface {
        $charId = (int) $id;

        $userRole = $this->repositoryFactory->getRoleRepository()->findBy(['name' => Role::USER]);
        if (count($userRole) !== 1) {
            return $this->withJson('Could not find user role.', 500);
        }

        $characterCheck = $this->repositoryFactory->getCharacterRepository()->find($charId);
        if ($characterCheck) {
            return $this->withJson('Character already exists.', 409);
        }

        // Check if the EVE character exists
        try {
            $eveChar = $this->esiData->fetchCharacter($charId);
        } catch (Exception $e) {
            if ($e->getCode() === 404) {
                return $this->withJson('Character not found.', 404);
            } elseif ($e->getCode() === 410) {
                return $this->withJson('Character has been deleted.', 404);
            } {
                return $this->withJson('ESI error.', 500);
            }
        }

        // Create a new account
        $char = $accountService->createNewPlayerWithMain($charId, $eveChar->getName());
        $char->getPlayer()->addRole($userRole[0]);
        $this->objectManager->persist($char->getPlayer());
        $this->objectManager->persist($char);

        return $this->flushAndReturn(201);
    }

    /**
     * @param SearchResult[] $result
     * @return SearchResult[]
     */
    private function searchPlugins(string $name, array $result, PluginLoader $pluginLoader): array
    {
        foreach ($pluginLoader->getActivePluginsWithImplementation() as $plugin) {
            if (!$plugin->getServiceImplementation()) {
                continue;
            }

            try {
                $pluginResults = $plugin->getServiceImplementation()->search($name);
            } catch (PluginException) {
                continue;
            }

            foreach ($pluginResults as $pluginResult) {
                $char = $this->repositoryFactory->getCharacterRepository()->find($pluginResult->getCharacterId());
                if ($char && !$this->hasResult($result, $char)) {
                    $result[] = new SearchResult(
                        $char->getId(),
                        $char->getName(),
                        $char->getPlayer()->getId(),
                        $char->getPlayer()->getName(),
                    );
                }
            }
        }

        return $result;
    }

    /**
     * @param SearchResult[] $result
     */
    private function hasResult(array $result, Character $char): bool
    {
        foreach ($result as $item) {
            if (
                $item->characterId === $char->getId()
                && $item->characterName === $char->getName()
                && $item->playerId === $char->getPlayer()->getId()
            ) {
                return true;
            }
        }
        return false;
    }
}
