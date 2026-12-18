<?php

require_once 'Logger.php';
require_once 'UserModel.php';
require_once 'Database.php';

/**
 * Auth Class
 * 
 * Handles user authentication, session management, and access control.
 * This class provides methods for login, logout, session validation,
 * and role-based access control.
 */
class Auth {
    /** Password of the admin account created by mysql-schema.sql */
    const DEFAULT_PASSWORD = 'admin123';

    /** Development only: docker-compose.dev.yml allows keeping the default password */
    public static function defaultPasswordAllowed() {
        return getenv('ALLOW_DEFAULT_PASSWORD') === '1';
    }

    /**
     * @var UserModel User model for database operations
     */
    private $userModel;

    /**
     * Redirect to a different location
     * 
     * Handles redirection with proper header handling and fallback to JavaScript
     * 
     * @param string $location URL to redirect to
     * @return void
     */
    public function redirect($location) {
        // Clear any output buffers before sending headers
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Check if headers have already been sent
        if (!headers_sent()) {
            header("Location: $location");
            exit;
        } else {
            // If headers already sent, use JavaScript redirect as fallback
            echo "<script>window.location.href='$location';</script>";
            exit;
        }
    }
    
    /**
     * @var string Session name used for storing the session ID
     */
    private $sessionName = 'syslog_session';
    
    /**
     * Constructor - initializes the Auth class
     * 
     * Sets up the session manager and database connection.
     * Creates a UserModel instance for authentication operations.
     */
    public function __construct() {
        // Initialize SessionManager if not already initialized
        $config = require dirname(__DIR__) . '/config.php';
        $sessionManager = SessionManager::getInstance($config['session'] ?? []);
        
        try {
            $database = Database::getInstance($config);
            
            if ($database === null) {
                error_log('Database instance is null in Auth constructor');
                return; // Continue without database functionality
            }
            
            $this->userModel = new UserModel($database);
        } catch (Exception $e) {
            error_log('Error initializing Auth: ' . $e->getMessage());
            // Continue without database functionality
        }
        
        // Clean expired sessions periodically
        if (isset($this->userModel) && rand(1, 100) === 1) {
            $this->userModel->cleanExpiredSessions();
        }
    }
    
    /**
     * Require user to be logged in
     * 
     * Redirects to login page if user is not logged in
     * 
     * @return bool True if user is logged in
     */
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: /login.php');
            exit;
        }
        return true;
    }
    
    /**
     * Alias for requireLogin for better API consistency
     * 
     * @return bool True if user is logged in
     */
    public function requireAuth() {
        return $this->requireLogin();
    }
    
    /**
     * Check if user is logged in
     * 
     * Validates the current session against the database
     * 
     * @return bool True if user is logged in with valid session
     */
    public function isLoggedIn() {
        if (!isset($_SESSION[$this->sessionName])) {
            error_log("DEBUG: Session ID not set in SESSION.");
            return false;
        }
        
        // Check if userModel is available
        if (!isset($this->userModel)) {
            error_log("DEBUG: UserModel not available, cannot validate session.");
            return false;
        }
        
        $user = $this->userModel->validateSession($_SESSION[$this->sessionName]);
        
        if ($user) {
            $_SESSION['user_data'] = $user;
            error_log("DEBUG: User session validated successfully for user: " . ($user['username'] ?? 'N/A'));
            return true;
        } else {
            // Invalid session, clean up
            error_log("DEBUG: Invalid session or session expired. Cleaning up session data.");
            unset($_SESSION[$this->sessionName]);
            unset($_SESSION['user_data']);
            return false;
        }
    }
    
    /**
     * Get current logged-in user data
     * 
     * @return array|null User data array or null if not logged in
     */
    public function getCurrentUser() {
        if ($this->isLoggedIn()) {
            return $_SESSION['user_data'];
        }
        return null;
    }
    
    /**
     * Authenticate user and create session
     * 
     * @param string $username Username or email
     * @param string $password User password
     * @return bool True on successful login, false otherwise
     */
    public function login($username, $password) {
        // Check if userModel is available
        if (!isset($this->userModel)) {
            error_log("DEBUG: UserModel not available, cannot login.");
            return false;
        }
        
        $user = $this->userModel->authenticate($username, $password);
        if ($user) {
            $sessionId = bin2hex(random_bytes(32));
            if ($this->userModel->createSession(
                $user['id'],
                $sessionId,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null
            )) {
                $_SESSION[$this->sessionName] = $sessionId;
                $_SESSION['user_data'] = $user;
                // Signing in with the published default password forces a change
                $_SESSION['must_change_password'] = ($password === self::DEFAULT_PASSWORD && !self::defaultPasswordAllowed());
                return true;
            }
        }
        return false;
    }
    
    /**
     * Log out current user
     * 
     * Destroys the session in the database and unsets session variables
     * 
     * @return bool True on successful logout
     */
    public function logout() {
        if (isset($_SESSION[$this->sessionName])) {
            // Check if userModel is available before trying to destroy session
            if (isset($this->userModel)) {
                $this->userModel->destroySession($_SESSION[$this->sessionName]);
            }
            unset($_SESSION[$this->sessionName]);
            unset($_SESSION['user_data']);
        }
        
        session_destroy();
        return true;
    }
    
    /**
     * Check if current user has specific role
     * 
     * @param string $role Role to check
     * @return bool True if user has the specified role
     */
    public function hasRole($role) {
        $user = $this->getCurrentUser();
        return $user && $user['role'] === $role;
    }
    
    /**
     * Checks if the current user has the specified role and redirects to login if not
     * 
     * @param string|array $requiredRole The role(s) required to access the resource
     * @return bool True if the user has the required role, false otherwise
     */
    public function requireRole($requiredRole) {
        // First ensure the user is authenticated
        $this->requireAuth();
        
        // Get the current user's role
        $userData = $this->getCurrentUser();
        $userRole = $userData['role'] ?? '';
        
        // Convert single role to array for consistent handling
        $requiredRoles = is_array($requiredRole) ? $requiredRole : [$requiredRole];
        
        // Admin role has access to everything
        if ($userRole === 'admin') {
            return true;
        }
        
        // Check if the user has any of the required roles
        if (!in_array($userRole, $requiredRoles)) {
            // Log the unauthorized access attempt
            log_warning('Unauthorized role access attempt', [
                'required_role' => implode(' or ', $requiredRoles),
                'user_role' => $userRole,
                'username' => $userData['username'] ?? 'unknown'
            ]);
            
            // Set error message
            $_SESSION['auth_error'] = "You don't have permission to access this resource.";
            
            // Redirect to home page
            $this->redirect('/');
            return false;
        }
        
        return true;
    }
    
    /**
     * Get user-friendly display name
     * 
     * Returns the user's full name if available, otherwise username
     * 
     * @return string User display name or 'Guest' if not logged in
     */
    public function getDisplayName() {
        $user = $this->getCurrentUser();
        if ($user) {
            return $user['full_name'] ?: $user['username'];
        }
        return 'Guest';
    }
    
    /**
     * Change user password
     * 
     * Verifies current password and updates to new password if valid
     * 
     * @param string $currentPassword Current password for verification
     * @param string $newPassword New password to set
     * @return bool True on successful password change
     */
    public function changePassword($currentPassword, $newPassword) {
        if (!$this->isLoggedIn()) {
            return false;
        }
        
        // Check if userModel is available
        if (!isset($this->userModel)) {
            error_log("DEBUG: UserModel not available, cannot change password.");
            return false;
        }
        
        $user = $this->getCurrentUser();
        return $this->userModel->updatePassword($user['id'], $currentPassword, $newPassword);
    }
}