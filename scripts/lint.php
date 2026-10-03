<?php

declare(strict_types=1);

/**
 * Runs `php -l` on every PHP file of the SDK (src, tests, examples, scripts).
 * Exits with a non-zero status when any file fails to compile.
 */

$root = dirname(__DIR__);
$directories = ['src', 'tests', 'examples', 'scripts'];
$failures = 0;
$checked = 0;

foreach ($directories as $directory) {
    $base = $root . DIRECTORY_SEPARATOR . $directory;
    if (!is_dir($base)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }

        $checked++;
        $command = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname());
        $output = [];
        $exitCode = 0;
        exec($command . ' 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            $failures++;
            fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
        }
    }
}

fwrite(STDOUT, sprintf('Linted %d file(s), %d failure(s).%s', $checked, $failures, PHP_EOL));
exit($failures === 0 ? 0 : 1);
