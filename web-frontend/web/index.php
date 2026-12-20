<?php
// Start output buffering
ob_start();
define('APP_BASE_PATH', dirname(realpath(__FILE__)));
$layout = 'views/layouts/main.php';
$userControllerFile = 'controllers/UserController.php';

// Initialize logger
require_once 'models/Logger.php';
$logger = Logger::getInstance();

// Load configuration
$config = require_once 'config.php';

// Initialize database
require_once 'models/Database.php';
$database = Database::getInstance($config);

// Initialize session
require_once 'models/SessionManager.php';
SessionManager::start($config['session'] ?? []);

require_once 'controllers/AuthController.php';
require_once 'controllers/LogController.php';
require_once 'functions.php';

// Initialize controllers
$authController = new AuthController();
$logController = new LogController();

// Check authentication
$authController->requireAuth();
$currentUser = $authController->getCurrentUser();

// Nothing else is available until the default password has been replaced
if (!empty($_SESSION['must_change_password']) && ($_GET['action'] ?? '') !== 'change_password') {
    header('Location: /?action=change_password');
    exit;
}

// Check if this is the default route (no specific action)
if (!isset($_GET['action'])) {
    // For the main page, we need to check if user has either admin or viewer role
    // Use the improved requireRole method that accepts an array of roles
    $authController->requireRole(['admin', 'viewer']);

    // If we get here, the user has the required role
}

// Handle password change action
if (isset($_GET['action']) && $_GET['action'] === 'change_password') {
    require_once 'controllers/PasswordController.php';
    $passwordController = new PasswordController();

    // Check if form was submitted
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $passwordController->changePassword();
    } else {
        $passwordController->showChangePasswordForm();
    }

    // The view is already included in the controller methods
    // No need to include it again here
    ob_end_flush();
    exit;
}

// Handle user management actions
if (isset($_GET['action']) && $_GET['action'] === 'manage_users') {
    // Check if user has admin role
    $authController->requireRole(['admin']);

    require_once $userControllerFile;
    $userController = new UserController();

    // Get user data
    $data = $userController->index();

    // Extract users from data for the view
    $users = $data['users'];

    // Clear session messages after retrieving them
    if (isset($_SESSION['user_message'])) {
        $message = $_SESSION['user_message'];
        unset($_SESSION['user_message']);
    } else {
        $message = '';
    }

    if (isset($_SESSION['user_error'])) {
        $error = $_SESSION['user_error'];
        unset($_SESSION['user_error']);
    } else {
        $error = '';
    }

    $content = 'views/users/manage.php';
    require_once $layout;
    ob_end_flush();
    exit;
}

// Handle user creation
if (isset($_GET['action']) && $_GET['action'] === 'create_user') {
    // Check if user has admin role
    $authController->requireRole(['admin']);

    require_once $userControllerFile;
    $userController = new UserController();

    // The controller redirects back to the user management page; nothing may run after it
    exit($userController->createUser());
}

// Handle user deletion
if (isset($_GET['action']) && $_GET['action'] === 'delete_user') {
    // Check if user has admin role
    $authController->requireRole(['admin']);

    require_once $userControllerFile;
    $userController = new UserController();

    // The controller redirects back to the user management page; nothing may run after it
    exit($userController->deleteUser());
}

// Syslog TLS certificate page and downloads (public certificates only)
if (isset($_GET['action']) && in_array($_GET['action'], ['tls', 'tls_download'], true)) {
    $authController->requireRole(['admin']);
    require_once 'controllers/TlsController.php';
    $tlsController = new TlsController();
    if ($_GET['action'] === 'tls_download') {
        $tlsController->download(is_string($_GET['file'] ?? null) ? $_GET['file'] : '');
    }
    $tls = $tlsController->info();
    $content = 'views/tls/index.php';
    require_once $layout;
    ob_end_flush();
    exit;
}

// Handle log export
if (isset($_GET['action']) && $_GET['action'] === 'export') {
    $authController->requireRole(['admin']);
    $logController->export($_GET['format'] ?? 'log');
}

// Handle log file upload
if (isset($_GET['action']) && $_GET['action'] === 'upload') {
    // Check if user has admin role for upload operations
    $authController->requireRole(['admin']);

    // Check if form was submitted
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $result = $logController->handleUpload();
        $data = $logController->upload();
        $data['success'] = $result['success'];
        $data['message'] = $result['message'];
        $content = 'views/logs/upload.php';
        require_once $layout;
        ob_end_flush();
        exit;
    } else {
        // Display upload form
        $data = $logController->upload();
        $content = 'views/logs/upload.php';
        require_once $layout;
        ob_end_flush();
        exit;
    }
}

// Handle data cleanup - only admin can perform cleanup
$cleanupMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cleanup_action'])) {
    // Check if user has admin role for cleanup operations
    $authController->requireRole(['admin']);
    $cleanupMessage = $logController->handleCleanup();
}

// Get log data and related information
$data = $logController->index();

// Extract variables for the view
$logs = $data['logs'];
$totalRows = $data['totalRows'];
$duplicateCount = $data['duplicateCount'] ?? 0;
$totalPages = $data['totalPages'];
$stats = $data['dbStats'];
$programs = $data['programs'];
$facilities = $data['facilities'];
$hosts = $data['hosts'];
$currentFilters = $data['currentFilters'];
// The name the search form reads, to stay filled in
$filters = $currentFilters;
$perPage = $data['perPage'] ?? 25;
$perPageOptions = $data['perPageOptions'] ?? [25, 50, 75, 100];
$currentPage = $data['currentPage'] ?? 1;
$sortOrder = $data['sortOrder'] ?? 'desc';
$queryParams = $data['queryParams'] ?? '';

// Set the content for the layout
$content = 'views/logs/index.php';

// Include the layout
require_once $layout;

// At the end of index.php, flush the buffer
ob_end_flush();
