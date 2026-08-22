<?php

/**
 * gqldb.TypedValue: (PropertyType type, bytes data, bool is_null).
 * Round-trips both ways — request parameters serialise it, responses parse it.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class TypedValue
{
    public int $type = 0;
    public string $data = '';
    public bool $isNull = false;

    /**
     * @param array{type?: int, data?: string, isNull?: bool} $data
     */
    public function __construct(array $data = [])
    {
        if (isset($data['type']))   { $this->type   = $data['type']; }
        if (isset($data['data']))   { $this->data   = $data['data']; }
        if (isset($data['isNull'])) { $this->isNull = $data['isNull']; }
    }

    public function serializeToString(): string
    {
        $out = '';
        if ($this->type !== 0) {
            $out .= Wire::tag(1, 0) . Wire::varint($this->type);
        }
        if ($this->data !== '') {
            $out .= Wire::writeLen(2, $this->data);
        }
        if ($this->isNull) {
            $out .= Wire::tag(3, 0) . Wire::varint(1);
        }
        return $out;
    }

    public function mergeFromString(string $b): void
    {
        $p = 0;
        $end = strlen($b);
        while ($p < $end) {
            $tag = Wire::readVarint($b, $p);
            $fn = $tag >> 3;
            $wt = $tag & 7;
            if ($fn === 1 && $wt === 0) {
                $this->type = Wire::readVarint($b, $p);
            } elseif ($fn === 2 && $wt === 2) {
                $this->data = Wire::readLen($b, $p);
            } elseif ($fn === 3 && $wt === 0) {
                $this->isNull = Wire::readVarint($b, $p) !== 0;
            } else {
                Wire::skip($b, $p, $wt);
            }
        }
    }

    public static function parse(string $b): self
    {
        $o = new self();
        $o->mergeFromString($b);
        return $o;
    }
}
