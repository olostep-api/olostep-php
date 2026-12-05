# Olostep PHP SDK

## What it is

This package is the PHP client for the [Olostep API](https://docs.olostep.com). Olostep scrapes web pages, runs batches of scrapes, crawls websites, maps the URLs of a website, answers questions from web sources, and searches the web.

The client sends the HTTP requests for you. It checks your arguments before it sends them, and it returns typed responses. It is synchronous, and it never retries a request on its own.

## Install

```sh
composer require olostep/olostep-php
```

The package needs:

- PHP 8.2 or later on a 64-bit build. Composer checks both. Search filters use integers up to 2^53 - 1, and only 64-bit PHP can hold them.
- `ext-curl` for the default transport. Without cURL, inject your own transport (see [Raw requests and custom transports](#raw-requests-and-custom-transports)).
- `ext-filter` and `ext-json`. Most PHP builds include them.

The package has no other Composer dependencies. Without Composer, load the SDK with `require 'path/to/olostep-php/autoload.php';`.

## Quick start

```php
<?php

require 'vendor/autoload.php';

use Olostep\{Client, ScrapeRequest};

$client = new Client(); // Reads the API key from OLOSTEP_API_KEY.
$response = $client->scrapes->create(new ScrapeRequest(
    url_to_scrape: 'https://example.com',
    formats: ['markdown'],
));

echo $response->data()->result->markdown_content ?? '';
```

This call is billable. `examples/first-scrape.php` is the same program with error handling. `examples/resume-batch.php EXISTING_BATCH_ID` reads a batch that you saved, and it never creates one.

## Configuration

The client reads the API key from the `OLOSTEP_API_KEY` environment variable:

```sh
export OLOSTEP_API_KEY=your-api-key
```

The client reads the variable with `getenv()` first. When `getenv()` does not find it, the client reads `$_ENV['OLOSTEP_API_KEY']`, if it is a string. So a dotenv loader that fills `$_ENV` without `putenv()` also works.

You can also pass every option to the constructor. A key that you pass takes precedence over the environment variable.

```php
$client = new Client(
    api_key: $key_from_your_secret_store,
    base_url: 'https://api.olostep.com',
    timeout: 30.0,
);
```

| Option | Default | Meaning |
|---|---|---|
| `api_key` | `OLOSTEP_API_KEY` | The API key. The client sends it as a bearer token. |
| `base_url` | `https://api.olostep.com` | An HTTPS origin, without a path. Plain HTTP works only on a loopback IP address, such as `http://127.0.0.1:8080` for a local test server. The name `localhost` gets HTTPS only, because DNS decides where a name goes. |
| `timeout` | `90.0` | The time limit of one HTTP exchange, in seconds. The connection phase has at most 10 seconds. The limit is `Client::MAX_SECONDS` (one day). With the synchronous DNS resolver of some libcurl builds, a DNS lookup can block past this limit. |
| `transport` | `CurlTransport` | The object that sends the requests. `CurlTransport` reads at most 32 MiB of a response body. To change the limit, pass `new CurlTransport(max_response_bytes: ...)`. |
| `clock` | `SystemClock` | The clock that measures waits. Tests can inject a fake one. |

The `get()` methods and `raw()` also accept a `timeout` for one call.

Request arguments use the snake_case field names of the REST API, also as named arguments. A `null` argument is left out. `false`, zero, empty strings, and empty arrays are sent. Object fields such as `json_format` and `metadata` are sent as JSON objects, also when they are empty. `extra: ['future_field' => ...]` sends a field that a class does not model yet. It is the last parameter of every request class. An `extra` key is refused when it is not a string, or when the typed argument with the same name is set. When that typed argument is `null`, the `extra` key is sent. So your code keeps working when a later version adds a typed parameter for that field. The client does not check the values in `extra`.

Before it sends a request, the client checks the rules of the API contract. It checks required fields, URL syntax, lists, allowed values, and number ranges. For example:

- A URL argument must be an absolute `http` or `https` URL.
- `formats` must have at least one value from `ScrapeRequest::FORMATS`.
- Each scrape action needs a string `type`.
- Crawl `max_pages`, `max_depth`, `top_n`, and `timeout` start at 1.
- Search `limit` is 1 to 25, and search `scrape_options.timeout` is 1 to 60 seconds.
- Batch metadata has at most 50 keys. A key has at most 40 characters, and a value has at most 500 characters. The client counts the keys when you create a batch or an item. It does not count them on an update, because an update can remove keys. The client leaves the key count of an update to the API.

A broken rule throws `InvalidArgumentException`, and nothing is sent. The client checks only the limits that the API contract states. For example, it sends any batch items `limit`, and the API decides.

Resource IDs, such as the ID in `batches->get($id)`, must not contain `/`, `\`, `%`, `?`, `#`, white space, or control characters. Such an ID throws `InvalidArgumentException` before any request, so an ID can never change the route of a request.

## Resources

| PHP call | HTTP operation | Request / response type |
|---|---|---|
| `scrapes->create($request)` | `POST /v1/scrapes` | `ScrapeRequest` / `ScrapeData` |
| `scrapes->get($id)` | `GET /v1/scrapes/{id}` | ID / `ScrapeData` |
| `batches->create($request)` | `POST /v1/batches` | `BatchRequest` / `BatchData` |
| `batches->get($id)` | `GET /v1/batches/{id}` | ID / `BatchData` |
| `batches->updateMetadata($id, $request)` | `PATCH /v1/batches/{id}` | `BatchMetadataRequest` / `BatchData` |
| `batches->listItems($id, $query)` | `GET /v1/batches/{id}/items` | `BatchItemsQuery` / `BatchItemsData` |
| `batches->cancel($id)` | `POST /v1/batches/{id}/cancel` | ID / `BatchCancelData` |
| `crawls->create($request)` | `POST /v1/crawls` | `CrawlRequest` / `CrawlData` |
| `crawls->get($id)` | `GET /v1/crawls/{id}` | ID / `CrawlData` |
| `crawls->listPages($id, $query)` | `GET /v1/crawls/{id}/pages` | `CrawlPagesQuery` / `CrawlPagesData` |
| `maps->create($request)` | `POST /v1/maps` | `MapRequest` / `MapData` |
| `maps->get($id)` | `GET /v1/maps/{id}` | ID / `MapData` |
| `answers->create($request)` | `POST /v1/answers` | `AnswerRequest` / `AnswerData` |
| `answers->get($id)` | `GET /v1/answers/{id}` | ID / `AnswerData` |
| `searches->create($request)` | `POST /v1/searches` | `SearchRequest` / `SearchData` |
| `searches->get($id)` | `GET /v1/searches/{id}` | ID / `SearchData` |
| `retrieve($query)` | `GET /v1/retrieve` | `RetrieveQuery` / `RetrieveData` |

Every method returns an `APIResponse`. `data()` returns the typed model, and `rawBody()` returns the body as the server sent it. `status` and `headers` are properties. The typed model's known fields have typed properties. The client checks each response against the API contract: a required field that is missing, a `null` where the contract does not allow it, or a field of the wrong JSON type throws `InvalidResponseException`. So a malformed response never looks like an empty result. Nested result objects stay `stdClass`. `$response->data()->raw` keeps the complete object, also unknown fields. `has('field')` tells an absent field from an explicit `null`. The checks also cover the `object` field that names the type of a response (such as `"scrape"`), and integer ranges.

### Scrapes

```php
use Olostep\ScrapeRequest;

$scrape = $client->scrapes->create(new ScrapeRequest(
    url_to_scrape: 'https://example.com',
    formats: ['markdown', 'html'],
    remove_css_selectors: ['nav', '.cookie-banner'],
    screenshot: true,
));
echo $scrape->data()->result->markdown_content ?? '';

$same = $client->scrapes->get($scrape->data()->id);
```

`screenshot` takes `true` or an array of screenshot options. `remove_css_selectors` takes `ScrapeRequest::REMOVE_CSS_DEFAULT`, `ScrapeRequest::REMOVE_CSS_NONE`, or a list of CSS selectors.

### Batches

```php
use Olostep\{BatchItem, BatchMetadataRequest, BatchRequest};

$batch = $client->batches->create(new BatchRequest(
    items: [
        new BatchItem(url: 'https://example.com', custom_id: 'home'),
        new BatchItem(url: 'https://example.org', custom_id: 2),
    ],
    metadata: ['source' => 'demo'],
    webhook: ['url' => 'https://your-app.example/olostep', 'events' => [BatchRequest::WEBHOOK_COMPLETED]],
));
$batch_id = $batch->data()->id; // Save the ID. You need it to read the results.

// An empty string removes a metadata key.
$client->batches->updateMetadata($batch_id, new BatchMetadataRequest(['source' => '']));

// Cancel the queued items. Items that already run can still finish. Calling it again is safe.
$cancelled = $client->batches->cancel($batch_id);
echo $cancelled->data()->canceled_count, ' items cancelled', PHP_EOL;
```

`custom_id` is a non-empty string or a number. The API always returns it as a string: `7` comes back as `"7"`. Without it, the API makes one up, such as `"item_..."`. `webhook` is a URL that gets every batch event, or an array with `url` and `events`. Metadata maps string keys to string values. A numeric-looking key such as `'123'` is sent as the string `"123"`. To read the items, see [Pagination and polling](#pagination-and-polling).

### Crawls

```php
use Olostep\{CrawlPagesQuery, CrawlRequest};

$crawl = $client->crawls->create(new CrawlRequest(start_url: 'https://example.com', max_pages: 10, max_depth: 2));
$client->crawls->wait($crawl->data()->id, deadline: 300, interval: 5);

$pages = $client->crawls->listPages($crawl->data()->id, new CrawlPagesQuery(limit: 10));
foreach ($pages->data()->pages as $page) {
    echo $page->url, ' ', $page->retrieve_id, PHP_EOL;
}
```

`CrawlRequest(timeout: ...)` stops the crawl on the server after that many seconds. It is not the HTTP timeout of the client. When `$pages->data()->cursor` is not `null`, more pages remain. Pass it as `CrawlPagesQuery(cursor: $pages->data()->cursor)` to read them. The API sends the cursor as a number, and the response keeps it as it came, so you can always read the pages. `CrawlPagesQuery` turns a whole number such as `2.0` into the integer `2`; a fractional cursor throws `InvalidArgumentException` there, before any request.

### Maps

```php
use Olostep\MapRequest;

$map = $client->maps->create(new MapRequest(url: 'https://example.com', top_n: 100));
foreach ($map->data()->urls as $url) {
    echo $url, PHP_EOL;
}
```

When `$map->data()->cursor` is not `null`, more URLs remain. Pass it as `MapRequest(cursor: ...)` to read them.

### Answers

```php
use Olostep\AnswerRequest;

$answer = $client->answers->create(new AnswerRequest(
    task: 'What is the main topic of example.com?',
    json_format: ['topic' => 'string'],
));
$json = $answer->data()->result->json_content ?? null; // A JSON string, or null.
```

`json_format` takes a JSON shape as an associative array, or a description in words, such as `'a short summary'`. The SDK does not decode `json_content`; it stays a string.

### Searches

```php
use Olostep\{PeopleSearchParameters, SearchCategory, SearchRequest};

$web = $client->searches->create(new SearchRequest(query: 'PHP HTTP clients', limit: 5));
foreach ($web->data()->links as $link) {
    echo $link->url, PHP_EOL;
}

$people = $client->searches->create(new SearchRequest(
    category: SearchCategory::people(new PeopleSearchParameters(job_title: 'Engineer')),
));
foreach ($people->data()->people as $row) {
    echo $row->name ?? '', PHP_EOL;
}
```

Use `SearchCategory::any()`, `::people()`, or `::companies()`. A web search, with or without `any()`, needs a query. A people or companies search needs a query, parameters, or both; without a query, leave `query` out. An empty or blank query throws `InvalidArgumentException` for every category. An empty parameter object sends `{}`. `people`, `companies`, and `parameters` (the filters that the server used) are next to `links` in the response.

`searches->get()` works for web searches. On 2 December 2026, it answered 404 for people and companies searches, so keep the response of `create()` for those.

`zero_data_retention: true` asks the API to keep no search result. The result comes back inline in `result.json_content`, and the server stores the query as `"[redacted]"`. You cannot combine it with `storage` or `scrape_options`. When you set them as typed arguments, the client refuses the request before it sends it. The client does not check fields that you send through `extra`.

### Retrieve

```php
use Olostep\RetrieveQuery;

$content = $client->retrieve(new RetrieveQuery($scrape->data()->retrieve_id, ['markdown']));
echo $content->data()->markdown_content ?? '';
```

Scrapes, batch items, and crawl pages each have a `retrieve_id`. When `size_exceeded` is `true`, the content is too large to return inline; use the hosted URLs. The SDK never fetches hosted URLs. A response that sets `success` to anything but `true` throws `InvalidResponseException`, so a failed retrieval never looks like empty content.

### Raw requests and custom transports

`raw()` calls an endpoint that the resource methods do not cover. It takes an absolute path on the configured origin, and structured query and body arguments.

```php
$raw = $client->raw('GET', '/v1/future-endpoint', query: ['limit' => 1, 'formats' => ['html', 'markdown']]);
var_dump($raw->data()); // Decoded JSON. Pass decode_json: false to get the body as a string.
```

A query value is a scalar or a list of scalars. A list repeats the key (`formats=html&formats=markdown`). An associative array is refused. `raw()` refuses absolute URLs, protocol-relative URLs, a query or fragment in the path, backslashes, traversal (also when percent-encoded), unsupported methods, and a body on a HEAD request.

A custom transport implements `Olostep\Transport`. Its `send(TransportRequest $request)` returns `new TransportResponse($status, $headers, $body)`. Header names in the response must be lowercase, and each value is a list, so repeated headers survive. Call `$request->headers()` to get the request headers, with the API key, and `$request->body()` to get the JSON body, for one send. Do not keep them. A `TransportRequest` keeps the key and the body in closures, so a dump of the request never shows them. `var_dump()`, `print_r()`, and `json_encode()` of a request also show the URL without its query string; `$request->url` keeps the full URL for the transport. A transport must use `$request->timeout`, must not follow redirects, and must never send a request twice, also not inside its HTTP library. It should throw `TransportException` when the exchange fails. When the URL uses plain HTTP, it must connect directly, without a proxy.

The default `CurlTransport` sends every request over HTTP/1.1. With HTTP/2, cURL could send a request again on a new connection after the server refuses its stream. It uses a new cURL handle for each request, so cURL never retries a request on a reused connection. It sends writes without `Expect: 100-continue`, so a 417 answer can never make cURL send a body twice. A write without a body, such as `batches->cancel()`, sends `Content-Length: 0`. It sends the request headers, with the API key, only to the server, never in the CONNECT request to an HTTPS proxy, on every libcurl version. A custom transport must also use HTTP/1.1 only.

```php
$client = new Client(api_key: $key_from_your_secret_store, transport: $your_transport);
```

## Errors

| Exception | When |
|---|---|
| `InvalidArgumentException` | An argument breaks a rule of the API contract. Nothing was sent. |
| `RequestEncodingException` | The body cannot be encoded as JSON. Nothing was sent. |
| `TransportConfigurationException` | The default transport cannot run, for example without `ext-curl`. Nothing was sent. |
| `APIException` | The API answered with a status outside 200 to 299. It has `status` and `headers`; `apiCode()`, `rawBody()`, and `data()` return parts of the error body. |
| `InvalidResponseException` | A successful response breaks the API contract. The request may have created billable work; `rawBody()` returns the body. `getPrevious()` tells why: a `JsonException` when the body is not JSON, an exception whose message names the field when one field is wrong, and nothing when the body is JSON but not an object. |
| `TransportException` | The HTTP exchange failed. The server may have received the request. `transport_code` holds the cURL error code. |
| `ResponseTooLargeException` | The response body is larger than the limit of `CurlTransport`. It has `status` and `limit`, but no body. The server received the request and may have run it, also when `status` is 2xx. |
| `PaginationException`, `PollingException` | A page walk or a wait stopped early. |

Every exception that the SDK throws for a request extends `SDKException`, except `InvalidArgumentException`.

```php
use Olostep\{APIException, SDKException, TransportException};

try {
    $response = $client->scrapes->get('saved_scrape_id');
} catch (APIException $error) {
    error_log($error->getMessage()); // The HTTP status only.
} catch (TransportException $error) {
    // The server may have done the work. Do not replay a paid request blindly.
} catch (SDKException $error) {
    error_log($error->getMessage());
}
```

The client never retries a request. A 429, a 503, or a timeout reaches you after one attempt, because a replay can create duplicate paid work. The client does not follow redirects; a 3xx status throws `APIException`.

Exception messages that the SDK writes never contain the API key, the request URL, or a body. When your own `JsonSerializable` object throws while the client encodes a request, the SDK passes that exception's message on unchanged, so your code controls what it says. The headers and the bodies can contain sensitive data, so choose what you log.

The SDK keeps the API key and every request and response body behind closures and accessors. So `var_export()`, `print_r()`, `var_dump()`, and `json_encode()` of the client, its resources, an `APIResponse`, a `TransportRequest`, a `TransportResponse`, or an SDK exception never show them, also after a request. `serialize()` of the client, a `TransportRequest`, an `APIResponse`, or a `TransportResponse` throws `LogicException`, because a serialized response would keep no body; to cache a result, store `data()` or `rawBody()`. `serialize()` of an exception keeps no body, and a `PollingException` that holds a last response throws too. In stack traces, the SDK marks the parameters that hold the key, a body, a query, or the text and arrays that you pass to a request constructor as sensitive, so PHP hides them also when `zend.exception_ignore_args` is off. The client keeps its transport behind a closure, so a dump of the client never reaches what a custom transport records. A typed model, such as `$response->data()`, is your data: dump it only when you mean to.

## Pagination and polling

`batches->pages()` reads the pages of finished items lazily. Each loop iteration sends one GET, and leaving the loop sends no more.

```php
use Olostep\{BatchItemsQuery, RetrieveQuery};

$client->batches->wait($batch_id, deadline: 120, interval: 2);
$completed = new BatchItemsQuery(status: BatchItemsQuery::STATUS_COMPLETED);
foreach ($client->batches->pages($batch_id, $completed) as $page) {
    foreach ($page->data()->items as $item) {
        $content = $client->retrieve(new RetrieveQuery($item->retrieve_id, ['markdown']));
        echo $content->data()->markdown_content ?? '', PHP_EOL;
    }
}
```

Without a status filter, the API returns only completed items. To list or count failed items, use `new BatchItemsQuery(status: BatchItemsQuery::STATUS_FAILED)`.

A page without a cursor is the last page. A page with no items and cursor `0` is the last page too: the API answers a status filter that matches nothing that way. Any other cursor continues the walk, also after a page without items, and a cursor of `0` continues after a page with items. A repeated cursor, or a cursor that is left after `max_pages` (100 by default), throws `PaginationException`. So a partial result never looks complete. A cursor that is not a whole number, or a `null` cursor, breaks the API contract and throws `InvalidResponseException`.

`batches->wait()` and `crawls->wait()` read an existing job until its status is `completed`. They send only GET requests. A stop never cancels the job on the server. `in_progress` continues the wait. The deadline is in seconds and uses a monotonic clock, and each read gets at most the time that is left. With the synchronous DNS resolver of some libcurl builds, a DNS lookup can block past the deadline. To stop a wait early, pass a `CancellationToken` and call `cancel()` from a signal handler or another callback.

After each read, the wait decides in this order:

1. A `completed` status returns the response, also when the deadline passed or the token was cancelled during that read.
2. A cancelled token throws `PollingException` with `reason` `PollingStopReason::Cancelled`.
3. A passed deadline throws `PollingException` with `PollingStopReason::Deadline`.
4. Any other status than `in_progress` throws `PollingException` with `PollingStopReason::UnknownStatus`.

A read can also fail. When it fails with `TransportException` after a cancellation, or at the deadline, the wait throws `PollingException` with that reason, and `getPrevious()` returns the transport error. So a deadline that ends during a read looks the same as a deadline between reads. Before the deadline, the `TransportException` reaches you as it is. `APIException` and `InvalidResponseException` always reach you as they are. `last_response` holds the last status that the wait read, if any.

## Known limitations

- A cancellation cannot stop a request that is already in flight. The wait checks the token before and after each read, and several times a second while it pauses. A read in flight ends at its timeout, which is at most the time left before the deadline.
- The client is synchronous. It has no async API and no PSR-18 adapter.
- The SDK covers the 17 operations in the table above. For other endpoints of the API, such as schedules, monitors, files, and credits, use `raw()`.
- `searches->get()` answered 404 for people and companies searches on 2 December 2026. Keep the response of `create()` for those searches.
- Some optional request fields have no typed parameter, for example the scrape `metadata` and the batch `screen_size`. Send them with `extra`.
- `SearchRequest::$fast_mode` is not in the OpenAPI contract of 4 December 2026. The public API reference documents it, so the SDK types it.
- Response fields without a typed property stay in `raw` and are not checked.
- Crawl pages have no lazy iterator like `batches->pages()`. Call `listPages()` with the cursor.
- PHP decodes JSON numbers with a fraction as floats, so a crawl cursor such as `2.0000000000000001` is read as `2`. The API sends integer cursors.
- URL arguments must be ASCII. Convert international domain names to punycode and percent-encode other characters first.
- The response checks follow the OpenAPI contract of 4 December 2026. If the live API sends a response that breaks it, the call throws `InvalidResponseException`, and `rawBody()` returns the body.
- With the synchronous DNS resolver of some libcurl builds, the default transport cannot stop a DNS lookup at the timeout, because it turns off signals. A lookup can then block past the request timeout and past a wait deadline. libcurl builds with the threaded resolver or c-ares do not have this limit.
- The SDK runs only on 64-bit PHP.

## Versioning

The SDK uses semantic versioning. While the version is 0.x, a minor release, such as 0.2.0, can change the public API. To get only fixes, require `olostep/olostep-php:^0.1`, and read the release notes before you move to a new minor version. `Client::VERSION` holds the version, and the client sends it in the `User-Agent` header (`olostep-php/0.1.0`).

## Development

```sh
composer validate --strict
phpstan analyse
php tests/run.php
php tests/http.php
php tests/install.php
```

`tests/run.php` uses saved responses only. `tests/http.php` sends real cURL requests to a local PHP server, so it needs `ext-curl`, process spawning, and a loopback port. `tests/install.php` installs the package into a new Composer project. It needs the `composer` command; set `COMPOSER_BINARY` to use another one. No test calls the live API.

## License

MIT. See [LICENSE](LICENSE).
