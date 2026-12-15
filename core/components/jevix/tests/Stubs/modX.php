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
        const LOG_LEVEL_INFO = 2;
        const LOG_LEVEL_ERROR = 1;
    }
}

if (!class_exists('FakeLexicon')) {
    class FakeLexicon
    {
        /** @var array<string> */
        public $loaded = [];

        /** @var array<string, string> */
        private $entries = [
            'jevix_could_not_load' => 'Could not load Jevix class!',
        ];

        public function load($topic)
        {
            $this->loaded[] = $topic;
        }

        public function get($key, $params = null)
        {
            return isset($this->entries[$key]) ? $this->entries[$key] : '';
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
        private $logLevel = 5;

        /** @var bool What loadClass() should return (failure-path tests). */
        public $loadClassResult = true;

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

        public function loggedMessages()
        {
            return array_column($this->logs, 1);
        }
    }
}
