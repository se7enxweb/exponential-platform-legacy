<?php
// q.php <database> keys|run|create <sql>
[, $n, $do] = $argv; $db = getenv('DB'); $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$c = static fn (string $n): PDO => match ($db) { 'mysql' => new PDO("mysql:host=127.0.0.1;dbname=$n", 'root', '', $o), 'pgsql' => new PDO("pgsql:host=127.0.0.1;dbname=$n", 'site', '', $o), 'sqlite' => new PDO("sqlite:/db/$n.db", null, null, $o) };
if ($do === 'create') { if ($db !== 'sqlite') { $c($db === 'pgsql' ? 'site' : 'mysql')->exec("CREATE DATABASE $n" . ($db === 'pgsql' ? '' : ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci')); } exit; }
$d = $c($n);
if ($do === 'run') { $s = $d->query($argv[3]); if ($s->columnCount()) { foreach ($s->fetchAll(PDO::FETCH_NUM) as $r) { echo implode('|', $r), PHP_EOL; } } exit; }
if ($do === 'recorded') {
    $l = $d->query(match ($db) { 'mysql' => 'show tables', 'pgsql' => "select tablename from pg_tables where schemaname='public'", 'sqlite' => "select name from sqlite_master where type='table'" })->fetchAll(PDO::FETCH_COLUMN); $n = 0;
    foreach (preg_grep('/migration_versions$/', $l) as $t) { foreach ($d->query("select version from $t")->fetchAll(PDO::FETCH_COLUMN) as $v) { $n += (int) str_contains($v, $argv[3]); } }
    echo $n; exit;
}
foreach (['ezcontentbrowsebookmark', 'ibexa_content_bookmark'] as $t) {
    $q = match ($db) {
        'mysql' => "SELECT column_name FROM information_schema.key_column_usage WHERE table_schema=database() AND table_name='$t' AND referenced_table_name IS NOT NULL",
        'pgsql' => "SELECT a.attname FROM pg_constraint c JOIN pg_class r ON r.oid=c.conrelid JOIN pg_attribute a ON a.attrelid=r.oid AND a.attnum=ANY(c.conkey) WHERE c.contype='f' AND r.relname='$t'",
        'sqlite' => "SELECT \"from\" FROM pragma_foreign_key_list('$t')" };
    $k = $d->query($q)->fetchAll(PDO::FETCH_COLUMN); sort($k); if ($k) { echo $t, ': ', implode(',', $k), PHP_EOL; }
}
