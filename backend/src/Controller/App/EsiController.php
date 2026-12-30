<?php

declare(strict_types=1);

namespace Neucore\Controller\App;

use Neucore\Controller\BaseController;
use Neucore\Entity\App;
use Neucore\Entity\EveLogin;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\HttpClientFactoryInterface;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Core\EsiClientInterface;
use Neucore\Service\AppAuth;
use Neucore\Service\EsiClient;
use Neucore\Service\OAuthToken;
use Neucore\Service\ObjectManager;
use Neucore\Storage\Interface\EsiHeaderStorage;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Tag(name: 'Application - ESI')]
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'lastChecked', schema: new OAS\Schema(type: 'string', nullable: true)),
        new OAS\Property(property: 'characterId', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: 'characterName', schema: new OAS\Schema(type: 'string')),
        new OAS\Property(property: 'corporationId', schema: new OAS\Schema(type: 'integer', nullable: true)),
        new OAS\Property(property: 'allianceId', schema: new OAS\Schema(type: 'integer', nullable: true)),
    ],
    required: ['lastChecked', 'characterId', 'characterName', 'corporationId', 'allianceId'],
    component: 'EsiTokenData',
)]
#[OAS\Schema(
    properties: [
        new OAS\Property(property: 'token', schema: new OAS\Schema(type: 'string')),
        new OAS\Property(property: 'scopes', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string'))),
        new OAS\Property(property: 'expires', schema: new OAS\Schema(type: 'integer')),
    ],
    required: ['token', 'scopes', 'expires'],
    component: 'EsiAccessToken',
)]
#[OAS\Components(
    parameters: [
        new OAS\Parameter(
            name: self::HEADER_NEUCORE_EVE_CHARACTER,
            in: 'header',
            description: "The EVE character ID those token should be used. Has priority over the query "
            . "parameter 'datasource'",
            schema: new OAS\Schema(type: 'string'),
            component: 'esiCharacter',
        ),
        new OAS\Parameter(
            name: self::HEADER_NEUCORE_EVE_LOGIN,
            in: 'header',
            description: 'The EVE login name from which the token should be used, defaults to core.default.',
            schema: new OAS\Schema(type: 'string'),
            component: 'esiLogin',
        ),
        new OAS\Parameter(
            name: EsiClient::HEADER_COMPATIBILITY_DATE,
            in: 'header',
            description: 'The ESI compatibility date. '
            . 'If omitted, the date that Neucore uses for all other purposes is used by default.',
            schema: new OAS\Schema(type: 'string'),
            component: 'esiCompatibilityDate',
        ),
        new OAS\Parameter(
            name: 'Accept-Language',
            in: 'header',
            schema: new OAS\Schema(type: 'string', enum: ['en', 'de', 'fr', 'ja', 'ru', 'zh', 'ko', 'es']),
            component: 'esiAcceptLanguage',
        ),
        new OAS\Parameter(
            name: 'esi-path-query',
            in: 'query',
            description: 'The ESI path and query string (without the datasource parameter).',
            required: true,
            schema: new OAS\Schema(type: 'string'),
            component: 'esiPathQuery',
        ),
        new OAS\Parameter(
            name: 'datasource',
            in: 'query',
            description: 'The EVE character ID those token should be used from the default login to '
            . 'make the ESI request. Optionally followed by a colon and the name of an EVE login to '
            . 'use an alternative ESI token.',
            schema: new OAS\Schema(type: 'string'),
            component: 'esiDatasource',
        ),
    ],
    responses: [
        new OAS\Response(response: 'esiV1Response400', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(response: 'esiV1Response401', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(response: 'esiV1Response403', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(response: 'esiV1Response420', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(
            response: 'esiV1Response429',
            description: 'Too many errors, see reason phrase for more.',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(response: 'esiV1Response500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(response: 'esiV1Response503', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(response: 'esiV1Response504', description: '', content: new OAS\MediaType\Json(type: 'string')),
        new OAS\Response(
            response: 'esiResponse200',
            description: 'The data from ESI.<br> Please note that the JSON schema type can be an object, '
            . 'array or number etc., unfortunately, there is no way to document this.',
            headers: [
                new OAS\Header(
                    header: 'Expires',
                    description: 'RFC7231 formatted datetime string',
                    schema: new OAS\Schema(type: 'string'),
                ),
            ],
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiResponse304',
            description: 'Not modified',
            headers: [
                new OAS\Header(
                    header: 'Expires',
                    description: 'RFC7231 formatted datetime string',
                    schema: new OAS\Schema(type: 'string'),
                ),
            ],
        ),
        new OAS\Response(
            response: 'esiV2Response400',
            description: 'Bad request, see reason phrase and/or body for more.',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response401',
            description: 'Unauthorized',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response403',
            description: 'Forbidden',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response420',
            description: 'Error limited',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response429',
            description: 'An ESI limit was reached, see body for details. The minimum of seconds to try again.',
            headers: [
                new OAS\Header(
                    header: EsiClient::HEADER_RETRY_AFTER,
                    description: 'Delay in seconds.',
                    schema: new OAS\Schema(type: 'string'),
                ),
            ],
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response500',
            description: 'Internal server error',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response503',
            description: 'Service unavailable',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
        new OAS\Response(
            response: 'esiV2Response504',
            description: 'Gateway timeout',
            content: new OAS\MediaType\Json(type: 'string'),
        ),
    ],
)]
class EsiController extends BaseController
{
    public const HEADER_NEUCORE_EVE_LOGIN = 'Neucore-EveLogin';

    public const HEADER_NEUCORE_EVE_CHARACTER = 'Neucore-EveCharacter';

    private const ERROR_MESSAGE_PREFIX = 'App\EsiController: ';

    private const PARAM_DATASOURCE = 'datasource';

    private EsiHeaderStorage $storage;

    private LoggerInterface $log;

    private HttpClientFactoryInterface $httpClientFactory;

    private AppAuth $appAuth;

    private EsiClient $esiClient;

    private ?App $app = null;

    private ?EveLogin $eveLogin = null;

    /**
     * @see \Neucore\Plugin\Core\EsiClient::$errorLimitRemaining
     * @see \Neucore\Command\Traits\EsiLimits::$errorLimitRemaining
     */
    private int $errorLimitRemain = EsiClient::DEFAULT_ERROR_LIMIT_REMAIN;

    /**
     * @see \Neucore\Plugin\Core\EsiClient::$rateLimitRemainPercent
     * @see \Neucore\Command\Traits\EsiLimits::$rateLimitRemainPercent
     */
    private int $rateLimitRemainPercent = EsiClient::DEFAULT_RATE_LIMIT_REMAIN_PERCENT;

    public function __construct(
        ResponseInterface $response,
        ObjectManager $objectManager,
        RepositoryFactory $repositoryFactory,
        EsiHeaderStorage $storage,
        LoggerInterface $log,
        HttpClientFactoryInterface $httpClientFactory,
        AppAuth $appAuth,
        EsiClient $esiClient,
    ) {
        parent::__construct($response, $objectManager, $repositoryFactory);

        $this->storage = $storage;
        $this->log = $log;
        $this->httpClientFactory = $httpClientFactory;
        $this->appAuth = $appAuth;
        $this->esiClient = $esiClient;
    }

    #[OAS\Operation\Get(
        path: '/app/v1/esi/eve-login/{name}/characters',
        operationId: 'esiEveLoginCharactersV1',
        summary: 'Returns character IDs of characters that have an ESI token (including invalid) of an EVE login.',
        description: 'Needs role: app-esi-login.',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: 'EVE login name.',
                required: true,
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: '',
                content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(type: 'integer')),
            ),
            new OAS\Response(
                response: '403',
                description: 'Forbidden',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '404',
                description: 'EVE login not found.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function eveLoginCharacters(string $name, ServerRequestInterface $request): ResponseInterface
    {
        $response = $this->validateTokenRequest($name, $request);
        if ($response) {
            return $response;
        }

        $charIds = $this->repositoryFactory->getEsiTokenRepository()
            // Note: $this->eveLogin always exists at this point
            ->findCharacterIdsByLoginId((int) $this->eveLogin?->getId());

        $charIds = $this->appAuth->filterAllowedCharacterIds($charIds);

        return $this->withJson($charIds);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/esi/eve-login/{name}/token-data',
        operationId: 'esiEveLoginTokenDataV1',
        summary: 'Returns data for all valid tokens (roles are also checked if applicable) for an '
            . 'EVE login. This returns cached data, it does not check if the token is still valid.',
        description: 'Needs role: app-esi-login.',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(
                name: 'name',
                in: 'path',
                description: "EVE login name, 'core.default' is not allowed.",
                required: true,
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: '',
                content: new OAS\MediaType\Json(
                    type: 'array',
                    items: new OAS\Schema\Items(ref: '#/components/schemas/EsiTokenData'),
                ),
            ),
            new OAS\Response(
                response: '403',
                description: 'Forbidden',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '404',
                description: 'EVE login not found.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(response: '500', description: '', content: new OAS\MediaType\Json(type: 'string')),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function eveLoginTokenData(string $name, ServerRequestInterface $request): ResponseInterface
    {
        if ($name === EveLogin::NAME_DEFAULT) {
            return $this->response->withStatus(403);
        }

        $response = $this->validateTokenRequest($name, $request);
        if ($response) {
            return $response;
        }

        $tokenData = $this->repositoryFactory->getEsiTokenRepository()
            // Note: $this->eveLogin always exists at this point
            ->findValidTokens((int) $this->eveLogin?->getId());

        $allowedCharacterIds = $this->appAuth->filterAllowedCharacterIds(array_map(
            fn(array $row) => $row['characterId'],
            $tokenData,
        ));
        $tokenData = array_values(array_filter(
            $tokenData,
            fn(array $row) => in_array((int) $row['characterId'], $allowedCharacterIds, true),
        ));

        return $this->withJson($tokenData);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/esi/access-token/{characterId}',
        operationId: 'esiAccessTokenV1',
        summary: 'Returns an access token for a character and EVE login that is valid for at least 60 seconds.',
        description: 'Needs role: app-esi-token',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(
                name: 'characterId',
                in: 'path',
                description: 'The EVE character ID.',
                required: true,
                schema: new OAS\Schema(type: 'integer'),
            ),
            new OAS\Parameter(
                name: 'eveLoginName',
                in: 'query',
                description: "Optional EVE login name, defaults to 'core.default'.",
                schema: new OAS\Schema(type: 'string', maxLength: 20, pattern: '^[-._a-zA-Z0-9]+$'),
            ),
        ],
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Success',
                content: new OAS\MediaType\Json(ref: '#/components/schemas/EsiAccessToken'),
            ),
            new OAS\Response(
                response: '204',
                description: 'Invalid token.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '403',
                description: 'Forbidden',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
            new OAS\Response(
                response: '404',
                description: 'ESI token not found.',
                content: new OAS\MediaType\Json(type: 'string'),
            ),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function accessToken(
        int $characterId,
        ServerRequestInterface $request,
        OAuthToken $tokenService,
    ): ResponseInterface {
        $eveLoginName = $this->getQueryParam($request, 'eveLoginName', EveLogin::NAME_DEFAULT);

        $response = $this->validateTokenRequest($eveLoginName, $request);
        if ($response) {
            return $response;
        }

        if (!$this->appAuth->isCharacterAllowed($characterId)) {
            return $this->response->withStatus(403);
        }

        $esiToken = $this->repositoryFactory->getEsiTokenRepository()->findOneBy([
            'character' => $characterId,
            'eveLogin' => $this->eveLogin?->getId(),
        ]);
        if (!$esiToken) {
            return $this->response->withStatus(404);
        }

        $token = $tokenService->updateEsiToken($esiToken);
        if (!$token || !$esiToken->getValidToken()) {
            return $this->response->withStatus(204);
        }

        return $this->withJson([
            'token' => $token->getToken(),
            'scopes' => $tokenService->getEveAuth($token)?->getScopes(), // Note: It's never null here
            'expires' => $token->getExpires(),
        ]);
    }

    #[OAS\Operation\Get(
        path: '/app/v1/esi',
        operationId: 'esiV1',
        summary: 'See GET /app/v2/esi. The only difference are the return values in case of errors.',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(ref: '#/components/parameters/esiCharacter'),
            new OAS\Parameter(ref: '#/components/parameters/esiLogin'),
            new OAS\Parameter(ref: '#/components/parameters/esiCompatibilityDate'),
            new OAS\Parameter(ref: '#/components/parameters/esiAcceptLanguage'),
            new OAS\Parameter(ref: '#/components/parameters/esiPathQuery'),
            new OAS\Parameter(ref: '#/components/parameters/esiDatasource'),
        ],
        responses: [
            new OAS\Response(response: '200', ref: '#/components/responses/esiResponse200'),
            new OAS\Response(response: '304', ref: '#/components/responses/esiResponse304'),
            new OAS\Response(response: '400', ref: '#/components/responses/esiV1Response400'),
            new OAS\Response(response: '401', ref: '#/components/responses/esiV1Response401'),
            new OAS\Response(response: '403', ref: '#/components/responses/esiV1Response403'),
            new OAS\Response(response: '420', ref: '#/components/responses/esiV1Response420'),
            new OAS\Response(response: '429', ref: '#/components/responses/esiV1Response429'),
            new OAS\Response(response: '500', ref: '#/components/responses/esiV1Response500'),
            new OAS\Response(response: '503', ref: '#/components/responses/esiV1Response503'),
            new OAS\Response(response: '504', ref: '#/components/responses/esiV1Response504'),
        ],
        deprecated: true,
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function esiV1(ServerRequestInterface $request, ?string $path = null): ResponseInterface
    {
        return $this->esiRequest($request, 'GET', $path, 1);
    }

    #[OAS\Operation\Get(
        path: '/app/v2/esi',
        operationId: 'esiV2',
        summary: 'Makes an ESI GET request on behalf on an EVE character and returns the result.',
        description: "Needs role: app-esi-proxy<br>"
            . "Either the header '" . self::HEADER_NEUCORE_EVE_CHARACTER . "' and optionally '"
            . self::HEADER_NEUCORE_EVE_LOGIN . "' or the query parameter 'datasource' is required.<br> "
            . "Public ESI routes are not allowed.<br>"
            . "The following headers from ESI are passed through to the response if they exist: Content-Type, "
            . "Expires, " . EsiClient::HEADER_ERROR_LIMIT_REMAIN . ", "
            . EsiClient::HEADER_ERROR_LIMIT_RESET . ", "
            . EsiClient::HEADER_RATE_LIMIT_GROUP . ", "
            . EsiClient::HEADER_RATE_LIMIT_LIMIT . ", "
            . EsiClient::HEADER_RATE_LIMIT_REMAINING . ", "
            . EsiClient::HEADER_RATE_LIMIT_USED . ", "
            . EsiClient::HEADER_RETRY_AFTER . ", "
            . EsiClient::HEADER_PAGES . ", "
            . EsiClient::HEADER_COMPATIBILITY_DATE . ", "
            . EsiClient::HEADER_WARNING . ". <br>"
            . "The HTTP status code from ESI is also passed through, so there may be more than the documented "
            . "ones.<br>"
            . "The ESI path and query parameters can alternatively be appended to the path of this endpoint, this "
            . "allows using OpenAPI clients generated for the EVE API (ESI), see doc/api-examples for more.",
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(ref: '#/components/parameters/esiCharacter'),
            new OAS\Parameter(ref: '#/components/parameters/esiLogin'),
            new OAS\Parameter(ref: '#/components/parameters/esiCompatibilityDate'),
            new OAS\Parameter(ref: '#/components/parameters/esiAcceptLanguage'),
            new OAS\Parameter(ref: '#/components/parameters/esiPathQuery'),
            new OAS\Parameter(ref: '#/components/parameters/esiDatasource'),
        ],
        responses: [
            new OAS\Response(response: '200', ref: '#/components/responses/esiResponse200'),
            new OAS\Response(response: '304', ref: '#/components/responses/esiResponse304'),
            new OAS\Response(response: '400', ref: '#/components/responses/esiV2Response400'),
            new OAS\Response(response: '401', ref: '#/components/responses/esiV2Response401'),
            new OAS\Response(response: '403', ref: '#/components/responses/esiV2Response403'),
            new OAS\Response(response: '420', ref: '#/components/responses/esiV2Response420'),
            new OAS\Response(response: '429', ref: '#/components/responses/esiV2Response429'),
            new OAS\Response(response: '500', ref: '#/components/responses/esiV2Response500'),
            new OAS\Response(response: '503', ref: '#/components/responses/esiV2Response503'),
            new OAS\Response(response: '504', ref: '#/components/responses/esiV2Response504'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function esiV2(ServerRequestInterface $request, ?string $path = null): ResponseInterface
    {
        return $this->esiRequest($request, 'GET', $path, 2);
    }

    #[OAS\Operation\Post(
        path: '/app/v1/esi',
        operationId: 'esiPostV1',
        summary: 'See POST /app/v2/esi. The only difference are the return values in case of errors.',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(ref: '#/components/parameters/esiCharacter'),
            new OAS\Parameter(ref: '#/components/parameters/esiLogin'),
            new OAS\Parameter(ref: '#/components/parameters/esiCompatibilityDate'),
            new OAS\Parameter(ref: '#/components/parameters/esiAcceptLanguage'),
            new OAS\Parameter(ref: '#/components/parameters/esiPathQuery'),
            new OAS\Parameter(ref: '#/components/parameters/esiDatasource'),
        ],
        requestBody: new OAS\RequestBody(
            description: '',
            required: true,
            content: new OAS\MediaType(mediaType: 'text/plain', schema: new OAS\Schema(type: 'string')),
        ),
        responses: [
            new OAS\Response(response: '200', ref: '#/components/responses/esiResponse200'),
            new OAS\Response(response: '304', ref: '#/components/responses/esiResponse304'),
            new OAS\Response(response: '400', ref: '#/components/responses/esiV1Response400'),
            new OAS\Response(response: '401', ref: '#/components/responses/esiV1Response401'),
            new OAS\Response(response: '403', ref: '#/components/responses/esiV1Response403'),
            new OAS\Response(response: '420', ref: '#/components/responses/esiV1Response420'),
            new OAS\Response(response: '429', ref: '#/components/responses/esiV1Response429'),
            new OAS\Response(response: '500', ref: '#/components/responses/esiV1Response500'),
            new OAS\Response(response: '503', ref: '#/components/responses/esiV1Response503'),
            new OAS\Response(response: '504', ref: '#/components/responses/esiV1Response504'),
        ],
        deprecated: true,
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function esiPostV1(ServerRequestInterface $request, ?string $path = null): ResponseInterface
    {
        return $this->esiRequest($request, 'POST', $path, 1);
    }

    #[OAS\Operation\Post(
        path: '/app/v2/esi',
        operationId: 'esiPostV2',
        summary: 'Same as GET /app/v2/esi, but for POST requests.',
        tags: ['Application - ESI'],
        parameters: [
            new OAS\Parameter(ref: '#/components/parameters/esiCharacter'),
            new OAS\Parameter(ref: '#/components/parameters/esiLogin'),
            new OAS\Parameter(ref: '#/components/parameters/esiCompatibilityDate'),
            new OAS\Parameter(ref: '#/components/parameters/esiAcceptLanguage'),
            new OAS\Parameter(ref: '#/components/parameters/esiPathQuery'),
            new OAS\Parameter(ref: '#/components/parameters/esiDatasource'),
        ],
        requestBody: new OAS\RequestBody(
            description: 'JSON encoded data.',
            required: true,
            content: new OAS\MediaType(mediaType: 'text/plain', schema: new OAS\Schema(type: 'string')),
        ),
        responses: [
            new OAS\Response(response: '200', ref: '#/components/responses/esiResponse200'),
            new OAS\Response(response: '304', ref: '#/components/responses/esiResponse304'),
            new OAS\Response(response: '400', ref: '#/components/responses/esiV2Response400'),
            new OAS\Response(response: '401', ref: '#/components/responses/esiV2Response401'),
            new OAS\Response(response: '403', ref: '#/components/responses/esiV2Response403'),
            new OAS\Response(response: '420', ref: '#/components/responses/esiV2Response420'),
            new OAS\Response(response: '429', ref: '#/components/responses/esiV2Response429'),
            new OAS\Response(response: '500', ref: '#/components/responses/esiV2Response500'),
            new OAS\Response(response: '503', ref: '#/components/responses/esiV2Response503'),
            new OAS\Response(response: '504', ref: '#/components/responses/esiV2Response504'),
        ],
        security: [new OAS\Security\Requirement(scheme: 'BearerAuth')],
    )]
    public function esiPostV2(ServerRequestInterface $request, ?string $path = null): ResponseInterface
    {
        return $this->esiRequest($request, 'POST', $path, 2);
    }

    private function esiRequest(
        ServerRequestInterface $request,
        string $method,
        ?string $path,
        int $version,
    ): ResponseInterface {
        $this->app = $this->appAuth->getApp($request);

        // get input
        try {
            $esiPathQuery = $this->getEsiPathWithQueryParams($request, $path);
        } catch (\InvalidArgumentException $e) {
            if ($version === 1) {
                return $this->response->withStatus(400, $e->getMessage());
            }
            return $this->withJson($e->getMessage(), 400);
        }
        $dataSource = $this->getDataSource($request);
        if (str_contains($dataSource, ':')) {
            $dataSourceTmp = explode(':', $dataSource);
            $characterId = (int) $dataSourceTmp[0];
            $eveLoginName = !empty($dataSourceTmp[1]) ? $dataSourceTmp[1] : EveLogin::NAME_DEFAULT;
        } else {
            $characterId = (int) $dataSource;
            $eveLoginName = EveLogin::NAME_DEFAULT;
        }

        // Check ESI limits
        if ($this->checkLimits($version, $esiPathQuery, $method, $characterId)) {
            return $this->response;
        }

        // validate input
        $publicPath = EsiClient::isPublicPath($esiPathQuery);
        if (empty($esiPathQuery) || $publicPath || $characterId === 0) {
            if (empty($esiPathQuery)) {
                $reason = 'Path cannot be empty.';
            } elseif ($publicPath) {
                $reason = 'Public ESI routes are not allowed.';
            } else { // $characterId === 0
                $reason = 'The ' . self::HEADER_NEUCORE_EVE_CHARACTER . ' header and datasource '
                    . 'parameter cannot both be empty, one of them must contain an EVE character ID';
            }
            if ($version === 1) {
                return $this->response->withStatus(400, $reason);
            }
            return $this->withJson($reason, 400);
        }

        // Check app permission for EVE login
        if (!$this->hasEveLogin($eveLoginName)) {
            return $this->response->withStatus(403);
        }

        // Check app permission for the character
        if (!$this->appAuth->isCharacterAllowed($characterId)) {
            if ($version === 1) {
                return $this->response->withStatus(403);
            }
            return $this->withJson('Forbidden', 403);
        }

        $body = $method === 'POST' ? $request->getBody()->__toString() : null;

        // Send request and handle errors.
        try {
            $esiResponse = $this->esiClient->request(
                $esiPathQuery,
                $method,
                $body,
                $characterId,
                $eveLoginName,
                compatibilityDate: $request->getHeader('X-Compatibility-Date')[0] ?? null,
                acceptLanguage: $request->getHeader('Accept-Language')[0] ?? null,
            );
        } catch (RuntimeException $e) {
            if ($e->getCode() === 568420) {
                $errorMessage = EsiClientInterface::ERROR_CHARACTER_NOT_FOUND;
                if ($version === 1) {
                    return $this->response->withStatus(400, $errorMessage);
                }
                return $this->withJson($errorMessage, 400);
            } elseif ($e->getCode() === 568421) {
                $errorMessage = EsiClientInterface::ERROR_INVALID_TOKEN;
                if ($version === 1) {
                    return $this->response->withStatus(400, $errorMessage);
                }
                return $this->withJson($errorMessage, 400);
            } elseif ($e->getCode() === 568422) {
                $errorMessage = EsiClientInterface::ERROR_INVALID_ESI_PATH;
                if ($version === 1) {
                    return $this->response->withStatus(400, $errorMessage);
                }
                return $this->withJson($errorMessage, 400);
            } else {
                // should not happen
                return $this->withJson(EsiClientInterface::ERROR_UNKNOWN, 400);
            }
        } catch (ClientExceptionInterface $e) {
            $this->log->error(self::ERROR_MESSAGE_PREFIX . '(' . $this->appString() . '): ' . $e->getMessage());
            $esiResponse = $this->httpClientFactory->createResponse(
                500, // status
                [], // header
                $e->getMessage(), // body
            );
        }

        if ($esiResponse->getStatusCode() < 200 || $esiResponse->getStatusCode() > 299) {
            $message = $esiResponse->getBody()->getContents();
            $this->log->error(
                self::ERROR_MESSAGE_PREFIX . '(' . $this->appString() . ') ' . "$esiPathQuery: $message",
            );
        }

        return $this->buildResponse($esiResponse);
    }

    private function checkLimits(
        int $version,
        string $pathQuery,
        string $httpMethod,
        int $characterId,
    ): bool {
        $limit = EsiClient::getLimitWaitTime(
            $this->storage,
            $pathQuery,
            $httpMethod,
            $characterId,
            $this->errorLimitRemain,
            $this->rateLimitRemainPercent,
        );

        $reason = $limit['reason'] ?? null;
        if ($reason === EsiClient::REASON_ERROR_LIMIT) {
            $this->build429Response(
                EsiClient::MESSAGE_ERROR_LIMIT_REACHED,
                $limit['retryAt'],
                $version,
            );
        } elseif ($reason === EsiClient::REASON_RATE_LIMITED) {
            $this->build429Response(EsiClient::MESSAGE_RATE_LIMITED, $limit['retryAt'], $version);
        } elseif ($reason === EsiClient::REASON_THROTTLED) {
            $this->build429Response(
                'Undefined 429 response. ' . EsiClient::MESSAGE_THROTTLED,
                $limit['retryAt'],
                $version,
            );
        } elseif ($reason === EsiClient::REASON_RATE_LIMIT_GROUP) {
            $group = EsiClient::getRateLimitGroup($pathQuery, $httpMethod);
            $this->build429Response(
                sprintf(EsiClient::MESSAGE_RATE_LIMIT_GROUP_REACHED, (string) $group),
                $limit['retryAt'],
                $version,
            );
        } else {
            return false;
        }

        return true;
    }

    private function build429Response(string $message, int $retryAfter, int $version): void
    {
        $this->log->warning(self::ERROR_MESSAGE_PREFIX . $this->appString() . ": $message");
        if ($version === 1) {
            $this->response = $this->response->withStatus(429, $message);
        } else {
            $this->response = $this->response->withHeader(
                EsiClient::HEADER_RETRY_AFTER,
                (string) max(1, $retryAfter - time()),
            );
            $this->response = $this->withJson($message, 429);
        }
    }

    /**
     * @throws \InvalidArgumentException If a query parameter value is not a scalar.
     */
    private function getEsiPathWithQueryParams(ServerRequestInterface $request, ?string $path): string
    {
        if (empty($path)) {
            // for URLs like: /api/app/v2/esi?esi-path-query=%2Fcharacters%2F96061222%2Fassets%3Fpage%3D1
            $esiPath = $this->getQueryParam($request, 'esi-path-query', '');
        } else {
            // for URLs like /api/app/v2/esi/characters/96061222/assets?datasource=96061222&page=1
            $esiPath = $path;
            $esiParams = [];
            foreach ($request->getQueryParams() as $key => $value) {
                if ($key === self::PARAM_DATASOURCE) {
                    continue;
                }
                if (!is_scalar($value)) {
                    throw new \InvalidArgumentException("Query parameter '$key' must not be an array.");
                }
                $esiParams[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
            }
            if (!empty($esiParams)) {
                $esiPath .= '?' . implode('&', $esiParams);
            }
        }

        return $esiPath;
    }

    private function getDataSource(ServerRequestInterface $request): string
    {
        $character = $request->getHeader(self::HEADER_NEUCORE_EVE_CHARACTER)[0] ?? '';
        $login = $request->getHeader(self::HEADER_NEUCORE_EVE_LOGIN)[0] ?? '';
        if ($character !== '') {
            return "$character:$login";
        }

        return $this->getQueryParam($request, self::PARAM_DATASOURCE, '');
    }

    private function buildResponse(ResponseInterface $esiResponse): ResponseInterface
    {
        $body = $esiResponse->getBody()->__toString();
        $this->response->getBody()->write($body);

        $response = $this->response->withStatus($esiResponse->getStatusCode(), $esiResponse->getReasonPhrase());

        $headerAllowList = [
            'Content-Type',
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
        foreach ($esiResponse->getHeaders() as $name => $value) {
            if (in_array($name, $headerAllowList)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }

    private function appString(): string
    {
        if ($this->app) {
            return 'application ' . $this->app->getId() . ' "' . $this->app->getName() . '"';
        }
        return '';
    }

    private function validateTokenRequest(string $name, ServerRequestInterface $request): ?ResponseInterface
    {
        $this->eveLogin = $this->repositoryFactory->getEveLoginRepository()->findOneBy(['name' => $name]);
        if ($this->eveLogin === null) {
            return $this->response->withStatus(404);
        }

        $this->app = $this->appAuth->getApp($request);
        if (!$this->hasEveLogin($this->eveLogin->getName())) {
            return $this->response->withStatus(403);
        }

        return null;
    }

    private function hasEveLogin(string $eveLoginName): bool
    {
        if ($this->app === null) {
            return false;
        }

        foreach ($this->app->getEveLogins() as $login) {
            if ($login->getName() === $eveLoginName) {
                return true;
            }
        }

        return false;
    }
}
