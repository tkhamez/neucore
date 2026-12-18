<?php

declare(strict_types=1);

namespace Tests\Unit\Mcp\Tools;

use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Mcp\Exception\ToolCallException;
use Neucore\Entity\App;
use Neucore\Entity\Character;
use Neucore\Entity\Player;
use Neucore\Factory\RepositoryFactory;
use Neucore\Mcp\Tools\CharacterTools;
use Neucore\Repository\CharacterRepository;
use Neucore\Repository\PlayerRepository;
use Neucore\Service\AppAuth;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CharacterToolsTest extends TestCase
{
    private CharacterTools $tools;

    private RepositoryFactory&MockObject $repositoryFactory;

    protected function setUp(): void
    {
        $this->repositoryFactory = $this->createMock(RepositoryFactory::class);
        $app = $this->createMock(App::class);
        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(true);
        $appAuth->method('isCorporationAllowed')->willReturn(true);
        $appAuth->method('filterAllowedPlayers')->willReturnArgument(0);
        $appAuth->method('filterAllowedCharacters')->willReturnArgument(0);
        $appAuth->method('getCurrentApp')->willReturn($app);

        $this->tools = $this->createTools($appAuth);
    }

    #[Test]
    public function testGetPlayer_success(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('jsonSerialize')->willReturn([
            'id' => 1,
            'name' => 'Test Player',
            'status' => 'active',
            'roles' => [],
            'characters' => [],
            'groups' => [],
            'managerGroups' => [],
            'managerApps' => [],
        ]);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $result = $this->tools->getPlayer(1);

        self::assertSame('Test Player', $result['name']);
    }

    #[Test]
    public function testGetPlayer_notFound(): void
    {
        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Player not found');

        $this->tools->getPlayer(99999);
    }

    #[Test]
    public function testFindPlayers_success(): void
    {
        $player1 = $this->createMock(Player::class);
        $player2 = $this->createMock(Player::class);
        $player1->method('jsonSerialize')->with(true)->willReturn(['id' => 1, 'name' => 'Test Player']);
        $player2->method('jsonSerialize')->with(true)->willReturn(['id' => 2, 'name' => 'Another Player']);

        $repository = $this->createMock(PlayerRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([$player1, $player2]);

        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);

        $result = $this->tools->findPlayers('Test');

        self::assertCount(2, $result);
        self::assertSame('Test Player', $result[0]['name']);
        self::assertSame('Another Player', $result[1]['name']);
    }

    #[Test]
    public function testFindPlayers_emptyResult(): void
    {
        $repository = $this->createMock(PlayerRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([]);

        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);

        $result = $this->tools->findPlayers('Nonexistent');

        self::assertEmpty($result);
    }

    #[Test]
    public function testFindPlayers_tooShortName(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Name must be at least 3 characters long');

        $this->tools->findPlayers('A');
    }

    #[Test]
    public function testFindPlayers_escapesLikeWildcards(): void
    {
        $repository = $this->createMock(PlayerRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->expects(self::once())
            ->method('andWhere')
            ->with("p.name LIKE :name ESCAPE '\'")
            ->willReturnSelf();
        $qb->expects(self::once())
            ->method('setParameter')
            ->with('name', '%a\\%b\\_c\\\\d%')
            ->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([]);

        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);

        $this->tools->findPlayers('a%b_c\d');
    }

    #[Test]
    public function testFindCharacters_success(): void
    {
        $character1 = $this->createMock(Character::class);
        $character2 = $this->createMock(Character::class);
        $character1->method('jsonSerialize')
            ->with(true, true, false, false, true, false)
            ->willReturn([
                'id' => 12345,
                'name' => 'Test Character',
                'corporation' => ['id' => 101, 'name' => 'Test Corp'],
                'playerId' => 1,
                'main' => true,
            ]);
        $character2->method('jsonSerialize')
            ->with(true, true, false, false, true, false)
            ->willReturn([
                'id' => 67890,
                'name' => 'Another Character',
                'corporation' => null,
                'playerId' => 2,
                'main' => false,
            ]);

        $repository = $this->createMock(CharacterRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([$character1, $character2]);

        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);

        $result = $this->tools->findCharacters('Test');

        self::assertSame([
            [
                'id' => 12345,
                'name' => 'Test Character',
                'corporation' => ['id' => 101, 'name' => 'Test Corp'],
                'playerId' => 1,
                'main' => true,
            ],
            [
                'id' => 67890,
                'name' => 'Another Character',
                'corporation' => null,
                'playerId' => 2,
                'main' => false,
            ],
        ], $result);
    }

    #[Test]
    public function testFindCharacters_emptyResult(): void
    {
        $repository = $this->createMock(CharacterRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([]);

        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);

        $result = $this->tools->findCharacters('Nonexistent');

        self::assertEmpty($result);
    }

    #[Test]
    public function testFindCharacters_tooShortName(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Name must be at least 3 characters long');

        $this->tools->findCharacters('Ab');
    }

    #[Test]
    public function testFindCharacters_escapesLikeWildcards(): void
    {
        $repository = $this->createMock(CharacterRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);

        $qb->expects(self::once())
            ->method('andWhere')
            ->with("c.name LIKE :name ESCAPE '\'")
            ->willReturnSelf();
        $qb->expects(self::once())
            ->method('setParameter')
            ->with('name', '%a\\%b\\_c\\\\d%')
            ->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([]);

        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);

        $this->tools->findCharacters('a%b_c\d');
    }

    #[Test]
    public function testGetCharacter_success(): void
    {
        $character = $this->createMock(Character::class);
        $character->method('getPlayer')->willReturn($this->createPlayer(8));
        $character->method('jsonSerialize')
            ->with(true, true, false, false, true, false)
            ->willReturn([
                'id' => 12345,
                'name' => 'Test Character',
                'corporation' => null,
            ]);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $result = $this->tools->getCharacter(12345);

        self::assertSame('Test Character', $result['name']);
    }

    #[Test]
    public function testGetCharacter_notFound(): void
    {
        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository(null));

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Character not found');

        $this->tools->getCharacter(99999);
    }

    #[Test]
    public function testGetPlayer_forbidden(): void
    {
        $player = $this->createMock(Player::class);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($this->createPlayerRepository($player));

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(false);
        $tools = $this->createTools($appAuth);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Forbidden');

        $tools->getPlayer(1);
    }

    #[Test]
    public function testGetCharacter_forbidden(): void
    {
        $character = $this->createMock(Character::class);
        $character->method('getPlayer')->willReturn($this->createPlayer(7));

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($this->createCharacterRepository($character));

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('isPlayerAllowed')->willReturn(false);
        $tools = $this->createTools($appAuth);

        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Forbidden');

        $tools->getCharacter(12345);
    }

    #[Test]
    public function testFindPlayers_filtersDisallowed(): void
    {
        $player1 = $this->createMock(Player::class);
        $player2 = $this->createMock(Player::class);
        $player1->method('getId')->willReturn(1);
        $player2->method('getId')->willReturn(2);
        $player1->method('jsonSerialize')->with(true)->willReturn(['id' => 1, 'name' => 'Test Player']);

        $repository = $this->createMock(PlayerRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([$player1, $player2]);
        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('filterAllowedPlayers')->willReturn([$player1]);
        $tools = $this->createTools($appAuth);

        $result = $tools->findPlayers('Test');

        self::assertCount(1, $result);
        self::assertSame('Test Player', $result[0]['name']);
    }

    #[Test]
    public function testFindCharacters_filtersDisallowed(): void
    {
        $character1 = $this->createMock(Character::class);
        $character2 = $this->createMock(Character::class);
        $character1->method('getId')->willReturn(12345);
        $character2->method('getId')->willReturn(67890);
        $character1->method('jsonSerialize')
            ->with(true, true, false, false, true, false)
            ->willReturn(['id' => 12345, 'name' => 'Test Character']);

        $repository = $this->createMock(CharacterRepository::class);
        $query = $this->createMock(Query::class);
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);
        $query->method('getResult')->willReturn([$character1, $character2]);
        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('filterAllowedCharacters')->willReturn([$character1]);
        $tools = $this->createTools($appAuth);

        $result = $tools->findCharacters('Test');

        self::assertCount(1, $result);
        self::assertSame('Test Character', $result[0]['name']);
    }

    private function createTools(AppAuth $appAuth): CharacterTools
    {
        return new CharacterTools(
            $this->repositoryFactory,
            $appAuth,
        );
    }

    private function createPlayerRepository(?Player $player): PlayerRepository
    {
        $repository = $this->createMock(PlayerRepository::class);
        $repository->method('find')->willReturn($player);
        return $repository;
    }

    private function createCharacterRepository(?Character $character): CharacterRepository
    {
        $repository = $this->createMock(CharacterRepository::class);
        $repository->method('find')->willReturn($character);
        return $repository;
    }

    private function createPlayer(int $id): Player
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn($id);
        return $player;
    }
}
