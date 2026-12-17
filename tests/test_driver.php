<?php

/**
 * Live, no-mock tests for the Ultipa PHP driver against a real gqldb server.
 *
 *   TINA4_TEST_ULTIPA_URL=ultipa://admin:C8e1234!@192.168.88.99:60071 php tests/test_driver.php
 *
 * Uses the existing `default` graph (the community edition caps graph count), with a
 * dedicated `Tina4TestPhp` label it inserts and deletes, so it never mutates real data
 * and never collides with the other language drivers.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Tina4\Ultipa\Client;
use Tina4\Ultipa\Codec;
use Tina4\Ultipa\ConnectError;
use Tina4\Ultipa\UltipaError;

$URL = getenv('TINA4_TEST_ULTIPA_URL') ?: 'ultipa://admin:C8e1234!@192.168.88.99:60071';
$GRAPH = getenv('TINA4_TEST_ULTIPA_GRAPH') ?: 'default';
$LABEL = 'Tina4TestPhp';
$VIZLABEL = 'Tina4VizPhp';

$failures = 0;

function check(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new AssertionError($msg);
    }
}

function cleanup(Client $db, string $label): void
{
    try {
        $db->execute("MATCH (n:{$label}) DETACH DELETE n");
    } catch (UltipaError $e) {
        // ignore
    }
}

function test_scalar_roundtrip(Client $db): void
{
    $r = $db->query("RETURN 1 AS n, 'hi' AS s, 3.14 AS f, true AS b");
    check($r->columns === ['n', 's', 'f', 'b'], 'columns: ' . json_encode($r->columns));
    $row = $r->rows[0];
    check($row[0] === 1, 'n: ' . var_export($row[0], true));
    check($row[1] === 'hi', 's: ' . var_export($row[1], true));
    check(abs($row[2] - 3.14) < 1e-9, 'f: ' . var_export($row[2], true));
    check($row[3] === true, 'b: ' . var_export($row[3], true));
    echo "PASS scalar-roundtrip  (server {$db->serverVersion})\n";
}

function test_node_write_read(Client $db, string $label): void
{
    $w = $db->execute("INSERT (:{$label} {name: 'Alice', age: 30}), (:{$label} {name: 'Bob', age: 25})");
    check($w->dmlStats['inserted_nodes'] === 2, 'inserted_nodes: ' . json_encode($w->dmlStats));
    $r = $db->query(
        "MATCH (n:{$label}) WHERE n.name = \$name RETURN n.name AS name, n.age AS age",
        ['name' => 'Alice']
    );
    check($r->dicts() === [['name' => 'Alice', 'age' => 30]], 'dicts: ' . json_encode($r->dicts()));
    echo "PASS node-write-read   (INSERT 2 nodes, matched Alice/30 by param)\n";
}

function test_node_decode(Client $db, string $label): void
{
    $w = $db->execute(
        "INSERT (a:{$label} {name: 'Alice', age: 30}), (b:{$label} {name: 'Bob', age: 25})"
    );
    check($w->dmlStats['inserted_nodes'] === 2, 'inserted_nodes: ' . json_encode($w->dmlStats));

    $r = $db->query("MATCH (n:{$label} {name: 'Alice'}) RETURN n");
    $node = $r->rows[0][0];
    check(is_array($node), 'node must decode to an array: ' . var_export($node, true));
    check(($node['_kind'] ?? null) === 'node', "_kind: " . json_encode($node));
    check(($node['labels'] ?? null) === [$label], 'labels: ' . json_encode($node['labels'] ?? null));
    // Property order follows the label's server-side schema, not insert order, so
    // compare key/value pairs order-independently.
    $props = $node['properties'] ?? [];
    ksort($props);
    check(
        $props === ['age' => 30, 'name' => 'Alice'],
        'properties: ' . json_encode($node['properties'] ?? null)
    );
    check(!empty($node['id']), 'node id must be present: ' . json_encode($node['id'] ?? null));
    echo "PASS node-decode       (RETURN n -> node {$node['id']}, labels/props matched)\n";
}

function test_edge_decode(Client $db, string $label): void
{
    $w = $db->execute(
        "MATCH (a:{$label} {name: 'Alice'}), (b:{$label} {name: 'Bob'}) " .
        "INSERT (a)-[:KNOWS {since: 2020}]->(b)"
    );
    check($w->dmlStats['inserted_edges'] === 1, 'inserted_edges: ' . json_encode($w->dmlStats));

    $r = $db->query("MATCH (:{$label})-[e:KNOWS]->(:{$label}) RETURN e");
    $edge = $r->rows[0][0];
    check(is_array($edge), 'edge must decode to an array: ' . var_export($edge, true));
    check(($edge['_kind'] ?? null) === 'edge', "_kind: " . json_encode($edge));
    check(($edge['type'] ?? null) === 'KNOWS', 'type: ' . json_encode($edge['type'] ?? null));
    check(
        ($edge['properties'] ?? null) === ['since' => 2020],
        'properties: ' . json_encode($edge['properties'] ?? null)
    );
    check(!empty($edge['from']), 'edge from must be present: ' . json_encode($edge['from'] ?? null));
    check(!empty($edge['to']), 'edge to must be present: ' . json_encode($edge['to'] ?? null));
    echo "PASS edge-decode       (RETURN e -> KNOWS {$edge['from']}->{$edge['to']}, since=2020)\n";
}

function test_list_decode(Client $db): void
{
    // SHOW NODE LABELS returns a `label` column of PropertyType LIST; each cell
    // is a one-element list like ["Person"].
    $r = $db->query('SHOW NODE LABELS');
    check(in_array('label', $r->columns, true), 'columns must include label: ' . json_encode($r->columns));
    check(!empty($r->rows), 'SHOW NODE LABELS must return at least one row');
    $idx = array_search('label', $r->columns, true);
    $cell = $r->rows[0][$idx];
    check(is_array($cell), 'label cell must decode to a PHP array: ' . var_export($cell, true));
    check(
        isset($cell[0]) && is_string($cell[0]) && $cell[0] !== '',
        'first list element must be a non-empty string: ' . json_encode($cell)
    );
    echo "PASS list-decode       (SHOW NODE LABELS -> label[0] = '{$cell[0]}')\n";
}

function test_map_decode(Client $db): void
{
    // db.overview() returns a MAP (PropertyType 16) — wire-identical to a
    // node/edge property block. It must decode to a PHP associative array.
    $r = $db->query('RETURN db.overview()');
    check(!empty($r->rows), 'RETURN db.overview() must return at least one row');
    $ov = $r->rows[0][0];
    check(is_array($ov), 'overview must decode to a PHP array: ' . var_export($ov, true));

    $lc = $ov['labelCounts'] ?? null;
    check(is_array($lc) && !empty($lc), 'labelCounts must be a non-empty array: ' . json_encode(array_keys($ov)));
    $first = $lc[0];
    check(
        isset($first['label'], $first['count'], $first['type']),
        'first labelCount needs label/count/type: ' . json_encode($first)
    );
    check(is_int($first['count']), 'labelCount count must be an int: ' . json_encode($first));

    // Every count must be numeric; the labels themselves depend on what the
    // graph holds, so no seeded label is required.
    $byLabel = [];
    foreach ($lc as $entry) {
        check(is_int($entry['count']), 'labelCount count must be an int: ' . json_encode($entry));
        $byLabel[$entry['label']] = $entry['count'];
    }

    $ep = $ov['edgePatterns'] ?? null;
    check(is_array($ep), 'edgePatterns must be an array: ' . json_encode(array_keys($ov)));
    if (!empty($ep)) {
        check(
            isset($ep[0]['fromLabel'], $ep[0]['edgeLabel'], $ep[0]['toLabel'], $ep[0]['edgeCount']),
            'first edgePattern needs fromLabel/edgeLabel/toLabel/edgeCount: ' . json_encode($ep[0])
        );
    }

    printf("PASS map-decode        (db.overview: %d labels, %d edge patterns)\n", count($lc), count($ep));
}

function test_datetime_decode(Client $db): void
{
    // SHOW USERS returns a `created_at` column of PropertyType DATETIME/TIMESTAMP
    // (8-byte LE uint64 unix time). It must decode to an ISO-8601
    // 'YYYY-MM-DD HH:MM:SS' UTC string, not raw bytes.
    $r = $db->query('SHOW USERS');
    check(in_array('created_at', $r->columns, true), 'columns must include created_at: ' . json_encode($r->columns));
    check(!empty($r->rows), 'SHOW USERS must return at least one row');
    $idx = array_search('created_at', $r->columns, true);
    $cell = $r->rows[0][$idx];
    check(is_string($cell), 'created_at must decode to a string: ' . var_export($cell, true));
    check(
        (bool) preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cell),
        'created_at must be ISO-8601 YYYY-MM-DD HH:MM:SS: ' . var_export($cell, true)
    );
    echo "PASS datetime-decode   (SHOW USERS -> created_at = '{$cell}')\n";
}

function test_date_decimal_decode(Client $db): void
{
    // DATE (PropertyType 21): 4 bytes uint16 LE year + uint8 month + uint8 day,
    // formatted 'YYYY-MM-DD'. DECIMAL (PropertyType 13): a precision-preserving
    // UTF-8 string returned as-is (never float-cast).
    $r = $db->query("RETURN date('2026-08-21') AS d, cast(3.14 AS decimal) AS m");
    check($r->columns === ['d', 'm'], 'columns: ' . json_encode($r->columns));
    $row = $r->rows[0];
    check($row[0] === '2026-08-21', 'date: ' . var_export($row[0], true));
    check($row[1] === '3.14', 'decimal: ' . var_export($row[1], true));
    echo "PASS date-decimal      (date -> '{$row[0]}', decimal -> '{$row[1]}')\n";
}

function test_all_types_decode(Client $db): void
{
    // The full authoritative gqldb type set: temporal / spatial / interval / vector.
    $r = $db->query(
        "RETURN time('10:30:00') AS t, " .
        "zoned_datetime('2026-08-21T10:30:00+02:00') AS zdt, " .
        "point({x: 1.5, y: 2.5}) AS p, vector([1.0, 2.0, 3.0]) AS v, " .
        "duration('P1Y2M') AS ym, duration('PT1H30M') AS ds"
    );
    $row = $r->dicts()[0];
    check($row['t'] === '10:30:00', 't: ' . var_export($row['t'], true));
    check($row['zdt'] === '2026-08-21 10:30:00+02:00', 'zdt: ' . var_export($row['zdt'], true));
    check(is_array($row['p']), 'p must be an array: ' . var_export($row['p'], true));
    check(
        $row['p']['x'] === 1.5 && $row['p']['y'] === 2.5 && $row['p']['srid'] === 7203,
        'point: ' . json_encode($row['p'])
    );
    check($row['v'] === [1.0, 2.0, 3.0], 'vector: ' . json_encode($row['v']));
    check($row['ym'] === ['months' => 14], 'year-to-month: ' . json_encode($row['ym']));
    check(
        $row['ds'] === ['seconds' => 5400, 'nanoseconds' => 0],
        'day-to-second: ' . json_encode($row['ds'])
    );
    echo "PASS all-types         (time/zoned-dt/point/vector/year-month/day-second)\n";
}

function test_path_decode(Client $db, string $label): void
{
    // A whole PATH value: node/edge composites nested inside, each node carrying
    // its 8-byte internal-id trailer (uuid). Its own two nodes and edge under the
    // test label, so it needs no seeded data.
    $db->execute("INSERT (:{$label} {name: 'P1'})-[:KNOWS]->(:{$label} {name: 'P2'})");
    $r = $db->query("MATCH p = (n:{$label})-[e:KNOWS]->(m:{$label}) RETURN p LIMIT 1");
    check(!empty($r->rows), 'MATCH path must return at least one row');
    $p = $r->rows[0][0];
    check(is_array($p), 'path must decode to an array: ' . var_export($p, true));
    check(($p['_kind'] ?? null) === 'path', '_kind: ' . json_encode($p['_kind'] ?? null));
    check(count($p['nodes']) === 2, 'path must have 2 nodes: ' . json_encode(count($p['nodes'])));
    check(count($p['edges']) === 1, 'path must have 1 edge: ' . json_encode(count($p['edges'])));
    check(($p['nodes'][0]['_kind'] ?? null) === 'node', 'first path element must be a node');
    check(($p['edges'][0]['_kind'] ?? null) === 'edge', 'path edge must be an edge');
    check(
        !empty($p['nodes'][0]['uuid']),
        'node should carry the 8-byte internal-id trailer: ' . json_encode($p['nodes'][0]['uuid'] ?? null)
    );
    printf(
        "PASS path-decode       (%d nodes, %d edge, uuid trailer present)\n",
        count($p['nodes']),
        count($p['edges'])
    );
}

function test_blob_roundtrip(Client $db): void
{
    // A real 1x1 PNG stored as a BLOB property and read back byte-for-byte.
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M8AAAMBAQDJ/pLvAAAAAElFTkSuQmCC'
    );
    $db->execute('MATCH (n:Tina4BlobPhp) DETACH DELETE n');
    try {
        $db->execute(
            "INSERT (:Tina4BlobPhp {name: 'pic', photo: \$img})",
            ['img' => Codec::blob($png)]
        );
        $node = $db->query('MATCH (n:Tina4BlobPhp) RETURN n')->rows[0][0];
        $got = $node['properties']['photo'];
        check(is_string($got), 'BLOB must decode to a byte string: ' . gettype($got));
        check($got === $png, 'BLOB roundtrip: ' . strlen($got) . ' bytes != ' . strlen($png));
    } finally {
        $db->execute('MATCH (n:Tina4BlobPhp) DETACH DELETE n');
    }
    printf("PASS blob-roundtrip    (stored+read a %d-byte PNG intact)\n", strlen($png));
}

function test_write_fails_loud(Client $db): void
{
    try {
        $db->execute('THIS IS NOT GQL');
        throw new AssertionError('a bad statement must throw, not return');
    } catch (UltipaError $e) {
        check($e->ultipaMessage !== '', 'error message must be non-empty');
    }
    echo "PASS write-fails-loud\n";
}

function test_large_read(Client $db): void
{
    // 6.3.x refuses a result this size on the plain Gql call ("result set too large,
    // use streaming API"); query() reads it through GqlStream instead, and stream()
    // yields it a batch at a time.
    $n = 25000;
    $r = $db->query("UNWIND range(1, {$n}) AS x RETURN x");
    check(
        count($r) === $n && $r->rows[0] === [1] && $r->rows[$n - 1] === [$n],
        'query(): ' . count($r) . ' rows, first ' . json_encode($r->rows[0] ?? null)
    );
    check($r->rowCount === $n, 'rowCount: ' . $r->rowCount);
    $seen = 0;
    $last = null;
    foreach ($db->stream("UNWIND range(1, {$n}) AS x RETURN x") as $row) {
        $seen++;
        $last = $row;
    }
    check($seen === $n && $last === ['x' => $n], "stream(): {$seen} rows, last " . json_encode($last));
    echo "PASS large-read        ({$n} rows by query() and by stream())\n";
}

function test_connect_timeout(): void
{
    $started = microtime(true);
    try {
        (new Client('10.255.255.1', 60061, 'admin', 'x', null, 2.0))->connect();
        throw new AssertionError('expected ConnectError');
    } catch (ConnectError $e) {
        $elapsed = microtime(true) - $started;
        check($e->host === '10.255.255.1' && $e->port === 60061, 'host/port on error');
        check($elapsed < 5, sprintf('timeout not honoured: %.2fs', $elapsed));
        printf("PASS connect-timeout   (%s, elapsed %.2fs)\n", $e->getMessage(), $elapsed);
    }
}

$db = Client::fromUrl($URL, ['connectTimeout' => 8.0])->connect();
$db->graph = $GRAPH; // data queries need a graph in RBAC mode

cleanup($db, $LABEL);
cleanup($db, $VIZLABEL);
try {
    test_scalar_roundtrip($db);
    test_node_write_read($db, $LABEL);
    test_node_decode($db, $VIZLABEL);
    test_edge_decode($db, $VIZLABEL);
    test_list_decode($db);
    test_map_decode($db);
    test_datetime_decode($db);
    test_date_decimal_decode($db);
    test_all_types_decode($db);
    test_path_decode($db, $LABEL);
    test_blob_roundtrip($db);
    test_write_fails_loud($db);
    test_large_read($db);
} finally {
    cleanup($db, $LABEL);
    cleanup($db, $VIZLABEL);
    $db->close();
}
test_connect_timeout();

echo "\nALL DRIVER TESTS PASSED\n";
