<?php

$root = dirname(__DIR__);
$target = rtrim($argv[1] ?? '', '/\\');
$withPrivate = in_array('--private', array_slice($argv, 2), true);

$private = dirname($root).'/qalam-plugins-private';

if ($target === '' || ! is_file($target.'/artisan')) {
    fwrite(STDERR, "Usage: php tools/sync.php <path-to-qalam> [--private]\n");
    exit(1);
}

if ($withPrivate && ! is_dir($private)) {
    fwrite(STDERR, "--private needs the qalam-plugins-private repo next to qalam-plugins: {$private}\n");
    exit(1);
}

function copyTree(string $from, string $to): void
{
    if (! is_dir($to) && ! mkdir($to, 0775, true)) {
        throw new RuntimeException("Cannot create {$to}");
    }

    foreach (new FilesystemIterator($from, FilesystemIterator::SKIP_DOTS) as $item) {
        $dest = $to.DIRECTORY_SEPARATOR.$item->getFilename();

        if ($item->isDir()) {
            copyTree($item->getPathname(), $dest);
        } elseif (! copy($item->getPathname(), $dest)) {
            throw new RuntimeException("Cannot copy {$item->getPathname()} to {$dest}");
        }
    }
}

function removeTree(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        if (! ($item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()))) {
            throw new RuntimeException("Cannot remove {$item->getPathname()}");
        }
    }

    if (! rmdir($dir)) {
        throw new RuntimeException("Cannot remove {$dir}");
    }
}

function replaceTree(string $from, string $dest): void
{
    $new = $dest.'.sync-new';
    $old = $dest.'.sync-old';
    removeTree($new);
    removeTree($old);
    copyTree($from, $new);

    if (is_dir($dest) && ! rename($dest, $old)) {
        removeTree($new);
        throw new RuntimeException("Cannot move {$dest} aside (is a file in it open?)");
    }

    if (! rename($new, $dest)) {
        if (is_dir($old)) {
            rename($old, $dest);
        }

        throw new RuntimeException("Cannot move {$new} into place");
    }

    removeTree($old);
}

try {
    foreach (glob($root.'/themes/*', GLOB_ONLYDIR) as $dir) {
        replaceTree($dir, $target.'/themes/'.basename($dir));
        echo 'synced theme '.basename($dir).PHP_EOL;
    }

    foreach (glob($root.'/plugins/*', GLOB_ONLYDIR) as $dir) {
        replaceTree($dir, $target.'/plugins/'.basename($dir));
        echo 'synced '.basename($dir).PHP_EOL;
    }

    foreach ($withPrivate ? glob($private.'/*', GLOB_ONLYDIR) : [] as $dir) {
        $kind = is_file($dir.'/theme.json') ? 'themes' : 'plugins';
        replaceTree($dir, $target.'/'.$kind.'/'.basename($dir));
        echo 'synced private '.basename($dir).PHP_EOL;
    }
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Sync stopped: '.$e->getMessage().PHP_EOL);
    exit(1);
}

echo PHP_EOL.'Run the plugin tests from the Qalam folder:'.PHP_EOL.'  php vendor/bin/pest plugins'.PHP_EOL;
