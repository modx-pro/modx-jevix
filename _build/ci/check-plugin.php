<?php
/**
 * CI smoke check for the JevixFilter plugin on a live MODX instance.
 * Used by the MODX 2.8.8 and MODX 3.2.4 build-smoke jobs.
 * Expects GITHUB_WORKSPACE to point at the workspace with ./modx.
 * Exits non-zero on any failed assertion.
 */
$base = getenv('GITHUB_WORKSPACE') . '/modx/';
require $base . 'core/model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('web');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget('ECHO');

$plugin = $modx->getObject('modPlugin', ['name' => 'JevixFilter']);
if (!$plugin) {
    fwrite(STDERR, "ERROR: JevixFilter plugin not installed\n");
    exit(1);
}
foreach (['OnBeforeDocFormSave', 'OnDocFormSave'] as $eventName) {
    $event = $modx->getObject('modPluginEvent', ['pluginid' => $plugin->get('id'), 'event' => $eventName]);
    if (!$event) {
        fwrite(STDERR, "ERROR: JevixFilter $eventName event not registered\n");
        exit(1);
    }
}
$pluginProps = $plugin->getProperties();
if (($pluginProps['fields'] ?? '') !== 'content') {
    fwrite(STDERR, "ERROR: plugin properties not persisted: " . json_encode($pluginProps) . "\n");
    exit(1);
}
echo "PLUGIN-OK props=", json_encode($pluginProps), "\n";

// Field flow: processor fires OnBeforeDocFormSave before saving.
$resource = $modx->newObject('modResource');
$resource->fromArray([
    'pagetitle' => 'plugin smoke',
    'content' => 'ok <script>alert(1)</script> <b>bold</b>',
    'template' => 0,
    'published' => 1,
]);
$modx->invokeEvent('OnBeforeDocFormSave', ['resource' => $resource]);
echo "AFTER-INVOKE-CONTENT: ", $resource->get('content'), "\n";
$resource->save();
$id = $resource->get('id');

$modx2 = new modX();
$modx2->initialize('web');
$fresh = $modx2->getObject('modResource', $id);
$content = $fresh ? $fresh->get('content') : '';
echo "STORED-CONTENT: $content\n";
if (strpos($content, '<script') !== false || strpos($content, 'alert(1)') !== false) {
    fwrite(STDERR, "ERROR: content was not filtered on save\n");
    exit(1);
}
if (strpos($content, '<b>bold</b>') === false) {
    fwrite(STDERR, "ERROR: expected markup lost during filtering\n");
    exit(1);
}
echo "PLUGIN-FIELD-FILTER-OK\n";

// TV flow: OnDocFormSave filters raw TV values after the processor save.
$tv = $modx2->getObject('modTemplateVar', ['name' => 'jevixTestTv']);
if (!$tv) {
    $tv = $modx2->newObject('modTemplateVar');
    $tv->set('name', 'jevixTestTv');
    $tv->set('caption', 'Jevix test TV');
    $tv->set('type', 'textfield');
    $tv->save();
}
$resource2 = $modx2->newObject('modResource');
$resource2->fromArray([
    'pagetitle' => 'plugin tv smoke',
    'content' => 'tv carrier',
    'template' => 0,
    'published' => 1,
]);
$resource2->save();
$resource2->setTVValue('jevixTestTv', 'hi <script>alert(2)</script> there');
// The installed plugin only lists content in fields by default; include
// the TV for this check (plugin execution re-reads properties from DB).
$pluginForTv = $modx->getObject('modPlugin', ['name' => 'JevixFilter']);
$propsToSet = $pluginForTv->getProperties();
$propsToSet['fields'] = 'content,jevixTestTv';
$pluginForTv->setProperties($propsToSet);
$pluginForTv->save();
$tvRowBefore = $modx2->getObject('modTemplateVarResource', [
    'tmplvarid' => $tv->get('id'),
    'contentid' => $resource2->get('id'),
]);
echo "TVROW-BEFORE: ", var_export($tvRowBefore ? $tvRowBefore->get('value') : null, true), "\n";
// Refresh caches and invoke on a fresh instance: invokeEvent serves
// plugin properties from the in-memory plugin cache, which would
// otherwise still hold the pre-update fields list in this process.
$modx->cacheManager->refresh();
$modx3 = new modX();
$modx3->initialize('web');
$modx3->invokeEvent('OnDocFormSave', ['resource' => $resource2]);
echo "TV-INMEMORY: ", var_export($resource2->getTVValue('jevixTestTv'), true), "\n";
// cacheFlag=false: bypass the identity map, whose object still holds
// the pre-filter value set earlier in this process.
$tvRow = $modx2->getObject('modTemplateVarResource', [
    'tmplvarid' => $tv->get('id'),
    'contentid' => $resource2->get('id'),
], false);
$tvContent = $tvRow ? (string)$tvRow->get('value') : '';
echo "STORED-TV: $tvContent\n";
if (strpos($tvContent, '<script') !== false || strpos($tvContent, 'alert(2)') !== false) {
    fwrite(STDERR, "ERROR: TV value was not filtered on save\n");
    exit(1);
}
echo "PLUGIN-FILTER-OK\n";
