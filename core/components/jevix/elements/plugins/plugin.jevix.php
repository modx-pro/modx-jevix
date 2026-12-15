<?php
/** @var modResource $resource */
/** @var array $scriptProperties */
/** @var modX $modx */
/*
 * Registered for OnBeforeDocFormSave and OnDocFormSave - the resource
 * save events MODX 2.x processors actually fire (there is no
 * OnResourceSave event in 2.x, and bare $resource->save() calls do
 * not fire either of them).
 *
 * Event split (avoids double processing, which is NOT idempotent
 * for generated YouTube embeds):
 * - OnBeforeDocFormSave: resource fields are filtered in place;
 *   the processor's own save persists them, so we must not save.
 *   TVs are not touched here - their posted values reach the DB
 *   only in the processor's afterSave stage, after this event.
 * - OnDocFormSave: TVs are filtered from their raw stored values
 *   and written back with setTVValue() (which persists directly).
 *   Fields already filtered at Before are not processed again.
 *
 * YouTube embeds generated from <video> URLs survive later saves:
 * the plugin config removes iframe from the cut-with-content list
 * and allows the tag with a youtube.com/youtube-nocookie.com
 * domain-restricted src, so re-filtering keeps generated embeds
 * (and drops any other iframe).
 *
 * Precedence: if a name exists both as a TV and as a resource
 * field, the TV wins (see the per-event split above).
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

$preset = null;
if (!empty($scriptProperties['preset']) && is_string($scriptProperties['preset']) && trim($scriptProperties['preset']) !== '') {
    $preset = trim($scriptProperties['preset']);
} else {
    $systemPreset = $modx->getOption('jevix_preset', null, '');
    $preset = is_string($systemPreset) && trim($systemPreset) !== '' ? trim($systemPreset) : 'article';
}

try {
    $jevix = new ModxJevix($modx, ['preset' => $preset]);
} catch (Throwable $e) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix plugin: could not create ModxJevix: ' . $e->getMessage());

    return;
}

// Let generated YouTube embeds survive later saves (see header note).
$resolvedConfig = $jevix->config;
$cutTags = [];
foreach (explode(',', isset($resolvedConfig['cfgSetTagCutWithContent']) && is_string($resolvedConfig['cfgSetTagCutWithContent'])
    ? $resolvedConfig['cfgSetTagCutWithContent'] : 'script,object,iframe,style') as $cutTag) {
    $cutTag = trim($cutTag);
    if ($cutTag !== '' && $cutTag !== 'iframe') {
        $cutTags[] = $cutTag;
    }
}
$resolvedConfig['cfgSetTagCutWithContent'] = implode(',', $cutTags);
$allowTags = isset($resolvedConfig['cfgAllowTags']) && is_string($resolvedConfig['cfgAllowTags'])
    ? array_map('trim', explode(',', $resolvedConfig['cfgAllowTags']))
    : [];
if (!in_array('iframe', $allowTags, true)) {
    $allowTags[] = 'iframe';
}
$resolvedConfig['cfgAllowTags'] = implode(',', $allowTags);
// A stored embed iframe has empty content; without an IsEmpty exemption
// the core would drop it as an empty tag on the next save.
$emptyTags = [];
if (isset($resolvedConfig['cfgSetTagIsEmpty'])) {
    $emptyValue = $resolvedConfig['cfgSetTagIsEmpty'];
    $emptyTags = is_array($emptyValue) ? $emptyValue : array_map('trim', explode(',', (string)$emptyValue));
}
if (!in_array('iframe', $emptyTags, true)) {
    $emptyTags[] = 'iframe';
}
$resolvedConfig['cfgSetTagIsEmpty'] = implode(',', $emptyTags);
$allowTagParams = [];
if (isset($resolvedConfig['cfgAllowTagParams'])) {
    $decodedParams = is_array($resolvedConfig['cfgAllowTagParams'])
        ? $resolvedConfig['cfgAllowTagParams']
        : json_decode($resolvedConfig['cfgAllowTagParams'], true);
    if (is_array($decodedParams)) {
        $allowTagParams = $decodedParams;
    }
}
$allowTagParams['iframe'] = [
    'src' => ['#domain' => ['youtube.com', 'youtube-nocookie.com']],
    'width' => '#int',
    'height' => '#int',
    'allow' => '#text',
    'allowfullscreen' => true,
    'title' => '#text',
    'loading' => ['lazy', 'eager'],
    'referrerpolicy' => '#text',
];
$resolvedConfig['cfgAllowTagParams'] = $allowTagParams;
try {
    $jevix = new ModxJevix($modx, $resolvedConfig);
} catch (Throwable $e) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix plugin: could not create ModxJevix: ' . $e->getMessage());

    return;
}

$eventName = isset($modx->event) && $modx->event ? $modx->event->name : '';
$isBeforeSave = $eventName === 'OnBeforeDocFormSave';
$isAfterSave = $eventName === 'OnDocFormSave' || $eventName === '';

$changed = false;
foreach ($fields as $field) {
    $tv = $modx->getObject('modTemplateVar', ['name' => $field]);
    if ($tv) {
        if (!$isAfterSave) {
            continue;
        }
        // Raw stored TV value (getTVValue() would return rendered output).
        $tvValue = $modx->getObject('modTemplateVarResource', [
            'tmplvarid' => $tv->get('id'),
            'contentid' => $resource->get('id'),
        ]);
        $original = $tvValue ? $tvValue->get('value') : null;
        if (!is_scalar($original) || $original === '' || $original === null) {
            continue;
        }
        $filtered = $jevix->process((string)$original);
        if ($filtered !== (string)$original) {
            if ($resource->setTVValue($field, $filtered)) {
                $changed = true;
            } else {
                $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix plugin: could not save TV value for field "' . $field . '"');
            }
        }
    } else {
        if ($isBeforeSave === false && $eventName !== '') {
            // Unknown/other events: fields are handled at Before only.
            continue;
        }
        if ($isAfterSave && $eventName === 'OnDocFormSave') {
            // Already filtered in place at Before; do not run fields again.
            continue;
        }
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

// Before-save: the processor persists our in-place changes itself.
// After-save (and legacy no-event invocations): persist if changed.
// Idempotence terminates the follow-up event pass for fields handled
// at Before in real processor flows (they are skipped at After).
if ($changed && $isAfterSave) {
    $resource->save();
}
