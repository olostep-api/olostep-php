<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use Olostep\{APIException, Client, CurlTransport, ResponseTooLargeException, TransportException, TransportRequest};

// Real cURL checks against a local PHP server. They need ext-curl, process spawning, and a loopback port.

const READY_PATH = '/__ready';
const PORT_ATTEMPTS = 5;
const READY_PROBES = 40;
const READY_PROBE_WAIT_MICROSECONDS = 50_000;
const CURL_TIMEOUT_CODE = 28;

if (!extension_loaded('curl')) {
    fwrite(STDERR, "ext-curl is required for the local transport checks.\n");
    exit(1);
}

function ensure(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

/** A free loopback address. The server binds it right after, so a retry covers the rare race for the port. */
function loopbackAddress(): string
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException('Could not reserve a loopback port.');
    }
    $address = (string) stream_socket_get_name($socket, false);
    fclose($socket);
    return $address;
}

/** True when the server at the address answers the ready probe with this run's token. */
function isReady(string $address, string $token): bool
{
    $context = stream_context_create(['http' => ['timeout' => 0.2, 'ignore_errors' => true, 'proxy' => '']]);
    return @file_get_contents('http://' . $address . READY_PATH, false, $context) === $token;
}

/** The local servers of one run: the API server and a proxy that must never receive a request. */
final class LocalServers
{
    public function __construct(
        public readonly Client $client,
        public readonly string $log,
        public readonly string $proxy_address,
        public readonly string $proxy_log,
        public readonly string $address,
    ) {
    }
}

/** @return array{0:resource,1:string} the server process and its address */
function startServer(string $log, string $token): array
{
    $environment = ['OLOSTEP_TEST_LOG' => $log, 'OLOSTEP_TEST_TOKEN' => $token, 'PATH' => (string) getenv('PATH')];
    for ($attempt = 0; $attempt < PORT_ATTEMPTS; $attempt++) {
        $address = loopbackAddress();
        $null = ['file', '/dev/null', 'a'];
        $process = proc_open([PHP_BINARY, '-n', '-S', $address, __DIR__ . '/router.php'], [0 => ['pipe', 'r'], 1 => $null, 2 => $null], $pipes, __DIR__, $environment);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the loopback server.');
        }
        fclose($pipes[0]);
        for ($probe = 0; $probe < READY_PROBES; $probe++) {
            if (isReady($address, $token)) {
                return [$process, $address];
            }
            usleep(READY_PROBE_WAIT_MICROSECONDS);
        }
        proc_terminate($process);
        proc_close($process);
    }
    throw new RuntimeException('The loopback server did not start.');
}

/** @param array<string,callable(LocalServers):void> $checks */
function runChecks(array $checks, LocalServers $servers): int
{
    $failed = 0;
    foreach ($checks as $name => $check) {
        try {
            $check($servers);
            echo 'PASS ' . $name . PHP_EOL;
        } catch (Throwable $error) {
            $failed++;
            fwrite(STDERR, 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL);
        }
    }
    echo count($checks) . ' checks, ' . $failed . ' failures' . PHP_EOL;
    return $failed;
}

$checks = [
    'http/success-auth-and-headers' => static function (LocalServers $local): void {
        $response = $local->client->scrapes->get('success');
        ensure($response->data()->result->markdown_content === 'local synthetic content', 'Failed to parse the response.');
        ensure($response->data()->raw->seen_auth === 'Bearer synthetic-key', 'Missing bearer header.');
        ensure($response->headers['x-local-test'] === ['first', 'second'], 'Duplicate response headers lost.');
    },
    'http/json-body' => static function (LocalServers $local): void {
        $response = $local->client->raw('POST', '/v1/echo', body: ['task' => 'echo', 'count' => 0]);
        ensure($response->data()->seen_body === '{"task":"echo","count":0}', 'The JSON body did not arrive unchanged.');
        ensure($response->data()->seen_content_type === 'application/json', 'Missing JSON content type.');
        ensure($response->data()->seen_method === 'POST', 'Unexpected method.');
    },
    'http/head-with-content-length' => static function (LocalServers $local): void {
        $start = hrtime(true);
        $response = $local->client->raw('HEAD', '/v1/head', timeout: 2.0);
        ensure($response->status === 200 && $response->rawBody() === '', 'Unexpected HEAD response.');
        ensure((hrtime(true) - $start) / 1e9 < 1.0, 'HEAD waited for a body.');
    },
    'http/every-request-uses-http-1-1' => static function (LocalServers $local): void {
        // With HTTP/2, cURL can send a write again on a new connection after the server refuses its stream.
        $options = new ReflectionMethod(CurlTransport::class, 'options');
        foreach (Olostep\Method::ALL as $method) {
            foreach (['https://api.olostep.com/v1/x', 'http://127.0.0.1:1/v1/x'] as $url) {
                $response_headers = [];
                $request = new TransportRequest($method, $url, static fn (): array => [], $method === 'HEAD' ? null : '{}', 1.0);
                $set = $options->invokeArgs(new CurlTransport(), [$request, &$response_headers]);
                ensure(($set[CURLOPT_HTTP_VERSION] ?? null) === CURL_HTTP_VERSION_1_1, "$method $url does not pin HTTP/1.1.");
            }
        }
        $response = $local->client->scrapes->get('protocol');
        ensure($response->data()->raw->seen_protocol === 'HTTP/1.1', 'The server did not see HTTP/1.1.');
    },
    'http/proxy-connect-never-carries-authorization' => static function (): void {
        // Old libcurl versions sent custom headers, with the API key, also in the CONNECT request to an HTTPS proxy.
        $options = new ReflectionMethod(CurlTransport::class, 'options');
        foreach (Olostep\Method::ALL as $method) {
            $response_headers = [];
            $request = new TransportRequest($method, 'https://api.olostep.com/v1/x', static fn (): array => [], null, 1.0);
            $set = $options->invokeArgs(new CurlTransport(), [$request, &$response_headers]);
            ensure(($set[CURLOPT_HEADEROPT] ?? null) === CURLHEADER_SEPARATE, "$method does not keep headers away from the proxy.");
        }
    },
    'http/large-write-is-sent-once' => static function (LocalServers $local): void {
        // cURL adds "Expect: 100-continue" to a large body; after a 417 it would send the whole request again.
        $size = 2 * 1024 * 1024;
        $response = $local->client->raw('POST', '/v1/expect', body: ['data' => str_repeat('x', $size)], timeout: 10.0);
        ensure($response->status === 200 && $response->data()->seen_length > $size, 'The large body did not arrive in one request.');
        ensure(substr_count((string) file_get_contents($local->log), '/v1/expect') === 1, 'The large write was sent more than once.');
    },
    'http/write-without-body' => static function (LocalServers $local): void {
        $response = $local->client->batches->cancel('local');
        $raw = $response->data()->raw;
        ensure($response->data()->canceled_count === 1 && $raw->seen_method === 'POST', 'Unexpected cancel response.');
        ensure($raw->seen_content_length === '0' && $raw->seen_body === '', 'A write without a body must send Content-Length: 0.');
        ensure($raw->seen_content_type === null, 'cURL added a form Content-Type.');
    },
    'http/response-size-limit' => static function (LocalServers $local): void {
        ensure((new CurlTransport())->max_response_bytes === 32 * 1024 * 1024, 'The default limit is not 32 MiB.');
        try {
            new CurlTransport(max_response_bytes: 0);
            throw new RuntimeException('A zero limit was accepted.');
        } catch (InvalidArgumentException) {
        }
        $limit = 1024;
        $client = new Client('synthetic-key', base_url: 'http://' . $local->address, transport: new CurlTransport(max_response_bytes: $limit));
        $response = $client->raw('GET', '/v1/large', query: ['bytes' => $limit]);
        ensure(strlen($response->rawBody()) === $limit, 'A body at the limit did not arrive whole.');
        foreach ([200 => $limit + 1, 503 => $limit + 1, 201 => 4 * 1024 * 1024] as $status => $bytes) {
            try {
                $client->raw('GET', '/v1/large', query: ['bytes' => $bytes, 'status' => $status], timeout: 10.0);
                throw new RuntimeException("A body of $bytes bytes passed the limit.");
            } catch (ResponseTooLargeException $error) {
                ensure($error->status === $status && $error->limit === $limit, "Unexpected status or limit for $bytes bytes.");
            }
        }
    },
    'http/redirect-disabled' => static function (LocalServers $local): void {
        try {
            $local->client->scrapes->get('redirect');
            throw new RuntimeException('Redirect was followed.');
        } catch (APIException $error) {
            ensure($error->status === 307, 'Unexpected redirect status.');
        }
        ensure(!str_contains((string) file_get_contents($local->log), 'redirect-target'), 'The redirect target received a request.');
    },
    'http/no-automatic-retry' => static function (LocalServers $local): void {
        try {
            $local->client->scrapes->get('unavailable');
            throw new RuntimeException('Missing HTTP error.');
        } catch (APIException $error) {
            ensure($error->status === 503 && $error->apiCode() === 'temporarily_unavailable', 'Missing API error details.');
        }
        ensure(substr_count((string) file_get_contents($local->log), '/v1/scrapes/unavailable') === 1, 'Unexpected retry.');
    },
    'http/local-timeout' => static function (LocalServers $local): void {
        $start = hrtime(true);
        try {
            $local->client->scrapes->get('slow', timeout: 0.05);
            throw new RuntimeException('Missing transport timeout.');
        } catch (TransportException $error) {
            ensure($error->transport_code === CURL_TIMEOUT_CODE, 'Unexpected cURL timeout code.');
        }
        ensure((hrtime(true) - $start) / 1e9 < 0.45, 'The timeout did not bound local waiting.');
    },
    'http/loopback-never-uses-a-proxy' => static function (LocalServers $local): void {
        // Point every proxy variable at a second local server, and clear the bypass lists, so that only the transport's
        // own proxy settings can keep the request away from the proxy.
        $proxy = 'http://' . $local->proxy_address;
        $settings = ['http_proxy' => $proxy, 'HTTP_PROXY' => $proxy, 'all_proxy' => $proxy, 'ALL_PROXY' => $proxy, 'no_proxy' => null, 'NO_PROXY' => null];
        $saved = [];
        foreach ($settings as $name => $value) {
            $saved[$name] = getenv($name);
            $value === null ? putenv($name) : putenv("$name=$value");
        }
        try {
            $response = $local->client->raw('GET', '/v1/scrapes/proxy-check');
            ensure($response->data()->seen_auth === 'Bearer synthetic-key', 'The API server did not answer.');
        } finally {
            foreach ($saved as $name => $value) {
                $value === false ? putenv($name) : putenv("$name=$value");
            }
        }
        ensure(str_contains((string) file_get_contents($local->log), '/v1/scrapes/proxy-check'), 'The API server has no record of the request.');
        ensure((string) file_get_contents($local->proxy_log) === '', 'The proxy received a request.');
    },
    'http/query-stays-out-of-transport-traces' => static function (): void {
        // The request in the transport frames carries the URL, with the query. The whole trace must not show the query.
        $marker = 'query-marker-3c8e';
        $client = new Client('synthetic-key', base_url: 'http://127.0.0.1:1');
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $client->raw('GET', '/v1/future', query: ['search_query' => $marker], timeout: 1.0);
            throw new RuntimeException('The closed port answered.');
        } catch (TransportException $error) {
            $trace = $error->getTrace();
            ensure(array_filter($trace, static fn (array $frame): bool => ($frame['class'] ?? '') === CurlTransport::class) !== [], 'The trace has no transport frame.');
            foreach (['print_r' => print_r($trace, true), 'var_export' => @var_export($trace, true), 'json_encode' => (string) json_encode($trace), 'getTraceAsString' => $error->getTraceAsString()] as $way => $output) {
                ensure(!str_contains($output, $marker), "$way of the trace shows the query.");
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    },
    'http/headers-stay-out-of-traces' => static function (): void {
        ini_set('zend.exception_ignore_args', '0');
        try {
            $headers = static fn (): array => ['Authorization' => 'Bearer trace-secret'];
            (new CurlTransport())->send(new TransportRequest('GET', 'http://127.0.0.1:1/', $headers, null, 1.0));
            throw new RuntimeException('The closed port answered.');
        } catch (TransportException $error) {
            $frames = array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === CurlTransport::class);
            ensure($frames !== [], 'The trace has no transport frame.');
            ensure(!str_contains(print_r(array_column($frames, 'args'), true), 'trace-secret'), 'The trace shows the API key.');
            ensure(!str_contains($error->getTraceAsString(), 'trace-secret'), 'The trace string shows the API key.');
        }
    },
];

$log = tempnam(sys_get_temp_dir(), 'olostep-php-http-');
$proxy_log = tempnam(sys_get_temp_dir(), 'olostep-php-proxy-');
if ($log === false || $proxy_log === false) {
    throw new RuntimeException('Could not create the local request logs.');
}
$processes = [];
$failed = 1;
try {
    [$processes[], $address] = startServer($log, bin2hex(random_bytes(16)));
    [$processes[], $proxy_address] = startServer($proxy_log, bin2hex(random_bytes(16)));
    file_put_contents($proxy_log, '');
    $client = new Client('synthetic-key', base_url: 'http://' . $address);
    $failed = runChecks($checks, new LocalServers($client, $log, $proxy_address, $proxy_log, $address));
} finally {
    foreach ($processes as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    unlink($log);
    unlink($proxy_log);
}
exit($failed === 0 ? 0 : 1);
