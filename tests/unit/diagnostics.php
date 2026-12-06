<?php

declare(strict_types=1);

// Diagnostic output: the API key and the request and response bodies never appear in dumps, JSON, serialization, or
// stack traces of SDK objects, also with exception arguments in traces.

use Olostep\{AnswerRequest, APIException, APIResponse, BatchItem, BatchItemsQuery, BatchMetadataRequest, BatchRequest, Client, CrawlPagesQuery, CrawlRequest, InvalidResponseException, MapRequest, PeopleSearchParameters, PollingException, RequestEncodingException, RetrieveQuery, ScrapeRequest, SearchCategory, SearchRequest, Transport, TransportRequest, TransportResponse};

const KEY_MARKER = 'key-marker-7f3a';
const REQUEST_MARKER = 'request-marker-91c2';
const RESPONSE_MARKER = 'response-marker-55d0';
const MARKERS = [KEY_MARKER, REQUEST_MARKER, RESPONSE_MARKER];

/** @return array<string,string> what each way of dumping a value prints */
function dumps(mixed $value): array
{
    $outputs = [];
    foreach (['var_export' => static fn () => @var_export($value), 'print_r' => static fn () => print_r($value), 'var_dump' => static fn () => var_dump($value)] as $name => $dump) {
        ob_start();
        $dump();
        $outputs[$name] = (string) ob_get_clean();
    }
    $outputs['json_encode'] = (string) json_encode($value);
    try {
        $outputs['serialize'] = serialize($value);
    } catch (Throwable) {
        // Refusing to serialize also keeps the markers out.
    }
    return $outputs;
}

function assertNoMarkers(mixed $value, string $label): void
{
    foreach (dumps($value) as $way => $output) {
        foreach (MARKERS as $marker) {
            ok(!str_contains($output, $marker), "$way of $label shows $marker.");
        }
    }
}

/** @return list<Throwable> the exception and its previous exceptions */
function chain(Throwable $error): array
{
    $chain = [];
    for ($current = $error; $current !== null; $current = $current->getPrevious()) {
        $chain[] = $current;
    }
    return $chain;
}

/**
 * Sends one request of each kind that can fail: an API error, a body that is not JSON, a field that breaks the
 * contract, a wait that ends at the deadline, a body that cannot be encoded, a body on HEAD, and an extra field that
 * repeats a typed field that is set. Each request and each response carries a marker; the API error code is a marker too.
 *
 * @return array{0:Client,1:FakeTransport,2:APIResponse<mixed>,3:list<Throwable>}
 */
function failures(): array
{
    $transport = new FakeTransport([
        valid('search', ['query' => RESPONSE_MARKER]),
        response('{"error":{"code":"' . RESPONSE_MARKER . '","message":"' . RESPONSE_MARKER . '"}}', 500),
        response('not json ' . RESPONSE_MARKER),
        valid('search', ['id' => 5, 'query' => RESPONSE_MARKER]),
        valid('batch', ['metadata' => ['note' => RESPONSE_MARKER]]),
    ]);
    $client = new Client(KEY_MARKER, transport: $transport, clock: new FakeClock());
    $request = static fn (): SearchRequest => new SearchRequest(REQUEST_MARKER, zero_data_retention: true);
    $ok = $client->searches->create($request());
    $errors = [
        throws(APIException::class, fn () => $client->searches->create($request())),
        throws(InvalidResponseException::class, fn () => $client->searches->create($request())),
        throws(InvalidResponseException::class, fn () => $client->searches->create($request())),
        throws(PollingException::class, fn () => $client->batches->wait('b', deadline: 1, interval: 5)),
        throws(RequestEncodingException::class, fn () => $client->raw('POST', '/v1/future', body: ['note' => REQUEST_MARKER, 'bad' => INF])),
        throws(InvalidArgumentException::class, fn () => $client->raw('HEAD', '/v1/future', body: REQUEST_MARKER)),
        throws(InvalidArgumentException::class, fn () => $client->searches->create(new SearchRequest(REQUEST_MARKER, limit: 3, extra: ['limit' => 3]))),
    ];
    return [$client, $transport, $ok, $errors];
}

$tests = [];
$tests['diagnostics/sdk-objects-hide-key-and-bodies'] = static function (): void {
    ini_set('zend.exception_ignore_args', '1');
    [$client, $transport, $ok, $errors] = failures();
    ok($transport->calls[0]->body() === '{"query":"' . REQUEST_MARKER . '","zero_data_retention":true}', 'The request body is not readable.');
    ok($ok->data()->query === RESPONSE_MARKER && str_contains($ok->rawBody(), RESPONSE_MARKER), 'The response body is not readable.');
    ok(str_contains($errors[0]->rawBody(), RESPONSE_MARKER) && $errors[0]->data()->error->message === RESPONSE_MARKER);
    ok($errors[0]->apiCode() === RESPONSE_MARKER, 'The API error code is not readable.');
    ok(str_contains($errors[1]->rawBody(), RESPONSE_MARKER) && $errors[3]->last_response?->data()->metadata?->note === RESPONSE_MARKER);
    $subjects = [
        'the client' => $client,
        'a resource' => $client->searches,
        'the transport' => $transport,
        'a recorded request' => $transport->calls[0],
        'a response' => $ok,
        'a transport response' => new TransportResponse(200, [], RESPONSE_MARKER),
    ];
    foreach ($errors as $error) {
        $subjects[get_class($error) . ' ' . count($subjects)] = $error;
    }
    foreach ($subjects as $label => $subject) {
        assertNoMarkers($subject, $label);
    }
};
$tests['diagnostics/traces-with-arguments-hide-key-and-bodies'] = static function (): void {
    ini_set('zend.exception_ignore_args', '0');
    try {
        [, , , $errors] = failures();
    } finally {
        ini_set('zend.exception_ignore_args', '1');
    }
    foreach ($errors as $error) {
        foreach (chain($error) as $link) {
            // Only the SDK's frames count: its methods, and the functions that its code calls, such as json_decode().
            // The test's own closures hold the markers themselves.
            $frames = array_values(array_filter($link->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Olostep\\')
                || str_contains($frame['file'] ?? '', DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR)));
            ok($frames !== [], 'No SDK frame in the trace of ' . get_class($link));
            assertNoMarkers($frames, 'the trace of ' . get_class($link));
            foreach (MARKERS as $marker) {
                ok(!str_contains($link->getTraceAsString(), $marker), 'The trace string of ' . get_class($link) . " shows $marker.");
                ok(!str_contains($link->getMessage(), $marker), 'The message of ' . get_class($link) . " shows $marker.");
            }
        }
    }
};
$tests['diagnostics/rejected-inputs-stay-out-of-traces'] = static function (): void {
    // A request that fails validation, also in its constructor, keeps the caller's text out of the SDK's trace frames.
    $client = new Client(KEY_MARKER, transport: new FakeTransport([]));
    $url = 'https://example.com/' . REQUEST_MARKER;
    $builds = [
        'search limit' => fn () => new SearchRequest(REQUEST_MARKER, limit: 26),
        'search domains' => fn () => new SearchRequest('q', include_domains: [REQUEST_MARKER, 1]),
        'scrape formats' => fn () => new ScrapeRequest($url, formats: []),
        'scrape selectors' => fn () => new ScrapeRequest('https://example.com', remove_css_selectors: REQUEST_MARKER),
        'item URL' => fn () => new BatchItem('not a url ' . REQUEST_MARKER),
        'metadata value' => fn () => new BatchMetadataRequest([REQUEST_MARKER => str_repeat('v', 501)]),
        'batch webhook' => fn () => new BatchRequest([new BatchItem('https://example.com')], webhook: ['url' => $url, 'events' => ['bad']]),
        'crawl webhook' => fn () => new CrawlRequest('https://example.com', webhook: '/callbacks/' . REQUEST_MARKER),
        'map top_n' => fn () => new MapRequest($url, top_n: 0),
        'answer format' => fn () => new AnswerRequest(REQUEST_MARKER, json_format: ['a', 'b']),
        'people text' => fn () => SearchCategory::people(new PeopleSearchParameters(name: REQUEST_MARKER, job_title: '')),
        'retrieve ID' => fn () => new RetrieveQuery('', [REQUEST_MARKER]),
        'pages format' => fn () => new CrawlPagesQuery(search_query: REQUEST_MARKER, formats: ['text']),
        'raw query' => fn () => $client->raw('GET', '/v1/future', query: ['q' => [REQUEST_MARKER => 'a']]),
        'raw path with a query' => fn () => $client->raw('GET', '/v1/future?q=' . REQUEST_MARKER),
        'items status' => fn () => new BatchItemsQuery(status: REQUEST_MARKER),
        'base URL with a query' => fn () => new Client(KEY_MARKER, base_url: 'https://api.olostep.com/?q=' . REQUEST_MARKER),
        'ID with a query' => fn () => $client->scrapes->get('scrape_1?q=' . REQUEST_MARKER),
        'batch ID with a query' => fn () => $client->batches->listItems('batch_1?q=' . REQUEST_MARKER, new BatchItemsQuery(cursor: 1)),
        'extra names' => fn () => $client->scrapes->create(new ScrapeRequest('https://example.com', extra: [REQUEST_MARKER => 1, 0 => 2])),    ];
    ini_set('zend.exception_ignore_args', '0');
    try {
        foreach ($builds as $label => $build) {
            $error = throws(InvalidArgumentException::class, $build);
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Olostep\\')
                || str_contains($frame['file'] ?? '', DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR)));
            ok($frames !== [], "No SDK frame in the trace of $label.");
            assertNoMarkers($frames, "the trace of $label");
            ok(!str_contains($error->getMessage(), REQUEST_MARKER), "The message of $label shows the input.");
        }
    } finally {
        ini_set('zend.exception_ignore_args', '1');
    }
};
$tests['diagnostics/query-numbers-stay-out-of-traces'] = static function (): void {
    // Cursors and limits go into the query. Neither a rejected number nor a valid one that meets an error response shows in a trace.
    $client = new Client(KEY_MARKER, transport: new FakeTransport([response('{"error":"busy"}', 503)]));
    $cases = [
        '987654.5' => [InvalidArgumentException::class, fn () => new CrawlPagesQuery(cursor: 987654.5)],
        '9007199254740993' => [InvalidArgumentException::class, fn () => new BatchItemsQuery(limit: 9_007_199_254_740_993)],
        '9007199254740995' => [InvalidArgumentException::class, fn () => (new BatchItemsQuery())->withCursor(9_007_199_254_740_995)],
        '987654321' => [APIException::class, fn () => $client->batches->listItems('batch_1', new BatchItemsQuery(cursor: 987_654_321))],
    ];
    ini_set('zend.exception_ignore_args', '0');
    try {
        foreach ($cases as $number => [$class, $build]) {
            $error = throws($class, $build);
            foreach (dumps($error->getTrace()) + ['trace string' => $error->getTraceAsString()] as $way => $output) {
                ok(!str_contains($output, (string) $number), "$way of the trace shows $number.");
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', '1');
    }
};
$tests['diagnostics/nested-body-error-keeps-the-body-out'] = static function (): void {
    // A request object inside an array body refuses its extra fields inside json_encode(), whose frame holds the body.
    $transport = new FakeTransport([]);
    $client = new Client(KEY_MARKER, transport: $transport);
    $body = ['note' => REQUEST_MARKER, 'item' => new BatchItem('https://example.com', extra: ['url' => 'https://example.org'])];
    ini_set('zend.exception_ignore_args', '0');
    try {
        $error = throws(InvalidArgumentException::class, fn () => $client->raw('POST', '/v1/future', body: $body));
    } finally {
        ini_set('zend.exception_ignore_args', '1');
    }
    ok($error->getMessage() === 'Extra field names must be strings and must not repeat a typed field that is set.' && $error->getPrevious() === null, 'Unexpected error: ' . $error->getMessage());
    ok($transport->calls === [], 'The request reached the transport.');
    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => str_starts_with($frame['class'] ?? '', 'Olostep\\')
        || str_contains($frame['file'] ?? '', DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR)));
    ok($frames !== [], 'No SDK frame in the trace.');
    assertNoMarkers($frames, 'the trace of the nested body error');
    ok(!str_contains($error->getTraceAsString(), REQUEST_MARKER), 'The trace string shows the body.');
};
$tests['diagnostics/request-dumps-hide-the-query'] = static function (): void {
    // A query string can hold a retrieve ID or search text. Dumps show the URL without it; transports still get it.
    $url = 'https://api.olostep.com/v1/retrieve?retrieve_id=' . REQUEST_MARKER . '&formats=markdown';
    $request = new TransportRequest('GET', $url, static fn (): array => [], null, 1.0);
    ok($request->url === $url, 'The transport URL changed.');
    ob_start();
    var_dump($request);
    $outputs = ['var_dump' => (string) ob_get_clean(), 'print_r' => print_r($request, true), 'json_encode' => (string) json_encode($request)];
    foreach ($outputs as $way => $output) {
        ok(!str_contains($output, REQUEST_MARKER), "$way of a request shows the query.");
    }
    ok(str_contains($outputs['print_r'], '[url] => https://api.olostep.com/v1/retrieve?[REDACTED]'), 'print_r does not show the redacted URL.');
    ok(json_decode($outputs['json_encode'])->url === 'https://api.olostep.com/v1/retrieve?[REDACTED]', 'json_encode does not show the redacted URL.');
    $plain = new TransportRequest('GET', 'https://api.olostep.com/v1/scrapes/s', static fn (): array => [], null, 1.0);
    ok(json_decode((string) json_encode($plain))->url === 'https://api.olostep.com/v1/scrapes/s', 'A URL without a query changed.');
};
$tests['diagnostics/client-never-reaches-a-recorded-header-array'] = static function (): void {
    // A custom transport that keeps the header array breaks the Transport contract. The client still never exposes it.
    $transport = new class implements Transport {
        /** @var list<array<string,string>> */
        public array $headers = [];

        public function send(TransportRequest $request): TransportResponse
        {
            $this->headers[] = $request->headers();
            return valid('scrape');
        }
    };
    $client = new Client(KEY_MARKER, transport: $transport);
    $client->scrapes->get('s');
    ok(str_contains(var_export($transport, true), KEY_MARKER), 'The test transport did not keep the key.');
    assertNoMarkers($client, 'the client');
    assertNoMarkers($client->scrapes, 'a resource');
};

return $tests;
