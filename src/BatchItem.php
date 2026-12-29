<?php

declare(strict_types=1);

namespace Olostep;

/** One URL of a batch. Without custom_id, the API assigns one. */
final class BatchItem extends BodyRequest
{
    /**
     * @param string $url an absolute http or https URL
     * @param string|int|float|null $custom_id your ID for the item, unique in the batch; a non-empty string or a number
     * @param ?array<array-key,string> $metadata
     * @param ?array<string,mixed> $screen_size
     * @param ?string $country a two-letter country code
     * @param ?string $state
     * @param ?string $city
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $url,
        #[\SensitiveParameter] public readonly string|int|float|null $custom_id = null,
        #[\SensitiveParameter] public readonly ?array $metadata = null,
        #[\SensitiveParameter] public readonly ?array $screen_size = null,
        #[\SensitiveParameter] public readonly ?string $country = null,
        #[\SensitiveParameter] public readonly ?string $state = null,
        #[\SensitiveParameter] public readonly ?string $city = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::url($url, 'url');
        if ($custom_id === '' || (is_float($custom_id) && !is_finite($custom_id))) {
            throw new \InvalidArgumentException('custom_id must be a non-empty string or a finite number; leave it out to let the API assign one.');
        }
        Validate::metadata($metadata);
        Validate::objectArray($screen_size, 'screen_size');
        Validate::country($country);
    }

    protected function objectFields(): array
    {
        return ['metadata', 'screen_size'];
    }
}
