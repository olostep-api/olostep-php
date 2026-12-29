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
    /** Accepted completion_window values. */
    public const COMPLETION_WINDOWS = [
        '10m', '30m', '45m',
        '1h', '2h', '3h', '4h', '5h', '6h', '7h', '8h',
        '9h', '10h', '11h', '12h', '13h', '14h', '15h', '16h',
    ];

    /**
     * @param list<BatchItem> $items at least one item
     * @param ?string $country a two-letter country code
     * @param ?array<string,mixed> $parser needs a string "id" or boolean "auto"
     * @param ?array<string,mixed> $links_on_page include_links and exclude_links, each a list of strings
     * @param array<array-key,mixed>|string|Clear|null $metadata
     * @param string|array<string,mixed>|bool|null $webhook a URL, ['url' => ..., 'events' => ...],
     *     ['id' => 'webhook_...'], or false to suppress delivery
     * @param ?array<string,mixed> $storage the retention of the batch results, such as ['expires_in' => '30d'].
     *     expires_in is from "1d" to "365d", and the API default is "7d"
     * @param ?string $completion_window one of COMPLETION_WINDOWS
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly array $items,
        #[\SensitiveParameter] public readonly ?string $country = null,
        #[\SensitiveParameter] public readonly ?array $parser = null,
        #[\SensitiveParameter] public readonly ?array $links_on_page = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly string|array|bool|null $webhook = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly ?string $completion_window = null,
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
        if ($parser !== null) {
            $has_id = array_key_exists('id', $parser);
            $has_auto = array_key_exists('auto', $parser);
            if ($has_id && !is_string($parser['id'])) {
                throw new \InvalidArgumentException('parser needs a string "id".');
            }
            if ($has_auto && !is_bool($parser['auto'])) {
                throw new \InvalidArgumentException('parser.auto must be a boolean.');
            }
            if (!$has_id && !$has_auto) {
                throw new \InvalidArgumentException('parser needs a string "id" or boolean "auto".');
            }
        }
        Validate::objectArray($links_on_page, 'links_on_page');
        if ($links_on_page !== null) {
            Validate::nestedStringList($links_on_page, 'include_links', 'links_on_page');
            Validate::nestedStringList($links_on_page, 'exclude_links', 'links_on_page');
        }
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
        self::validateWebhook($webhook);
        Validate::storage($storage);
        if ($completion_window !== null && !in_array($completion_window, self::COMPLETION_WINDOWS, true)) {
            throw new \InvalidArgumentException('completion_window must be one of: ' . implode(', ', self::COMPLETION_WINDOWS) . '.');
        }
    }

    protected function objectFields(): array
    {
        return ['parser', 'links_on_page', 'metadata', 'webhook', 'storage'];
    }

    /** @param string|array<array-key,mixed>|bool|null $webhook */
    private static function validateWebhook(#[\SensitiveParameter] string|array|bool|null $webhook): void
    {
        if (is_bool($webhook)) {
            if ($webhook !== false) {
                throw new \InvalidArgumentException('A boolean webhook must be false to suppress delivery.');
            }
            return;
        }
        if (!is_array($webhook)) {
            Validate::url($webhook, 'webhook');
            return;
        }
        if (array_key_exists('id', $webhook)) {
            if (count($webhook) !== 1 || !is_string($webhook['id'])) {
                throw new \InvalidArgumentException('A webhook ID object must contain only a string "id".');
            }
            Validate::webhookId($webhook['id']);
            return;
        }
        $url = $webhook['url'] ?? null;
        $events = $webhook['events'] ?? null;
        if (count($webhook) !== 2 || !is_string($url) || !is_array($events)) {
            throw new \InvalidArgumentException('A webhook array needs a string "url" and a list of "events", or a string "id".');
        }
        Validate::url($url, 'webhook.url');
        Validate::stringList($events, 'webhook.events', [self::WEBHOOK_COMPLETED, self::WEBHOOK_PROGRESS]);
    }
}
