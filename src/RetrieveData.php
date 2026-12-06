<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Stored content. JSON content that the API returns as a string stays a string. Hosted URLs are never fetched. A
 * response with "success" set to anything but true breaks the API contract and throws InvalidResponseException.
 */
final class RetrieveData extends ResourceData
{
    /** The HTML, or null. */
    public readonly ?string $html_content;
    /** The Markdown, or null. */
    public readonly ?string $markdown_content;
    /** The JSON content as a string, or null. */
    public readonly ?string $json_content;
    /** The URL of the hosted HTML, or null. */
    public readonly ?string $html_hosted_url;
    /** The URL of the hosted Markdown, or null. */
    public readonly ?string $markdown_hosted_url;
    /** The URL of the hosted JSON, or null. */
    public readonly ?string $json_hosted_url;
    /** True when the content is too large to return inline; read the hosted URLs instead. */
    public readonly ?bool $size_exceeded;

    /**
     * Reads and checks a response.
     *
     * @throws MalformedFieldException when it breaks the API contract
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $fields = new Fields($raw);
        $this->html_content = $fields->string('html_content', nullable: true);
        $this->markdown_content = $fields->string('markdown_content', nullable: true);
        $this->json_content = $fields->string('json_content', nullable: true);
        $this->html_hosted_url = $fields->string('html_hosted_url', nullable: true);
        $this->markdown_hosted_url = $fields->string('markdown_hosted_url', nullable: true);
        $this->json_hosted_url = $fields->string('json_hosted_url', nullable: true);
        $this->size_exceeded = $fields->boolean('size_exceeded');
        $fields->trueIfPresent('success');
    }
}
