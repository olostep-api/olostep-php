<?php

declare(strict_types=1);

namespace Olostep;

/**
 * A JSON request body. Property names match the REST wire names, also as named arguments. Null properties are left
 * out, and extra adds wire fields that a class does not model.
 */
abstract class BodyRequest implements \JsonSerializable
{
    /** @return list<string> the properties that are JSON objects, so that an empty array is sent as {} */
    protected function objectFields(): array
    {
        return [];
    }

    /**
     * Checks the extra fields of this body and of the bodies inside it, such as the items of a batch. The client calls
     * it before it encodes a request, so that the error never comes from inside json_encode().
     *
     * @internal
     * @throws \InvalidArgumentException when an extra field has no string name or repeats a typed field that is set
     */
    public function checkExtraFields(): void
    {
        [$values, $extra] = $this->fieldsAndExtra();
        self::checkExtra(array_keys($values), array_keys($extra));
        foreach ($values as $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item instanceof self) {
                    $item->checkExtraFields();
                }
            }
        }
    }

    /**
     * The body as a JSON object: the non-null properties, then the extra fields.
     *
     * @throws \InvalidArgumentException when an extra field has no string name or repeats a typed field that is set
     */
    public function jsonSerialize(): \stdClass
    {
        [$values, $extra] = $this->fieldsAndExtra();
        self::checkExtra(array_keys($values), array_keys($extra));
        foreach ($values as $key => $value) {
            if ($value instanceof Clear) {
                $values[$key] = null;
                continue;
            }
            if (is_array($value) && in_array($key, $this->objectFields(), true)) {
                $values[$key] = (object) $value;
            }
        }
        return (object) array_merge($values, $extra);
    }

    /**
     * A null typed field is not set, so an extra field can use its name. Then code that sends a field through extra
     * keeps working when a later version adds a typed parameter for it.
     *
     * @return array{0:array<string,mixed>,1:array<array-key,mixed>} the typed fields that are set and the extra fields
     */
    private function fieldsAndExtra(): array
    {
        $values = array_filter(get_object_vars($this), static fn (mixed $value): bool => $value !== null);
        $extra = $values['extra'] ?? [];
        unset($values['extra']);
        return [$values, is_array($extra) ? $extra : []];
    }

    /**
     * Takes only the field names, so that a stack trace of the error never holds the field values.
     *
     * @param list<string> $names the names of the typed fields that are set
     * @param list<array-key> $extra_names the names of the extra fields
     */
    private static function checkExtra(#[\SensitiveParameter] array $names, #[\SensitiveParameter] array $extra_names): void
    {
        foreach ($extra_names as $key) {
            if (!is_string($key) || in_array($key, $names, true)) {
                throw new \InvalidArgumentException('Extra field names must be strings and must not repeat a typed field that is set.');
            }
        }
    }
}
