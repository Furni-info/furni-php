<?php

declare(strict_types=1);

/*
 * The erasure job: php bin/erasures-sync.php
 *
 * Run it daily from cron (the terms say "promptly, and at the latest within 7 days": weekly is the bare minimum):
 *
 *     17 3 * * *  cd /path/to/reference-fansite-v2 && php bin/erasures-sync.php >> var/log/erasures-cron.log 2>&1
 *
 * It asks Furni.info which Habbos have been erased since the saved position, and for each one records
 * them as erased and deletes what this site kept about them (see src/Erasure). It prints counts, never an id.
 * Exit codes: 0 done, 1 interrupted (run it again: it resumes), 2 a gap was found and handled.
 */

use FurniClubV2\Erasure\ErasureSync;

require __DIR__.'/../vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// [how-this-page-works]
$run = (new ErasureSync(erasure_store(), erasure_purge()))->run(furni_client());
// [/how-this-page-works]

printf("%s erasures-sync: %s, %d notice(s) handled, %d cached answer(s) and %d log line(s) removed%s\n", gmdate('Y-m-d\\TH:i:s\\Z'), $run['status'], $run['processed'], $run['purged']['cache'], $run['purged']['log'], $run['error'] !== null ? ', stopped by: '.$run['error'] : '');
exit(match ($run['status']) {
    'ok' => 0,
    'interrupted' => 1,
    'gap' => 2,
});
