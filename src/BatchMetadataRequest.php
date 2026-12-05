<?php

declare(strict_types=1);

namespace Olostep;

/**
 * The body of Batches::updateMetadata(). An empty-string value removes that key. The client checks the length of each key
 * and value, but not the number of keys, because an update can remove keys. It leaves the key count to the API.
 */
final class BatchMetadataRequest extends BodyRequest
{
    /**
     * @param array<array-key,string> $metadata
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly array $metadata,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::metadata($metadata, count_keys: false);
    }

    protected function objectFields(): array
    {
        return ['metadata'];
    }
}
