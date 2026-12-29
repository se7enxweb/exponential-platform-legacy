<?php
/**
 * Languages of a shared database, Exponential 6 (Legacy) side. Runs through the
 * Legacy Bridge or, in a separate installation on the same database, without it:
 *
 *   php bin/console --siteaccess=legacy_admin ezpublish:legacy:script ../tests/DualKernel/languages_legacy.php --mode=list
 *   cd <separate installation> && php <project>/tests/DualKernel/languages_legacy.php --mode=list
 *
 * list prints the language codes this side knows; add adds --language, then prints them.
 */

require_once 'autoload.php';

$script = eZScript::instance( array( 'description' => 'Languages of a shared database (legacy side)',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[mode:][language:]', '', array() );
$script->initialize();

$code = $options['language'];
if ( $options['mode'] === 'add' )
{
    $locale = eZLocale::instance( $code );
    if ( !eZContentLanguage::addLanguage( $code, $locale->internationalLanguageName() ) instanceof eZContentLanguage )
        $script->shutdown( 1, "could not add $code" );
}

$codes = array();
foreach ( eZContentLanguage::fetchList() as $language )
    $codes[] = $language->attribute( 'locale' );
sort( $codes );
echo 'languages: ', implode( ' ', $codes ), "\n";
$script->shutdown( 0 );
