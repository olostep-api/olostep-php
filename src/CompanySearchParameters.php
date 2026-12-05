<?php

declare(strict_types=1);

namespace Olostep;

/** The filters of a company search. Text filters must not be empty strings. */
final class CompanySearchParameters extends BodyRequest
{
    /**
     * @param ?int $size from 1
     * @param ?int $revenue_usd from 0
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly ?string $name = null,
        #[\SensitiveParameter] public readonly ?string $location = null,
        public readonly ?int $size = null,
        public readonly ?int $revenue_usd = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
    }
}
