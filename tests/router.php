<?php

declare(strict_types=1);

// The local HTTP server of tests/http.php. It returns synthetic data only.
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/__ready') {
    echo getenv('OLOSTEP_TEST_TOKEN');
    return;
}
$log = getenv('OLOSTEP_TEST_LOG');
if (is_string($log) && $log !== '') {
    file_put_contents($log, $path . "\n", FILE_APPEND);
}
header('Content-Type: application/json');
header('X-Local-Test: first', false);
header('X-Local-Test: second', false);
match ($path) {
    '/v1/scrapes/redirect' => (static function (): void {
        header('Location: /v1/scrapes/redirect-target', true, 307);
        echo '{"redirect":true}';
    })(),
    '/v1/scrapes/unavailable' => (static function (): void {
        http_response_code(503);
        echo '{"error":{"code":"temporarily_unavailable","message":"synthetic-private-body"}}';
    })(),
    '/v1/scrapes/slow' => (static function (): void {
        usleep(500_000);
        echo '{"id":"slow"}';
    })(),
    '/v1/head' => header('Content-Length: 10'),
    // A JSON body of exactly "bytes" bytes (10 at least), with the status in "status".
    '/v1/large' => (static function (): void {
        http_response_code((int) ($_GET['status'] ?? 200));
        echo '{"pad":"' . str_repeat('x', max(0, (int) ($_GET['bytes'] ?? 0) - 10)) . '"}';
    })(),
    // Answers 417 to "Expect: 100-continue", so a client that sends it must either fail or send the body again.
    '/v1/expect' => isset($_SERVER['HTTP_EXPECT']) ? http_response_code(417) : print(json_encode([
        'seen_expect' => null,
        'seen_length' => strlen((string) file_get_contents('php://input')),
    ])),
    '/v1/batches/local/cancel' => print(json_encode([
        'total_count' => 1,
        'done_count' => 0,
        'in_flight_count' => 0,
        'canceled_count' => 1,
        'seen_method' => $_SERVER['REQUEST_METHOD'],
        'seen_content_length' => $_SERVER['CONTENT_LENGTH'] ?? null,
        'seen_content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
        'seen_body' => file_get_contents('php://input'),
    ])),
    '/v1/echo' => print(json_encode([
        'seen_method' => $_SERVER['REQUEST_METHOD'],
        'seen_content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
        'seen_body' => file_get_contents('php://input'),
    ])),
    default => print(json_encode([
        'id' => 'local',
        'object' => 'scrape',
        'created' => 1,
        'url' => 'https://example.com',
        'retrieve_id' => 'local',
        'result' => ['markdown_content' => 'local synthetic content'],
        'seen_method' => $_SERVER['REQUEST_METHOD'],
        'seen_auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
        'seen_protocol' => $_SERVER['SERVER_PROTOCOL'] ?? null,
    ])),
};
