<?php

declare(strict_types=1);

// The client: configuration, the base URL, credentials in dumps and traces, and raw requests.

use Olostep\{APIException, Client, TransportException};

$tests = [];
$tests['client/key-stays-out-of-dumps-after-a-call'] = static function (): void {
    $key = 'secret-key-value';
    $transport = new FakeTransport([valid('scrape')]);
    $client = new Client($key, transport: $transport);
    $client->scrapes->get('s');
    ok($transport->calls[0]->headers()['Authorization'] === 'Bearer ' . $key, 'The request did not carry the key.');
    $dumps = [
        'var_export' => static fn (mixed $value) => @var_export($value),
        'print_r' => static fn (mixed $value) => print_r($value),
        'var_dump' => static fn (mixed $value) => var_dump($value),
        'json_encode' => static fn (mixed $value) => print(json_encode($value)),
    ];
    // The client, the transport that it holds, a resource that holds the client, and a recorded request.
    foreach ([$client, $transport, $client->scrapes, $transport->calls[0]] as $subject) {
        foreach ($dumps as $name => $dump) {
            ob_start();
            $dump($subject);
            ok(!str_contains((string) ob_get_clean(), $key), $name . ' of ' . get_class($subject) . ' shows the API key.');
        }
        throws(LogicException::class, fn () => serialize($subject));
    }
};
$tests['client/key-stays-out-of-traces'] = static function (): void {
    $key = 'secret-key-value';
    ini_set('zend.exception_ignore_args', '0');
    $error = throws(InvalidArgumentException::class, fn () => new Client($key, timeout: -1));
    // Only the SDK's own frames count: the test's closure holds the key itself.
    $frames = array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Client::class);
    ok($frames !== [], 'The trace has no client frame.');
    foreach ($frames as $frame) {
        ok(!str_contains(print_r($frame['args'] ?? [], true), $key), 'A stack trace shows the API key.');
    }
    $transport = new FakeTransport([new TransportException(7)]);
    $error = throws(TransportException::class, fn () => (new Client($key, transport: $transport))->scrapes->get('s'));
    ok(!str_contains(print_r($error->getTrace(), true), $key), 'A transport error trace shows the API key.');
};
$tests['config/environment-and-explicit-key'] = static function (): void {
    $old = getenv(Client::API_KEY_ENVIRONMENT_VARIABLE);
    try {
        putenv(Client::API_KEY_ENVIRONMENT_VARIABLE . '=environment-key');
        $t = new FakeTransport([valid('scrape'), valid('scrape')]);
        (new Client(transport: $t))->scrapes->get('s');
        (new Client('explicit-key', transport: $t))->scrapes->get('s');
        ok($t->calls[0]->headers()['Authorization'] === 'Bearer environment-key');
        ok($t->calls[1]->headers()['Authorization'] === 'Bearer explicit-key');
        ok($t->calls[0]->headers()['User-Agent'] === 'olostep-php/0.1.0' && Client::VERSION === '0.1.0');
        throws(InvalidArgumentException::class, fn () => new Client(''));
    } finally {
        $old === false ? putenv(Client::API_KEY_ENVIRONMENT_VARIABLE) : putenv(Client::API_KEY_ENVIRONMENT_VARIABLE . '=' . $old);
    }
};
$tests['config/key-from-the-env-array'] = static function (): void {
    // Some dotenv loaders fill $_ENV and do not call putenv(). The order is the explicit key, getenv(), then $_ENV.
    $name = Client::API_KEY_ENVIRONMENT_VARIABLE;
    $old = getenv($name);
    $had_env = array_key_exists($name, $_ENV);
    $old_env = $_ENV[$name] ?? null;
    try {
        putenv($name);
        $_ENV[$name] = 'dotenv-key';
        $t = new FakeTransport([valid('scrape'), valid('scrape'), valid('scrape')]);
        (new Client(transport: $t))->scrapes->get('s');
        (new Client('explicit-key', transport: $t))->scrapes->get('s');
        putenv($name . '=environment-key');
        (new Client(transport: $t))->scrapes->get('s');
        ok($t->calls[0]->headers()['Authorization'] === 'Bearer dotenv-key', 'The client did not read $_ENV.');
        ok($t->calls[1]->headers()['Authorization'] === 'Bearer explicit-key', 'The explicit key must come first.');
        ok($t->calls[2]->headers()['Authorization'] === 'Bearer environment-key', 'getenv() must come before $_ENV.');
        putenv($name);
        foreach (['', "dotenv\nkey", ['dotenv-key'], 7] as $value) {
            $_ENV[$name] = $value;
            throws(InvalidArgumentException::class, fn () => new Client(transport: $t));
        }
        unset($_ENV[$name]);
        throws(InvalidArgumentException::class, fn () => new Client(transport: $t));
    } finally {
        $old === false ? putenv($name) : putenv($name . '=' . $old);
        if ($had_env) {
            $_ENV[$name] = $old_env;
        } else {
            unset($_ENV[$name]);
        }
    }
};
$tests['config/origin-and-timeout-validation'] = static function (): void {
    foreach (['http://example.com', 'https://user:password@example.com', 'https://example.com?q=1', 'https://example.com#x', 'https://example.com/v1', 'file:///tmp/x', "https://example.com\n"] as $url) {
        throws(InvalidArgumentException::class, fn () => new Client('key', base_url: $url));
    }
    foreach ([0, -1, INF, NAN, 1e308, Client::MAX_SECONDS + 1] as $timeout) {
        throws(InvalidArgumentException::class, fn () => new Client('key', timeout: $timeout));
    }
    $c = new Client('key', transport: new FakeTransport([]));
    throws(InvalidArgumentException::class, fn () => $c->raw('GET', '/v1/x', timeout: 1e308));
};
$tests['config/plain-http-only-for-loopback-addresses'] = static function (): void {
    // A name, also localhost, goes wherever DNS sends it, so it never gets plain HTTP.
    foreach (['http://localhost:8080', 'http://LOCALHOST', 'http://localhost.', 'http://127.0.0.1.nip.io', 'http://[::2]', 'http://[::ffff:8.8.8.8]', 'http://0x7f.0.0.1'] as $url) {
        throws(InvalidArgumentException::class, fn () => new Client('key', base_url: $url));
    }
    foreach (['http://127.0.0.1:8080', 'http://127.1.2.3', 'http://[::1]:8080', 'http://[0:0:0:0:0:0:0:1]', 'https://localhost', 'https://example.com/'] as $url) {
        new Client('key', base_url: $url);
    }
};
$tests['raw/same-origin-guard-and-future-fields'] = static function (): void {
    $t = new FakeTransport([response('{"future":true}'), response('')]);
    $c = new Client('key', transport: $t);
    foreach (['https://evil.invalid/a', '//evil.invalid/a', '/a/../b', '/a/%2e%2e/b', '/a/%252e%252e/b', '/a?x=y', '/a#x', '/a\\b', '/%2f%2fevil.invalid'] as $path) {
        throws(InvalidArgumentException::class, fn () => $c->raw('GET', $path));
    }
    throws(InvalidArgumentException::class, fn () => $c->raw('TRACE', '/v1/future'));
    throws(InvalidArgumentException::class, fn () => $c->raw('HEAD', '/v1/future', body: []));
    ok(count($t->calls) === 0);
    $result = $c->raw('POST', '/v1/future', body: ['future' => 0]);
    ok($result->data()->future === true && $t->calls[0]->url === 'https://api.olostep.com/v1/future');
    ok($c->raw('HEAD', '/v1/future')->data() === null && $t->calls[1]->body() === null);
};
$tests['raw/query-lists-repeat-and-maps-are-refused'] = static function (): void {
    $t = new FakeTransport([response('{}')]);
    $c = new Client('key', transport: $t);
    foreach ([['filter' => ['name' => 'Ada']], ['filter' => [1 => 'a', 2 => 'b']], ['filter' => [['nested']]]] as $query) {
        throws(InvalidArgumentException::class, fn () => $c->raw('GET', '/v1/future', query: $query));
    }
    ok($t->calls === []);
    $c->raw('GET', '/v1/future', query: ['formats' => ['html', 'markdown'], 'flag' => false, 'cursor' => 0, 'skip' => null]);
    ok(pairs($t->calls[0]->url) === [['cursor', '0'], ['flag', 'false'], ['formats', 'html'], ['formats', 'markdown']], 'Unexpected query: ' . $t->calls[0]->url);
};
$tests['transport/error-is-not-replayed'] = static function (): void {
    $t = new FakeTransport([new TransportException(28)]);
    throws(TransportException::class, fn () => (new Client('key', transport: $t))->scrapes->create(new Olostep\ScrapeRequest('https://example.com')));
    ok(count($t->calls) === 1);
};

$tests['client/raw-without-json-decoding'] = static function (): void {
    $t = new FakeTransport([response('not json'), response('{"error":{"code":"busy"}}', 503), response('{"a":1}')]);
    $c = new Client('key', transport: $t);
    ok($c->raw('GET', '/v1/x', decode_json: false)->data() === 'not json');
    // An error body is still parsed for its code.
    $error = throws(APIException::class, fn () => $c->raw('GET', '/v1/x', decode_json: false));
    ok($error instanceof APIException && $error->apiCode() === 'busy' && $error->data() instanceof stdClass);
    ok($c->raw('GET', '/v1/x', decode_json: false)->data() === '{"a":1}');
    // A successful body is not parsed: parsing these 2 million numbers would need about 32 MiB.
    $large = '[' . str_repeat('0,', 2_000_000) . '0]';
    $t = new FakeTransport([response($large)]);
    $c = new Client('key', transport: $t);
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    ok($c->raw('GET', '/v1/x', decode_json: false)->data() === $large);
    ok(memory_get_peak_usage() - $before < 8 * 1024 * 1024, 'A successful raw body was parsed.');
};

return $tests;
