<?php

declare(strict_types=1);

// Shared test support: assertions, a fake transport and clock, valid response bodies, and the wire fixtures.

require __DIR__ . '/../autoload.php';

use Olostep\{Clock, Transport, TransportRequest, TransportResponse};

/** Records each request and answers from a queue. A queued closure gets the request and returns the answer. */
final class FakeTransport implements Transport
{
    /** @var list<TransportRequest> the requests in order; the headers stay behind each request's closure */
    public array $calls = [];

    /** @param list<TransportResponse|Throwable|Closure(TransportRequest): (TransportResponse|Throwable)> $responses */
    public function __construct(public array $responses)
    {
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $this->calls[] = $request;
        $response = array_shift($this->responses);
        if ($response instanceof Closure) {
            $response = $response($request);
        }
        if ($response instanceof Throwable) {
            throw $response;
        }
        if (!$response instanceof TransportResponse) {
            throw new RuntimeException('Unexpected extra HTTP request.');
        }
        return $response;
    }
}

/** A clock that moves only when the code sleeps or a test sets the time. */
final class FakeClock implements Clock
{
    public float $time = 0;

    /** @var list<float> every sleep, in seconds */
    public array $sleeps = [];

    /** @var ?Closure(): void runs on every sleep */
    public ?Closure $on_sleep = null;

    /** Seconds that pass after each reading of the clock, as if the code between two readings took that long. */
    public float $tick_on_read = 0;

    public function now(): float
    {
        $now = $this->time;
        $this->time += $this->tick_on_read;
        return $now;
    }

    public function sleep(float $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->time += $seconds;
        if ($this->on_sleep !== null) {
            ($this->on_sleep)();
        }
    }
}

function ok(bool $condition, string $message = 'Assertion failed'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function throws(string $class, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $error) {
        ok($error instanceof $class, 'Expected ' . $class . ', got ' . get_class($error) . ': ' . $error->getMessage());
        return $error;
    }
    throw new RuntimeException('Expected ' . $class . ' but nothing was thrown.');
}

/** @param array<string,list<string>> $headers */
function response(string $body, int $status = 200, array $headers = []): TransportResponse
{
    return new TransportResponse($status, $headers, $body);
}

/**
 * The smallest response object of each model that the API contract accepts: every required field and nothing else.
 *
 * @return array<string,mixed>
 */
function minimal(string $model): array
{
    return match ($model) {
        'scrape' => ['id' => 's', 'object' => 'scrape', 'created' => 1, 'url' => 'https://example.com', 'retrieve_id' => 'r', 'result' => new stdClass()],
        'batch' => ['id' => 'b', 'object' => 'batch', 'status' => 'in_progress', 'created' => 1, 'total_urls' => 1, 'completed_urls' => 0],
        'items' => ['id' => 'b', 'object' => 'batch', 'status' => 'completed', 'items' => [], 'items_count' => 0],
        'crawl' => ['id' => 'c', 'object' => 'crawl', 'status' => 'in_progress', 'created' => 1, 'start_url' => 'https://example.com'],
        'pages' => ['object' => 'crawl', 'status' => 'completed', 'pages_count' => 0, 'pages' => []],
        'map' => ['id' => 'm', 'urls_count' => 0, 'urls' => []],
        'answer' => ['id' => 'a', 'object' => 'answer', 'created' => 1, 'task' => 't'],
        'search' => ['id' => 'q', 'created' => 1, 'query' => 'q'],
        'retrieve' => [],
        'cancel' => ['total_count' => 1, 'done_count' => 0, 'in_flight_count' => 0, 'canceled_count' => 1],
    };
}

/**
 * A 200 response with the minimal body of a model, with fields added or replaced.
 *
 * @param array<string,mixed> $fields
 */
function valid(string $model, array $fields = []): TransportResponse
{
    return response(encodeJson((object) array_merge(minimal($model), $fields)));
}

/** Sorts object keys at every level, so that two JSON documents compare by structure; {} and [] stay distinct. */
function sortedKeys(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $properties = get_object_vars($value);
        ksort($properties, SORT_STRING);
        return (object) array_map('sortedKeys', $properties);
    }
    return is_array($value) ? array_map('sortedKeys', $value) : $value;
}

function canonicalJson(?string $json): ?string
{
    if ($json === null) {
        return null;
    }
    $flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES;
    return json_encode(sortedKeys(json_decode($json, false, 512, JSON_THROW_ON_ERROR)), $flags);
}

function encodeJson(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
}

/** @return list<array{string,string}> the query pairs of a URL, sorted */
function pairs(string $url): array
{
    $result = [];
    foreach (explode('&', (string) parse_url($url, PHP_URL_QUERY)) as $part) {
        if ($part === '') {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $part, 2), 2, '');
        $result[] = [rawurldecode($name), rawurldecode($value)];
    }
    sort($result);
    return $result;
}

/** @return array<string,stdClass> the wire fixtures by operation ID */
function wireCases(): array
{
    $fixtures = json_decode((string) file_get_contents(__DIR__ . '/fixtures/wire-cases.json'), false, 512, JSON_THROW_ON_ERROR);
    $cases = [];
    foreach ($fixtures->cases as $case) {
        ok(!isset($cases[$case->id]), 'Duplicate fixture ' . $case->id);
        $cases[$case->id] = $case;
    }
    return $cases;
}

/** The response of a wire fixture, with the fixture's status and headers. */
function fixtureResponse(stdClass $case, ?stdClass $json = null): TransportResponse
{
    $headers = array_map(static fn (string $value): array => [$value], get_object_vars($case->response->headers));
    return response(encodeJson($json ?? $case->response->json), $case->response->status, $headers);
}

/** Expects that building the request throws InvalidArgumentException and that nothing reaches the transport. */
function rejectedBeforeTransport(callable $send, string $label): void
{
    $transport = new FakeTransport([]);
    $client = new Olostep\Client('key', transport: $transport);
    try {
        $send($client);
    } catch (InvalidArgumentException) {
        ok($transport->calls === [], "$label reached the transport.");
        return;
    } catch (Throwable $error) {
        throw new RuntimeException("$label was not refused: " . $error->getMessage(), 0, $error);
    }
    throw new RuntimeException("$label was accepted.");
}

/**
 * Runs the tests, prints one line for each, and returns the exit code.
 *
 * @param array<string,callable(): void> $tests
 */
function runTests(array $tests): int
{
    $failed = 0;
    foreach ($tests as $name => $test) {
        try {
            $test();
            echo 'PASS ' . $name . PHP_EOL;
        } catch (Throwable $error) {
            $failed++;
            fwrite(STDERR, 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL);
        }
    }
    echo count($tests) . ' checks, ' . $failed . ' failures' . PHP_EOL;
    return $failed === 0 ? 0 : 1;
}
