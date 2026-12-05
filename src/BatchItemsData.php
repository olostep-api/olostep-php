<?php

declare(strict_types=1);

namespace Olostep;

/**
 * One page of Batches::listItems(). id is the batch ID. Each item has a string custom_id, url, and retrieve_id. The API
 * returns custom_id as a string, also when the request sent a number, and it makes one up when the request had none.
 */
final class BatchItemsData extends ResourceData
{
    /** The batch ID. */
    public readonly string $id;
    /** Always "batch". */
    public readonly string $object;
    /** The batch status. */
    public readonly string $status;
    /** @var list<\stdClass> */
    public readonly array $items;
    /** The item count that the API reports. */
    public readonly int $items_count;
    /**
     * The cursor of the next page, or null when the response has none. A page with no items and cursor 0 is the last
     * page; see Batches::pages().
     */
    public readonly ?int $cursor;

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
        $this->object = $fields->requiredConstant('object', 'batch');
        $this->status = $fields->requiredString('status');
        $this->items = $fields->requiredObjects('items');
        $this->items_count = $fields->requiredInteger('items_count');
        $this->cursor = $fields->integer('cursor');
        foreach ($this->items as $index => $item) {
            $row = $fields->nested($item, "items[$index]");
            $row->requiredString('custom_id');
            $row->requiredString('retrieve_id');
            $row->requiredString('url');
            $row->object('metadata');
        }
    }
}
