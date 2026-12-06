<?php

declare(strict_types=1);

namespace Olostep;

/** What to search: the web (any), people, or companies. Create it with any(), people(), or companies(). */
final class SearchCategory extends BodyRequest
{
    /** The web search. */
    public const ANY = 'any';
    /** The people search. */
    public const PEOPLE = 'people';
    /** The company search. */
    public const COMPANIES = 'companies';

    private function __construct(
        public readonly string $type,
        #[\SensitiveParameter] public readonly PeopleSearchParameters|CompanySearchParameters|null $parameters = null,
    ) {
    }

    /** The web search. It needs a query. */
    public static function any(): self
    {
        return new self(self::ANY);
    }

    /** Searches people profiles. Without parameters, the search needs a query; an empty object sends {}. */
    public static function people(#[\SensitiveParameter] ?PeopleSearchParameters $parameters = null): self
    {
        if ($parameters !== null) {
            self::validateText($parameters->name, $parameters->job_title, $parameters->location, $parameters->current_employer);
            Validate::range($parameters->years_of_experience, 0, Validate::MAX_SAFE_INTEGER, 'years_of_experience');
        }
        return new self(self::PEOPLE, $parameters);
    }

    /** Searches company profiles. Without parameters, the search needs a query; an empty object sends {}. */
    public static function companies(#[\SensitiveParameter] ?CompanySearchParameters $parameters = null): self
    {
        if ($parameters !== null) {
            self::validateText($parameters->name, $parameters->location);
            Validate::range($parameters->size, 1, Validate::MAX_SAFE_INTEGER, 'size');
            Validate::range($parameters->revenue_usd, 0, Validate::MAX_SAFE_INTEGER, 'revenue_usd');
        }
        return new self(self::COMPANIES, $parameters);
    }

    /** A people or companies search with parameters can leave out the query. */
    public function acceptsMissingQuery(): bool
    {
        return $this->parameters !== null;
    }

    private static function validateText(#[\SensitiveParameter] ?string ...$fields): void
    {
        if (in_array('', $fields, true)) {
            throw new \InvalidArgumentException('Search category text filters must be non-empty strings.');
        }
    }
}
