<?php
// the Platform's list of bookmarks of the administrator, as its administration loads it; argument: location to bookmark first
$k = new App\Kernel('prod', false); $k->boot(); $r = $k->getContainer()->get('ibexa.api.repository');
$r->getPermissionResolver()->setCurrentUserReference($r->getUserService()->loadUser(14)); $s = $r->getBookmarkService();
$l = $r->getLocationService()->loadLocation(2);
if (!$s->isBookmarked($l)) { $s->createBookmark($l); }
$b = $s->loadBookmarks(0, 10); echo 'PLATFORM list: ', count($b->items), ' item(s), count ', $b->totalCount, ', locations ', implode(',', array_map(fn($x) => $x->id, $b->items)), PHP_EOL;
