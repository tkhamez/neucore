<?php

declare(strict_types=1);

namespace Neucore\Service;

/**
 * Cursor-based pager for id-ordered record batches.
 *
 * The pager fetches batches of records after a given record id, filters each batch
 * (e.g. by permissions) and accumulates the allowed records until the requested
 * page size is reached or all records are exhausted.
 *
 * The cursor is an opaque string that only the pager understands. Pass the
 * nextCursor of a page as cursor to retrieve the following page.
 *
 * @template T
 */
class CursorPager
{
    public const MAX_LIMIT = 100;

    private const MIN_BATCH_SIZE = 100;
    private const BATCH_SIZE_FACTOR = 5;
    private const CURSOR_VERSION = 1;

    /**
     * Returns one page of records.
     *
     * @param callable(int $afterId, int $batchSize): array<int, T> $fetchBatch
     *        Returns a map of record id => record for all records with id > afterId,
     *        ordered by id ascending, limited to batchSize records. The pager requests
     *        one record more than needed as look-ahead to detect whether more records exist.
     * @param callable(array<int, T>): array<int, T> $filter
     *        Returns the subset of the given map that may be returned (with the same keys).
     * @return array{items: list<T>, nextCursor: string|null}
     *         nextCursor is null when there are no more records to fetch.
     * @throws \InvalidArgumentException
     * @throws \JsonException
     */
    public function paginate(?string $cursor, int $limit, callable $fetchBatch, callable $filter): array
    {
        $afterId = $this->decodeCursor($cursor);
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $batchSize = max($limit * self::BATCH_SIZE_FACTOR, self::MIN_BATCH_SIZE);

        $items = [];
        $lastId = $afterId ?? 0;
        $lastItemId = $afterId;
        $exhausted = false;
        $truncated = false;

        while (count($items) < $limit && !$exhausted) {
            $batch = $fetchBatch($lastId, $batchSize + 1);
            if (count($batch) > $batchSize) {
                // the look-ahead record proves that more records exist beyond this batch
                $batch = array_slice($batch, 0, $batchSize, true);
            } else {
                $exhausted = true;
            }
            if ($batch === []) {
                break;
            }

            $lastId = array_key_last($batch);
            foreach ($filter($batch) as $id => $item) {
                if (count($items) >= $limit) {
                    // there are more allowed records in this batch that did not fit on the page
                    $truncated = true;
                    break;
                }
                $items[] = $item;
                $lastItemId = $id;
            }
        }

        $nextCursor = null;
        if (($truncated || !$exhausted) && $lastItemId !== null) {
            $nextCursor = $this->encodeCursor($lastItemId);
        }

        return [
            'items' => $items,
            'nextCursor' => $nextCursor,
        ];
    }

    /**
     * @throws \JsonException
     */
    private function encodeCursor(int $id): string
    {
        return base64_encode((string) json_encode(
            ['v' => self::CURSOR_VERSION, 'id' => $id],
            JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function decodeCursor(?string $cursor): ?int
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $json = base64_decode($cursor, true);
        if ($json === false) {
            throw new \InvalidArgumentException('Invalid cursor');
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Invalid cursor');
        }

        if (
            !is_array($data)
            || ($data['v'] ?? null) !== self::CURSOR_VERSION
            || !is_int($data['id'] ?? null)
            || $data['id'] < 1
        ) {
            throw new \InvalidArgumentException('Invalid cursor');
        }

        return $data['id'];
    }
}
