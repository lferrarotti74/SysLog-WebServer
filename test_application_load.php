<?php
// Test script to verify that the application's loading process works without conflicts

echo "Loading Logger.php...\n";
require_once __DIR__ . '/web-frontend/web/models/Logger.php';
echo "Logger.php loaded successfully!\n\n";

echo "Loading config.php...\n";
require_once __DIR__ . '/web-frontend/web/config.php';
echo "config.php loaded successfully!\n\n";

echo "Loading functions.php...\n";
require_once __DIR__ . '/web-frontend/web/functions.php';
echo "functions.php loaded successfully!\n\n";

echo "Testing debug_log function...\n";
debug_log('Test application message', 'Application Test');
echo "debug_log function called successfully!\n\n";

echo "Testing get_debug_logs function...\n";
$logs = get_debug_logs();
echo "get_debug_logs function called successfully!\n";
echo "Number of log entries: " . count($logs) . "\n";

echo "\nApplication loading test completed successfully!\n";