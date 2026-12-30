<?php
// Exponential's own way to add the table, as its setup does
$m = array(); $r = expBookmarkView::install( null, $m ); expBookmarkView::reset();
echo 'LEGACY table added by Exponential: ', var_export( $r, true ), ' ', json_encode( $m ), PHP_EOL;
