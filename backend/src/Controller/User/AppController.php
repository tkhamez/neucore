<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\App;
use Neucore\Entity\Corporation;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Group;
use Neucore\Entity\Player;
use Neucore\Entity\Role;
use Neucore\Service\Account;
use Neucore\Util\Crypto;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'App', description: 'Application management.')]
class AppController extends BaseController
{
    private const AVAILABLE_ROLES = [
        Role::APP_GROUPS,
        Role::APP_CHARS,
        Role::APP_TRACKING,
        Role::APP_SERVICES,
        Role::APP_ESI_LOGIN,
        Role::APP_ESI_PROXY,
        Role::APP_ESI_TOKEN,
        Role::APP_MCP,
        Role::APP_MCP_CHARS,
        Role::APP_MCP_GROUPS,
        Role::APP_MCP_SERVICES,
        Role::APP_MCP_TRACKING,
        Role::APP_MCP_ESI_PROXY,
    ];

    private App $application;

    private Player $player;

    private Group $group;

    private Role $role;

    private Corporation $corp;

    private EveLogin $eveLogin;

    #[OAS\Operation\Get(
        path: '/user/app/all',
        operationId: 'userAppAll',
        summary: 'List all apps.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of apps (only id and name properties are returned).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/App'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function all(): ResponseInterface
    {
        $apps = [];
        foreach ($this->repositoryFactory->getAppRepository()->findBy([], ['name' => 'ASC']) as $app) {
            $apps[] = [
                'id' => $app->getId(),
                'name' => $app->getName(),
            ];
        }
        return $this->withJson($apps);
    }

    #[OAS\Operation\Post(
        path: '/user/app/create',
        operationId: 'userAppCreate',
        summary: 'Create an app.',
        description: 'Needs role: app-admin<br>'
            . 'Generates a random secret that must be changed by an app manager.',
        tags: ['App'],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    type: 'object',
                    properties: [
                        new OAS\Property(
                            property: 'name',
                            schema: new OAS\Schema(description: 'Name of the app.', type: 'string', maxLength: 255),
                        ),
                    ],
                    required: ['name'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '201',
                description: 'The new app.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/App'),
            ),
            new OAS\Response(response: '400', description: 'App name is invalid/missing.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: 'If creation of app failed.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function create(ServerRequestInterface $request, LoggerInterface $log): ResponseInterface
    {
        $name = $this->sanitizePrintable($this->getBodyParam($request, 'name', ''));
        if ($name === '') {
            return $this->response->withStatus(400);
        }

        $appRole = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => Role::APP]);
        if ($appRole === null) {
            $log->critical('AppController->create(): Role "' . Role::APP . '" not found.');
            return $this->response->withStatus(500);
        }

        try {
            $secret = Crypto::hex(64);
        } catch (\Exception) {
            return $this->response->withStatus(500);
        }
        $hash = password_hash($secret, Crypto::PASSWORD_HASH, Crypto::PASSWORD_HASH_OPTIONS);

        $app = new App();
        $app->setName($name);
        $app->setSecret($hash);
        $app->addRole($appRole);

        $this->objectManager->persist($app);

        return $this->flushAndReturn(201, $app);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/rename',
        operationId: 'userAppRename',
        summary: 'Rename an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    type: 'object',
                    properties: [
                        new OAS\Property(
                            property: 'name',
                            schema: new OAS\Schema(description: 'New name for the app.', type: 'string', maxLength: 255),
                        ),
                    ],
                    required: ['name'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'App was renamed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/App'),
            ),
            new OAS\Response(response: '400', description: 'App name is invalid/missing.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function rename(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $app = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if ($app === null) {
            return $this->response->withStatus(404);
        }

        $name = $this->sanitizePrintable($this->getBodyParam($request, 'name', ''));
        if ($name === '') {
            return $this->response->withStatus(400);
        }

        $app->setName($name);

        return $this->flushAndReturn(200, $app);
    }

    #[OAS\Operation\Delete(
        path: '/user/app/{id}/delete',
        operationId: 'userAppDelete',
        summary: 'Delete an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'App was deleted.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function delete(string $id): ResponseInterface
    {
        $app = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if ($app === null) {
            return $this->response->withStatus(404);
        }

        $this->objectManager->remove($app);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/app/{id}/managers',
        operationId: 'userAppManagers',
        summary: 'List all managers of an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'App ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id, name and roles properties are returned.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function managers(string $id): ResponseInterface
    {
        $ret = [];

        $app = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if ($app === null) {
            return $this->response->withStatus(404);
        }

        foreach ($app->getManagers() as $player) {
            $ret[] = [
                'id' => $player->getId(),
                'name' => $player->getName(),
                'roles' => $player->getRoles(),
            ];
        }

        return $this->withJson($ret);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-manager/{pid}',
        operationId: 'userAppAddManager',
        summary: 'Assign a player as manager to an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'pid',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Player added as manager.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addManager(string $id, string $pid, Account $account): ResponseInterface
    {
        if (!$this->findAppAndPlayer($id, $pid)) {
            return $this->response->withStatus(404);
        }

        $isManager = [];
        foreach ($this->application->getManagers() as $mg) {
            $isManager[] = $mg->getId();
        }
        if (!in_array($this->player->getId(), $isManager)) {
            if (!$account->mayHaveRole($this->player, Role::APP_MANAGER)) {
                return $this->response->withStatus(400);
            }
            $this->application->addManager($this->player); // needed to persist
            $this->player->addManagerApp($this->application); // needed for check in syncManagerRole()
            $account->syncManagerRole($this->player, Role::APP_MANAGER);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-manager/{pid}',
        operationId: 'userAppRemoveManager',
        summary: 'Remove a manager (player) from an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'pid',
                in: 'path',
                description: 'ID of the player.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Player removed from managers.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeManager(string $id, string $pid, Account $account): ResponseInterface
    {
        if (!$this->findAppAndPlayer($id, $pid)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeManager($this->player); // needed to persist
        $this->player->removeManagerApp($this->application); // needed for check in syncManagerRole()
        $account->syncManagerRole($this->player, Role::APP_MANAGER);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/app/{id}/show',
        operationId: 'userAppShow',
        summary: 'Shows app information.',
        description: 'Needs role: app-admin, app-manager<br>'
            . 'Managers can only see groups of their own apps.',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'App ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The app information',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/App'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function show(string $id, UserAuth $uas): ResponseInterface
    {
        $app = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if ($app === null) {
            return $this->response->withStatus(404);
        }

        // check if logged-in user is manager of this app or has the role app-admin
        $authedPlayer = $this->getUser($uas)->getPlayer();
        if (!$authedPlayer->hasRole(Role::APP_ADMIN) && !$app->isManager($authedPlayer)) {
            return $this->response->withStatus(403);
        }

        return $this->withJson($app);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-group/{gid}',
        operationId: 'userAppAddGroup',
        summary: 'Add a group to an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'gid',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group added to app.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addGroup(string $id, string $gid): ResponseInterface
    {
        if (!$this->findAppAndGroup($id, $gid)) {
            return $this->response->withStatus(404);
        }

        $hasGroups = [];
        foreach ($this->application->getGroups() as $gp) {
            $hasGroups[] = $gp->getId();
        }
        if (!in_array($this->group->getId(), $hasGroups)) {
            $this->application->addGroup($this->group);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-group/{gid}',
        operationId: 'userAppRemoveGroup',
        summary: 'Remove a group from an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'gid',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group removed from the app.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeGroup(string $id, string $gid): ResponseInterface
    {
        if (!$this->findAppAndGroup($id, $gid)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeGroup($this->group);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-role/{name}',
        operationId: 'userAppAddRole',
        summary: 'Add a role to the app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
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
                    enum: self::AVAILABLE_ROLES,
                ),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Role added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or role not found or invalid.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addRole(string $id, string $name): ResponseInterface
    {
        if (!$this->findAppAndRole($id, $name)) {
            return $this->response->withStatus(404);
        }

        if (!$this->application->hasRole($this->role->getName())) {
            $this->application->addRole($this->role);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-role/{name}',
        operationId: 'userAppRemoveRole',
        summary: 'Remove a role from an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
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
                    enum: self::AVAILABLE_ROLES,
                ),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Role removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or role not found or invalid.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeRole(string $id, string $name): ResponseInterface
    {
        if (!$this->findAppAndRole($id, $name)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeRole($this->role);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-eve-login/{eveLoginId}',
        operationId: 'userAppAddEveLogin',
        summary: 'Add an EVE login to an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'eveLoginId',
                in: 'path',
                description: 'ID of the EVE login.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'EVE login added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'EVE login and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addEveLogin(string $id, string $eveLoginId): ResponseInterface
    {
        if (!$this->findAppAndEveLogin($id, $eveLoginId)) {
            return $this->response->withStatus(404);
        }

        foreach ($this->application->getEveLogins() as $existingEveLogin) {
            if ($existingEveLogin->getId() === (int) $eveLoginId) {
                return $this->response->withStatus(204);
            }
        }

        $this->application->addEveLogin($this->eveLogin);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-eve-login/{eveLoginId}',
        operationId: 'userAppRemoveEveLogin',
        summary: 'Remove an EVE login from an app.',
        description: 'Needs role: app-admin',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'eveLoginId',
                in: 'path',
                description: 'ID of the EVE login.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'EVE login removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'EVE login and/or app not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeEveLogin(string $id, string $eveLoginId): ResponseInterface
    {
        if (!$this->findAppAndEveLogin($id, $eveLoginId)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeEveLogin($this->eveLogin);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-corporation/{corporationId}',
        operationId: 'userAppAddCorporation',
        summary: 'Add a corporation to an app.',
        description: 'Needs role: app-admin<br>'
            . 'Adds a corporation to an app.',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'corporationId',
                in: 'path',
                description: 'EVE corporation ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Corporation added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or corporation not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addCorporation(string $id, string $corporationId): ResponseInterface
    {
        if (!$this->findAppAndCorporation($id, $corporationId)) {
            return $this->response->withStatus(404);
        }

        foreach ($this->application->getCorporations() as $existingCorp) {
            if ($existingCorp->getId() === (int) $corporationId) {
                return $this->response->withStatus(204);
            }
        }

        $this->application->addCorporation($this->corp);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-corporation/{corporationId}',
        operationId: 'userAppRemoveCorporation',
        summary: 'Remove a corporation from an app.',
        description: 'Needs role: app-admin<br>'
            . 'Removes a corporation from an app.',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'corporationId',
                in: 'path',
                description: 'EVE corporation ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Corporation removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or corporation not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeCorporation(string $id, string $corporationId): ResponseInterface
    {
        if (!$this->findAppAndCorporation($id, $corporationId)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeCorporation($this->corp);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/add-access-group/{groupId}',
        operationId: 'userAppAddAccessGroup',
        summary: 'Add an access group to an app.',
        description: 'Needs role: app-admin<br>'
            . 'Adds an access group to an app.',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Access group added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addAccessGroup(string $id, string $groupId): ResponseInterface
    {
        if (!$this->findAppAndGroup($id, $groupId)) {
            return $this->response->withStatus(404);
        }

        $this->application->addAccessGroup($this->group);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/remove-access-group/{groupId}',
        operationId: 'userAppRemoveAccessGroup',
        summary: 'Remove an access group from an app.',
        description: 'Needs role: app-admin<br>'
            . 'Removes an access group from an app.',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Access group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeAccessGroup(string $id, string $groupId): ResponseInterface
    {
        if (!$this->findAppAndGroup($id, $groupId)) {
            return $this->response->withStatus(404);
        }

        $this->application->removeAccessGroup($this->group);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/app/{id}/change-secret',
        operationId: 'userAppChangeSecret',
        summary: 'Generates a new application secret. The new secret is returned, it cannot be retrieved afterwards.',
        description: 'Needs role: app-manager',
        tags: ['App'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the app.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The new secret.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'App not found.'),
            new OAS\Response(response: '500', description: 'Failed to created new secret.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function changeSecret(string $id, UserAuth $uas): ResponseInterface
    {
        $app = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if ($app === null) {
            return $this->response->withStatus(404);
        }

        // check if logged-in user is manager
        if (!$app->isManager($this->getUser($uas)->getPlayer())) {
            return $this->response->withStatus(403);
        }

        try {
            $secret = Crypto::hex(64);
        } catch (\Exception) {
            return $this->response->withStatus(500);
        }
        $hash = password_hash($secret, Crypto::PASSWORD_HASH, Crypto::PASSWORD_HASH_OPTIONS);

        $app->setSecret($hash);

        return $this->flushAndReturn(200, $secret);
    }

    private function findAppAndPlayer(string $id, string $playerId): bool
    {
        $playerEntity = $this->repositoryFactory->getPlayerRepository()->find((int) $playerId);
        if (!$this->findApp($id) || $playerEntity === null) {
            return false;
        }
        $this->player = $playerEntity;

        return true;
    }

    private function findAppAndGroup(string $appId, string $groupId): bool
    {
        $groupEntity = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);
        if (!$this->findApp($appId) || $groupEntity === null) {
            return false;
        }
        $this->group = $groupEntity;

        return true;
    }

    private function findAppAndRole(string $id, string $name): bool
    {
        $roleEntity = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $name]);
        if (
            !$this->findApp($id)
            || !$roleEntity
            || !in_array($roleEntity->getName(), self::AVAILABLE_ROLES)
        ) {
            return false;
        }
        $this->role = $roleEntity;

        return true;
    }

    private function findAppAndEveLogin(string $id, string $eveLoginId): bool
    {
        $eveLogin = $this->repositoryFactory->getEveLoginRepository()->find($eveLoginId);
        if (!$this->findApp($id) || !$eveLogin) {
            return false;
        }
        $this->eveLogin = $eveLogin;

        return true;
    }

    private function findApp(string $id): bool
    {
        $applicationEntity = $this->repositoryFactory->getAppRepository()->find((int) $id);
        if (!$applicationEntity) {
            return false;
        }
        $this->application = $applicationEntity;

        return true;
    }

    private function findAppAndCorporation(string $appId, string $corpId): bool
    {
        $corpEntity = $this->repositoryFactory->getCorporationRepository()->find((int) $corpId);
        if (!$this->findApp($appId) || $corpEntity === null) {
            return false;
        }
        $this->corp = $corpEntity;

        return true;
    }
}
