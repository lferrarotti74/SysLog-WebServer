<?php
/**
 * SessionManager Class
 * 
 * Provides enhanced session security features including:
 * - Session timeout
 * - IP binding
 * - CSRF protection
 * - Session regeneration
 */
class SessionManager {
    private static $instance = null;
    private $config;
    private $sessionName = 'syslog_session';
    
    // Default session configuration
    private $defaultConfig = [
        'session_timeout' => 3600,         // 1 hour in seconds
        'session_regenerate_interval' => 300, // 5 minutes in seconds
        'enforce_ip_binding' => true,     // Bind session to IP address
        'enforce_user_agent_binding' => true, // Bind session to user agent
        'csrf_token_name' => 'csrf_token', // Name of the CSRF token in session
        'session_cookie_secure' => false,  // Set to true in production with HTTPS
        'session_cookie_httponly' => true, // Prevent JavaScript access to session cookie
        'session_cookie_samesite' => 'Lax' // Cookie SameSite policy (Lax, Strict, None)
    ];
    
    /**
     * Private constructor to prevent direct instantiation
     */
    private function __construct($config = []) {
        // Merge provided config with defaults
        $this->config = array_merge($this->defaultConfig, $config);
        
        // Configure session cookie parameters
        $this->configureSessionCookie();
        
        // Start session if not already started
        $this->startSession();
        
        // Initialize session security features
        $this->initializeSession();
    }
    
    /**
     * Get singleton instance
     */
    public static function getInstance($config = []) {
        if (self::$instance === null) {
            self::$instance = new self($config);
        }
        return self::$instance;
    }
    
    /**
     * Static method to start the session
     * 
     * @param array $config Configuration options
     * @return SessionManager Instance of SessionManager
     */
    public static function start($config = []) {
        return self::getInstance($config);
    }
    
    /**
     * Configure session cookie parameters
     */
    private function configureSessionCookie() {
        $params = session_get_cookie_params();
        
        session_set_cookie_params([
            'lifetime' => $params['lifetime'],
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $this->config['session_cookie_secure'],
            'httponly' => $this->config['session_cookie_httponly'],
            'samesite' => $this->config['session_cookie_samesite']
        ]);
    }
    
    /**
     * Start the session if not already started
     */
    private function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    /**
     * Initialize session security features
     */
    private function initializeSession() {
        // Initialize session timestamp if not set
        if (!isset($_SESSION['_session_started_at'])) {
            $_SESSION['_session_started_at'] = time();
            $_SESSION['_session_last_activity'] = time();
            $_SESSION['_session_ip'] = $_SERVER['REMOTE_ADDR'] ?? '';
            $_SESSION['_session_user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        }
        
        // Generate CSRF token if not exists
        if (!isset($_SESSION[$this->config['csrf_token_name']])) {
            $this->regenerateCSRFToken();
        }
        
        // Check session validity
        $this->validateSession();
        
        // Update last activity time
        $_SESSION['_session_last_activity'] = time();
        
        // Periodically regenerate session ID to prevent fixation attacks
        $this->regenerateSessionIfNeeded();
    }
    
    /**
     * Validate the current session
     */
    private function validateSession() {
        // Check session timeout
        if ($this->isSessionTimedOut()) {
            $this->destroySession();
            return false;
        }
        
        // Check IP binding if enabled
        if ($this->config['enforce_ip_binding'] && $this->isIPChanged()) {
            $this->destroySession();
            return false;
        }
        
        // Check user agent binding if enabled
        if ($this->config['enforce_user_agent_binding'] && $this->isUserAgentChanged()) {
            $this->destroySession();
            return false;
        }
        
        return true;
    }
    
    /**
     * Check if session has timed out
     */
    private function isSessionTimedOut() {
        if (!isset($_SESSION['_session_last_activity'])) {
            return true;
        }
        
        $inactiveTime = time() - $_SESSION['_session_last_activity'];
        return $inactiveTime > $this->config['session_timeout'];
    }
    
    /**
     * Check if IP address has changed
     */
    private function isIPChanged() {
        if (!isset($_SESSION['_session_ip'])) {
            return true;
        }
        
        $currentIP = $_SERVER['REMOTE_ADDR'] ?? '';
        return $_SESSION['_session_ip'] !== $currentIP;
    }
    
    /**
     * Check if user agent has changed
     */
    private function isUserAgentChanged() {
        if (!isset($_SESSION['_session_user_agent'])) {
            return true;
        }
        
        $currentUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return $_SESSION['_session_user_agent'] !== $currentUserAgent;
    }
    
    /**
     * Regenerate session ID periodically to prevent session fixation
     */
    private function regenerateSessionIfNeeded() {
        if (!isset($_SESSION['_session_last_regenerated'])) {
            $_SESSION['_session_last_regenerated'] = time();
            return;
        }
        
        $timeSinceRegeneration = time() - $_SESSION['_session_last_regenerated'];
        if ($timeSinceRegeneration > $this->config['session_regenerate_interval']) {
            $this->regenerateSession();
        }
    }
    
    /**
     * Regenerate session ID and update timestamp
     */
    public function regenerateSession() {
        // Save old session data
        $oldSessionData = $_SESSION;
        
        // Regenerate session ID
        session_regenerate_id(true);
        
        // Restore session data
        $_SESSION = $oldSessionData;
        $_SESSION['_session_last_regenerated'] = time();
        
        // Log session regeneration if Logger exists
        if (class_exists('Logger')) {
            log_debug('Session ID regenerated', [
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
        }
    }
    
    /**
     * Destroy the current session
     */
    public function destroySession() {
        // Clear session data
        $_SESSION = [];
        
        // Delete the session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        
        // Destroy the session
        session_destroy();
    }
    
    /**
     * Generate a new CSRF token
     */
    public function regenerateCSRFToken() {
        $_SESSION[$this->config['csrf_token_name']] = bin2hex(random_bytes(32));
        return $_SESSION[$this->config['csrf_token_name']];
    }
    
    /**
     * Get the current CSRF token
     */
    public function getCSRFToken() {
        if (!isset($_SESSION[$this->config['csrf_token_name']])) {
            $this->regenerateCSRFToken();
        }
        return $_SESSION[$this->config['csrf_token_name']];
    }
    
    /**
     * Validate CSRF token
     */
    public function validateCSRFToken($token) {
        if (!isset($_SESSION[$this->config['csrf_token_name']]) || 
            $_SESSION[$this->config['csrf_token_name']] !== $token) {
            return false;
        }
        return true;
    }
    
    /**
     * Get session configuration
     */
    public function getConfig() {
        return $this->config;
    }
    
    /**
     * Update session configuration
     */
    public function updateConfig($config) {
        $this->config = array_merge($this->config, $config);
    }
}

/**
 * Helper function to get CSRF token
 */
function get_csrf_token() {
    return SessionManager::getInstance()->getCSRFToken();
}

/**
 * Helper function to validate CSRF token
 */
function validate_csrf_token($token) {
    return SessionManager::getInstance()->validateCSRFToken($token);
}