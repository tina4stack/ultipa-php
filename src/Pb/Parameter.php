<?php

/** gqldb.Parameter: (string name, TypedValue value). Request-only. */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class Parameter
{
    public string $name = '';
    public TypedValue $value;

    /**
     * @param array{name?: string, value?: TypedValue} $data
     */
    public function __construct(array $data = [])
    {
        $this->value = $data['value'] ?? new TypedValue();
        if (isset($data['name'])) {
            $this->name = $data['name'];
        }
    }

    public function serializeToString(): string
    {
        $out = '';
        if ($this->name !== '') {
            $out .= Wire::writeLen(1, $this->name);
        }
        // value is always emitted — the server needs a value slot even when
        // the payload happens to be all defaults (e.g. an explicit NULL).
        $out .= Wire::writeLen(2, $this->value->serializeToString());
        return $out;
    }
}
