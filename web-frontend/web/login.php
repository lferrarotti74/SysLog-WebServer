<?php
require_once 'controllers/AuthController.php';
require_once 'models/SessionManager.php';

// Initialize SessionManager
$config = require 'config.php';
$sessionManager = SessionManager::getInstance($config['session'] ?? []);

$authController = new AuthController();
$error = '';

// If already logged in, redirect to main page
if ($authController->getCurrentUser()) {
    header('Location: index.php');
    exit();
}

// Handle login form submission
if ($_POST) {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || 
        !$sessionManager->validateCSRFToken($_POST['csrf_token'])) {
        $error = 'Security validation failed. Please try again.';
    }
    // Validate login credentials
    else if ($login && $password) {
        if ($authController->login($login, $password)) {
            header('Location: index.php');
            exit();
        } else {
            $error = 'Invalid username/email or password.';
        }
    } else {
        $error = 'Please enter both username/email and password.';
    }
    
    // Regenerate CSRF token after form submission
    $sessionManager->regenerateCSRFToken();
}

// Include the view
require_once 'views/auth/login.php';