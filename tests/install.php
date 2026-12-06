<?php

declare(strict_types=1);

// Install the package in a new Composer project with Packagist off. Test both loaders in separate PHP processes.
// Set COMPOSER_BINARY to use another Composer command or a composer.phar file.
// Test the process runner with a deadline, a child that writes to stderr, and a failed install.

const PACKAGE = 'olostep/olostep-php';
const VERSION = '0.1.0';
const INSTALL_SECONDS = 300.0;
const PROBE_SECONDS = 60.0;
const KILL_SIGNAL = 9;
const READ_BYTES = 65536;
/** How long the runner waits for output or for the exit before it checks the deadline again, in seconds. */
const POLL_SECONDS = 0.1;
/** Set in a child run that checks only the install, so that the cleanup check does not recurse. */
const CHILD_FLAG = 'OLOSTEP_INSTALL_CHILD';

function ensure(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

function seconds(): float
{
    return hrtime(true) / 1e9;
}

/**
 * Runs a command with standard input closed and standard error merged into standard output, so that no pipe can fill
 * up and block the child. The deadline covers the whole run: the output and the exit of the child. A child that closes
 * its output and keeps running is still stopped. At the deadline, the child is killed and the call throws.
 *
 * @param list<string> $command
 * @param ?array<string,string> $environment null keeps the current environment
 * @return array{int,string} the exit code and the output
 */
function runProcess(array $command, string $directory, float $timeout, ?array $environment = null): array
{
    $descriptors = [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]];
    $process = proc_open($command, $descriptors, $pipes, $directory, $environment);
    ensure(is_resource($process), 'Could not start ' . $command[0]);
    stream_set_blocking($pipes[1], false);
    $output = '';
    $ends = seconds() + $timeout;
    $exit_code = null;
    $timed_out = false;
    while (true) {
        $status = proc_get_status($process);
        if (!$status['running'] && $exit_code === null) {
            // Only the first status after the exit has the exit code.
            $exit_code = $status['exitcode'];
        }
        $open = !feof($pipes[1]);
        if (!$open && $exit_code !== null) {
            break;
        }
        $left = $ends - seconds();
        if ($left <= 0) {
            $timed_out = true;
            proc_terminate($process, KILL_SIGNAL);
            break;
        }
        $wait = min($left, POLL_SECONDS);
        if ($open) {
            $read = [$pipes[1]];
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, 0, (int) ($wait * 1e6)) === false) {
                break;
            }
            $output .= (string) fread($pipes[1], READ_BYTES);
        } else {
            usleep((int) ($wait * 1e6));
        }
    }
    fclose($pipes[1]);
    $closed = proc_close($process);
    ensure(!$timed_out, implode(' ', $command) . " did not finish in $timeout seconds:\n" . $output);
    return [$exit_code ?? $closed, $output];
}

/**
 * @param list<string> $command
 * @return string the output of a command that must succeed
 */
function run(array $command, string $directory, float $timeout): string
{
    [$code, $output] = runProcess($command, $directory, $timeout);
    ensure($code === 0, implode(' ', $command) . " failed:\n" . $output);
    return $output;
}

function removeTree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                removeTree($path . '/' . $entry);
            }
        }
        rmdir($path);
        return;
    }
    if (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

function temporaryDirectory(string $prefix): string
{
    $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
    ensure(mkdir($path), 'Could not create ' . $path);
    return $path;
}

/** @return list<string> */
function composerCommand(): array
{
    $binary = getenv('COMPOSER_BINARY') ?: 'composer';
    return str_ends_with($binary, '.phar') ? [PHP_BINARY, $binary] : [$binary];
}

const PROBE = <<<'PHP'
<?php
declare(strict_types=1);

$package = __DIR__ . '/vendor/olostep/olostep-php';
$loader = match ($argv[1]) {
    'composer' => __DIR__ . '/vendor/autoload.php',
    'standalone' => $package . '/autoload.php',
};
require $loader;

$source = $package . '/src/';
foreach (get_included_files() as $file) {
    if (str_starts_with($file, $source)) {
        throw new RuntimeException("$loader loaded SDK files before the first use.");
    }
}

$types = array_slice($argv, 2);
foreach ($types as $type) {
    $name = 'Olostep\\' . $type;
    $reflection = new ReflectionClass($name);
    if ($reflection->getName() !== $name || $reflection->getFileName() !== $source . $type . '.php') {
        throw new RuntimeException("$loader loaded $name from the wrong file.");
    }
}

$transport = new class implements Olostep\Transport {
    public function send(Olostep\TransportRequest $request): Olostep\TransportResponse
    {
        return new Olostep\TransportResponse(200, [], '{"id":"search_1","created":1,"query":"example","result":{"links":[]}}');
    }
};
$client = new Olostep\Client('install-check-key', transport: $transport);
$response = $client->searches->create(new Olostep\SearchRequest('example'));
if ($response->data()->id !== 'search_1') {
    throw new RuntimeException('The installed client did not return the expected response.');
}
echo "installed\n";
PHP;

/** Installs the package, tests both loaders, and removes the project even if a test fails. */
function installAndProbe(): void
{
    $project = temporaryDirectory('olostep-php-install-');
    try {
        $manifest = [
            'repositories' => [
                ['packagist.org' => false],
                ['type' => 'path', 'url' => dirname(__DIR__), 'options' => ['symlink' => false, 'versions' => [PACKAGE => VERSION]]],
            ],
            'require' => [PACKAGE => VERSION],
        ];
        file_put_contents($project . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        run([...composerCommand(), 'install', '--no-interaction', '--no-progress', '--no-plugins', '--no-scripts'], $project, INSTALL_SECONDS);
        file_put_contents($project . '/probe.php', PROBE);
        $files = glob(dirname(__DIR__) . '/src/*.php') ?: [];
        ensure($files !== [], 'The SDK has no source files.');
        $types = array_map(static fn (string $file): string => basename($file, '.php'), $files);
        foreach (['composer', 'standalone'] as $loader) {
            $output = run([PHP_BINARY, 'probe.php', $loader, ...$types], $project, PROBE_SECONDS);
            ensure(trim($output) === 'installed', "The $loader probe did not finish.");
        }
    } finally {
        removeTree($project);
    }
}

$checks = [];
if (getenv(CHILD_FLAG) !== '1') {
    $checks['install/process-deadline'] = static function (): void {
        $start = seconds();
        try {
            runProcess([PHP_BINARY, '-r', 'sleep(30);'], sys_get_temp_dir(), 1.0);
        } catch (RuntimeException $error) {
            ensure(str_contains($error->getMessage(), 'did not finish'), $error->getMessage());
            ensure(seconds() - $start < 10, 'The deadline did not stop the child.');
            return;
        }
        throw new RuntimeException('A hanging child was not stopped.');
    };
    $checks['install/process-deadline-after-output-closes'] = static function (): void {
        // A child that closes its output and keeps running must not hold the runner past the deadline.
        $start = seconds();
        try {
            runProcess([PHP_BINARY, '-r', 'fclose(STDOUT); fclose(STDERR); sleep(30);'], sys_get_temp_dir(), 1.0);
        } catch (RuntimeException $error) {
            ensure(str_contains($error->getMessage(), 'did not finish'), $error->getMessage());
            ensure(seconds() - $start < 10, 'The deadline did not stop the child.');
            return;
        }
        throw new RuntimeException('A child that closed its output was not stopped.');
    };
    $checks['install/process-exit-code'] = static function (): void {
        [$code, $output] = runProcess([PHP_BINARY, '-r', 'echo "out"; exit(3);'], sys_get_temp_dir(), 30.0);
        ensure($code === 3 && $output === 'out', "Unexpected exit code $code or output.");
    };
    $checks['install/process-drains-both-streams'] = static function (): void {
        // One megabyte on stderr fills a pipe many times over; a runner that reads stdout first would wait forever.
        [$code, $output] = runProcess([PHP_BINARY, '-r', 'fwrite(STDERR, str_repeat("e", 1 << 20)); echo "done";'], sys_get_temp_dir(), 30.0);
        ensure($code === 0 && strlen($output) === (1 << 20) + 4 && str_ends_with($output, 'done'), 'The output was lost.');
    };
    $checks['install/cleanup-after-failure'] = static function (): void {
        $temporary = temporaryDirectory('olostep-php-install-check-');
        try {
            $environment = ['PATH' => (string) getenv('PATH'), 'TMPDIR' => $temporary, CHILD_FLAG => '1', 'COMPOSER_BINARY' => $temporary . '/missing-composer'];
            [$code, $output] = runProcess([PHP_BINARY, __FILE__], __DIR__, PROBE_SECONDS, $environment);
            ensure($code === 1 && str_contains($output, 'FAIL install/psr-4-autoload'), "The failing install did not fail:\n" . $output);
            ensure(array_diff(scandir($temporary) ?: [], ['.', '..']) === [], 'The failing install left its project behind.');
        } finally {
            removeTree($temporary);
        }
    };
}
$checks['install/psr-4-autoload'] = installAndProbe(...);

$failed = 0;
foreach ($checks as $name => $check) {
    try {
        $check();
        echo 'PASS ' . $name . PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        echo 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL;
    }
}
echo count($checks) . ' checks, ' . $failed . ' failures' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
