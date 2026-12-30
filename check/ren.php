<?php
// ren.php load|state|record|release <database>: a database made from the schema and first contents of Exponential itself
$pg = getenv('DB') === 'pgsql'; [, $do, $n] = $argv; $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$c = static fn ($n) => $pg ? new PDO("pgsql:host=127.0.0.1;dbname=$n", 'site', '', $o) : new PDO("mysql:host=127.0.0.1;dbname=$n", 'root', '', $o);
if (in_array($do, ['load', 'create'], true)) { $c($pg ? 'site' : 'mysql')->exec("CREATE DATABASE $n" . ($pg ? '' : ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci')); }
if ($do === 'load') {
    $d = $c($n); if (!$pg) { $d->exec("SET SESSION sql_mode=''"); }
    foreach ([($pg ? 'postgresql' : 'mysql') . '/kernel_schema.sql', 'common/cleandata.sql'] as $f) {
        foreach (preg_split('/;\s*$/m', file_get_contents("/x/ezpublish_legacy/kernel/sql/$f")) as $q) { if (trim($q) !== '') { try { $d->exec($q); } catch (PDOException $e) { echo "$f: ", substr($e->getMessage(), 0, 160), PHP_EOL; } } }
    }
}
$d = $c($n);
if ($do === 'release') { $d->exec("INSERT INTO ezsite_data (name, value) VALUES ('ibexa-release', '4.6')"); }
$l = $d->query($pg ? "select tablename from pg_tables where schemaname='public' order by 1" : 'show tables')->fetchAll(PDO::FETCH_COLUMN); sort($l); $r = [];
foreach ($l as $t) { $r[$t] = (int) $d->query("select count(*) from $t")->fetchColumn(); }
$ez = array_filter($r, static fn ($t) => str_starts_with($t, 'ez'), ARRAY_FILTER_USE_KEY);
printf("%s %s: %d tables, %d ez*, %d ibexa_*, checksum of ez* names and rows %s; ezcontentobject %s, ibexa_content %s\n", getenv('DB'), $n, count($r), count($ez), count(preg_grep('/^ibexa_/', $l)), substr(md5(json_encode($ez)), 0, 8), $r['ezcontentobject'] ?? 'MISSING', $r['ibexa_content'] ?? 'none');
if (isset($r['ezsite_data'])) { echo '  ezsite_data: ', implode(', ', $d->query('select name from ezsite_data order by 1')->fetchAll(PDO::FETCH_COLUMN)), PHP_EOL; }
foreach (preg_grep('/migration/', $l) as $t) { try { echo "  recorded in $t: ", implode(', ', array_map(static fn ($v) => substr(strrchr($v, '\\') ?: $v, 1), $d->query("select version from $t")->fetchAll(PDO::FETCH_COLUMN))), PHP_EOL; } catch (PDOException) {} }
