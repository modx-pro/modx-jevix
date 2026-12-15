<?php
/**
 * PHPUnit bootstrap (modx-pro/modx-jevix#12).
 * Requires production dependencies: composer install (see #7/#13).
 */

error_reporting(-1);
ini_set('display_errors', '1');

$componentPath = dirname(__DIR__);
$autoload = $componentPath . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException(
        'Jevix core vendor/autoload.php not found. Run "composer install" in core/components/jevix/ first.'
    );
}
require $autoload;

require __DIR__ . '/Stubs/modX.php';
require __DIR__ . '/Stubs/modResource.php';
require $componentPath . '/model/jevix.class.php';

if (!defined('MODX_CORE_PATH')) {
    // Referenced by the snippet file; the stub loadClass() ignores the path.
    define('MODX_CORE_PATH', dirname($componentPath, 2) . '/');
}

/**
 * Default snippet properties from _build/properties/properties.jevix.php
 * as a plain name => value map (the same defaults a snippet call gets).
 *
 * @return array<string, mixed>
 */
function jevixDefaultConfig()
{
    if (!defined('PKG_NAME_LOWER')) {
        define('PKG_NAME_LOWER', 'jevix');
    }
    // tests/ -> component -> components -> core -> repository root
    $propertiesFile = dirname(__DIR__, 4) . '/_build/properties/properties.jevix.php';
    $properties = require $propertiesFile;

    $config = [];
    foreach ($properties as $property) {
        $config[$property['name']] = $property['value'];
    }

    return $config;
}
