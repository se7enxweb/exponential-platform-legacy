<?php
/**
 * After an installation: Exponential saves a bookmark folder with a bookmark, a collected form
 * entry and an RSS export, reads each back from the database and removes them.
 *
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script ../tests/DualKernel/legacy_saves.php
 *
 * The work runs as the administrator (user id 14). Prints PASS or FAIL; exit code 0 or 1.
 */

require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Saves into the tables of Exponential',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$script->initialize();

$db = eZDB::instance();
$failed = array();
$check = function ( $what, $sql, array $expected ) use ( $db, &$failed )
{
    $rows = $db->arrayQuery( $sql );
    $row = is_array( $rows ) && count( $rows ) === 1 ? array_map( 'strval', $rows[0] ) : null;
    if ( $row != $expected )
        $failed[] = "$what: read back " . json_encode( $rows ) . ', expected ' . json_encode( $expected );
};

$userID = 14;
$admin = eZUser::fetch( $userID );
eZUser::setCurrentlyLoggedInUser( $admin, $userID );

try
{
    $folder = eZContentBrowseBookmarkFolder::createNew( $userID, 'Saved folder' );
    $folderID = (int)$folder->attribute( 'id' );
    $bookmark = eZContentBrowseBookmark::createNew( $userID, 2, 'Saved bookmark', $folderID );
    $check( 'bookmark folder', "SELECT name FROM expbookmark_folder WHERE id = $folderID", array( 'name' => 'Saved folder' ) );
    $check( 'bookmark', "SELECT name, folder_id FROM ezcontentbrowsebookmark WHERE user_id = $userID AND node_id = 2",
            array( 'name' => 'Saved bookmark', 'folder_id' => (string)$folderID ) );

    $collection = eZInformationCollection::create( 1, 'saved-by-the-check' );
    $collection->store();
    $collectionID = (int)$collection->attribute( 'id' );
    $entry = eZInformationCollectionAttribute::create( $collectionID );
    $entry->setAttribute( 'contentobject_id', 1 );
    $entry->setAttribute( 'data_text', 'Saved entry' );
    $entry->store();
    $check( 'form entry', "SELECT c.user_identifier, a.data_text FROM ezinfocollection c, ezinfocollection_attribute a WHERE a.informationcollection_id = c.id AND c.id = $collectionID",
            array( 'user_identifier' => 'saved-by-the-check', 'data_text' => 'Saved entry' ) );

    $export = eZRSSExport::create( $userID );
    $export->setAttribute( 'title', 'Saved feed' );
    $export->setAttribute( 'opml_head', 'Saved head' );
    $export->store();
    $exportID = (int)$export->attribute( 'id' );
    $check( 'RSS export', "SELECT title, opml_head FROM ezrss_export WHERE id = $exportID", array( 'title' => 'Saved feed', 'opml_head' => 'Saved head' ) );

    $bookmark->remove();
    $folder->remove();
    eZInformationCollection::removeCollection( $collectionID );
    $export->remove();
}
catch ( Throwable $e )
{
    $failed[] = get_class( $e ) . ': ' . $e->getMessage();
}

echo $failed ? 'FAIL saves: ' . implode( "\n", $failed ) : 'PASS saves: bookmark folder, bookmark, form entry and RSS export', "\n";
$script->shutdown( $failed ? 1 : 0 );
