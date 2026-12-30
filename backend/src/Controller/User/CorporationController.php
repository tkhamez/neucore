<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\Corporation;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Group;
use Neucore\Factory\RepositoryFactory;
use Neucore\Repository\CorporationMemberRepository;
use Neucore\Service\Account;
use Neucore\Service\EsiData;
use Neucore\Service\ObjectManager;
use Neucore\Service\UserAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(
    name: 'Corporation',
    description: 'Corporation management (for automatic group assignment) and tracking.',
)]
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'id', schema: new OAS\Schema(type: 'integer', format: 'int64')),
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string')),
        new OAS\Property(property: 'playerId', schema: new OAS\Schema(type: 'integer')),
    ],
    required: ['id', 'name', 'playerId'],
    component: 'TrackingDirector',
)]
class CorporationController extends BaseController
{
    private UserAuth $userAuth;

    private Account $accountService;

    private Corporation $corp;

    private Group $group;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        UserAuth $userAuth,
        Account $account,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->userAuth = $userAuth;
        $this->accountService = $account;
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/find/{query}',
        operationId: 'userCorporationFind',
        summary: 'Returns a list of corporations that matches the query (partial matching name or ticker).',
        description: 'Needs role: group-admin, watchlist-manager, settings',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'query',
                in: 'path',
                description: 'Name or ticker of the corporation (min. 3 characters).',
                required: true,
                schema: new OAS\Schema(type: 'string', minLength: 3),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                    schema: new OAS\Schema(maxItems: 800),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function find(string $query): ResponseInterface
    {
        $query = trim($query);
        if (mb_strlen($query) < 3) {
            return $this->withJson([]);
        }

        $result = $this->repositoryFactory->getCorporationRepository()->findByNameOrTickerPartialMatch($query);

        return $this->withJson($this->minimalCorporationsResult($result));
    }

    #[OAS\Operation\Post(
        path: '/user/corporation/corporations',
        operationId: 'userCorporationCorporations',
        summary: 'Returns corporations found by ID.',
        description: 'Needs role: group-admin, watchlist-manager, settings',
        tags: ['Corporation'],
        requestBody: new OAS\RequestBody(
            description: 'EVE IDs of corporations.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'application/json',
                schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '400', description: 'Invalid body.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function corporations(ServerRequestInterface $request): ResponseInterface
    {
        $ids = $this->getIntegerArrayFromBody($request);

        if ($ids === null) {
            return $this->response->withStatus(400);
        }
        if (count($ids) === 0) {
            return $this->withJson([]);
        }

        $result = $this->repositoryFactory->getCorporationRepository()->findBy(['id' => $ids], ['name' => 'ASC']);

        return $this->withJson($this->minimalCorporationsResult($result));
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/with-groups',
        operationId: 'userCorporationWithGroups',
        summary: 'List all corporations that have groups assigned.',
        description: 'Needs role: group-admin',
        tags: ['Corporation'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations (this one includes the groups property).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function withGroups(): ResponseInterface
    {
        $result = [];
        foreach ($this->repositoryFactory->getCorporationRepository()->getAllWithGroups() as $corp) {
            // corporation model with groups
            $json = $corp->jsonSerialize();
            $json['groups'] = $corp->getGroups();
            $result[] = $json;
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Post(
        path: '/user/corporation/add/{id}',
        operationId: 'userCorporationAdd',
        summary: 'Add an EVE corporation to the database.',
        description: 'Needs role: group-admin, watchlist-manager<br>'
            . 'This makes an ESI request and adds the corporation only if it exists. Also adds the '
            . 'corresponding alliance, if there is one.',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'EVE corporation ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '201',
                description: 'The new corporation.',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/Corporation'),
            ),
            new OAS\Response(response: '400', description: 'Invalid corporation ID.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation not found.'),
            new OAS\Response(response: '409', description: 'The corporation already exists.'),
            new OAS\Response(response: '503', description: 'ESI request failed.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function add(string $id, EsiData $esiData): ResponseInterface
    {
        $corpId = (int) $id;

        if ($this->repositoryFactory->getCorporationRepository()->find($corpId)) {
            return $this->response->withStatus(409);
        }

        // get corporation
        $corporation = $esiData->fetchCorporation($corpId, false);
        if ($corporation === null) {
            $code = $esiData->getLastErrorCode();
            if ($code === 404 || $code === 400) {
                return $this->response->withStatus($code);
            } else {
                return $this->response->withStatus(503);
            }
        }

        // fetch alliance
        if ($corporation->getAlliance() !== null) {
            $esiData->fetchAlliance($corporation->getAlliance()->getId(), false);
        }

        return $this->flushAndReturn(201, $corporation);
    }

    #[OAS\Operation\Put(
        path: '/user/corporation/{id}/add-group/{gid}',
        operationId: 'userCorporationAddGroup',
        summary: 'Add a group to the corporation.',
        description: 'Needs role: group-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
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
            new OAS\Response(response: '204', description: 'Group added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addGroup(string $id, string $gid): ResponseInterface
    {
        if (!$this->findCorpAndGroup($id, $gid)) {
            return $this->response->withStatus(404);
        }

        if (!$this->corp->hasGroup($this->group->getId())) {
            $this->corp->addGroup($this->group);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/corporation/{id}/remove-group/{gid}',
        operationId: 'userCorporationRemoveGroup',
        summary: 'Remove a group from the corporation.',
        description: 'Needs role: group-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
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
            new OAS\Response(response: '204', description: 'Group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeGroup(string $id, string $gid): ResponseInterface
    {
        if (!$this->findCorpAndGroup($id, $gid)) {
            return $this->response->withStatus(404);
        }

        $this->corp->removeGroup($this->group);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/{id}/tracking-director',
        operationId: 'corporationTrackingDirector',
        summary: 'Returns a list of directors with an ESI token for this corporation.',
        description: 'Needs role: tracking-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of directors.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/TrackingDirector'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function trackingDirector(string $id): ResponseInterface
    {
        $repository = $this->repositoryFactory->getEsiTokenRepository();

        $directors = [];
        foreach ($repository->findByLoginAndCorporation(EveLogin::NAME_TRACKING, (int) $id) as $esiToken) {
            if ($esiToken->getValidToken() && $esiToken->getHasRoles() !== false && $esiToken->getCharacter()) {
                $directors[] = [
                    'id' => $esiToken->getCharacter()->getId(),
                    'name' => $esiToken->getCharacter()->getName(),
                    'playerId' => $esiToken->getCharacter()->getPlayer()->getId(),
                ];
            }
        }

        return $this->withJson($directors);
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/{id}/get-groups-tracking',
        operationId: 'getGroupsTracking',
        summary: 'Returns required groups to view member tracking data.',
        description: 'Needs role: tracking-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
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
            new OAS\Response(response: '404', description: 'Corporation not found.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function getGroupsTracking(string $id): ResponseInterface
    {
        $corporation = $this->repositoryFactory->getCorporationRepository()->find((int) $id);

        if ($corporation === null) {
            return $this->response->withStatus(404);
        }

        return $this->withJson($corporation->getGroupsTracking());
    }

    #[OAS\Operation\Put(
        path: '/user/corporation/{id}/add-group-tracking/{groupId}',
        operationId: 'addGroupTracking',
        summary: 'Add a group to the corporation for member tracking permission.',
        description: 'Needs role: tracking-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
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
            new OAS\Response(response: '204', description: 'Group added.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function addGroupTracking(string $id, string $groupId): ResponseInterface
    {
        if (!$this->findCorpAndGroup($id, $groupId)) {
            return $this->response->withStatus(404);
        }

        if (!$this->corp->hasGroupTracking($this->group->getId())) {
            $this->corp->addGroupTracking($this->group);
            $this->accountService->syncTrackingRole(null, $this->corp);
        }

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Put(
        path: '/user/corporation/{id}/remove-group-tracking/{groupId}',
        operationId: 'removeGroupTracking',
        summary: 'Remove a group for member tracking permission from the corporation.',
        description: 'Needs role: tracking-admin',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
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
            new OAS\Response(response: '204', description: 'Group removed.'),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '404', description: 'Corporation and/or group not found.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function removeGroupTracking(string $id, string $groupId): ResponseInterface
    {
        if (!$this->findCorpAndGroup($id, $groupId)) {
            return $this->response->withStatus(404);
        }

        $this->corp->removeGroupTracking($this->group);
        $this->accountService->syncTrackingRole(null, $this->corp);

        return $this->flushAndReturn(204);
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/tracked-corporations',
        operationId: 'corporationTrackedCorporations',
        summary: 'Returns corporations that have member tracking data.',
        description: 'Needs role: tracking and membership in appropriate group',
        tags: ['Corporation'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function trackedCorporations(): ResponseInterface
    {
        $corporations = $this->repositoryFactory->getCorporationRepository()->getAllWithMemberTrackingData();

        $result = [];
        foreach ($corporations as $corporation) {
            if ($this->checkPermission($corporation)) {
                $result[] = $corporation->jsonSerialize(true);
            }
        }

        return $this->withJson($result);
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/all-tracked-corporations',
        operationId: 'corporationAllTrackedCorporations',
        summary: 'Returns all corporations that have member tracking data.',
        description: 'Needs role: tracking-admin',
        tags: ['Corporation'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporations.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/Corporation'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function allTrackedCorporations(): ResponseInterface
    {
        $corporations = $this->repositoryFactory->getCorporationRepository()->getAllWithMemberTrackingData();

        return $this->withJson(array_map(function (Corporation $corporation) {
            return $corporation->jsonSerialize(true);
        }, $corporations));
    }

    #[OAS\Operation\Get(
        path: '/user/corporation/{id}/members',
        operationId: 'members',
        summary: 'Returns tracking data of corporation members.',
        description: 'Needs role: tracking and membership in appropriate group',
        tags: ['Corporation'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'ID of the corporation.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'inactive',
                in: 'query',
                description: 'Limit to members who have been inactive for x days or longer.',
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'active',
                in: 'query',
                description: 'Limit to members who were active in the last x days.',
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'account',
                in: 'query',
                description: 'Limit to members with (true) or without (false) an account.',
                schema: new OAS\Schema(type: 'string', enum: ['true', 'false']),
            ),
            new OAS\Parameter(
                name: 'token-status',
                in: 'query',
                description: 'Limit to characters with a valid, invalid or no token.',
                schema: new OAS\Schema(type: 'string', enum: ['valid', 'invalid', 'none']),
            ),
            new OAS\Parameter(
                name: 'token-status-changed',
                in: 'query',
                description: 'Limit to characters whose ESI token status has not changed for x days.',
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'mail-count',
                in: 'query',
                description: "Limit to characters whose 'missing player' mail count is greater than or equal to x.",
                schema: new OAS\Schema(type: 'integer'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'List of corporation members.',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/CorporationMember'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function members(string $id, ServerRequestInterface $request): ResponseInterface
    {
        $corporation = $this->repositoryFactory->getCorporationRepository()->find((int) $id);
        if (!$corporation || !$this->checkPermission($corporation)) {
            return $this->response->withStatus(403);
        }

        $inactive = $this->getQueryParam($request, 'inactive');
        $active = $this->getQueryParam($request, 'active');
        $accountParam = $this->getQueryParam($request, 'account');
        $tokenStatusParam = $this->getQueryParam($request, 'token-status');
        $tokenStatusChanged = $this->getQueryParam($request, 'token-status-changed');
        $mailCount = $this->getQueryParam($request, 'mail-count');

        if ($accountParam === 'true') {
            $account = true;
        } else {
            $account = $accountParam === 'false' ? false : null;
        }
        $tokenStatus = null;
        if ($tokenStatusParam === 'valid') {
            $tokenStatus = CorporationMemberRepository::TOKEN_STATUS_VALID;
        } elseif ($tokenStatusParam === 'invalid') {
            $tokenStatus = CorporationMemberRepository::TOKEN_STATUS_INVALID;
        } elseif ($tokenStatusParam === 'none') {
            $tokenStatus = CorporationMemberRepository::TOKEN_STATUS_NONE;
        }

        $members = $this->repositoryFactory
            ->getCorporationMemberRepository()
            ->setInactive($inactive !== null ? (int) $inactive : null)
            ->setActive($active !== null ? (int) $active : null)
            ->setAccount($account)
            ->setTokenStatus($tokenStatus)
            ->setTokenChanged($tokenStatusChanged !== null ? (int) $tokenStatusChanged : null)
            ->setMailCount((int) $mailCount)
            ->findMatching((int) $id);

        return $this->withJson($members);
    }

    private function findCorpAndGroup(string $corpId, string $groupId): bool
    {
        $corpEntity = $this->repositoryFactory->getCorporationRepository()->find((int) $corpId);
        $groupEntity = $this->repositoryFactory->getGroupRepository()->find((int) $groupId);

        if ($corpEntity === null || $groupEntity === null) {
            return false;
        }

        $this->corp = $corpEntity;
        $this->group = $groupEntity;

        return true;
    }

    /**
     * Checks if logged-in user is member of a group that may see the member tracking data of a corporation.
     */
    private function checkPermission(Corporation $corporation): bool
    {
        $playerGroups = $this->getUser($this->userAuth)->getPlayer()->getGroupIds();
        foreach ($corporation->getGroupsTracking() as $group) {
            if (in_array($group->getId(), $playerGroups)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param Corporation[] $corporations
     * @return array<string, mixed>[]
     */
    private function minimalCorporationsResult(array $corporations): array
    {
        return array_map(function (Corporation $corporation) {
            return $corporation->jsonSerialize(false, false, false);
        }, $corporations);
    }
}
