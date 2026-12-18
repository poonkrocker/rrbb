<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_marketing_helpers.php';

$cfg = rrbb_test_load_config();
$pdo = rrbb_test_pdo($cfg);

$entryKey  = 'pz_2099_a1b2c3d4e5';
$year      = 2099;
$weekStart = '2099-12-31';

// Ensure document root resolves Uploads under repo root during CLI run
$_SERVER['DOCUMENT_ROOT'] = RRBB_ROOT;

$makePngBytes = static function (int $r, int $g, int $b): string {
    $im = imagecreatetruecolor(24, 24);
    $c  = imagecolorallocate($im, $r, $g, $b);
    imagefilledrectangle($im, 0, 0, 23, 23, $c);
    ob_start();
    imagepng($im);
    $bytes = (string)ob_get_clean();
    imagedestroy($im);
    return $bytes;
};

$uploadsPreExisted = is_dir(RRBB_ROOT . '/Uploads');
$marketingPreExisted = is_dir(RRBB_ROOT . '/Uploads/marketing');

$srcTmp1 = tempnam(sys_get_temp_dir(), 'rrbb_src1_') . '.png';
$srcTmp2 = tempnam(sys_get_temp_dir(), 'rrbb_src2_') . '.png';
file_put_contents($srcTmp1, $makePngBytes(200, 30, 30));
file_put_contents($srcTmp2, $makePngBytes(30, 140, 60));

$outPng1 = $makePngBytes(10, 20, 30);
$outPng2 = $makePngBytes(40, 50, 60);

$removeTree = static function (string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $p = $item->getPathname();
        $item->isDir() ? @rmdir($p) : @unlink($p);
    }
    @rmdir($dir);
};

try {
    $pdo->prepare('DELETE FROM weekly_pizza_creatives WHERE entry_key = ?')->execute([$entryKey]);

    $baseConfig = ['headline' => 'PIZZA CI TEST', 'variant' => 'classic'];
    $srcUpload1 = [
        'tmp_name'          => $srcTmp1,
        'error'             => UPLOAD_ERR_OK,
        'size'              => filesize($srcTmp1),
        '_allow_local_test' => true,
    ];

    // 1. Atomic save V1
    $res1 = rrbbMarketingSaveCreative($pdo, [
        'entry_key'         => $entryKey,
        'source_year'       => $year,
        'source_week_start' => $weekStart,
        'source_name'       => 'Pizza CI Test',
        'template_id'       => 'hero',
        'format'            => 'story',
        'config_arr'        => $baseConfig,
        'output_bytes'      => $outPng1,
        'output_mime'       => 'image/png',
        'output_ext'        => 'png',
        'source_upload'     => $srcUpload1,
    ], $cfg);
    rrbb_test_assert(!empty($res1['ok']) && (int)$res1['status'] === 200, 'Save V1 failed');
    $v1 = $res1['item'];
    $v1Id = (int)$v1['id'];
    rrbb_test_assert(is_file(RRBB_ROOT . '/' . $v1['output_path']), 'V1 output missing');
    rrbb_test_assert(is_file(RRBB_ROOT . '/' . $v1['source_photo_path']), 'V1 source missing');
    $v1Json = rrbbMarketingCreativeJsonFromOutput($v1['output_path']);
    rrbb_test_assert($v1Json !== '' && is_file(RRBB_ROOT . '/' . $v1Json), 'V1 metadata JSON missing');

    // 2. Overwrite without confirm_overwrite returns 409 needs_confirm
    $conflict = rrbbMarketingSaveCreative($pdo, [
        'entry_key'         => $entryKey,
        'source_year'       => $year,
        'source_week_start' => $weekStart,
        'source_name'       => 'Pizza CI Test',
        'template_id'       => 'hero',
        'format'            => 'story',
        'config_arr'        => ['headline' => 'NO CONFIRM'],
        'creative_id'       => $v1Id,
        'confirm_overwrite' => false,
        'output_bytes'      => $outPng2,
        'output_mime'       => 'image/png',
        'output_ext'        => 'png',
    ], $cfg);
    rrbb_test_assert((int)$conflict['status'] === 409 && !empty($conflict['needs_confirm']), 'Expected 409 needs_confirm');

    // 3. Injected failure before DB write rolls back temp files and keeps V1 intact
    $entryDir = RRBB_ROOT . "/Uploads/marketing/weekly-pizzas/{$year}/{$entryKey}";
    $filesBefore = scandir($entryDir);
    sort($filesBefore);

    $failedSave = false;
    try {
        rrbbMarketingSaveCreative($pdo, [
            'entry_key'         => $entryKey,
            'source_year'       => $year,
            'source_week_start' => $weekStart,
            'source_name'       => 'Pizza CI Test',
            'template_id'       => 'hero',
            'format'            => 'story',
            'config_arr'        => ['headline' => 'FAIL ROLLBACK'],
            'creative_id'       => $v1Id,
            'confirm_overwrite' => true,
            'output_bytes'      => $outPng2,
            'output_mime'       => 'image/png',
            'output_ext'        => 'png',
            'replace_source_photo' => true,
            'source_upload'     => [
                'tmp_name'          => $srcTmp2,
                'error'             => UPLOAD_ERR_OK,
                'size'              => filesize($srcTmp2),
                '_allow_local_test' => true,
            ],
        ], $cfg, [
            'before_db_write' => static function (): void {
                throw new RuntimeException('Simulated DB error');
            },
        ]);
    } catch (RuntimeException $e) {
        $failedSave = true;
    }
    rrbb_test_assert($failedSave, 'Injected failure hook must throw');
    $filesAfter = scandir($entryDir);
    sort($filesAfter);
    rrbb_test_assert_equals($filesBefore, $filesAfter, 'Rollback must remove all temporary artifacts without touching V1');

    // 4. Shared source retention across V1 and V2, and overwrite cleanup
    $res2 = rrbbMarketingSaveCreative($pdo, [
        'entry_key'         => $entryKey,
        'source_year'       => $year,
        'source_week_start' => $weekStart,
        'source_name'       => 'Pizza CI Test V2',
        'template_id'       => 'editorial',
        'format'            => 'feed',
        'config_arr'        => ['headline' => 'V2 SHARE'],
        'output_bytes'      => $outPng2,
        'output_mime'       => 'image/png',
        'output_ext'        => 'png',
        'source_upload'     => [
            'tmp_name'          => $srcTmp1,
            'error'             => UPLOAD_ERR_OK,
            'size'              => filesize($srcTmp1),
            '_allow_local_test' => true,
        ],
    ], $cfg);
    $v2 = $res2['item'];
    $v2Id = (int)$v2['id'];
    rrbb_test_assert_equals($v1['source_photo_path'], $v2['source_photo_path'], 'Identical source photo should deduplicate path');

    // Delete V1 -> shared source_photo must remain because V2 still references it
    rrbbMarketingDeleteCreative($pdo, $v1Id, $entryKey);
    rrbb_test_assert(!is_file(RRBB_ROOT . $v1['output_path']), 'V1 output must be deleted');
    rrbb_test_assert(is_file(RRBB_ROOT . $v2['source_photo_path']), 'Shared source photo must remain while V2 uses it');

    // Overwrite V2 with new output -> old V2 output removed after commit
    $res2Upd = rrbbMarketingSaveCreative($pdo, [
        'entry_key'         => $entryKey,
        'source_year'       => $year,
        'source_week_start' => $weekStart,
        'source_name'       => 'Pizza CI Test V2 Overwritten',
        'template_id'       => 'editorial',
        'format'            => 'square',
        'config_arr'        => ['headline' => 'V2 OVERWRITTEN'],
        'creative_id'       => $v2Id,
        'confirm_overwrite' => true,
        'output_bytes'      => $outPng1,
        'output_mime'       => 'image/png',
        'output_ext'        => 'png',
    ], $cfg);
    rrbb_test_assert((int)$res2Upd['status'] === 200, 'Overwrite V2 failed');
    rrbb_test_assert(!is_file(RRBB_ROOT . $v2['output_path']), 'Previous V2 output should be cleaned after overwrite');
    rrbb_test_assert(is_file(RRBB_ROOT . $res2Upd['item']['output_path']), 'Updated V2 output missing');

    // Delete final consumer V2 -> source photo must now be deleted
    rrbbMarketingDeleteCreative($pdo, $v2Id, $entryKey);
    rrbb_test_assert(!is_file(RRBB_ROOT . $v2['source_photo_path']), 'Shared source photo should be cleaned when last consumer deleted');

    echo "05_marketing_persistence_test: OK\n";
} finally {
    $pdo->prepare('DELETE FROM weekly_pizza_creatives WHERE entry_key = ?')->execute([$entryKey]);
    @unlink($srcTmp1);
    @unlink($srcTmp2);
    $removeTree(RRBB_ROOT . "/Uploads/marketing/weekly-pizzas/{$year}");
    if (!$marketingPreExisted && is_dir(RRBB_ROOT . '/Uploads/marketing')) {
        $wkItems = is_dir(RRBB_ROOT . '/Uploads/marketing/weekly-pizzas')
            ? array_diff(scandir(RRBB_ROOT . '/Uploads/marketing/weekly-pizzas') ?: [], ['.', '..'])
            : [];
        if (empty($wkItems)) {
            $removeTree(RRBB_ROOT . '/Uploads/marketing');
        }
    }
    if (!$uploadsPreExisted && is_dir(RRBB_ROOT . '/Uploads')) {
        $uItems = array_diff(scandir(RRBB_ROOT . '/Uploads') ?: [], ['.', '..', '.htaccess']);
        if (empty($uItems)) {
            $removeTree(RRBB_ROOT . '/Uploads');
        }
    }
}
