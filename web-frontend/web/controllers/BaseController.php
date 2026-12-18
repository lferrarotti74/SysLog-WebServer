<?php
require_once dirname(__DIR__) . '/models/Logger.php';
require_once dirname(__DIR__) . '/models/Database.php';
require_once dirname(__DIR__) . '/models/SessionManager.php';

/**
 * BaseController Class
 *
 * Base controller class that provides common functionality for all controllers
 * including database access, session management, CSRF protection, and logging.
 * All other controllers should extend this class.
 */
class BaseController {
    const DATA_SEPARATOR = " | Data: ";
    /**
     * @var Database Database connection instance
     */
    protected $database;

    /**
     * @var array Application configuration
     */
    protected $config;

    /**
     * @var SessionManager Session management instance
     */
    protected $sessionManager;

    /**
     * Constructor - initializes database connection, configuration, and session management
     */
    public function __construct() {
        $this->config = require dirname(__DIR__) . '/config.php';

        // Initialize SessionManager with security settings
        $this->sessionManager = SessionManager::getInstance($this->config['session'] ?? []);

        try {
            $this->database = Database::getInstance($this->config);
            if ($this->database === null) {
                error_log('Database instance is null in BaseController');
            }
        } catch (Exception $e) {
            // Log the error but continue
            error_log('Database connection error in BaseController: ' . $e->getMessage());
        }
    }

    /**
     * Validate CSRF token to prevent cross-site request forgery attacks
     *
     * @throws Exception If CSRF validation fails
     */
    protected function validateCSRF() {
        // Use SessionManager for CSRF validation
        if (!isset($_POST['csrf_token']) ||
            !SessionManager::getInstance()->validateCSRFToken($_POST['csrf_token'])) {
            http_response_code(403);
            die('CSRF token validation failed');
        }

        // Regenerate CSRF token after successful validation for enhanced security
        SessionManager::getInstance()->regenerateCSRFToken();
    }

    /**
     * Get CSRF token for forms
     *
     * @return string The CSRF token
     */
    protected function getCSRFToken() {
        return SessionManager::getInstance()->getCSRFToken();
    }

    /**
     * Generate CSRF input field for forms
     *
     * @return string HTML input field with CSRF token
     */
    protected function generateCSRFInput() {
        $token = $this->getCSRFToken();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
    }

    /**
     * Log a debug message with optional context data
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function debug($message, $data = null) {
        // Use the new Logger if available
        if (class_exists('Logger')) {
            log_debug($message, $data !== null ? ['data' => $data] : []);
            return;
        }

        // Legacy fallback if Logger is not available
        $timestamp = date('Y-m-d H:i:s');
        $debugInfo = "[$timestamp] DEBUG: $message";

        if ($data !== null) {
            $debugInfo .= self::DATA_SEPARATOR . print_r($data, true);
        }

        // One entry per line: request data must not be able to forge entries
        error_log(preg_replace('/[[:cntrl:]]+/', ' ', $debugInfo));

        // Use debug_log function if available
        if (function_exists('debug_log') && defined('DEBUG_MODE') && DEBUG_MODE) {
            debug_log($data, $message);
        }
        // Fallback to direct output if debug_log not available
        elseif (defined('DEBUG_MODE') && DEBUG_MODE) {
            // Store in session for debug panel display
            if (!isset($_SESSION['debug_logs'])) {
                $_SESSION['debug_logs'] = [];
            }
            $_SESSION['debug_logs'][] = [
                'timestamp' => $timestamp,
                'message' => $message,
                'data' => $data
            ];

            // Only output directly if not in an AJAX request
            if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] !== 'XMLHttpRequest') {
                echo "<div style='background:#f0f0f0;border:1px solid #ccc;padding:10px;margin:5px;'>";
                echo "<strong>DEBUG:</strong> " . htmlspecialchars($message);
                if ($data) {
                    echo "<pre>" . htmlspecialchars(print_r($data, true)) . "</pre>";
                }
                echo "</div>";
            }
        }
    }

    /**
     * Log an info message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function info($message, $data = null) {
        if (class_exists('Logger')) {
            log_info($message, $data !== null ? ['data' => $data] : []);
        } else {
            error_log("[INFO] $message" . ($data !== null ? self::DATA_SEPARATOR . print_r($data, true) : ''));
        }
    }

    /**
     * Log a warning message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function warning($message, $data = null) {
        if (class_exists('Logger')) {
            log_warning($message, $data !== null ? ['data' => $data] : []);
        } else {
            error_log("[WARNING] $message" . ($data !== null ? self::DATA_SEPARATOR . print_r($data, true) : ''));
        }
    }

    /**
     * Log an error message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function error($message, $data = null) {
        if (class_exists('Logger')) {
            log_error($message, $data !== null ? ['data' => $data] : []);
        } else {
            error_log("[ERROR] $message" . ($data !== null ? self::DATA_SEPARATOR . print_r($data, true) : ''));
        }
    }
}
