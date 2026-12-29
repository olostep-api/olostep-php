<?php

declare(strict_types=1);

// Unit tests with saved responses only. Each file in tests/unit/ returns its group of tests.

require __DIR__ . '/support.php';

/** @return array<string,callable(): void> the tests of one file, loaded in their own scope */
function testFile(string $path): array
{
    return require $path;
}

$files = glob(__DIR__ . '/unit/*.php') ?: [];
sort($files, SORT_STRING);
ok($files !== [], 'No unit test files found under tests/unit/.');

$tests = [];
foreach ($files as $path) {
    foreach (testFile($path) as $name => $test) {
        ok(!isset($tests[$name]), 'Duplicate test ' . $name);
        $tests[$name] = $test;
    }
}
exit(runTests($tests));
