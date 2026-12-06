<?php

declare(strict_types=1);

namespace Olostep;

/** Query parameters of Batches::listItems() and Batches::pages(). */
final class BatchItemsQuery
{
    /** Only completed items. */
    public const STATUS_COMPLETED = 'completed';
    /** Only failed items. Without this filter, the API does not list failed items. */
    public const STATUS_FAILED = 'failed';
    /**
     * The API contract sets no page size range beyond the safe integer range, so the client checks only that.
     *
     * @param ?string $status STATUS_COMPLETED or STATUS_FAILED. null leaves the filter out, and then the API returns only
     *     completed items, so use STATUS_FAILED to list or count failed items
     * @param ?int $cursor the cursor of the previous page; 0 is valid
     * @param ?int $limit items per page
     */
    public function __construct(
        #[\SensitiveParameter] public readonly ?string $status = null,
        #[\SensitiveParameter] public readonly ?int $cursor = null,
        #[\SensitiveParameter] public readonly ?int $limit = null,
    )
    {
        if ($status !== null && !in_array($status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true)) {
            throw new \InvalidArgumentException(sprintf('status must be "%s" or "%s".', self::STATUS_COMPLETED, self::STATUS_FAILED));
        }
        Validate::safeInteger($cursor, 'cursor');
        Validate::safeInteger($limit, 'limit');
    }

    /** @return array<string,int|string> the parameters that are set */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn ($value): bool => $value !== null);
    }

    /** A copy with another cursor. */
    public function withCursor(#[\SensitiveParameter] ?int $cursor): self
    {
        return new self($this->status, $cursor, $this->limit);
    }
}
