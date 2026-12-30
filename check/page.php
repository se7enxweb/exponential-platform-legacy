<?php
// run by the Exponential inside the project: a bookmark of a system page
$db = eZDB::instance();
echo 'LEGACY table of system page bookmarks: ', expBookmarkView::isAvailable() ? 'there' : 'missing', PHP_EOL;
try { $b = expBookmarkView::createNew( 14, 'setup/info', 'System page' ); echo 'LEGACY bookmark: ', $b ? 'made, id ' . $b->attribute( 'id' ) . ', node_id ' . $b->attribute( 'node_id' ) : 'NOT MADE', PHP_EOL; }
catch ( Throwable $e ) { echo 'LEGACY bookmark FAILED: ', get_class( $e ), ' ', $e->getMessage(), PHP_EOL; }
while ( $db->transactionCounter() > 0 ) $db->rollback();
echo 'LEGACY database error: ', $db->errorMessage() ?: 'none', PHP_EOL;
