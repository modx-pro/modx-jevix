<?php

require_once 'build.config.php';

// Define sources
$root = dirname(dirname(__FILE__)) . '/';
$sources = [
    'root' => $root,
    'build' => $root . '_build/',
    'data' => $root . '_build/data/',
    'resolvers' => $root . '_build/resolvers/',
    'snippets' => $root . 'core/components/' . PKG_NAME_LOWER . '/elements/snippets/',
    'lexicon' => $root . 'core/components/' . PKG_NAME_LOWER . '/lexicon/',
    'docs' => $root . 'core/components/' . PKG_NAME_LOWER . '/docs/',
    'source_core' => $root . 'core/components/' . PKG_NAME_LOWER,
];
unset($root);

/** @noinspection PhpIncludeInspection */
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
/** @noinspection PhpIncludeInspection */
require_once $sources['build'] . '/includes/functions.php';

$modx = new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget('ECHO');
$modx->getService('error', 'error.modError');
$modx->loadClass('transport.modPackageBuilder', '', false, true);

if (!XPDO_CLI_MODE) {
    echo '<pre>';
}
// Stage a copy of the component sources first, then install production
// dependencies (modx-pro/jevix core) INSIDE the staged copy and strip
// development artifacts (tests, phpunit config/cache) from it. The working
// tree (including its vendor/ with dev dependencies) stays untouched, and
// the built package actually contains vendor/autoload.php - otherwise the
// snippet fatals on a clean install (modx-pro/modx-jevix#7, #13).
$stagingRoot = sys_get_temp_dir() . '/modx-jevix-build-' . str_replace('.', '', uniqid('', true));
// The file vehicle extracts files relative to the source directory basename,
// so the staged directory itself must be named after the package (jevix);
// otherwise files land in core/components/<staging-name>/... on install and
// the snippet cannot load its model class.
$stagingPath = $stagingRoot . '/' . PKG_NAME_LOWER;
// Remove the staging tree even when the build aborts midway.
register_shutdown_function(function () use ($stagingRoot) {
    if (is_dir($stagingRoot)) {
        removeDirectory($stagingRoot);
    }
});
copyDirectory($sources['source_core'], $stagingPath);
// The canonical changelog lives at the repository root; the package
// carries it as docs/changelog.txt inside the staged copy (#15).
if (!is_file($sources['root'] . 'CHANGELOG.md')) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Root CHANGELOG.md not found; aborting build.');
    exit(1);
}
if (!copy($sources['root'] . 'CHANGELOG.md', $stagingPath . '/docs/changelog.txt')) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Failed to stage CHANGELOG.md into the package copy.');
    exit(1);
}
if (!installComposerDependencies($modx, $stagingPath)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Aborting build: component dependencies are not installed.');
    exit(1);
}
removeDirectory($stagingPath . '/tests');
removeDirectory($stagingPath . '/vendor/modx-pro/jevix/tests');
foreach (['phpunit.xml.dist', '.phpunit.result.cache'] as $devFile) {
    if (is_file($stagingPath . '/' . $devFile)) {
        unlink($stagingPath . '/' . $devFile);
    }
}
$modx->log(modX::LOG_LEVEL_INFO, 'Staged package sources in ' . $stagingPath);
// MODX 3 uses namespaced transport classes (with its own composer
// autoloader); MODX 2.x uses the legacy global class loaded above.
$builderClass = 'modPackageBuilder';
if (!class_exists($builderClass, false) && is_file(MODX_CORE_PATH . 'vendor/autoload.php')) {
    require_once MODX_CORE_PATH . 'vendor/autoload.php';
}
if (class_exists('MODX\\Revolution\\Transport\\modPackageBuilder')) {
    $builderClass = 'MODX\\Revolution\\Transport\\modPackageBuilder';
}
// Vehicle classes are namespaced in MODX 3 (xPDO 3) and global in MODX 2.x.
$fileVehicleClass = class_exists('xPDO\\Transport\\xPDOFileVehicle') ? 'xPDO\\Transport\\xPDOFileVehicle' : 'xPDOFileVehicle';
$objectVehicleClass = class_exists('xPDO\\Transport\\xPDOObjectVehicle') ? 'xPDO\\Transport\\xPDOObjectVehicle' : 'xPDOObjectVehicle';
if (!class_exists($builderClass, false)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Transport package builder class "' . $builderClass . '" not found; neither MODX 2.x nor MODX 3.x transport classes are available.');
    exit(1);
}
$builder = new $builderClass($modx);
$builder->createPackage(PKG_NAME_LOWER, PKG_VERSION, PKG_RELEASE);
$builder->registerNamespace(PKG_NAME_LOWER, false, true, PKG_NAMESPACE_PATH);
$modx->log(modX::LOG_LEVEL_INFO, 'Created Transport Package and Namespace.');

$attributes = [
    'vehicle_class' => $fileVehicleClass,
];
$data = [
    'source' => $stagingPath,
    'target' => "return MODX_CORE_PATH . 'components/';",
];
$vehicle = $builder->createVehicle($data, $attributes);
if (defined('BUILD_RESOLVERS')) {
    foreach (BUILD_RESOLVERS as $resolver) {
        if ($vehicle->resolve('php', ['source' => $sources['resolvers'] . 'resolve.' . $resolver . '.php'])) {
            $modx->log(modX::LOG_LEVEL_INFO, 'Added resolver "' . $resolver . '" to category.');
        } else {
            $modx->log(modX::LOG_LEVEL_INFO, 'Could not add resolver "' . $resolver . '" to category.');
        }
    }
}
$builder->putVehicle($vehicle);

// Add snippets
if (defined('BUILD_SNIPPET_UPDATE')) {
    $attributes = [
        'vehicle_class' => $objectVehicleClass,
        xPDOTransport::PRESERVE_KEYS => false,
        xPDOTransport::UPDATE_OBJECT => BUILD_SNIPPET_UPDATE,
        xPDOTransport::UNIQUE_KEY => 'name',
    ];
    /** @noinspection PhpIncludeInspection */
    $snippets = require $sources['data'] . 'transport.snippets.php';
    /** @var modSnippet $snippet */
    foreach ($snippets as $snippet) {
        $vehicle = $builder->createVehicle($snippet, $attributes);
        $builder->putVehicle($vehicle);
    }
    $modx->log(modX::LOG_LEVEL_INFO, 'Packaged in ' . count($snippets) . ' snippets.');
}

// Add system settings
$systemSettings = require $sources['data'] . 'transport.systemsettings.php';
foreach ($systemSettings as $setting) {
    $vehicle = $builder->createVehicle($setting, [
        'vehicle_class' => $objectVehicleClass,
        xPDOTransport::PRESERVE_KEYS => true,
        // Never overwrite an existing setting on upgrade: the value is
        // user-owned configuration (e.g. jevix_preset set in the manager).
        xPDOTransport::UPDATE_OBJECT => false,
        xPDOTransport::UNIQUE_KEY => 'key',
    ]);
    $builder->putVehicle($vehicle);
}
$modx->log(modX::LOG_LEVEL_INFO, 'Packaged in ' . count($systemSettings) . ' system settings.');

// Now pack in the license file, readme and setup options
$builder->setPackageAttributes([
    'changelog' => file_get_contents($sources['root'] . 'CHANGELOG.md'),
    'license' => file_get_contents($sources['docs'] . 'license.txt'),
    'readme' => file_get_contents($sources['docs'] . 'readme.txt'),
]);
$modx->log(modX::LOG_LEVEL_INFO, 'Added package attributes and setup options.');
$modx->log(modX::LOG_LEVEL_INFO, 'Packing up transport package zip...');
$packed = $builder->pack();
removeDirectory($stagingRoot);
if ($packed === false) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Failed to pack transport package.');
    exit(1);
}

$signature = $builder->getSignature();
if (defined('PKG_AUTO_INSTALL') && PKG_AUTO_INSTALL) {
    $sig = explode('-', $signature);
    $versionSignature = explode('.', $sig[1]);

    /** @var modTransportPackage $package */
    if (!$package = $modx->getObject('transport.modTransportPackage', ['signature' => $signature])) {
        $package = $modx->newObject('transport.modTransportPackage');
        $package->set('signature', $signature);
        $package->fromArray([
            'created' => date('Y-m-d h:i:s'),
            'updated' => null,
            'state' => 1,
            'workspace' => 1,
            'provider' => 0,
            'source' => $signature . '.transport.zip',
            'package_name' => PKG_NAME,
            'version_major' => $versionSignature[0],
            'version_minor' => !empty($versionSignature[1]) ? $versionSignature[1] : 0,
            'version_patch' => !empty($versionSignature[2]) ? $versionSignature[2] : 0,
        ]);
        if (!empty($sig[2])) {
            $r = preg_split('/([0-9]+)/', $sig[2], -1, PREG_SPLIT_DELIM_CAPTURE);
            if (is_array($r) && !empty($r)) {
                $package->set('release', $r[0]);
                $package->set('release_index', (isset($r[1]) ? $r[1] : '0'));
            } else {
                $package->set('release', $sig[2]);
            }
        }
        $package->save();
    }

    if ($package->install()) {
        // MODX 3 processors are classes (legacy lowercase path strings do
        // not resolve on case-sensitive filesystems); MODX 2.x uses them.
        $clearCacheProcessor = class_exists('MODX\\Revolution\\Processors\\System\\ClearCache')
            ? 'MODX\\Revolution\\Processors\\System\\ClearCache'
            : 'system/clearcache';
        $modx->runProcessor($clearCacheProcessor);
    }
}
if (!empty($_GET['download'])) {
    echo '<script>document.location.href = "/core/packages/' . $signature . '.transport.zip' . '";</script>';
}

$modx->log(modX::LOG_LEVEL_INFO, 'Execution time: ' . round(microtime(true) - $modx->startTime, 5) . 's');
if (!XPDO_CLI_MODE) {
    echo '</pre>';
}