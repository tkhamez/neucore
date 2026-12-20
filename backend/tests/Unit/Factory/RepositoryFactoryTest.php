<?php

declare(strict_types=1);

namespace Tests\Unit\Factory;

use Doctrine\Persistence\ObjectManager;
use Neucore\Entity\Alliance;
use Neucore\Entity\App;
use Neucore\Entity\AppRequests;
use Neucore\Entity\Character;
use Neucore\Entity\CharacterNameChange;
use Neucore\Entity\Corporation;
use Neucore\Entity\CorporationMember;
use Neucore\Entity\EsiLocation;
use Neucore\Entity\EsiToken;
use Neucore\Entity\EsiType;
use Neucore\Entity\EveLogin;
use Neucore\Entity\Group;
use Neucore\Entity\GroupApplication;
use Neucore\Entity\Player;
use Neucore\Entity\PlayerLogins;
use Neucore\Entity\RemovedCharacter;
use Neucore\Entity\Role;
use Neucore\Entity\Plugin;
use Neucore\Entity\SystemVariable;
use Neucore\Entity\Watchlist;
use Neucore\Factory\RepositoryFactory;
use PHPUnit\Framework\TestCase;
use Tests\Helper;

class RepositoryFactoryTest extends TestCase
{
    private ObjectManager $om;

    private RepositoryFactory $factory;

    protected function setUp(): void
    {
        $this->om = (new Helper())->getObjectManager();
        $this->factory = new RepositoryFactory($this->om, null);
    }

    public function testGetInstance()
    {
        $this->assertInstanceOf(RepositoryFactory::class, RepositoryFactory::getInstance($this->om, null));
    }

    public function testGetAllianceRepository()
    {
        $repo = $this->factory->getAllianceRepository();
        $this->assertSame(Alliance::class, $repo->getClassName());
    }

    public function testGetAppRepository()
    {
        $repo = $this->factory->getAppRepository();
        $this->assertSame(App::class, $repo->getClassName());
    }

    public function testGetAppRequestsRepository()
    {
        $repo = $this->factory->getAppRequestsRepository();
        $this->assertSame(AppRequests::class, $repo->getClassName());
    }

    public function testGetCharacterRepository()
    {
        $repo = $this->factory->getCharacterRepository();
        $this->assertSame(Character::class, $repo->getClassName());
    }

    public function testGetCharacterNameChangeRepository()
    {
        $repo = $this->factory->getCharacterNameChangeRepository();
        $this->assertSame(CharacterNameChange::class, $repo->getClassName());
    }

    public function testGetCorporationRepository()
    {
        $repo = $this->factory->getCorporationRepository();
        $this->assertSame(Corporation::class, $repo->getClassName());
    }

    public function testGetCorporationMemberRepository()
    {
        $repo = $this->factory->getCorporationMemberRepository();
        $this->assertSame(CorporationMember::class, $repo->getClassName());
    }

    public function testGetEsiLocationRepository()
    {
        $repo = $this->factory->getEsiLocationRepository();
        $this->assertSame(EsiLocation::class, $repo->getClassName());
    }

    public function testGetEsiTokenRepository()
    {
        $repo = $this->factory->getEsiTokenRepository();
        $this->assertSame(EsiToken::class, $repo->getClassName());
    }

    public function testGetEsiTypeRepository()
    {
        $repo = $this->factory->getEsiTypeRepository();
        $this->assertSame(EsiType::class, $repo->getClassName());
    }

    public function testGetEveLoginRepository()
    {
        $repo = $this->factory->getEveLoginRepository();
        $this->assertSame(EveLogin::class, $repo->getClassName());
    }

    public function testGetGroupRepository()
    {
        $repo = $this->factory->getGroupRepository();
        $this->assertSame(Group::class, $repo->getClassName());
    }

    public function testGetGroupApplicationRepository()
    {
        $repo = $this->factory->getGroupApplicationRepository();
        $this->assertSame(GroupApplication::class, $repo->getClassName());
    }

    public function testGetPlayerRepository()
    {
        $repo = $this->factory->getPlayerRepository();
        $this->assertSame(Player::class, $repo->getClassName());
    }

    public function testGetPlayerLoginsRepository()
    {
        $repo = $this->factory->getPlayerLoginsRepository();
        $this->assertSame(PlayerLogins::class, $repo->getClassName());
    }

    public function testGetRoleRepository()
    {
        $repo = $this->factory->getRoleRepository();
        $this->assertSame(Role::class, $repo->getClassName());
    }

    public function testGetPluginRepository()
    {
        $repo = $this->factory->getPluginRepository();
        $this->assertSame(Plugin::class, $repo->getClassName());
    }

    public function testGetSystemVariableRepository()
    {
        $repo = $this->factory->getSystemVariableRepository();
        $this->assertSame(SystemVariable::class, $repo->getClassName());
    }

    public function testGetRemovedCharacterRepository()
    {
        $repo = $this->factory->getRemovedCharacterRepository();
        $this->assertSame(RemovedCharacter::class, $repo->getClassName());
    }

    public function testGetWatchlistRepository()
    {
        $repo = $this->factory->getWatchlistRepository();
        $this->assertSame(Watchlist::class, $repo->getClassName());
    }
}
