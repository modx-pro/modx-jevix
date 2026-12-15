<?php
/**
 * Minimal modResource stub for plugin unit tests (modx-pro/modx-jevix#29).
 * Only defined when no real MODX is loaded.
 */

if (!class_exists('modResource')) {
    class modResource
    {
        /** @var array<string, mixed> Resource fields (content, pagetitle, ...) */
        public $fields = [];

        /** @var array<string, mixed> TV values by name */
        public $tvs = [];

        /** @var int Number of save() calls (recursion-guard assertions). */
        public $saveCount = 0;

        public function get($key)
        {
            return array_key_exists($key, $this->fields) ? $this->fields[$key] : null;
        }

        public function set($key, $value)
        {
            $this->fields[$key] = $value;
        }

        public function getTVValue($name)
        {
            return array_key_exists($name, $this->tvs) ? $this->tvs[$name] : null;
        }

        /** @var bool What setTVValue() should return (failure-path tests). */
        public $setTVValueResult = true;

        public function setTVValue($name, $value)
        {
            if ($this->setTVValueResult) {
                $this->tvs[$name] = $value;
            }

            return $this->setTVValueResult;
        }

        public function save()
        {
            $this->saveCount++;

            return true;
        }
    }
}
