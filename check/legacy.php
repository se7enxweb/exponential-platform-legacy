<?php

$db = eZDB::instance(); $o = eZContentObject::fetch(1); $n = eZContentObjectTreeNode::fetch(2);
echo 'LEGACY object 1: ', $o ? $o->attribute('name') . ' (class ' . $o->attribute('class_identifier') . ')' : 'NOT FOUND', '; node 2: ', $n ? $n->attribute('name') : 'NOT FOUND', '; classes ', count(eZContentClass::fetchList()), '; admin ', eZUser::fetchByName('admin') ? 'found' : 'NOT FOUND', '; error ', $db->errorMessage() ?: 'none', PHP_EOL;
