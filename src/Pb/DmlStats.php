<?php

/**
 * gqldb.DmlStats: the six write counters on a GqlResponse. Response-only.
 *
 * All fields are proto3 int64 — signed varint on the wire. Any missing field
 * defaults to 0 (proto3 rule).
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class DmlStats
{
    public int $insertedNodes = 0;
    public int $insertedEdges = 0;
    public int $deletedNodes = 0;
    public int $deletedEdges = 0;
    public int $setNodes = 0;
    public int $setEdges = 0;

    public function mergeFromString(string $b): void
    {
        $p = 0;
        $end = strlen($b);
        while ($p < $end) {
            $tag = Wire::readVarint($b, $p);
            $fn = $tag >> 3;
            $wt = $tag & 7;
            if ($wt !== 0) {
                Wire::skip($b, $p, $wt);
                continue;
            }
            $v = Wire::readVarint($b, $p);
            switch ($fn) {
                case 1: $this->insertedNodes = $v; break;
                case 2: $this->insertedEdges = $v; break;
                case 3: $this->deletedNodes  = $v; break;
                case 4: $this->deletedEdges  = $v; break;
                case 5: $this->setNodes      = $v; break;
                case 6: $this->setEdges      = $v; break;
                default: break; // proto3 forward-compat: ignore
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
