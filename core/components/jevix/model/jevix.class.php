<?php

class ModxJevix
{
    /** @var modX $modx */
    public $modx;
    /** @var Jevix $jevix */
    public $jevix;
    public $config = [];


    /**
     * @param modX $modx
     * @param array $config
     */
    function __construct(modX $modx, array $config = [])
    {
        $this->modx = $modx;
        $this->config = $config;
        if (!class_exists('Jevix')) {
            $autoload = dirname(__DIR__) . '/vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
            } else {
                $message = 'Jevix core is not installed: run "composer install" in core/components/jevix/ '
                    . '(or rebuild the transport package, see modx-pro/modx-jevix#7)';
                $this->modx->log(modX::LOG_LEVEL_ERROR, $message);
                throw new RuntimeException($message);
            }
        }
        $this->jevix = new Jevix();
        $this->modx->lexicon->load('jevix:default');
        // Apply the configuration once, here in the constructor, instead of
        // on every process() call (#10). Mutating cfg* entries in
        // $this->config afterwards has no effect anymore; pass a fresh
        // ModxJevix for new settings. (The debug/logErrors flags are still
        // read on every process() call.) Note for subclasses: setParams()
        // is invoked from here, so any state it relies on must live in
        // property default initializers, not in the subclass constructor body.
        // Preset merge (#14): preset values (comments|strict) form the
        // base layer. Incoming config wins over the preset - except for
        // values that are still the untouched shipped defaults: snippet
        // calls always carry those defaults, so a plain
        // array_merge($preset, $config) would let them shadow the preset
        // entirely (caught by the MODX build-smoke rehearsal). Keys the
        // preset does not define are dropped as well when their incoming
        // value is an untouched default, so article-only behaviour
        // (e.g. the YouTube auto-preg-replace) cannot leak into strict
        // presets. An empty explicit preset falls back to the
        // jevix_preset system setting; 'article' has no overlay.
        $presetRaw = array_key_exists('preset', $this->config) ? $this->config['preset'] : null;
        unset($this->config['preset']);
        $presetName = '';
        if (is_string($presetRaw) && trim($presetRaw) !== '') {
            $presetName = mb_strtolower(trim($presetRaw), 'UTF-8');
        } elseif ($presetRaw !== null && $presetRaw !== '') {
            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: unknown preset ' . var_export($presetRaw, true) . ' (expected comments, article or strict)');
        } else {
            $systemPreset = $this->modx->getOption('jevix_preset', null, '');
            if (is_string($systemPreset)) {
                $presetName = mb_strtolower(trim($systemPreset), 'UTF-8');
            } elseif ($systemPreset !== null && $systemPreset !== '') {
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: jevix_preset system setting must be a string, ' . gettype($systemPreset) . ' given');
            }
        }
        $defaults = $this->getPresetConfig('article');
        $presetActive = in_array($presetName, ['comments', 'strict'], true);
        $presetConfig = [];
        if ($presetActive) {
            $presetConfig = $this->getPresetConfig($presetName);
        } elseif ($presetName !== '' && $presetName !== 'article') {
            // Unknown preset name: let getPresetConfig() log it, treat as no preset.
            $this->getPresetConfig($presetName);
        }
        $merged = $presetConfig;
        foreach ($this->config as $key => $value) {
            if (!$presetActive) {
                $merged[$key] = $value;
                continue;
            }
            if (array_key_exists($key, $defaults) && $this->isSameAsDefault($key, $value, $defaults[$key])) {
                continue;
            }
            $merged[$key] = $value;
        }
        if ($presetName !== '' && !$presetActive) {
            // A preset was explicitly resolved without an overlay
            // (article, or an unknown name treated as article): fill
            // absent keys from the article defaults, so snippet-style
            // protections (cut-with-content, embeds) apply even for
            // programmatic/plugin calls carrying no cfg* config.
            // Without a resolved preset nothing is filled, preserving the
            // previous partial-config semantics. Active comments/strict
            // presets never get this fill - dropping untouched defaults
            // above is exactly their job.
            foreach ($defaults as $key => $value) {
                if (!array_key_exists($key, $merged)) {
                    $merged[$key] = $value;
                }
            }
        }
        $this->config = $merged;
        $this->setParams($this->config);
    }


    public function process($text = '')
    {
        if ($text === null || $text === '') {
            return '';
        }
        if (!is_scalar($text)) {
            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix process(): text must be a string, ' . gettype($text) . ' given');

            return '';
        }
        $text = (string)$text;
        if ($text === '') {
            return '';
        }

        $logLevel = $this->modx->getLogLevel();
        $display_errors = ini_get('display_errors');
        $error_reporting = ini_get('error_reporting');
        $debug = $this->configBoolean('debug');

        if ($debug) {
            ini_set('display_errors', 1);
            ini_set('error_reporting', -1);
            $this->modx->setLogLevel(modX::LOG_LEVEL_INFO);
        }

        $errors = null;
        $originalText = $text;
        $parsedText = null;
        try {
            $preProcessed = $this->preProcess($text);
            if (!is_string($preProcessed) && !is_scalar($preProcessed)) {
                throw new UnexpectedValueException('preProcess() must return a string, ' . gettype($preProcessed) . ' given');
            }
            $text = (string)$preProcessed;
            try {
                $text = $this->jevix->parse($text, $errors);
                $parsedText = $text;
            } catch (Throwable $e) {
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
                // Fail closed: never let unprocessed markup through on error.
                $text = htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
            }
            if ($parsedText !== null) {
                // The parsed text is already sanitized, so a failing or
                // misbehaving postProcess() must not escape it again -
                // log and keep the parsed output as-is.
                try {
                    $postProcessed = $this->postProcess($parsedText);
                    if (!is_string($postProcessed) && !is_scalar($postProcessed)) {
                        $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: postProcess() must return a string, ' . gettype($postProcessed) . ' given; keeping parsed text');
                    } else {
                        $text = (string)$postProcessed;
                    }
                } catch (Throwable $e) {
                    $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
                    $text = $parsedText;
                }
            }
        } catch (Throwable $e) {
            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
            $text = htmlspecialchars((string)$originalText, ENT_QUOTES, 'UTF-8');
        } finally {
            if ($debug) {
                ini_set('display_errors', $display_errors);
                ini_set('error_reporting', $error_reporting);
                $this->modx->setLogLevel($logLevel);
            }
        }

        if (!empty($errors) && $this->configBoolean('logErrors')) {
            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix errors: ' . print_r($errors, true));
        }

        return $text;
    }


    /**
     * Extension hook executed in process() before parsing.
     * Override in subclasses to transform the raw input text.
     *
     * @param string $text
     *
     * @return string
     */
    public function preProcess($text)
    {
        return $text;
    }


    /**
     * Extension hook executed in process() after successful parsing
     * (not applied to fail-closed escaped output on parse errors).
     * Override in subclasses to transform the parsed text.
     *
     * @param string $text
     *
     * @return string
     */
    public function postProcess($text)
    {
        return $text;
    }


    /**
     * Named preset configurations (#14). Presets only supply defaults:
     * explicitly passed cfg* config always overrides preset values.
     * 'article' returns the shipped snippet defaults (kept in sync with
     * _build/properties/properties.jevix.php by a dedicated test).
     *
     * @param string $preset
     * @return array
     */
    protected function getPresetConfig($preset)
    {
        switch ($preset) {
            case 'article':
                return array (
  'cfgAllowTagParams' => '{"a":{"0":"title","1":"href","target":["_blank","_self","_parent","_top"],"rel":"#text"},"img":{"0":"src","alt":"#text","1":"title","width":"#int","height":"#int"},"td":{"colspan":"#int","rowspan":"#int"},"th":{"colspan":"#int","rowspan":"#int","scope":["row","col","rowgroup","colgroup"]},"col":{"span":"#int"},"colgroup":{"span":"#int"}}',
  'cfgAllowTags' => 'p,a,img,i,b,u,em,strong,nobr,li,ol,ul,sup,abbr,pre,acronym,blockquote,h1,h2,h3,h4,h5,h6,cut,br,code,table,thead,tbody,tfoot,caption,colgroup,col,tr,th,td,video,hr',
  'cfgSetAutoBrMode' => true,
  'cfgSetAutoLinkMode' => true,
  'cfgSetAutoReplace' => '[["+/-","(c)","(с)","(r)","(C)","(С)","(R)"],["±","©","©","®","©","©","®"]]',
  'cfgSetAutoPregReplace' => '[["\\/<video[^>]*>\\\\s*(?:https?:\\\\\\/\\\\\\/)?(?:(?:www|m|music)\\\\.)?youtube\\\\.com\\\\\\/(?:watch\\\\?(?:[^&]+&(?:amp;)?)*v=|shorts\\\\\\/|embed\\\\\\/)([a-zA-Z0-9_\\\\-]+)(?:[?&#\\\\\\/][^<]*)?\\\\s*<\\\\\\/video>\\/Ui","\\/<video[^>]*>\\\\s*(?:https?:\\\\\\/\\\\\\/)?(?:www\\\\.)?youtu\\\\.be\\\\\\/([a-zA-Z0-9_\\\\-]+)(?:[?&#\\\\\\/][^<]*)?\\\\s*<\\\\\\/video>\\/Ui"],["<iframe width=\\"700\\" height=\\"394\\" src=\\"https:\\/\\/www.youtube.com\\/embed\\/$1\\" allow=\\"accelerometer; autoplay; encrypted-media; picture-in-picture\\" allowfullscreen title=\\"YouTube video player\\" loading=\\"lazy\\" referrerpolicy=\\"strict-origin-when-cross-origin\\"><\\/iframe>","<iframe width=\\"700\\" height=\\"394\\" src=\\"https:\\/\\/www.youtube.com\\/embed\\/$1\\" allow=\\"accelerometer; autoplay; encrypted-media; picture-in-picture\\" allowfullscreen title=\\"YouTube video player\\" loading=\\"lazy\\" referrerpolicy=\\"strict-origin-when-cross-origin\\"><\\/iframe>"]]',
  'cfgSetTagChilds' => '[["ul",["li"],false,true],["ol",["li"],false,true],["table",["caption","colgroup","tr","thead","tbody","tfoot"],false,true],["colgroup",["col"],false,true],["thead",["tr"],false,true],["tbody",["tr"],false,true],["tfoot",["tr"],false,true],["tr",["td","th"],false,true]]',
  'cfgSetTagCutWithContent' => 'script,object,iframe,style',
  'cfgSetTagNoAutoBr' => 'ul,ol,object,table,thead,tbody,tfoot,colgroup,tr',
  'cfgSetTagParamDefault' => '[["a","rel","noopener noreferrer",false]]',
  'cfgSetTagParamsRequired' => '{"img":["src"],"a":["href"]}',
  'cfgSetTagNoTypography' => 'pre,code,video',
  'cfgSetTagPreformatted' => 'pre,code',
  'cfgSetTagBlockType' => '["h4","h5","h6","ol","ul","blockquote","pre","code","video"]',
  'cfgSetTagShort' => 'br,img,hr,cut,col',
  'cfgSetTagIsEmpty' => 'colgroup',
  'cfgSetXHTMLMode' => false,
);

            case 'comments':
                return [
                    'cfgAllowTags' => 'p,a,br,blockquote,code,pre,i,b,u,em,strong,ul,ol,li',
                    'cfgAllowTagParams' => '{"a":{"0":"title","1":"href","target":["_blank","_self","_parent","_top"],"rel":"#text"}}',
                    'cfgSetTagParamsRequired' => '{"a":["href"]}',
                    'cfgSetTagParamDefault' => '[["a","rel","noopener noreferrer",false]]',
                    'cfgSetTagCutWithContent' => 'script,object,iframe,style',
                    'cfgSetTagShort' => 'br',
                    'cfgSetTagPreformatted' => 'pre',
                    'cfgSetTagNoTypography' => 'code,pre',
                    'cfgSetTagChilds' => '[["ul",["li"],false,true],["ol",["li"],false,true]]',
                    'cfgSetTagNoAutoBr' => 'ul,ol',
                    'cfgSetTagBlockType' => '["blockquote","pre","code","ul","ol"]',
                    'cfgSetAutoBrMode' => true,
                    'cfgSetAutoLinkMode' => true,
                ];

            case 'strict':
                return [
                    'cfgAllowTags' => 'p,br,b,i,em,strong,u,a',
                    'cfgAllowTagParams' => '{"a":["href"]}',
                    'cfgSetTagParamsRequired' => '{"a":["href"]}',
                    'cfgSetTagCutWithContent' => 'script,object,iframe,style',
                    'cfgSetTagShort' => 'br',
                    'cfgSetTagBlockType' => '["p"]',
                    'cfgSetAutoBrMode' => true,
                    'cfgSetAutoLinkMode' => true,
                ];

            default:
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: unknown preset "' . $preset . '" (expected comments, article or strict)');

                return [];
        }
    }


    /**
     * @param array $params
     */
    public function setParams(array $params = [])
    {
        // Allowed tags
        if (isset($params['cfgAllowTags'])) {
            $tags = $params['cfgAllowTags'];
            if (is_string($tags)) {
                $tags = array_map('trim', explode(',', $tags));
            } elseif (is_array($tags)) {
                $normalized = [];
                foreach ($tags as $tag) {
                    if (!is_scalar($tag)) {
                        $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: cfgAllowTags elements must be scalars, ' . gettype($tag) . ' given; skipping element');
                        continue;
                    }
                    $normalized[] = trim((string)$tag);
                }
                $tags = $normalized;
            } else {
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: cfgAllowTags must be a string or an array');
                $tags = null;
            }
            if (is_array($tags)) {
                $this->setParam('cfgAllowTags', $tags);
            }
            unset($params['cfgAllowTags']);
        }

        // Other settings
        foreach ($params as $k => $v) {
            $trimmedValue = is_string($v) ? ltrim($v) : '';
            if (strpos($k, 'cfg') !== 0) {
                continue;
            } elseif (!method_exists($this->jevix, $k)) {
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: unknown method ' . $k);
                continue;
            } elseif ($this->isBooleanCfgMethod($k)) {
                // Boolean mode methods receive strings like 'false'/'0' when
                // set through snippet calls (combo-boolean properties);
                // normalize explicitly instead of treating them as truthy.
                $bool = $this->normalizeBooleanValue($v);
                if ($bool === null) {
                    $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: invalid boolean value for ' . $k . ': ' . var_export($v, true));
                    continue;
                }
                $this->setParam($k, $bool);
            } elseif (is_bool($v)) {
                $this->setParam($k, $v);
            } elseif ($v === '' || $v === null || $v === []) {
                continue;
            } elseif (is_int($v) || is_float($v)) {
                $value = array_map('trim', explode(',', (string)$v));
                $this->setParam($k, $value);
            } elseif (is_string($v) && $trimmedValue !== '' && $trimmedValue[0] != '{' && $trimmedValue[0] != '[') {
                $value = array_map('trim', explode(',', $v));
                $this->setParam($k, $value);
            } else {
                if (is_array($v)) {
                    $value = $v;
                } elseif (is_string($v)) {
                    $value = json_decode($v, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: invalid JSON for ' . $k . ' (json error ' . json_last_error() . ')');
                        continue;
                    }
                } else {
                    $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: unsupported value type for ' . $k . ': ' . gettype($v));
                    continue;
                }
                if (!is_array($value)) {
                    $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: value for ' . $k . ' must decode to an array');
                    continue;
                }
                switch ($k) {
                    case 'cfgAllowTagParams':
                    case 'cfgSetTagParamsRequired':
                        foreach ($value as $k2 => $v2) {
                            try {
                                $this->jevix->$k($k2, $v2);
                            } catch (Throwable $ex) {
                                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $ex->getMessage());
                            }
                        }
                        break;

                    case 'cfgSetAutoReplace':
                    case 'cfgSetAutoPregReplace':
                        if (count($value) !== 2 || !isset($value[0]) || !isset($value[1])) {
                            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: ' . $k . ' expects a two-element array [from, to]');
                            break;
                        }
                        try {
                            $this->jevix->$k($value[0], $value[1]);
                        } catch (Throwable $e) {
                            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
                        }
                        break;

                    case 'cfgSetTagChilds':
                        foreach ($value as $tmp) {
                            if (!is_array($tmp) || !isset($tmp[0]) || !isset($tmp[1])) {
                                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: cfgSetTagChilds entry must be [tag, childs, isContainerOnly?, isChildOnly?]');
                                continue;
                            }
                            try {
                                $this->jevix->$k($tmp[0], $tmp[1], isset($tmp[2]) ? $tmp[2] : false, isset($tmp[3]) ? $tmp[3] : false);
                            } catch (Throwable $e) {
                                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
                            }
                        }
                        break;

                    case 'cfgSetTagParamDefault':
                        foreach ($value as $tmp) {
                            if (!is_array($tmp) || !isset($tmp[0]) || !array_key_exists(1, $tmp) || !array_key_exists(2, $tmp)) {
                                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix error: cfgSetTagParamDefault entry must be [tag, param, value, isRewrite?]');
                                continue;
                            }
                            try {
                                $this->jevix->$k($tmp[0], $tmp[1], $tmp[2], isset($tmp[3]) ? $tmp[3] : false);
                            } catch (Throwable $e) {
                                $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
                            }
                        }
                        break;

                    default:
                        $this->setParam($k, $value);
                }
            }
        }
    }


    /**
     * Jevix cfg* methods that take a boolean mode flag.
     *
     * @param string $method
     * @return bool
     */
    private function isBooleanCfgMethod($method)
    {
        return in_array($method, ['cfgSetAutoBrMode', 'cfgSetAutoLinkMode', 'cfgSetXHTMLMode'], true);
    }


    /**
     * Boolean config flag (debug, logErrors): snippet properties may
     * arrive as strings ('false' from combo-boolean overrides), which
     * empty() would treat as true. Unrecognized values mean false.
     *
     * @param string $key
     * @return bool
     */
    private function configBoolean($key)
    {
        if (!isset($this->config[$key])) {
            return false;
        }
        $bool = $this->normalizeBooleanValue($this->config[$key]);

        return $bool === null ? false : $bool;
    }


    /**
     * Whether an incoming config value still equals the shipped default,
     * tolerating the representations snippet properties may arrive in:
     * booleans as '1'/'true'/1, cfgAllowTags as an array, JSON strings
     * with different whitespace/escaping.
     *
     * @param string $key
     * @param mixed $value
     * @param mixed $default
     * @return bool
     */
    private function isSameAsDefault($key, $value, $default)
    {
        if ($default === $value) {
            return true;
        }
        if (is_bool($default)) {
            $normalized = $this->normalizeBooleanValue($value);

            return $normalized !== null && $normalized === $default;
        }
        if ($key === 'cfgAllowTags' && is_array($value) && is_string($default)) {
            $defaultTags = array_map('trim', explode(',', $default));
            $valueTags = [];
            foreach ($value as $tag) {
                if (is_scalar($tag)) {
                    $valueTags[] = trim((string)$tag);
                }
            }

            return $valueTags === $defaultTags;
        }
        if (is_string($default) && is_string($value)) {
            $trimmedDefault = ltrim($default);
            $trimmedValue = ltrim($value);
            if ($trimmedDefault !== '' && ($trimmedDefault[0] === '{' || $trimmedDefault[0] === '[')
                && $trimmedValue !== '' && ($trimmedValue[0] === '{' || $trimmedValue[0] === '[')) {
                return json_decode($trimmedDefault, true) === json_decode($trimmedValue, true);
            }
        }

        return false;
    }


    /**
     * Normalize a config value to bool for boolean mode methods.
     * Accepts bools, ints 0/1 and common boolean strings
     * ('true'/'false'/'1'/'0'/'yes'/'no'/'on'/'off'/'' via filter_var).
     *
     * @param mixed $value
     * @return bool|null Null when the value is not a recognizable boolean.
     */
    private function normalizeBooleanValue($value)
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_string($value)) {
            $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $bool === null ? null : $bool;
        }

        return null;
    }


    /**
     * @param $param
     * @param $value
     */
    function setParam($param, $value)
    {
        try {
            $this->jevix->$param($value);
        } catch (Throwable $e) {
            $this->modx->log(modX::LOG_LEVEL_ERROR, 'Jevix exception: ' . $e->getMessage());
        }
    }

}
