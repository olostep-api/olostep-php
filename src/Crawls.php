<?php

declare(strict_types=1);

namespace Olostep;

/** Crawls a website from a start URL. */
final class Crawls extends Resource
{
    private const PATH = '/v1/crawls';
    private const PAGES = '/pages';

    /**
     * Starts a crawl: POST /v1/crawls. It is billable. Save the ID to read the crawl later.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<CrawlData>
     */
    public function create(#[\SensitiveParameter] CrawlRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, CrawlData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads a crawl: GET /v1/crawls/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<CrawlData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), CrawlData::class, timeout: $timeout);
    }

    /**
     * Reads one page of crawled pages: GET /v1/crawls/{id}/pages. Pass the cursor of the response to read the next one.
     *
     * @return APIResponse<CrawlPagesData>
     */
    public function listPages(#[\SensitiveParameter] string $id, #[\SensitiveParameter] ?CrawlPagesQuery $query = null): APIResponse
    {
        $path = self::PATH . '/' . self::id($id) . self::PAGES;
        return $this->client->request(Method::GET, $path, CrawlPagesData::class, ($query ?? new CrawlPagesQuery())->toArray());
    }

    /**
     * Waits for an existing crawl to complete. Only GET requests are sent; a deadline or a cancellation never cancels
     * the crawl. See Client::waitFor() for the order in which a wait stops.
     *
     * @param float $deadline seconds for the whole wait, at most Client::MAX_SECONDS
     * @param float $interval seconds between two status reads
     * @return APIResponse<CrawlData>
     * @throws PollingException when the wait stops before the crawl completes
     */
    public function wait(
        #[\SensitiveParameter] string $id,
        float $deadline = Batches::DEFAULT_WAIT_SECONDS,
        float $interval = Batches::DEFAULT_POLL_SECONDS,
        ?CancellationToken $cancellation = null,
    ): APIResponse {
        return $this->client->waitFor(fn (float $timeout): APIResponse => $this->get($id, $timeout), $deadline, $interval, $cancellation);
    }
}
