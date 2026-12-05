<?php

declare(strict_types=1);

// Response models: the API contract checks, kept fields, and error responses.

use Olostep\{APIException, BatchItem, BatchMetadataRequest, BatchRequest, Client, InvalidResponseException, MalformedFieldException, RequestEncodingException, RetrieveQuery, SDKException, ScrapeRequest, TransportResponse};

/** Expects that the read throws InvalidResponseException naming the field, with the raw body kept. */
function rejectsField(TransportResponse|string $body, callable $read, string $field): void
{
    $response = $body instanceof TransportResponse ? $body : response($body);
    $client = new Client('key', transport: new FakeTransport([$response]));
    $error = throws(InvalidResponseException::class, fn () => $read($client));
    $previous = $error->getPrevious();
    ok($previous instanceof MalformedFieldException && $previous->field === $field, "Expected a problem with $field, got: " . $previous?->getMessage());
    ok($error->rawBody() === $response->body(), 'The raw body was lost.');
}

$tests = [];
$tests['response/preserve-envelope-null-empty-unknown'] = static function (): void {
    $client = new Client('key', transport: new FakeTransport([valid('scrape', ['result' => ['markdown_content' => 'body', 'future' => new stdClass()], 'future_null' => null, 'future_list' => []])]));
    $r = $client->scrapes->get('s');
    ok($r->data()->result->markdown_content === 'body');
    ok(!property_exists($r->data()->raw, 'markdown_content'));
    ok($r->data()->has('future_null') && !$r->data()->has('missing'));
    ok($r->data()->result->future instanceof stdClass && $r->data()->raw->future_list === []);
};
$tests['response/malformed-batch-never-looks-empty'] = static function (): void {
    // A page without items and items_count must never read as zero failures.
    rejectsField('{"id":"batch_1","status":"completed"}', fn (Client $c) => $c->batches->listItems('batch_1'), 'object');
    rejectsField('{"id":"batch_1","object":"batch","status":"completed"}', fn (Client $c) => $c->batches->listItems('batch_1'), 'items');
    rejectsField('{}', fn (Client $c) => $c->scrapes->create(new ScrapeRequest('https://example.com')), 'id');
};
$tests['response/wrong-types'] = static function (): void {
    $items = fn (Client $c) => $c->batches->listItems('b');
    rejectsField(valid('items', ['items' => 'bad']), $items, 'items');
    rejectsField(valid('items', ['items' => [1]]), $items, 'items');
    rejectsField(valid('items', ['cursor' => 'next']), $items, 'cursor');
    rejectsField(valid('items', ['id' => 7]), $items, 'id');
    rejectsField(valid('items', ['items_count' => 1.5]), $items, 'items_count');
    rejectsField(valid('batch', ['total_urls' => '1']), fn (Client $c) => $c->batches->get('b'), 'total_urls');
    rejectsField(valid('map', ['urls' => [1]]), fn (Client $c) => $c->maps->get('m'), 'urls');
    rejectsField(valid('search', ['result' => ['links' => 'none']]), fn (Client $c) => $c->searches->get('s'), 'result.links');
    rejectsField(valid('retrieve', ['size_exceeded' => 'no']), fn (Client $c) => $c->retrieve(new RetrieveQuery('r')), 'size_exceeded');
};
$tests['response/nullability-follows-the-contract'] = static function (): void {
    rejectsField(valid('scrape', ['metadata' => null]), fn (Client $c) => $c->scrapes->get('s'), 'metadata');
    rejectsField(valid('batch', ['metadata' => null]), fn (Client $c) => $c->batches->get('b'), 'metadata');
    rejectsField(valid('items', ['cursor' => null]), fn (Client $c) => $c->batches->listItems('b'), 'cursor');
    rejectsField(valid('pages', ['metadata' => null]), fn (Client $c) => $c->crawls->listPages('c'), 'metadata');
    rejectsField(valid('search', ['credits_consumed' => null]), fn (Client $c) => $c->searches->get('s'), 'credits_consumed');
    $t = new FakeTransport([
        valid('batch', ['completed_at' => null, 'credits_consumed' => null]),
        valid('answer', ['metadata' => null]),
        valid('map', ['cursor' => null]),
        valid('retrieve', ['html_content' => null]),
    ]);
    $c = new Client('key', transport: $t);
    ok($c->batches->get('b')->data()->completed_at === null);
    ok($c->answers->get('a')->data()->metadata === null);
    ok($c->maps->get('m')->data()->cursor === null);
    ok($c->retrieve(new RetrieveQuery('r'))->data()->html_content === null);
};
$tests['response/nested-shapes'] = static function (): void {
    $items = fn (Client $c) => $c->batches->listItems('b');
    $row = ['custom_id' => 'x', 'retrieve_id' => 'r', 'url' => 'https://example.com'];
    rejectsField(valid('items', ['items' => [array_diff_key($row, ['url' => 0])]]), $items, 'items[0].url');
    rejectsField(valid('items', ['items' => [$row, array_diff_key($row, ['retrieve_id' => 0])]]), $items, 'items[1].retrieve_id');
    // The API returns custom_id as a string, also when the request sent a number.
    rejectsField(valid('items', ['items' => [['custom_id' => 7] + $row]]), $items, 'items[0].custom_id');
    rejectsField(valid('items', ['items' => [array_diff_key($row, ['custom_id' => 0])]]), $items, 'items[0].custom_id');
    $page = ['id' => 'p', 'retrieve_id' => 'r', 'url' => 'https://example.com'];
    rejectsField(valid('pages', ['pages' => [array_diff_key($page, ['id' => 0])]]), fn (Client $c) => $c->crawls->listPages('c'), 'pages[0].id');
    rejectsField(valid('pages', ['metadata' => ['failed_urls' => [1]]]), fn (Client $c) => $c->crawls->listPages('c'), 'metadata.failed_urls');
    rejectsField(valid('scrape', ['result' => ['markdown_content' => 5]]), fn (Client $c) => $c->scrapes->get('s'), 'result.markdown_content');
    rejectsField(valid('answer', ['result' => ['sources' => 'x']]), fn (Client $c) => $c->answers->get('a'), 'result.sources');
    rejectsField(valid('search', ['result' => ['links' => [['title' => 'no url']]]]), fn (Client $c) => $c->searches->get('s'), 'result.links[0].url');
    rejectsField(valid('search', ['result' => ['parameters' => ['size' => 'big']]]), fn (Client $c) => $c->searches->get('s'), 'result.parameters.size');
    $t = new FakeTransport([valid('items', ['items' => [['custom_id' => '7'] + $row, ['custom_id' => 'item_a1'] + $row], 'items_count' => 2.0, 'cursor' => 3.0])]);
    $page = (new Client('key', transport: $t))->batches->listItems('b');
    ok($page->data()->items[0]->custom_id === '7' && $page->data()->items_count === 2 && $page->data()->cursor === 3, 'Whole numbers must read as integers.');
};
$tests['response/discriminators-and-integer-bounds'] = static function (): void {
    rejectsField(valid('scrape', ['object' => 'batch']), fn (Client $c) => $c->scrapes->get('s'), 'object');
    rejectsField(valid('batch', ['object' => 'scrape']), fn (Client $c) => $c->batches->get('b'), 'object');
    rejectsField(valid('items', ['object' => 'crawl']), fn (Client $c) => $c->batches->listItems('b'), 'object');
    rejectsField(valid('crawl', ['object' => 'batch']), fn (Client $c) => $c->crawls->get('c'), 'object');
    rejectsField(valid('pages', ['object' => 'batch']), fn (Client $c) => $c->crawls->listPages('c'), 'object');
    // The contract bounds integers to 2^53 - 1 in size; a native PHP integer beyond that is as wrong as the float.
    rejectsField(valid('batch', ['total_urls' => 9_007_199_254_740_992]), fn (Client $c) => $c->batches->get('b'), 'total_urls');
    rejectsField(valid('scrape', ['created' => -9_007_199_254_740_992]), fn (Client $c) => $c->scrapes->get('s'), 'created');
    rejectsField(valid('map', ['urls_count' => 9.007199254740992E15]), fn (Client $c) => $c->maps->get('m'), 'urls_count');
    rejectsField(valid('cancel', ['canceled_count' => -1]), fn (Client $c) => $c->batches->cancel('b'), 'canceled_count');
    $t = new FakeTransport([valid('batch', ['total_urls' => 9_007_199_254_740_991])]);
    ok((new Client('key', transport: $t))->batches->get('b')->data()->total_urls === 9_007_199_254_740_991);
};
$tests['response/batch-storage-error'] = static function (): void {
    // The API sets error on a batch when some results could not be written to storage.
    $error = ['type' => 'storage_write_failed', 'message' => 'Some results were not stored.'];
    $t = new FakeTransport([valid('batch', ['error' => $error]), valid('batch', ['error' => $error]), valid('batch')]);
    $c = new Client('key', transport: $t);
    $created = $c->batches->create(new BatchRequest([new BatchItem('https://example.com')]))->data();
    $updated = $c->batches->updateMetadata('b', new BatchMetadataRequest([]))->data();
    ok($created->error !== null && $created->error->type === 'storage_write_failed' && $created->error->message === 'Some results were not stored.');
    ok($updated->error !== null && $updated->error->type === 'storage_write_failed');
    ok($c->batches->get('b')->data()->error === null, 'A batch without error must read as null.');
    $get = fn (Client $c) => $c->batches->get('b');
    rejectsField(valid('batch', ['error' => null]), $get, 'error');
    rejectsField(valid('batch', ['error' => 'storage_write_failed']), $get, 'error');
    rejectsField(valid('batch', ['error' => ['message' => 'm']]), $get, 'error.type');
    rejectsField(valid('batch', ['error' => ['type' => 5, 'message' => 'm']]), $get, 'error.type');
    rejectsField(valid('batch', ['error' => ['type' => 'storage_write_failed']]), $get, 'error.message');
    rejectsField(valid('batch', ['error' => ['type' => 'storage_write_failed', 'message' => null]]), $get, 'error.message');
};
$tests['response/retrieve-success-must-be-true'] = static function (): void {
    $retrieve = fn (Client $c) => $c->retrieve(new RetrieveQuery('r'));
    rejectsField(valid('retrieve', ['success' => false, 'markdown_content' => null]), $retrieve, 'success');
    rejectsField(valid('retrieve', ['success' => null]), $retrieve, 'success');
    rejectsField(valid('retrieve', ['success' => 'true']), $retrieve, 'success');
    $t = new FakeTransport([valid('retrieve', ['success' => true, 'markdown_content' => '# A']), valid('retrieve', ['markdown_content' => '# B'])]);
    $c = new Client('key', transport: $t);
    ok($retrieve($c)->data()->markdown_content === '# A' && $retrieve($c)->data()->markdown_content === '# B');
};
$tests['response/invalid-response-explains-why'] = static function (): void {
    $t = new FakeTransport([response('not json'), response('[]'), valid('scrape', ['id' => 5])]);
    $c = new Client('key', transport: $t);
    $json = throws(InvalidResponseException::class, fn () => $c->scrapes->get('s'));
    ok($json->getPrevious() instanceof JsonException, 'A body that is not JSON must chain the parser error.');
    $shape = throws(InvalidResponseException::class, fn () => $c->scrapes->get('s'));
    ok($shape->getPrevious() === null);
    $field = throws(InvalidResponseException::class, fn () => $c->scrapes->get('s'));
    ok($field->getPrevious()?->getMessage() === 'The response field id is not a string.');
};
$tests['response/responses-refuse-serialization'] = static function (): void {
    // A serialized response would keep no payload, so a cache would get back a response whose data() is null.
    $response = (new Client('key', transport: new FakeTransport([valid('scrape')])))->scrapes->get('s');
    $error = throws(LogicException::class, fn () => serialize($response));
    ok(str_contains($error->getMessage(), 'cannot be serialized'));
    throws(LogicException::class, fn () => serialize(response('{"id":"s"}')));
    throws(LogicException::class, fn () => unserialize('O:19:"Olostep\\APIResponse":0:{}'));
    throws(LogicException::class, fn () => unserialize('O:25:"Olostep\\TransportResponse":0:{}'));
};
$tests['errors/safe-message-and-raw-details'] = static function (): void {
    $raw = '{"error":{"code":"remote_code","message":"secret-key"}}';
    $transport = new FakeTransport([response($raw, 429, ['retry-after' => ['2']])]);
    $client = new Client('secret-key', transport: $transport);
    $e = throws(APIException::class, fn () => $client->scrapes->create(new ScrapeRequest('https://example.com')));
    ok($e->status === 429 && $e->apiCode() === 'remote_code' && $e->rawBody() === $raw && $e->headers['retry-after'] === ['2']);
    ok(!str_contains($e->getMessage(), 'secret-key') && count($transport->calls) === 1);
};
$tests['errors/non-json-and-redirect-no-retry'] = static function (): void {
    foreach ([302, 503] as $status) {
        $t = new FakeTransport([response('<html>untrusted</html>', $status)]);
        $e = throws(APIException::class, fn () => (new Client('key', transport: $t))->scrapes->get('s'));
        ok($e->status === $status && $e->apiCode() === null && count($t->calls) === 1);
    }
};
$tests['errors/unexpected-success-representation'] = static function (): void {
    foreach (['not-json', '[]', 'null', '"text"'] as $body) {
        $c = new Client('key', transport: new FakeTransport([response($body)]));
        throws(InvalidResponseException::class, fn () => $c->scrapes->get('s'));
    }
};
$tests['errors/request-encoding'] = static function (): void {
    $t = new FakeTransport([]);
    $error = throws(RequestEncodingException::class, fn () => (new Client('key', transport: $t))->raw('POST', '/v1/future', body: ['value' => INF]));
    ok($error->getPrevious() instanceof JsonException && $error instanceof SDKException && $t->calls === []);
};

return $tests;
