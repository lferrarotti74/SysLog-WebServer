<?php
/**
 * Database Configuration
 *
 * This file should be excluded from version control and
 * have restricted file permissions (chmod 600)
 */

// Log every error, but never show it in the page (debug_helper.php does, in development)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', '/var/log/php_errors.log');

// Include debug helper if it exists
if (file_exists(__DIR__ . '/debug_helper.php')) {
    require_once __DIR__ . '/debug_helper.php';
} else {
    // Define debug constants if debug_helper.php is not available
    if (!defined('DEBUG_MODE')) {
        define('DEBUG_MODE', false);
    }
    if (!defined('DB_DEBUG')) {
        define('DB_DEBUG', false);
    }
}

// Debug configuration - use defined() to prevent redefinition
if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', true); // Set to false in production
}
if (!defined('LOG_LEVEL')) {
    define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR, CRITICAL
}
if (!defined('DB_DEBUG')) {
    define('DB_DEBUG', true); // Set to false in production
}

// Logging configuration
$loggingConfig = [
    'log_file' => '/var/log/syslog_viewer.log',
    'min_level' => defined('LOG_LEVEL') ? Logger::getLevelFromName(LOG_LEVEL) : Logger::INFO,
    'max_file_size' => 10 * 1024 * 1024, // 10MB
    'max_files' => 5,
    'log_to_error_log' => true,
    'log_to_console' => defined('DEBUG_MODE') && DEBUG_MODE
];

// Database configuration
$config = [
    'database' => [
        'host' => $_ENV['DB_HOST'] ?? 'mysql',
        'user' => $_ENV['DB_USER'] ?? 'sysloguser',
        'password' => $_ENV['DB_PASSWORD'] ?? 'syslogpassword',
        'database' => $_ENV['DB_NAME'] ?? 'syslog'
    ],

    // Session security configuration
    'session' => [
        'session_timeout' => 3600,         // 1 hour in seconds
        'session_regenerate_interval' => 300, // 5 minutes in seconds
        'enforce_ip_binding' => true,     // Bind session to IP address
        'enforce_user_agent_binding' => true, // Bind session to user agent
        'csrf_token_name' => 'csrf_token', // Name of the CSRF token in session
        'session_cookie_secure' => false,  // Set to true in production with HTTPS
        'session_cookie_httponly' => true, // Prevent JavaScript access to session cookie
        'session_cookie_samesite' => 'Lax' // Cookie SameSite policy (Lax, Strict, None)
    ],

    // Optional: Other configuration settings
    'upload' => [
        'max_size' => 50 * 1024 * 1024, // 50MB (keep in step with the PHP limits in the Dockerfiles)
        'allowed_extensions' => ['txt', 'log'],
        'rate_limit_seconds' => 60
    ],

    'pagination' => [
        'default_per_page' => 50,
        'options' => [25, 50, 75, 100]
    ]
];

return $config;
