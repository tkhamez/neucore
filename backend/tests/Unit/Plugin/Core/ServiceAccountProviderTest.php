<?php

declare(strict_types=1);

namespace Tests\Unit\Plugin\Core;

use Composer\Autoload\ClassLoader;
use Neucore\Application;
use Neucore\Data\PluginConfigurationDatabase;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Entity\Plugin;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Core\ServiceAccountProvider;
use Neucore\Plugin\Data\CoreServiceAccount;
use Neucore\Service\Config;
use Neucore\Service\PluginLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Parser;
use Tests\Helper;
use Tests\Logger;

class ServiceAccountProviderTest extends TestCase
{
    private const PSR_PREFIX = 'Tests\Unit\Plugin\Core\ServiceAccountProvider\plugin\src';

    private static ClassLoader $loader;

    private Helper $helper;

    private ServiceAccountProvider $provider;

    public static function setUpBeforeClass(): void
    {
        /** @noinspection PhpIncludeInspection */
        self::$loader = require Application::ROOT_DIR . '/vendor/autoload.php';
    }

    protected function setUp(): void
    {
        $this->helper = new Helper();
        $this->helper->emptyDb();
        $log = new Logger();

        $om = $this->helper->getObjectManager();
        $repoFactory = RepositoryFactory::getInstance($om, null);
        $config = new Config(['plugins_install_dir' => __DIR__ . '/ServiceAccountProvider']);
        $this->provider = new ServiceAccountProvider(
            $repoFactory,
            new PluginLoader(
                $log,
                $repoFactory,
                $config,
                new Parser(),
                Helper::getPluginFactory(null, null, null, $config),
            ),
        );
    }

    protected function tearDown(): void
    {
        $this->helper->emptyDb();
        self::$loader->setPsr4(self::PSR_PREFIX . '\\', []);
    }

    public function testGetServiceAccountsReturnsNullForUnknownPlayer()
    {
        $this->assertNull($this->provider->getServiceAccounts(99999));
    }

    public function testGetServiceAccountsWithoutPlugins()
    {
        $player = $this->createPlayer(123);

        $this->assertSame([], $this->provider->getServiceAccounts($player->getId()));
    }

    public function testGetServiceAccounts()
    {
        $player = $this->createPlayer(101);

        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin';
        $conf->active = true;
        $plugin = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);
        $this->helper->getEm()->persist($plugin);
        $this->helper->getEm()->flush();
        $pluginId = $plugin->getId();

        $result = $this->provider->getServiceAccounts($player->getId());
        $this->assertNotNull($result);
        $this->assertCount(1, $result);
        $this->assertInstanceOf(CoreServiceAccount::class, $result[0]);
        $this->assertSame($pluginId, $result[0]->serviceId);
        $this->assertSame('S1', $result[0]->serviceName);
        $this->assertSame($player->getId(), $result[0]->playerId);
        $this->assertSame(101, $result[0]->characterId);
        $this->assertNull($result[0]->username);
        $this->assertNull($result[0]->status);
        $this->assertNull($result[0]->name);
    }

    private function createPlayer(int $characterId): Player
    {
        $player = (new Player())->setName('P1');
        $char = (new Character())->setId($characterId)->setName('C1')->setPlayer($player);
        $player->addCharacter($char);

        $this->helper->getEm()->persist($player);
        $this->helper->getEm()->persist($char);
        $this->helper->getEm()->flush();

        return $player;
    }
}
