<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Neucore\Controller\BaseController;
use Neucore\Factory\RepositoryFactory;
use Neucore\Service\AppAuth;
use Neucore\Service\ObjectManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application - Tracking')]
class TrackingController extends BaseController
{
    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        private readonly AppAuth $appAuth,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/corporation/{id}/member-tracking',
        operationId: 'memberTrackingV1',
        summary: 'Return corporation member tracking data.',
        description: 'Needs role: app-tracking',
        tags: ['Application - Tracking'],
        parameters: [
            new OAS\Parameter(
                name: 'id',
                in: 'path',
                description: 'EVE corporation ID.',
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
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Members ordered by logonDate descending (character and player properties excluded).',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/CorporationMember'),
                ),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function memberTrackingV1(string $id, ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->appAuth->isCorporationAllowed((int) $id)) {
            return $this->response->withStatus(403);
        }

        $inactive = $this->getQueryParam($request, 'inactive');
        $active = $this->getQueryParam($request, 'active');
        $accountParam = $this->getQueryParam($request, 'account');
        if ($accountParam === 'true') {
            $account = true;
        } else {
            $account = $accountParam === 'false' ? false : null;
        }

        $members = $this->repositoryFactory
            ->getCorporationMemberRepository()
            ->setInactive($inactive !== null ? (int) $inactive : null)
            ->setActive($active !== null ? (int) $active : null)
            ->setAccount($account)
            ->findMatching((int) $id);

        $result = [];
        foreach ($members as $member) {
            $result[] = $member->jsonSerialize(false);
        }

        return $this->withJson($result);
    }
}
