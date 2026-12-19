<?php
/**
 * Loaded before every request by "scripts/smoke-test.sh --coverage": records the lines that ran.
 * Needs pcov; each request leaves one file in /coverage.
 */
\pcov\start();
register_shutdown_function(function () {
    file_put_contents('/coverage/' . bin2hex(random_bytes(16)) . '.json', json_encode(\pcov\collect()));
});
