<?php
// the script start-up of Exponential: without it no extension is active, so not the one that translates the table names
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup(); $script->initialize();
echo 'LEGACY database class: ', get_class( eZDB::instance() ), PHP_EOL;

// Exponential inside the project records its version, as its own setup and upgrades do
$db = eZDB::instance();
$db->query("DELETE FROM ezsite_data WHERE name IN ('ezpublish-version', 'ezpublish-release')");
$db->query("INSERT INTO ezsite_data (name, value) VALUES ('ezpublish-version', '6.0.14')");
echo 'LEGACY version entries: ', implode(', ', array_column($db->arrayQuery('SELECT name FROM ezsite_data ORDER BY name'), 'name')), '; error ', $db->errorMessage() ?: 'none', PHP_EOL;

eZExecution::cleanup(); eZExecution::setCleanExit();
