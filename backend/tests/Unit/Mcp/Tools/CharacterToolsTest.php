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
use Neucore\Service\CursorPager;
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
        $appAuth->method('filterAllowedPlayerIds')->willReturnArgument(0);
        $appAuth->method('filterAllowedCharacterIds')->willReturnArgument(0);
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
        $player1 = $this->createPlayer(1, ['id' => 1, 'name' => 'Test Player']);
        $player2 = $this->createPlayer(2, ['id' => 2, 'name' => 'Another Player']);
        $this->mockPlayerSearch([$player1, $player2]);

        $result = $this->tools->findPlayers('Test');

        self::assertSame(['Test Player', 'Another Player'], array_column($result['items'], 'name'));
        self::assertNull($result['nextCursor']);
    }

    #[Test]
    public function testFindPlayers_emptyResult(): void
    {
        $this->mockPlayerSearch([]);

        $result = $this->tools->findPlayers('Nonexistent');

        self::assertSame([], $result['items']);
        self::assertNull($result['nextCursor']);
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
        $query->method('getResult')->willReturn([]);

        $conditions = [];
        $parameters = [];
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnCallback(
            function (string $condition) use (&$conditions, $qb): QueryBuilder {
                $conditions[] = $condition;
                return $qb;
            },
        );
        $qb->method('setParameter')->willReturnCallback(
            function (string $key, mixed $value) use (&$parameters, $qb): QueryBuilder {
                $parameters[$key] = $value;
                return $qb;
            },
        );
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);

        $this->tools->findPlayers('a%b_c\d');

        self::assertSame(["p.name LIKE :name ESCAPE '\'", 'p.id > :afterId'], $conditions);
        self::assertSame('%a\\%b\\_c\\\\d%', $parameters['name']);
        self::assertSame(0, $parameters['afterId']);
    }

    #[Test]
    public function testFindPlayers_limitReturnsNextCursor(): void
    {
        $player1 = $this->createPlayer(1, ['id' => 1, 'name' => 'Test Player']);
        $player2 = $this->createPlayer(2, ['id' => 2, 'name' => 'Another Player']);
        $this->mockPlayerSearch([$player1, $player2]);

        $result = $this->tools->findPlayers('Test', null, 1);

        self::assertCount(1, $result['items']);
        self::assertSame('Test Player', $result['items'][0]['name']);
        self::assertNotNull($result['nextCursor']);
    }

    #[Test]
    public function testFindPlayers_invalidCursor(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Invalid cursor');

        $this->tools->findPlayers('Test', 'not-a-cursor');
    }

    #[Test]
    public function testFindPlayers_filtersDisallowed(): void
    {
        $player1 = $this->createPlayer(1, ['id' => 1, 'name' => 'Test Player']);
        $player2 = $this->createPlayer(2, ['id' => 2, 'name' => 'Another Player']);
        $this->mockPlayerSearch([$player1, $player2]);

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('filterAllowedPlayerIds')->willReturn([1]);
        $tools = $this->createTools($appAuth);

        $result = $tools->findPlayers('Test');

        self::assertCount(1, $result['items']);
        self::assertSame('Test Player', $result['items'][0]['name']);
    }

    #[Test]
    public function testFindCharacters_success(): void
    {
        $character1 = $this->createCharacter(12345, [
            'id' => 12345,
            'name' => 'Test Character',
            'corporation' => ['id' => 101, 'name' => 'Test Corp'],
            'playerId' => 1,
            'main' => true,
        ]);
        $character2 = $this->createCharacter(67890, [
            'id' => 67890,
            'name' => 'Another Character',
            'corporation' => null,
            'playerId' => 2,
            'main' => false,
        ]);
        $this->mockCharacterSearch([$character1, $character2]);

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
        ], $result['items']);
        self::assertNull($result['nextCursor']);
    }

    #[Test]
    public function testFindCharacters_emptyResult(): void
    {
        $this->mockCharacterSearch([]);

        $result = $this->tools->findCharacters('Nonexistent');

        self::assertSame([], $result['items']);
        self::assertNull($result['nextCursor']);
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
        $query->method('getResult')->willReturn([]);

        $conditions = [];
        $parameters = [];
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnCallback(
            function (string $condition) use (&$conditions, $qb): QueryBuilder {
                $conditions[] = $condition;
                return $qb;
            },
        );
        $qb->method('setParameter')->willReturnCallback(
            function (string $key, mixed $value) use (&$parameters, $qb): QueryBuilder {
                $parameters[$key] = $value;
                return $qb;
            },
        );
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);

        $this->tools->findCharacters('a%b_c\d');

        self::assertSame(["c.name LIKE :name ESCAPE '\'", 'c.id > :afterId'], $conditions);
        self::assertSame('%a\\%b\\_c\\\\d%', $parameters['name']);
        self::assertSame(0, $parameters['afterId']);
    }

    #[Test]
    public function testFindCharacters_limitReturnsNextCursor(): void
    {
        $character1 = $this->createCharacter(12345, ['id' => 12345, 'name' => 'Test Character']);
        $character2 = $this->createCharacter(67890, ['id' => 67890, 'name' => 'Another Character']);
        $this->mockCharacterSearch([$character1, $character2]);

        $result = $this->tools->findCharacters('Test', null, 1);

        self::assertCount(1, $result['items']);
        self::assertSame('Test Character', $result['items'][0]['name']);
        self::assertNotNull($result['nextCursor']);
    }

    #[Test]
    public function testFindCharacters_invalidCursor(): void
    {
        self::expectException(ToolCallException::class);
        self::expectExceptionMessage('Invalid cursor');

        $this->tools->findCharacters('Test', 'not-a-cursor');
    }

    #[Test]
    public function testFindCharacters_filtersDisallowed(): void
    {
        $character1 = $this->createCharacter(12345, ['id' => 12345, 'name' => 'Test Character']);
        $character2 = $this->createCharacter(67890, ['id' => 67890, 'name' => 'Another Character']);
        $this->mockCharacterSearch([$character1, $character2]);

        $appAuth = $this->createMock(AppAuth::class);
        $appAuth->method('filterAllowedCharacterIds')->willReturn([12345]);
        $tools = $this->createTools($appAuth);

        $result = $tools->findCharacters('Test');

        self::assertCount(1, $result['items']);
        self::assertSame('Test Character', $result['items'][0]['name']);
    }

    #[Test]
    public function testGetCharacter_success(): void
    {
        $character = $this->createMock(Character::class);
        $character->method('getPlayer')->willReturn($this->createPlayer(8));
        $character->method('jsonSerialize')->willReturn([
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

    private function createTools(AppAuth $appAuth): CharacterTools
    {
        return new CharacterTools(
            $this->repositoryFactory,
            $appAuth,
            new CursorPager(),
        );
    }

    /**
     * @param list<Player> $players
     */
    private function mockPlayerSearch(array $players): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($players);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createMock(PlayerRepository::class);
        $repository->method('createQueryBuilder')->with('p')->willReturn($qb);

        $this->repositoryFactory
            ->method('getPlayerRepository')
            ->willReturn($repository);
    }

    /**
     * @param list<Character> $characters
     */
    private function mockCharacterSearch(array $characters): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($characters);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createMock(CharacterRepository::class);
        $repository->method('createQueryBuilder')->with('c')->willReturn($qb);

        $this->repositoryFactory
            ->method('getCharacterRepository')
            ->willReturn($repository);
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

    /**
     * @param array<string, mixed> $serialized
     */
    private function createPlayer(int $id, array $serialized = []): Player
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn($id);
        $player->method('jsonSerialize')->willReturn($serialized);
        return $player;
    }

    /**
     * @param array<string, mixed> $serialized
     */
    private function createCharacter(int $id, array $serialized = []): Character
    {
        $character = $this->createMock(Character::class);
        $character->method('getId')->willReturn($id);
        $character->method('jsonSerialize')->willReturn($serialized);
        return $character;
    }
}
