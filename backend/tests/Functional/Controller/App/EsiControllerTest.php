<?php

/** @noinspection DuplicatedCode */

declare(strict_types=1);

namespace Tests\Functional\Controller\App;

use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Neucore\Controller\App\EsiController;
use Neucore\Data\EsiRateLimit;
use Neucore\Entity\Corporation;
use Neucore\Entity\EsiToken;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Role;
use Neucore\Factory\HttpClientFactoryInterface;
use Neucore\Factory\RepositoryFactory;
use Neucore\Middleware\Guzzle\EsiErrorLimit;
use Neucore\Service\EsiClient;
use Neucore\Service\ObjectManager;
use Neucore\Storage\Implementation\DatabaseStorage;
use Neucore\Storage\Interface\EsiHeaderStorage;
use Neucore\Storage\Variables;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Tests\Client;
use Tests\Functional\WebTestCase;
use Tests\Helper;
use Tests\HttpClientFactory;
use Tests\Logger;

class EsiControllerTest extends WebTestCase
{
    private Helper $helper;

    private Logger $logger;

    private DatabaseStorage $storage;

    protected function setUp(): void
    {
        $this->helper = new Helper();
        $this->helper->emptyDb();
        $om = $this->helper->getObjectManager();
        $this->logger = new Logger();

        $this->storage = new DatabaseStorage(
            new RepositoryFactory($om, null),
            new ObjectManager($om, $this->logger),
        );
        #apcu_clear_cache();
        #$this->storage = new \Neucore\Storage\Implementation\ApcuStorage();
    }

    public function testEveLoginCharacters403(): void
    {
        // no app
        $response1 = $this->runApp('GET', '/api/app/v1/esi/eve-login/name/characters');
        $this->assertSame(403, $response1?->getStatusCode());

        // App does not have "core.default".
        $eveLogin = (new EveLogin())->setName(EveLogin::NAME_DEFAULT);
        $this->helper->getEm()->persist($eveLogin);
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];
        $response2 = $this->runApp(
            'GET',
            '/api/app/v1/esi/eve-login/core.default/characters',
            null,
            $headers,
        );
        $this->assertSame(403, $response2?->getStatusCode());
    }

    public function testEveLoginCharacters403_MissingEveLogin(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN]);
        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];

        // app may not use the login
        $eveLogin = (new EveLogin())->setName('test-1');
        $this->helper->getEm()->persist($eveLogin);
        $this->helper->getEm()->flush();
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/characters', null, $headers);
        $this->assertSame(403, $response?->getStatusCode());
    }

    public function testEveLoginCharacters404(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN]);
        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];

        // login does not exist
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/name1/characters', null, $headers);
        $this->assertSame(404, $response?->getStatusCode());
    }

    public function testEveLoginCharacters200(): void
    {
        $eveLogin = (new EveLogin())->setName('test-1');
        $this->helper->getEm()->persist($eveLogin);
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN]);
        $app->addEveLogin($eveLogin);
        $character = $this->helper->addCharacterMain('Char 1', 123456);
        $esiToken = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($character)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0);
        $this->helper->getEm()->persist($esiToken);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/characters', null, $headers);

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame([123456], $this->parseJsonBody($response));
    }

    public function testEveLoginTokenData403(): void
    {
        $response0 = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/token-data');
        $this->assertSame(403, $response0?->getStatusCode());

        $app = $this->helper->addApp('A1', 's1', [Role::APP]);
        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response1 = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/token-data', null, $headers);
        $this->assertSame(403, $response1?->getStatusCode());
    }

    public function testEveLoginTokenData403_MissingLogin(): void
    {
        $eveLogin = (new EveLogin())->setName('test-1');
        $this->helper->getEm()->persist($eveLogin);
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN]);

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/token-data', null, $headers);

        $this->assertSame(403, $response?->getStatusCode());
    }

    public function testEveLoginTokenData403_WrongLogin(): void
    {
        $eveLogin = (new EveLogin())->setName('core.default');
        $this->helper->getEm()->persist($eveLogin);
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN], ['core.default']);

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/eve-login/core.default/token-data',
            null,
            $headers,
        );

        $this->assertSame(403, $response?->getStatusCode());
    }

    public function testEveLoginTokenData404(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN], ['test-1']);

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-2/token-data', null, $headers);

        $this->assertSame(404, $response?->getStatusCode());
    }

    public function testEveLoginTokenData200(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN], ['test-1']);
        $eveLogin = $app->getEveLogins()[0];
        $character = $this->helper->addCharacterMain('Char 1', 123456);
        $esiToken = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($character)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0)->setValidToken(true);
        $this->helper->getEm()->persist($esiToken);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/token-data', null, $headers);

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame([[
            'lastChecked' => null,
            'characterId' => 123456,
            'characterName' => 'Char 1',
            'corporationId' => null,
            'allianceId' => null,
        ]], $this->parseJsonBody($response));
    }

    public function testAccessToken403_App(): void
    {
        $response = $this->runApp('GET', '/api/app/v1/esi/access-token/321?eveLoginName=test');

        $this->assertSame(403, $response?->getStatusCode());
    }

    public function testAccessToken403_EveLogin(): void
    {
        $this->helper->addEveLogin('test');
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_TOKEN]);

        $headers = ['Authorization' => 'Bearer ' . base64_encode("{$app->getId()}:s1")];
        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/access-token/321?eveLoginName=test',
            null,
            $headers,
        );

        $this->assertSame(403, $response?->getStatusCode());
    }

    public function testAccessToken404(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_TOKEN], ['test']);

        $headers = ['Authorization' => 'Bearer ' . base64_encode("{$app->getId()}:s1")];
        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/access-token/321?eveLoginName=test',
            null,
            $headers,
        );

        $this->assertSame(404, $response?->getStatusCode());
    }

    public function testAccessToken204(): void
    {
        $character = $this->helper->addCharacterMain('C1', 123, [Role::USER], withEsiToken: false);
        $esiToken = $this->helper
            ->createOrUpdateEsiToken($character, loginName: 'test', refreshToken: '');
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_TOKEN]);
        $app->addEveLogin($esiToken->getEveLogin() ?: new EveLogin());
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $headers = ['Authorization' => 'Bearer ' . base64_encode("{$app->getId()}:s1")];
        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/access-token/123?eveLoginName=test',
            null,
            $headers,
        );

        $this->assertSame(204, $response?->getStatusCode());
    }

    /**
     * @throws \Exception
     */
    public function testAccessToken200(): void
    {
        $character = $this->helper->addCharacterMain('C1', 123, [Role::USER], withEsiToken: false);
        $now = time();
        $accessToken = Helper::generateToken(['scope-one'])[0];
        $esiToken = $this->helper->createOrUpdateEsiToken(
            $character,
            $now - 60,
            $accessToken,
            true,
            'test',
            ['scope-one'],
        );
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_TOKEN]);
        $app->addEveLogin($esiToken->getEveLogin() ?: new EveLogin());
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(body: (string) json_encode([
            'access_token' => $accessToken,
            'refresh_token' => 'rf',
            'expires' => $now + 60,
        ])));

        $headers = ['Authorization' => 'Bearer ' . base64_encode("{$app->getId()}:s1")];
        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/access-token/123?eveLoginName=test',
            null,
            $headers,
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame([
            'token' => $accessToken,
            'scopes' => ['scope-one'],
            'expires' => $now + 60,
        ], $this->parseJsonBody($response));
    }

    public function testEsiV2403(): void
    {
        $response1 = $this->runApp('GET', '/api/app/v2/esi');
        $this->assertSame(403, $response1?->getStatusCode());

        $appId = $this->helper->addApp('A1', 's1', [Role::APP])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        $response2 = $this->runApp('GET', '/api/app/v2/esi', null, $headers);
        $this->assertSame(403, $response2?->getStatusCode());
    }

    public function testEsiV2403_MissingEveLogin(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], ['another-app'])
            ->getId();

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=123:core.default',
            [],
            [
                'Authorization' => 'Bearer ' . base64_encode($appId . ':s1'),
                'If-None-Match' => '686897696a7c876b7e',
            ],
        );

        $this->assertSame(403, $response?->getStatusCode());
        $this->assertSame('', $response->getBody()->__toString());
    }

    public function testEsiV1400_MissingParameters_ReasonPhrase(): void
    {
        // Only test the reason phrase, the rest is in v2 test.

        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        $response1 = $this->runApp('GET', '/api/app/v1/esi', null, $headers);
        $this->assertSame(400, $response1?->getStatusCode());
        $this->assertSame('Path cannot be empty.', $response1->getReasonPhrase());
    }

    public function testEsiV2400_MissingParameters(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        $response1 = $this->runApp('GET', '/api/app/v2/esi', null, $headers);
        $this->assertSame(400, $response1?->getStatusCode());
        $this->assertSame('"Path cannot be empty."', $response1->getBody()->__toString());

        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi/characters/96061222/stats/',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );
        $this->assertSame(400, $response2?->getStatusCode());
        $this->assertSame(
            '"The ' . EsiController::HEADER_NEUCORE_EVE_CHARACTER . ' header and datasource '
            . 'parameter cannot both be empty, one of them must contain an EVE character ID"',
            $response2->getBody()->__toString(),
        );
    }

    public function testEsiV2400_PublicRoute(): void
    {
        // No need to test this with v1 route, the only difference is tested with
        // testEsiV1400_MissingParameters_ReasonPhrase().

        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        // without a version or a slash at the end (new OpenAPI definition)
        $response1a = $this->runApp('GET', '/api/app/v2/esi/alliances', null, $headers);
        $this->assertSame(400, $response1a?->getStatusCode());
        $this->assertSame('"Public ESI routes are not allowed."', $response1a->getBody()->__toString());

        // with a version and a slash at the end (old swagger definition)
        $response1b = $this->runApp('GET', '/api/app/v2/esi/v1/alliances/', null, $headers);
        $this->assertSame(400, $response1b?->getStatusCode());
        $this->assertSame('"Public ESI routes are not allowed."', $response1b->getBody()->__toString());

        // with /latest and a slash at the end (old swagger definition)
        $response1c = $this->runApp('GET', '/api/app/v2/esi/latest/alliances/', null, $headers);
        $this->assertSame(400, $response1c?->getStatusCode());
        $this->assertSame('"Public ESI routes are not allowed."', $response1c->getBody()->__toString());

        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi/alliances/123456/icons/',
            null,
            $headers,
        );
        $this->assertSame(400, $response2?->getStatusCode());
        $this->assertSame('"Public ESI routes are not allowed."', $response2->getBody()->__toString());

        $response3 = $this->runApp(
            'GET',
            '/api/app/v2/esi/killmails/123456/123abc/',
            null,
            $headers,
        );
        $this->assertSame(400, $response3?->getStatusCode());
        $this->assertSame('"Public ESI routes are not allowed."', $response3->getBody()->__toString());
    }

    public function testEsiV2400_QueryParamArray(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/characters/96061222/stats/?page[]=1&datasource=123',
            null,
            $headers,
        );
        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame('"Query parameter \'page\' must not be an array."', $response->getBody()->__toString());
    }

    public function testEsiV2200_QueryParamsEncoded(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $capturedUri = '';
        $httpClient = new Client();
        $httpClient->setMiddleware(function () use (&$capturedUri) {
            return function (RequestInterface $request) use (&$capturedUri) {
                $capturedUri = (string) $request->getUri();
            };
        });
        $httpClient->setResponse(new Response(200, [], '{"key": "value"}'));

        // The "page" value contains "&" and "=" characters. They must not be re-interpreted as
        // delimiters of the outgoing ESI request.
        $response = $this->runApp(
            'GET',
            #                                                    1&  x=  2&
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1%26x%3D2&datasource=123',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame('https://esi.evetech.net/v3/characters/96061222/assets/?page=1%26x%3D2', $capturedUri);
    }

    public function testEsiV1400_CharacterNotFound_ReasonPhrase(): void
    {
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/characters/96061222/stats/?datasource=96061222',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );

        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame('Character not found.', $response->getReasonPhrase());
    }

    public function testEsiV2400_CharacterNotFound(): void
    {
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/characters/96061222/stats/?datasource=96061222',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );

        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame('"Character not found."', $response->getBody()->__toString());
    }

    public function testEsiV1400_MissingToken_ReasonPhrase(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER]);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], ['Test-1'])
            ->getId();

        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi/characters/96061222/stats/?datasource=123%3ATest-1',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );

        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame('Character has no valid token.', $response->getReasonPhrase());
    }

    public function testEsiV2400_MissingToken(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER]);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], ['Test-1'])
            ->getId();

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/characters/96061222/stats/?datasource=123%3ATest-1',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );

        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame('"Character has no valid token."', $response->getBody()->__toString());
    }

    public function testEsiV1429_ReasonPhrase(): void
    {
        // Only test the reason phrase, the rest is in v2 test.

        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        // add var
        $this->storage->set(
            Variables::ESI_ERROR_LIMIT,
            (string) \json_encode(new \Neucore\Data\EsiErrorLimit(time(), 20, 86)),
        );

        $response = $this->runApp(
            'GET',
            '/api/app/v1/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [LoggerInterface::class => $this->logger, EsiHeaderStorage::class => $this->storage],
        );

        $this->assertSame(429, $response?->getStatusCode());
        $this->assertSame([], $response->getHeader('Retry-After'));
        $this->assertSame('Maximum permissible ESI error limit reached.', $response->getReasonPhrase());
    }

    public function testEsiV2429_ErrorLimit(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        // add var
        $this->storage->set(
            Variables::ESI_ERROR_LIMIT,
            (string) \json_encode(new \Neucore\Data\EsiErrorLimit(time(), 20, 86)),
        );

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [LoggerInterface::class => $this->logger, EsiHeaderStorage::class => $this->storage],
        );

        $this->assertSame(429, $response?->getStatusCode());
        $this->assertGreaterThan('84', $response->getHeaderLine('Retry-After'));
        $this->assertLessThanOrEqual('86', $response->getHeaderLine('Retry-After'));
        $this->assertSame(
            '"Maximum permissible ESI error limit reached."',
            $response->getBody()->__toString(),
        );
        $this->assertSame(
            'App\EsiController: application ' . $appId
            . ' "A1": Maximum permissible ESI error limit reached.',
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2429_ErrorLimitNotReached(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        // add var
        $this->storage->set(
            Variables::ESI_ERROR_LIMIT,
            (string) \json_encode(new \Neucore\Data\EsiErrorLimit(time(), 21, 86)),
        );

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [EsiHeaderStorage::class => $this->storage],
        );

        $this->assertNotEquals(429, $response?->getStatusCode());
    }

    public function testEsiV2429_ErrorLimitReachedAndReset(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        // add var
        $this->storage->set(
            Variables::ESI_ERROR_LIMIT,
            (string) \json_encode(new \Neucore\Data\EsiErrorLimit(time() - 87, 20, 86)),
        );

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [EsiHeaderStorage::class => $this->storage],
        );

        $this->assertNotEquals(429, $response?->getStatusCode());
    }

    public function testEsiV2429_RateLimited(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        $this->storage->set(Variables::ESI_RATE_LIMITED, (string) (time() - 10));
        $response1 = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );
        $this->assertNotEquals(429, $response1?->getStatusCode());

        $this->storage->set(Variables::ESI_RATE_LIMITED, (string) (time() + 20));
        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [LoggerInterface::class => $this->logger, EsiHeaderStorage::class => $this->storage],
        );

        $this->assertSame(429, $response2?->getStatusCode());
        $this->assertGreaterThan('18', $response2->getHeaderLine('Retry-After'));
        $this->assertLessThanOrEqual('20', $response2->getHeaderLine('Retry-After'));
        $errorMessage = 'ESI rate limit reached.';
        $this->assertSame(json_encode($errorMessage), $response2->getBody()->__toString());
        $this->assertSame(
            "App\EsiController: application $appId \"A1\": $errorMessage",
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2429_Throttled(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        $this->storage->set(Variables::ESI_THROTTLED, (string) (time() - 5));
        $response1 = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );
        $this->assertNotEquals(429, $response1?->getStatusCode());

        $this->storage->set(Variables::ESI_THROTTLED, (string) (time() + 5));
        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [LoggerInterface::class => $this->logger, EsiHeaderStorage::class => $this->storage],
        );

        $this->assertSame(429, $response2?->getStatusCode());
        $this->assertGreaterThan('3', $response2->getHeaderLine('Retry-After'));
        $this->assertLessThanOrEqual('5', $response2->getHeaderLine('Retry-After'));
        $errorMessage = 'Undefined 429 response. You have been temporarily throttled.';
        $this->assertSame(json_encode($errorMessage), $response2->getBody()->__toString());
        $this->assertSame(
            "App\EsiController: application $appId \"A1\": $errorMessage",
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2429_RateLimits(): void
    {
        $appId = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY])->getId();

        $charId = 1234;
        $group = 'char-detail';

        // add var
        $this->storage->set(
            Variables::ESI_RATE_LIMIT,
            EsiRateLimit::toJson(["$group:$charId" => new EsiRateLimit(
                'char-detail',
                '600/15m',
                100,
                2,
                time() - 3,
            )]),
        );

        $response = $this->runApp(
            'GET',
            "/api/app/v2/esi/characters/$charId/roles",
            [],
            [
                'Authorization' => 'Bearer ' . base64_encode($appId . ':s1'),
                'Neucore-EveCharacter' => "$charId",
            ],
            [LoggerInterface::class => $this->logger, EsiHeaderStorage::class => $this->storage],
        );

        $this->assertSame(429, $response?->getStatusCode());
        $this->assertGreaterThan(0, $response->getHeaderLine('Retry-After'));
        $this->assertLessThanOrEqual(900, $response->getHeaderLine('Retry-After'));
        $this->assertSame(
            "\"Maximum permissible ESI rate limit reached for group '$group'.\"",
            $response->getBody()->__toString(),
        );
        $this->assertSame(
            'App\EsiController: application ' . $appId
            . " \"A1\": Maximum permissible ESI rate limit reached for group '$group'.",
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2500_ClientException(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $httpClient = new Client();
        $httpClient->setMiddleware(function () {
            throw new TransferException("error message", new Request('GET', '/'), 500);
        });
        $httpClient->setResponse(new Response());

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/universe/structures/1/?page=1&datasource=123:core.default',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($httpClient),
                LoggerInterface::class => $this->logger,
            ],
        );

        $this->assertSame(500, $response?->getStatusCode());
        $this->assertSame('error message', $response->getBody()->__toString());
        $this->assertSame(
            'App\EsiController: (application ' . $appId . ' "A1"): error message',
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2400_EsiError(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(
            400,
            [],
            '{"error": "not a potential structure_id (id < 100000000)"}',
        ));

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/universe/structures/1/?page=1&datasource=123:core.default',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($httpClient),
                LoggerInterface::class => $this->logger,
            ],
        );

        $this->assertSame(400, $response?->getStatusCode());
        $this->assertSame(
            '{"error": "not a potential structure_id (id < 100000000)"}',
            $response->getBody()->__toString(),
        );
        $this->assertSame(
            'App\EsiController: (application ' . $appId . ' "A1") '
            . '/universe/structures/1/?page=1: '
            . '{"error": "not a potential structure_id (id < 100000000)"}',
            $this->logger->getHandler()?->getRecords()[0]['message'],
        );
    }

    public function testEsiV2200_AllHeaders(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(
            200,
            [
                'Content-Type' => ['application/json; charset=UTF-8'],
                'Expires' => ['Sun, 10 Feb 2019 19:22:52 GMT'],
                EsiClient::HEADER_ERROR_LIMIT_REMAIN => ['100'],
                EsiClient::HEADER_ERROR_LIMIT_RESET => ['60'],
                EsiClient::HEADER_RATE_LIMIT_GROUP => ['fitting'],
                EsiClient::HEADER_RATE_LIMIT_LIMIT => ['150/15m'],
                EsiClient::HEADER_RATE_LIMIT_REMAINING => ['149'],
                EsiClient::HEADER_RATE_LIMIT_USED => ['1'],
                EsiClient::HEADER_COMPATIBILITY_DATE => ['2025-07-11'],
                EsiClient::HEADER_PAGES => ['3'],
                EsiClient::HEADER_WARNING => ['199 - This route has an upgrade available'],
                EsiClient::HEADER_RETRY_AFTER => ['55'],
            ],
            '{"key": "value"}',
        ));

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=123:core.default',
            [],
            [
                'Authorization' => 'Bearer ' . base64_encode($appId . ':s1'),
                'If-None-Match' => '686897696a7c876b7e',
            ],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame('{"key": "value"}', $response->getBody()->__toString());
        $this->assertSame([
            'Content-Type' => ['application/json; charset=UTF-8'],
            'Expires' => ['Sun, 10 Feb 2019 19:22:52 GMT'],
            EsiClient::HEADER_ERROR_LIMIT_REMAIN => ['100'],
            EsiClient::HEADER_ERROR_LIMIT_RESET => ['60'],
            EsiClient::HEADER_RATE_LIMIT_GROUP => ['fitting'],
            EsiClient::HEADER_RATE_LIMIT_LIMIT => ['150/15m'],
            EsiClient::HEADER_RATE_LIMIT_REMAINING => ['149'],
            EsiClient::HEADER_RATE_LIMIT_USED => ['1'],
            EsiClient::HEADER_COMPATIBILITY_DATE => ['2025-07-11'],
            EsiClient::HEADER_PAGES => ['3'],
            EsiClient::HEADER_WARNING => [
                '199 - This route has an upgrade available',
            ],
            EsiClient::HEADER_RETRY_AFTER => ['55'],
        ], $response->getHeaders());
    }

    public function testEsiV2200_Middleware(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        // create the client with middleware
        $httpClient = new Client();
        $httpClient->setMiddleware(new EsiErrorLimit($this->storage));
        $httpClient->setResponse(new Response(
            200,
            [
                EsiClient::HEADER_ERROR_LIMIT_REMAIN => ['100'],
                EsiClient::HEADER_ERROR_LIMIT_RESET => ['60'],
            ],
        ));

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=123',
            [],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($httpClient),
                EsiHeaderStorage::class => $this->storage,
            ],
        );

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame([
            EsiClient::HEADER_ERROR_LIMIT_REMAIN => ['100'],
            EsiClient::HEADER_ERROR_LIMIT_RESET => ['60'],
        ], $response->getHeaders());

        $esiErrorValues = \Neucore\Data\EsiErrorLimit::fromJson(
            (string) $this->storage->get(Variables::ESI_ERROR_LIMIT),
        );
        $this->assertLessThanOrEqual(time(), $esiErrorValues->updated);
        $this->assertSame(100, $esiErrorValues->remain);
        $this->assertSame(60, $esiErrorValues->reset);
    }

    public function testEsiV2200_PathAsParameter(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(200, [], '{"key": "value"}'));

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi?esi-path-query=' . urlencode('/v3/characters/96061222/assets/?page=1')
                . '&datasource=123',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );
        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame('{"key": "value"}', $response->getBody()->__toString());
    }

    public function testEsiV2200_OtherEveLogin(): void
    {
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], ['login2']);
        $eveLogin = $app->getEveLogins()[0];
        $character = $this->helper->addCharacterMain('C1', 123);
        $esiToken = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($character)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0)->setValidToken(true);
        $this->helper->getEm()->persist($esiToken);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(200, [], '{"key": "value"}'));

        $response = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=123:login2',
            null,
            ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );

        $this->assertSame('{"key": "value"}', $response?->getBody()->__toString());
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testEsiV2200_DatasourceHeaders(): void
    {
        $app = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT, 'login2']);
        $eveLogin = $app->getEveLogins()[1];
        $character = $this->helper->addCharacterMain('C1', 123, [Role::USER], tokenValid: true);
        $esiToken = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($character)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0)->setValidToken(true);
        $this->helper->getEm()->persist($esiToken);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $httpClient = new Client();
        $httpClient->setResponse(
            new Response(200, [], '{"key": "value1"}'),
            new Response(200, [], '{"key": "value2"}'),
        );

        $response1 = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=invalid',
            null,
            [
                'Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1'),
                EsiController::HEADER_NEUCORE_EVE_CHARACTER => '123',
            ],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );
        $this->assertSame(200, $response1?->getStatusCode());
        $this->assertSame('{"key": "value1"}', $response1->getBody()->__toString());

        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=invalid',
            null,
            [
                'Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1'),
                EsiController::HEADER_NEUCORE_EVE_CHARACTER => '123',
                EsiController::HEADER_NEUCORE_EVE_LOGIN => 'login2',
            ],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );
        $this->assertSame(200, $response2?->getStatusCode());
        $this->assertSame('{"key": "value2"}', $response2->getBody()->__toString());
    }

    public function testEsiPostV2403(): void
    {
        $response1 = $this->runApp('POST', '/api/app/v2/esi');
        $this->assertSame(403, $response1?->getStatusCode());

        $appId = $this->helper->addApp('A1', 's1', [Role::APP])->getId();
        $headers = ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')];

        $response2 = $this->runApp('POST', '/api/app/v2/esi', null, $headers);
        $this->assertSame(403, $response2?->getStatusCode());
    }

    public function testEsiPostV2403_MissingEveLogin(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $response = $this->runApp(
            'POST',
            '/api/app/v1/esi/v2/characters/96061222/assets/names/?datasource=123:another-app',
            [123456],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
        );

        $this->assertSame(403, $response?->getStatusCode());
        $this->assertSame('', $response->getBody()->__toString());
    }

    public function testEsiPostV2200(): void
    {
        $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $appId = $this->helper
            ->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT])
            ->getId();

        $httpClient = new Client();
        $httpClient->setResponse(new Response(
            200,
            [],
            '[{ "item_id": 12345,"name": "Awesome Name" }]',
        ));

        $response = $this->runApp(
            'POST',
            '/api/app/v1/esi/v2/characters/96061222/assets/names/?datasource=123',
            [123456],
            ['Authorization' => 'Bearer ' . base64_encode($appId . ':s1')],
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame(
            [['item_id' => 12345, 'name' => 'Awesome Name']],
            \json_decode($response->getBody()->__toString(), true),
        );
    }

    public function testEsiV2403RestrictedApp(): void
    {
        $corp = (new Corporation())->setId(10)->setName('Corp ten');
        $this->helper->getEm()->persist($corp);
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_PROXY], [EveLogin::NAME_DEFAULT]);
        $app->addCorporation($corp);

        $charAllowed = $this->helper->addCharacterMain('C1', 123, [Role::USER], [], true, null, 123456, true);
        $charAllowed->setCorporation($corp);
        $this->helper->addCharacterMain('C2', 456, [Role::USER], [], true, null, 123456, true);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];

        // char 456: player has no character in the app's corporation
        $response1 = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=456',
            null,
            $headers,
        );
        $this->assertSame(403, $response1?->getStatusCode());
        $this->assertSame('"Forbidden"', $response1->getBody()->__toString());

        // char 123: is in the app's corporation
        $httpClient = new Client();
        $httpClient->setResponse(new Response(200, [], '{"key": "value"}'));
        $response2 = $this->runApp(
            'GET',
            '/api/app/v2/esi/v3/characters/96061222/assets/?page=1&datasource=123',
            null,
            $headers,
            [HttpClientFactoryInterface::class => new HttpClientFactory($httpClient)],
        );
        $this->assertSame(200, $response2?->getStatusCode());
        $this->assertSame('{"key": "value"}', $response2->getBody()->__toString());
    }

    public function testEveLoginCharacters200RestrictedApp(): void
    {
        $eveLogin = (new EveLogin())->setName('test-1');
        $corp = (new Corporation())->setId(10)->setName('Corp ten');
        $this->helper->getEm()->persist($eveLogin);
        $this->helper->getEm()->persist($corp);
        $app = $this->helper->addApp('A1', 's1', [Role::APP, Role::APP_ESI_LOGIN]);
        $app->addEveLogin($eveLogin);
        $app->addCorporation($corp);

        $charAllowed = $this->helper->addCharacterMain('Char 1', 123456);
        $charAllowed->setCorporation($corp);
        $esiToken1 = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($charAllowed)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0);
        $this->helper->getEm()->persist($esiToken1);

        $charDisallowed = $this->helper->addCharacterMain('Char 2', 234567);
        $esiToken2 = (new EsiToken())->setEveLogin($eveLogin)->setCharacter($charDisallowed)
            ->setRefreshToken('rt')->setAccessToken('at')->setExpires(0);
        $this->helper->getEm()->persist($esiToken2);
        $this->helper->getEm()->flush();
        $this->helper->getEm()->clear();

        $headers = ['Authorization' => 'Bearer ' . base64_encode($app->getId() . ':s1')];
        $response = $this->runApp('GET', '/api/app/v1/esi/eve-login/test-1/characters', null, $headers);

        $this->assertSame(200, $response?->getStatusCode());
        $this->assertSame([123456], $this->parseJsonBody($response));
    }
}
