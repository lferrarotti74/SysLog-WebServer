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
        log_debug($message, $data !== null ? ['data' => $data] : []);
    }

    /**
     * Log an info message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function info($message, $data = null) {
        log_info($message, $data !== null ? ['data' => $data] : []);
    }

    /**
     * Log a warning message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function warning($message, $data = null) {
        log_warning($message, $data !== null ? ['data' => $data] : []);
    }

    /**
     * Log an error message
     *
     * @param string $message The message to log
     * @param mixed $data Optional data to include in the log
     */
    protected function error($message, $data = null) {
        log_error($message, $data !== null ? ['data' => $data] : []);
    }
}
