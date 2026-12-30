<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Character;
use Neucore\Entity\Plugin;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Exception;
use Neucore\Plugin\Data\ServiceAccountData;
use Neucore\Plugin\ServiceInterface;
use Neucore\Service\AccountGroup;
use Neucore\Service\ObjectManager;
use Neucore\Service\PluginLoader;
use Neucore\Service\PluginService;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Service', description: 'Service management.')] // The schema for Neucore\Plugin\ServiceAccountData:
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'characterId', schema: new OAS\Schema(type: 'integer', format: 'int64')),
        new OAS\Property(property: 'username', schema: new OAS\Schema(type: 'string', nullable: true)),
        new OAS\Property(property: 'password', schema: new OAS\Schema(type: 'string', nullable: true)),
        new OAS\Property(property: 'email', schema: new OAS\Schema(type: 'string', nullable: true)),
        new OAS\Property(
            property: 'status',
            schema: new OAS\Schema(
                type: 'string',
                nullable: true,
                enum: ['Pending', 'Active', 'Deactivated', 'Unknown'],
            ),
        ),
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string', nullable: true)),
    ],
    required: ['characterId', 'username', 'password', 'email', 'status', 'name'],
    component: 'ServiceAccountData',
)]
class ServiceController extends BaseController
{
    private int $responseErrorCode = 200;

    public function __construct(
        ResponseInterface $response,
        ObjectManager     $objectManager,
        RepositoryFactory $repositoryFactory,
        private readonly LoggerInterface $log,
        private readonly PluginService $pluginService,
        private readonly PluginLoader $pluginLoader,
        private readonly UserAuth $userAuth,
        private readonly AccountGroup $accountGroup,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);
    }

    #[OAS\Operation\Get(
        path: '/user/service/{id}/get',
        operationId: 'serviceGet',
        summary: 'Returns service.',
        description: 'Needs role: user',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the service.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The service.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Plugin'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Service not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function get(string $id): ResponseInterface
    {
        $plugin = $this->getPlugin((int) $id);
        if (!$plugin) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        return $this->withJson($plugin->jsonSerialize(false, false, false));
    }

    #[OAS\Operation\Get(
        path: '/user/service/{id}/accounts',
        operationId: 'serviceAccounts',
        summary: "Returns all player's service accounts for a service.",
        description: 'Needs role: user',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Service ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The player property contains only the id and name.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/ServiceAccountData'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Service not found.'),
            new OAS\Response(response: '500', description: 'In the event of an error when retrieving accounts.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function accounts(string $id, UserAuth $userAuth): ResponseInterface
    {
        $serviceImplementation = $this->getPluginAndServiceImplementation((int) $id);
        if (!$serviceImplementation) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        try {
            $accountData = $this->pluginLoader->getAccounts(
                $serviceImplementation,
                $this->getUser($userAuth)->getPlayer()->getCharacters(),
            );
        } catch (Exception) {
            return $this->response->withStatus(500);
        }

        return $this->withJson($accountData);
    }

    #[OAS\Operation\Post(
        path: '/user/service/{id}/register',
        operationId: 'serviceRegister',
        summary: 'Registers or reactivates an account with a service.',
        description: 'Needs role: group-user',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Service ID.',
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
                            property: 'email',
                            schema: new OAS\Schema(description: 'E-mail address.', type: 'string', maxLength: 255),
                        ),
                    ],
                ),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Registered successfully.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/ServiceAccountData'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Service not found.'),
            new OAS\Response(
                response: '409',
                description: 'Different errors, see body text.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '500', description: 'Registration failed.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function register(string $id, ServerRequestInterface $request, UserAuth $userAuth): ResponseInterface
    {
        $emailAddress = $this->sanitizePrintable($this->getBodyParam($request, 'email', ''));

        // get main character
        $player = $this->getUser($userAuth)->getPlayer();
        $main = $player->getMain();
        if (!$main) {
            return $this->withJson('no_main', 409);
        }

        $plugin = $this->getPlugin((int) $id);
        if (!$plugin) {
            return $this->response->withStatus($this->responseErrorCode);
        }
        $serviceImplementation = $this->getServiceImplementation($plugin);
        if (!$serviceImplementation) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        // check if a new account may be created
        $oneAccountOnly = $plugin->getConfigurationFile()?->oneAccount;
        if ($oneAccountOnly) {
            $characters = $player->getCharacters();
        } else {
            $characters = [$main];
        }
        try {
            $accounts = $this->pluginLoader->getAccounts($serviceImplementation, $characters, false);
        } catch (Exception) {
            return $this->response->withStatus(500);
        }
        if (
            !empty($accounts)
            && (
                $oneAccountOnly

                // Check status of main character. Note: this method is also used to reactivate deactivated accounts,
                // for example for services that do not support account updates.
                || !in_array(
                    $accounts[0]->getStatus(),
                    [ServiceAccountData::STATUS_DEACTIVATED, ServiceAccountData::STATUS_UNKNOWN],
                )
            )
        ) {
            return $this->withJson($oneAccountOnly ? 'second_account' : 'already_registered', 409);
        }

        try {
            $accountData = $serviceImplementation->register(
                $main->toCoreCharacter(),
                $this->accountGroup->getCoreGroups($player),
                $emailAddress,
                $player->getCharactersId(),
            );
        } catch (Exception $e) {
            if ($e->getMessage() !== '') {
                return $this->withJson($e->getMessage(), 409);
            } else {
                return $this->response->withStatus(500);
            }
        }
        return $this->withJson($accountData);
    }

    #[OAS\Operation\Put(
        path: '/user/service/{id}/update-account/{characterId}',
        operationId: 'serviceUpdateAccount',
        summary: 'Update an account.',
        description: 'Needs role: user',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Service ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'characterId',
                in: 'path',
                description: "A character ID from the player's account.",
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(response: '200', description: 'Account updated.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '404',
                description: "Service, character or character's service account not found.",
            ),
            new OAS\Response(
                response: '409',
                description: 'Different errors, see body text.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '500', description: 'Error during update.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function updateAccount(string $id, string $characterId, UserAuth $userAuth): ResponseInterface
    {
        $serviceImplementation = $this->getPluginAndServiceImplementation((int) $id);
        $validCharacter = $this->validateCharacter((int) $characterId, $userAuth);
        if (!$serviceImplementation || !$validCharacter) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        // Check that there is an account for the character.
        $account = $this->getAccountOfCharacter($serviceImplementation, $validCharacter);
        if (!$account) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        // Update account.
        $error = $this->pluginService->updateServiceAccount($validCharacter, $serviceImplementation);
        if (!empty($error)) {
            return $this->withJson($error, 409);
        } elseif ($error === '') {
            return $this->response->withStatus(500);
        }

        return $this->response->withStatus(204);
    }

    #[OAS\Operation\Put(
        path: '/user/service/update-all-accounts/{playerId}',
        operationId: 'serviceUpdateAllAccounts',
        summary: 'Update all service accounts of one player.',
        description: 'Needs role: user-admin, user-manager, group-admin, app-admin, user-chars, tracking or watchlist',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'playerId',
                in: 'path',
                description: 'The player ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Account(s) updated.',
                content: new OAS\MediaType\Json(type: 'integer'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Player not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function updateAllAccounts(string $playerId): ResponseInterface
    {
        // Note that user with the role tracking or watchlist should only update accounts from
        // the respective lists, but there's no harm allowing them to update all as long as
        // this does not return any data, otherwise this would need to check permissions like it's done
        // for /user/player/{id}/characters.

        $player = $this->repositoryFactory->getPlayerRepository()->find((int) $playerId);
        if (!$player) {
            return $this->response->withStatus(404);
        }

        $updated = $this->pluginService->updatePlayerAccounts($player);

        // Do not return account data because roles tracking and watchlist may execute this.
        return $this->withJson(count($updated));
    }

    #[OAS\Operation\Put(
        path: '/user/service/{id}/reset-password/{characterId}',
        operationId: 'serviceResetPassword',
        summary: 'Resets password for one account.',
        description: 'Needs role: user',
        tags: ['Service'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'Service ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'characterId',
                in: 'path',
                description: "A character ID from the player's account.",
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Password changed, returns the new password.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '404',
                description: "Service, character or character's service account not found.",
            ),
            new OAS\Response(response: '500', description: 'Password change failed.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function resetPassword(string $id, string $characterId, UserAuth $userAuth): ResponseInterface
    {
        $serviceImplementation = $this->getPluginAndServiceImplementation((int) $id);
        if (!$serviceImplementation) {
            return $this->response->withStatus($this->responseErrorCode);
        }
        $account = $this->validateCharacterAndGetAccount($serviceImplementation, (int) $characterId, $userAuth);
        if (!$account) {
            return $this->response->withStatus($this->responseErrorCode);
        }

        // change password
        try {
            $newPassword = $serviceImplementation->resetPassword($account->getCharacterId());
        } catch (Exception) {
            return $this->response->withStatus(500);
        }

        return $this->withJson($newPassword);
    }

    private function getPlugin(int $id): ?Plugin
    {
        // get service with data from plugin.yml
        $plugin = $this->pluginService->getPlugin($id);
        if ($plugin === null) {
            $this->responseErrorCode = 404;
            return null;
        }

        // check service permission
        if (!$this->userAuth->hasRequiredGroups($plugin)) {
            $this->responseErrorCode = 403;
            return null;
        }

        // check active
        if (!$plugin->getConfigurationDatabase()?->active) {
            $this->responseErrorCode = 404;
            return null;
        }

        return $plugin;
    }

    private function getServiceImplementation(Plugin $service): ?ServiceInterface
    {
        // get service object
        $serviceImplementation = $this->pluginLoader->getPluginImplementation($service);
        if (!$serviceImplementation instanceof ServiceInterface) {
            $this->log->error(
                "ServiceController: The configured service class does not exist or does not implement "
                . "Neucore\Plugin\ServiceInterface.",
            );
            $this->responseErrorCode = 500;
            return null;
        }

        return $serviceImplementation;
    }

    private function getPluginAndServiceImplementation(int $id): ?ServiceInterface
    {
        $plugin = $this->getPlugin($id);
        return $plugin ? $this->getServiceImplementation($plugin) : null;
    }

    private function validateCharacter(int $characterId, UserAuth $userAuth): ?Character
    {
        $character = null;
        foreach ($this->getUser($userAuth)->getPlayer()->getCharacters() as $char) {
            if ($char->getId() === $characterId) {
                $character = $char;
                break;
            }
        }
        if ($character === null) {
            $this->responseErrorCode = 404;
            return null;
        }
        return $character;
    }

    private function getAccountOfCharacter(
        ServiceInterface $serviceImplementation,
        Character $validCharacter,
    ): ?ServiceAccountData {
        try {
            $account = $this->pluginLoader->getAccounts(
                $serviceImplementation,
                [$validCharacter],
                false,
            );
        } catch (Exception) {
            $this->responseErrorCode = 500;
            return null;
        }
        if (empty($account)) {
            $this->responseErrorCode = 404;
            return null;
        }
        return $account[0];
    }

    private function validateCharacterAndGetAccount(
        ServiceInterface $serviceImplementation,
        int $characterId,
        UserAuth $userAuth,
    ): ?ServiceAccountData {
        $validCharacter = $this->validateCharacter($characterId, $userAuth);
        if (!$validCharacter) {
            return null;
        }
        return $this->getAccountOfCharacter($serviceImplementation, $validCharacter);
    }
}
