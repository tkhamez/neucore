<?php

declare(strict_types=1);

namespace Neucore;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ObjectManager;
use Eve\Sso\AuthenticationProvider;
use Monolog\Formatter\HtmlFormatter;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Formatter\LogglyFormatter;
use Monolog\Formatter\LogstashFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Neucore\Exception\RuntimeException;
use Neucore\Factory\HttpClientFactory;
use Neucore\Factory\HttpClientFactoryInterface;
use Neucore\Factory\RepositoryFactory;
use Neucore\Log\FluentdFormatter;
use Neucore\Log\GelfMessageFormatter;
use Neucore\Plugin\Core\Factory;
use Neucore\Service\Config;
use Neucore\Service\PluginLoader;
use Neucore\Storage\Implementation\ApcuStorage;
use Neucore\Storage\Implementation\DatabaseStorage;
use Neucore\Storage\Implementation\MemcachedStorage;
use Neucore\Storage\Interface\ApiRateLimitStorage;
use Neucore\Storage\Interface\EsiHeaderStorage;
use Pdo\Mysql;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * Note: Everything here must be public and `self::` cannot be used. PHP-DI extracts the closures
 * from getDefinitions() into the compiled container class for production, so private members of
 * this class are not accessible from the compiled code.
 */
class Container
{
    public const STORAGE_DATABASE = 'database';
    public const STORAGE_APC = 'apc';
    public const STORAGE_MEMCACHED = 'memcached';

    /**
     * @return array<string, callable>
     */
    public static function getDefinitions(): array
    {
        return [
            // Doctrine
            EntityManagerInterface::class => function (
                ?ContainerInterface $c = null, // this is also used in unit tests where the container does not exist
                ?Config $config = null,
            ) {
                if ($c) {
                    $conf = $c->get(Config::class)['doctrine'];
                } else {
                    $conf = $config['doctrine'] ?? []; // it should always be set
                }
                $options = $conf['driver_options'];
                $caFile = (string) $options['mysql_ssl_ca'];
                $verify = (bool) $options['mysql_verify_server_cert'];
                if ($caFile !== '' && (!$verify || is_file($caFile))) {
                    $conf['connection']['driverOptions'] = [
                        // @phpstan-ignore class.notFound (provided via symfony/polyfill-php84)
                        Mysql::ATTR_SSL_CA => $caFile,
                        // @phpstan-ignore class.notFound (provided via symfony/polyfill-php84)
                        Mysql::ATTR_SSL_VERIFY_SERVER_CERT => $verify,
                    ];
                }
                $metaConfig = ORMSetup::createAttributeMetadataConfiguration(
                    $conf['meta']['entity_paths'],
                    $conf['meta']['dev_mode'],
                    $conf['meta']['proxy_dir'],
                );
                #$metaConfig->setMiddlewares([new \Doctrine\DBAL\Logging\Middleware($c->get(LoggerInterface::class))]);
                $dsnParser = new DsnParser([
                    'mysql' => 'pdo_mysql',
                    'sqlite' => 'pdo_sqlite',
                ]);
                $connection = DriverManager::getConnection(
                    $dsnParser->parse($conf['connection']['url']),
                    $metaConfig,
                );
                return new EntityManager($connection, $metaConfig);
            },
            ObjectManager::class => function (ContainerInterface $c) {
                return $c->get(EntityManagerInterface::class);
            },
            Connection::class => function (ContainerInterface $c) {
                return $c->get(EntityManagerInterface::class)->getConnection();
            },

            // Plugins: The Factory creates the PluginLoader and passes itself to it.
            PluginLoader::class => function (ContainerInterface $c) {
                $factory = $c->get(Factory::class); /** @var Factory $factory */
                return $factory->getPluginLoader();
            },

            // EVE OAuth
            AuthenticationProvider::class => function (ContainerInterface $c) {
                /* @var HttpClientFactoryInterface $factory */
                $factory = $c->get(HttpClientFactoryInterface::class);
                $conf = $c->get(Config::class)['eve'];
                $provider = new AuthenticationProvider(
                    [
                        'clientId'     => $conf['client_id'],
                        'clientSecret' => $conf['secret_key'],
                        'redirectUri'  => $conf['callback_url'],

                        // These are only set for tests
                        'urlMetadata'    => $conf['oauth_urls']['metadata'] ?? null,
                        'urlAuthorize'   => $conf['oauth_urls']['authorize'] ?? null,
                        'urlAccessToken' => $conf['oauth_urls']['token'] ?? null,
                        'urlKeySet'      => $conf['oauth_urls']['jwks'] ?? null,
                        'urlRevoke'      => $conf['oauth_urls']['revoke'] ?? null,
                        'issuer'         => $conf['oauth_urls']['issuer'] ?? null,
                    ],
                    httpClient: $factory->getGuzzleClient('sso'),
                    logger: $c->get(LoggerInterface::class),
                );
                if (!$conf['oauth_verify_signature']) {
                    $provider->setSignatureVerification(false);
                }
                return $provider;
            },

            // Monolog
            LoggerInterface::class => function (ContainerInterface $c) {
                $config = $c->get(Config::class)['monolog'];
                $path = $config['path'];
                $rotation = $config['rotation'];
                if (!str_contains($path, 'php://')) {
                    if (!is_writable($path)) {
                        throw new RuntimeException("The log directory '$path' must be writable by the web server.");
                    }
                    $date = date('o\wW'); // weekly rotation
                    if ($rotation === 'daily') {
                        $date = date('Ymd');
                    } elseif ($rotation === 'monthly') {
                        $date = date('Ym');
                    }
                    $path .= '/app-' . (PHP_SAPI === 'cli' ? 'cli-' : '') . $date . '.log';
                }
                $format = $config['format'];
                if ($format === 'fluentd') {
                    $formatter = new FluentdFormatter();
                } elseif ($format === 'gelf') {
                    $formatter = new GelfMessageFormatter();
                } elseif ($format === 'html') {
                    $formatter = new HtmlFormatter();
                } elseif ($format === 'json') {
                    $formatter = new JsonFormatter();
                    $formatter->includeStacktraces();
                } elseif ($format === 'loggly') {
                    $formatter = new LogglyFormatter(JsonFormatter::BATCH_MODE_JSON, true);
                    $formatter->includeStacktraces();
                } elseif ($format === 'logstash') {
                    $formatter = new LogstashFormatter('Neucore');
                } else { // multiline or line
                    $formatter = new LineFormatter();
                    $formatter->ignoreEmptyContextAndExtra();
                    if ($format === 'multiline') {
                        $formatter->includeStacktraces();
                    }
                }
                $handler = (new StreamHandler($path, Level::Debug))->setFormatter($formatter);
                return (new Logger('app'))->pushHandler($handler);
            },

            // Guzzle
            HttpClientFactoryInterface::class => function (ContainerInterface $c) {
                return $c->get(HttpClientFactory::class);
            },

            // Response
            ResponseInterface::class => function (ContainerInterface $c) {
                return $c->get(ResponseFactoryInterface::class)->createResponse();
            },
            ResponseFactoryInterface::class => function () {
                return new ResponseFactory();
            },

            // Storages
            ApiRateLimitStorage::class => function (ContainerInterface $c) {
                $storageName = $c->get(Config::class)['rate_limit']['storage'];
                // Note: This is not used for the CLI.
                $storage = Container::getStorage($c, $storageName, true);
                if ($storage instanceof ApiRateLimitStorage) {
                    return $storage;
                }
                throw new RuntimeException("Api RateLimit Storage: Invalid storage type $storageName.");
            },
            EsiHeaderStorage::class => function (ContainerInterface $c) {
                $storageName = $c->get(Config::class)['eve']['esi_header_storage'];
                $storage = Container::getStorage($c, $storageName);
                if ($storage instanceof EsiHeaderStorage) {
                    return $storage;
                }
                throw new RuntimeException("Esi Header Storage: Invalid storage type $storageName.");
            },
        ];
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public static function getStorage(
        ContainerInterface $c,
        string $storageName,
        bool $apcFallback = false,
    ): EsiHeaderStorage|ApiRateLimitStorage|null {
        if ($storageName === Container::STORAGE_DATABASE) {
            return new DatabaseStorage(
                $c->get(RepositoryFactory::class),
                $c->get(Service\ObjectManager::class),
            );
        } elseif ($storageName === Container::STORAGE_APC) {
            if (
                !function_exists('apcu_store')
                || (php_sapi_name() === 'cli' && ini_get('apc.enable_cli') !== '1')
                || (php_sapi_name() !== 'cli' && ini_get('apc.enabled') !== '1')
            ) {
                if ($apcFallback) {
                    return new DatabaseStorage(
                        $c->get(RepositoryFactory::class),
                        $c->get(Service\ObjectManager::class),
                    );
                }
                throw new RuntimeException('APC not available or enabled.');
            }
            return new ApcuStorage();
        } elseif ($storageName === Container::STORAGE_MEMCACHED) {
            if (!extension_loaded('memcached')) {
                throw new RuntimeException('The Memcached extension is not available.');
            }
            $config = $c->get(Config::class)['memcached'];
            [$host, $port] = explode(':', $config['server']);
            $memcached = new \Memcached();
            $memcached->setOption(\Memcached::OPT_CONNECT_TIMEOUT, (int) $config['connect_timeout']);
            $memcached->setOption(\Memcached::OPT_POLL_TIMEOUT, (int) $config['poll_timeout']);
            if (!$memcached->addServer($host, (int) $port)) {
                throw new RuntimeException('Failed to add Memcached server.');
            }
            return new MemcachedStorage($memcached, $c->get(LoggerInterface::class));
        }
        return null;
    }
}
