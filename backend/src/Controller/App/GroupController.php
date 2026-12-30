<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Neucore\Controller\BaseController;
use Neucore\Entity\Character;
use Neucore\Entity\Group;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AccountGroup;
use Neucore\Service\AppAuth;
use Neucore\Service\ObjectManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application - Groups')]
#[OAS\Schema(
    component: 'CharacterGroups',
    required: ['character', 'groups', 'deactivated'],
    properties: [
        new OAS\Property(property: 'character', schema: new OAS\Schema(ref: '#/components/schemas/Character')),
        new OAS\Property(
            property: 'groups',
            schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Group')),
        ),
        new OAS\Property(
            property: 'deactivated',
            schema: new OAS\Schema(description: 'Groups deactivation status.', type: 'string', enum: ['no', 'soon', 'yes']),
        ),
    ],
)]
class GroupController extends BaseController
{
    private const KEY_GROUPS = 'groups';

    private const KEY_ALLIANCE = 'alliance';

    private const TYPE_CORPORATION = 'Corporation';

    private const TYPE_ALLIANCE = 'Alliance';

    private AppAuth $appAuthService;

    private AccountGroup $accountGroupService;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        AppAuth $appAuthService,
        AccountGroup $accountGroupService,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->appAuthService = $appAuthService;
        $this->accountGroupService = $accountGroupService;
    }

    #[OAS\Operation\Get(
        path: '/app/v1/groups/{cid}',
        operationId: 'groupsV1',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: "Return groups of the character's player account.",
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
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
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Character not found. (default reason phrase)'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        deprecated: true,
    )]
    public function groupsV1(string $cid, ServerRequestInterface $request): ResponseInterface
    {
        $character = $this->repositoryFactory->getCharacterRepository()->find((int) $cid);
        if ($character === null) {
            return $this->response->withStatus(404);
        }

        if (!$this->appAuthService->isPlayerAllowed($character->getPlayer()->getId())) {
            return $this->response->withStatus(403);
        }

        $appGroups = $this->getAppGroups($request);
        $result = $this->getGroupsForPlayer((int) $cid, $appGroups, $character);

        if ($result === null) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($result[self::KEY_GROUPS]);
    }

    #[OAS\Operation\Get(
        path: '/app/v2/groups/{cid}',
        operationId: 'groupsV2',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: "Return groups of the character's player account.",
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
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
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Reason phrase: Character not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function groupsV2(string $cid, ServerRequestInterface $request): ResponseInterface
    {
        $this->response = $this->groupsV1($cid, $request);

        if ($this->response->getStatusCode() === 404) {
            $this->response = $this->response->withStatus(404, 'Character not found.');
        }

        return $this->response;
    }

    #[OAS\Operation\Post(
        path: '/app/v1/groups',
        operationId: 'groupsBulkV1',
        description: 'Needs role: app-groups.<br> Returns only groups that have been added to the app '
            . 'as well. Skips characters that are not found in the local database.',
        summary: 'Return groups of multiple players, identified by one of their character IDs.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'EVE character IDs array.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Groups'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of characters (id, name and corporation properties only) with groups '
                    . '(id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/CharacterGroups'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function groupsBulkV1(ServerRequestInterface $request): ResponseInterface
    {
        return $this->groupsBulkFor('Player', $request);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/corp-groups/{cid}',
        operationId: 'corpGroupsV1',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: 'Return groups of the corporation.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'cid',
                description: 'EVE corporation ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation not found. (default reason phrase)'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        deprecated: true,
    )]
    public function corpGroupsV1(string $cid, ServerRequestInterface $request): ResponseInterface
    {
        return $this->corpOrAllianceGroups($cid, self::TYPE_CORPORATION, $request);
    }

    #[OAS\Operation\Get(
        path: '/app/v2/corp-groups/{cid}',
        operationId: 'corpGroupsV2',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: 'Return groups of the corporation.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'cid',
                description: 'EVE corporation ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Reason phrase: Corporation not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function corpGroupsV2(string $cid, ServerRequestInterface $request): ResponseInterface
    {
        $this->response = $this->corpGroupsV1($cid, $request);

        if ($this->response->getStatusCode() === 404) {
            $this->response = $this->response->withStatus(404, 'Corporation not found.');
        }

        return $this->response;
    }

    #[OAS\Operation\Post(
        path: '/app/v1/corp-groups',
        operationId: 'corpGroupsBulkV1',
        description: 'Needs role: app-groups.<br> Returns only groups that have been added to the app '
            . 'as well. Skips corporations that are not found in the local database.',
        summary: 'Return groups of multiple corporations.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'EVE corporation IDs array.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Groups'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations with groups but without alliance.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function corpGroupsBulkV1(ServerRequestInterface $request): ResponseInterface
    {
        return $this->groupsBulkFor(self::TYPE_CORPORATION, $request);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/alliance-groups/{aid}',
        operationId: 'allianceGroupsV1',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: 'Return groups of the alliance.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'aid',
                description: 'EVE alliance ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Alliance not found. (default reason phrase)'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        deprecated: true,
    )]
    public function allianceGroupsV1(string $aid, ServerRequestInterface $request): ResponseInterface
    {
        return $this->corpOrAllianceGroups($aid, self::TYPE_ALLIANCE, $request);
    }

    #[OAS\Operation\Get(
        path: '/app/v2/alliance-groups/{aid}',
        operationId: 'allianceGroupsV2',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app as well.',
        summary: 'Return groups of the alliance.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'aid',
                description: 'EVE alliance ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Reason phrase: Alliance not found.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function allianceGroupsV2(string $aid, ServerRequestInterface $request): ResponseInterface
    {
        $this->response = $this->allianceGroupsV1($aid, $request);

        if ($this->response->getStatusCode() === 404) {
            $this->response = $this->response->withStatus(404, 'Alliance not found.');
        }

        return $this->response;
    }

    #[OAS\Operation\Post(
        path: '/app/v1/alliance-groups',
        operationId: 'allianceGroupsBulkV1',
        description: 'Needs role: app-groups.<br>Returns only groups that have been added to the app '
            . 'as well. Skips alliances that are not found in the local database.',
        summary: 'Return groups of multiple alliances.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        requestBody: new OAS\RequestBody(
            description: 'EVE alliance IDs array.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        tags: ['Application - Groups'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of alliances with groups.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Alliance'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function allianceGroupsBulkV1(ServerRequestInterface $request): ResponseInterface
    {
        return $this->groupsBulkFor(self::TYPE_ALLIANCE, $request);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/groups-with-fallback',
        operationId: 'groupsWithFallbackV1',
        description: 'Needs role: app-groups.<br> Returns only groups that have been added to the app as well.<br>'
            . 'It is not checked if character, corporation and alliance match.',
        summary: "Returns groups from the character's account, if available, or the corporation and alliance.",
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'character',
                description: 'EVE character ID.',
                in: 'query',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'corporation',
                description: 'EVE corporation ID.',
                in: 'query',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'alliance',
                description: 'EVE alliance ID.',
                in: 'query',
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of groups (id and name properties only).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Group'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function groupsWithFallbackV1(ServerRequestInterface $request): ResponseInterface
    {
        $characterId = (int) $this->getQueryParam($request, 'character');
        $corporationId = (int) $this->getQueryParam($request, 'corporation');
        $allianceId = (int) $this->getQueryParam($request, 'alliance');

        $appGroups = $this->getAppGroups($request);

        $characterResult = $this->getGroupsForPlayer($characterId, $appGroups);
        if ($characterResult !== null) {
            // The character was found, check if the app is allowed to access it.
            if (!$this->appAuthService->isCharacterAllowed($characterId)) {
                return $this->response->withStatus(403);
            }
            // could be an empty result
            return $this->withJson($characterResult[self::KEY_GROUPS]);
        }

        $fallbackGroups = [];

        $corporationResult = $this->getGroupsFor(self::TYPE_CORPORATION, $corporationId, $appGroups);
        if ($corporationResult !== null) {
            $fallbackGroups = $corporationResult[self::KEY_GROUPS];
        }

        $allianceResult = $this->getGroupsFor(self::TYPE_ALLIANCE, $allianceId, $appGroups);
        if ($allianceResult !== null) {
            // add groups that are not already in the result set
            foreach ($allianceResult[self::KEY_GROUPS] as $allianceGroup) {
                $addGroup = true;
                foreach ($fallbackGroups as $fallbackGroup) {
                    if ($allianceGroup['id'] === $fallbackGroup['id']) {
                        $addGroup = false;
                    }
                }
                if ($addGroup) {
                    $fallbackGroups[] = $allianceGroup;
                }
            }
        }

        return $this->withJson($fallbackGroups);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/group-members/{groupId}',
        operationId: 'groupMembersV1',
        description: 'Needs role: app-groups.',
        summary: 'Returns the main character IDs from all group members.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'groupId',
                description: 'Group ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'corporation',
                description: 'Limit to characters that are a member of this corporation.',
                in: 'query',
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of character IDs.',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group was not found or app may not see it.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function members(string $groupId, ServerRequestInterface $request): ResponseInterface
    {
        $group = $this->getGroup((int) $groupId, $request);
        if ($group === null) {
            return $this->response->withStatus(404, 'Group not found.');
        }

        $corporationId = $this->getQueryParam($request, 'corporation');
        if ($corporationId !== null) {
            $corporationId = (int) $corporationId;
        }

        $members = $this->repositoryFactory
            ->getCharacterRepository()
            ->getGroupMembersMainCharacter($group->getId(), $corporationId);

        $members = $this->appAuthService->filterAllowedCharacterIds($members);

        return $this->withJson($members);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/group/{id}',
        operationId: 'groupV1',
        description: 'Needs role: app-groups.',
        summary: 'Returns a single group with all properties.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application - Groups'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                description: 'Group ID.',
                in: 'path',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The group with all scalar properties (no collections).',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Group'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Group not found or app may not see it.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
    )]
    public function groupV1(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $group = $this->getGroup((int) $id, $request);
        if ($group === null) {
            return $this->response->withStatus(404, 'Group not found.');
        }

        return $this->withJson($group->jsonSerialize());
    }

    private function corpOrAllianceGroups(string $id, string $type, ServerRequestInterface $request): ResponseInterface
    {
        $appGroups = $this->getAppGroups($request);
        $result = $this->getGroupsFor($type, (int) $id, $appGroups);

        if ($result === null) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($result[self::KEY_GROUPS]);
    }

    /**
     * @param string $type "Player", "Corporation" or "Alliance"
     */
    private function groupsBulkFor(string $type, ServerRequestInterface $request): ResponseInterface
    {
        $ids = $this->getIntegerArrayFromBody($request);
        if ($ids === null) {
            return $this->response->withStatus(400);
        }
        if (empty($ids)) {
            return $this->withJson([]);
        }

        $appGroups = $this->getAppGroups($request);

        $result = [];
        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }

            if ($type === 'Player' && !$this->appAuthService->isCharacterAllowed($id)) {
                continue;
            }

            if ($type === 'Player') {
                $groups = $this->getGroupsForPlayer($id, $appGroups);
            } else {
                $groups = $this->getGroupsFor($type, $id, $appGroups);
            }
            if ($groups === null) {
                continue;
            }

            $result[] = $groups;
        }

        return $this->withJson($result);
    }

    /**
     * @param Group[] $appGroups
     * @return ?array<string, mixed> Returns NULL if character was not found.
     */
    private function getGroupsForPlayer(int $characterId, array $appGroups, ?Character $char = null): ?array
    {
        if ($char === null) {
            $char = $this->repositoryFactory->getCharacterRepository()->find($characterId);
        }
        if ($char === null) {
            return null;
        }

        $deactivated = $this->accountGroupService->groupsDeactivated($char->getPlayer()); // with delay
        $deactivatedWithoutDelay = $this->accountGroupService->groupsDeactivated($char->getPlayer(), true);

        $result = [
            'character' => [
                'id' => $char->getId(),
                'name' => $char->getName(),
                'corporation' => $char->getCorporation(),
            ],
            self::KEY_GROUPS => [],
            'deactivated' => match (true) {
                $deactivated => 'yes',
                $deactivatedWithoutDelay => 'soon',
                default => 'no',
            },
        ];

        if ($deactivated) {
            return $result;
        }

        foreach ($appGroups as $appGroup) {
            foreach ($char->getPlayer()->getGroups() as $playerGroup) {
                if ($appGroup->getId() === $playerGroup->getId()) {
                    $result[self::KEY_GROUPS][] = $playerGroup->jsonSerialize(true);
                }
            }
        }

        return $result;
    }

    /**
     * Get groups of corporation or alliance.
     *
     * Returns data from jsonSerialize() of a Corporation or Alliance object
     * plus all of it's groups that also belongs to the app.
     *
     * @param string $entityName "Corporation" or "Alliance"
     * @param int $entityId
     * @param Group[] $appGroups
     * @return ?array<string, array<string, mixed>[]> Returns NULL if corporation was not found.
     * @see \Neucore\Entity\Corporation::jsonSerialize()
     * @see \Neucore\Entity\Alliance::jsonSerialize()
     * @see Group::jsonSerialize
     */
    private function getGroupsFor(string $entityName, int $entityId, array $appGroups): ?array
    {
        $repository = $entityName === self::TYPE_CORPORATION
            ? $this->repositoryFactory->getCorporationRepository()
            : $this->repositoryFactory->getAllianceRepository();

        $entity = $repository->find($entityId);
        if ($entity === null) {
            return null;
        }

        $result = $entity->jsonSerialize();
        if (array_key_exists(self::KEY_ALLIANCE, $result)) {
            unset($result[self::KEY_ALLIANCE]);
        }
        $result[self::KEY_GROUPS] = [];

        foreach ($appGroups as $appGroup) {
            foreach ($entity->getGroups() as $corpGroup) {
                if ($appGroup->getId() === $corpGroup->getId()) {
                    $result[self::KEY_GROUPS][] = $corpGroup->jsonSerialize(true);
                }
            }
        }

        return $result;
    }

    /**
     * Returns groups if it exists and app may see it.
     */
    private function getGroup(int $groupId, ServerRequestInterface $request): ?Group
    {
        $group = $this->repositoryFactory->getGroupRepository()->find($groupId);
        if ($group === null) {
            return null;
        }

        foreach ($this->getAppGroups($request) as $appGroup) {
            if ($appGroup->getId() === $group->getId()) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param ServerRequestInterface $request
     * @return Group[]
     */
    private function getAppGroups(ServerRequestInterface $request): array
    {
        $app = $this->appAuthService->getApp($request);

        return $app ? $app->getGroups() : [];
    }
}
