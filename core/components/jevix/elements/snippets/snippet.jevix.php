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
    // modLexicon has no get(); process() returns the key itself when missing.
    $message = $modx->lexicon->process('jevix_could_not_load');

    return $message !== '' && $message !== null && $message !== 'jevix_could_not_load'
        ? $message
        : 'Could not load Jevix class!';
}

$scriptProperties = isset($scriptProperties) && is_array($scriptProperties) ? $scriptProperties : [];
if (!empty($options) && is_string($options)) {
    $trimmedOptions = ltrim($options);
    if ($trimmedOptions !== '' && $trimmedOptions[0] === '{') {
        $decodedOptions = json_decode($trimmedOptions, true);
        if (is_array($decodedOptions)) {
            // Merge output-filter options over the snippet properties instead
            // of replacing them, so regular properties are not lost (#9).
            // Note: $options is written by the template author - it is fully
            // trusted configuration and intentionally wins over properties.
            $scriptProperties = array_merge($scriptProperties, $decodedOptions);
        } else {
            $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: invalid JSON in options (json error ' . json_last_error() . ')');
        }
    } elseif ($trimmedOptions !== '' && $trimmedOptions[0] === '[') {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: options must be a JSON object, not an array');
    }
}

try {
    $Jevix = new ModxJevix($modx, $scriptProperties);
} catch (Throwable $e) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Jevix snippet: could not create ModxJevix: ' . $e->getMessage());
    $modx->lexicon->load('jevix:default');
    $message = $modx->lexicon->process('jevix_could_not_load');

    return $message !== '' && $message !== null && $message !== 'jevix_could_not_load'
        ? $message
        : 'Could not load Jevix class!';
}
$processed = $Jevix->process($input);

$escapeTags = isset($scriptProperties['escapeTags'])
    ? filter_var($scriptProperties['escapeTags'], FILTER_VALIDATE_BOOLEAN)
    : false;
if ($escapeTags) {
    $processed = str_replace(['[', ']', '`', '{', '}'], ['&#91;', '&#93;', '&#96;', '&#123;', '&#125;'], $processed);
}

return $processed;
