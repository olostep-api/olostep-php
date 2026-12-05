<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Batches::create(): POST /v1/batches. */
final class BatchRequest extends BodyRequest
{
    /** A webhook event: the batch completed. */
    public const WEBHOOK_COMPLETED = 'batch.completed';
    /** A webhook event: the batch made progress. */
    public const WEBHOOK_PROGRESS = 'batch.progress';

    /**
     * @param list<BatchItem> $items at least one item
     * @param ?string $country a two-letter country code
     * @param ?array<string,mixed> $parser needs a string "id"
     * @param ?array<string,mixed> $links_on_page include_links and exclude_links, each a list of strings
     * @param ?array<array-key,string> $metadata
     * @param string|array{url:string,events:list<string>}|null $webhook a URL that gets every batch event, or
     *     ['url' => ..., 'events' => [BatchRequest::WEBHOOK_COMPLETED, ...]]
     * @param ?array<string,mixed> $storage the retention of the batch results, such as ['expires_in' => '30d'].
     *     expires_in is from "1d" to "365d", and the API default is "7d"
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly array $items,
        #[\SensitiveParameter] public readonly ?string $country = null,
        #[\SensitiveParameter] public readonly ?array $parser = null,
        #[\SensitiveParameter] public readonly ?array $links_on_page = null,
        #[\SensitiveParameter] public readonly ?array $metadata = null,
        #[\SensitiveParameter] public readonly string|array|null $webhook = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        if ($items === [] || !array_is_list($items)) {
            throw new \InvalidArgumentException('items must be a non-empty list of BatchItem values.');
        }
        foreach ($items as $item) {
            if (!$item instanceof BatchItem) {
                throw new \InvalidArgumentException('items must be a non-empty list of BatchItem values.');
            }
        }
        Validate::country($country);
        Validate::objectArray($parser, 'parser');
        if ($parser !== null && !is_string($parser['id'] ?? null)) {
            throw new \InvalidArgumentException('parser needs a string "id".');
        }
        Validate::objectArray($links_on_page, 'links_on_page');
        if ($links_on_page !== null) {
            Validate::nestedStringList($links_on_page, 'include_links', 'links_on_page');
            Validate::nestedStringList($links_on_page, 'exclude_links', 'links_on_page');
        }
        Validate::metadata($metadata);
        self::validateWebhook($webhook);
        Validate::storage($storage);
    }

    protected function objectFields(): array
    {
        return ['parser', 'links_on_page', 'metadata', 'webhook', 'storage'];
    }

    /** @param string|array<array-key,mixed>|null $webhook */
    private static function validateWebhook(#[\SensitiveParameter] string|array|null $webhook): void
    {
        if (!is_array($webhook)) {
            Validate::url($webhook, 'webhook');
            return;
        }
        $url = $webhook['url'] ?? null;
        $events = $webhook['events'] ?? null;
        if (!is_string($url) || !is_array($events)) {
            throw new \InvalidArgumentException('A webhook array needs a string "url" and a list of "events".');
        }
        Validate::url($url, 'webhook.url');
        Validate::stringList($events, 'webhook.events', [self::WEBHOOK_COMPLETED, self::WEBHOOK_PROGRESS]);
    }
}
