<?php

declare(strict_types=1);

namespace Olostep;

/** An answer. result has json_content (a JSON string), json_hosted_url, and sources. */
final class AnswerData extends ResourceData
{
    /** The answer ID. */
    public readonly string $id;
    /** The object type. */
    public readonly string $object;
    /** The creation time, in seconds since the Unix epoch. */
    public readonly int|float $created;
    /** The task of the request. */
    public readonly string $task;
    /** json_content, json_hosted_url, and sources, or null when the response has no result. */
    public readonly ?\stdClass $result;
    /** The metadata of the answer, or null. */
    public readonly ?\stdClass $metadata;

    /**
     * Reads and checks a response.
     *
     * @throws MalformedFieldException when it breaks the API contract
     */
    public function __construct(#[\SensitiveParameter] \stdClass $raw)
    {
        parent::__construct($raw);
        $fields = new Fields($raw);
        $this->id = $fields->requiredString('id');
        $this->object = $fields->requiredString('object');
        $this->created = $fields->requiredNumber('created');
        $this->task = $fields->requiredString('task');
        $this->result = $fields->object('result');
        $this->metadata = $fields->object('metadata', nullable: true);
        if ($this->result !== null) {
            $result = $fields->nested($this->result, 'result');
            $result->string('json_content', nullable: true);
            $result->string('json_hosted_url', nullable: true);
            $result->strings('sources');
        }
    }
}
