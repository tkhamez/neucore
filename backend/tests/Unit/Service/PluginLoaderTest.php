<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use Composer\Autoload\ClassLoader;
use Doctrine\Persistence\ObjectManager;
use Neucore\Application;
use Neucore\Data\PluginConfigurationDatabase;
use Neucore\Data\PluginConfigurationFile;
use Neucore\Data\ServiceAccount;
use Neucore\Entity\Character;
use Neucore\Entity\Group;
use Neucore\Entity\Player;
use Neucore\Entity\Plugin;
use Neucore\Factory\RepositoryFactory;
use Neucore\Plugin\Data\PluginConfiguration;
use Neucore\Plugin\Data\ServiceAccountData;
use Neucore\Plugin\Exception;
use Neucore\Plugin\GeneralInterface;
use Neucore\Plugin\ServiceInterface;
use Neucore\Service\Config;
use Neucore\Service\PluginLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Parser;
use Tests\Helper;
use Tests\Logger;
use Tests\Unit\Service\PluginLoader\plugin\src\TestService5;
use Tests\Unit\Service\PluginLoader\plugin11\src\TestService11;

class PluginLoaderTest extends TestCase
{
    private const PSR_PREFIX = 'Tests\Unit\Service\PluginLoader\plugin\src';

    private static ClassLoader $loader;

    private Logger $log;

    private Helper $helper;

    private ObjectManager $om;

    private PluginLoader $pluginLoader;

    private ServiceInterface $testService11Impl;

    public static function setUpBeforeClass(): void
    {
        /** @noinspection PhpIncludeInspection */
        self::$loader = require Application::ROOT_DIR . '/vendor/autoload.php';
    }

    protected function setUp(): void
    {
        $this->log = new Logger();
        $this->helper = new Helper();
        $this->om = $this->helper->getObjectManager();
        $repoFactory = RepositoryFactory::getInstance($this->om, null);
        $config = new Config(['plugins_install_dir' => __DIR__ . '/PluginLoader']);
        $this->pluginLoader = new PluginLoader(
            $this->log,
            $repoFactory,
            $config,
            new Parser(),
            Helper::getPluginFactory(null, null, null, $config),
        );
        $this->testService11Impl = new TestService11(
            $this->log,
            new PluginConfiguration(1, '', true, [], ''),
            Helper::getPluginFactory(),
        );
    }

    protected function tearDown(): void
    {
        self::$loader->setPsr4(self::PSR_PREFIX . '\\', []);
    }

    public function testGetConfigurationFromConfigFile_Errors()
    {
        $actual1 = $this->pluginLoader->getConfigurationFromConfigFile('does-not-exist');
        $this->assertNull($actual1);

        $actual2 = $this->pluginLoader->getConfigurationFromConfigFile('plugin-class-missing-impl');
        $this->assertNull($actual2);

        $actual3 = $this->pluginLoader->getConfigurationFromConfigFile('plugin-parse-error2');
        $this->assertNull($actual3);

        $actual4 = $this->pluginLoader->getConfigurationFromConfigFile('plugin-error-string2');
        $this->assertNull($actual4);

        $baseDir = __DIR__ . '/PluginLoader';
        $this->assertSame(
            [
                'Invalid plugin directory name: does-not-exist',
                "File does not exist $baseDir/plugin-class-missing-impl/plugin.yml",
                "Malformed inline YAML string at line 2.",
                "Invalid file content in $baseDir/plugin-error-string2/plugin.yml",
            ],
            $this->log->getMessages(),
        );
    }

    public function testGetConfigurationFromConfigFile_InvalidDirectoryName()
    {
        $this->assertNull($this->pluginLoader->getConfigurationFromConfigFile('../plugin-name5'));
        $this->assertSame(
            ['Invalid plugin directory name: ../plugin-name5'],
            $this->log->getMessages(),
        );
    }

    public function testGetConfigurationFromConfigFile()
    {
        $actual = $this->pluginLoader->getConfigurationFromConfigFile('plugin-name5');
        if (!$actual) {
            $this->fail();
        }

        $this->assertSame('Test', $actual->name);
        $this->assertSame([], $actual->types); // does not load implementation, so this is empty
        $this->assertSame('plugin-name5', $actual->directoryName);
        $this->assertSame(self::PSR_PREFIX . '\TestService5', $actual->phpClass);
        $this->assertSame(self::PSR_PREFIX, $actual->psr4Prefix);
        $this->assertSame('src', $actual->psr4Path);
        $this->assertSame(true, $actual->oneAccount);
        $this->assertSame(['username'], $actual->properties);
        $this->assertSame(true, $actual->showPassword);
        $this->assertSame(['update-account'], $actual->actions);
        $this->assertSame(['redirect'], $actual->redirectRequestNames);
        $this->assertSame(1, count($actual->URLs));
        $this->assertSame('/plugin/{plugin_id}/action', $actual->URLs[0]->url);
        $this->assertSame('Example', $actual->URLs[0]->title);
        $this->assertSame('_self', $actual->URLs[0]->target);
        $this->assertSame('text top', $actual->textTop);
        $this->assertSame('text account', $actual->textAccount);
        $this->assertSame('text register', $actual->textRegister);
        $this->assertSame('text pending', $actual->textPending);
        $this->assertSame('config data', $actual->configurationData);
    }

    public function testGetActivePlugins()
    {
        $pluginIds = $this->setupPlugins();

        $actual = $this->pluginLoader->getActivePlugins([$pluginIds[0], $pluginIds[1], $pluginIds[3], $pluginIds[4]]);

        $this->assertSame(3, count($actual));
        $this->assertSame($pluginIds[0], $actual[0]->getId());
        $this->assertSame($pluginIds[3], $actual[1]->getId());
        $this->assertSame($pluginIds[4], $actual[2]->getId());
        $this->assertNull($actual[0]->getServiceImplementation());
        $this->assertNull($actual[1]->getServiceImplementation());
        $this->assertNull($actual[2]->getServiceImplementation());
        $this->assertNull($actual[0]->getGeneralImplementation());
        $this->assertNull($actual[1]->getGeneralImplementation());
        $this->assertNull($actual[2]->getGeneralImplementation());
        $this->assertNull($actual[0]->getConfigurationFile());
        $this->assertNull($actual[1]->getConfigurationFile());
        $this->assertNull($actual[2]->getConfigurationFile());
    }

    public function testGetActivePluginsWithImplementation()
    {
        $pluginIds = $this->setupPlugins();

        $actual = $this->pluginLoader->getActivePluginsWithImplementation(
            [$pluginIds[0], $pluginIds[1], $pluginIds[3], $pluginIds[4]],
        );

        $this->assertSame(3, count($actual));
        $this->assertSame($pluginIds[0], $actual[0]->getId());
        $this->assertSame($pluginIds[3], $actual[1]->getId());
        $this->assertSame($pluginIds[4], $actual[2]->getId());
        $this->assertInstanceOf(ServiceInterface::class, $actual[0]->getServiceImplementation());
        $this->assertNull($actual[1]->getServiceImplementation());
        $this->assertInstanceOf(ServiceInterface::class, $actual[2]->getServiceImplementation());
        $this->assertNull($actual[0]->getGeneralImplementation());
        $this->assertInstanceOf(GeneralInterface::class, $actual[1]->getGeneralImplementation());
        $this->assertInstanceOf(GeneralInterface::class, $actual[2]->getGeneralImplementation());

        $this->assertSame([PluginConfigurationFile::TYPE_SERVICE], $actual[0]->getConfigurationFile()?->types);
        $this->assertSame([PluginConfigurationFile::TYPE_GENERAL], $actual[1]->getConfigurationFile()?->types);
        $this->assertSame(
            [PluginConfigurationFile::TYPE_GENERAL, PluginConfigurationFile::TYPE_SERVICE],
            $actual[2]->getConfigurationFile()?->types,
        );
    }

    public function testGetPluginImplementation_InvalidConfiguration()
    {
        $service = new Plugin();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-parse-error2';
        $service->setConfigurationDatabase($conf);

        $this->assertNull($this->pluginLoader->getPluginImplementation($service));
    }

    public function testGetPluginImplementation_MissingConfiguration()
    {
        $service = new Plugin();
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-name5';
        $service->setConfigurationFile($conf);

        $this->assertNull($this->pluginLoader->getPluginImplementation($service));
    }

    public function testGetPluginImplementation_MissingPhpClass()
    {
        $service = new Plugin();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-missing-class-with-action2';
        $service->setConfigurationDatabase($conf);

        $this->assertNull($this->pluginLoader->getPluginImplementation($service));
    }

    public function testGetPluginImplementation()
    {
        // add same prefix to test, so that the new path is added, not replaced
        self::$loader->setPsr4(self::PSR_PREFIX . '\\', ['/some/path']);

        $service = new Plugin();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-name5';
        $conf->active = true;
        $conf->requiredGroups = [1, 2];
        $conf->configurationData = 'other: data';
        $service->setConfigurationDatabase($conf);

        $implementation = $this->pluginLoader->getPluginImplementation($service);
        if (!$implementation instanceof TestService5) {
            $this->fail();
        }

        $this->assertSame([PluginConfigurationFile::TYPE_SERVICE], $service->getConfigurationFile()?->types);

        $this->assertNotInstanceOf(GeneralInterface::class, $implementation);
        $this->assertInstanceOf(ServiceInterface::class, $implementation);

        $configuration = $implementation->getPluginConfiguration();
        $this->assertSame(0, $configuration->id);
        $this->assertTrue($configuration->active);
        $this->assertSame([1, 2], $configuration->requiredGroups);
        $this->assertSame('other: data', $configuration->configurationData);

        $this->assertSame(
            ['/some/path', __DIR__ . '/PluginLoader/plugin-name5/src'],
            self::$loader->getPrefixesPsr4()[self::PSR_PREFIX . '\\'],
        );
    }

    public function testLoadPluginImplementation_PhpClassMissingImplementation()
    {
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-class-missing-impl';
        $conf->phpClass = 'Tests\Unit\Service\PluginLoader\plugin\src\Invalid';
        $conf->psr4Prefix = 'Tests\Unit\Service\PluginLoader\plugin\src';
        $conf->psr4Path = 'src';

        $this->assertNull($this->pluginLoader->loadPluginImplementation($conf));
    }

    public function testLoadPluginImplementation_ClassDoesNotImplement()
    {
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-class-missing-impl';
        $conf->phpClass = 'Tests\Unit\Service\PluginLoader\plugin\src\ServiceInvalid';
        $conf->psr4Prefix = 'Tests\Unit\Service\PluginLoader\plugin\src';
        $conf->psr4Path = 'src';

        $this->assertNull($this->pluginLoader->loadPluginImplementation($conf));
    }

    public function testLoadPluginImplementation_Service()
    {
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-name5';
        $conf->phpClass = 'Tests\Unit\Service\PluginLoader\plugin\src\TestService5';
        $conf->psr4Prefix = 'Tests\Unit\Service\PluginLoader\plugin\src';
        $conf->psr4Path = 'src';

        $this->assertSame(
            'Tests\Unit\Service\PluginLoader\plugin\src\TestService5',
            $this->pluginLoader->loadPluginImplementation($conf),
        );
        $this->assertSame([PluginConfigurationFile::TYPE_SERVICE], $conf->types);
    }

    public function testLoadPluginImplementation_GeneralPlugin()
    {
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-general';
        $conf->phpClass = 'Tests\Unit\Service\PluginLoader\plugin\src\TestPlugin';
        $conf->psr4Prefix = 'Tests\Unit\Service\PluginLoader\plugin\src';
        $conf->psr4Path = 'src';

        $this->assertSame(
            'Tests\Unit\Service\PluginLoader\plugin\src\TestPlugin',
            $this->pluginLoader->loadPluginImplementation($conf),
        );
        $this->assertSame([PluginConfigurationFile::TYPE_GENERAL], $conf->types);
    }

    public function testLoadPluginImplementation_ImplementsBoth()
    {
        $conf = new PluginConfigurationFile();
        $conf->directoryName = 'plugin-both';
        $conf->phpClass = 'Tests\Unit\Service\PluginLoader\plugin\src\TestBoth';
        $conf->psr4Prefix = 'Tests\Unit\Service\PluginLoader\plugin\src';
        $conf->psr4Path = 'src';

        $this->assertSame(
            'Tests\Unit\Service\PluginLoader\plugin\src\TestBoth',
            $this->pluginLoader->loadPluginImplementation($conf),
        );
        $this->assertSame(
            [PluginConfigurationFile::TYPE_GENERAL, PluginConfigurationFile::TYPE_SERVICE],
            $conf->types,
        );
    }

    /**
     * @throws Exception
     */
    public function testGetAccounts_NoCharacters()
    {
        $this->assertSame(
            [],
            $this->pluginLoader->getAccounts($this->testService11Impl, []),
        );
    }

    /**
     * @throws Exception
     */
    public function testGetAccounts()
    {
        $player = (new Player())->addGroup(new Group());
        $actual = $this->pluginLoader->getAccounts(
            $this->testService11Impl,
            [(new Character())->setId(123)->setPlayer($player)],
        );

        $this->assertSame(1, count($actual));
        $this->assertInstanceOf(ServiceAccountData::class, $actual[0]);
        $this->assertSame(123, $actual[0]->getCharacterId());

        $this->assertSame(
            [
                'ServiceInterface::getAccounts must return an array of AccountData objects.',
                'PluginLoader::getAccounts: Character ID does not match.',
            ],
            $this->log->getMessages(),
        );
    }

    /**
     * @throws Exception
     */
    public function testGetAccounts_DeactivatedGroups()
    {
        $this->helper->emptyDb();
        $character = $this->helper->setupDeactivateAccount();

        $player = (new Player())->addGroup(new Group())->addCharacter($character);
        $actual = $this->pluginLoader->getAccounts(
            $this->testService11Impl,
            [(new Character())->setId(123)->setPlayer($player)],
        );

        $this->assertSame(1, count($actual));
    }

    public function testGetAccounts_Exception()
    {
        $this->expectException(Exception::class);
        $this->pluginLoader->getAccounts(
            $this->testService11Impl,
            [(new Character())->setId(202)->setPlayer(new Player())],
        );
    }

    public function testGetActiveServiceAccounts()
    {
        $this->helper->emptyDb();

        $conf1 = new PluginConfigurationDatabase();
        $conf1->directoryName = 'plugin11';
        $conf1->active = true;
        $service1 = (new Plugin())->setName('S1')->setConfigurationDatabase($conf1);

        $conf2 = new PluginConfigurationDatabase();
        $conf2->directoryName = 'plugin11';
        $conf2->active = false;
        $service2 = (new Plugin())->setName('S2')->setConfigurationDatabase($conf2);

        $player = (new Player())->setName('P1');
        $char = (new Character())->setId(101)->setName('C1')->setPlayer($player);
        $player->addCharacter($char);

        $this->om->persist($service1);
        $this->om->persist($service2);
        $this->om->persist($player);
        $this->om->persist($char);
        $this->om->flush();

        $result = $this->pluginLoader->getActiveServiceAccounts($player, true);

        $this->assertCount(1, $result);
        $this->assertInstanceOf(ServiceAccount::class, $result[0]);
        $json = $result[0]->jsonSerialize();
        $this->assertSame('S1', $json['serviceName']);
        $this->assertSame(101, $json['characterId']);
    }

    public function testGetActiveServiceAccounts_NoActivePlugins()
    {
        $this->helper->emptyDb();

        $player = (new Player())->setName('P1');
        $char = (new Character())->setId(123)->setName('C1')->setPlayer($player);
        $player->addCharacter($char);

        $result = $this->pluginLoader->getActiveServiceAccounts($player, true);

        $this->assertSame([], $result);
    }

    public function testAddConfigurationFromFile(): void
    {
        $service = new Plugin();
        $conf = new PluginConfigurationDatabase();
        $conf->directoryName = 'plugin-name5';
        $conf->active = true;
        $conf->requiredGroups = [1, 2];
        $conf->configurationData = 'other: data';
        $service->setConfigurationDatabase($conf);

        $this->pluginLoader->addConfigurationFromFile($service);

        $this->assertSame(
            'text top',
            $service->getConfigurationFile()?->textTop,
        );
    }

    /**
     * @return int[]
     */
    private function setupPlugins(): array
    {
        $conf1 = new PluginConfigurationDatabase();
        $conf1->directoryName = 'plugin-name5';
        $conf1->active = true;
        $service1 = (new Plugin())->setName('S1')->setConfigurationDatabase($conf1);

        $conf2 = new PluginConfigurationDatabase();
        $conf2->directoryName = 'plugin-name5';
        $conf2->active = false;
        $service2 = (new Plugin())->setName('S2')->setConfigurationDatabase($conf2);

        $conf3 = new PluginConfigurationDatabase();
        $conf3->directoryName = 'plugin-name5';
        $conf3->active = true;
        $service3 = (new Plugin())->setName('S3')->setConfigurationDatabase($conf3);

        $conf4 = new PluginConfigurationDatabase();
        $conf4->directoryName = 'plugin-general';
        $conf4->active = true;
        $service4 = (new Plugin())->setName('S4')->setConfigurationDatabase($conf4);

        $conf5 = new PluginConfigurationDatabase();
        $conf5->directoryName = 'plugin-both';
        $conf5->active = true;
        $service5 = (new Plugin())->setName('S5')->setConfigurationDatabase($conf5);

        $this->om->persist($service1);
        $this->om->persist($service2);
        $this->om->persist($service3);
        $this->om->persist($service4);
        $this->om->persist($service5);
        $this->om->flush();
        $this->om->clear();

        return [
            $service1->getId(),
            $service2->getId(),
            $service3->getId(),
            $service4->getId(),
            $service5->getId(),
        ];
    }
}
