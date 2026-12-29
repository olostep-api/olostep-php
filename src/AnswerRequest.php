<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Answers::create(): POST /v1/answers. */
final class AnswerRequest extends BodyRequest
{
    /**
     * @param string $task the question or task in natural language
     * @param string|array<string,mixed>|null $json_format a description of the output in words, or a JSON shape as an
     *     associative array
     * @param ?array<string,mixed> $storage
     * @param array<array-key,mixed>|string|Clear|null $metadata
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $task,
        #[\SensitiveParameter] public readonly string|array|null $json_format = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        if (is_array($json_format)) {
            Validate::objectArray($json_format, 'json_format');
        }
        Validate::storage($storage);
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
    }

    protected function objectFields(): array
    {
        return ['json_format', 'storage', 'metadata'];
    }
}
