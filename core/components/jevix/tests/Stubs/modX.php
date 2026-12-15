<?php
/**
 * Minimal modX/xPDO stubs for unit tests (modx-pro/modx-jevix#12).
 *
 * The real classes are only defined when no MODX is loaded, so the
 * test suite can run without a MODX installation or a database.
 */

if (!class_exists('xPDO')) {
    class xPDO
    {
        // Values mirror the real xPDO constants.
        const LOG_LEVEL_FATAL = 0;
        const LOG_LEVEL_ERROR = 1;
        const LOG_LEVEL_WARN = 2;
        const LOG_LEVEL_INFO = 3;
        const LOG_LEVEL_DEBUG = 4;
    }
}

if (!class_exists('FakeLexicon')) {
    class FakeLexicon
    {
        /** @var array<string> */
        public $loaded = [];

        /** @var array<string, string> */
        private $entries = [];

        public function __construct()
        {
            // Load the real English lexicon entries, so tests cannot go
            // green against strings that do not ship with the package.
            $langFile = dirname(__DIR__, 2) . '/lexicon/en/default.inc.php';
            if (is_file($langFile)) {
                $_lang = [];
                include $langFile;
                $this->entries = $_lang;
            }
        }

        public function load($topic)
        {
            $this->loaded[] = $topic;
        }

        /**
         * Mirror modLexicon::process(): returns the entry, or the key
         * itself when it is missing from the lexicon.
         */
        public function process($key, $params = [], $language = '')
        {
            return isset($this->entries[$key]) ? $this->entries[$key] : $key;
        }
    }
}

if (!class_exists('modX')) {
    class modX extends xPDO
    {
        /** @var FakeLexicon */
        public $lexicon;

        /** @var array<int, array{0: int, 1: string}> Captured log records. */
        public $logs = [];

        /** @var int */
        private $logLevel = self::LOG_LEVEL_DEBUG;

        /** @var bool What loadClass() should return (failure-path tests). */
        public $loadClassResult = true;

        /** @var array<string, mixed> System settings for getOption(). */
        public $settings = [];

        /** @var array<string, int> Existing modTemplateVar objects (name => id). */
        public $templateVars = [];

        /** @var modResource|null Resource used for modTemplateVarResource lookups. */
        public $resourceForTvLookup;

        /** @var object|null Current system event stub ($modx->event->name). */
        public $event;

        public function __construct()
        {
            $this->lexicon = new FakeLexicon();
        }

        public function getLogLevel()
        {
            return $this->logLevel;
        }

        public function setLogLevel($level)
        {
            $this->logLevel = $level;
        }

        public function log($level, $message)
        {
            $this->logs[] = [$level, is_string($message) ? $message : ('<' . get_class($message) . '> ' . $message->getMessage())];
        }

        public function loadClass($class, $path = '', $seed = true, $transient = false)
        {
            // ModxJevix is already loaded by the test bootstrap.
            return $this->loadClassResult;
        }

        public function getObject($class, $criteria = null, $cacheFlag = true)
        {
            if ($class === 'modTemplateVar' && is_array($criteria) && isset($criteria['name'])
                && isset($this->templateVars[$criteria['name']])) {
                return new StubTemplateVar($this->templateVars[$criteria['name']], $criteria['name']);
            }
            if ($class === 'modTemplateVarResource' && is_array($criteria) && isset($criteria['tmplvarid'])
                && $this->resourceForTvLookup) {
                $name = array_search($criteria['tmplvarid'], $this->templateVars, true);
                if ($name !== false && array_key_exists($name, $this->resourceForTvLookup->tvs)) {
                    return new StubTemplateVarResource($this->resourceForTvLookup->tvs[$name]);
                }
            }

            return null;
        }

        public function getOption($key, $options = null, $default = null, $skipEmpty = false)
        {
            return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
        }

        public function loggedMessages()
        {
            return array_column($this->logs, 1);
        }
    }
}

if (!class_exists('StubTemplateVar')) {
    class StubTemplateVar
    {
        private $id;
        private $name;

        public function __construct($id, $name)
        {
            $this->id = $id;
            $this->name = $name;
        }

        public function get($key)
        {
            if ($key === 'id') {
                return $this->id;
            }

            return $key === 'name' ? $this->name : null;
        }
    }
}

if (!class_exists('StubTemplateVarResource')) {
    class StubTemplateVarResource
    {
        private $value;

        public function __construct($value)
        {
            $this->value = $value;
        }

        public function get($key)
        {
            return $key === 'value' ? $this->value : null;
        }
    }
}
