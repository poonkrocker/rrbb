<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(RRBB_ROOT, RecursiveDirectoryIterator::SKIP_DOTS)
);

$checked = 0;
foreach ($it as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $path = str_replace('\\', '/', $file->getPathname());
    if (preg_match('#/(\.git|\.deploy_backups|vendor|Uploads)/#', $path)) {
        continue;
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1';
    $out = [];
    $ec  = 0;
    exec($cmd, $out, $ec);
    rrbb_test_assert($ec === 0, "PHP syntax error in {$path}: " . implode("\n", $out));
    $checked++;
}

rrbb_test_assert($checked >= 20, "Expected at least 20 PHP files linted, checked {$checked}");
echo "01_syntax_check: OK ({$checked} files)\n";
