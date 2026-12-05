<?php

declare(strict_types=1);

// Release metadata: Composer, the license, the version, and the examples.

use Olostep\Client;

const REPOSITORY_URL = 'https://github.com/olostep-api/olostep-php';

$tests = [];
$tests['release/composer-metadata'] = static function (): void {
    $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);
    ok($composer['name'] === 'olostep/olostep-php' && $composer['type'] === 'library' && $composer['license'] === 'MIT');
    ok(is_string($composer['description']) && $composer['description'] !== '' && is_string($composer['homepage']));
    ok($composer['support']['issues'] === REPOSITORY_URL . '/issues' && $composer['support']['source'] === REPOSITORY_URL);
    ok($composer['require']['php'] === '>=8.2', 'PHP 8.2 is the minimum.');
    // Category filters accept integers up to 2^53 - 1, which need 64-bit PHP.
    ok(isset($composer['require']['php-64bit']), 'composer.json must require php-64bit.');
    ok(PHP_INT_SIZE === 8);
    ok($composer['autoload'] === ['psr-4' => ['Olostep\\' => 'src/']]);
    ok(!isset($composer['version']), 'Packagist reads the version from the Git tag.');
};
$tests['release/version-and-license'] = static function (): void {
    ok(Client::VERSION === '0.1.0');
    $license = (string) file_get_contents(__DIR__ . '/../../LICENSE');
    ok(str_starts_with($license, "MIT License\n\nCopyright (c) 2026 Olostep\n\nPermission is hereby granted, free of charge"));
    ok(substr_count($license, "\n") === 21, 'The license text changed.');
};
$tests['release/first-scrape-example-handles-each-error'] = static function (): void {
    $example = (string) file_get_contents(__DIR__ . '/../../examples/first-scrape.php');
    $caught = [];
    preg_match_all('~catch \(([^$)]+)\$~', $example, $matches);
    foreach ($matches[1] as $types) {
        foreach (explode('|', $types) as $type) {
            $caught[] = trim($type);
        }
    }
    foreach (['InvalidArgumentException', 'APIException', 'InvalidResponseException', 'TransportException', 'TransportConfigurationException'] as $class) {
        ok(in_array($class, $caught, true), "examples/first-scrape.php does not catch $class.");
    }
};
$tests['release/undocumented-options-say-where-they-come-from'] = static function (): void {
    foreach ([[Olostep\SearchRequest::class, 'fast_mode']] as [$class, $option]) {
        // Join the lines of the doc comment, so that a note can wrap.
        $doc = (string) preg_replace('~\s*\n\s*\*\s*~', ' ', (string) (new ReflectionMethod($class, '__construct'))->getDocComment());
        $position = strpos($doc, '$' . $option);
        ok($position !== false && str_contains(substr($doc, $position, 400), 'not in the OpenAPI contract'), "$class::$option does not say that the contract lacks it.");
    }
};
$tests['release/failed-items-need-the-failed-filter'] = static function (): void {
    // Without a status filter, the API returns only completed items. Each place that counts failures must say so.
    $doc = (string) preg_replace('~\s*\n\s*\*\s*~', ' ', (string) (new ReflectionMethod(Olostep\BatchItemsQuery::class, '__construct'))->getDocComment());
    ok(str_contains($doc, 'returns only completed items') && str_contains($doc, 'STATUS_FAILED'), 'The status filter doc does not warn about failed items.');
    $root = dirname(__DIR__, 2);
    ok(str_contains((string) file_get_contents($root . '/README.md'), 'Without a status filter, the API returns only completed items'), 'The README does not warn about failed items.');
    ok(str_contains((string) file_get_contents($root . '/examples/resume-batch.php'), 'Without a status filter, the API returns only completed items'), 'The example does not explain the failed filter.');
};
$tests['release/readme-states-serialization-and-dns-limits'] = static function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
    ok(str_contains($readme, 'an `APIResponse`, or a `TransportResponse` throws `LogicException`'), 'The README does not say that responses refuse serialization.');
    ok(str_contains($readme, 'a DNS lookup can block past'), 'The README does not warn about DNS lookups.');
    ok(str_contains($readme, 'An empty or blank query throws'), 'The README does not explain the query rule.');
    ok(str_contains($readme, 'PHP decodes JSON numbers with a fraction as floats'), 'The README does not explain float cursors.');
    ok(str_contains($readme, 'Exception messages that the SDK writes never contain the API key')
        && str_contains($readme, 'the SDK passes that exception\'s message on unchanged'), 'The README does not scope the exception message rule.');
};
$tests['release/extra-is-the-last-request-parameter'] = static function (): void {
    // Every request body takes extra as its last parameter, so positional arguments mean the same in every class.
    $checked = 0;
    foreach (glob(dirname(__DIR__, 2) . '/src/*.php') ?: [] as $file) {
        $class = 'Olostep\\' . basename($file, '.php');
        if (!is_subclass_of($class, Olostep\BodyRequest::class) || !method_exists($class, '__construct')) {
            continue;
        }
        $parameters = (new ReflectionMethod($class, '__construct'))->getParameters();
        $names = array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters);
        if (in_array('extra', $names, true)) {
            ok(end($names) === 'extra', "$class does not take extra last.");
            $checked++;
        }
    }
    ok($checked >= 10, "Only $checked request classes were checked.");
};
$tests['release/batch-items-cursor-doc-states-the-end-rule'] = static function (): void {
    $doc = (string) preg_replace('~\s*\n\s*\*\s*~', ' ', (string) (new ReflectionProperty(Olostep\BatchItemsData::class, 'cursor'))->getDocComment());
    ok(str_contains($doc, 'A page with no items and cursor 0 is the last page'), 'The cursor doc does not state the end rule.');
};
$tests['release/shipped-files-hold-no-work-history'] = static function (): void {
    $root = dirname(__DIR__, 2);
    $files = [$root . '/README.md', ...glob($root . '/src/*.php'), ...glob($root . '/examples/*.php'), ...glob($root . '/tests/*.php'), ...glob($root . '/tests/unit/*.php')];
    foreach ($files as $path) {
        // The words of this check are split, so that the check does not find itself.
        foreach (['re' . 'view', 'fin' . 'ding'] as $word) {
            ok(preg_match('~\b' . $word . '~i', (string) file_get_contents($path)) !== 1, basename($path) . " mentions $word.");
        }
    }
};

return $tests;
