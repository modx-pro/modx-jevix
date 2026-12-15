<?php
/** @var modResource $resource */
/** @var array $scriptProperties */
/** @var modX $modx */
/*
 * Registered for OnBeforeDocFormSave and OnDocFormSave - the resource
 * save events MODX 2.x processors actually fire (there is no
 * OnResourceSave event in 2.x, and bare $resource->save() calls do
 * not fire either of them). Before-save filters in place and lets
 * the processor persist; after-save filters and saves again only
 * when something changed (idempotent filtering terminates the
 * follow-up event pass).
 */
if (!isset($resource) || !($resource instanceof modResource)) {
    return;
}

$fields = [];
if (isset($scriptProperties['fields']) && is_string($scriptProperties['fields'])) {
    $fields = array_filter(array_map('trim', explode(',', $scriptProperties['fields'])));
}
if (empty($fields)) {
    return;
}

if (!$modx->loadClass('jevix', MODX_CORE_PATH . 'components/jevix/model/', false, true)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix plugin: could not load ModxJevix class');

    return;
}

// Resolve the preset here (property > system setting > article) and
// always pass it explicitly, so the wrapper fills the article defaults
// underneath it - plugin calls carry no snippet property defaults.
$preset = null;
if (!empty($scriptProperties['preset']) && is_string($scriptProperties['preset'])) {
    $preset = $scriptProperties['preset'];
} else {
    $systemPreset = $modx->getOption('jevix_preset', null, '');
    $preset = is_string($systemPreset) && trim($systemPreset) !== '' ? $systemPreset : 'article';
}
$config = ['preset' => $preset];
$jevix = new ModxJevix($modx, $config);

$changed = false;
foreach ($fields as $field) {
    $tv = $modx->getObject('modTemplateVar', ['name' => $field]);
    if ($tv) {
        $original = $resource->getTVValue($field);
        if (!is_scalar($original) || $original === '' || $original === null) {
            continue;
        }
        $filtered = $jevix->process((string)$original);
        if ($filtered !== (string)$original) {
            $resource->setTVValue($field, $filtered);
            $changed = true;
        }
    } else {
        $original = $resource->get($field);
        if (!is_scalar($original) || $original === '' || $original === null) {
            continue;
        }
        $filtered = $jevix->process((string)$original);
        if ($filtered !== (string)$original) {
            $resource->set($field, $filtered);
            $changed = true;
        }
    }
}

// Recursion guard by idempotence: the follow-up save fires
// OnDocFormSave again, but processing already-filtered values is
// a no-op (filtered === original), so the chain terminates.
// OnBeforeDocFormSave must not save at all - the processor saves
// right after this event with our in-place changes already applied.
$isBeforeSave = isset($modx->event) && $modx->event && $modx->event->name === 'OnBeforeDocFormSave';
if ($changed && !$isBeforeSave) {
    $resource->save();
}