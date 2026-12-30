<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\EsiToken;
use Neucore\Entity\EveLogin;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tkhamez\Eve\API\Model\CharactersCharacterIdRolesGet;
use OpenApi\Spec as OAS;

class SettingsEveLoginController extends BaseController
{
    private string $namePattern = "/^[-._a-zA-Z0-9]+$/";

    #[OAS\Operation\Post(
        path: '/user/settings/eve-login/{name}',
        operationId: 'userSettingsEveLoginCreate',
        summary: 'Create a new login.',
        description: 'Needs role: settings',
        tags: ['Settings'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'The new login name.',
                required: true,
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '201',
                description: 'The new login.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/EveLogin'),
            ),
            new OAS\Response(response: '400', description: 'Login name is invalid.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '409', description: 'A login with this ID already exists.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function create(string $name): ResponseInterface
    {
        if (!preg_match($this->namePattern, $name) || str_starts_with($name, EveLogin::INTERNAL_LOGIN_PREFIX)) {
            return $this->response->withStatus(400);
        }

        $existingLogin = $this->repositoryFactory->getEveLoginRepository()->findOneBy(['name' => $name]);
        if ($existingLogin) {
            return $this->response->withStatus(409);
        }

        $login = (new EveLogin())->setName($name);
        $this->objectManager->persist($login);

        return $this->flushAndReturn(201, $login);
    }

    #[OAS\Operation\Delete(
        path: '/user/settings/eve-login/{id}',
        operationId: 'userSettingsEveLoginDelete',
        summary: 'Delete login.',
        description: 'Needs role: settings',
        tags: ['Settings'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'The login ID.',
                required: true,
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(response: '204', description: 'Login was deleted.'),
            new OAS\Response(response: '400', description: 'Protected login.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Login not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function delete(string $id): ResponseInterface
    {
        $login = $this->repositoryFactory->getEveLoginRepository()->find((int) $id);
        if (!$login) {
            return $this->response->withStatus(404);
        }

        if (in_array($login->getName(), EveLogin::INTERNAL_LOGIN_NAMES)) {
            return $this->response->withStatus(400);
        }

        $this->objectManager->remove($login);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/settings/eve-login/{id}/tokens',
        operationId: 'userSettingsEveLoginTokens',
        summary: 'List ESI tokens from an EVE login.',
        description: 'Needs role: settings',
        tags: ['Settings'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'The login ID. The default login is not allowed.',
                required: true,
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of tokens.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/EsiToken'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Login not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function tokens(string $id): ResponseInterface
    {
        $login = $this->repositoryFactory->getEveLoginRepository()->find((int) $id);
        if (!$login) {
            return $this->response->withStatus(404);
        }

        if ($login->getName() === EveLogin::NAME_DEFAULT) {
            return $this->response->withStatus(403);
        }

        // For ~43k tokens this will result in an out-of-memory error from Doctrine with a 256MB limit.
        $tokens = array_map(function (EsiToken $esiToken) {
            return $esiToken->jsonSerialize(true);
        }, $login->getEsiTokens());

        return $this->withJson($tokens);
    }

    #[OAS\Operation\Get(
        path: '/user/settings/eve-login/list',
        operationId: 'userSettingsEveLoginList',
        summary: 'List all logins.',
        description: 'Needs role: user',
        tags: ['Settings'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of logins.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/EveLogin'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function list(): ResponseInterface
    {
        $logins = $this->repositoryFactory->getEveLoginRepository()->findBy([], ['name' => 'ASC']);
        return $this->withJson($logins);
    }

    #[OAS\Operation\Put(
        path: '/user/settings/eve-login',
        operationId: 'userSettingsEveLoginUpdate',
        summary: 'Update login.',
        description: 'Needs role: settings',
        tags: ['Settings'],
        requestBody: new OAS\RequestBody(
            description: 'JSON encoded data.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(ref: '#/components/schemas/EveLogin'),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The updated login.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/EveLogin'),
            ),
            new OAS\Response(response: '400', description: 'Invalid body or invalid login name.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Login not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!$data instanceof \stdClass || !EveLogin::isValidObject($data) || empty($data->id) || empty($data->name)) {
            return $this->response->withStatus(400);
        }

        $login = $this->repositoryFactory->getEveLoginRepository()->find((int) $data->id);
        if (!$login) {
            return $this->response->withStatus(404);
        }

        if (
            !preg_match($this->namePattern, $data->name)
            || str_starts_with($data->name, EveLogin::INTERNAL_LOGIN_PREFIX)
        ) {
            return $this->response->withStatus(400);
        }

        $login->setName($data->name);
        $login->setDescription($data->description);
        $login->setEsiScopes($data->esiScopes);
        $login->setEveRoles($data->eveRoles);

        return $this->flushAndReturn(200, $login);
    }

    #[OAS\Operation\Get(
        path: '/user/settings/eve-login/roles',
        operationId: 'userSettingsEveLoginRoles',
        summary: "List in-game roles (without HQ, base and other 'Hangar Access' and 'Container Access' roles).",
        description: 'Needs role: settings',
        tags: ['Settings'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of roles.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(type: 'string')),
            ),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function roles(): ResponseInterface
    {
        return $this->withJson((new CharactersCharacterIdRolesGet())->getRolesAllowableValues());
    }
}
