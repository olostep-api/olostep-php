<?php

declare(strict_types=1);

// Unit tests with saved responses only. Each file in tests/unit/ returns its group of tests.

require __DIR__ . '/support.php';

const TEST_GROUPS = ['wire', 'responses', 'client', 'diagnostics', 'requests', 'search', 'pagination', 'polling', 'release'];

/** @return array<string,callable(): void> the tests of one group, loaded in their own scope */
function testGroup(string $group): array
{
    return require __DIR__ . '/unit/' . $group . '.php';
}

$tests = [];
foreach (TEST_GROUPS as $group) {
    foreach (testGroup($group) as $name => $test) {
        ok(!isset($tests[$name]), 'Duplicate test ' . $name);
        $tests[$name] = $test;
    }
}
exit(runTests($tests));
