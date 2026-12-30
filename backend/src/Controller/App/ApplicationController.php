<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Neucore\Controller\BaseController;
use Neucore\Service\AppAuth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application', description: 'API for applications.')]
#[OAS\Security\Scheme(
    component: 'BearerAuth',
    type: 'http',
    description: 'The API key is a base64-encoded string containing the app ID and secret separated by a colon',
    scheme: 'bearer',
)]
class ApplicationController extends BaseController
{
    #[OAS\Operation\Get(
        path: '/app/v1/show',
        operationId: 'showV1',
        description: 'Needs role: app',
        summary: 'Show app information.',
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
        tags: ['Application'],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The app information',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/App'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
            new OAS\Response(
                response: '500',
                description: '',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
    )]
    public function showV1(ServerRequestInterface $request, AppAuth $appAuthService): ResponseInterface
    {
        return $this->withJson($appAuthService->getApp($request));
    }
}
