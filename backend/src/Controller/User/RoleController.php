<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Group;
use Neucore\Entity\Role;
use Psr\Http\Message\ResponseInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Role', description: 'Role management.')]
class RoleController extends BaseController
{
    private ?Role $role = null;

    private ?Group $group = null;

    #[OAS\Operation\Get(
        path: '/user/role/{roleName}/required-groups',
        operationId: 'userRoleRequiredGroups',
        summary: 'List all required groups of a role.',
        description: 'Needs role: user-admin',
        tags: ['Role'],
        parameters: [
            new OAS\Parameter(
                name: 'roleName',
                in: 'path',
                description: 'Role name.',
                required: true,
                schema: new OAS\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of required groups.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Group')),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Role not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function getRequiredGroups(string $roleName): ResponseInterface
    {
        $role = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $roleName]);

        if (!$role) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($role->getRequiredGroups());
    }

    #[OAS\Operation\Put(
        path: '/user/role/{roleName}/add-required-group/{groupId}',
        operationId: 'userRoleAddRequiredGroup',
        summary: 'Add a group as a requirement to the role.',
        description: 'Needs role: user-admin',
        tags: ['Role'],
        parameters: [
            new OAS\Parameter(
                name: 'roleName',
                in: 'path',
                description: 'Name of the role.',
                required: true,
                schema: new OAS\Schema(type: 'string'),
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
            new OAS\Response(response: '204', description: 'Group added.'),
            new OAS\Response(response: '403', description: 'Not authorized or role not allowed.'),
            new OAS\Response(response: '404', description: 'Role and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addRequiredGroups(string $roleName, string $groupId): ResponseInterface
    {
        $response = $this->fetchEntitiesAndValidate($roleName, (int) $groupId);
        if ($response) {
            return $response;
        }

        if ($this->role && $this->group) {
            $this->role->addRequiredGroup($this->group);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/role/{roleName}/remove-required-group/{groupId}',
        operationId: 'userRoleRemoveRequiredGroup',
        summary: 'Remove a group from being a requirement from the role.',
        description: 'Needs role: user-admin',
        tags: ['Role'],
        parameters: [
            new OAS\Parameter(
                name: 'roleName',
                in: 'path',
                description: 'Name of the role.',
                required: true,
                schema: new OAS\Schema(type: 'string'),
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
            new OAS\Response(response: '204', description: 'Group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Role and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeRequiredGroups(string $roleName, string $groupId): ResponseInterface
    {
        $response = $this->fetchEntitiesAndValidate($roleName, (int) $groupId);
        if ($response) {
            return $response;
        }

        if ($this->role && $this->group) {
            $this->role->removeRequiredGroup($this->group);
        }

        return $this->flushAndReturn(204);
    }

    private function fetchEntitiesAndValidate(string $roleName, int $groupId): ?ResponseInterface
    {
        $this->role = $this->repositoryFactory->getRoleRepository()->findOneBy(['name' => $roleName]);
        $this->group = $this->repositoryFactory->getGroupRepository()->find($groupId);

        if (!$this->role || !$this->group) {
            return $this->response->withStatus(404);
        }

        if (!in_array($this->role->getName(), Role::ROLES_WITH_GROUP_REQUIREMENT)) {
            return $this->response->withStatus(403);
        }

        return null;
    }
}
