<?php

/** @noinspection DuplicatedCode */

declare(strict_types=1);

namespace Tests\Functional\Controller\User;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Eve\Sso\AuthenticationProvider;
use Neucore\Application;
use Neucore\Controller\User\AuthController;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Role;
use Neucore\Entity\SystemVariable;
use Neucore\Factory\HttpClientFactoryInterface;
use Neucore\Factory\RepositoryFactory;
use Neucore\Middleware\Psr15\CSRFToken;
use Neucore\Service\Config;
use Neucore\Service\ObjectManager;
use Neucore\Service\SessionData;
use Neucore\Service\TokenCrypt;
use GuzzleHttp\Psr7\Response;
use Psr\Log\LoggerInterface;
use Tests\Helper;
use Tests\Functional\WebTestCase;
use Tests\Client;
use Tests\HttpClientFactory;
use Tests\Logger;
use Tests\RequestFactory;
use Tests\WriteErrorListener;

class AuthControllerTest extends WebTestCase
{
    private static string $state = '1jdHR64hSdYf';

    private static EntityManagerInterface $em;

    private static WriteErrorListener $writeErrorListener;

    private Client $client;

    private Helper $helper;

    private Logger $log;

    public static function setupBeforeClass(): void
    {
        self::$em = (new Helper())->getEm();
        self::$writeErrorListener = new WriteErrorListener();
    }

    protected function setUp(): void
    {
        $_SESSION = null;
        $this->client = new Client();
        $this->helper = new Helper();
        $this->helper->emptyDb();
        $this->log = new Logger();
    }

    public function tearDown(): void
    {
        self::$em->getEventManager()->removeEventListener(Events::onFlush, self::$writeErrorListener);
        $this->helper->resetSessionData();
    }

    public function testLogin_SsoException()
    {
        $_SESSION = [];
        SessionData::setReadOnly(false);

        // For the request to the metadata URL
        $this->client->setResponse(new Response());

        $om = $this->helper->getObjectManager();
        $logger = new Logger();
        $controller = new AuthController(
            new \Slim\Psr7\Response(),
            new ObjectManager($om, $logger),
            new RepositoryFactory($om, null),
            new SessionData(),
            new AuthenticationProvider(
                [
                    'clientId'       => 'your-EVE-app-client-ID',
                    'clientSecret'   => 'your-EVE-app-secret-key',
                    'redirectUri'    => 'https://your-callback.url',
                ],
                httpClient: $this->client,
            ),
            new Config(['eve' => ['scopes' => '']]),
            $logger,
        );

        $response = $controller->login(EveLogin::NAME_DEFAULT, RequestFactory::createRequest());

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(
            ['redirectToLoginUrl: Missing entries from metadata URL.'],
            $logger->getMessages(),
        );
    }

    public function testLogin_404()
    {
        $response = $this->runApp('GET', '/login/invalid');
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('Login not found.<br><br><a href="/">Home</a>', $response->getBody()->__toString());
    }

    public function testLogin_CustomLogin()
    {
        // add EveLogin
        $loginId = 'custom1';
        $eveLogin = (new EveLogin())->setName($loginId);
        $this->helper->getObjectManager()->persist($eveLogin);
        $this->helper->getObjectManager()->flush();

        $response = $this->runApp('GET', "/login/$loginId");

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('eveonline.com/v2/oauth/authorize', $response->getHeader('location')[0]);

        $sess = new SessionData();
        $this->assertStringStartsWith($this->getStatePrefix($loginId), $sess->get('auth_state'));
    }

    public function testLogin_DefaultOrAlt()
    {
        $response = $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('eveonline.com/v2/oauth/authorize', $response->getHeader('location')[0]);

        $sess = new SessionData();
        $this->assertStringStartsWith($this->getStatePrefix(EveLogin::NAME_DEFAULT), $sess->get('auth_state'));
    }

    public function testLogin_RedirectParam(): void
    {
        // a valid value is stored
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect=Service/42');
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('Service/42', $session['auth_redirect']);

        // an absolute URL is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect=https://evil.com');
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);

        // a protocol-relative URL is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect=//evil.com');
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);

        // a URL with a javascript: scheme is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect=javascript:alert(1)');
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);

        // a value that is too long is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect=' . str_repeat('a', 201));
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);

        // an array value is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT . '?redirect[]=x');
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);

        // a missing parameter is discarded
        $this->runApp('GET', '/login/' . EveLogin::NAME_DEFAULT);
        $session = (new SessionData())->getAll() ?? [];
        $this->assertSame('', $session['auth_redirect']);
    }

    public function testLogin_NoScopesForbidden()
    {
        $response = $this->runApp('GET', '/login/' . EveLogin::NAME_NO_SCOPES);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Forbidden.', $response->getBody()->__toString());
    }

    public function testLogin_NoScopesOrNoScopesAlt()
    {
        // activate "no-scopes" login
        $setting = new SystemVariable(SystemVariable::ALLOW_LOGIN_NO_SCOPES);
        $setting->setValue('1');
        $this->helper->getObjectManager()->persist($setting);
        $this->helper->getObjectManager()->flush();

        $response = $this->runApp('GET', '/login/' . EveLogin::NAME_NO_SCOPES);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('eveonline.com/v2/oauth/authorize', $response->getHeader('location')[0]);

        $sess = new SessionData();
        $this->assertStringStartsWith($this->getStatePrefix(EveLogin::NAME_NO_SCOPES), $sess->get('auth_state'));
    }

    public function testLogin_Mail()
    {
        $response = $this->runApp('GET', '/login/' . EveLogin::NAME_MAIL);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('eveonline.com/v2/oauth/authorize', $response->getHeader('location')[0]);

        $sess = new SessionData();
        $this->assertStringStartsWith($this->getStatePrefix(EveLogin::NAME_MAIL), $sess->get('auth_state'));
    }

    public function testCallback_FirstHop_MetaRefresh()
    {
        $response = $this->runApp('GET', '/login-callback?code=abc&state=xyz');

        // The first (cross-site) request is answered with a meta refresh to a same-site URL,
        // so that the SameSite=Strict session cookie is sent on the second request.
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/html', $response->getHeader('Content-Type')[0]);
        $this->assertStringContainsString(
            '<meta http-equiv="refresh" content="0; url=/login-callback?code=abc&amp;state=xyz&amp;redirected=1">',
            (string) $response->getBody(),
        );
    }

    public function testCallback_LegacyPath_FirstHop_MetaRefresh()
    {
        $response = $this->runApp('GET', '/api/user/auth/callback?code=abc&state=xyz');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(
            '<meta http-equiv="refresh" '
            . 'content="0; url=/api/user/auth/callback?code=abc&amp;state=xyz&amp;redirected=1">',
            (string) $response->getBody(),
        );
    }

    public function testCallback_EmptyState()
    {
        /** @noinspection PhpArrayWriteIsNotUsedInspection */
        $_SESSION = ['auth_state' => '', 'auth_result' => null];

        $response = $this->runApp('GET', '/login-callback?state=123&redirected=1');
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(
            ['success' => false, 'message' => 'OAuth state missing.'],
            $_SESSION['auth_result'],
        );
    }

    public function testCallback_InvalidStateException()
    {
        $state = self::$state;
        $_SESSION = ['auth_state' => $state, 'auth_result' => null];

        $response = $this->runApp('GET', '/login-callback?state=INVALID&redirected=1'); // fail early
        $this->assertSame(302, $response->getStatusCode());

        $this->assertfalse(isset($_SESSION['auth_state'])); // test that it was deleted
        $this->assertSame(
            ['success' => false, 'message' => 'OAuth state mismatch.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_CustomLogin_MissingEveLogin()
    {
        // add EveLogin
        $charId = 123; // the ID used in Helper::generateToken
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        $this->loginUser($charId);

        [$token, $keySet] = Helper::generateToken([]);
        $state = $this->getStatePrefix('custom1') . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            ['success' => false, 'message' => 'Error, ESI token not added: Invalid login link.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_CustomLogin_NotLoggedIn()
    {
        // add EveLogin
        $loginId = 'custom1';
        $charId = 123; // the ID used in Helper::generateToken
        $this->helper->getEm()->persist((new EveLogin())->setName($loginId)->setEsiScopes('scope1'));
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        // not logged in

        [$token, $keySet] = Helper::generateToken(['scope1']);
        $state = $this->getStatePrefix($loginId) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            ['success' => false, 'message' => 'Error, ESI token not added: Not logged in, login first.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_CustomLogin_CharacterNotOnAccount()
    {
        // add EveLogin
        $loginId = 'custom1';
        $charId = 456; // Not the ID used in Helper::generateToken
        $this->helper->getEm()->persist((new EveLogin())->setName($loginId)->setEsiScopes('scope1'));
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        $this->loginUser($charId);

        [$token, $keySet] = Helper::generateToken(['scope1']);
        $state = $this->getStatePrefix($loginId) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Error, ESI token not added: Character not found on this account, please add it first.',
            ],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_CustomLogin_RoleError()
    {
        // add EveLogin
        $loginId = 'custom1';
        $charId = 123; // the ID used in Helper::generateToken
        $this->helper->getEm()->persist(
            (new EveLogin())->setName($loginId)->setEsiScopes('scope1')->setEveRoles(['Auditor']),
        );
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        $this->loginUser($charId);

        [$token, $keySet] = Helper::generateToken(['scope1']);
        $state = $this->getStatePrefix($loginId) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"roles": []}'), // getCharactersCharacterIdRoles
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            ['success' => false, 'message' => 'Error, ESI token not added: Character does not have required role(s).'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_CustomLogin_Success()
    {
        // add EveLogin
        $loginId = 'custom1';
        $charId = 123; // the ID used in Helper::generateToken
        $this->helper->getEm()->persist(
            (new EveLogin())->setName($loginId)->setEsiScopes('scope1')->setEveRoles(['Auditor']),
        );
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        $this->loginUser($charId);

        [$token, $keySet] = Helper::generateToken(['scope1']);
        $state = $this->getStatePrefix($loginId) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"roles": ["Auditor"]}'), // getCharactersCharacterIdRoles
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(['success' => true, 'message' => 'ESI token added.'], $_SESSION['auth_result']);

        $esiTokens = (new RepositoryFactory($this->helper->getObjectManager(), null))
            ->getEsiTokenRepository()->findBy([]);
        $this->assertSame(1, count($esiTokens));
        $this->assertSame($charId, $esiTokens[0]->getCharacter()->getId());
        $this->assertSame($loginId, $esiTokens[0]->getEveLogin()->getName());
        // tokens are stored encrypted if NEUCORE_TOKEN_ENCRYPTION_KEY is set
        $crypt = new TokenCrypt((new Application())->loadSettings(true), null);
        $this->assertSame('gEy...fM0', $crypt->decrypt($esiTokens[0]->getRefreshToken()));
        $this->assertSame($token, $crypt->decrypt($esiTokens[0]->getAccessToken()));
        $this->assertLessThanOrEqual(time() + 1200, $esiTokens[0]->getExpires());
        $this->assertTrue($esiTokens[0]->getValidToken());
        $this->assertLessThanOrEqual(time(), $esiTokens[0]->getValidTokenTime()->getTimestamp());
        $this->assertTrue($esiTokens[0]->getHasRoles());
    }

    /**
     * @throws \Exception
     */
    public function testCallback_RedirectParam(): void
    {
        // add EveLogin
        $loginId = 'custom1';
        $charId = 123; // the ID used in Helper::generateToken
        $this->helper->getEm()->persist(
            (new EveLogin())->setName($loginId)->setEsiScopes('scope1')->setEveRoles(['Auditor']),
        );
        $this->helper->addCharacterMain('Test User', $charId, [Role::USER], [], false); // without ESI token
        $this->loginUser($charId);

        [$token, $keySet] = Helper::generateToken(['scope1']);
        $state = $this->getStatePrefix($loginId) . self::$state;
        $_SESSION['auth_state'] = $state;
        $_SESSION['auth_redirect'] = 'Service/42';

        $this->client->setResponse(
            new Response(200, [], // for getAccessToken()
                '{"access_token": ' . json_encode($token) . ',
                "expires_in": 1200,
                "refresh_token": "gEy...fM0"}', ),
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"roles": ["Auditor"]}'), // getCharactersCharacterIdRoles
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/#login-custom?redirect=Service/42', $response->getHeader('Location')[0]);

        // the value is deleted after use
        $this->assertArrayNotHasKey('auth_redirect', $_SESSION);
    }

    /**
     * @throws \Exception
     */
    public function testCallback_DefaultAuthError()
    {
        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        /** @noinspection PhpArrayWriteIsNotUsedInspection */
        $_SESSION = ['auth_state' => $state, 'auth_result' => null];

        [$token, $keySet] = Helper::generateToken(['read-this']);

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . json_encode($token) . '}'), // for getAccessToken
            new Response(200, [], '{"keys": ' . json_encode($keySet) . '}'), // for JTW key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($this->client),
                LoggerInterface::class => $this->log,
            ],
            [['NEUCORE_EVE_SCOPES', 'read-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        // fails because Role "user" is missing in database

        $this->assertSame(
            ['success' => false, 'message' => 'Failed to authenticate user.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_DefaultSuccess()
    {
        $this->helper->getEm()->persist((new EveLogin())->setName(EveLogin::NAME_DEFAULT));
        $this->helper->addRoles(
            [Role::USER, Role::TRACKING, Role::WATCHLIST, Role::WATCHLIST_MANAGER, Role::GROUP_MANAGER],
        );

        [$token, $keySet] = Helper::generateToken(['read-this', 'and-this']);
        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        /** @noinspection PhpArrayWriteIsNotUsedInspection */
        $_SESSION = ['auth_state' => $state, 'auth_result' => null, CSRFToken::CSRF_SESSION_NAME => 'token'];
        $session = new SessionData();

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"name": "char name", "corporation_id": 102}'), // getCharactersCharacterId()
            new Response(200, [], '[]'), // postCharactersAffiliation())
            new Response(200, [], '{"name": "name corp", "ticker": "-TC-"}'), // getCorporationsCorporationId()
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
            [['NEUCORE_EVE_SCOPES', 'read-this   and-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(['success' => true, 'message' => 'Login successful.'], $session->get('auth_result'));
        $this->assertNull($session->get(CSRFToken::CSRF_SESSION_NAME));
        $this->assertSame('1', $response->getHeaderLine(AuthController::HEADER_LOGIN));
    }

    /**
     * @throws \Exception
     */
    public function testCallback_AddAltLoginError()
    {
        $this->helper->addCharacterMain('User1', 654);
        $this->loginUser(654);

        [$token, $keySet] = Helper::generateToken(['read-this']);
        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        self::$em->getEventManager()->addEventListener(Events::onFlush, self::$writeErrorListener);
        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($this->client),
                LoggerInterface::class => $this->log,
            ],
            [['NEUCORE_EVE_SCOPES', 'read-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        // Fails because flush() throws an exception.

        $this->assertSame(
            ['success' => false, 'message' => 'Failed to add character to account.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_AddAlt()
    {
        $this->helper->addRoles([Role::TRACKING, Role::WATCHLIST, Role::WATCHLIST_MANAGER, Role::GROUP_MANAGER]);

        $this->helper->addCharacterMain('User1', 654, [Role::USER], ['group1']);
        $this->loginUser(654);

        [$token, $keySet] = Helper::generateToken(['read-this']);
        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"name": "char name", "corporation_id": 102}'), // getCharactersCharacterId()
            new Response(200, [], '[]'), // postCharactersAffiliation())
            new Response(200, [], '{"name": "name corp", "ticker": "-TC-"}'), // getCorporationsCorporationId()
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
            [['NEUCORE_EVE_SCOPES', 'read-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(
            ['success' => true, 'message' => 'Character added to player account.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_NoAltLoginError()
    {
        $setting = (new SystemVariable(SystemVariable::DISABLE_ALT_LOGIN))->setValue('1');
        $this->helper->getObjectManager()->persist($setting);
        $this->helper->addRoles([Role::TRACKING, Role::WATCHLIST, Role::WATCHLIST_MANAGER, Role::GROUP_MANAGER]);

        $main = $this->helper->addCharacterMain('User1', 654, [Role::USER], ['group1']);
        $alt = $this->helper->addCharacterToPlayer('Alt1', 987, $main->getPlayer());

        [$token, $keySet] = Helper::generateToken(
            ['read-this'],
            'Alt1',
            (string) $alt->getCharacterOwnerHash(),
            987,
        );
        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"name": "char name", "corporation_id": 102}'), // getCharactersCharacterId()
            new Response(200, [], '[]'), // postCharactersAffiliation())
            new Response(200, [], '{"name": "name corp", "ticker": "-TC-"}'), // getCorporationsCorporationId()
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($this->client),
                LoggerInterface::class => $this->log,
            ],
            [['NEUCORE_EVE_SCOPES', 'read-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(
            ['success' => false, 'message' => 'Login failed. Please use your main character to login.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_AccountsMerged()
    {
        $this->helper->addRoles([Role::TRACKING, Role::WATCHLIST, Role::WATCHLIST_MANAGER, Role::GROUP_MANAGER]);

        $this->helper->addCharacterMain('User1', 654);
        $this->helper->addCharacterMain('User2', 123); // the ID used in Helper::generateToken
        $this->loginUser(654);

        // 123 is the character owner hash used in addCharacterMain()
        [$token, $keySet] = Helper::generateToken(['read-this'], 'Name', '123');

        $state = $this->getStatePrefix(EveLogin::NAME_DEFAULT) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
            new Response(200, [], '{"name": "char name", "corporation_id": 102}'), // getCharactersCharacterId()
            new Response(200, [], '[]'), // postCharactersAffiliation())
            new Response(200, [], '{"name": "name corp", "ticker": "-TC-"}'), // getCorporationsCorporationId()
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [
                HttpClientFactoryInterface::class => new HttpClientFactory($this->client),
                LoggerInterface::class => $this->log,
            ],
            [['NEUCORE_EVE_SCOPES', 'read-this']],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame([], $this->log->getMessages());
        $this->assertSame(
            ['success' => true, 'message' => 'Accounts successfully merged.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_MailLoginNotAuthorized()
    {
        $var1 = new SystemVariable(SystemVariable::MAIL_CHARACTER);
        $var2 = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $this->helper->getObjectManager()->persist($var1);
        $this->helper->getObjectManager()->persist($var2);
        $this->helper->getObjectManager()->flush();

        $this->helper->addCharacterMain('Test User', 123456, [Role::USER]);
        $this->loginUser(123456);

        [$token, $keySet] = Helper::generateToken([EveLogin::SCOPE_MAIL]);
        $state = $this->getStatePrefix(EveLogin::NAME_MAIL) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(
            ['success' => false, 'message' => 'Failed to store character.'],
            $_SESSION['auth_result'],
        );
    }

    /**
     * @throws \Exception
     */
    public function testCallback_MailLogin()
    {
        $var1 = new SystemVariable(SystemVariable::MAIL_CHARACTER);
        $var2 = new SystemVariable(SystemVariable::MAIL_TOKEN);
        $this->helper->getObjectManager()->persist($var1);
        $this->helper->getObjectManager()->persist($var2);
        $this->helper->getObjectManager()->flush();

        $this->helper->addCharacterMain('Test User', 123456, [Role::USER, Role::SETTINGS]);
        $this->loginUser(123456);

        [$token, $keySet] = Helper::generateToken([EveLogin::SCOPE_MAIL]);
        $state = $this->getStatePrefix(EveLogin::NAME_MAIL) . self::$state;
        $_SESSION['auth_state'] = $state;

        $this->client->setResponse(
            new Response(200, [], '{"access_token": ' . \json_encode($token) . '}'), // for getAccessToken()
            new Response(200, [], '{"keys": ' . \json_encode($keySet) . '}'), // for JWT key set
        );

        $response = $this->runApp(
            'GET',
            '/login-callback?state=' . $state . '&redirected=1',
            null,
            null,
            [HttpClientFactoryInterface::class => new HttpClientFactory($this->client)],
        );
        $this->assertSame(302, $response->getStatusCode());

        $this->assertSame(
            ['success' => true, 'message' => 'Mail character authenticated.'],
            $_SESSION['auth_result'],
        );
    }

    public function testResult()
    {
        $response = $this->runApp('GET', '/api/user/auth/result');
        $this->assertSame(200, $response->getStatusCode());

        $this->assertSame(
            ['success' => false, 'message' => 'No login attempt recorded.'],
            $this->parseJsonBody($response),
        );
    }

    public function testLogout403()
    {
        $response = $this->runApp('POST', '/api/user/auth/logout');
        $this->assertSame(403, $response->getStatusCode());
    }

    public function testLogout204()
    {
        $this->helper->addCharacterMain('Test User', 123456, [Role::USER]);
        $this->loginUser(123456);

        $response = $this->runApp('POST', '/api/user/auth/logout');
        $this->assertSame(204, $response->getStatusCode());
    }

    public function testCsrfToken200Unauthenticated()
    {
        $response = $this->runApp('GET', '/api/user/auth/csrf-token');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(39, strlen($this->parseJsonBody($response)));
    }

    public function testCsrfToken200Authenticated()
    {
        $this->helper->addCharacterMain('Test User', 123456, [Role::USER]);
        $this->loginUser(123456);

        $response1 = $this->runApp('GET', '/api/user/auth/csrf-token');
        $response2 = $this->runApp('GET', '/api/user/auth/csrf-token');
        $this->assertSame(200, $response1->getStatusCode());
        $this->assertSame(200, $response2->getStatusCode());
        $this->assertSame($this->parseJsonBody($response1), $this->parseJsonBody($response2));
        $this->assertSame(39, strlen($this->parseJsonBody($response1)));
    }

    /**
     * @return non-empty-string
     */
    private function getStatePrefix(string $eveLoginName): string
    {
        return $eveLoginName . '*';
    }
}
