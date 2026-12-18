<?php
/**
 * UserModel Class
 * 
 * Handles all user-related database operations including authentication,
 * user management, password handling, and session management.
 */
class UserModel {
    /**
     * @var mysqli Database connection instance
     */
    private $db;
    
    /**
     * Constructor - initializes the UserModel with a database connection
     * 
     * @param Database $database Database connection object
     */
    public function __construct($database) {
        if ($database !== null) {
            $this->db = $database->getConnection();
        } else {
            $this->db = null;
            error_log('Database is null in UserModel constructor');
        }
    }
    
    /**
     * Get the database connection
     * 
     * @return Database|null The database connection
     */
    public function getDb() {
        return $this->db;
    }
    
    /**
     * Authenticate user with username/email and password
     * 
     * Verifies user credentials against the database and returns user data if valid.
     * Updates the last login timestamp on successful authentication.
     * 
     * @param string $login Username or email address
     * @param string $password Plain text password to verify
     * @return array|false User data array on success, false on failure
     */
    public function authenticate($login, $password) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot authenticate: Database connection not available');
            return false;
        }
        
        $query = "SELECT id, username, email, password_hash, full_name, role, is_active 
                  FROM users 
                  WHERE (username = ? OR email = ?) AND is_active = 1";
        
        $stmt = $this->db->prepare($query);
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('ss', $login, $login);
        $stmt->execute();
        
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Update last login
            $this->updateLastLogin($user['id']);
            
            // Remove password hash from returned data
            unset($user['password_hash']);
            return $user;
        }
        
        return false;
    }
    
    /**
     * Create a new user session
     * 
     * Creates a session record in the database with user information and expiration time.
     * 
     * @param int $userId The user ID to associate with the session
     * @param string $sessionId Unique session identifier
     * @param string|null $ipAddress User's IP address
     * @param string|null $userAgent User's browser/client information
     * @return bool True on success, false on failure
     */
    public function createSession($userId, $sessionId, $ipAddress = null, $userAgent = null) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot create session: Database connection not available');
            return false;
        }
        
        $expiresAt = date('Y-m-d H:i:s', time() + (24 * 60 * 60)); // 24 hours
        
        $stmt = $this->db->prepare("INSERT INTO user_sessions (id, user_id, ip_address, user_agent, expires_at) 
                                   VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('sisss', $sessionId, $userId, $ipAddress, $userAgent, $expiresAt);
        
        return $stmt->execute();
    }
    
    /**
     * Validate session and get user data
     * 
     * Checks if a session is valid and not expired, and returns the associated user data.
     * 
     * @param string $sessionId The session ID to validate
     * @return array|false User data if session is valid, false otherwise
     */
    public function validateSession($sessionId) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot validate session: Database connection not available');
            return false;
        }
        
        $stmt = $this->db->prepare("SELECT u.id, u.username, u.email, u.full_name, u.role, u.is_active
                                   FROM users u
                                   JOIN user_sessions s ON u.id = s.user_id
                                   WHERE s.id = ? AND s.expires_at > NOW() AND u.is_active = 1");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('s', $sessionId);
        $stmt->execute();
        
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }
    
    /**
     * Destroy a session
     * 
     * Removes a session from the database.
     * 
     * @param string $sessionId The session ID to destroy
     * @return bool True on success, false on failure
     */
    public function destroySession($sessionId) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot destroy session: Database connection not available');
            return false;
        }
        
        $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('s', $sessionId);
        return $stmt->execute();
    }
    
    /**
     * Clean up expired sessions
     * 
     * Removes all expired sessions from the database.
     * 
     * @return bool True on success, false on failure
     */
    public function cleanExpiredSessions() {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot clean expired sessions: Database connection not available');
            return false;
        }
        
        $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE expires_at < NOW()");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        return $stmt->execute();
    }
    
    /**
     * Update user's last login timestamp
     * 
     * Sets the last_login field to the current time for the specified user.
     * 
     * @param int $userId The ID of the user to update
     * @return bool True on success, false on failure
     */
    private function updateLastLogin($userId) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot update last login: Database connection not available');
            return false;
        }
        
        $stmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('i', $userId);
        return $stmt->execute();
    }
    
    /**
     * Get user by ID
     * 
     * Retrieves a user's information from the database by their ID.
     * 
     * @param int $userId The ID of the user to retrieve
     * @return array|false User data on success, false on failure
     */
    public function getUserById($userId) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot get user by ID: Database connection not available');
            return false;
        }
        
        $stmt = $this->db->prepare("SELECT id, username, email, full_name, role, is_active, created_at, last_login 
                                   FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }
    
    /**
     * Create a new user (for admin purposes)
     * 
     * Creates a new user record in the database with the provided information.
     * 
     * @param string $username Username for the new user
     * @param string $password Plain text password (will be hashed)
     * @param string|null $email Email address for the new user (optional)
     * @param string|null $fullName Optional full name of the user
     * @param string $role User role (default: 'viewer')
     * @return bool True on success, false on failure
     */
    public function createUser($username, $password, $email = null, $fullName = null, $role = 'viewer') {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot create user: Database connection not available');
            return false;
        }
        
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $this->db->prepare("INSERT INTO users (username, email, password_hash, full_name, role) 
                                   VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        // If email is empty, generate a unique email based on username to avoid duplicate entry errors
        if (empty($email)) {
            $email = $username . '@' . uniqid() . '.local';
        }
        
        $stmt->bind_param('sssss', $username, $email, $passwordHash, $fullName, $role);
        
        return $stmt->execute();
    }
    
    /**
     * Update user's password
     * 
     * Verifies the current password and updates to a new password if verification succeeds.
     * 
     * @param int $userId The ID of the user
     * @param string $currentPassword Current password for verification
     * @param string $newPassword New password to set
     * @return bool True on success, false on failure or incorrect current password
     */
    public function updatePassword($userId, $currentPassword, $newPassword) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot update password: Database connection not available');
            return false;
        }
        
        // First verify current password
        $stmt = $this->db->prepare("SELECT password_hash FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
            return false;
        }
        
        // Update to new password
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('si', $newHash, $userId);
        
        return $stmt->execute();
    }
    
    /**
     * Delete a user by ID
     * 
     * Removes a user from the database. Will not delete the admin user.
     * 
     * @param int $userId The ID of the user to delete
     * @return bool True on success, false on failure
     */
    public function deleteUser($userId) {
        // Check if database connection is available
        if ($this->db === null) {
            error_log('Cannot delete user: Database connection not available');
            return false;
        }
        
        // First check if this is the admin user (by username)
        $stmt = $this->db->prepare("SELECT username FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        // Don't allow deleting the admin user
        if (!$user || $user['username'] === 'admin') {
            return false;
        }
        
        // Delete the user
        $stmt = $this->db->prepare("DELETE FROM users WHERE id = ?");
        if (!$stmt) {
            error_log("MySQL prepare failed: " . $this->db->error);
            return false;
        }
        
        $stmt->bind_param('i', $userId);
        return $stmt->execute();
    }
}