<?php

declare(strict_types=1);

namespace Olostep;

/** Scrapes many URLs in one job. */
final class Batches extends Resource
{
    /** The page limit of pages() when the call gives none. */
    public const DEFAULT_MAX_PAGES = 100;
    /** The deadline of wait() when the call gives none, in seconds. */
    public const DEFAULT_WAIT_SECONDS = 300.0;
    /** The pause between two status reads of wait() when the call gives none, in seconds. */
    public const DEFAULT_POLL_SECONDS = 1.0;

    private const PATH = '/v1/batches';
    private const ITEMS = '/items';
    private const CANCEL = '/cancel';

    /**
     * Starts a batch: POST /v1/batches. It is billable. Save the ID to read the batch later.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<BatchData>
     */
    public function create(#[\SensitiveParameter] BatchRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH, BatchData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Reads a batch: GET /v1/batches/{id}.
     *
     * @param ?float $timeout seconds for this call; null uses the client's timeout
     * @return APIResponse<BatchData>
     */
    public function get(#[\SensitiveParameter] string $id, ?float $timeout = null): APIResponse
    {
        return $this->client->request(Method::GET, self::PATH . '/' . self::id($id), BatchData::class, timeout: $timeout);
    }

    /**
     * Changes the metadata of a batch: PATCH /v1/batches/{id}. An empty-string value removes that key.
     *
     * @param ?string $idempotency_key optional Idempotency-Key header value
     * @return APIResponse<BatchData>
     */
    public function updateMetadata(#[\SensitiveParameter] string $id, #[\SensitiveParameter] BatchMetadataRequest $request, #[\SensitiveParameter] ?string $idempotency_key = null): APIResponse
    {
        return $this->client->request(Method::PATCH, self::PATH . '/' . self::id($id), BatchData::class, body: $request, headers: self::idempotencyHeaders($idempotency_key));
    }

    /**
     * Cancels the queued items of a batch: POST /v1/batches/{id}/cancel. Items that already run can still finish.
     * Calling it again is safe. It sends no body.
     *
     * @return APIResponse<BatchCancelData>
     */
    public function cancel(#[\SensitiveParameter] string $id): APIResponse
    {
        return $this->client->request(Method::POST, self::PATH . '/' . self::id($id) . self::CANCEL, BatchCancelData::class);
    }

    /**
     * Reads one page of finished items: GET /v1/batches/{id}/items.
     *
     * @return APIResponse<BatchItemsData>
     */
    public function listItems(#[\SensitiveParameter] string $id, #[\SensitiveParameter] ?BatchItemsQuery $query = null): APIResponse
    {
        $path = self::PATH . '/' . self::id($id) . self::ITEMS;
        return $this->client->request(Method::GET, $path, BatchItemsData::class, ($query ?? new BatchItemsQuery())->toArray());
    }

    /**
     * Reads the pages of finished items lazily: each iteration sends one GET, and leaving the loop sends no more. A
     * page without a cursor is the last one. A page with no items and cursor 0 is the last one too: the API answers a
     * status filter that matches nothing that way. Any other cursor continues, also after a page without items, and 0
     * continues after a page with items. A repeated cursor, or a cursor left after max_pages, throws PaginationException.
     * A page that breaks the API contract, for example a cursor that is not a whole number, throws
     * InvalidResponseException. Without a status filter, the API returns only completed items; use
     * BatchItemsQuery::STATUS_FAILED to read failed items.
     *
     * @return \Generator<int,APIResponse<BatchItemsData>>
     */
    public function pages(#[\SensitiveParameter] string $id, #[\SensitiveParameter] ?BatchItemsQuery $query = null, int $max_pages = self::DEFAULT_MAX_PAGES): \Generator
    {
        if ($max_pages < 1) {
            throw new \InvalidArgumentException('max_pages must be positive.');
        }
        $query ??= new BatchItemsQuery();
        $seen = $query->cursor === null ? [] : [$query->cursor => true];
        for ($count = 0; $count < $max_pages; $count++) {
            $response = $this->listItems($id, $query);
            yield $response;
            $page = $response->data();
            $cursor = $page->cursor;
            // The API answers a status filter that matches nothing with no items and cursor 0: the end of the list.
            if ($cursor === null || ($page->items === [] && $cursor === 0)) {
                return;
            }
            if (isset($seen[$cursor])) {
                throw new PaginationException('Pagination stopped at a repeated cursor.');
            }
            $seen[$cursor] = true;
            $query = $query->withCursor($cursor);
        }
        throw new PaginationException('Pagination reached max_pages while a continuation cursor remained.');
    }

    /**
     * Waits for an existing batch to complete. Only GET requests are sent; a deadline or a cancellation never cancels
     * the batch. See Client::waitFor() for the order in which a wait stops.
     *
     * @param float $deadline seconds for the whole wait, at most Client::MAX_SECONDS
     * @param float $interval seconds between two status reads
     * @return APIResponse<BatchData>
     * @throws PollingException when the wait stops before the batch completes
     */
    public function wait(
        #[\SensitiveParameter] string $id,
        float $deadline = self::DEFAULT_WAIT_SECONDS,
        float $interval = self::DEFAULT_POLL_SECONDS,
        ?CancellationToken $cancellation = null,
    ): APIResponse {
        return $this->client->waitFor(fn (float $timeout): APIResponse => $this->get($id, $timeout), $deadline, $interval, $cancellation);
    }
}
