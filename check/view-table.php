<?php
// the script start-up of Exponential: without it no extension is active, so not the one that translates the table names
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup(); $script->initialize();
echo 'LEGACY database class: ', get_class( eZDB::instance() ), PHP_EOL;
// Exponential's own way to add the table, as its setup does
$m = array(); $r = expBookmarkView::install( null, $m ); expBookmarkView::reset();
echo 'LEGACY table added by Exponential: ', var_export( $r, true ), ' ', json_encode( $m ), PHP_EOL;

eZExecution::cleanup(); eZExecution::setCleanExit();
