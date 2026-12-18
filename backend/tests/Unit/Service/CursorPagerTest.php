<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use Neucore\Service\CursorPager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CursorPagerTest extends TestCase
{
    private CursorPager $pager;

    protected function setUp(): void
    {
        $this->pager = new CursorPager();
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_pageIsFullAndHasNextPage(): void
    {
        $records = [1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd', 5 => 'e'];
        $fetchBatch = $this->createFetchBatch($records);
        $filter = $this->createFilter([1, 2, 3, 4, 5]);

        $result = $this->pager->paginate(null, 3, $fetchBatch, $filter);

        self::assertSame(['a', 'b', 'c'], $result['items']);
        self::assertNotNull($result['nextCursor']);

        $result = $this->pager->paginate($result['nextCursor'], 3, $fetchBatch, $filter);

        self::assertSame(['d', 'e'], $result['items']);
        self::assertNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_filterRemovesRecords(): void
    {
        $records = [1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd', 5 => 'e'];

        $result = $this->pager->paginate(
            null,
            3,
            $this->createFetchBatch($records),
            $this->createFilter([2, 4]),
        );

        self::assertSame(['b', 'd'], $result['items']);
        self::assertNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_emptyResult(): void
    {
        $result = $this->pager->paginate(
            null,
            3,
            $this->createFetchBatch([]),
            $this->createFilter([1, 2, 3]),
        );

        self::assertSame([], $result['items']);
        self::assertNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_traversesAllPages(): void
    {
        $records = [];
        for ($id = 1; $id <= 250; $id++) {
            $records[$id] = 'record-' . $id;
        }
        $allowedIds = [];
        for ($id = 10; $id <= 250; $id += 10) {
            $allowedIds[] = $id;
        }

        $fetchBatch = $this->createFetchBatch($records);
        $filter = $this->createFilter($allowedIds);

        $collected = [];
        $cursor = null;
        $pageCount = 0;
        do {
            $result = $this->pager->paginate($cursor, 5, $fetchBatch, $filter);
            self::assertLessThanOrEqual(5, count($result['items']));
            $collected = array_merge($collected, $result['items']);
            $cursor = $result['nextCursor'];
            $pageCount++;
        } while ($cursor !== null);

        $expected = array_map(fn(int $id): string => 'record-' . $id, $allowedIds);
        self::assertSame($expected, $collected);
        self::assertSame(5, $pageCount);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_accumulatesBatchesUntilRecordsAreExhausted(): void
    {
        $records = [];
        for ($id = 1; $id <= 250; $id++) {
            $records[$id] = 'record-' . $id;
        }

        $calls = 0;
        $fetchBatch = function (int $afterId, int $batchSize) use ($records, &$calls): array {
            $calls++;
            $batch = [];
            foreach ($records as $id => $item) {
                if ($id > $afterId) {
                    $batch[$id] = $item;
                    if (count($batch) >= $batchSize) {
                        break;
                    }
                }
            }

            return $batch;
        };
        $filter = fn(array $keyed): array => array_intersect_key($keyed, [250 => true]);

        $result = $this->pager->paginate(null, 5, $fetchBatch, $filter);

        self::assertSame(['record-250'], $result['items']);
        self::assertNull($result['nextCursor']);
        self::assertSame(3, $calls);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_limitIsClampedToMinimum(): void
    {
        $records = [1 => 'a', 2 => 'b', 3 => 'c'];

        $result = $this->pager->paginate(
            null,
            0,
            $this->createFetchBatch($records),
            $this->createFilter([1, 2, 3]),
        );

        self::assertCount(1, $result['items']);
        self::assertNotNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_limitIsClampedToMaximum(): void
    {
        $records = [];
        for ($id = 1; $id <= 150; $id++) {
            $records[$id] = 'record-' . $id;
        }
        $allowedIds = array_keys($records);

        $result = $this->pager->paginate(
            null,
            1000,
            $this->createFetchBatch($records),
            $this->createFilter($allowedIds),
        );

        self::assertCount(CursorPager::MAX_LIMIT, $result['items']);
        self::assertNotNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_fullBatchAndFullPageReturnsNullCursor(): void
    {
        $records = [];
        for ($id = 1; $id <= 100; $id++) {
            $records[$id] = 'record-' . $id;
        }

        $result = $this->pager->paginate(
            null,
            20,
            $this->createFetchBatch($records),
            $this->createFilter(range(1, 20)),
        );

        self::assertCount(20, $result['items']);
        self::assertNull($result['nextCursor']);
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    public function testPaginate_lookAheadKeepsCursorWhenMoreRecordsExist(): void
    {
        $records = [];
        for ($id = 1; $id <= 101; $id++) {
            $records[$id] = 'record-' . $id;
        }
        $allowedIds = array_merge(range(1, 20), [101]);

        $fetchBatch = $this->createFetchBatch($records);
        $filter = $this->createFilter($allowedIds);

        $result = $this->pager->paginate(null, 20, $fetchBatch, $filter);

        self::assertCount(20, $result['items']);
        self::assertNotNull($result['nextCursor']);

        $result = $this->pager->paginate($result['nextCursor'], 20, $fetchBatch, $filter);

        self::assertSame(['record-101'], $result['items']);
        self::assertNull($result['nextCursor']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCursorProvider(): iterable
    {
        yield 'not base64' => ['!!!not-base64!!!'];
        yield 'not json' => [base64_encode('not json')];
        yield 'wrong version' => [base64_encode((string) json_encode(['v' => 2, 'id' => 5]))];
        yield 'id not an integer' => [base64_encode((string) json_encode(['v' => 1, 'id' => '5']))];
        yield 'id missing' => [base64_encode((string) json_encode(['v' => 1]))];
        yield 'id not positive' => [base64_encode((string) json_encode(['v' => 1, 'id' => 0]))];
    }

    /**
     * @throws \JsonException
     */
    #[Test]
    #[DataProvider('invalidCursorProvider')]
    public function testPaginate_invalidCursor(string $cursor): void
    {
        self::expectException(\InvalidArgumentException::class);
        self::expectExceptionMessage('Invalid cursor');

        $this->pager->paginate($cursor, 3, $this->createFetchBatch([]), $this->createFilter([]));
    }

    /**
     * @param array<int, string> $records map of record id => record
     * @return callable(int $afterId, int $batchSize): array<int, string>
     */
    private function createFetchBatch(array $records): callable
    {
        return function (int $afterId, int $batchSize) use ($records): array {
            $batch = [];
            foreach ($records as $id => $item) {
                if ($id > $afterId) {
                    $batch[$id] = $item;
                    if (count($batch) >= $batchSize) {
                        break;
                    }
                }
            }

            return $batch;
        };
    }

    /**
     * @param int[] $allowedIds
     * @return callable(array<int, string>): array<int, string>
     */
    private function createFilter(array $allowedIds): callable
    {
        return fn(array $keyed): array => array_intersect_key($keyed, array_flip($allowedIds));
    }
}
