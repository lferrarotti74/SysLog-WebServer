<?php

require_once 'BaseController.php';
require_once dirname(__DIR__) . '/models/Auth.php';

/**
 * Controller for password change functionality
 */
class PasswordController extends BaseController {
    const FORM_VIEW = '/views/auth/change_password.php';
    private $auth;
    private $dbAvailable = true;

    public function __construct() {
        parent::__construct();

        // Check if database is available
        if ($this->database === null) {
            $this->dbAvailable = false;
            error_log('Database not available in PasswordController');
        }

        try {
            $this->auth = new Auth();
        } catch (Exception $e) {
            error_log('Error initializing Auth in PasswordController: ' . $e->getMessage());
            $this->dbAvailable = false;
        }
    }

    public function showChangePasswordForm() {
        // Check for database error
        if (!$this->dbAvailable) {
            $error = 'Database connection error. Please try again later or contact the administrator.';
            $success = '';

            // Generate CSRF token if not exists
            if (!isset($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }

            // Include the view
            require_once dirname(__DIR__) . self::FORM_VIEW;
            return;
        }

        // Ensure user is logged in
        $this->auth->requireLogin();

        // Initialize variables for the view
        $error = '';
        $success = '';

        // Generate CSRF token if not exists
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        // Include the view
        require_once dirname(__DIR__) . self::FORM_VIEW;
    }

    public function changePassword() {
        // Check for database error
        if (!$this->dbAvailable) {
            $error = 'Database connection error. Please try again later or contact the administrator.';
            $success = '';

            // Generate CSRF token if not exists
            if (!isset($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }

            // Include the view
            require_once dirname(__DIR__) . self::FORM_VIEW;
            return;
        }

        // Ensure user is logged in
        $this->auth->requireLogin();

        // Initialize variables for the view
        $error = '';
        $success = '';

        // Generate CSRF token if not exists
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        try {
            // Validate CSRF token
            $this->validateCSRF();

            // Process form submission
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $error = $this->passwordProblem($currentPassword, $newPassword, $_POST['confirm_password'] ?? '');

            // Attempt to change password
            if ($error === '') {
                if ($this->auth->changePassword($currentPassword, $newPassword)) {
                    unset($_SESSION['must_change_password']);
                    $success = 'Password successfully updated';
                } else {
                    $error = 'Current password is incorrect';
                }
            }
        } catch (Exception $e) {
            $error = 'An error occurred: ' . $e->getMessage();
            error_log('Error in processChangePassword: ' . $e->getMessage());
        }

        // Include the view
        require_once dirname(__DIR__) . self::FORM_VIEW;
    }

    /**
     * What is wrong with the submitted passwords, or an empty string
     */
    private function passwordProblem($current, $new, $confirm): string {
        $isDefault = $new === Auth::DEFAULT_PASSWORD && !Auth::defaultPasswordAllowed();

        return match (true) {
            empty($current) || empty($new) || empty($confirm) => 'All fields are required',
            $new !== $confirm => 'New passwords do not match',
            strlen($new) < 8 => 'New password must be at least 8 characters long',
            $isDefault || $new === $current => 'Choose a new password, different from the current and the default one',
            default => '',
        };
    }
}
