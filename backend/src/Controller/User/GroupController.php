<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Group;
use Neucore\Entity\GroupApplication;
use Neucore\Entity\Player;
use Neucore\Entity\Role;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\Account;
use Neucore\Service\AccountGroup;
use Neucore\Service\ObjectManager;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Group', description: 'Group management.')]
class GroupController extends BaseController
{
    private const TYPE_MANAGERS = 'managers';

    private const TYPE_MEMBERS = 'members';

    private UserAuth $userAuth;

    private Account $account;

    private AccountGroup $accountGroup;

    private string $namePattern = "/^[-._a-zA-Z\d]+$/";

    private ?Group $group = null;

    private ?Player $player = null;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        UserAuth $userAuth,
        Account $account,
        AccountGroup $accountGroup,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->userAuth = $userAuth;
        $this->account = $account;
        $this->accountGroup = $accountGroup;
    }

    #[OAS\Operation\Get(
        path: '/user/group/all',
        operationId: 'userGroupAll',
        summary: 'List all groups.',
        description: 'Needs role: app-admin, group-admin, watchlist-admin, plugin-admin or user-manager',
        tags: ['Group'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function all(): ResponseInterface
    {
        return $this->withJson($this->repositoryFactory->getGroupRepository()->findBy([], ['name' => 'ASC']));
    }

    #[OAS\Operation\Get(
        path: '/user/group/public',
        operationId: 'userGroupPublic',
        summary: 'List all public groups that the player can join.',
        description: 'Needs role: user',
        tags: ['Group'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function public(): ResponseInterface
    {
        $publicGroups = $this->repositoryFactory->getGroupRepository()->findBy(
            ['visibility' => Group::VISIBILITY_PUBLIC],
            ['name' => 'ASC'],
        );

        // check required groups
        $groups = [];
        $player = $this->getUser($this->userAuth)->getPlayer();
        foreach ($publicGroups as $publicGroup) {
            if ($player->isAllowedMember($publicGroup)) {
                $publicGroup->setIsAutoManaged();
                $groups[] = $publicGroup;
            }
        }

        return $this->withJson($groups);
    }

    #[OAS\Operation\Post(
        path: '/user/group/create',
        operationId: 'userGroupCreate',
        summary: 'Create a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    type: 'object',
                    properties: [
                        new OAS\Property(
                            property: 'name',
                            schema: new OAS\Schema(description: 'Name of the group.', type: 'string', maxLength: 64, pattern: '^[-._a-zA-Z0-9]+$'),
                        ),
                    ],
                    required: ['name'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '201',
                description: 'The new group.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '400', description: 'Group name is invalid.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '409', description: 'A group with this name already exists.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $name = $this->getBodyParam($request, 'name', '');
        if (!preg_match($this->namePattern, $name)) {
            return $this->response->withStatus(400);
        }

        if ($this->otherGroupExists($name)) {
            return $this->response->withStatus(409);
        }

        $newGroup = new Group();
        $newGroup->setName($name);

        $this->objectManager->persist($newGroup);

        return $this->flushAndReturn(201, $newGroup);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/rename',
        operationId: 'userGroupRename',
        summary: 'Rename a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
                            schema: new OAS\Schema(description: 'New name for the group.', type: 'string', maxLength: 64, pattern: '^[-._a-zA-Z0-9]+$'),
                        ),
                    ],
                    required: ['name'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Group was renamed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '400', description: 'Group name is invalid.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
            new OAS\Response(response: '409', description: 'A group with this name already exists.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function rename(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        $name = $this->getBodyParam($request, 'name', '');
        if (!preg_match($this->namePattern, $name)) {
            return $this->response->withStatus(400);
        }

        if ($this->otherGroupExists($name, $this->group->getId())) {
            return $this->response->withStatus(409);
        }

        $this->group->setName($name);

        return $this->flushAndReturn(200, $this->group);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/update-description',
        operationId: 'userGroupUpdateDescription',
        summary: 'Update group description.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
                            property: 'description',
                            schema: new OAS\Schema(description: 'The description for the group.', type: 'string', maxLength: 1024),
                        ),
                    ],
                    required: ['description'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Description was updated.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function updateDescription(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        $description = $this->getBodyParam($request, 'description', '');
        $this->group->setDescription($description);

        return $this->flushAndReturn(200, $this->group);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/set-visibility/{choice}',
        operationId: 'setVisibility',
        summary: 'Change visibility of a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'choice',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'string', enum: ['private', 'public']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Visibility changed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '400', description: "Invalid 'choice' parameter."),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function setVisibility(string $id, string $choice): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        try {
            $this->group->setVisibility($choice);
        } catch (\Exception) {
            return $this->response->withStatus(400);
        }

        return $this->flushAndReturn(200, $this->group);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/set-auto-accept/{choice}',
        operationId: 'userGroupSetAutoAccept',
        summary: 'Change the auto-accept setting of a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'choice',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'string', enum: ['on', 'off']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Auto-accept changed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '400', description: "Invalid 'choice' parameter."),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function setAutoAccept(string $id, string $choice): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        if (!in_array($choice, ['on', 'off'])) {
            return $this->response->withStatus(400);
        }

        $this->group->setAutoAccept($choice === 'on');

        return $this->flushAndReturn(200, $this->group);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/set-is-default/{choice}',
        operationId: 'userGroupSetIsDefault',
        summary: 'Change the is-default setting of a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'choice',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'string', enum: ['on', 'off']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Is-default changed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '400', description: "Invalid 'choice' parameter."),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function setIsDefault(string $id, string $choice): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        if (!in_array($choice, ['on', 'off'])) {
            return $this->response->withStatus(400);
        }

        $this->group->setIsDefault($choice === 'on');

        return $this->flushAndReturn(200, $this->group);
    }

    #[OAS\Operation\Delete(
        path: '/user/group/{id}/delete',
        operationId: 'userGroupDelete',
        summary: 'Delete a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group was deleted.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function delete(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        $this->objectManager->remove($this->group);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/managers',
        operationId: 'userGroupManagers',
        summary: 'List all managers of a group.',
        description: 'Needs role: group-admin, group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name. Only id and name, and roles for users with'
                    . ' group-admin role, properties are returned.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function managers(string $id): ResponseInterface
    {
        $user = $this->getUser($this->userAuth)->getPlayer();
        $withRole = $user->hasRole(Role::GROUP_ADMIN);

        return $this->getPlayersFromGroup($id, self::TYPE_MANAGERS, false, $withRole);
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/corporations',
        operationId: 'corporations',
        summary: 'List all corporations of a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations ordered by name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function corporations(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($this->group->getCorporations());
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/alliances',
        operationId: 'alliances',
        summary: 'List all alliances of a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of alliances ordered by name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Alliance'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function alliances(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($this->group->getAlliances());
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/required-groups',
        operationId: 'requiredGroups',
        summary: 'List all required groups of a group.',
        description: 'Needs role: group-admin, group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups ordered by name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function requiredGroups(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($this->group->getRequiredGroups());
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/add-required/{groupId}',
        operationId: 'addRequiredGroup',
        summary: 'Add required group to a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group to add.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group(s) not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addRequiredGroup(string $id, string $groupId): ResponseInterface
    {
        $requiredGroup = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);
        $this->findGroup($id);
        if (!$this->group || !$requiredGroup) {
            return $this->response->withStatus(404);
        }

        $this->group->addRequiredGroup($requiredGroup);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/remove-required/{groupId}',
        operationId: 'removeRequiredGroup',
        summary: 'Remove required group from a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group to remove.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group(s) not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeRequiredGroup(string $id, string $groupId): ResponseInterface
    {
        $requiredGroup = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);
        $this->findGroup($id);
        if (!$this->group || !$requiredGroup) {
            return $this->response->withStatus(404);
        }

        $this->group->removeRequiredGroup($requiredGroup);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/forbidden-groups',
        operationId: 'userGroupForbiddenGroups',
        summary: 'List all forbidden groups of a group.',
        description: 'Needs role: group-admin, group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups ordered by name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function forbiddenGroups(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($this->group->getForbiddenGroups());
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/add-forbidden/{groupId}',
        operationId: 'userGroupAddForbiddenGroup',
        summary: 'Add forbidden group to a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group to add.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group(s) not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addForbiddenGroup(string $id, string $groupId): ResponseInterface
    {
        $forbiddenGroup = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);
        $this->findGroup($id);
        if (!$this->group || !$forbiddenGroup) {
            return $this->response->withStatus(404);
        }

        $this->group->addForbiddenGroup($forbiddenGroup);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/remove-forbidden/{groupId}',
        operationId: 'userGroupRemoveForbiddenGroup',
        summary: 'Remove forbidden group from a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'groupId',
                in: 'path',
                description: 'ID of the group to remove.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group(s) not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeForbiddenGroup(string $id, string $groupId): ResponseInterface
    {
        $forbiddenGroup = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);
        $this->findGroup($id);
        if (!$this->group || !$forbiddenGroup) {
            return $this->response->withStatus(404);
        }

        $this->group->removeForbiddenGroup($forbiddenGroup);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/add-manager/{pid}',
        operationId: 'userGroupAddManager',
        summary: 'Assign a player as manager to a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
            new OAS\Response(response: '404', description: 'Player and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addManager(string $id, string $pid): ResponseInterface
    {
        return $this->addPlayerAs($id, $pid, 'manager', false);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/remove-manager/{pid}',
        operationId: 'userGroupRemoveManager',
        summary: 'Remove a manager (player) from a group.',
        description: 'Needs role: group-admin',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
            new OAS\Response(response: '404', description: 'Player and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeManager(string $id, string $pid): ResponseInterface
    {
        return $this->removePlayerFrom($id, $pid, self::TYPE_MANAGERS, false);
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/applications',
        operationId: 'applications',
        summary: 'List all applications of a group.',
        description: 'Needs role: group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of group applications ordered by created date.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/GroupApplication'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function applications(string $id): ResponseInterface
    {
        $this->findGroup($id);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        if (!$this->checkManager($this->group)) {
            return $this->response->withStatus(403);
        }

        $apps = $this->repositoryFactory->getGroupApplicationRepository()->findBy(['group' => $id]);

        return $this->withJson($apps);
    }

    #[OAS\Operation\Put(
        path: '/user/group/accept-application/{id}',
        operationId: 'acceptApplication',
        summary: "Accept a player's request to join a group.",
        description: 'Needs role: group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the application.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Application accepted.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Application not found.'),
            new OAS\Response(response: '400', description: 'Player is not allowed to be a member of the group.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function acceptApplication(string $id): ResponseInterface
    {
        return $this->handleApplication($id, 'accept');
    }

    #[OAS\Operation\Put(
        path: '/user/group/deny-application/{id}',
        operationId: 'denyApplication',
        summary: "Deny a player's request to join a group.",
        description: 'Needs role: group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the application.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Application denied.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Application not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function denyApplication(string $id): ResponseInterface
    {
        return $this->handleApplication($id, 'deny');
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/add-member/{pid}',
        operationId: 'addMember',
        summary: 'Adds a player to a group.',
        description: 'Needs role: group-manager or user-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
            new OAS\Response(response: '204', description: 'Player added.'),
            new OAS\Response(
                response: '400',
                description: 'This player is not a member of one of the required groups.',
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addMember(string $id, string $pid): ResponseInterface
    {
        return $this->addPlayerAs($id, $pid, 'member', true);
    }

    #[OAS\Operation\Put(
        path: '/user/group/{id}/remove-member/{pid}',
        operationId: 'removeMember',
        summary: 'Remove player from a group.',
        description: 'Needs role: group-manager or user-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the group.',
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
            new OAS\Response(response: '204', description: 'Player removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeMember(string $id, string $pid): ResponseInterface
    {
        return $this->removePlayerFrom($id, $pid, self::TYPE_MEMBERS, true);
    }

    #[OAS\Operation\Get(
        path: '/user/group/{id}/members',
        operationId: 'userGroupMembers',
        summary: 'List all members of a group.',
        description: 'Needs role: group-admin, group-manager',
        tags: ['Group'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Group ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of players ordered by name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Player'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function members(string $id): ResponseInterface
    {
        $user = $this->getUser($this->userAuth)->getPlayer();
        $onlyIfManager = !$user->hasRole(Role::GROUP_ADMIN);

        return $this->getPlayersFromGroup($id, self::TYPE_MEMBERS, $onlyIfManager, false);
    }

    /**
     * Returns true if another group with that name already exists.
     *
     * @param string $name Group name.
     * @param int|null $id Group ID.
     * @return boolean
     */
    private function otherGroupExists(string $name, ?int $id = null): bool
    {
        $otherGroup = $this->repositoryFactory->getGroupRepository()->findOneBy(['name' => $name]);

        if ($otherGroup === null) {
            return false;
        }

        if ($otherGroup->getId() === $id) {
            return false;
        }

        return true;
    }

    private function getPlayersFromGroup(
        string $groupId,
        string $type,
        bool $onlyIfManager,
        bool $withRoles,
    ): ResponseInterface {
        $this->findGroup($groupId);
        if (!$this->group) {
            return $this->response->withStatus(404);
        }

        if ($onlyIfManager && !$this->checkManager($this->group)) {
            return $this->response->withStatus(403);
        }

        $players = [];
        if ($type === self::TYPE_MANAGERS) {
            $players = $this->group->getManagers();
        } elseif ($type === self::TYPE_MEMBERS) {
            $players = $this->repositoryFactory->getGroupRepository()
                ->getMembersWithCorporationAndAlliance($this->group->getId());
        }

        $ret = [];
        foreach ($players as $player) {
            if ($player instanceof Player) {
                $result = $player->jsonSerialize(true);
            } else { // result from getMembersWithCorporationAndAlliance()
                $result = [
                    'id' => $player['player_id'],
                    'name' => $player['player_name'],
                    'characterId' => $player['character_id'],
                    'corporationName' => $player['corporation_name'],
                    'allianceName' => $player['alliance_name'],
                ];
            }
            if ($withRoles && $player instanceof Player) {
                $result['roles'] = $player->getRoles();
            }
            $ret[] = $result;
        }

        return $this->withJson($ret);
    }

    private function addPlayerAs(
        string $groupId,
        string $playerId,
        string $type,
        bool $onlyIfManager,
    ): ResponseInterface {
        $this->findGroupAndPlayer($groupId, $playerId);
        if (!$this->group || !$this->player) {
            return $this->response->withStatus(404);
        }

        if ($onlyIfManager && !$this->checkManager($this->group) && !$this->isUserManager()) {
            return $this->response->withStatus(403);
        }

        if ($type === 'manager' && !$this->player->hasManagerGroup($this->group->getId())) {
            if (!$this->account->mayHaveRole($this->player, Role::GROUP_MANAGER)) {
                return $this->response->withStatus(400);
            }
            $this->group->addManager($this->player); // needed to persist
            $this->player->addManagerGroup($this->group); // needed for check in syncManagerRole()
            $this->account->syncManagerRole($this->player, Role::GROUP_MANAGER);
        } elseif ($type === 'member' && !$this->player->hasGroup($this->group->getId())) {
            if (!$this->player->isAllowedMember($this->group)) {
                return $this->response->withStatus(400);
            }
            $this->player->addGroup($this->group);
            $this->account->updateGroups($this->player->getId());
        }

        return $this->flushAndReturn(204);
    }

    private function removePlayerFrom(
        string $groupId,
        string $playerId,
        string $type,
        bool $onlyIfManager,
    ): ResponseInterface {
        $this->findGroupAndPlayer($groupId, $playerId);
        if (!$this->group || !$this->player) {
            return $this->response->withStatus(404);
        }

        if ($onlyIfManager && !$this->checkManager($this->group) && !$this->isUserManager()) {
            return $this->response->withStatus(403);
        }

        if ($type === self::TYPE_MANAGERS) {
            $this->group->removeManager($this->player); // needed to persist
            $this->player->removeManagerGroup($this->group); // needed for check in syncManagerRole()
            $this->account->syncManagerRole($this->player, Role::GROUP_MANAGER);
        } elseif ($type === self::TYPE_MEMBERS) {
            $this->accountGroup->removeGroupAndApplication($this->player, $this->group);
            $this->account->updateGroups($this->player->getId());
        }

        return $this->flushAndReturn(204);
    }

    /**
     * @param string $id application ID
     * @param string $action "accept" or "deny"
     * @return ResponseInterface
     */
    private function handleApplication(string $id, string $action): ResponseInterface
    {
        $app = $this->repositoryFactory->getGroupApplicationRepository()->find($id);

        if (!$app) {
            return $this->response->withStatus(404);
        }

        $group = $app->getGroup();

        if (!$this->checkManager($group)) {
            return $this->response->withStatus(403);
        }

        if ($action === 'accept') {
            $player = $app->getPlayer();
            if (!$player->isAllowedMember($group)) {
                return $this->response->withStatus(400);
            }
            $app->setStatus(GroupApplication::STATUS_ACCEPTED);
            if (!$player->hasGroup($group->getId())) {
                $player->addGroup($group);
                $this->account->updateGroups($player->getId());
            }
        } elseif ($action === 'deny') {
            $app->setStatus(GroupApplication::STATUS_DENIED);
        }

        return $this->flushAndReturn(204);
    }

    private function findGroup(string $id): bool
    {
        $groupEntity = $this->repositoryFactory->getGroupRepository()->find((int) $id);
        if ($groupEntity === null) {
            return false;
        }
        $this->group = $groupEntity;

        return true;
    }

    private function findGroupAndPlayer(string $groupId, string $playerId): void
    {
        $playerEntity = $this->repositoryFactory->getPlayerRepository()->find((int) $playerId);
        if (!$this->findGroup($groupId) || $playerEntity === null) {
            return;
        }
        $this->player = $playerEntity;
    }

    /**
     * Checks if current logged-in user is manager of a group.
     *
     * @param Group $group
     * @return boolean
     */
    private function checkManager(Group $group): bool
    {
        $currentPlayer = $this->getUser($this->userAuth)->getPlayer();
        foreach ($currentPlayer->getManagerGroups() as $mg) {
            if ($mg->getId() === $group->getId()) {
                return true;
            }
        }

        return false;
    }

    private function isUserManager(): bool
    {
        return $this->getUser($this->userAuth)->getPlayer()->hasRole(Role::USER_MANAGER);
    }
}
