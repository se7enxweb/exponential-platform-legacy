<?php
/**
 * Exponential's side of the test for content types: stores a class again, copies it and removes a copy, the way the
 * administration does. The class is the one legacy_editing.php has created. Runs inside Exponential:
 *
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script <path>/legacy_classes.php --run=<name> [--parts=edit,copy,remove]
 *
 * Prints PASS or FAIL; exit code 0 or 1. The Platform reads the classes afterwards (edit_content.php, "existing").
 */
require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Content type test', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[run:][parts:]', '', array() );
$script->initialize();
$run = $options['run'];
$parts = explode( ',', $options['parts'] ?: 'edit,copy,remove' );

$failed = 0;
$step = function( $name, $do ) use ( &$failed )
{
    try
    {
        $wrong = $do();
    }
    catch ( Throwable $e )
    {
        $wrong = get_class( $e ) . ': ' . $e->getMessage();
    }
    echo $wrong ? 'FAILED  ' : 'ok      ', $name, $wrong ? ": $wrong" : '', "\n";
    $failed += $wrong ? 1 : 0;
};
$db = eZDB::instance();
eZUser::setCurrentlyLoggedInUser( eZUser::fetch( 14 ), 14 );

$fetch = function( $identifier, $version = eZContentClass::VERSION_STATUS_DEFINED )
{
    eZContentClass::expireCache();
    $class = eZContentClass::fetchByIdentifier( $identifier, true, $version );
    if ( !$class instanceof eZContentClass )
        throw new Exception( "no class $identifier in version $version" );
    return $class;
};
// what is wrong with a class and its fields, '' if nothing is
$check = function( $identifier, $fields ) use ( $db, $fetch )
{
    $class = $fetch( $identifier );
    $id = (int)$class->attribute( 'id' );
    $rows = $db->arrayQuery( "SELECT version FROM ezcontentclass WHERE id = '$id'" );
    $found = array();
    foreach ( $db->arrayQuery( "SELECT id, identifier, is_thumbnail FROM ezcontentclass_attribute WHERE contentclass_id = '$id' ORDER BY placement, id" ) as $row )
        $found[] = $row['identifier'] . ( in_array( $row['is_thumbnail'], array( 1, '1', 't', true ), true ) ? '*' : '' );
    $versions = array_map( 'intval', array_column( $rows, 'version' ) );
    return $versions === array( 0 ) && $found === $fields ? ''
        : "$identifier: expected version [0], fields " . json_encode( $fields ) . '; found ' . json_encode( $versions ) . ', ' . json_encode( $found ) . '. ';
};
$copy = function( $identifier, $to ) use ( $fetch )
{
    $class = $fetch( $identifier );
    $copy = clone $class;
    $copy->initializeCopy( $class );
    $copy->setAttribute( 'identifier', $to );
    $copy->setAttribute( 'version', eZContentClass::VERSION_STATUS_MODIFIED );
    $copy->store();
    foreach ( eZContentClassClassGroup::fetchGroupList( $class->attribute( 'id' ), $class->attribute( 'version' ) ) as $group )
    {
        $group->setAttribute( 'contentclass_id', $copy->attribute( 'id' ) );
        $group->setAttribute( 'contentclass_version', $copy->attribute( 'version' ) );
        $group->store();
    }
    $copies = $ids = array();
    foreach ( $class->fetchAttributes() as $attribute )
    {
        $attributeCopy = clone $attribute;
        $attributeCopy->dataType()->cloneClassAttribute( $attribute, $attributeCopy );
        $attributeCopy->setAttribute( 'contentclass_id', $copy->attribute( 'id' ) );
        $attributeCopy->setAttribute( 'version', eZContentClass::VERSION_STATUS_MODIFIED );
        $attributeCopy->store();
        $ids[(int)$attribute->attribute( 'id' )] = (int)$attributeCopy->attribute( 'id' );
        $copies[] = $attributeCopy;
    }
    if ( method_exists( $copy, 'copyUndefinedColumns' ) )
        $copy->copyUndefinedColumns( $class, $ids );
    $copy->storeDefined( $copies );
};

// is_thumbnail is a column of the Platform that Exponential does not know: it has to be kept. It is a boolean on PostgreSQL.
if ( in_array( 'edit', $parts ) )
    $step( "legacy_$run stored again", function() use ( $db, $run, $fetch, $check ) {
        $class = $fetch( "legacy_$run" );
        $db->query( "UPDATE ezcontentclass_attribute SET is_thumbnail = '1' WHERE contentclass_id = '" . (int)$class->attribute( 'id' ) . "' AND identifier = 'title'" );
        $attributes = $class->fetchAttributes();
        $class->setVersion( eZContentClass::VERSION_STATUS_TEMPORARY, $attributes );
        $class->store( $attributes );
        foreach ( eZContentClassClassGroup::fetchGroupList( $class->attribute( 'id' ), eZContentClass::VERSION_STATUS_DEFINED ) as $group )
            eZContentClassClassGroup::create( $class->attribute( 'id' ), eZContentClass::VERSION_STATUS_TEMPORARY, $group->attribute( 'group_id' ), $group->attribute( 'group_name' ) )->store();
        $draft = $fetch( "legacy_$run", eZContentClass::VERSION_STATUS_TEMPORARY );
        $draft->storeDefined( $draft->fetchAttributes() );
        return $check( "legacy_$run", array( 'title*', 'note' ) );
    } );
if ( in_array( 'copy', $parts ) )
    $step( "legacy_$run copied", function() use ( $run, $copy, $check ) {
        $copy( "legacy_$run", "legacy_copy_$run" );
        return $check( "legacy_copy_$run", array( 'title*', 'note' ) ) . $check( "legacy_$run", array( 'title*', 'note' ) );
    } );
if ( in_array( 'remove', $parts ) )
    $step( "a copy of legacy_$run removed", function() use ( $db, $run, $fetch, $copy, $check ) {
        $copy( "legacy_$run", "legacy_removed_$run" );
        $id = (int)$fetch( "legacy_removed_$run" )->attribute( 'id' );
        eZContentClassOperations::remove( $id );
        $left = $db->arrayQuery( "SELECT id FROM ezcontentclass_attribute WHERE contentclass_id = '$id'" );
        $class = $db->arrayQuery( "SELECT id FROM ezcontentclass WHERE id = '$id'" );
        return ( $left || $class ? "rows left of class $id" : '' ) . $check( "legacy_$run", array( 'title*', 'note' ) );
    } );

echo $failed ? "FAIL: $failed steps\n" : "PASS\n";
$script->shutdown( $failed ? 1 : 0 );
