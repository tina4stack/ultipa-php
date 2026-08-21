<?php

declare(strict_types=1);

namespace Tina4\Ultipa;

use Gqldb\GqlResponse;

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
        $this->columns = [];
        foreach ($resp->getColumns() as $c) {
            $this->columns[] = $c;
        }

        $this->rows = [];
        foreach ($resp->getRows() as $row) {
            $decoded = [];
            foreach ($row->getValues() as $v) {
                $decoded[] = Codec::decode($v);
            }
            $this->rows[] = $decoded;
        }

        $this->rowCount = (int) $resp->getRowCount();
        $this->rowsAffected = (int) $resp->getRowsAffected();
        $this->currentGraph = $resp->getCurrentGraph();

        $this->warnings = [];
        foreach ($resp->getWarnings() as $w) {
            $this->warnings[] = $w;
        }

        $d = $resp->getDmlStats();
        $this->dmlStats = $d === null ? [
            'inserted_nodes' => 0, 'inserted_edges' => 0,
            'deleted_nodes' => 0, 'deleted_edges' => 0,
            'set_nodes' => 0, 'set_edges' => 0,
        ] : [
            'inserted_nodes' => (int) $d->getInsertedNodes(),
            'inserted_edges' => (int) $d->getInsertedEdges(),
            'deleted_nodes' => (int) $d->getDeletedNodes(),
            'deleted_edges' => (int) $d->getDeletedEdges(),
            'set_nodes' => (int) $d->getSetNodes(),
            'set_edges' => (int) $d->getSetEdges(),
        ];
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
