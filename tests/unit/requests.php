<?php

declare(strict_types=1);

// Request bodies and queries: wire shapes, the spec forms of each field, and the limits that the client checks.

use Olostep\{AnswerRequest, BatchItem, BatchItemsQuery, BatchMetadataRequest, BatchRequest, Client, CrawlPagesQuery, CrawlRequest, MapRequest, PeopleSearchParameters, RetrieveQuery, ScrapeRequest, SearchCategory, SearchRequest};

$tests = [];
$tests['requests/objects-unknown-fields-and-metadata'] = static function (): void {
    $t = new FakeTransport([valid('answer'), valid('batch'), valid('batch')]);
    $c = new Client('key', transport: $t);
    $c->answers->create(new AnswerRequest('task', json_format: [], extra: ['future_field' => false]));
    $body = json_decode((string) $t->calls[0]->body());
    ok($body->json_format instanceof stdClass && $body->future_field === false);
    throws(InvalidArgumentException::class, fn () => json_encode(new AnswerRequest('task', extra: ['task' => 'override']), JSON_THROW_ON_ERROR));
    throws(InvalidArgumentException::class, fn () => new BatchMetadataRequest(['bad' => null]));
    $c->batches->updateMetadata('b', new BatchMetadataRequest([]));
    ok(json_decode((string) $t->calls[1]->body())->metadata instanceof stdClass);
    $c->batches->updateMetadata('b', new BatchMetadataRequest(['123' => 'numeric key', 'removed' => '']));
    ok($t->calls[2]->body() === '{"metadata":{"123":"numeric key","removed":""}}', 'Unexpected metadata body: ' . $t->calls[2]->body());
    // An update can remove keys, so the client does not count them: 26 removals and 25 new keys.
    $patch = array_merge(
        array_fill_keys(array_map(static fn (int $i): string => "old-$i", range(1, 26)), ''),
        array_fill_keys(array_map(static fn (int $i): string => "new-$i", range(1, 25)), 'v'),
    );
    ok(count((new BatchMetadataRequest($patch))->metadata) === 51);
    throws(InvalidArgumentException::class, fn () => new BatchMetadataRequest([str_repeat('k', 41) => '']));
};
$tests['requests/spec-forms-of-union-fields'] = static function (): void {
    $url = 'https://example.com';
    $hook = 'https://hooks.example.com/olostep';
    $cases = [
        [new ScrapeRequest($url, screenshot: true), '{"url_to_scrape":"https://example.com","screenshot":true}'],
        [new ScrapeRequest($url, screenshot: false), '{"url_to_scrape":"https://example.com","screenshot":false}'],
        [new ScrapeRequest($url, screenshot: []), '{"url_to_scrape":"https://example.com","screenshot":{}}'],
        [new ScrapeRequest($url, screenshot: ['full_page' => true]), '{"url_to_scrape":"https://example.com","screenshot":{"full_page":true}}'],
        [new ScrapeRequest($url, remove_css_selectors: ['.ad', '#banner']), '{"url_to_scrape":"https://example.com","remove_css_selectors":[".ad","#banner"]}'],
        [new ScrapeRequest($url, remove_css_selectors: []), '{"url_to_scrape":"https://example.com","remove_css_selectors":[]}'],
        [new ScrapeRequest($url, remove_css_selectors: ScrapeRequest::REMOVE_CSS_DEFAULT), '{"url_to_scrape":"https://example.com","remove_css_selectors":"default"}'],
        [new ScrapeRequest($url, remove_css_selectors: ScrapeRequest::REMOVE_CSS_NONE), '{"url_to_scrape":"https://example.com","remove_css_selectors":"none"}'],
        [new BatchRequest([new BatchItem($url)], webhook: $hook), '{"items":[{"url":"https://example.com"}],"webhook":"https://hooks.example.com/olostep"}'],
        [
            new BatchRequest([new BatchItem($url)], webhook: ['url' => $hook, 'events' => [BatchRequest::WEBHOOK_COMPLETED, BatchRequest::WEBHOOK_PROGRESS]]),
            '{"items":[{"url":"https://example.com"}],"webhook":{"url":"https://hooks.example.com/olostep","events":["batch.completed","batch.progress"]}}',
        ],
        [new BatchRequest([new BatchItem($url, 7), new BatchItem($url, 7.5), new BatchItem($url, 'a')]), '{"items":[{"url":"https://example.com","custom_id":7},{"url":"https://example.com","custom_id":7.5},{"url":"https://example.com","custom_id":"a"}]}'],
        [new AnswerRequest('task', json_format: 'a short summary'), '{"task":"task","json_format":"a short summary"}'],
        [new AnswerRequest('task', json_format: ['name' => 'string']), '{"task":"task","json_format":{"name":"string"}}'],
        [new AnswerRequest('task', json_format: []), '{"task":"task","json_format":{}}'],
    ];
    foreach ($cases as $index => [$request, $body]) {
        ok(encodeJson($request) === $body, "Case $index sent " . encodeJson($request));
    }
    // The same forms through the client, so the wire body is what the transport receives.
    $t = new FakeTransport([valid('scrape'), valid('batch'), valid('answer')]);
    $c = new Client('key', transport: $t);
    $c->scrapes->create($cases[0][0]);
    $c->batches->create($cases[9][0]);
    $c->answers->create($cases[11][0]);
    ok($t->calls[0]->body() === $cases[0][1] && $t->calls[1]->body() === $cases[9][1] && $t->calls[2]->body() === $cases[11][1]);
};
$tests['requests/shapes-and-documented-limits'] = static function (): void {
    ok(encodeJson(new BatchItem('https://example.com')) === '{"url":"https://example.com"}');
    ok(encodeJson(new ScrapeRequest('https://example.com', storage: [])) === '{"url_to_scrape":"https://example.com","storage":{}}');
    new ScrapeRequest('https://example.com', formats: ScrapeRequest::FORMATS, actions: [['type' => 'wait', 'milliseconds' => 10]], country: 'US', wait_before_scraping: 0);
    new CrawlRequest('http://example.com/start?q=1', max_depth: 1, top_n: 1, timeout: 1, scrape_options: ['formats' => ['html', 'markdown'], 'parser' => 'p']);
    ok(encodeJson(new CrawlRequest('https://example.com', webhook: 'https://hooks.example.com/olostep')) === '{"start_url":"https://example.com","webhook":"https://hooks.example.com/olostep"}');
    new MapRequest('https://sub.example.com:8443/path', top_n: 1);
};
$tests['requests/extra-can-use-the-name-of-an-unset-typed-field'] = static function (): void {
    // Code that sends a field through extra keeps working when a later version adds a typed parameter for that field.
    $t = new FakeTransport([valid('search'), valid('batch'), valid('search')]);
    $c = new Client('key', transport: $t);
    $c->searches->create(new SearchRequest('q', extra: ['limit' => 3]));
    $c->batches->create(new BatchRequest([new BatchItem('https://example.com', extra: ['custom_id' => 'a'])], extra: ['country' => 'US']));
    $c->searches->create(new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters(job_title: 'a', extra: ['name' => 'b']))));
    ok($t->calls[0]->body() === '{"query":"q","limit":3}', 'Unexpected body: ' . $t->calls[0]->body());
    ok($t->calls[1]->body() === '{"items":[{"url":"https://example.com","custom_id":"a"}],"country":"US"}', 'Unexpected body: ' . $t->calls[1]->body());
    ok($t->calls[2]->body() === '{"category":{"type":"people","parameters":{"job_title":"a","name":"b"}}}', 'Unexpected body: ' . $t->calls[2]->body());
    ok(encodeJson(new SearchRequest('q', extra: ['limit' => 3])) === '{"query":"q","limit":3}', 'jsonSerialize() must follow the same rule.');
    // A set typed field with an extra key of the same name, and a key that is not a string, are still refused.
    throws(InvalidArgumentException::class, fn () => json_encode(new SearchRequest('q', limit: 3, extra: ['limit' => 4]), JSON_THROW_ON_ERROR));
    rejectedBeforeTransport(fn (Client $c) => $c->searches->create(new SearchRequest('q', extra: [0 => 'x'])), 'extra with an integer key');
};
$tests['requests/batch-storage-is-an-object'] = static function (): void {
    $t = new FakeTransport([valid('batch'), valid('batch')]);
    $c = new Client('key', transport: $t);
    $item = new BatchItem('https://example.com');
    $c->batches->create(new BatchRequest([$item], storage: ['expires_in' => '30d']));
    $c->batches->create(new BatchRequest([$item], storage: []));
    ok($t->calls[0]->body() === '{"items":[{"url":"https://example.com"}],"storage":{"expires_in":"30d"}}', 'Unexpected body: ' . $t->calls[0]->body());
    ok($t->calls[1]->body() === '{"items":[{"url":"https://example.com"}],"storage":{}}', 'Unexpected body: ' . $t->calls[1]->body());
};
$tests['requests/only-the-limits-of-the-contract'] = static function (): void {
    // The contract states no range for these values, so the client sends them and lets the API decide.
    $t = new FakeTransport([valid('items'), valid('pages'), valid('answer')]);
    $c = new Client('key', transport: $t);
    $c->batches->listItems('b', new BatchItemsQuery(limit: 20_000));
    $c->crawls->listPages('c', new CrawlPagesQuery(limit: 0));
    $c->answers->create(new AnswerRequest(''));
    ok(pairs($t->calls[0]->url) === [['limit', '20000']] && pairs($t->calls[1]->url) === [['limit', '0']] && $t->calls[2]->body() === '{"task":""}');
};
$tests['requests/unsafe-ids-never-reach-the-api'] = static function (): void {
    $calls = [
        'scrapes->get' => fn (Client $c, string $id) => $c->scrapes->get($id),
        'batches->get' => fn (Client $c, string $id) => $c->batches->get($id),
        'batches->updateMetadata' => fn (Client $c, string $id) => $c->batches->updateMetadata($id, new BatchMetadataRequest([])),
        'batches->listItems' => fn (Client $c, string $id) => $c->batches->listItems($id),
        'batches->cancel' => fn (Client $c, string $id) => $c->batches->cancel($id),
        'batches->pages' => fn (Client $c, string $id) => iterator_to_array($c->batches->pages($id)),
        'batches->wait' => fn (Client $c, string $id) => $c->batches->wait($id),
        'crawls->get' => fn (Client $c, string $id) => $c->crawls->get($id),
        'crawls->listPages' => fn (Client $c, string $id) => $c->crawls->listPages($id),
        'crawls->wait' => fn (Client $c, string $id) => $c->crawls->wait($id),
        'maps->get' => fn (Client $c, string $id) => $c->maps->get($id),
        'answers->get' => fn (Client $c, string $id) => $c->answers->get($id),
        'searches->get' => fn (Client $c, string $id) => $c->searches->get($id),
    ];
    foreach (['batch_1/items', '../batch_1', 'a%2Fb', 'a\\b', 'a?b', 'a#b', 'a b', "a\nb", "a\u{00A0}b", "a\u{2028}b", "a\u{0085}b", "a\xFFb", '', '.', '..'] as $id) {
        foreach ($calls as $label => $call) {
            rejectedBeforeTransport(fn (Client $c) => $call($c, $id), "$label(" . json_encode($id) . ')');
        }
    }
    $t = new FakeTransport([valid('batch')]);
    (new Client('key', transport: $t))->batches->get('batch_1-a.b~c:d@e');
    ok($t->calls[0]->url === 'https://api.olostep.com/v1/batches/batch_1-a.b~c%3Ad%40e', 'Unexpected URL: ' . $t->calls[0]->url);
};
$tests['requests/invalid-values-never-reach-the-api'] = static function (): void {
    $item = new BatchItem('https://example.com');
    $url = 'https://example.com';
    $invalid = [
        'empty batch' => fn (Client $c) => $c->batches->create(new BatchRequest([])),
        'sparse batch' => fn (Client $c) => $c->batches->create(new BatchRequest([2 => $item])),
        'batch of strings' => fn (Client $c) => $c->batches->create(new BatchRequest(['not an item'])),
        'empty item URL' => fn (Client $c) => new BatchItem(''),
        'item URL without scheme' => fn (Client $c) => new BatchItem('example.com'),
        'empty custom_id' => fn (Client $c) => new BatchItem($url, ''),
        'infinite custom_id' => fn (Client $c) => new BatchItem($url, INF),
        'batch country' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], country: 'USA')),
        'webhook URL' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], webhook: 'not a url')),
        'webhook without events' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], webhook: ['url' => $url])),
        'webhook event' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], webhook: ['url' => $url, 'events' => ['batch.failed']])),
        'webhook list' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], webhook: [$url])),
        'webhook object URL' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], webhook: ['url' => 'ftp://example.com', 'events' => []])),
        'too many metadata keys' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], metadata: array_fill_keys(array_map(static fn (int $i): string => "key-$i", range(0, 50)), 'v'))),
        'too many item metadata keys' => fn (Client $c) => new BatchItem($url, metadata: array_fill_keys(array_map(static fn (int $i): string => "key-$i", range(0, 50)), 'v')),
        'long metadata key' => fn (Client $c) => new BatchMetadataRequest([str_repeat('k', 41) => 'v']),
        'long metadata value' => fn (Client $c) => new BatchMetadataRequest(['key' => str_repeat('v', 501)]),
        'empty scrape URL' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest('')),
        'scrape URL with spaces' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest('https://exa mple.com')),
        'scrape URL scheme' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest('ftp://example.com/file')),
        'scrape URL without host' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest('https://')),
        'empty formats' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, formats: [])),
        'unknown format' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, formats: ['pdf'])),
        'format type' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, formats: [false])),
        'format map' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, formats: ['a' => 'markdown'])),
        'empty action' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, actions: [[]])),
        'action without type' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, actions: [['milliseconds' => 10]])),
        'action type' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, actions: [['type' => 5]])),
        'action string' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, actions: ['wait'])),
        'remove_css_selectors word' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, remove_css_selectors: 'div.ad')),
        'remove_css_selectors item' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, remove_css_selectors: [1])),
        'screenshot list' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, screenshot: ['x'])),
        'scrape country' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, country: 'U')),
        'negative wait' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, wait_before_scraping: -1)),
        'storage list' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, storage: ['value'])),
        'zero max_pages' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, 0)),
        'zero max_depth' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, max_depth: 0)),
        'zero top_n' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, top_n: 0)),
        'zero crawl timeout' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, timeout: 0)),
        'huge max_pages' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, PHP_INT_MAX)),
        'crawl URL' => fn (Client $c) => $c->crawls->create(new CrawlRequest('/relative')),
        'crawl webhook relative' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, webhook: '/callbacks/olostep')),
        'crawl webhook scheme' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, webhook: 'ftp://hooks.example.com/olostep')),
        'crawl include_urls' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, include_urls: [1])),
        'crawl scrape format' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, scrape_options: ['formats' => ['pdf']])),
        'crawl scrape formats string' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, scrape_options: ['formats' => 'html'])),
        'crawl scrape parser' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, scrape_options: ['parser' => ['id' => 'p']])),
        'empty map URL' => fn (Client $c) => $c->maps->create(new MapRequest('')),
        'map URL' => fn (Client $c) => $c->maps->create(new MapRequest('example')),
        'zero map top_n' => fn (Client $c) => $c->maps->create(new MapRequest($url, top_n: 0)),
        'json_format list' => fn (Client $c) => $c->answers->create(new AnswerRequest('task', json_format: ['a', 'b'])),
        'items status' => fn (Client $c) => $c->batches->listItems('b', new BatchItemsQuery('pending')),
        'items limit beyond the safe range' => fn (Client $c) => $c->batches->listItems('b', new BatchItemsQuery(limit: PHP_INT_MAX)),
        'pages cursor beyond the safe range' => fn (Client $c) => $c->crawls->listPages('c', new CrawlPagesQuery(cursor: -PHP_INT_MAX)),
        'extra repeats a field' => fn (Client $c) => $c->searches->create(new SearchRequest('q', limit: 3, extra: ['limit' => 3])),
        'item extra repeats a field' => fn (Client $c) => $c->batches->create(new BatchRequest([new BatchItem($url, extra: ['url' => 'x'])])),
        'category extra repeats a field' => fn (Client $c) => $c->searches->create(new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters(name: 'a', job_title: 'a', extra: ['name' => 'b'])))),
        'batch storage list' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], storage: ['30d'])),
        'batch storage expires_in type' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], storage: ['expires_in' => 30])),
        'scrape storage expires_in type' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, storage: ['expires_in' => 30])),
        'batch parser without id' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], parser: [])),
        'batch parser id type' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], parser: ['id' => 5])),
        'batch include_links null' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], links_on_page: ['include_links' => null])),
        'batch exclude_links type' => fn (Client $c) => $c->batches->create(new BatchRequest([$item], links_on_page: ['exclude_links' => '/blog'])),
        'scrape parser id null' => fn (Client $c) => $c->scrapes->create(new ScrapeRequest($url, parser: ['id' => null])),
        'crawl scrape parser null' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, scrape_options: ['parser' => null])),
        'crawl scrape formats null' => fn (Client $c) => $c->crawls->create(new CrawlRequest($url, scrape_options: ['formats' => null])),
        'search scrape timeout null' => fn (Client $c) => $c->searches->create(new SearchRequest('q', scrape_options: ['timeout' => null])),
        'search scrape formats null' => fn (Client $c) => $c->searches->create(new SearchRequest('q', scrape_options: ['formats' => null])),
        'search scrape selectors null' => fn (Client $c) => $c->searches->create(new SearchRequest('q', scrape_options: ['remove_css_selectors' => null])),
        'pages format' => fn (Client $c) => $c->crawls->listPages('c', new CrawlPagesQuery(formats: ['text'])),
        'empty retrieve ID' => fn (Client $c) => $c->retrieve(new RetrieveQuery('')),
        'search limit' => fn (Client $c) => $c->searches->create(new SearchRequest('q', limit: SearchRequest::MAX_LIMIT + 1)),
        'search scrape timeout' => fn (Client $c) => $c->searches->create(new SearchRequest('q', scrape_options: ['timeout' => SearchRequest::MAX_SCRAPE_TIMEOUT + 1])),
        'search scrape format' => fn (Client $c) => $c->searches->create(new SearchRequest('q', scrape_options: ['formats' => ['text']])),
        'search domains' => fn (Client $c) => $c->searches->create(new SearchRequest('q', include_domains: [1])),
    ];
    foreach ($invalid as $label => $send) {
        rejectedBeforeTransport($send, $label);
    }
};

return $tests;
