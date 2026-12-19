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
    const USERS_URL = '/?action=manage_users';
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
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->processNewUser();
        }
        $this->auth->redirect(self::USERS_URL);
    }

    /**
     * Create the submitted user, leaving the outcome in the session
     */
    private function processNewUser(): void {
        // Get form data
        $form = [
            'username' => trim($_POST['username'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'confirm' => $_POST['confirm_password'] ?? '',
        ];

        $problem = $this->newUserProblem($form);
        if ($problem !== '') {
            $_SESSION['user_error'] = $problem;
            return;
        }

        // Default to viewer if invalid role
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'viewer';
        $fullName = trim($_POST['full_name'] ?? '');

        if ($this->userModel->createUser($form['username'], $form['password'], $form['email'], $fullName, $role)) {
            $_SESSION['user_message'] = "User '{$form['username']}' created successfully.";
        } else {
            $_SESSION['user_error'] = 'Failed to create user. The username or email may already be in use.';
        }
    }

    /**
     * What is wrong with the form, or an empty string
     */
    private function newUserProblem(array $form): string {
        // The security token first: nothing else matters without it
        $validToken = isset($_POST['csrf_token']) && $_POST['csrf_token'] === $_SESSION['csrf_token'];
        // The email is optional
        $badEmail = !empty($form['email']) && !filter_var($form['email'], FILTER_VALIDATE_EMAIL);

        return match (true) {
            !$validToken => 'Invalid security token. Please try again.',
            empty($form['username']) || empty($form['password']) => 'Username and password are required.',
            $badEmail => 'Invalid email format.',
            $form['password'] !== $form['confirm'] => 'Passwords do not match.',
            default => '',
        };
    }

    /**
     * Process user deletion
     */
    public function deleteUser() {
        // Check if form was submitted
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->auth->redirect(self::USERS_URL);
            return;
        }

        // Validate CSRF token
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $_SESSION['user_error'] = 'Invalid security token. Please try again.';
            $this->auth->redirect(self::USERS_URL);
            return;
        }

        // Get user ID
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId <= 0) {
            $_SESSION['user_error'] = 'Invalid user ID.';
            $this->auth->redirect(self::USERS_URL);
            return;
        }

        // Delete user
        $result = $this->userModel->deleteUser($userId);

        if ($result) {
            $_SESSION['user_message'] = 'User deleted successfully.';
        } else {
            $_SESSION['user_error'] = 'Failed to delete user. The user may not exist or cannot be deleted.';
        }

        $this->auth->redirect(self::USERS_URL);
    }
}
