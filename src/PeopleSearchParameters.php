<?php

declare(strict_types=1);

namespace Olostep;

/** The filters of a people search. Text filters must not be empty strings. */
final class PeopleSearchParameters extends BodyRequest
{
    /**
     * @param ?int $years_of_experience from 0
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly ?string $name = null,
        #[\SensitiveParameter] public readonly ?string $job_title = null,
        #[\SensitiveParameter] public readonly ?string $location = null,
        public readonly ?int $years_of_experience = null,
        #[\SensitiveParameter] public readonly ?string $current_employer = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
    }
}
