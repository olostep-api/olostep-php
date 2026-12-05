<?php

declare(strict_types=1);

// Waits: completion, the deadline, cancellation, and the order in which a wait stops.

use Olostep\{APIException, CancellationToken, Client, JobStatus, PollingException, PollingStopReason, TransportException, TransportRequest};

/** A read that runs the action, as if it happened while the request was in flight, then gives the answer. */
function duringRead(callable $action, Olostep\TransportResponse|Throwable $answer): Closure
{
    return static function (TransportRequest $request) use ($action, $answer): Olostep\TransportResponse|Throwable {
        $action($request);
        return $answer;
    };
}

$tests = [];
$tests['wait/existing-job-completion-and-shrinking-budget'] = static function (): void {
    $clock = new FakeClock();
    $t = new FakeTransport([valid('batch', ['status' => 'in_progress']), valid('batch', ['status' => 'completed'])]);
    $c = new Client('key', transport: $t, clock: $clock);
    $r = $c->batches->wait('b', deadline: 5, interval: 1);
    ok($r->data()->status === JobStatus::COMPLETED && $t->calls[0]->timeout === 5.0 && $t->calls[1]->timeout === 4.0);
    foreach ($t->calls as $call) {
        ok($call->method === 'GET' && str_ends_with($call->url, '/v1/batches/b'));
    }
};
$tests['wait/unknown-status-and-deadline-stop'] = static function (): void {
    $t = new FakeTransport([valid('crawl', ['status' => 'brand_new_state'])]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: new FakeClock()))->crawls->wait('c'));
    ok($e->reason === PollingStopReason::UnknownStatus && $e->last_response?->data()->status === 'brand_new_state' && count($t->calls) === 1);
    $t = new FakeTransport([valid('batch')]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: new FakeClock()))->batches->wait('b', deadline: 1, interval: 2));
    ok($e->reason === PollingStopReason::Deadline && count($t->calls) === 1 && str_contains($e->getMessage(), 'not cancelled'));
    throws(InvalidArgumentException::class, fn () => (new Client('key', transport: $t))->batches->wait('b', deadline: 1e308));
};
$tests['wait/deadline-during-a-read-is-a-deadline'] = static function (): void {
    // cURL stops the read at the remaining budget and reports a timeout. The wait reports the deadline, as between reads.
    $clock = new FakeClock();
    $timeout = new TransportException(28);
    $t = new FakeTransport([
        valid('batch'),
        duringRead(static function (TransportRequest $request) use ($clock): void {
            $clock->time += $request->timeout;
        }, $timeout),
    ]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 3, interval: 1));
    ok($e->reason === PollingStopReason::Deadline && $e->getPrevious() === $timeout, 'The deadline was reported as ' . $e->reason->value);
    ok($e->last_response?->data()->status === 'in_progress' && count($t->calls) === 2 && $t->calls[1]->timeout === 2.0);
};
$tests['wait/one-clock-reading-per-read'] = static function (): void {
    // Each clock reading takes 0.6 seconds. Two readings before a read could cross the deadline and give the read a
    // negative timeout; one reading gives it the 0.4 seconds that are left.
    $clock = new FakeClock();
    $clock->tick_on_read = 0.6;
    $t = new FakeTransport([valid('batch')]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 1, interval: 1));
    ok($e->reason === PollingStopReason::Deadline && count($t->calls) === 1, 'The wait ended with ' . $e->getMessage());
    ok(abs($t->calls[0]->timeout - 0.4) < 1e-9, 'Unexpected read timeout ' . $t->calls[0]->timeout);
};
$tests['wait/transport-failure-before-the-deadline-is-thrown'] = static function (): void {
    $failure = new TransportException(7);
    $t = new FakeTransport([valid('batch'), $failure]);
    $e = throws(TransportException::class, fn () => (new Client('key', transport: $t, clock: new FakeClock()))->batches->wait('b', deadline: 10, interval: 1));
    ok($e === $failure && count($t->calls) === 2);
    // An API error is never turned into a deadline, also when it arrives after the deadline.
    $clock = new FakeClock();
    $t = new FakeTransport([duringRead(static function () use ($clock): void {
        $clock->time += 10;
    }, response('{}', 404))]);
    throws(APIException::class, fn () => (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 1));
};
$tests['wait/completed-wins-at-the-deadline'] = static function (): void {
    $clock = new FakeClock();
    $token = new CancellationToken();
    $t = new FakeTransport([duringRead(static function () use ($clock, $token): void {
        $clock->time += 10;
        $token->cancel();
    }, valid('batch', ['status' => 'completed']))]);
    $r = (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 1, cancellation: $token);
    ok($r->data()->status === JobStatus::COMPLETED);
};
$tests['wait/cancellation-before-and-between-reads'] = static function (): void {
    $token = new CancellationToken();
    $token->cancel();
    $t = new FakeTransport([]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: new FakeClock()))->batches->wait('b', cancellation: $token));
    ok($e->reason === PollingStopReason::Cancelled && $t->calls === []);
    $token = new CancellationToken();
    $clock = new FakeClock();
    $clock->on_sleep = $token->cancel(...);
    $t = new FakeTransport([valid('crawl')]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: $clock))->crawls->wait('c', interval: 5, cancellation: $token));
    ok($e->reason === PollingStopReason::Cancelled && count($t->calls) === 1 && $e->last_response !== null);
    // The pause stops at the first check after cancel(), not after the whole interval.
    ok(count($clock->sleeps) === 1 && $clock->time < 1, 'The pause did not stop early: ' . $clock->time);
};
$tests['wait/cancellation-during-a-read-wins-over-the-deadline'] = static function (): void {
    $clock = new FakeClock();
    $token = new CancellationToken();
    $cancel = static function () use ($clock, $token): void {
        $clock->time += 10;
        $token->cancel();
    };
    $t = new FakeTransport([duringRead($cancel, valid('batch'))]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 1, cancellation: $token));
    ok($e->reason === PollingStopReason::Cancelled && $e->last_response?->data()->status === 'in_progress' && count($t->calls) === 1);
    $clock = new FakeClock();
    $token = new CancellationToken();
    $failure = new TransportException(42);
    $t = new FakeTransport([duringRead(static fn () => $token->cancel(), $failure)]);
    $e = throws(PollingException::class, fn () => (new Client('key', transport: $t, clock: $clock))->batches->wait('b', deadline: 100, cancellation: $token));
    ok($e->reason === PollingStopReason::Cancelled && $e->getPrevious() === $failure && $e->last_response === null);
};

return $tests;
