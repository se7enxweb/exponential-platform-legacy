<?php
/**
 * Dual kernel check, Exponential 6 (Legacy) side. Runs inside the legacy kernel
 * through the Legacy Bridge and either creates and publishes a content object or
 * reads one back, both by remote id:
 *
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script ../tests/DualKernel/legacy_content.php \
 *       --dk-mode=write|read --dk-remote-id=<remote_id> --dk-name=<name>
 *
 * Class and attribute: DUAL_KERNEL_TYPE and DUAL_KERNEL_FIELD, else the first of
 * folder.name, ng_folder.title, ng_folder.name, ng_article.title, article.title
 * that exists; parent node: DUAL_KERNEL_PARENT (default 2). The work runs as
 * the administrator (user id 14). Prints PASS or FAIL; exit code 0 or 1.
 */

require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Dual kernel content check (legacy side)',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dk-mode:][dk-remote-id:][dk-name:]', '', array() );
$script->initialize();

$mode = $options['dk-mode'];
$remoteId = $options['dk-remote-id'];
$name = $options['dk-name'];
$candidates = getenv( 'DUAL_KERNEL_TYPE' )
    ? array( array( getenv( 'DUAL_KERNEL_TYPE' ), getenv( 'DUAL_KERNEL_FIELD' ) ?: 'name' ) )
    : array( array( 'folder', 'name' ), array( 'ng_folder', 'title' ), array( 'ng_folder', 'name' ), array( 'ng_article', 'title' ), array( 'article', 'title' ) );
$class = $attribute = null;
foreach ( $candidates as $candidate )
{
    $contentClass = eZContentClass::fetchByIdentifier( $candidate[0] );
    if ( $contentClass instanceof eZContentClass && $contentClass->fetchAttributeByIdentifier( $candidate[1] ) )
    {
        list( $class, $attribute ) = $candidate;
        break;
    }
}
$parent = (int)( getenv( 'DUAL_KERNEL_PARENT' ) ?: 2 );

$fail = function( $message ) use ( $script, $mode )
{
    echo "FAIL legacy $mode: $message\n";
    $script->shutdown( 1 );
};

if ( !in_array( $mode, array( 'write', 'read' ), true ) || !$remoteId || !$name )
    $fail( 'usage: --dk-mode=write|read --dk-remote-id=<id> --dk-name=<name>' );
if ( $class === null )
    $fail( 'none of the classes ' . json_encode( $candidates ) . ' exists' );

$admin = eZUser::fetch( 14 );
if ( !$admin instanceof eZUser )
    $fail( 'no administrator user 14' );
eZUser::setCurrentlyLoggedInUser( $admin, 14 );

if ( $mode === 'write' )
{
    $object = eZContentFunctions::createAndPublishObject( array(
        'class_identifier' => $class,
        'parent_node_id' => $parent,
        'remote_id' => $remoteId,
        'attributes' => array( $attribute => $name ),
    ) );
    if ( !$object instanceof eZContentObject )
        $fail( "could not create a $class below node $parent" );
    $id = (int)$object->attribute( 'id' );
    echo 'PASS legacy write: written object ', $id, " ($class.$attribute); stored rows: ",
        json_encode( eZDB::instance()->arrayQuery( "SELECT version, language_code, language_id, data_type_string, data_text FROM ezcontentobject_attribute WHERE contentobject_id = $id AND data_text IS NOT NULL" ) ),
        '; versions: ', json_encode( eZDB::instance()->arrayQuery( "SELECT version, status, language_mask, initial_language_id FROM ezcontentobject_version WHERE contentobject_id = $id" ) ),
        '; object: ', json_encode( eZDB::instance()->arrayQuery( "SELECT current_version, status, language_mask, initial_language_id FROM ezcontentobject WHERE id = $id" ) ), "\n";
    $script->shutdown( 0 );
}

eZContentObject::clearCache();
$object = eZContentObject::fetchByRemoteID( $remoteId );
if ( !$object instanceof eZContentObject )
    $fail( "no object with remote id $remoteId" );
$dataMap = $object->dataMap();
$value = isset( $dataMap[$attribute] ) ? (string)$dataMap[$attribute]->toString() : '';
if ( $value !== $name )
{
    $db = eZDB::instance();
    $id = (int)$object->attribute( 'id' );
    $rows = $db->arrayQuery( "SELECT ezcontentobject_attribute.id, ezcontentclass_attribute.identifier AS identifier FROM ezcontentobject_attribute, ezcontentclass_attribute, ezcontentobject_version
        WHERE ezcontentclass_attribute.version = '0' AND ezcontentclass_attribute.id = ezcontentobject_attribute.contentclassattribute_id
        AND ezcontentobject_version.contentobject_id = '$id' AND ezcontentobject_version.version = '1'
        AND ezcontentobject_attribute.contentobject_id = '$id' AND ezcontentobject_attribute.version = '1' AND ezcontentobject_attribute.language_code = 'eng-GB'" );
    $rows = array( 'joined' => $rows,
                   'versions' => $db->arrayQuery( "SELECT version, status FROM ezcontentobject_version WHERE contentobject_id = '$id'" ),
                   'class_attribute' => $db->arrayQuery( "SELECT id, version, identifier FROM ezcontentclass_attribute WHERE id IN (348, 349)" ),
                   'attributes_api' => count( $object->contentObjectAttributes( true, 1, 'eng-GB' ) ),
                   'current_language' => $object->currentLanguage() );
    $fail( "object $remoteId (class " . $object->attribute( 'class_identifier' ) . ', version ' . $object->attribute( 'current_version' )
         . ', language ' . $object->attribute( 'initial_language_code' ) . ') has "' . $value . '", expected "' . $name . '"; data map: '
         . implode( ',', array_keys( $dataMap ) ) . '; attribute rows: ' . json_encode( $rows ) . '; db error: ' . $db->errorMessage() );
}
echo 'PASS legacy read: read object ', $object->attribute( 'id' ), ' "', $value, "\" ($class.$attribute)\n";
$script->shutdown( 0 );
