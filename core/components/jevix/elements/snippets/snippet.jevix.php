<?php
/** @var array $scriptProperties */
/** @var ModxJevix $Jevix */
/** @var mixed $input */
/** @var string $options */
if (!isset($input) || $input === '') {
    return '';
}
if (!is_scalar($input)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: input must be a string, ' . gettype($input) . ' given');

    return '';
}
$input = (string)$input;

if (!$modx->loadClass('jevix', MODX_CORE_PATH . 'components/jevix/model/', false, true)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: could not load ModxJevix class');
    $modx->lexicon->load('jevix:default');
    $message = $modx->lexicon->get('jevix_could_not_load');

    return $message !== '' && $message !== null ? $message : 'Could not load Jevix class!';
}

$scriptProperties = isset($scriptProperties) && is_array($scriptProperties) ? $scriptProperties : [];
if (!empty($options) && is_string($options) && $options[0] === '{') {
    $decodedOptions = json_decode($options, true);
    if (is_array($decodedOptions)) {
        // Merge output-filter options over the snippet properties instead
        // of replacing them, so regular properties are not lost (#9).
        $scriptProperties = array_merge($scriptProperties, $decodedOptions);
    } else {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: invalid JSON in options (json error ' . json_last_error() . ')');
    }
}

$Jevix = new ModxJevix($modx, $scriptProperties);
$processed = $Jevix->process($input);

$escapeTags = isset($scriptProperties['escapeTags'])
    ? filter_var($scriptProperties['escapeTags'], FILTER_VALIDATE_BOOLEAN)
    : false;
if ($escapeTags) {
    $processed = str_replace(['[', ']', '`', '{', '}'], ['&#91;', '&#93;', '&#96;', '&#123;', '&#125;'], $processed);
}

return $processed;
