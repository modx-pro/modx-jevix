<?php

function getSnippetContent($filename)
{
    $o = file_get_contents($filename);
    $o = trim(str_replace(['<?php', '?>'], '', $o));

    return $o;
}

/**
 * Install production composer dependencies of a component directory,
 * so the transport package vehicle actually contains vendor/autoload.php
 * and the libraries it needs (modx-pro/modx-jevix#7).
 *
 * @param modX $modx
 * @param string $componentPath Absolute path of the component directory
 *                              containing composer.json/composer.lock.
 * @return bool True when vendor/autoload.php exists after the install.
 */
function installComposerDependencies($modx, $componentPath)
{
    $composer = trim((string)shell_exec('command -v composer 2>/dev/null'));
    if ($composer === '') {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Composer executable not found in PATH; cannot install component dependencies in ' . $componentPath);

        return false;
    }

    $command = 'cd ' . escapeshellarg($componentPath)
        . ' && ' . escapeshellarg($composer)
        . ' install --no-dev --prefer-dist --optimize-autoloader --no-interaction 2>&1';
    $output = [];
    $exitCode = 0;
    exec($command, $output, $exitCode);
    foreach ($output as $line) {
        $modx->log(modX::LOG_LEVEL_INFO, $line);
    }

    if ($exitCode !== 0) {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Composer install failed with exit code ' . $exitCode . ' in ' . $componentPath);

        return false;
    }
    if (!file_exists($componentPath . '/vendor/autoload.php')) {
        $modx->log(modX::LOG_LEVEL_ERROR, 'vendor/autoload.php was not created by composer install in ' . $componentPath);

        return false;
    }

    return true;
}
