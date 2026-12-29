<?php

declare(strict_types=1);

// Dec 27 compatibility: custom headers, Clear::Null, clearable metadata, and updated request/response DTOs.

use Olostep\{AnswerRequest, BatchItem, BatchMetadataRequest, BatchRequest, Clear, Client, CrawlPagesData, CrawlRequest, MapRequest, Method, ScrapeRequest, SearchRequest, Validate};

$tests = [];
$tests['dec27/custom-headers-and-reserved-refusal'] = static function (): void {
    $t = new FakeTransport([valid('scrape'), valid('scrape'), valid('batch'), valid('batch')]);
    $c = new Client('key', transport: $t);
    $c->raw(Method::POST, '/v1/scrapes', body: new ScrapeRequest('https://example.com'), headers: [Client::HEADER_IDEMPOTENCY_KEY => 'idem-123']);
    $sent_headers = $t->calls[0]->headers();
    ok(($sent_headers[Client::HEADER_IDEMPOTENCY_KEY] ?? null) === 'idem-123');
    ok(($sent_headers['Authorization'] ?? null) === 'Bearer key');

    $c->scrapes->create(new ScrapeRequest('https://example.com'), idempotency_key: 'idem-scrape');
    ok(($t->calls[1]->headers()[Client::HEADER_IDEMPOTENCY_KEY] ?? null) === 'idem-scrape');
    $c->batches->create(new BatchRequest([new BatchItem('https://example.com')]), idempotency_key: 'idem-batch');
    ok(($t->calls[2]->headers()[Client::HEADER_IDEMPOTENCY_KEY] ?? null) === 'idem-batch');
    $c->batches->updateMetadata('b1', new BatchMetadataRequest(['k' => 'v']), idempotency_key: 'idem-patch');
    ok(($t->calls[3]->headers()[Client::HEADER_IDEMPOTENCY_KEY] ?? null) === 'idem-patch');

    foreach (['Authorization', 'aUtHoRiZaTiOn', 'Proxy-Authorization', 'Host', 'Host:', "Host\n", "Authorization\n", 'Authorization ', 'Bad Name'] as $bad_name) {
        rejectedBeforeTransport(
            static fn (Client $client) => $client->raw(Method::GET, '/v1/maps', headers: [$bad_name => 'bad']),
            "invalid or reserved header $bad_name",
        );
    }
    rejectedBeforeTransport(
        static fn (Client $client) => $client->raw(Method::GET, '/v1/maps', headers: ['X-Bad' => "a\r\nb"]),
        'CRLF in header value',
    );
    rejectedBeforeTransport(
        static fn (Client $client) => $client->scrapes->create(new ScrapeRequest('https://example.com'), idempotency_key: '   '),
        'blank idempotency key',
    );
};

$tests['dec27/clear-null-and-clearable-metadata'] = static function (): void {
    ok(encodeJson(new ScrapeRequest('https://example.com', parser: ['auto' => true], metadata: ['env' => 'prod', 'count' => 2, 'dry' => false]))
        === '{"url_to_scrape":"https://example.com","parser":{"auto":true},"metadata":{"env":"prod","count":2,"dry":false}}');
    ok(encodeJson(new MapRequest('https://example.com', metadata: Clear::Null)) === '{"url":"https://example.com","metadata":null}');
    ok(encodeJson(new AnswerRequest('task', metadata: '')) === '{"task":"task","metadata":""}');
    ok(encodeJson(new SearchRequest('olostep', metadata: ['team' => 'sdk'])) === '{"query":"olostep","metadata":{"team":"sdk"}}');
    ok(encodeJson(new AnswerRequest('task', extra: ['description' => Clear::Null])) === '{"task":"task","description":null}');

    Validate::clearableMetadata(['k' => null, 'n' => 1, 'b' => true], allow_null_values: true);
    throws(InvalidArgumentException::class, static fn () => new BatchItem('https://example.com', metadata: ['n' => 1]));
    throws(InvalidArgumentException::class, static fn () => new ScrapeRequest('https://example.com', metadata: ['bad[0]' => 'v']));
    throws(InvalidArgumentException::class, static fn () => new ScrapeRequest('https://example.com', metadata: ['k' => null]));
    throws(InvalidArgumentException::class, static fn () => new ScrapeRequest('https://example.com', metadata: 'not-empty'));
};

$tests['dec27/batch-and-crawl-webhook-unions'] = static function (): void {
    $url = 'https://example.com';
    $item = new BatchItem($url, country: 'US', state: 'CA', city: 'San Francisco');
    ok(encodeJson(new BatchRequest([$item], parser: ['auto' => true], webhook: ['id' => 'webhook_abc123'], completion_window: '2h'))
        === '{"items":[{"url":"https://example.com","country":"US","state":"CA","city":"San Francisco"}],"parser":{"auto":true},"webhook":{"id":"webhook_abc123"},"completion_window":"2h"}');
    ok(encodeJson(new BatchRequest([new BatchItem($url)], webhook: false))
        === '{"items":[{"url":"https://example.com"}],"webhook":false}');

    throws(InvalidArgumentException::class, static fn () => new BatchRequest([new BatchItem($url)], webhook: true));
    throws(InvalidArgumentException::class, static fn () => new BatchRequest([new BatchItem($url)], webhook: ['id' => 'bad_id']));
    throws(InvalidArgumentException::class, static fn () => new BatchRequest([new BatchItem($url)], webhook: ['id' => 'webhook_1', 'extra' => 1]));
    throws(InvalidArgumentException::class, static fn () => new BatchRequest([new BatchItem($url)], webhook: ['id' => 'webhook_1', 'url' => $url, 'events' => []]));
    throws(InvalidArgumentException::class, static fn () => new BatchRequest([new BatchItem($url)], completion_window: '99h'));

    $crawl_cases = [
        [new CrawlRequest($url, webhook: ['id' => 'webhook_c1']), '{"start_url":"https://example.com","webhook":{"id":"webhook_c1"}}'],
        [new CrawlRequest($url, webhook: ['endpoint' => 'https://hooks.example.com/e']), '{"start_url":"https://example.com","webhook":{"endpoint":"https://hooks.example.com/e"}}'],
        [new CrawlRequest($url, webhook: ['url' => 'https://hooks.example.com/c', 'events' => [CrawlRequest::WEBHOOK_COMPLETED]]), '{"start_url":"https://example.com","webhook":{"url":"https://hooks.example.com/c","events":["crawl.completed"]}}'],
        [new CrawlRequest($url, webhook: false), '{"start_url":"https://example.com","webhook":false}'],
        [new CrawlRequest($url, webhook: ''), '{"start_url":"https://example.com","webhook":""}'],
        [new CrawlRequest($url, webhook: Clear::Null), '{"start_url":"https://example.com","webhook":null}'],
        [new CrawlRequest($url, webhook_url: 'https://hooks.example.com/legacy', metadata: ['k' => 'v']), '{"start_url":"https://example.com","webhook_url":"https://hooks.example.com/legacy","metadata":{"k":"v"}}'],
    ];
    foreach ($crawl_cases as $idx => [$req, $want]) {
        ok(encodeJson($req) === $want, "Crawl case $idx sent " . encodeJson($req));
    }
    throws(InvalidArgumentException::class, static fn () => new CrawlRequest($url, webhook: true));
    throws(InvalidArgumentException::class, static fn () => new CrawlRequest($url, webhook: ['id' => 'webhook_1', 'events' => []]));
    throws(InvalidArgumentException::class, static fn () => new CrawlRequest($url, webhook: ['endpoint' => $url, 'url' => $url]));
    throws(InvalidArgumentException::class, static fn () => new CrawlRequest($url, webhook: ['url' => 'https://hooks.example.com/c', 'events' => ['batch.completed']]));
};

$tests['dec27/crawl-pages-top-level-urls'] = static function (): void {
    $raw = json_decode('{"crawl_id":"crawl_1","object":"crawl","status":"completed","pages_count":1,"pages":[{"id":"p1","retrieve_id":"r1","url":"https://example.com"}],"external_urls":["https://other.example"],"failed_urls":["https://bad.example"]}', false, 512, JSON_THROW_ON_ERROR);
    $data = new CrawlPagesData($raw);
    ok($data->external_urls === ['https://other.example']);
    ok($data->failed_urls === ['https://bad.example']);
};

return $tests;
