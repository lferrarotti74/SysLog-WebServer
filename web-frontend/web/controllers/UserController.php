<?php

require_once 'BaseController.php';
require_once dirname(__DIR__) . '/models/Auth.php';
require_once dirname(__DIR__) . '/models/UserModel.php';
require_once dirname(__DIR__) . '/models/Database.php';

/**
 * UserController Class
 * 
 * Handles user management operations including listing, creating, and updating users.
 */
class UserController extends BaseController {
    private $auth;
    private $userModel;
    
    public function __construct() {
        parent::__construct();
        $this->auth = new Auth();
        
        // Require admin role for all user management operations
        $this->auth->requireRole(['admin']);
        
        // Initialize UserModel
        $config = require dirname(__DIR__) . '/config.php';
        $database = Database::getInstance($config);
        $this->userModel = new UserModel($database);
    }
    
    /**
     * Display user management interface
     * 
     * @return array Data for the view
     */
    public function index() {
        // Get all users
        $users = $this->getAllUsers();
        
        return [
            'users' => $users,
            'message' => $_SESSION['user_message'] ?? '',
            'error' => $_SESSION['user_error'] ?? ''
        ];
    }
    
    /**
     * Get all users from the database
     * 
     * @return array List of users
     */
    private function getAllUsers() {
        // This would be implemented in UserModel, but for now we'll use a direct query
        $db = $this->userModel->getDb();
        if (!$db) {
            return [];
        }
        
        $result = $db->query("SELECT id, username, email, full_name, role, is_active, created_at, last_login FROM users ORDER BY username");
        if (!$result) {
            return [];
        }
        
        $users = [];
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
        
        return $users;
    }
    
    /**
     * Process user creation form
     */
    public function createUser() {
        // Check if form was submitted
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Validate CSRF token
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $_SESSION['user_error'] = 'Invalid security token. Please try again.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Get form data
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $role = $_POST['role'] ?? 'viewer';
        
        // Validate form data
        if (empty($username) || empty($password)) {
            $_SESSION['user_error'] = 'Username and password are required.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Validate email format if provided
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['user_error'] = 'Invalid email format.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Check password confirmation
        if ($password !== $confirmPassword) {
            $_SESSION['user_error'] = 'Passwords do not match.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Validate role
        if ($role !== 'admin' && $role !== 'viewer') {
            $role = 'viewer'; // Default to viewer if invalid role
        }
        
        // Create user
        $result = $this->userModel->createUser($username, $password, $email, $fullName, $role);
        
        if ($result) {
            $_SESSION['user_message'] = "User '$username' created successfully.";
        } else {
            $_SESSION['user_error'] = 'Failed to create user. The username or email may already be in use.';
        }
        
        $this->auth->redirect('/?action=manage_users');
    }
    
    /**
     * Process user deletion
     */
    public function deleteUser() {
        // Check if form was submitted
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Validate CSRF token
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $_SESSION['user_error'] = 'Invalid security token. Please try again.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Get user ID
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId <= 0) {
            $_SESSION['user_error'] = 'Invalid user ID.';
            $this->auth->redirect('/?action=manage_users');
            return;
        }
        
        // Delete user
        $result = $this->userModel->deleteUser($userId);
        
        if ($result) {
            $_SESSION['user_message'] = 'User deleted successfully.';
        } else {
            $_SESSION['user_error'] = 'Failed to delete user. The user may not exist or cannot be deleted.';
        }
        
        $this->auth->redirect('/?action=manage_users');
    }
}