<?php
/**
 * Exponential's side of the test: creates a class with attributes, content of it, edits it and adds a translation.
 * Runs inside Exponential, from its root directory:
 *
 *   php <path>/legacy_editing.php --run=<name>
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script <path>/legacy_editing.php --run=<name>
 *
 * Prints PASS or FAIL; exit code 0 or 1. The Platform edits the content afterwards (edit_content.php, "existing").
 */
require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Editing test', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[run:]', '', array() );
$script->initialize();
$run = $options['run'];

$failed = 0;
$step = function( $name, $ok, $detail = '' ) use ( &$failed )
{
    echo $ok ? 'ok      ' : 'FAILED  ', $name, $ok || $detail === '' ? '' : ": $detail", "\n";
    $failed += $ok ? 0 : 1;
    return $ok;
};
$db = eZDB::instance();
eZUser::setCurrentlyLoggedInUser( eZUser::fetch( 14 ), 14 );
$languages = eZContentLanguage::prioritizedLanguageCodes();
$main = in_array( 'eng-GB', $languages ) ? 'eng-GB' : $languages[0];
$text = function( $id, $identifier, $language )
{
    eZContentObject::clearCache();
    $object = eZContentObject::fetch( $id );
    $map = $object ? $object->fetchDataMap( false, $language ) : array();
    return isset( $map[$identifier] ) ? (string)$map[$identifier]->attribute( 'data_text' ) : '(no such field)';
};

try
{
    $class = eZContentClass::create( 14, array( 'name' => "Class $run", 'identifier' => "legacy_$run", 'contentobject_name' => '<title>', 'is_container' => 1 ), $main );
    $class->store();
    $attributes = array();
    foreach ( array( 'title', 'note' ) as $position => $identifier )
    {
        $attribute = eZContentClassAttribute::create( $class->attribute( 'id' ), 'ezstring', array( 'identifier' => $identifier, 'name' => ucfirst( $identifier ), 'placement' => $position + 1 ), $main );
        $attribute->dataType()->initializeClassAttribute( $attribute );
        $attribute->store();
        $attributes[] = $attribute;
    }
    eZContentClassClassGroup::create( $class->attribute( 'id' ), $class->attribute( 'version' ), 1, 'Content' )->store();
    $class->storeDefined( $attributes );
    $classID = (int)$class->attribute( 'id' );
    $rows = $db->arrayQuery( "SELECT id, version, identifier FROM ezcontentclass_attribute WHERE contentclass_id = '$classID' ORDER BY placement" );
    $step( 'class with two attributes created', $classID > 0 && count( (array)$rows ) === 2, json_encode( $rows ) . ' ' . $db->ErrorMessage );
}
catch ( Throwable $e )
{
    $step( 'class with two attributes created', false, get_class( $e ) . ': ' . $e->getMessage() );
}

foreach ( array( "legacy_$run" => 'title', 'folder' => 'name', 'ng_folder' => 'title', 'ng_article' => 'title' ) as $identifier => $field )
{
    $class = eZContentClass::fetchByIdentifier( $identifier );
    if ( !$class instanceof eZContentClass )
        continue;
    try
    {
        $object = eZContentFunctions::createAndPublishObject( array( 'class_identifier' => $identifier, 'parent_node_id' => 2,
            'remote_id' => "legacy-$run-$identifier", 'language' => $main, 'attributes' => array( $field => "First text $run" ) ) );
        $id = $object instanceof eZContentObject ? (int)$object->attribute( 'id' ) : 0;
        $count = $id ? (int)$db->arrayQuery( "SELECT COUNT(*) AS n FROM ezcontentobject_attribute WHERE contentobject_id = '$id'" )[0]['n'] : 0;
        if ( !$step( "$identifier created", $id > 0 && $text( $id, $field, $main ) === "First text $run", "object $id, $count attribute rows; " . $db->ErrorMessage ) )
            continue;
        eZContentFunctions::updateAndPublishObject( eZContentObject::fetch( $id ), array( 'attributes' => array( $field => "Second text $run" ), 'language' => $main ) );
        $step( "$identifier edited", $text( $id, $field, $main ) === "Second text $run", $text( $id, $field, $main ) );
        if ( !eZContentLanguage::fetchByLocale( 'ger-DE' ) )
            eZContentLanguage::addLanguage( 'ger-DE', 'Deutsch' );
        eZContentLanguage::setPrioritizedLanguages( array( $main, 'ger-DE' ) );
        eZContentFunctions::updateAndPublishObject( eZContentObject::fetch( $id ), array( 'attributes' => array( $field => "Deutscher Text $run" ), 'language' => 'ger-DE' ) );
        $step( "$identifier translated", $text( $id, $field, 'ger-DE' ) === "Deutscher Text $run" && $text( $id, $field, $main ) === "Second text $run", $text( $id, $field, 'ger-DE' ) );
    }
    catch ( Throwable $e )
    {
        $step( "$identifier created, edited and translated", false, get_class( $e ) . ': ' . $e->getMessage() );
    }
}
echo $failed ? "FAIL: $failed steps\n" : "PASS\n";
$script->shutdown( $failed ? 1 : 0 );
