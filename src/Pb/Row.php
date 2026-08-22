<?php

/** gqldb.Row: repeated TypedValue values. Response-only. */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class Row
{
    /** @var TypedValue[] */
    public array $values = [];

    public function mergeFromString(string $b): void
    {
        $p = 0;
        $end = strlen($b);
        while ($p < $end) {
            $tag = Wire::readVarint($b, $p);
            $fn = $tag >> 3;
            $wt = $tag & 7;
            if ($fn === 1 && $wt === 2) {
                $this->values[] = TypedValue::parse(Wire::readLen($b, $p));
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
