<?php

declare(strict_types=1);

namespace Neucore\Controller\User;

use Neucore\Controller\BaseController;
use Neucore\Entity\EveLogin;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Core\EsiClientInterface;
use Neucore\Service\EsiClient;
use Neucore\Service\ObjectManager;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'ESI', description: 'ESI requests')]
class EsiController extends BaseController
{
    private EsiClient $esiClient;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        EsiClient $esiClient,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->esiClient = $esiClient;
    }

    #[OAS\Operation\Get(
        path: '/user/esi/request',
        operationId: 'requestGet',
        summary: 'ESI request.',
        description: 'Needs role: esi<br>'
            . 'Example route: /characters/{character_id}/stats/<br>'
            . 'Only for GET request.<br>'
            . '{character_id}, {corporation_id} and {alliance_id} are automatically replaced with the '
            . 'corresponding IDs of the selected character',
        tags: ['ESI'],
        parameters: [
            new OAS\Parameter(
                name: 'character',
                in: 'query',
                description: 'EVE character ID.',
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'login',
                in: 'query',
                description: 'The EVE login name.',
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'route',
                in: 'query',
                description: 'The ESI route.',
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'debug',
                in: 'query',
                description: 'Show all headers, do not use cache',
                schema: new OAS\Schema(type: 'string', enum: ['true', 'false']),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The result from ESI or an error message.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '400',
                description: 'Error.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'Session')],
    )]
    public function request(ServerRequestInterface $request, string $method = 'GET'): ResponseInterface
    {
        $charId = $this->getQueryParam($request, 'character', '');
        $eveLoginName = $this->getQueryParam($request, 'login', EveLogin::NAME_DEFAULT);
        $route = $this->getQueryParam($request, 'route', '');
        $debug = $this->getQueryParam($request, 'debug') === 'true';

        $body = null;
        if ($method === 'POST') {
            $body = $request->getBody()->__toString();
        }

        // validate input
        if ($route === '' || $charId === '') {
            return $this->withJson('Missing route and/or character parameter.', 400);
        }
        $character = $this->repositoryFactory->getCharacterRepository()->find($charId);
        if ($character === null) {
            return $this->withJson('Character not found.', 400);
        }

        // replace placeholders
        $corp = $character->getCorporation();
        $path = str_replace(
            ['{character_id}', '{corporation_id}', '{alliance_id}'],
            [
                (string) $character->getId(),
                (string) $corp?->getId(),
                $corp && $corp->getAlliance() !== null ? (string) $corp->getAlliance()->getId() : '',
            ],
            $route,
        );

        // Send request and handle errors.
        try {
            $response = $this->esiClient->request($path, $method, $body, (int) $charId, $eveLoginName, $debug);
        } catch (RuntimeException $e) {
            if ($e->getCode() === 568420) {
                // should not happen because that was already checked above
                return $this->withJson(EsiClientInterface::ERROR_CHARACTER_NOT_FOUND, 400);
            } elseif ($e->getCode() === 568421) {
                return $this->withJson(EsiClientInterface::ERROR_INVALID_TOKEN, 400);
            } elseif ($e->getCode() === 568422) {
                return $this->withJson(EsiClientInterface::ERROR_INVALID_ESI_PATH, 400);
            } else {
                // should not happen
                return $this->withJson(EsiClientInterface::ERROR_UNKNOWN, 400);
            }
        } catch (ClientExceptionInterface $e) {
            return $this->prepareResponse($e->getMessage(), $debug, null, 500);
        }

        // get body from response
        try {
            $bodyContent = $response->getBody()->getContents();
        } catch (RuntimeException $re) {
            return $this->prepareResponse($re->getMessage(), $debug, $response, 400);
        }
        $responseBody = \json_decode($bodyContent, false);
        if (\json_last_error() !== \JSON_ERROR_NONE) {
            $responseBody = $bodyContent;
        }

        return $this->prepareResponse($responseBody, $debug, $response, $response->getStatusCode());
    }

    #[OAS\Operation\Post(
        path: '/user/esi/request',
        operationId: 'requestPost',
        summary: 'Same as GET /user/esi/request, but for POST requests.',
        tags: ['ESI'],
        parameters: [
            new OAS\Parameter(
                name: 'character',
                in: 'query',
                description: 'EVE character ID.',
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'login',
                in: 'query',
                description: 'The EVE login name.',
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'route',
                in: 'query',
                description: 'The ESI route.',
                schema: new OAS\Schema(type: 'string'),
            ),
            new OAS\Parameter(
                name: 'debug',
                in: 'query',
                description: 'Show all headers, do not use cache',
                schema: new OAS\Schema(type: 'string', enum: ['true', 'false']),
            ),
        ],
        requestBody: new OAS\RequestBody(
            description: 'JSON encoded data.',
            required: true,
            content: new OAS\MediaType(
                mediaType: 'text/plain',
                schema: new OAS\Schema(type: 'string'),
            ),
        ),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'The result from ESI or an error message.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '400',
                description: 'Error.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '403', description: 'Not authorized.'),
        ],
        security: [new OAS\Security\Requirement(schemes: ['Session' => [], 'CSRF' => []])],
    )]
    public function requestPost(ServerRequestInterface $request): ResponseInterface
    {
        return $this->request($request, 'POST');
    }

    /**
     * @param mixed $body
     * @param bool $debug
     * @param ResponseInterface|null $response
     * @param int $code
     * @return ResponseInterface
     */
    private function prepareResponse(
        mixed $body,
        bool $debug,
        ?ResponseInterface $response = null,
        int $code = 200,
    ): ResponseInterface {
        return $this->withJson([
            'headers' => $this->extractHeaders($debug, $response),
            'body' => $body,
        ], $code);
    }

    /**
     * @return ?array{0: string, 1: string}[]
     */
    private function extractHeaders(bool $debug, ?ResponseInterface $response = null): ?array
    {
        if ($response === null) {
            return null;
        }

        $result = [];

        if ($debug) {
            foreach ($response->getHeaders() as $name => $values) {
                foreach ($values as $value) {
                    $result[] = [$name, $value];
                }
            }
        } else {
            $headers = [
                'Expires',
                # old error limit
                EsiClient::HEADER_ERROR_LIMIT_REMAIN,
                EsiClient::HEADER_ERROR_LIMIT_RESET,
                # new rate limit
                EsiClient::HEADER_RATE_LIMIT_GROUP,
                EsiClient::HEADER_RATE_LIMIT_LIMIT,
                EsiClient::HEADER_RATE_LIMIT_REMAINING,
                EsiClient::HEADER_RATE_LIMIT_USED,
                EsiClient::HEADER_RETRY_AFTER,
                # old pagination (the tokens for new cursor based pagination are included in the body)
                EsiClient::HEADER_PAGES,
                # other
                EsiClient::HEADER_COMPATIBILITY_DATE,
                EsiClient::HEADER_WARNING,
            ];
            foreach ($headers as $header) {
                if ($response->hasHeader($header)) {
                    $result[] = [$header, $response->getHeader($header)[0]];
                }
            }
        }

        return $result;
    }
}
