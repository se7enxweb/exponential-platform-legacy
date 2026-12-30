<?php
// the script start-up of Exponential: without it no extension is active, so not the one that translates the table names
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup(); $script->initialize();
echo 'LEGACY database class: ', get_class( eZDB::instance() ), PHP_EOL;

$db = eZDB::instance(); $o = eZContentObject::fetch(1); $n = eZContentObjectTreeNode::fetch(2);
echo 'LEGACY object 1: ', $o ? $o->attribute('name') . ' (class ' . $o->attribute('class_identifier') . ')' : 'NOT FOUND', '; node 2: ', $n ? $n->attribute('name') : 'NOT FOUND', '; classes ', count(eZContentClass::fetchList()), '; admin ', eZUser::fetchByName('admin') ? 'found' : 'NOT FOUND', '; error ', $db->errorMessage() ?: 'none', PHP_EOL;

eZExecution::cleanup(); eZExecution::setCleanExit();
