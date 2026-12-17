<?php

declare(strict_types=1);

namespace Tina4\Ultipa;

use Tina4\Ultipa\Pb\GqlResponse;

/**
 * A gqldb result set - columns + rows, shaped like Tina4's DatabaseResult.
 */
class Result implements \IteratorAggregate, \Countable
{
    /** @var string[] */
    public array $columns;
    /** @var array<int, array<int, mixed>> decoded rows (lists of PHP values) */
    public array $rows;
    public int $rowCount;
    public int $rowsAffected;
    /** @var string[] */
    public array $warnings;
    public string $currentGraph;
    /** @var array<string, int> */
    public array $dmlStats;

    public function __construct(GqlResponse $resp)
    {
        $this->columns = $resp->columns;

        $this->rows = [];
        foreach ($resp->rows as $row) {
            $decoded = [];
            foreach ($row->values as $v) {
                $decoded[] = Codec::decode($v);
            }
            $this->rows[] = $decoded;
        }

        $this->rowCount = $resp->rowCount;
        $this->rowsAffected = $resp->rowsAffected;
        $this->currentGraph = $resp->currentGraph;
        $this->warnings = $resp->warnings;

        $d = $resp->dmlStats;
        $this->dmlStats = $d === null ? [
            'inserted_nodes' => 0, 'inserted_edges' => 0,
            'deleted_nodes' => 0, 'deleted_edges' => 0,
            'set_nodes' => 0, 'set_edges' => 0,
        ] : [
            'inserted_nodes' => $d->insertedNodes,
            'inserted_edges' => $d->insertedEdges,
            'deleted_nodes' => $d->deletedNodes,
            'deleted_edges' => $d->deletedEdges,
            'set_nodes' => $d->setNodes,
            'set_edges' => $d->setEdges,
        ];
    }

    /**
     * Add the rows of a further streamed batch: columns from the first batch,
     * rows and warnings joined, row count = total rows.
     */
    public function extend(GqlResponse $resp): self
    {
        if (empty($this->columns)) {
            $this->columns = $resp->columns;
        }
        foreach ($resp->rows as $row) {
            $decoded = [];
            foreach ($row->values as $v) {
                $decoded[] = Codec::decode($v);
            }
            $this->rows[] = $decoded;
        }
        $this->rowCount = count($this->rows);
        $this->warnings = array_merge($this->warnings, $resp->warnings);
        return $this;
    }

    /**
     * Rows as associative arrays keyed by column name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dicts(): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            $out[] = array_combine($this->columns, $row);
        }
        return $out;
    }

    /**
     * The first cell of the first row, or null.
     *
     * @return mixed
     */
    public function scalar()
    {
        if (empty($this->rows) || !array_key_exists(0, $this->rows[0])) {
            return null;
        }
        return $this->rows[0][0];
    }

    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->dicts());
    }

    public function count(): int
    {
        return count($this->rows);
    }
}
