<?php

/** gqldb.GqlResponse: column names + rows + counts + optional dml stats. */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class GqlResponse
{
    /** @var string[] */
    public array $columns = [];
    /** @var Row[] */
    public array $rows = [];
    public int $rowCount = 0;
    public bool $hasMore = false;
    /** @var string[] */
    public array $warnings = [];
    public int $rowsAffected = 0;
    public string $currentGraph = '';
    public int $timeCostNs = 0;
    public int $diskCostNs = 0;
    public int $computeCostNs = 0;
    public ?DmlStats $dmlStats = null;

    public function mergeFromString(string $b): void
    {
        $p = 0;
        $end = strlen($b);
        while ($p < $end) {
            $tag = Wire::readVarint($b, $p);
            $fn = $tag >> 3;
            $wt = $tag & 7;
            if     ($fn === 1  && $wt === 2) { $this->columns[]     = Wire::readString($b, $p); }
            elseif ($fn === 2  && $wt === 2) { $this->rows[]        = Row::parse(Wire::readLen($b, $p)); }
            elseif ($fn === 3  && $wt === 0) { $this->rowCount      = Wire::readVarint($b, $p); }
            elseif ($fn === 4  && $wt === 0) { $this->hasMore       = Wire::readVarint($b, $p) !== 0; }
            elseif ($fn === 5  && $wt === 2) { $this->warnings[]    = Wire::readString($b, $p); }
            elseif ($fn === 6  && $wt === 0) { $this->rowsAffected  = Wire::readVarint($b, $p); }
            elseif ($fn === 7  && $wt === 2) { $this->currentGraph  = Wire::readString($b, $p); }
            elseif ($fn === 8  && $wt === 0) { $this->timeCostNs    = Wire::readVarint($b, $p); }
            elseif ($fn === 9  && $wt === 0) { $this->diskCostNs    = Wire::readVarint($b, $p); }
            elseif ($fn === 10 && $wt === 0) { $this->computeCostNs = Wire::readVarint($b, $p); }
            elseif ($fn === 11 && $wt === 2) { $this->dmlStats      = DmlStats::parse(Wire::readLen($b, $p)); }
            else { Wire::skip($b, $p, $wt); }
        }
    }
}
