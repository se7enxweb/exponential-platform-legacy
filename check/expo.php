<?php
// Exponential's side, by environment: DO=draft|publish|marks|item, OBJECT, VERSION, FIELD
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup(); $script->initialize();
$do = getenv( 'DO' ); $id = (int)getenv( 'OBJECT' ); $no = (int)getenv( 'VERSION' ); $db = eZDB::instance();
eZUser::setCurrentlyLoggedInUser( eZUser::fetch( 14 ), 14 );
if ( $do === 'draft' )
{
    $v = eZContentObject::fetch( $id )->createNewVersionIn( 'eng-GB' ); echo 'LEGACY draft ', $v->attribute( 'version' ), PHP_EOL;
}
elseif ( $do === 'save' )
{
    // the edit form of Exponential: the draft is stored through content/edit, with the placement fields of the form as well
    $post = array( 'StoreButton' => 'Store draft', 'MainNodeID' => 2, 'UseNodeAssigments' => 1, 'SetPlacementNodeIDArray' => array( 'proof' => 2 ), 'ContentObjectAttribute_id' => array() );
    foreach ( eZContentObjectVersion::fetchVersion( $no, $id )->contentObjectAttributes( 'eng-GB' ) as $a )
    {
        $post['ContentObjectAttribute_id'][] = $a->attribute( 'id' );
        if ( $a->attribute( 'contentclass_attribute_identifier' ) === 'name' )
            $post['ContentObjectAttribute_ezstring_data_text_' . $a->attribute( 'id' )] = 'saved by Exponential';
    }
    $_SERVER['REQUEST_METHOD'] = 'POST'; $http = eZHTTPTool::instance();
    foreach ( $post as $name => $value ) { $_POST[$name] = $value; $http->setPostVariable( $name, $value ); }
    $module = eZModule::findModule( 'content' ); $module->run( 'edit', array( $id, $no, 'eng-GB' ) );
    eZContentObject::clearCache();
    $row = $db->arrayQuery( "SELECT data_text FROM ezcontentobject_attribute WHERE contentobject_id=$id AND version=$no AND data_text='saved by Exponential'" );
    echo 'LEGACY draft ', $no, count( $row ) ? ' saved through the form' : ' NOT SAVED', PHP_EOL;
}
elseif ( $do === 'publish' )
{
    $r = eZOperationHandler::execute( 'content', 'publish', array( 'object_id' => $id, 'version' => $no ) ); echo 'LEGACY published, status ', $r['status'] ?? 'none', PHP_EOL;
}
elseif ( $do === 'marks' )
{
    foreach ( $db->arrayQuery( "SELECT version, status, creator_id, initial_language_id, language_mask, workflow_event_pos FROM ezcontentobject_version WHERE contentobject_id=$id ORDER BY version" ) as $r )
    {
        echo 'LEGACY row ', json_encode( array_map( 'intval', $r ) ), ' assignments ';
        echo json_encode( array_map( static function ( $a ) { return array( 'from' => (int)$a['from_node_id'], 'op' => (int)$a['op_code'], 'parent' => (int)$a['parent_node'], 'remote' => (string)$a['remote_id'] ); },
             $db->arrayQuery( "SELECT from_node_id, op_code, parent_node, remote_id FROM eznode_assignment WHERE contentobject_id=$id AND contentobject_version=" . (int)$r['version'] . ' ORDER BY id' ) ) ), PHP_EOL;
    }
}
elseif ( $do === 'warm' )
{
    echo 'LEGACY class folder is ', eZContentClass::classIDByIdentifier( 'folder' ), ', its name field ', eZContentClassAttribute::classAttributeIDByIdentifier( 'folder/name' ), PHP_EOL;
}
elseif ( $do === 'item' )
{
    $o = eZContentFunctions::createAndPublishObject( array( 'parent_node_id' => 2, 'class_identifier' => 'proof_item', 'creator_id' => 14, 'attributes' => array( getenv( 'FIELD' ) => 'By Exponential' ) ) );
    echo 'LEGACY item: ', $o ? 'made, name ' . json_encode( eZContentObject::fetch( $o->attribute( 'id' ) )->attribute( 'name' ) ) : 'NOT MADE', '; class id by identifier ', json_encode( eZContentClass::classIDByIdentifier( 'proof_item' ) ), PHP_EOL;
}
echo 'LEGACY database error: ', $db->errorMessage() ?: 'none', PHP_EOL;
eZExecution::cleanup(); eZExecution::setCleanExit();
