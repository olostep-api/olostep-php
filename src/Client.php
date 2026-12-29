<?php

declare(strict_types=1);

namespace Olostep;

/** The client for the Olostep API. It is synchronous, and it never retries a request on its own. */
final class Client
{
    /** The SDK version. The User-Agent header sends it as olostep-php/VERSION. */
    public const VERSION = '0.1.0';
    /** The API origin that the client uses when the constructor gets no base_url. */
    public const DEFAULT_BASE_URL = 'https://api.olostep.com';
    /** The time limit of one HTTP exchange when the constructor gets no timeout, in seconds. */
    public const DEFAULT_TIMEOUT = 90.0;
    /** The longest timeout, wait, or poll interval that the client accepts, in seconds. */
    public const MAX_SECONDS = 86_400.0;
    /** The environment variable that holds the API key when the constructor gets no key. */
    public const API_KEY_ENVIRONMENT_VARIABLE = 'OLOSTEP_API_KEY';
    /** The HTTP header name for idempotent write requests. */
    public const HEADER_IDEMPOTENCY_KEY = 'Idempotency-Key';

    private const USER_AGENT = 'olostep-php/' . self::VERSION;
    private const JSON_MEDIA_TYPE = 'application/json';
    private const RETRIEVE_PATH = '/v1/retrieve';
    /** The longest pause between two checks of a cancellation token while a wait sleeps, in seconds. */
    private const CANCELLATION_CHECK_SECONDS = 0.1;
    private const UNSAFE_KEY_CHARACTERS = '/[\x00-\x20\x7f]/';
    private const VALID_HEADER_NAME = '/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/';
    private const UNSAFE_HEADER_CHARACTERS = '/[\r\n\x00]/';
    private const RESERVED_HEADERS = ['authorization', 'proxy-authorization', 'host'];
    private const MANAGED_HEADERS = ['accept', 'user-agent', 'content-type'];
    private const UNSAFE_PATH_CHARACTERS = '/[\x00-\x20\x7f?#\\\\]/';
    private const UNSAFE_DECODED_PATH_CHARACTERS = '/[\x00-\x20\x7f?#\\\\%]/';
    private const DOT_SEGMENT = '~(?:^|/)\.{1,2}(?:/|$)~';
    private const STATUS_OK = 200;
    private const STATUS_MULTIPLE_CHOICES = 300;

    /** Returns the Authorization header. A closure keeps the API key out of var_export(), print_r(), and serialize(). */
    private readonly \Closure $authorization;
    private readonly string $base_url;
    /** Calls Transport::send(). A closure keeps the transport, and anything it records, out of var_export(). */
    private readonly \Closure $send;
    private readonly Clock $clock;
    /** Scrapes: POST /v1/scrapes and GET /v1/scrapes/{id}. */
    public readonly Scrapes $scrapes;
    /** Batches: create, read, update metadata, list items, cancel, and wait. */
    public readonly Batches $batches;
    /** Crawls: create, read, list pages, and wait. */
    public readonly Crawls $crawls;
    /** Maps: POST /v1/maps and GET /v1/maps/{id}. */
    public readonly Maps $maps;
    /** Answers: POST /v1/answers and GET /v1/answers/{id}. */
    public readonly Answers $answers;
    /** Searches: POST /v1/searches and GET /v1/searches/{id}. */
    public readonly Searches $searches;

    /**
     * Creates a client. It sends nothing until you call a method.
     *
     * @param ?string $api_key the API key; null reads OLOSTEP_API_KEY
     * @param string $base_url an HTTPS origin; plain HTTP only on a loopback IP address, such as http://127.0.0.1:8080
     * @param float $timeout seconds for each HTTP exchange, at most MAX_SECONDS
     * @param ?Transport $transport sends the requests; null uses CurlTransport
     * @param ?Clock $clock measures waits; null uses SystemClock
     * @throws \InvalidArgumentException when the key, the base URL, or the timeout is invalid
     */
    public function __construct(
        #[\SensitiveParameter] ?string $api_key = null,
        #[\SensitiveParameter] string $base_url = self::DEFAULT_BASE_URL,
        public readonly float $timeout = self::DEFAULT_TIMEOUT,
        ?Transport $transport = null,
        ?Clock $clock = null,
    ) {
        $authorization = 'Bearer ' . self::apiKey($api_key);
        self::checkSeconds($timeout, 'timeout');
        $this->authorization = static fn (): string => $authorization;
        $this->base_url = Origin::parse($base_url);
        $this->send = ($transport ?? new CurlTransport())->send(...);
        $this->clock = $clock ?? new SystemClock();
        $this->scrapes = new Scrapes($this);
        $this->batches = new Batches($this);
        $this->crawls = new Crawls($this);
        $this->maps = new Maps($this);
        $this->answers = new Answers($this);
        $this->searches = new Searches($this);
    }

    /** @return array<string,mixed> the client for var_dump() and print_r(), with the API key redacted */
    public function __debugInfo(): array
    {
        return ['base_url' => $this->base_url, 'timeout' => $this->timeout, 'api_key' => '[REDACTED]'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new \LogicException('An Olostep client holds an API key and cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('An Olostep client cannot be unserialized.');
    }

    private static function apiKey(#[\SensitiveParameter] ?string $configured): string
    {
        $key = $configured ?? getenv(self::API_KEY_ENVIRONMENT_VARIABLE);
        if ($key === false) {
            // Some dotenv loaders fill $_ENV and do not call putenv(), so getenv() does not see the key.
            $key = $_ENV[self::API_KEY_ENVIRONMENT_VARIABLE] ?? null;
        }
        if (!is_string($key) || $key === '' || preg_match(self::UNSAFE_KEY_CHARACTERS, $key) === 1) {
            throw new \InvalidArgumentException('Set an API key explicitly or in ' . self::API_KEY_ENVIRONMENT_VARIABLE . '.');
        }
        return $key;
    }

    private static function checkSeconds(float $value, string $name): void
    {
        if (!is_finite($value) || $value <= 0 || $value > self::MAX_SECONDS) {
            throw new \InvalidArgumentException(sprintf('%s must be more than 0 and at most %d seconds.', $name, (int) self::MAX_SECONDS));
        }
    }

    private static function checkPath(#[\SensitiveParameter] string $path): void
    {
        $decoded = rawurldecode($path);
        $absolute = str_starts_with($path, '/') && !str_starts_with($path, '//');
        $plain = preg_match(self::UNSAFE_PATH_CHARACTERS, $path) !== 1 && preg_match(self::UNSAFE_DECODED_PATH_CHARACTERS, $decoded) !== 1;
        $no_traversal = !str_contains($decoded, '//') && preg_match(self::DOT_SEGMENT, $decoded) !== 1;
        if (!$absolute || !$plain || !$no_traversal) {
            throw new \InvalidArgumentException('Use a same-origin absolute path without a query, fragment, or traversal.');
        }
    }

    /** Takes only whether there is a body, so that a stack trace of the error never holds the body. */
    private static function checkMethod(string $method, bool $has_body): void
    {
        if (!in_array($method, Method::ALL, true)) {
            throw new \InvalidArgumentException('Unsupported HTTP method.');
        }
        if ($method === Method::HEAD && $has_body) {
            throw new \InvalidArgumentException('A HEAD request cannot have a body.');
        }
    }

    /** @param array<array-key,mixed> $query scalars or lists of scalars; null leaves a parameter out */
    private static function query(#[\SensitiveParameter] array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (is_array($value) && !array_is_list($value)) {
                throw new \InvalidArgumentException('Query values must be scalars or lists of scalars, not associative arrays.');
            }
            foreach (is_array($value) ? $value : [$value] as $item) {
                if (!is_scalar($item)) {
                    throw new \InvalidArgumentException('Query values must be scalars or lists of scalars.');
                }
                $encoded = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
                $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode($encoded);
            }
        }
        return implode('&', $pairs);
    }

    private static function encode(#[\SensitiveParameter] mixed $body): ?string
    {
        if ($body === null) {
            return null;
        }
        if ($body instanceof BodyRequest) {
            // Checked here, not inside json_encode(), whose stack frame would hold the request.
            $body->checkExtraFields();
        }
        try {
            return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (\JsonException $error) {
            // A new exception: the trace of the original one holds the body as an argument of json_encode().
            throw new RequestEncodingException(new \JsonException($error->getMessage(), $error->getCode()));
        } catch (\Throwable $error) { // @phpstan-ignore catch.neverThrown (jsonSerialize() inside the body can throw)
            // For example a BodyRequest inside an array body whose jsonSerialize() refuses its extra fields. A new
            // exception without the original one, whose trace holds the body as an argument of json_encode().
            throw new \InvalidArgumentException($error->getMessage());
        }
    }

    /**
     * Checks optional caller headers and refuses reserved headers (Authorization, Proxy-Authorization, Host) or control characters.
     *
     * @param ?array<array-key,mixed> $headers
     * @return array<string,string>
     */
    private static function checkHeaders(#[\SensitiveParameter] ?array $headers): array
    {
        if ($headers === null) {
            return [];
        }
        $normalized = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || preg_match(self::VALID_HEADER_NAME, $name) !== 1 || !is_string($value) || trim($value) === '') {
                throw new \InvalidArgumentException('Request headers must map valid HTTP header token names to non-blank string values.');
            }
            if (preg_match(self::UNSAFE_HEADER_CHARACTERS, $value) === 1) {
                throw new \InvalidArgumentException('Request headers must not contain CR, LF, or NUL bytes.');
            }
            $lower = strtolower($name);
            if (in_array($lower, self::RESERVED_HEADERS, true)) {
                throw new \InvalidArgumentException('Reserved request header cannot be overridden.');
            }
            if (in_array($lower, self::MANAGED_HEADERS, true)) {
                continue;
            }
            $normalized[$name] = $value;
        }
        return $normalized;
    }

    /**
     * @param array<string,string> $extra_headers
     * @return \Closure(): array<string,string> builds the headers of one request when the transport asks for them
     */
    private function headers(bool $has_body, array $extra_headers = []): \Closure
    {
        $authorization = $this->authorization;
        return static function () use ($authorization, $has_body, $extra_headers): array {
            $headers = $extra_headers;
            $headers['Authorization'] = $authorization();
            $headers['Accept'] = self::JSON_MEDIA_TYPE;
            $headers['User-Agent'] = self::USER_AGENT;
            if ($has_body) {
                $headers['Content-Type'] = self::JSON_MEDIA_TYPE;
            }
            return $headers;
        };
    }

    /**
     * Sends a request to an endpoint that the resource methods do not cover. path is an absolute path on the client's
     * origin. There are no redirects and no retries.
     *
     * @param array<string,mixed> $query scalars or lists of scalars; a list repeats the key; null leaves a parameter out
     * @param ?array<string,string> $headers optional extra headers such as Idempotency-Key; reserved headers are refused
     * @return APIResponse<mixed> decoded JSON, or the body string when decode_json is false
     * @throws \InvalidArgumentException for an unsafe path, an unsupported method, a body on HEAD, a reserved header,
     *     or an associative array as a query value
     * @throws RequestEncodingException when the body cannot be encoded as JSON
     * @throws APIException for a status outside 200 to 299
     * @throws InvalidResponseException when decode_json is true and a successful body is not JSON
     * @throws TransportException when the HTTP exchange fails
     */
    public function raw(string $method, #[\SensitiveParameter] string $path, #[\SensitiveParameter] array $query = [], #[\SensitiveParameter] mixed $body = null, ?float $timeout = null, bool $decode_json = true, #[\SensitiveParameter] ?array $headers = null): APIResponse
    {
        $method = strtoupper($method);
        self::checkMethod($method, $body !== null);
        self::checkPath($path);
        $extra_headers = self::checkHeaders($headers);
        $request_timeout = $timeout ?? $this->timeout;
        self::checkSeconds($request_timeout, 'timeout');
        $query_string = self::query($query);
        $url = $this->base_url . $path . ($query_string === '' ? '' : '?' . $query_string);
        $encoded = self::encode($body);
        $request = new TransportRequest($method, $url, $this->headers($encoded !== null, $extra_headers), $encoded, $request_timeout);
        return self::decode(($this->send)($request), $decode_json);
    }

    /** @return APIResponse<mixed> */
    private static function decode(TransportResponse $response, bool $decode_json): APIResponse
    {
        $body = $response->body();
        $failed = $response->status < self::STATUS_OK || $response->status >= self::STATUS_MULTIPLE_CHOICES;
        $data = null;
        $json_error = null;
        // A successful body is parsed only when the caller wants JSON. An error body is always parsed for its code.
        if ($body !== '' && ($decode_json || $failed)) {
            try {
                $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                // A new exception: the trace of the original one holds the body as an argument of json_decode().
                $json_error = new \JsonException($error->getMessage(), $error->getCode());
            }
        }
        if ($failed) {
            $code = $data instanceof \stdClass ? ($data->error->code ?? $data->code ?? null) : null;
            throw new APIException($response->status, is_string($code) ? $code : null, $response->headers, $body, $data);
        }
        if ($decode_json && $json_error !== null) {
            throw new InvalidResponseException($response->status, $response->headers, $body, $json_error);
        }
        return new APIResponse($decode_json ? $data : $body, $response->status, $response->headers, $body);
    }

    /**
     * Sends a request and reads a JSON object into a typed model. The resource classes call this method; applications
     * use the resource methods or raw().
     *
     * @internal
     * @template T of ResourceData
     * @param class-string<T> $model
     * @param array<string,mixed> $query scalars or lists of scalars; null leaves a parameter out
     * @param ?array<string,string> $headers optional extra headers such as Idempotency-Key
     * @return APIResponse<T>
     * @throws InvalidResponseException when the body is not a JSON object or breaks the API contract of the model
     */
    public function request(string $method, string $path, string $model, #[\SensitiveParameter] array $query = [], #[\SensitiveParameter] ?BodyRequest $body = null, ?float $timeout = null, #[\SensitiveParameter] ?array $headers = null): APIResponse
    {
        if (!is_subclass_of($model, ResourceData::class)) {
            throw new \InvalidArgumentException('The model must extend ResourceData.');
        }
        $response = $this->raw($method, $path, $query, $body, $timeout, headers: $headers);
        $object = $response->data();
        if (!$object instanceof \stdClass) {
            throw new InvalidResponseException($response->status, $response->headers, $response->rawBody());
        }
        try {
            $data = new $model($object);
        } catch (MalformedFieldException $error) {
            throw new InvalidResponseException($response->status, $response->headers, $response->rawBody(), $error);
        }
        return new APIResponse($data, $response->status, $response->headers, $response->rawBody());
    }

    /**
     * Reads stored content by its retrieve ID: GET /v1/retrieve.
     *
     * @return APIResponse<RetrieveData>
     */
    public function retrieve(#[\SensitiveParameter] RetrieveQuery $query): APIResponse
    {
        return $this->request(Method::GET, self::RETRIEVE_PATH, RetrieveData::class, $query->toArray());
    }

    /**
     * Reads an existing job until it completes. It sends only GET requests, and a local stop never cancels the job.
     *
     * After each read, a completed status returns the response, also when the deadline passed or the token was
     * cancelled during that read. Otherwise the wait stops in this order: a cancellation, then the deadline, then a
     * transport failure, then a status other than in_progress. A TransportException from a read that ends after a
     * cancellation or at the deadline becomes a PollingException with that reason, and the transport error is its
     * previous exception. So a deadline is reported the same way whether it ends during a read or between reads.
     * APIException and InvalidResponseException are thrown as they are.
     *
     * @internal Use Batches::wait() or Crawls::wait().
     * @template T of JobData
     * @param callable(float): APIResponse<T> $get reads the job with the given timeout
     * @return APIResponse<T>
     * @throws PollingException when the wait stops before the job completes
     */
    public function waitFor(callable $get, float $deadline, float $interval, ?CancellationToken $cancellation = null): APIResponse
    {
        self::checkSeconds($deadline, 'deadline');
        self::checkSeconds($interval, 'interval');
        $ends = $this->clock->now() + $deadline;
        $last = null;
        while (true) {
            // One clock reading decides whether a read can start and how long it can take.
            $now = $this->clock->now();
            $this->checkStop($cancellation, $now, $ends, $last);
            try {
                $last = $get(min($this->timeout, $ends - $now));
            } catch (TransportException $error) {
                $this->checkStop($cancellation, $this->clock->now(), $ends, $last, $error);
                throw $error;
            }
            $status = $last->data()->status;
            if ($status === JobStatus::COMPLETED) {
                return $last;
            }
            $this->checkStop($cancellation, $this->clock->now(), $ends, $last);
            if ($status !== JobStatus::IN_PROGRESS) {
                throw new PollingException(PollingStopReason::UnknownStatus, $last);
            }
            $this->pause($interval, $ends, $cancellation);
        }
    }

    /**
     * Throws when the token is cancelled or the deadline has passed, in that order.
     *
     * @param ?APIResponse<JobData> $last
     */
    private function checkStop(?CancellationToken $cancellation, float $now, float $ends, ?APIResponse $last, ?TransportException $error = null): void
    {
        if ($cancellation?->isCancelled() === true) {
            throw new PollingException(PollingStopReason::Cancelled, $last, $error);
        }
        if ($now >= $ends) {
            throw new PollingException(PollingStopReason::Deadline, $last, $error);
        }
    }

    /** Sleeps until the next read, but not past the deadline. With a token, it sleeps in short steps and stops early. */
    private function pause(float $interval, float $ends, ?CancellationToken $cancellation): void
    {
        $until = min($this->clock->now() + $interval, $ends);
        while ($cancellation?->isCancelled() !== true && ($left = $until - $this->clock->now()) > 0) {
            $this->clock->sleep($cancellation === null ? $left : min($left, self::CANCELLATION_CHECK_SECONDS));
        }
    }
}
