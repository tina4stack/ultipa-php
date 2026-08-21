<?php

/**
 * Populate an Ultipa community-edition instance with a small demo social/work graph
 * — people (with photos), companies, projects, skills and their relationships — so you
 * can try the driver and GQL queries against real data in seconds.
 *
 *     php examples/seed.php ultipa://admin:PASSWORD@HOST:60061
 *     # graph defaults to "default"; override with TINA4_ULTIPA_GRAPH
 *
 * Re-running is safe: it clears the demo labels (Person/Company/Project/Skill) first.
 * Photos are 64px JPEGs of AI-generated, non-existent people (thispersondoesnotexist.com),
 * stored as BLOB properties — a nice demo of binary round-tripping through gqldb.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Tina4\Ultipa\Client;
use Tina4\Ultipa\Codec;

$DATA = __DIR__ . '/sample_data';
$LABELS = ['Person', 'Company', 'Project', 'Skill'];

$url = $argv[1] ?? getenv('TINA4_ULTIPA_URL') ?: 'ultipa://admin:C8e1234!@localhost:60061';
$graph = getenv('TINA4_ULTIPA_GRAPH') ?: 'default';

/** @return array<string, mixed> */
function load_people(string $data): array
{
    $json = file_get_contents($data . '/people.json');
    return json_decode($json, true);
}

function face(string $data, string $name): string
{
    return file_get_contents($data . '/faces/' . $name);
}

$db = Client::fromUrl($url, ['connectTimeout' => 8.0])->connect();
$db->graph = $graph;
$data = load_people($DATA);

echo "Seeding demo graph into '{$graph}' on {$db->serverVersion} …\n";

foreach ($LABELS as $lbl) {                          // clean slate for the demo labels
    $db->execute("MATCH (n:{$lbl}) DETACH DELETE n");
}
foreach ($data['companies'] as $c) {
    $db->execute('INSERT (:Company {name: $n})', ['n' => $c]);
}
foreach ($data['projects'] as $pr) {
    $db->execute('INSERT (:Project {name: $n})', ['n' => $pr]);
}
foreach ($data['skills'] as $s) {
    $db->execute('INSERT (:Skill {name: $n})', ['n' => $s]);
}
foreach ($data['people'] as $p) {                    // people carry a photo BLOB
    $db->execute(
        'INSERT (:Person {name: $name, title: $title, city: $city, photo: $photo})',
        [
            'name' => $p['name'],
            'title' => $p['title'],
            'city' => $p['city'],
            'photo' => Codec::blob(face($DATA, $p['face'])),
        ]
    );
}

$edges = 0;
$link = function (string $aLbl, string $a, string $rel, string $bLbl, string $b) use ($db, &$edges): void {
    $db->execute(
        "MATCH (a:{$aLbl} {name: \$a}), (b:{$bLbl} {name: \$b}) INSERT (a)-[:{$rel}]->(b)",
        ['a' => $a, 'b' => $b]
    );
    $edges++;
};

foreach ($data['people'] as $p) {
    $link('Person', $p['name'], 'WORKS_AT', 'Company', $p['company']);
    foreach ($p['skills'] as $s) {
        $link('Person', $p['name'], 'HAS_SKILL', 'Skill', $s);
    }
    foreach ($p['projects'] as $pr) {
        $link('Person', $p['name'], 'CONTRIBUTES_TO', 'Project', $pr);
    }
    foreach ($p['knows'] as $k) {
        $link('Person', $p['name'], 'KNOWS', 'Person', $k);
    }
}
foreach ($data['manages'] as [$mgr, $rep]) {
    $link('Person', $mgr, 'MANAGES', 'Person', $rep);
}

printf(
    "  %d people · %d companies · %d projects · %d skills · %d relationships\n",
    count($data['people']),
    count($data['companies']),
    count($data['projects']),
    count($data['skills']),
    $edges
);
echo "Done. Try:  MATCH (n:Person)-[e]->(m) RETURN n, e, m LIMIT 100\n";
$db->close();
