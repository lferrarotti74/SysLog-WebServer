<?php
/**
 * Loads the code under test without a database, a web server or log files in /var/log.
 */
// DEBUG_MODE and DB_DEBUG stay undefined, which means off: DebugModeTest turns them on
$web = dirname(__DIR__) . '/web';
ini_set('error_log', sys_get_temp_dir() . '/syslog-tests-error.log');
date_default_timezone_set('UTC');

require_once "$web/models/Logger.php";
Logger::getInstance([
    'log_file' => sys_get_temp_dir() . '/syslog-tests.log',
    'log_to_error_log' => false,
    'log_to_console' => false,
]);

require_once "$web/functions.php";
require_once "$web/models/Database.php";
require_once "$web/models/SessionManager.php";
require_once "$web/models/Auth.php";
require_once "$web/models/LogModel.php";
require_once "$web/controllers/LogController.php";
require_once "$web/controllers/PasswordController.php";
require_once "$web/controllers/UserController.php";
require_once __DIR__ . '/FakeDatabase.php';
