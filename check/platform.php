<?php
// the Platform's side: platform.php <setup|draft|publish|show|type|rename> [ids]
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require 'vendor/autoload.php'; (new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$k = new App\Kernel('prod', false); $k->boot();
// as a console command: the Legacy Bridge brings the caches of Exponential up to date when a command ends
$app = new Symfony\Bundle\FrameworkBundle\Console\Application($k); $app->setAutoExit(false); $app->setCatchExceptions(false);
$command = (new Symfony\Component\Console\Command\Command('proof'))->setCode(static function () use ($k, $argv): int {
$r = $k->getContainer()->get('ibexa.api.repository');
$r->getPermissionResolver()->setCurrentUserReference($r->getUserService()->loadUser(14));
$s = $r->getContentService(); $types = $r->getContentTypeService(); $do = $argv[1]; $id = (int) ($argv[2] ?? 0); $no = (int) ($argv[3] ?? 0);
$langs = static function ($v) { $l = [...$v->languageCodes]; sort($l); return implode(',', $l); };
$string = $r->getFieldTypeService()->hasFieldType('ibexa_string') ? 'ibexa_string' : 'ezstring';
switch ($do) {
case 'setup':
    $l = $r->getContentLanguageService(); $c = $l->newLanguageCreateStruct(); $c->languageCode = 'ger-DE'; $c->name = 'German'; $c->enabled = true;
    try { $l->loadLanguage('ger-DE'); } catch (Throwable) { $l->createLanguage($c); }
    foreach (['expexp', 'expplat', 'expadmin', 'platremoved', 'platfull', 'platremovedexp', 'platsaved'] as $n) {
        $c = $s->newContentCreateStruct($types->loadContentTypeByIdentifier('folder'), 'eng-GB');
        $c->setField('name', "$n en", 'eng-GB'); $c->setField('name', "$n de", 'ger-DE');
        $x = $s->publishVersion($s->createContent($c, [$r->getLocationService()->newLocationCreateStruct(2)])->versionInfo);
        echo "$n=", $x->id, PHP_EOL;
    }
    break;
case 'rich':
    $c = $s->newContentCreateStruct($types->loadContentTypeByIdentifier('folder'), 'eng-GB'); $c->setField('name', 'rich ' . $argv[2]);
    $c->setField('short_description', '<?xml version="1.0" encoding="UTF-8"?><section xmlns="http://docbook.org/ns/docbook" xmlns:xlink="http://www.w3.org/1999/xlink" version="5.0-variant ezpublish-1.0"><para>Text <link xlink:href="https://example.com/one" xlink:show="none">one</link></para></section>');
    echo $s->publishVersion($s->createContent($c, [$r->getLocationService()->newLocationCreateStruct(2)])->versionInfo)->id, PHP_EOL; break;
case 'text':
    $x = $s->loadContent($id); preg_match_all('~xlink:href="([^"]+)"~', $x->getFieldValue('short_description')->xml->saveXML(), $m);
    echo "PLATFORM content $id: version {$x->versionInfo->versionNo}, name ", $x->getName(), ', links ', implode(' ', $m[1]), PHP_EOL; break;
case 'draft': case 'draft-removed':
    $d = $s->createContentDraft($s->loadContentInfo($id));
    if ($do === 'draft-removed') { $d = $s->deleteTranslationFromDraft($d->versionInfo, 'ger-DE'); }
    echo $d->versionInfo->versionNo, PHP_EOL; break;
case 'publish': case 'publish-admin':
    $v = $s->loadVersionInfoById($id, $no); $s->publishVersion($v, $do === 'publish-admin' ? [$v->initialLanguageCode] : []);
    // no break
case 'show':
    $v = $s->loadVersionInfoById($id); echo "PLATFORM content $id: current version {$v->versionNo}, languages ", $langs($v), ', names ', json_encode($v->getNames()), PHP_EOL; break;
case 'type':
    $c = $types->newContentTypeCreateStruct('proof_item'); $c->mainLanguageCode = 'eng-GB'; $c->names = ['eng-GB' => 'Proof item']; $c->nameSchema = '<headline>';
    $f = $types->newFieldDefinitionCreateStruct('headline', $string); $f->names = ['eng-GB' => 'Headline']; $f->position = 1; $c->addFieldDefinition($f);
    $types->publishContentTypeDraft($types->createContentType($c, [$types->loadContentTypeGroupByIdentifier('Content')])); echo "PLATFORM type proof_item made\n"; break;
case 'rename':
    $d = $types->createContentTypeDraft($types->loadContentTypeByIdentifier('proof_item')); $f = $types->newFieldDefinitionUpdateStruct(); $f->identifier = 'title';
    $types->updateFieldDefinition($d, $d->getFieldDefinition('headline'), $f); $u = $types->newContentTypeUpdateStruct(); $u->nameSchema = '<title>'; $types->updateContentTypeDraft($d, $u);
    $types->publishContentTypeDraft($types->loadContentTypeDraft($d->id)); echo "PLATFORM field headline is now title\n"; break;
}
return 0;
});
method_exists($app, 'addCommand') ? $app->addCommand($command) : $app->add($command);
exit($app->run(new Symfony\Component\Console\Input\ArrayInput(['command' => 'proof'])));
