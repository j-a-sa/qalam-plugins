<?php

$root = dirname(__DIR__);
$dist = $root.'/dist';
$only = array_slice($argv, 1);

if (! class_exists(ZipArchive::class)) {
    fwrite(STDERR, "The zip extension is required.\n");
    exit(1);
}

if (! is_dir($dist)) {
    mkdir($dist, 0775, true);
}

$built = 0;

foreach (array_merge(glob($root.'/plugins/*', GLOB_ONLYDIR), glob($root.'/themes/*', GLOB_ONLYDIR)) as $dir) {
    $slug = basename($dir);

    if ($only !== [] && ! in_array($slug, $only, true)) {
        continue;
    }

    $manifestFile = is_file($dir.'/plugin.json') ? 'plugin.json' : 'theme.json';
    $manifest = json_decode((string) @file_get_contents($dir.'/'.$manifestFile), true);

    if (! is_array($manifest) || ($manifest['slug'] ?? '') !== $slug || empty($manifest['version'])) {
        fwrite(STDERR, "Skipping {$slug}: {$manifestFile} is missing or its slug does not match the folder.\n");
        continue;
    }

    $file = $dist.'/'.$slug.'-'.$manifest['version'].'.zip';
    @unlink($file);

    $zip = new ZipArchive;

    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Cannot create {$file}\n");
        exit(1);
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $item) {
        $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($dir) + 1));

        if ($item->isDir() || str_starts_with($relative, 'tests/') || str_ends_with($relative, '.DS_Store')) {
            continue;
        }

        $zip->addFile($item->getPathname(), $slug.'/'.$relative);
    }

    if (! is_file($dir.'/LICENSE')) {
        $zip->addFile($root.'/LICENSE', $slug.'/LICENSE');
    }

    if (! $zip->close() || ! is_file($file)) {
        fwrite(STDERR, "Could not write {$file}\n");
        exit(1);
    }

    printf("%-34s %8.1f KB  %s\n", $slug.' '.$manifest['version'], filesize($file) / 1024, hash_file('sha256', $file));
    $built++;
}

echo $built." package(s) in dist/\n";
