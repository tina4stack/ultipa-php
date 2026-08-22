<?php

/**
 * gqldb.LoginResponse. Response-only. Zero-arg constructor + mergeFromString
 * is the contract grpc/grpc's `AbstractCall::_deserializeResponse` requires.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class LoginResponse
{
    /**
     * uint64 session_id. On the wire it's a varint; on 64-bit PHP the bit
     * pattern round-trips through the native signed int64. `sprintf('%u', $x)`
     * turns it back into the unsigned decimal for the metadata header.
     */
    public int $sessionId = 0;
    public string $serverVersion = '';
    /** @var string[] */
    public array $roles = [];
    public bool $isCluster = false;
    public string $clusterId = '';
    public int $partitionCount = 0;
    /** @var string[] */
    public array $capabilities = [];
    public string $currentGraph = '';
    public int $timeCostNs = 0;
    public int $diskCostNs = 0;
    public int $computeCostNs = 0;

    public function mergeFromString(string $b): void
    {
        $p = 0;
        $end = strlen($b);
        while ($p < $end) {
            $tag = Wire::readVarint($b, $p);
            $fn = $tag >> 3;
            $wt = $tag & 7;
            if     ($fn === 1  && $wt === 0) { $this->sessionId      = Wire::readVarint($b, $p); }
            elseif ($fn === 2  && $wt === 2) { $this->serverVersion  = Wire::readString($b, $p); }
            elseif ($fn === 3  && $wt === 2) { $this->roles[]        = Wire::readString($b, $p); }
            elseif ($fn === 10 && $wt === 0) { $this->isCluster      = Wire::readVarint($b, $p) !== 0; }
            elseif ($fn === 11 && $wt === 2) { $this->clusterId      = Wire::readString($b, $p); }
            elseif ($fn === 12 && $wt === 0) { $this->partitionCount = Wire::readVarint($b, $p); }
            elseif ($fn === 20 && $wt === 2) { $this->capabilities[] = Wire::readString($b, $p); }
            elseif ($fn === 21 && $wt === 2) { $this->currentGraph   = Wire::readString($b, $p); }
            elseif ($fn === 22 && $wt === 0) { $this->timeCostNs     = Wire::readVarint($b, $p); }
            elseif ($fn === 23 && $wt === 0) { $this->diskCostNs     = Wire::readVarint($b, $p); }
            elseif ($fn === 24 && $wt === 0) { $this->computeCostNs  = Wire::readVarint($b, $p); }
            else { Wire::skip($b, $p, $wt); }
        }
    }
}
