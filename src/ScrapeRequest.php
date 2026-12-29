<?php

declare(strict_types=1);

namespace Olostep;

/** The body of Scrapes::create(): POST /v1/scrapes. */
final class ScrapeRequest extends BodyRequest
{
    /** The values that formats accepts. raw_pdf is the old name of raw_bytes. */
    public const FORMATS = ['markdown', 'html', 'text', 'json', 'raw_bytes', 'screenshot', 'raw_pdf'];
    /** remove_css_selectors: remove the default selectors. */
    public const REMOVE_CSS_DEFAULT = 'default';
    /** remove_css_selectors: remove no selectors. */
    public const REMOVE_CSS_NONE = 'none';

    /**
     * Nested objects are associative arrays in the shapes that the REST API documents.
     *
     * @param string $url_to_scrape an absolute http or https URL
     * @param ?list<string> $formats one or more of FORMATS
     * @param ?int $wait_before_scraping milliseconds, from 0
     * @param string|list<string>|null $remove_css_selectors REMOVE_CSS_DEFAULT, REMOVE_CSS_NONE, or a list of CSS selectors
     * @param ?list<array<string,mixed>> $actions page actions; each has a string "type"
     * @param ?string $country a two-letter country code
     * @param ?list<string> $remove_class_names
     * @param ?array<string,mixed> $parser
     * @param ?array<string,mixed> $llm_extract
     * @param ?array<string,mixed> $links_on_page
     * @param ?array<string,mixed> $screen_size
     * @param bool|array<string,mixed>|null $screenshot true, or screenshot options
     * @param ?array<string,mixed> $storage
     * @param array<array-key,mixed>|string|Clear|null $metadata
     * @param array<string,mixed> $extra
     */
    public function __construct(
        #[\SensitiveParameter] public readonly string $url_to_scrape,
        #[\SensitiveParameter] public readonly ?array $formats = null,
        public readonly ?int $wait_before_scraping = null,
        #[\SensitiveParameter] public readonly string|array|null $remove_css_selectors = null,
        #[\SensitiveParameter] public readonly ?array $actions = null,
        #[\SensitiveParameter] public readonly ?string $country = null,
        #[\SensitiveParameter] public readonly ?string $transformer = null,
        public readonly ?bool $remove_images = null,
        #[\SensitiveParameter] public readonly ?array $remove_class_names = null,
        #[\SensitiveParameter] public readonly ?array $parser = null,
        #[\SensitiveParameter] public readonly ?array $llm_extract = null,
        #[\SensitiveParameter] public readonly ?array $links_on_page = null,
        #[\SensitiveParameter] public readonly ?array $screen_size = null,
        #[\SensitiveParameter] public readonly bool|array|null $screenshot = null,
        #[\SensitiveParameter] public readonly ?array $storage = null,
        #[\SensitiveParameter] public readonly array|string|Clear|null $metadata = null,
        #[\SensitiveParameter] public readonly array $extra = [],
    ) {
        Validate::url($url_to_scrape, 'url_to_scrape');
        Validate::stringList($formats, 'formats', self::FORMATS, non_empty: true);
        Validate::range($wait_before_scraping, 0, Validate::MAX_SAFE_INTEGER, 'wait_before_scraping');
        self::validateRemoveCssSelectors($remove_css_selectors);
        Validate::objectList($actions, 'actions', 'type');
        Validate::country($country);
        Validate::stringList($remove_class_names, 'remove_class_names');
        foreach (['parser', 'llm_extract', 'links_on_page', 'screen_size'] as $field) {
            Validate::objectArray($this->{$field}, $field);
        }
        Validate::storage($storage);
        if ($parser !== null) {
            Validate::nestedString($parser, 'id', 'parser');
            if (Validate::has($parser, 'auto', 'parser') && !is_bool($parser['auto'])) {
                throw new \InvalidArgumentException('parser.auto must be a boolean.');
            }
        }
        if (is_array($screenshot)) {
            Validate::objectArray($screenshot, 'screenshot');
        }
        Validate::clearableMetadata($metadata, allow_null_values: false, count_keys: true);
    }

    protected function objectFields(): array
    {
        return ['parser', 'llm_extract', 'links_on_page', 'screen_size', 'screenshot', 'storage', 'metadata'];
    }

    /** @param string|array<array-key,mixed>|null $value */
    private static function validateRemoveCssSelectors(#[\SensitiveParameter] string|array|null $value): void
    {
        if (is_string($value) && !in_array($value, [self::REMOVE_CSS_DEFAULT, self::REMOVE_CSS_NONE], true)) {
            throw new \InvalidArgumentException('remove_css_selectors must be "default", "none", or a list of CSS selectors.');
        }
        if (is_array($value)) {
            Validate::stringList($value, 'remove_css_selectors');
        }
    }
}
