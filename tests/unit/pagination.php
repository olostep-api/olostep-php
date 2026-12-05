<?php

declare(strict_types=1);

// Batch item pages: lazy reads, cursors, the end of the list, and the page bound.

use Olostep\{BatchItemsQuery, Client, InvalidResponseException, PaginationException};

/** @return array<string,string> one finished batch item */
function itemRow(string $custom_id = 'x'): array
{
    return ['custom_id' => $custom_id, 'retrieve_id' => 'r-' . $custom_id, 'url' => 'https://example.com'];
}

$tests = [];
$tests['pagination/lazy-zero-and-termination'] = static function (): void {
    $t = new FakeTransport([valid('items', ['items' => [itemRow('a')], 'cursor' => 0]), valid('items', ['items' => [itemRow('b') + ['future' => true]]])]);
    $c = new Client('key', transport: $t);
    $pages = $c->batches->pages('b', max_pages: 3);
    ok(count($t->calls) === 0);
    $all = iterator_to_array($pages);
    // A cursor of 0 on a page with items continues the list.
    ok(count($all) === 2 && count($t->calls) === 2 && pairs($t->calls[1]->url) === [['cursor', '0']]);
    ok($all[1]->data()->items[0]->future === true);
};
$tests['pagination/empty-page-ends-the-list'] = static function (): void {
    // A status filter that matches nothing returns no items and cursor 0. That page is the end, not a continuation.
    $t = new FakeTransport([valid('items', ['items' => [], 'cursor' => 0]), valid('items', ['items' => [], 'cursor' => 0])]);
    $pages = iterator_to_array((new Client('key', transport: $t))->batches->pages('b', new BatchItemsQuery(BatchItemsQuery::STATUS_FAILED)));
    ok(count($pages) === 1 && count($t->calls) === 1, 'An empty page did not end the list.');
    ok($pages[0]->data()->items === []);
};
$tests['pagination/empty-page-with-a-cursor-continues'] = static function (): void {
    // Only no items with cursor 0 ends the list. An empty page with another cursor continues to that cursor.
    $cursor = 1_764_633_600_123;
    $t = new FakeTransport([
        valid('items', ['items' => [], 'cursor' => $cursor]),
        valid('items', ['items' => [itemRow('late')], 'items_count' => 1]),
    ]);
    $pages = iterator_to_array((new Client('key', transport: $t))->batches->pages('b', new BatchItemsQuery(BatchItemsQuery::STATUS_FAILED)));
    ok(count($pages) === 2 && pairs($t->calls[1]->url) === [['cursor', '1764633600123'], ['status', 'failed']], 'The walk stopped before the cursor.');
    ok($pages[1]->data()->items[0]->custom_id === 'late');
    // The guards still apply: an empty page that repeats its cursor stops with an error.
    $t = new FakeTransport([valid('items', ['items' => [], 'cursor' => 4]), valid('items', ['items' => [], 'cursor' => 4])]);
    throws(PaginationException::class, fn () => iterator_to_array((new Client('key', transport: $t))->batches->pages('b')));
    ok(count($t->calls) === 2);
};
$tests['pagination/large-cursor-goes-back-unchanged'] = static function (): void {
    $cursor = 1_764_633_600_123;
    $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => $cursor]), valid('items', ['items' => [itemRow('y')]])]);
    iterator_to_array((new Client('key', transport: $t))->batches->pages('b'));
    ok(pairs($t->calls[1]->url) === [['cursor', '1764633600123']], 'Unexpected cursor: ' . $t->calls[1]->url);
};
$tests['pagination/whole-and-malformed-cursors'] = static function (): void {
    $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => 2.0]), valid('items', ['items' => [itemRow('y')]])]);
    iterator_to_array((new Client('key', transport: $t))->batches->pages('b'));
    ok(pairs($t->calls[1]->url) === [['cursor', '2']]);
    // A fractional, null, string, or out-of-range cursor breaks the contract, so the page is never returned as valid.
    foreach ([2.5, null, '2', 9_007_199_254_740_992] as $cursor) {
        $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => $cursor])]);
        $seen = 0;
        throws(InvalidResponseException::class, function () use ($t, &$seen): void {
            foreach ((new Client('key', transport: $t))->batches->pages('b') as $page) {
                $seen++;
            }
        });
        ok($seen === 0 && count($t->calls) === 1, 'A malformed page was returned.');
    }
};
$tests['pagination/early-exit-sends-no-more-requests'] = static function (): void {
    $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => 1]), valid('items')]);
    foreach ((new Client('key', transport: $t))->batches->pages('b') as $page) {
        break;
    }
    ok(count($t->calls) === 1);
};
$tests['pagination/repeat-and-page-bound'] = static function (): void {
    $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => 0])]);
    $c = new Client('key', transport: $t);
    throws(PaginationException::class, fn () => iterator_to_array($c->batches->pages('b', new BatchItemsQuery(cursor: 0))));
    ok(count($t->calls) === 1);
    $t = new FakeTransport([valid('items', ['items' => [itemRow()], 'cursor' => 1])]);
    $c = new Client('key', transport: $t);
    throws(PaginationException::class, fn () => iterator_to_array($c->batches->pages('b', max_pages: 1)));
    ok(count($t->calls) === 1);
};

return $tests;
