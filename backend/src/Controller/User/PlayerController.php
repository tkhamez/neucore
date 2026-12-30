<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Character;
use Neucore\Entity\Group;
use Neucore\Entity\GroupApplication;
use Neucore\Entity\Player;
use Neucore\Entity\RemovedCharacter;
use Neucore\Entity\Role;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\Account;
use Neucore\Service\AccountGroup;
use Neucore\Service\ObjectManager;
use Neucore\Service\PluginLoader;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Player', description: 'Player management.')]
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'player_id', schema: new OAS\Schema(type: 'integer', nullable: true)),
        new OAS\Property(
            property: 'characters',
            schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Character')),
        ),
    ],
    required: ['player_id', 'characters'],
    component: 'CharacterGroup',
)]
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'withDelay', schema: new OAS\Schema(type: 'boolean')),
        new OAS\Property(property: 'withoutDelay', schema: new OAS\Schema(type: 'boolean')),
    ],
    required: ['withDelay', 'withoutDelay'],
    component: 'GroupsDisabled',
)]
class PlayerController extends BaseController
{
    private const COLUMN_PLAYER = 'player';

    private const COLUMN_GROUP = 'group';

    private LoggerInterface $log;

    private UserAuth $userAuth;

    private Account $account;

    /**
     * @var string[]
     */
    private array $assignableRoles = [
        Role::APP_ADMIN,
        Role::GROUP_ADMIN,
        Role::PLUGIN_ADMIN,
        Role::STATISTICS,
        Role::USER_ADMIN,
        Role::USER_MANAGER,
        Role::USER_CHARS,
        Role::ESI,
        Role::SETTINGS,
        Role::TRACKING_ADMIN,
        Role::WATCHLIST_ADMIN,
    ];

    /**
     * @var string[]
     */
    private array $availableStatus = [
        Player::STATUS_STANDARD,
        Player::STATUS_MANAGED,
    ];

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        LoggerInterface $log,
        UserAuth $userAuth,
        Account $account,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->log = $log;
        $this->userAuth = $userAuth;
        $this->account = $account;
    }

    #[OAS\Operation\Get(
        path: '/user/player/show',
        operationId: 'userPlayerShow',
        summary: 'Return the logged-in player with all properties.',
        description: 'Needs role: user',
        tags: ['Player'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player information.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Player'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function show(): ResponseInterface
    {
        return $this->withJson($this->getUser($this->userAuth)->getPlayer()->jsonSerialize(false, false, true));
    }

    #[OAS\Operation\Get(
        path: '/user/player/groups-disabled',
        operationId: 'groupsDisabled',
        summary: 'Checks whether groups for this account are disabled or will be disabled soon.',
        description: 'Needs role: user',
        tags: ['Player'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'True if groups are disabled, otherwise false.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/GroupsDisabled'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function groupsDisabled(AccountGroup $accountGroupService): ResponseInterface
    {
        $player = $this->getUser($this->userAuth)->getPlayer();

        return $this->withJson([
            'withDelay' => $accountGroupService->groupsDeactivated($player),
            'withoutDelay' => $accountGroupService->groupsDeactivated($player, true), // true = ignore delay
        ]);
    }

    #[OAS\Operation\Get(
        path: '/user/player/{id}/groups-disabled',
        operationId: 'groupsDisabledById',
        summary: 'Checks whether groups for this account are disabled or will be disabled soon.',
        description: "Needs role: user-admin or the same permissions as for the 'userPlayerCharacters' endpoint.",
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'True if groups are disabled, otherwise false.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/GroupsDisabled'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function groupsDisabledById(
        string $id,
        UserAuth $userAuth,
        AccountGroup $accountGroupService,
    ): ResponseInterface {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);

        if ($player === null) {
            return $this->response->withStatus(404);
        }

        // Check special tracking and watchlist permissions
        if (
            !$this->getUser($userAuth)->getPlayer()->hasRole(Role::USER_ADMIN)
            && !$this->hasPlayerModalPermission($userAuth, $player)
        ) {
            return $this->response->withStatus(403);
        }

        return $this->withJson([
            'withDelay' => $accountGroupService->groupsDeactivated($player),
            'withoutDelay' => $accountGroupService->groupsDeactivated($player, true), // true = ignore delay
        ]);
    }

    #[OAS\Operation\Put(
        path: '/user/player/add-application/{gid}',
        operationId: 'addApplication',
        summary: 'Submit a group application.',
        description: 'Needs role: user',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'gid',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Application submitted.'),
            new OAS\Response(response: '400', description: 'This player is not allowed to be a member of the group.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addApplication(string $gid): ResponseInterface
    {
        // Players can only apply to public groups.
        $criteria = ['id' => (int) $gid, 'visibility' => Group::VISIBILITY_PUBLIC];
        $group = $this->repositoryFactory->getGroupRepository()->findOneBy($criteria);
        if ($group === null) {
            return $this->response->withStatus(404);
        }

        $player = $this->getUser($this->userAuth)->getPlayer();

        if (!$player->isAllowedMember($group)) {
            return $this->response->withStatus(400);
        }

        // Do not allow an application if the group has an alliance or corporation that are
        // used to automatically manage membership.
        if (count($group->getAlliances()) > 0 || count($group->getCorporations()) > 0) {
            return $this->response->withStatus(400);
        }

        // Update existing or create a new application.
        $groupApplication = $this->repositoryFactory->getGroupApplicationRepository()->findOneBy([
            self::COLUMN_PLAYER => $player->getId(),
            self::COLUMN_GROUP => $group->getId(),
        ]);
        if (!$groupApplication) {
            $groupApplication = new GroupApplication();
            $groupApplication->setPlayer($player);
            $groupApplication->setGroup($group);
            $this->objectManager->persist($groupApplication);
        }
        $groupApplication->setCreated(new \DateTime());
        if ($group->getAutoAccept()) {
            $groupApplication->setStatus(GroupApplication::STATUS_ACCEPTED);
            if (!$player->hasGroup($group->getId())) {
                $player->addGroup($group);
                $this->account->updateGroups($player->getId());
            }
        } else {
            $groupApplication->setStatus(GroupApplication::STATUS_PENDING);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/player/remove-application/{gid}',
        operationId: 'removeApplication',
        summary: 'Cancel a group application.',
        description: 'Needs role: user',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'gid',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Application canceled.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Application not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeApplication(string $gid): ResponseInterface
    {
        $groupApplications = $this->repositoryFactory->getGroupApplicationRepository()->findBy([
            self::COLUMN_PLAYER => $this->getUser($this->userAuth)->getPlayer()->getId(),
            self::COLUMN_GROUP => (int) $gid,
        ]);

        if (empty($groupApplications)) {
            return $this->response->withStatus(404);
        }

        foreach ($groupApplications as $groupApplication) { // there should only be one
            $this->objectManager->remove($groupApplication);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/player/show-applications',
        operationId: 'showApplications',
        summary: 'Show all group applications.',
        description: 'Needs role: user',
        tags: ['Player'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The group applications.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/GroupApplication'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function showApplications(): ResponseInterface
    {
        $groupApplications = $this->repositoryFactory->getGroupApplicationRepository()->findBy([
            self::COLUMN_PLAYER => $this->getUser($this->userAuth)->getPlayer()->getId(),
        ]);

        return $this->withJson($groupApplications);
    }

    #[OAS\Operation\Put(
        path: '/user/player/leave-group/{gid}',
        operationId: 'leaveGroup',
        summary: 'Leave a group.',
        description: 'Needs role: user',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'gid',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group left.'),
            new OAS\Response(response: '400', description: 'Cannot leave group.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function leaveGroup(string $gid, AccountGroup $accountGroup): ResponseInterface
    {
        $group = $this->repositoryFactory->getGroupRepository()->findOneBy(['id' => (int) $gid]);
        if ($group === null) {
            return $this->response->withStatus(404);
        }

        // Do not allow leaving the group if it has an alliance or corporation that are
        // used to automatically manage membership.
        if (count($group->getAlliances()) > 0 || count($group->getCorporations()) > 0) {
            return $this->response->withStatus(400);
        }

        $player = $this->getUser($this->userAuth)->getPlayer();
        $accountGroup->removeGroupAndApplication($player, $group);
        $this->account->updateGroups($player->getId());

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/player/set-main/{cid}',
        operationId: 'setMain',
        summary: 'Change the main character from the player account.',
        description: 'Needs role: user',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'cid',
                in: 'path',
                description: 'Character ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The main character.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Character'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found on this account.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function setMain(string $cid): ResponseInterface
    {
        $main = null;
        $player = $this->getUser($this->userAuth)->getPlayer();
        foreach ($player->getCharacters() as $char) {
            if ($char->getId() === (int) $cid) {
                $char->setMain(true);
                $main = $char;
                $player->setName($main->getName());
            } else {
                $char->setMain(false);
            }
        }

        if ($main === null) {
            return $this->response->withStatus(404);
        }

        return $this->flushAndReturn(200, $main);
    }

    #[OAS\Operation\Put(
        path: '/user/player/{id}/set-status/{status}',
        operationId: 'setStatus',
        summary: "Change the player's account status.",
        description: 'Needs role: user-manager',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'status',
                in: 'path',
                description: 'The new status.',
                required: true,
                schema: new OAS\Schema(type: 'string', enum: ['standard', 'managed']),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Status changed.'),
            new OAS\Response(response: '400', description: 'Invalid player or status.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function setStatus(
        string $id,
        string $status,
        Account $account,
        AccountGroup $accountGroup,
    ): ResponseInterface {
        $validStatus = [
            Player::STATUS_STANDARD,
            Player::STATUS_MANAGED,
        ];
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);
        if (!in_array($status, $validStatus) || !$player) {
            return $this->response->withStatus(400);
        }

        if ($status !== $player->getStatus()) {
            // remove all groups and change status
            foreach ($player->getGroups() as $group) {
                $accountGroup->removeGroupAndApplication($player, $group);
            }
            $player->setStatus($status);

            if ($player->getStatus() === Player::STATUS_STANDARD) {
                $account->updateGroups($player->getId());
            }
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/player/with-characters',
        operationId: 'withCharacters',
        summary: 'List all players with characters.',
        description: 'Needs role: user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'limit',
                in: 'query',
                description: 'Maximum number of players to return. Defaults to 800, maximum 800.',
                schema: new OAS\Schema(type: 'integer', minimum: 1, maximum: 800, default: 800),
            ),
            new OAS\Parameter(
                name: 'offset',
                in: 'query',
                description: 'Number of players to skip. Defaults to 0.',
                schema: new OAS\Schema(type: 'integer', minimum: 0, default: 0),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                    schema: new OAS\Schema(maxItems: 800),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function withCharacters(ServerRequestInterface $request): ResponseInterface
    {
        [$limit, $offset] = $this->getListPagination($request);

        return $this->playerList(
            $this->repositoryFactory->getPlayerRepository()->findWithCharacters($limit, $offset),
        );
    }

    #[OAS\Operation\Get(
        path: '/user/player/without-characters',
        operationId: 'withoutCharacters',
        summary: 'List all players without characters.',
        description: 'Needs role: user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'limit',
                in: 'query',
                description: 'Maximum number of players to return. Defaults to 800, maximum 800.',
                schema: new OAS\Schema(type: 'integer', minimum: 1, maximum: 800, default: 800),
            ),
            new OAS\Parameter(
                name: 'offset',
                in: 'query',
                description: 'Number of players to skip. Defaults to 0.',
                schema: new OAS\Schema(type: 'integer', minimum: 0, default: 0),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                    schema: new OAS\Schema(maxItems: 800),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function withoutCharacters(ServerRequestInterface $request): ResponseInterface
    {
        [$limit, $offset] = $this->getListPagination($request);

        return $this->playerList(
            $this->repositoryFactory->getPlayerRepository()->findWithoutCharacters($limit, $offset),
        );
    }

    #[OAS\Operation\Get(
        path: '/user/player/app-managers',
        operationId: 'appManagers',
        summary: 'List all players with the role app-manger.',
        description: 'Needs role: app-admin',
        tags: ['Player'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Player')),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function appManagers(): ResponseInterface
    {
        return $this->getPlayerByRole(Role::APP_MANAGER);
    }

    #[OAS\Operation\Get(
        path: '/user/player/group-managers',
        operationId: 'groupManagers',
        summary: 'List all players with the role group-manger.',
        description: 'Needs role: group-admin',
        tags: ['Player'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Player')),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function groupManagers(): ResponseInterface
    {
        return $this->getPlayerByRole(Role::GROUP_MANAGER);
    }

    #[OAS\Operation\Get(
        path: '/user/player/with-role/{name}',
        operationId: 'withRole',
        summary: 'List all players with a role.',
        description: 'Needs role: user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'Role name.',
                required: true,
                schema: new OAS\Schema(
                    type: 'string',
                    enum: ['user', 'user-admin', 'user-manager', 'user-chars', 'group-admin', 'group-manager',
                        'plugin-admin', 'app-admin', 'app-manager', 'esi', 'settings', 'tracking', 'tracking-admin',
                        'watchlist', 'watchlist-manager', 'watchlist-admin'],
                ),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Player')),
            ),
            new OAS\Response(response: '400', description: 'Invalid role name.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function withRole(string $name): ResponseInterface
    {
        if (!in_array($name, [
            Role::USER_ADMIN,
            Role::USER_MANAGER,
            Role::USER_CHARS,
            Role::GROUP_ADMIN,
            Role::PLUGIN_ADMIN,
            Role::STATISTICS,
            Role::APP_ADMIN,
            Role::ESI,
            Role::SETTINGS,
            Role::TRACKING_ADMIN,
            Role::WATCHLIST_ADMIN,
            Role::GROUP_MANAGER,
            Role::APP_MANAGER,
            Role::TRACKING,
            Role::WATCHLIST,
            Role::WATCHLIST_MANAGER,
        ])) {
            return $this->response->withStatus(400);
        }

        return $this->getPlayerByRole($name);
    }

    #[OAS\Operation\Get(
        path: '/user/player/with-status/{name}',
        operationId: 'withStatus',
        summary: 'Lists all players with characters who have a certain status.',
        description: 'Needs role: user-admin, user-manager',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'Status name.',
                required: true,
                schema: new OAS\Schema(type: 'string', enum: ['standard', 'managed']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name properties are returned.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Player')),
            ),
            new OAS\Response(response: '400', description: 'Invalid status name.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function withStatus(string $name): ResponseInterface
    {
        if (!in_array($name, $this->availableStatus)) {
            return $this->response->withStatus(400);
        }

        return $this->playerList($this->repositoryFactory->getPlayerRepository()->findWithCharactersAndStatus($name));
    }

    #[OAS\Operation\Put(
        path: '/user/player/{id}/add-role/{name}',
        operationId: 'userPlayerAddRole',
        summary: 'Add a role to the player.',
        description: 'Needs role: user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'Name of the role.',
                required: true,
                schema: new OAS\Schema(
                    type: 'string',
                    enum: ['app-admin', 'user-manager', 'user-chars', 'group-admin', 'plugin-admin',
                        'user-admin', 'app-admin', 'esi', 'settings', 'tracking-admin', 'watchlist-admin'],
                ),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Role added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or role not found or invalid.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addRole(string $id, string $name): ResponseInterface
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);
        $role = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $name]);

        if (!$player || !$role || !in_array($role->getName(), $this->assignableRoles)) {
            return $this->response->withStatus(404);
        }

        if (!$this->account->mayHaveRole($player, $role->getName())) {
            return $this->response->withStatus(400);
        }

        if (!$player->hasRole($role->getName())) {
            $player->addRole($role);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/player/{id}/remove-role/{name}',
        operationId: 'userPlayerRemoveRole',
        summary: 'Remove a role from a player.',
        description: 'Needs role: user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'Name of the role.',
                required: true,
                schema: new OAS\Schema(
                    type: 'string',
                    enum: ['app-admin', 'user-manager', 'user-chars', 'group-admin', 'plugin-admin',
                        'user-admin', 'app-admin', 'esi', 'settings', 'tracking-admin', 'watchlist-admin'],
                ),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Role removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or role not found or invalid.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeRole(string $id, string $name): ResponseInterface
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);
        $role = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $name]);

        if (!$player || !$role || !in_array($role->getName(), $this->assignableRoles)) {
            return $this->response->withStatus(404);
        }

        $player->removeRole($role);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/player/{id}/show',
        operationId: 'showById',
        summary: 'Show all data from a player.',
        description: 'Needs role: user-admin, user-manager',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player (this includes the removedCharacters, incomingCharacters and '
                    . 'serviceAccounts properties).',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Player'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function showById(string $id, PluginLoader $pluginLoader): ResponseInterface
    {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);

        if ($player === null) {
            return $this->response->withStatus(404);
        }

        $json = $player->jsonSerialize(false, true, true); // with character name changes and ESI tokens
        $json['removedCharacters'] = $player->getRemovedCharacters();
        $json['incomingCharacters'] = $player->getIncomingCharacters();
        $json['serviceAccounts'] = $pluginLoader->getActiveServiceAccounts($player, false);

        return $this->withJson($json);
    }

    #[OAS\Operation\Get(
        path: '/user/player/{id}/characters',
        operationId: 'userPlayerCharacters',
        summary: 'Show player with characters, moved characters, groups and service accounts.',
        description: 'Needs role: app-admin, group-admin, user-manager, user-chars, watchlist, tracking.<br>'
            . 'If a user only has the tracking or watchlist roles, the player must have a character in a '
            . 'corporation for which the user has access to the member tracking data or the player must '
            . 'be on a watchlist that the user can view.',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Player'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function characters(
        string $id,
        UserAuth $userAuth,
        PluginLoader $pluginLoader,
    ): ResponseInterface {
        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $id);

        if ($player === null) {
            return $this->response->withStatus(404);
        }

        // Check special tracking and watchlist permissions
        if (!$this->hasPlayerModalPermission($userAuth, $player)) {
            return $this->response->withStatus(403);
        }

        return $this->withJson([
            'id' => $player->getId(),
            'name' => $player->getName(),
            'characters' => array_map(function (Character $character) {
                return $character->jsonSerialize(false, true, true);
            }, $player->getCharacters()),
            'groups' => $player->getGroups(),
            'removedCharacters' => $player->getRemovedCharacters(),
            'incomingCharacters' => $player->getIncomingCharacters(),
            'serviceAccounts' => $pluginLoader->getActiveServiceAccounts($player, true),
        ]);
    }

    #[OAS\Operation\Post(
        path: '/user/player/group-characters-by-account',
        operationId: 'playerGroupCharactersByAccount',
        summary: 'Accepts a list of character names and returns them grouped by account.',
        description: 'Needs role: user-chars.<br>The returned character list always contains the main '
            . 'character as the first character in the list. Characters that do not exist will all be '
            . 'added to a separate group as the last element of the result list.',
        tags: ['Player'],
        requestBody: new OAS\RequestBody(
            description: 'List of character names, one per line.',
            required: true,
            content: new OAS\MediaType(mediaType: 'text/plain', schema: new OAS\Schema(type: 'string')),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of character groups, only the id and name properties will be included.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/CharacterGroup'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function groupCharactersByAccount(ServerRequestInterface $request): ResponseInterface
    {
        $result = [];
        $notFound = ['player_id' => null, 'characters' => []];

        $charRepo = $this->repositoryFactory->getCharacterRepository();
        foreach (array_unique(explode("\n", $request->getBody()->__toString())) as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $char = $charRepo->findOneBy(['name' => $name]);
            if ($char) {
                $player = $char->getPlayer();
                if (!isset($result[$player->getId()])) {
                    $result[$player->getId()] = ['player_id' => $player->getId(), 'characters' => []];
                    $main = $player->getMain();
                    if ($main) {
                        $result[$player->getId()]['characters'][$main->getId()] = $main->jsonSerialize(true, false);
                    } else {
                        $result[$player->getId()]['characters'][0] = ['id' => 0, 'name' => '[no main]'];
                    }
                }
                if (!isset($result[$player->getId()]['characters'][$char->getId()])) {
                    $result[$player->getId()]['characters'][$char->getId()] = $char->jsonSerialize(true, false);
                }
            } else {
                $notFound['characters'][] = ['id' => 0, 'name' => $name];
            }
        }

        // remove IDs from indexes
        $result = array_values($result);
        foreach ($result as $idx => $player) {
            $result[$idx]['characters'] = array_values($player['characters']);
        }

        // add missing chars
        if (!empty($notFound['characters'])) {
            $result[] = $notFound;
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Delete(
        path: '/user/player/delete-character/{id}',
        operationId: 'deleteCharacter',
        summary: 'Delete a character.',
        description: 'Needs role: user, user-admin',
        tags: ['Player'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the character.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'admin-reason',
                in: 'query',
                description: "Specifies a reason if a user admin triggered the deletion. ('deleted-by-admin' "
                    . "will not create a 'Removed Character' entry.)",
                schema: new OAS\Schema(
                    type: 'string',
                    enum: ['deleted-owner-changed', 'deleted-lost-access', 'deleted-manually', 'deleted-by-admin'],
                ),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Character was deleted.'),
            new OAS\Response(response: '403', description: 'Not authorized or feature disabled.'),
            new OAS\Response(response: '404', description: 'Character not found.'),
            new OAS\Response(response: '409', description: 'Trying to delete logged-in character.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function deleteCharacter(
        string $id,
        ServerRequestInterface $request,
        Account $accountService,
    ): ResponseInterface {
        $reason = $this->getQueryParam($request, 'admin-reason', '');
        $authPlayer = $this->getUser($this->userAuth)->getPlayer();
        $admin = $authPlayer->hasRole(Role::USER_ADMIN) && $reason !== '';

        // check "allow deletion" settings
        if (!$admin) {
            $allowDeletion = $this->repositoryFactory->getSystemVariableRepository()->findOneBy(
                ['name' => SystemVariable::ALLOW_CHARACTER_DELETION],
            );
            if ($allowDeletion && $allowDeletion->getValue() === '0') {
                return $this->response->withStatus(403);
            }
        }

        // check if character to delete is logged in
        if ((int) $id === $this->getUser($this->userAuth)->getId()) {
            return $this->response->withStatus(409);
        }

        // get character to delete
        $char = $this->repositoryFactory->getCharacterRepository()->find((int) $id);
        $player = $char?->getPlayer();
        if ($char === null || $player === null) {
            return $this->response->withStatus(404);
        }

        // Check for a valid reason if an admin deletes the character,
        // otherwise check if character belongs to the logged-in player account.
        if ($admin && !in_array($reason, [
            RemovedCharacter::REASON_DELETED_OWNER_CHANGED,
            RemovedCharacter::REASON_DELETED_LOST_ACCESS,
            RemovedCharacter::REASON_DELETED_MANUALLY,
            RemovedCharacter::REASON_DELETED_BY_ADMIN,
        ])) {
            return $this->response->withStatus(403);
        } elseif (!$admin && $authPlayer->hasCharacter($char->getId())) {
            $reason = RemovedCharacter::REASON_DELETED_MANUALLY;
        } elseif (!$admin) {
            return $this->response->withStatus(403);
        }

        // delete char
        $accountService->deleteCharacter($char, $reason, $authPlayer);
        $response = $this->flushAndReturn(204);

        // Update groups
        $this->objectManager->clear();
        $accountService->updateGroups($player->getId());

        return $response;
    }

    private function getPlayerByRole(string $roleName): ResponseInterface
    {
        $role = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $roleName]);
        if ($role === null) {
            $this->log->critical('PlayerController->getManagers(): role "' . $roleName . '" not found.');
            return $this->withJson([]);
        }

        return $this->playerList($role->getPlayers());
    }

    /**
     * Reads and normalises the limit/offset query parameters for paged player lists.
     *
     * @return int[] [limit, offset], limit is between 1 and 800, offset is at least 0
     */
    private function getListPagination(ServerRequestInterface $request): array
    {
        $limit = (int) $this->getQueryParam($request, 'limit', 800);
        $offset = (int) $this->getQueryParam($request, 'offset', 0);

        return [min(800, max(1, $limit)), max(0, $offset)];
    }

    /**
     * @param Player[] $players
     * @return ResponseInterface
     */
    private function playerList(array $players): ResponseInterface
    {
        $ret = [];
        foreach ($players as $player) {
            $ret[] = $player->jsonSerialize(true);
        }

        return $this->withJson($ret);
    }

    private function hasPlayerModalPermission(UserAuth $userAuth, Player $player): bool
    {
        if (
            $this->needsTrackingOrWatchlistPermission($userAuth)
            && !$this->hasTrackingPermission($userAuth, $player)
            && !$this->hasWatchlistPermission($userAuth, $player)
        ) {
            return false;
        }
        return true;
    }

    private function needsTrackingOrWatchlistPermission(UserAuth $userAuth): bool
    {
        $roles = $this->getUser($userAuth)->getPlayer()->getRoleNames();
        $neededRolesExceptTrackingAndWatchlist = array_intersect(
            $roles,
            [Role::APP_ADMIN, Role::GROUP_ADMIN, Role::USER_MANAGER, Role::USER_CHARS],
        );
        if (
            (in_array(Role::TRACKING, $roles) || in_array(Role::WATCHLIST, $roles))
            && empty($neededRolesExceptTrackingAndWatchlist)
        ) {
            return true;
        }
        return false;
    }

    private function hasTrackingPermission(UserAuth $userAuth, Player $player): bool
    {
        $requiredGroups = [];
        foreach ($player->getCharacters() as $character) {
            if ($character->getCorporation() !== null) {
                foreach ($character->getCorporation()->getGroupsTracking() as $group) {
                    $requiredGroups[] = $group->getId();
                }
            }
        }
        $userGroupIds = $this->getUser($userAuth)->getPlayer()->getGroupIds();
        if (empty($userGroupIds) || empty(array_intersect($requiredGroups, $userGroupIds))) {
            return false;
        }
        return true;
    }

    private function hasWatchlistPermission(UserAuth $userAuth, Player $player): bool
    {
        // Collect all watchlists that the user can view
        $watchlistsWithAccess = [];
        $userGroupIds = $this->getUser($userAuth)->getPlayer()->getGroupIds();
        foreach ($this->repositoryFactory->getWatchlistRepository()->findBy([]) as $watchlist) {
            $requiredGroups = [];
            foreach ($watchlist->getGroups() as $group) {
                $requiredGroups[] = $group->getId();
            }
            if (!empty($userGroupIds) && !empty(array_intersect($requiredGroups, $userGroupIds))) {
                $watchlistsWithAccess[] = $watchlist;
            }
        }

        // collect corporations and alliances from configuration
        $watchlistsCorporationIds = [];
        $watchlistsAllianceIds = [];
        foreach ($watchlistsWithAccess as $watchlistWithAccess) {
            foreach ($watchlistWithAccess->getCorporations() as $corporation) {
                $watchlistsCorporationIds[] = $corporation->getId();
            }
            foreach ($watchlistWithAccess->getAlliances() as $alliance) {
                $watchlistsAllianceIds[] = $alliance->getId();
            }
        }

        // collect corporations and alliances from player
        $playerCorporationIds = [];
        $playerAllianceIds = [];
        foreach ($player->getCharacters() as $character) {
            if ($character->getCorporation() !== null) {
                $playerCorporationIds[] = $character->getCorporation()->getId();
                if ($character->getCorporation()->getAlliance() !== null) {
                    $playerAllianceIds[] = $character->getCorporation()->getAlliance()->getId();
                }
            }
        }

        // allow if player is part of the watchlist
        if (array_intersect($watchlistsAllianceIds, $playerAllianceIds)) {
            return true;
        }
        if (array_intersect($watchlistsCorporationIds, $playerCorporationIds)) {
            return true;
        }

        return false;
    }
}
