#!/bin/bash

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

debug_helper_path="./web-frontend/web/debug_helper.php"

if [[ ! -f "$debug_helper_path" ]]; then
    echo -e "${YELLOW}🔧 Creating debug_helper.php for development...${NC}"
    
    cat > "$debug_helper_path" << 'EOF'
<?php
/**
 * Debug Helper
 *
 * This file is auto-prepended to all PHP files in development mode.
 * It provides debugging utilities and initializes debug-related functionality.
 */

// Prevent direct access
if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__FILE__));
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', '/var/log/php_errors.log');

// Define debug constants if not already defined
if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', true);
}

if (!defined('DB_DEBUG')) {
    define('DB_DEBUG', true);
}

// Initialize debug log array
$GLOBALS['debugLog'] = [];

/**
 * Debug function that can be called from anywhere in the application
 *
 * @param mixed $data The data to debug
 * @param string $title Optional title for the debug output
 * @return array The debug log entries
 */
if (!function_exists('debug_log')) {
    function debug_log($data, $title = null) {
        static $debugLog = [];
        // A large import logs every line: stop at 200 so the request cannot run out of memory
        if (count($debugLog) >= 200) {
            return $debugLog;
        }
        
        $debugEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $title,
            'data' => $data
        ];
        
        // Store in static array for later display
        $debugLog[] = $debugEntry;
        $GLOBALS['debugLog'][] = $debugEntry;
        
        // Log to error_log
        $logMessage = "[DEBUG] ";
        if ($title) {
            $logMessage .= "$title: ";
        }
        $logMessage .= print_r($data, true);
        error_log($logMessage);
        
        // Output to browser if in debug mode and not an AJAX request
        if (DEBUG_MODE && !isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            echo "<div class='debug-item' style='background:#f0f0f0;border:1px solid #ccc;padding:10px;margin:5px;'>";
            echo "<strong>DEBUG" . ($title ? ": $title" : "") . "</strong>";
            echo "<pre style='margin:5px 0 0 0;'>" . htmlspecialchars(print_r($data, true)) . "</pre>";
            echo "</div>";
        }
        
        return $debugLog;
    }
}

/**
 * Get all debug logs collected during this request
 *
 * @return array Array of debug log entries
 */
if (!function_exists('get_debug_logs')) {
    function get_debug_logs() {
        global $debugLog;
        return $debugLog ?? [];
    }
}

// Register shutdown function to display debug information
register_shutdown_function(function() {
    // Only proceed if in debug mode and not an AJAX request
    if (!defined('DEBUG_MODE') || !DEBUG_MODE || isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        return;
    }
    
    // Don't output debug info for asset files
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (preg_match('/\\.(css|js|jpg|jpeg|png|gif|ico|svg)$/i', $uri)) {
        return;
    }
});
EOF
    
    # Make the file readable only by owner
    chmod 600 "$debug_helper_path"
    
    echo -e "${GREEN}✅ Created debug_helper.php${NC}"
else
    echo -e "${GREEN}✅ debug_helper.php already exists${NC}"
fi