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
    $composer = getenv('COMPOSER_BINARY');
    if ($composer === false || trim($composer) === '') {
        $composer = trim((string)shell_exec('command -v composer 2>/dev/null'));
    }
    if ($composer === '' || !function_exists('exec')) {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Composer executable not found (set COMPOSER_BINARY or add composer to PATH; exec() must be enabled); cannot install component dependencies in ' . $componentPath);

        return false;
    }

    $command = 'cd ' . escapeshellarg($componentPath)
        . ' && ' . escapeshellarg($composer)
        . ' install --no-dev --prefer-dist --optimize-autoloader --no-interaction 2>&1';
    $output = [];
    $exitCode = -1;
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

/**
 * Recursively copy a directory tree.
 *
 * @param string $source
 * @param string $destination
 */
function copyDirectory($source, $destination)
{
    if (!is_dir($destination) && !mkdir($destination, 0750, true)) {
        throw new RuntimeException('Could not create directory ' . $destination);
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $item) {
        $target = $destination . DIRECTORY_SEPARATOR . $items->getSubPathname();
        if ($item->isLink()) {
            $linkTarget = $item->getRealPath();
            if ($linkTarget === false) {
                throw new RuntimeException('Broken symlink in staged sources: ' . $item->getPathname());
            }
            if (is_dir($linkTarget)) {
                copyDirectory($linkTarget, $target);
            } elseif (!copy($linkTarget, $target)) {
                throw new RuntimeException('Could not copy ' . $item->getPathname() . ' to ' . $target);
            }
        } elseif ($item->isDir()) {
            if (!is_dir($target) && !mkdir($target, 0750, true)) {
                throw new RuntimeException('Could not create directory ' . $target);
            }
        } elseif (!copy($item->getPathname(), $target)) {
            throw new RuntimeException('Could not copy ' . $item->getPathname() . ' to ' . $target);
        }
    }
}

/**
 * Recursively remove a directory tree; missing paths are ignored.
 *
 * @param string $path
 */
function removeDirectory($path)
{
    if (is_link($path)) {
        unlink($path);

        return;
    }
    if (!is_dir($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isLink()) {
            unlink($item->getPathname());
        } elseif ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($path);
}
