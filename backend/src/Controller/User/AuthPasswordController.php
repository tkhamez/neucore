<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Service\UserAuth;
use Neucore\Util\Crypto;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

class AuthPasswordController extends BaseController
{
    #[OAS\Operation\Post(
        path: '/user/auth/password-generate',
        operationId: 'userAuthPasswordGenerate',
        summary: 'Generates the password for a user.',
        tags: ['Auth'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The new password.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: 'Failed to created new password.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function generatePassword(UserAuth $userAuth): ResponseInterface
    {
        $user = $this->getUser($userAuth);

        try {
            $password = Crypto::chars(random_int(16, 19), Crypto::CHARS_PASSWORD);
        } catch (\Exception) {
            return $this->response->withStatus(500);
        }
        $hash = password_hash($password, Crypto::PASSWORD_HASH, Crypto::PASSWORD_HASH_OPTIONS);

        $user->getPlayer()->setPassword($hash);

        return $this->flushAndReturn(200, $password);
    }

    #[OAS\Operation\Post(
        path: '/user/auth/password-login',
        operationId: 'userAuthPasswordLogin',
        summary: 'Password login.',
        tags: ['Auth'],
        requestBody: new OAS\RequestBody(
            description: 'User ID and password.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    properties: [
                        new OAS\Property(property: 'playerId', schema: new OAS\Schema(type: 'string')),
                        new OAS\Property(property: 'password', schema: new OAS\Schema(type: 'string')),
                    ],
                    required: ['playerId', 'password'],
                ),
            ),
        ),
        responses: [
            new OAS\Response(response: '204', description: 'Login success.'),
            new OAS\Response(response: '400', description: 'Invalid request.'),
            new OAS\Response(response: '401', description: 'Login failed.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'CSRF')],
    )]
    public function login(ServerRequestInterface $request, UserAuth $userAuth): ResponseInterface
    {
        $playerId = $this->getBodyParam($request, 'playerId');
        $password = $this->getBodyParam($request, 'password');

        if (!is_scalar($playerId) || !is_scalar($password)) {
            return $this->response->withStatus(400);
        }

        $playerId = (int) $playerId;
        $password = (string) $password;
        if ($playerId === 0 || $password === '') {
            return $this->response->withStatus(400);
        }

        $player = $this->repositoryFactory->getPlayerRepository()->find($playerId);
        if (!$player || !($mainCharacter = $player->getMain())) {
            // prevent response timing attack
            // @phpstan-ignore function.resultUnused
            password_verify($password, Crypto::DUMMY_HASH);

            return $this->response->withStatus(401);
        }

        if (!password_verify($password, $player->getPassword())) {
            return $this->response->withStatus(401);
        }

        if (
            password_needs_rehash(
                $player->getPassword(),
                Crypto::PASSWORD_HASH,
                Crypto::PASSWORD_HASH_OPTIONS,
            )
        ) {
            $player->setPassword(
                password_hash($password, Crypto::PASSWORD_HASH, Crypto::PASSWORD_HASH_OPTIONS),
            );
            $this->objectManager->flush();
        }

        $userAuth->loginCharacter($mainCharacter);

        $this->response = $this->response->withHeader(AuthController::HEADER_LOGIN, '1');

        return $this->response->withStatus(204);
    }
}
