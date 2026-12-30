<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Group;
use Neucore\Entity\Plugin;
use Neucore\Entity\Role;
use Neucore\Entity\SystemVariable;
use Neucore\Middleware\Psr15\PluginRedirect;
use Neucore\Plugin\Data\NavigationItem;
use Neucore\Service\AccountGroup;
use Neucore\Service\Config;
use Neucore\Service\EveMail;
use Neucore\Service\EveMailToken;
use Neucore\Service\PluginLoader;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

/**
 * Controller for system settings (and maybe user settings later).
 */
#[OAS\Tag(name: 'Settings', description: 'System settings.')]
class SettingsController extends BaseController
{
    private const COLUMN_NAME = 'name';

    private const COLUMN_VALUE = 'value';

    private const VALID_SCOPES = [SystemVariable::SCOPE_PUBLIC, SystemVariable::SCOPE_SETTINGS];

    #[OAS\Operation\Get(
        path: '/user/settings/system/list',
        operationId: 'systemList',
        description: "Some variables need the role 'settings'",
        summary: 'List all settings.',
        security: [new OAS\Security\Requirement(scheme: 'Session')],
        tags: ['Settings'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of settings.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/SystemVariable'),
                ),
            ),
        ],
    )]
    public function systemList(
        UserAuth $userAuth,
        Config $config,
        PluginLoader $pluginLoader,
        LoggerInterface $logger,
        AccountGroup $accountGroup,
    ): ResponseInterface {
        $settingsRepository = $this->repositoryFactory->getSystemVariableRepository();
        $groupRepository = $this->repositoryFactory->getGroupRepository();

        if (in_array(Role::SETTINGS, $userAuth->getRoles())) {
            $scopes = self::VALID_SCOPES;
        } else {
            $scopes = [SystemVariable::SCOPE_PUBLIC];
        }

        // Read plugin navigation items
        $services = [];
        $navigationItems = [];
        foreach ($pluginLoader->getActivePluginsWithImplementation() as $plugin) {
            if ($plugin->getServiceImplementation() && $userAuth->hasRequiredGroups($plugin)) {
                $services[] = $plugin;
            }
            if ($plugin->getGeneralImplementation() && $userAuth->hasRequiredGroups($plugin, true)) {
                $navigationItems = $this->getNavigationItems($navigationItems, $plugin, $userAuth, $accountGroup, $logger);
            }
        }

        $result = $settingsRepository->findBy(['scope' => $scopes], [self::COLUMN_NAME => 'ASC']);
        $result = array_merge($result, [
            [
                self::COLUMN_NAME => 'esiHost',
                self::COLUMN_VALUE => $config['eve']['esi_host'],
            ], [
                self::COLUMN_NAME => 'esiCompatibilityDate',
                self::COLUMN_VALUE => $config['eve']['esi_compatibility_date'],
            ], [
                self::COLUMN_NAME => 'navigationShowGroups',
                self::COLUMN_VALUE => $groupRepository->count(['visibility' => Group::VISIBILITY_PUBLIC]) > 0
                    ? '1' : '0',
            ], [
                self::COLUMN_NAME => 'navigationServices',
                self::COLUMN_VALUE => \json_encode($services),
            ], [
                self::COLUMN_NAME => 'navigationGeneralPlugins',
                self::COLUMN_VALUE => \json_encode($navigationItems),
            ], [
                self::COLUMN_NAME => 'repository',
                self::COLUMN_VALUE => $config['repository'],
            ],
        ]);

        return $this->withJson($result);
    }

    /**
     * @see EveMailToken::deleteToken();
     */
    #[OAS\Operation\Put(
        path: '/user/settings/system/change/{name}',
        operationId: 'systemChange',
        description: 'Needs role: settings',
        summary: 'Change a system settings variable.',
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        requestBody: new OAS\RequestBody(
            content: new OAS\MediaType(
                mediaType: 'application/x-www-form-urlencoded',
                schema: new OAS\Schema(
                    required: ['value'],
                    properties: [
                        new OAS\Property(
                            property: 'value',
                            schema: new OAS\Schema(description: 'New value for the variable.', type: 'string'),
                        ),
                    ],
                    type: 'object',
                ),
            ),
        ),
        tags: ['Settings'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                description: 'Name of the variable.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Variable value changed.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/SystemVariable'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Variable not found.'),
        ],
    )]
    public function systemChange(
        string $name,
        ServerRequestInterface $request,
        EveMailToken $eveMailToken,
    ): ResponseInterface {
        $variable = $this->repositoryFactory->getSystemVariableRepository()->find($name);

        if ($variable === null || !in_array($variable->getScope(), self::VALID_SCOPES)) {
            return $this->response->withStatus(404);
        }

        if ($variable->getName() === SystemVariable::MAIL_CHARACTER) {
            // if the mail character has been removed, delete the corresponding token as well
            $variable->setValue(''); // only removal is allowed here
            $eveMailToken->deleteToken();
        } else {
            $variable->setValue((string) $this->getBodyParam($request, self::COLUMN_VALUE));
        }

        if (!$this->objectManager->flush2()) {
            return $this->response->withStatus(500);
        }

        return $this->withJson($variable);
    }

    #[OAS\Operation\Post(
        path: '/user/settings/system/send-invalid-token-mail',
        operationId: 'sendInvalidTokenMail',
        description: 'Needs role: settings',
        summary: "Sends a 'invalid ESI token' test mail to the logged-in character.",
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        tags: ['Settings'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Error message, if available.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
    )]
    public function sendInvalidTokenMail(EveMail $eveMail, UserAuth $userAuth): ResponseInterface
    {
        $charId = $this->getUser($userAuth)->getId();

        $result = $eveMail->invalidTokenIsActive();
        if ($result === '') {
            $result = $eveMail->invalidTokenMaySend($charId, true);
        }
        if ($result === '') {
            $result = $eveMail->invalidTokenSend($charId);
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Post(
        path: '/user/settings/system/send-missing-character-mail',
        operationId: 'sendMissingCharacterMail',
        description: 'Needs role: settings',
        summary: "Sends a 'missing character' test mail to the logged-in character.",
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
        tags: ['Settings'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Error message, if available.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
    )]
    public function sendMissingCharacterMail(EveMail $eveMail, UserAuth $userAuth): ResponseInterface
    {
        $charId = $this->getUser($userAuth)->getId();

        $result = $eveMail->missingCharacterIsActive();
        if ($result === '') {
            $result = $eveMail->missingCharacterMaySend($charId, true);
        }
        if ($result === '') {
            $result = $eveMail->missingCharacterSend($charId);
        }

        return $this->withJson($result);
    }

    /**
     * @param NavigationItem[] $navigationItems
     * @return NavigationItem[]
     */
    private function getNavigationItems(
        array $navigationItems,
        Plugin $plugin,
        UserAuth $userAuth,
        AccountGroup $accountGroup,
        LoggerInterface $logger,
    ): array {
        $player = $this->getUser($userAuth)->getPlayer(); // There may not be a logged-in user.
        $roles = $userAuth->getRoles(); // Contains Role::ANONYMOUS if there is no logged-in user.

        $validPositions = [
            NavigationItem::PARENT_ROOT,
            NavigationItem::PARENT_SERVICE,
            NavigationItem::PARENT_MANAGEMENT,
            NavigationItem::PARENT_ADMINISTRATION,
            NavigationItem::PARENT_MEMBER_DATA,
        ];

        $items = $plugin->getGeneralImplementation() ? $plugin->getGeneralImplementation()->getNavigationItems() : [];
        foreach ($items as $item) {
            if (!in_array($item->getParent(), $validPositions)) {
                $logger->warning(
                    'Plugin navigation item: invalid position "' . $item->getParent() . '", plugin ID '
                    . $plugin->getId(),
                );
            } elseif (!str_starts_with($item->getUrl(), '/')) {
                $logger->warning(
                    'Plugin navigation item: invalid URL "' . $item->getUrl() . '", plugin ID '
                    . $plugin->getId(),
                );
            } else {
                if (!empty($item->getRoles()) &&  empty(array_intersect($item->getRoles(), $roles))) {
                    continue;
                }
                $groupIds = $accountGroup->groupsDeactivated($player) ? [] : $player->getGroupIds();
                if (!empty($item->getGroups()) && empty(array_intersect($item->getGroups(), $groupIds))) {
                    continue;
                }
                if (
                    !empty($item->getManagerGroups())
                    && empty(array_intersect($item->getManagerGroups(), $player->getManagerGroupIds()))
                ) {
                    continue;
                }

                $navigationItems[] = new NavigationItem(
                    $item->getParent(),
                    $item->getName(),
                    PluginRedirect::PLUGIN_PREFIX . '/' . $plugin->getId() . $item->getUrl(),
                    $item->getTarget(),
                    [],
                );
            }
        }

        return $navigationItems;
    }
}
