<?php

declare(strict_types=1);

namespace Neucore;

use DI\Bridge\Slim\Bridge;
use DI\Container;
use DI\ContainerBuilder;
use DI\Definition\Source\SourceCache;
use Exception;
use Monolog\ErrorHandler;
use Neucore\Command\AssureMain;
use Neucore\Command\AutoAllowlist;
use Neucore\Command\CheckTokens;
use Neucore\Command\CleanHttpCache;
use Neucore\Command\ClearCache;
use Neucore\Command\DBVerifySSL;
use Neucore\Command\DoctrineFixturesLoad;
use Neucore\Command\EncryptTokens;
use Neucore\Command\GenerateEveApiFiles;
use Neucore\Command\MakeAdmin;
use Neucore\Command\Plugin;
use Neucore\Command\RevokeToken;
use Neucore\Command\SendInvalidTokenMail;
use Neucore\Command\SendMissingCharacterMail;
use Neucore\Command\UpdateCharacters;
use Neucore\Command\UpdateCorporations;
use Neucore\Command\UpdateMemberTracking;
use Neucore\Command\UpdatePlayerGroups;
use Neucore\Command\UpdateServiceAccounts;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\SessionHandlerFactory;
use Neucore\Log\Context;
use Neucore\Middleware\Psr15\AppRequestCount;
use Neucore\Middleware\Psr15\Cors;
use Neucore\Middleware\Psr15\BodyParams;
use Neucore\Middleware\Psr15\CSRFToken;
use Neucore\Middleware\Psr15\DnsRebindingProtection;
use Neucore\Middleware\Psr15\NoStore;
use Neucore\Middleware\Psr15\OAuthRedirect;
use Neucore\Middleware\Psr15\PluginRedirect;
use Neucore\Middleware\Psr15\RateLimitApp;
use Neucore\Middleware\Psr15\RateLimitIP;
use Neucore\Service\PluginService;
use Neucore\Service\SessionData;
use Neucore\Slim\SessionMiddleware;
use Neucore\Service\AppAuth;
use Neucore\Service\Config;
use Neucore\Service\UserAuth;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\App;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Dotenv\Exception\FormatException;
use Throwable;
use Tkhamez\Slim\RoleAuth\RoleMiddleware;
use Tkhamez\Slim\RoleAuth\SecureRouteMiddleware;

/**
 * App bootstrapping
 */
class Application
{
    /**
     * @var string
     */
    private const ENV_PROD = 'prod';

    /**
     * @var string
     */
    private const ENV_DEV = 'dev';

    /**
     * @var string
     */
    private const RUN_WEB = 'web';

    /**
     * @var string
     */
    private const RUN_CONSOLE = 'console';

    /**
     * Path to the application root directory.
     *
     * Does not have a trailing slash.
     *
     * @var string
     */
    public const ROOT_DIR = __DIR__ . '/..';

    /**
     * App setting from the config dir.
     */
    private ?Config $config = null;

    /**
     * The current environment.
     *
     * self::ENV_PROD or self::ENV_DEV
     */
    private string $env;

    /**
     * self::RUN_WEB or self::RUN_CONSOLE
     */
    private ?string $runEnv = null;

    private ?Container $container = null;

    /**
     * @var array<string, mixed>
     */
    private static array $loadedFiles = [];

    public static function loadFile(string $name): mixed
    {
        $allowed = [
            'security.php',
            'settings.php',
            'settings_dev.php',
            'settings_tests.php',
            'routes.php',
            'esi-paths-public.php',
            'esi-rate-limits.php',
        ];
        if (in_array($name, $allowed)) {
            if (!array_key_exists($name, self::$loadedFiles)) {
                self::$loadedFiles[$name] = require_once self::ROOT_DIR . "/config/$name";
            }
            return self::$loadedFiles[$name];
        }
        return null;
    }

    public function __construct()
    {
        // Set timezone - also used by Doctrine for dates/times in the database.
        date_default_timezone_set('UTC');

        // Allow the group to change files created by this application.
        umask(0002);
    }

    /**
     * Loads settings based on environment.
     *
     * Development or production environment is determined by
     * the environment variable NEUCORE_APP_ENV.
     *
     * Loads environment variables from a .env file if the environment variable
     * NEUCORE_APP_ENV does not exist.
     *
     * @param bool $unitTest Indicates if the app is running from a functional (integration) test.
     * @param bool $forceDevMode Only used in unit tests.
     * @throws RuntimeException
     * @return Config
     */
    public function loadSettings(bool $unitTest = false, bool $forceDevMode = false): Config
    {
        if ($this->config !== null) {
            return $this->config;
        }

        // Load environment variables from the file if it exists.
        if (file_exists(Application::ROOT_DIR . '/.env')) {
            $dotEnv = new Dotenv();
            try {
                $dotEnv->load(Application::ROOT_DIR . '/.env');
            } catch (FormatException $e) {
                $this->logException($e);
            }
        } elseif (empty($_ENV)) {
            // It's empty if it's not included in variables_order
            $_ENV = getenv();
        }

        $appEnv = $_ENV['NEUCORE_APP_ENV'] ?? null;
        if ($appEnv === false) {
            $appEnv = $_ENV['BRAVECORE_APP_ENV'] ?? null;
        }
        if ($appEnv === false) {
            throw new RuntimeException(
                'NEUCORE_APP_ENV environment variable is not defined. '
                . 'You need to define environment variables for configuration '
                . 'or load variables from a .env file (see .env.dist file).',
            );
        }

        if ($appEnv === self::ENV_PROD && !$forceDevMode) {
            $this->env = self::ENV_PROD;
        } else {
            $this->env = self::ENV_DEV;
        }

        $settings = self::loadFile('settings.php');

        if ($this->env === self::ENV_DEV) {
            $dev = self::loadFile('settings_dev.php');
            $settings = array_replace_recursive($settings, $dev);
        }

        if ($unitTest) {
            $test = self::loadFile('settings_tests.php');
            $settings = array_replace_recursive($settings, $test);
        }

        $this->config = new Config($settings);

        return $this->config;
    }

    /**
     * @throws Exception
     * @param array<string, mixed> $mocks
     */
    public function buildContainer(array $mocks = []): ContainerInterface
    {
        $this->loadSettings();
        $this->container = $this->createContainer($mocks);

        return $this->container;
    }

    public function runWebApp(?ServerRequestInterface $request = null): void
    {
        $this->runEnv = self::RUN_WEB;
        try {
            $this->getApp()->run($request);
        } catch (Throwable $e) {
            $this->logException($e);
            if (!headers_sent()) {
                header('HTTP/1.1 500 Internal Server Error');
            }
        }
    }

    /**
     * Creates the Slim app
     *
     * @param array<string, mixed> $mocks Replaces dependencies in the DI container
     * @throws Throwable
     */
    public function getApp(array $mocks = []): App
    {
        $this->buildContainer($mocks);
        $this->errorHandling();

        $app = Bridge::create($this->container);

        $this->addMiddleware($app);
        $this->registerRoutes($app);

        return $app;
    }

    public function runConsoleApp(): void
    {
        $this->runEnv = self::RUN_CONSOLE;
        try {
            $app = $this->getConsoleApp();
            $app->setCatchExceptions(false);
            $app->setAutoExit(false);
            $app->run();
        } catch (Throwable $e) {
            $this->logException($e);
        }
    }

    /**
     * Creates the Symfony console app.
     *
     * @param array<string, mixed> $mocks Replaces dependencies in the DI container
     * @throws Throwable
     * @return ConsoleApplication
     */
    public function getConsoleApp(array $mocks = []): ConsoleApplication
    {
        set_time_limit(0);

        $this->buildContainer($mocks);
        $this->errorHandling();

        $console = new ConsoleApplication();

        $this->addCommands($console);

        return $console;
    }

    public function shutdown(): void
    {
        restore_error_handler();
        restore_exception_handler();
    }

    /**
     * @param App $app
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    private function addMiddleware(App $app): void
    {
        $config = $this->getFromContainer(Config::class);

        // Add middleware, last added will be executed first.

        $app->add($this->getFromContainer(RateLimitApp::class));
        $app->add($this->getFromContainer(AppRequestCount::class));
        $app->add(new CSRFToken(
            $this->getFromContainer(ResponseFactoryInterface::class),
            $this->getFromContainer(SessionData::class),
            '/api/user',
        ));

        $app->add(new SecureRouteMiddleware(
            $this->getFromContainer(ResponseFactoryInterface::class),
            self::loadFile('security.php'),
        ));

        $app->add(new RoleMiddleware($this->getFromContainer(AppAuth::class), ['route_pattern' => ['/api/app']]));
        $app->add(new RoleMiddleware(
            $this->getFromContainer(UserAuth::class),
            ['route_pattern' => ['/api/user', PluginRedirect::PLUGIN_PREFIX]],
        ));

        $app->add(new SessionMiddleware(
            $this->getFromContainer(SessionData::class),
            $this->getFromContainer(SessionHandlerFactory::class),
            [
                SessionMiddleware::OPTION_NAME                   => 'neucore_session',
                SessionMiddleware::OPTION_SECURE                 => $config['session']['secure'],
                SessionMiddleware::OPTION_SAME_SITE              => $config['session']['same_site'],
                SessionMiddleware::OPTION_ROUTE_INCLUDE_PATTERN
                    => ['/api/user', '/login', PluginRedirect::PLUGIN_PREFIX],
                SessionMiddleware::OPTION_ROUTE_BLOCKING_PATTERN
                    => ['/api/user/auth', '/login', PluginRedirect::PLUGIN_PREFIX],
            ],
        ));

        // These must be executed before the session is started.
        $app->add(new OAuthRedirect($this->getFromContainer(ResponseFactoryInterface::class)));
        $app->add(new PluginRedirect(
            $this->getFromContainer(ResponseFactoryInterface::class),
            $this->getFromContainer(PluginService::class),
        ));

        $app->add($this->getFromContainer(DnsRebindingProtection::class));

        // Registered before the routing middleware, so it is executed after routing
        // and the matched route is available as request attribute.
        $app->add($this->getFromContainer(NoStore::class));

        // Add routing middleware after SecureRouteMiddleware, RoleMiddleware and NonBlockingSession,
        // so the `route` attribute is available from the ServerRequestInterface object
        $app->addRoutingMiddleware();

        $app->add($this->getFromContainer(BodyParams::class));

        // Add the IP-based rate limit before the database connection is used.
        $app->add($this->getFromContainer(RateLimitIP::class));

        $errorMiddleware = $app->addErrorMiddleware(false, true, true);
        $errorMiddleware->setDefaultErrorHandler(new Slim\ErrorHandler(
            $app->getCallableResolver(),
            $app->getResponseFactory(),
            $this->getFromContainer(LoggerInterface::class),
        ));

        // add CORS last, so it is executed first, especially before the error handler.
        if ($config['CORS']['allow_origin']) { // not false or an empty string
            $app->add(new Cors(
                $this->getFromContainer(ResponseFactoryInterface::class),
                explode(',', $config['CORS']['allow_origin']),
            ));
        }
    }

    /**
     * Builds the DI container.
     *
     * @param array<string, mixed> $mocks
     * @throws Exception
     */
    private function createContainer(array $mocks = []): Container
    {
        $containerBuilder = new ContainerBuilder();

        if ($this->env === self::ENV_PROD && $this->config !== null) {
            $containerBuilder->enableCompilation($this->config['di']['cache_dir']);
            if (SourceCache::isSupported()) {
                $containerBuilder->enableDefinitionCache();
            }
        }

        $containerBuilder->addDefinitions(\Neucore\Container::getDefinitions());

        $container = $containerBuilder->build();
        $container->set(Config::class, $this->config);

        foreach ($mocks as $class => $value) {
            $container->set($class, $value);
        }

        return $container;
    }

    /**
     * Setup error handling.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    private function errorHandling(): void
    {
        // PHP settings.
        $path = realpath($this->getFromContainer(Config::class)['monolog']['path']);
        if ($path !== false && is_writable($path)) {
            ini_set('error_log', $path . '/error.log');
        }
        ini_set('display_errors', '0');
        ini_set('log_errors', '0'); // All errors are logged with a custom error handler.
        if ($this->config) {
            error_reporting((int) $this->config['error_reporting']);
        }

        // Logs errors that are not handled by Slim and for CLI
        ErrorHandler::register($this->getFromContainer(LoggerInterface::class));
    }

    private function registerRoutes(App $app): void
    {
        $routes = self::loadFile('routes.php');

        foreach ($routes as $pattern => $configuration) {
            if (isset($configuration[0])) { // e. g. ['GET', 'method']
                $routeConfig = [$configuration[0] => $configuration[1]];
            } else { // e. g. ['GET' => 'method', 'POST' => 'method']
                $routeConfig = $configuration;
            }
            foreach ($routeConfig as $method => $callable) {
                if ($method === 'GET') {
                    $app->get($pattern, $callable);
                } elseif ($method === 'POST') {
                    $app->post($pattern, $callable);
                } elseif ($method === 'DELETE') {
                    $app->delete($pattern, $callable);
                } elseif ($method === 'PUT') {
                    $app->put($pattern, $callable);
                }
            }
        }
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws LogicException
     */
    private function addCommands(ConsoleApplication $console): void
    {
        $console->add($this->getFromContainer(Plugin::class));
        $console->add($this->getFromContainer(MakeAdmin::class));
        $console->add($this->getFromContainer(UpdateCharacters::class));
        $console->add($this->getFromContainer(UpdateCorporations::class));
        $console->add($this->getFromContainer(CheckTokens::class));
        $console->add($this->getFromContainer(UpdatePlayerGroups::class));
        $console->add($this->getFromContainer(SendInvalidTokenMail::class));
        $console->add($this->getFromContainer(SendMissingCharacterMail::class));
        $console->add($this->getFromContainer(UpdateMemberTracking::class));
        $console->add($this->getFromContainer(DoctrineFixturesLoad::class));
        $console->add($this->getFromContainer(DBVerifySSL::class));
        $console->add($this->getFromContainer(ClearCache::class));
        $console->add($this->getFromContainer(CleanHttpCache::class));
        $console->add($this->getFromContainer(RevokeToken::class));
        $console->add($this->getFromContainer(EncryptTokens::class));
        $console->add($this->getFromContainer(AutoAllowlist::class));
        $console->add($this->getFromContainer(AssureMain::class));
        $console->add($this->getFromContainer(UpdateServiceAccounts::class));
        $console->add($this->getFromContainer(GenerateEveApiFiles::class));
    }

    private function logException(Throwable $e): void
    {
        $log = null;
        if ($this->container instanceof ContainerInterface) {
            try {
                $log = $this->getFromContainer(LoggerInterface::class);
            } catch (ContainerExceptionInterface $e) {
                // do nothing
            }
        }
        if ($log) {
            $log->error($e->getMessage(), [Context::EXCEPTION => $e]);
        } else {
            error_log((string) $e);
        }

        if ($this->runEnv === self::RUN_CONSOLE) {
            echo 'Error: ', $e->getMessage(), PHP_EOL;
            exit(1);
        }
    }

    /**
     * @throws ContainerExceptionInterface
     */
    private function getFromContainer(string $className): mixed
    {
        return $this->container?->get($className);
    }
}
