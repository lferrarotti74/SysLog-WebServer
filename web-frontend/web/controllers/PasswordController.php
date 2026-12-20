<?php

require_once 'BaseController.php';
require_once dirname(__DIR__) . '/models/Auth.php';

/**
 * Controller for password change functionality
 */
class PasswordController extends BaseController {
    const FORM_VIEW = '/views/auth/change_password.php';
    private $auth;

    public function __construct() {
        parent::__construct();

        $this->auth = new Auth();
    }

    public function showChangePasswordForm() {
        // Ensure user is logged in
        $this->auth->requireLogin();

        // Initialize variables for the view
        $error = '';
        $success = '';

        // Include the view
        require_once dirname(__DIR__) . self::FORM_VIEW;
    }

    public function changePassword() {
        // Ensure user is logged in
        $this->auth->requireLogin();

        // Initialize variables for the view
        $error = '';
        $success = '';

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
