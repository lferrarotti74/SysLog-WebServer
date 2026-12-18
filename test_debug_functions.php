<?php
// Test script to verify that both files can be included without conflicts

echo "Loading debug_helper.php...\n";
require_once __DIR__ . '/web-frontend/web/debug_helper.php';
echo "debug_helper.php loaded successfully!\n\n";

echo "Loading functions.php...\n";
require_once __DIR__ . '/web-frontend/web/functions.php';
echo "functions.php loaded successfully!\n\n";

echo "Testing debug_log function...\n";
debug_log('Test message', 'Test Title');
echo "debug_log function called successfully!\n\n";

echo "Testing get_debug_logs function...\n";
$logs = get_debug_logs();
echo "get_debug_logs function called successfully!\n";
echo "Number of log entries: " . count($logs) . "\n";

echo "\nAll tests completed successfully!\n";