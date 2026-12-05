<?php

declare(strict_types=1);

// Each public operation against its wire fixture, and the required fields of each response.

use Olostep\{APIResponse, AnswerRequest, BatchItem, BatchItemsQuery, BatchMetadataRequest, BatchRequest, Client, CrawlPagesQuery, CrawlRequest, InvalidResponseException, MalformedFieldException, MapRequest, RetrieveQuery, ScrapeRequest, SearchRequest};

const PUBLIC_OPERATIONS = [
    'createScrape', 'getScrape', 'createBatch', 'getBatch', 'updateBatchMetadata', 'listBatchItems', 'createCrawl', 'getCrawl',
    'listCrawlPages', 'createMap', 'getMap', 'createAnswer', 'getAnswer', 'createSearch', 'getSearch', 'retrieve', 'cancelBatch',
];

/** The required top-level response fields of each operation, from the OpenAPI contract. */
const REQUIRED_RESPONSE_FIELDS = [
    'createScrape' => ['id', 'object', 'created', 'url', 'retrieve_id', 'result'],
    'getScrape' => ['id', 'object', 'created', 'url', 'retrieve_id', 'result'],
    'createBatch' => ['id', 'object', 'status', 'created', 'total_urls', 'completed_urls'],
    'getBatch' => ['id', 'object', 'status', 'created', 'total_urls', 'completed_urls'],
    'updateBatchMetadata' => ['id', 'object', 'status', 'created', 'total_urls', 'completed_urls'],
    'listBatchItems' => ['id', 'object', 'status', 'items', 'items_count'],
    'createCrawl' => ['id', 'object', 'status', 'created', 'start_url'],
    'getCrawl' => ['id', 'object', 'status', 'created', 'start_url'],
    'listCrawlPages' => ['object', 'status', 'pages_count', 'pages'],
    'createMap' => ['id', 'urls_count', 'urls'],
    'getMap' => ['id', 'urls_count', 'urls'],
    'createAnswer' => ['id', 'object', 'created', 'task'],
    'getAnswer' => ['id', 'object', 'created', 'task'],
    'createSearch' => ['id', 'created', 'query'],
    'getSearch' => ['id', 'created', 'query'],
    'retrieve' => [],
    'cancelBatch' => ['total_count', 'done_count', 'in_flight_count', 'canceled_count'],
];

/** Each public operation, called with its fixture, and the typed fields that it must return. */
$operations = [
    'createScrape' => [
        fn (Client $c) => $c->scrapes->create(new ScrapeRequest('https://example.com', formats: ['markdown'])),
        fn (APIResponse $r) => ok($r->data()->id === 'scrape_fixture' && $r->data()->object === 'scrape' && $r->data()->credits_consumed === null
            && $r->data()->created === 1764633600 && $r->data()->retrieve_id === 'retrieve_fixture' && $r->data()->url === 'https://example.com'
            && $r->data()->result->markdown_content === '# Example Domain'),
    ],
    'getScrape' => [
        fn (Client $c) => $c->scrapes->get('scrape_fixture'),
        fn (APIResponse $r) => ok($r->data()->id === 'scrape_fixture' && $r->data()->result->json_content === '{"name":"Example"}'),
    ],
    'createBatch' => [
        fn (Client $c) => $c->batches->create(new BatchRequest([new BatchItem('https://example.com', 'item-1')], metadata: ['source' => 'sdk-fixture'])),
        fn (APIResponse $r) => ok($r->data()->id === 'batch_fixture' && $r->data()->status === 'in_progress' && $r->data()->total_urls === 1
            && $r->data()->completed_urls === 0 && $r->data()->created === 1764633600 && $r->data()->metadata?->source === 'sdk-fixture'),
    ],
    'getBatch' => [
        fn (Client $c) => $c->batches->get('batch_fixture'),
        fn (APIResponse $r) => ok($r->data()->id === 'batch_fixture' && $r->data()->object === 'batch'),
    ],
    'updateBatchMetadata' => [
        fn (Client $c) => $c->batches->updateMetadata('batch_fixture', new BatchMetadataRequest(['source' => '', 'owner' => 'example'])),
        fn (APIResponse $r) => ok($r->data()->metadata == (object) ['owner' => 'example']),
    ],
    'listBatchItems' => [
        fn (Client $c) => $c->batches->listItems('batch_fixture', new BatchItemsQuery('completed', 0, 2)),
        fn (APIResponse $r) => ok($r->data()->id === 'batch_fixture' && $r->data()->status === 'completed' && $r->data()->items_count === 1
            && $r->data()->items[0]->retrieve_id === 'retrieve_fixture' && $r->data()->cursor === null),
    ],
    'createCrawl' => [
        fn (Client $c) => $c->crawls->create(new CrawlRequest('https://example.com', 2, follow_robots_txt: false)),
        fn (APIResponse $r) => ok($r->data()->id === 'crawl_fixture' && $r->data()->status === 'in_progress' && $r->data()->start_url === 'https://example.com'),
    ],
    'getCrawl' => [
        fn (Client $c) => $c->crawls->get('crawl_fixture'),
        fn (APIResponse $r) => ok($r->data()->id === 'crawl_fixture' && $r->data()->created === 1764633600),
    ],
    'listCrawlPages' => [
        fn (Client $c) => $c->crawls->listPages('crawl_fixture', new CrawlPagesQuery(0, 2, formats: ['html', 'markdown'])),
        fn (APIResponse $r) => ok($r->data()->crawl_id === 'crawl_fixture' && $r->data()->pages_count === 1 && $r->data()->cursor === 2.0
            && $r->data()->pages[0]->id === 'page_fixture' && $r->data()->pages[0]->is_external === false),
    ],
    'createMap' => [
        fn (Client $c) => $c->maps->create(new MapRequest('https://example.com', include_subdomain: false)),
        fn (APIResponse $r) => ok($r->data()->id === 'map_fixture' && $r->data()->urls === ['https://example.com'] && $r->data()->urls_count === 1),
    ],
    'getMap' => [
        fn (Client $c) => $c->maps->get('map_fixture'),
        fn (APIResponse $r) => ok($r->data()->id === 'map_fixture' && $r->data()->field('future_field') === true),
    ],
    'createAnswer' => [
        fn (Client $c) => $c->answers->create(new AnswerRequest('Describe example.com', json_format: ['name' => 'string'])),
        fn (APIResponse $r) => ok($r->data()->id === 'answer_fixture' && $r->data()->task === 'Describe example.com'
            && $r->data()->result?->json_content === '{"name":"Example"}'),
    ],
    'getAnswer' => [
        fn (Client $c) => $c->answers->get('answer_fixture'),
        fn (APIResponse $r) => ok($r->data()->id === 'answer_fixture'),
    ],
    'createSearch' => [
        fn (Client $c) => $c->searches->create(new SearchRequest('example domain', limit: 2, fast_mode: false)),
        fn (APIResponse $r) => ok($r->data()->id === 'search_fixture' && $r->data()->credits_consumed === 1.0 && $r->data()->links[0]->title === 'Example Domain'),
    ],
    'getSearch' => [
        fn (Client $c) => $c->searches->get('search_fixture'),
        fn (APIResponse $r) => ok($r->data()->query === 'example domain' && count($r->data()->links) === 1),
    ],
    'retrieve' => [
        fn (Client $c) => $c->retrieve(new RetrieveQuery('retrieve_fixture', ['html', 'markdown'])),
        fn (APIResponse $r) => ok($r->data()->html_content === '<h1>Example</h1>' && $r->data()->markdown_content === '# Example' && $r->data()->json_content === null),
    ],
    'cancelBatch' => [
        fn (Client $c) => $c->batches->cancel('batch_fixture'),
        fn (APIResponse $r) => ok($r->data()->total_count === 2 && $r->data()->done_count === 1 && $r->data()->in_flight_count === 0
            && $r->data()->canceled_count === 1),
    ],
];

$cases = wireCases();
ok(count($cases) === count(PUBLIC_OPERATIONS) && array_diff(PUBLIC_OPERATIONS, array_keys($cases)) === [], 'The fixtures must cover each public operation once.');
ok(count($operations) === count(PUBLIC_OPERATIONS) && array_diff(PUBLIC_OPERATIONS, array_keys($operations)) === [], 'Each public operation needs a test call.');

$tests = [];
foreach (PUBLIC_OPERATIONS as $id) {
    $case = $cases[$id];
    [$invoke, $expect] = $operations[$id];
    $tests['wire/' . $id] = static function () use ($case, $invoke, $expect): void {
        $transport = new FakeTransport([fixtureResponse($case)]);
        $result = $invoke(new Client('fixture-key', transport: $transport));
        ok(count($transport->calls) === 1, 'Expected one request.');
        $call = $transport->calls[0];
        ok($call->method === $case->request->method, 'Unexpected method.');
        ok(parse_url($call->url, PHP_URL_PATH) === $case->request->path, 'Unexpected path.');
        ok(parse_url($call->url, PHP_URL_HOST) === 'api.olostep.com', 'Unexpected host.');
        $expected_query = $case->request->query;
        sort($expected_query);
        ok(pairs($call->url) === $expected_query, 'Query must keep repeated fields and cursor zero.');
        $expected_body = isset($case->request->json) ? encodeJson($case->request->json) : null;
        ok(canonicalJson($call->body()) === canonicalJson($expected_body), 'Unexpected JSON wire shape: ' . $call->body());
        ok($call->headers()['Authorization'] === 'Bearer fixture-key', 'Missing bearer header.');
        ok($call->timeout === Client::DEFAULT_TIMEOUT, 'Unexpected timeout.');
        ok(canonicalJson(encodeJson($result->data()->raw)) === canonicalJson(encodeJson($case->response->json)), 'Response fields were lost or changed.');
        ok($result->status === $case->response->status, 'Unexpected status.');
        foreach (get_object_vars($case->response->headers) as $name => $value) {
            ok($result->header($name) === $value, "Header $name was lost.");
        }
        $expect($result);
    };
}

$tests['wire/crawl-cursor-goes-back-as-an-integer'] = static function () use ($cases): void {
    // The API sends the crawl cursor as a number, such as 2.0. The response keeps it; the next query sends 2.
    $t = new FakeTransport([fixtureResponse($cases['listCrawlPages']), valid('pages')]);
    $c = new Client('key', transport: $t);
    $first = $c->crawls->listPages('crawl_fixture', new CrawlPagesQuery(limit: 2));
    ok($first->data()->cursor === 2.0, 'The response cursor changed.');
    $c->crawls->listPages('crawl_fixture', new CrawlPagesQuery(cursor: $first->data()->cursor, limit: 2));
    ok(pairs($t->calls[1]->url) === [['cursor', '2'], ['limit', '2']], 'Unexpected query: ' . $t->calls[1]->url);
};
$tests['wire/fractional-crawl-cursor-keeps-the-pages'] = static function (): void {
    // The pages of a response with a fractional cursor stay readable; only the next query refuses the cursor.
    $page = ['id' => 'p', 'retrieve_id' => 'r', 'url' => 'https://example.com'];
    $t = new FakeTransport([valid('pages', ['pages' => [$page], 'pages_count' => 1, 'cursor' => 2.5])]);
    $c = new Client('key', transport: $t);
    $response = $c->crawls->listPages('c');
    ok($response->data()->pages[0]->retrieve_id === 'r' && $response->data()->cursor === 2.5);
    foreach ([2.5, 1e20, INF, NAN] as $cursor) {
        rejectedBeforeTransport(fn (Client $c) => $c->crawls->listPages('c', new CrawlPagesQuery(cursor: $cursor)), 'cursor ' . var_export($cursor, true));
    }
    ok(count($t->calls) === 1);
};

$tests['wire/every-required-response-field-is-enforced'] = static function () use ($cases, $operations): void {
    foreach (REQUIRED_RESPONSE_FIELDS as $id => $required) {
        foreach ($required as $field) {
            foreach (['missing', 'null'] as $change) {
                $json = clone $cases[$id]->response->json;
                ok(property_exists($json, $field), "The $id fixture lacks the required field $field.");
                if ($change === 'missing') {
                    unset($json->{$field});
                } else {
                    $json->{$field} = null;
                }
                $client = new Client('key', transport: new FakeTransport([fixtureResponse($cases[$id], $json)]));
                $error = throws(InvalidResponseException::class, fn () => $operations[$id][0]($client));
                $previous = $error->getPrevious();
                ok($previous instanceof MalformedFieldException && $previous->field === $field, "$id accepted a $change $field.");
            }
        }
    }
};

return $tests;
