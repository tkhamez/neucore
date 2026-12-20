<?php

/** @noinspection DuplicatedCode */
/** @noinspection PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace Tests\Unit\Service;

use Doctrine\Persistence\ObjectManager;
use Neucore\Data\PluginConfigurationDatabase;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Entity\Plugin;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Data\PluginConfiguration;
use Neucore\Plugin\ServiceInterface;
use Neucore\Service\AccountGroup;
use Neucore\Service\Config;
use Neucore\Service\PluginLoader;
use Neucore\Service\PluginService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Parser;
use Tests\Helper;
use Tests\Logger;
use Tests\Unit\Service\PluginService\plugin1\src\TestService1;

class PluginServiceTest extends TestCase
{
    private Logger $log;

    private Helper $helper;

    private ObjectManager $om;

    private PluginService $pluginService;

    private ServiceInterface $testService1Impl;

    protected function setUp(): void
    {
        $this->log = new Logger();
        $this->helper = new Helper();
        $this->om = $this->helper->getObjectManager();
        $repoFactory = RepositoryFactory::getInstance($this->om, null);
        $accountGroup = new AccountGroup($repoFactory, $this->om);
        $config = new Config(['plugins_install_dir' => __DIR__ . '/PluginService']);
        $pluginLoader = new PluginLoader(
            $this->log,
            $repoFactory,
            $config,
            new Parser(),
            Helper::getPluginFactory(null, null, null, $config),
        );
        $this->pluginService = new PluginService(
            $this->log,
            $repoFactory,
            $accountGroup,
            $pluginLoader,
        );
        $this->testService1Impl = new TestService1(
            $this->log,
            new PluginConfiguration(1, '', true, [], ''),
            Helper::getPluginFactory(),
        );
        TestService1::$getAccountException = false;
        TestService1::$moved = null;
    }

    public function testGetPlugin_InvalidId()
    {
        $this->assertNull($this->pluginService->getPlugin(1));
    }

    public function testGetPlugin_InvalidYamlFile()
    {
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-parse-error';
        $service = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);
        $this->om->persist($service);
        $this->om->flush();

        $this->assertNull($this->pluginService->getPlugin(1));
    }

    public function testGetPlugin_IgnoreFileError()
    {
        $this->helper->emptyDb();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-parse-error';
        $service = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);
        $this->om->persist($service);
        $this->om->flush();

        $actual = $this->pluginService->getPlugin($service->getId(), true);

        $this->assertSame('S1', $actual->getName());
        $this->assertSame('plugin-parse-error', $actual->getConfigurationDatabase()?->directoryName);
        $this->assertNull($actual->getConfigurationFile());
    }

    public function testGetPlugin_WithoutConfigurations()
    {
        $service = (new Plugin())->setName('S1');
        $this->om->persist($service);
        $this->om->flush();

        $actual = $this->pluginService->getPlugin($service->getId());

        $this->assertNull($actual->getConfigurationFile());
        $this->assertNull($actual->getConfigurationDatabase());
    }

    public function testGetPlugin_Ok()
    {
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-name';
        $conf->textTop = 'top text';
        $service = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);
        $this->om->persist($service);
        $this->om->flush();
        $this->om->clear();

        $actual = $this->pluginService->getPlugin($service->getId());

        // from plugin.yml
        $this->assertSame('Test', $actual->getConfigurationFile()?->name);
        $this->assertSame([], $actual->getConfigurationFile()->types); // does not load implementation, so empty

        // from database
        $this->assertSame('top text', $actual->getConfigurationDatabase()?->textTop);
    }

    public function testGetPlugin_CacheIfNotIgnoreFileError()
    {
        $this->helper->emptyDb();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-name';
        $conf->textTop = 'top text';
        $service = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);
        $this->om->persist($service);
        $this->om->flush();
        $id = $service->getId();
        $this->om->clear();

        // The first call loads the plugin from the database and caches it.
        $first = $this->pluginService->getPlugin($id);
        $this->assertNotNull($first);
        $this->assertSame('S1', $first->getName());

        // Change the database entry directly so that a fresh lookup would return a different name.
        $this->updatePluginName($id, 'S1 changed');

        // The second call returns the cached plugin.
        $second = $this->pluginService->getPlugin($id);
        $this->assertSame($first, $second);
        $this->assertSame('S1', $second->getName());

        // With $ignoreFileError the plugin is not cached, so the change becomes visible.
        $service2 = (new Plugin())->setName('S2')->setConfigurationDatabase($conf);
        $this->om->persist($service2);
        $this->om->flush();
        $id2 = $service2->getId();
        $this->om->clear();

        $first2 = $this->pluginService->getPlugin($id2, true);
        $this->assertNotNull($first2);
        $this->assertSame('S2', $first2->getName());
        $this->om->clear();

        $this->updatePluginName($id2, 'S2 changed');

        $second2 = $this->pluginService->getPlugin($id2, true);
        $this->assertNotSame($first2, $second2);
        $this->assertSame('S2 changed', $second2->getName());
    }

    private function updatePluginName(int $id, string $name): void
    {
        // Use DQL instead of an entity to bypass the identity map, so that already loaded
        // (and possibly cached) instances are not affected.
        $this->helper->getEm()->createQueryBuilder()
            ->update(Plugin::class, 'p')
            ->set('p.name', ':name')
            ->where('p.id = :id')
            ->setParameter('name', $name)
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }

    public function testUpdatePlayerAccounts_Ok()
    {
        $this->helper->emptyDb();

        $conf1 = new PluginConfigurationDatabase();
        $conf1->directoryName = 'plugin1'; // with action
        $conf1->active = true;
        $service1 = (new Plugin())->setName('S1')->setConfigurationDatabase($conf1);

        $conf2 = new PluginConfigurationDatabase();
        $conf2->directoryName = 'plugin-acc2'; // no action
        $conf2->active = true;
        $service2 = (new Plugin())->setName('S2')->setConfigurationDatabase($conf2);

        $conf3 = (new PluginConfigurationDatabase());
        $conf3->directoryName = 'plugin-missing-class-with-action'; // with action
        $conf3->active = true;
        $service3 = (new Plugin())->setName('S3')->setConfigurationDatabase($conf3);

        $player1 = (new Player())->setName('P1');
        $player2 = (new Player())->setName('P2');
        $char1 = (new Character())->setId(101)->setName('C1')->setPlayer($player1);
        $char2 = (new Character())->setId(102)->setName('C2')->setPlayer($player1);
        $player1->addCharacter($char1);
        $player1->addCharacter($char2);

        $this->om->persist($service1);
        $this->om->persist($service2);
        $this->om->persist($service3);
        $this->om->persist($player1);
        $this->om->persist($player2);
        $this->om->persist($char1);
        $this->om->persist($char2);
        $this->om->flush();

        $result = $this->pluginService->updatePlayerAccounts($player1, $player2);

        $this->assertSame([['serviceName' => 'S1', 'characterId' => 101]], $result);
        $this->assertSame(['PluginService::updatePlayerAccounts: S1: Test error'], $this->log->getMessages());
        $this->assertSame($player2->getId() . ' -> ' . $player1->getId(), TestService1::$moved);
    }

    public function testUpdatePlayerAccounts_YamlException()
    {
        $this->helper->emptyDb();

        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-error-string';
        $conf->active = true;
        $service = (new Plugin())->setName('S1')->setConfigurationDatabase($conf);

        $player = (new Player())->setName('P1');

        $this->om->persist($service);
        $this->om->persist($player);
        $this->om->flush();

        $result = $this->pluginService->updatePlayerAccounts($player);

        $this->assertSame([], $result);
        $this->assertSame(
            ['Invalid file content in ' . __DIR__ . '/PluginService/plugin-error-string/plugin.yml'],
            $this->log->getMessages(),
        );
    }

    public function testUpdatePlayerAccounts_GetAccountException()
    {
        $this->helper->emptyDb();

        $conf1 = new PluginConfigurationDatabase();
        $conf1->directoryName = 'plugin1'; // with action
        $conf1->active = true;
        $service1 = (new Plugin())->setName('S1')->setConfigurationDatabase($conf1);

        $player2 = (new Player())->setName('P2');
        $char22 = (new Character())->setId(202)->setName('C22')->setPlayer($player2);
        $player2->addCharacter($char22);

        $this->om->persist($service1);
        $this->om->persist($player2);
        $this->om->persist($char22);
        $this->om->flush();

        $result = $this->pluginService->updatePlayerAccounts($player2);

        $this->assertSame([], $result);
        $this->assertTrue(TestService1::$getAccountException);
    }

    public function testUpdateServiceAccount()
    {
        $char = (new Character())->setMain(true);
        $player = new Player();
        $char->setPlayer($player);
        $player->addCharacter($char);

        $result0 = $this->pluginService->updateServiceAccount(null, $this->testService1Impl);
        $this->assertSame('No character provided.', $result0);

        $result1 = $this->pluginService->updateServiceAccount($char, $this->testService1Impl);
        $this->assertNull($result1);

        $char->setId(102);
        $result2 = $this->pluginService->updateServiceAccount($char, $this->testService1Impl);
        $this->assertSame('Test error', $result2);
    }
}
