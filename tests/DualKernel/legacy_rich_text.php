<?php
/**
 * Dual kernel check of rich text, Exponential 6 (Legacy) side. Runs inside the legacy kernel through the Legacy Bridge:
 *
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script ../tests/DualKernel/legacy_rich_text.php \
 *       --dk-mode=write|read --dk-remote-id=<remote_id> --dk-text=<text>
 *
 * write: creates a folder, then works as the edit page does: makes a draft, loads it from the database, stores a rich
 *        text with a link, publishes it, and discards another draft. Databases give the version number of a loaded
 *        draft as text or as a number, so a draft that was only just made in memory does not prove the same.
 * read:  reads the text and the link that the Platform has stored.
 *
 * Class and attribute: folder.description. Prints PASS or FAIL; exit code 0 or 1.
 */

require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Dual kernel rich text check (legacy side)',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dk-mode:][dk-remote-id:][dk-text:]', '', array() );
$script->initialize();

$mode = $options['dk-mode'];
$remoteId = $options['dk-remote-id'];
$text = $options['dk-text'];
$field = 'description';

$check = function( $ok, $message )
{
    if ( !$ok )
        throw new RuntimeException( $message );
};
$richText = function( $text, $url )
{
    return '<?xml version="1.0" encoding="UTF-8"?>'
         . '<section xmlns="http://docbook.org/ns/docbook" xmlns:xlink="http://www.w3.org/1999/xlink" version="5.0-variant ezpublish-1.0">'
         . '<para>' . htmlspecialchars( $text ) . ' <link xlink:href="' . $url . '" xlink:show="none">link</link></para></section>';
};
// The attribute as it is in the database, nothing from memory
$load = function( $id, $version ) use ( $field, $check )
{
    eZContentObject::clearCache();
    $object = eZContentObjectVersion::fetchVersion( $version, $id );
    $check( $object instanceof eZContentObjectVersion, "version $version of object $id is missing" );
    $map = $object->dataMap();
    $check( isset( $map[$field] ), "version $version of object $id has no $field" );
    return $map[$field];
};
$store = function( $attribute, $value ) use ( $check )
{
    $check( $attribute->fromString( $value ), 'the rich text was refused' );
    $attribute->store();
};
$expect = function( $attribute, $text, $url ) use ( $check )
{
    $stored = (string)$attribute->content();
    $check( strpos( $stored, htmlspecialchars( $text ) ) !== false && strpos( $stored, '"' . $url . '"' ) !== false,
            "expected \"$text\" with a link to $url, got: $stored" );
};
$links = function( $attributeId, $version )
{
    $rows = eZDB::instance()->arrayQuery( "SELECT url_id FROM ezurl_object_link WHERE contentobject_attribute_id = " . (int)$attributeId . " AND contentobject_attribute_version = " . (int)$version );
    return count( (array)$rows );
};

try
{
    $check( in_array( $mode, array( 'write', 'read' ), true ) && $remoteId && $text, 'usage: --dk-mode=write|read --dk-remote-id=<id> --dk-text=<text>' );
    $class = eZContentClass::fetchByIdentifier( 'folder' );
    $classAttribute = $class instanceof eZContentClass ? $class->fetchAttributeByIdentifier( $field ) : null;
    $check( $classAttribute && $classAttribute->attribute( 'data_type_string' ) === 'ezrichtext', "folder.$field is no rich text" );
    $admin = eZUser::fetch( 14 );
    $check( $admin instanceof eZUser, 'no administrator user 14' );
    eZUser::setCurrentlyLoggedInUser( $admin, 14 );

    if ( $mode === 'write' )
    {
        $object = eZContentFunctions::createAndPublishObject( array( 'class_identifier' => 'folder', 'parent_node_id' => 2, 'remote_id' => $remoteId,
            'attributes' => array( 'name' => $remoteId, $field => $richText( "First: $text", 'https://example.com/first' ) ) ) );
        $check( $object instanceof eZContentObject, 'could not create a folder below node 2' );
        $id = (int)$object->attribute( 'id' );
        $expect( $load( $id, 1 ), "First: $text", 'https://example.com/first' );

        $version = (int)$object->createNewVersion()->attribute( 'version' );
        $draft = $load( $id, $version );
        $expect( $draft, "First: $text", 'https://example.com/first' );
        $store( $draft, $richText( $text, 'https://example.com/second' ) );
        $expect( $load( $id, $version ), $text, 'https://example.com/second' );
        eZOperationHandler::execute( 'content', 'publish', array( 'object_id' => $id, 'version' => $version ) );
        $attribute = $load( $id, $version );
        $expect( $attribute, $text, 'https://example.com/second' );
        $expect( $load( $id, 1 ), "First: $text", 'https://example.com/first' );
        $current = (int)eZContentObject::fetch( $id )->attribute( 'current_version' );
        $check( $current === $version, "the current version is $current, expected $version" );

        $discarded = (int)eZContentObject::fetch( $id )->createNewVersion()->attribute( 'version' );
        $store( $load( $id, $discarded ), $richText( 'Discarded', 'https://example.com/discarded' ) );
        eZContentObject::clearCache();
        eZContentObjectVersion::fetchVersion( $discarded, $id )->removeThis();

        $attributeId = $attribute->attribute( 'id' );
        $counts = array( $links( $attributeId, 1 ), $links( $attributeId, $version ), $links( $attributeId, $discarded ) );
        $check( $counts === array( 1, 1, 0 ), 'links of the versions: ' . json_encode( $counts ) . ', expected [1,1,0]' );
        echo "PASS legacy rich text write: object $id, version $version\n";
    }
    else
    {
        $object = eZContentObject::fetchByRemoteID( $remoteId );
        $check( $object instanceof eZContentObject, "no object with remote id $remoteId" );
        $version = (int)$object->attribute( 'current_version' );
        $expect( $load( (int)$object->attribute( 'id' ), $version ), $text, 'https://example.com/platform' );
        echo 'PASS legacy rich text read: object ', $object->attribute( 'id' ), ", version $version\n";
    }
}
catch ( Throwable $e )
{
    echo "FAIL legacy rich text $mode: ", get_class( $e ), ': ', $e->getMessage(), ' (', basename( $e->getFile() ), ':', $e->getLine(), ")\n";
    $script->shutdown( 1 );
}
$script->shutdown( 0 );
