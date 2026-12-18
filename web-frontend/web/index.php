<?php
// Start output buffering
ob_start();
define('APP_BASE_PATH', __DIR__);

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
SessionManager::start();

// Debug mode checks
if (defined('DEBUG_MODE') && DEBUG_MODE) {
    // Display system information in debug mode
    $logger->debug('Debug mode is enabled');
    
    // Display PHP configuration
    $logger->debug('PHP Version: ' . phpversion());
    $logger->debug('PHP Memory Limit: ' . ini_get('memory_limit'));
    $logger->debug('PHP Max Execution Time: ' . ini_get('max_execution_time') . ' seconds');
    
    // Display environment variables
    $logger->debug('Environment Variables: ' . print_r($_ENV, true));
    
    // Check file permissions
    $logDir = dirname(__FILE__) . '/logs';
    $logger->debug('Log directory permissions: ' . substr(sprintf('%o', fileperms($logDir)), -4));
}

// Initialize controllers
require_once 'controllers/AuthController.php';
require_once 'controllers/LogController.php';

$authController = new AuthController();
$logController = new LogController();

// ... rest of your index.php code

// Debug mode check
if (isset($_GET['debug']) && DEBUG_MODE) {
    echo "<h2>System Debug Information</h2>";
    
    // PHP Info
    echo "<h3>PHP Configuration</h3>";
    echo "<details><summary>PHP Info</summary>";
    phpinfo();
    echo "</details>";
    
    // Environment
    echo "<h3>Environment Variables</h3>";
    echo "<pre>" . print_r($_ENV, true) . "</pre>";
    
    // File permissions
    echo "<h3>File Permissions Check</h3>";
    $files = ['views/', 'controllers/', 'models/', 'assets/'];
    foreach ($files as $file) {
        echo "$file: " . (is_readable($file) ? 'Readable' : 'NOT Readable') . 
             " | " . (is_writable($file) ? 'Writable' : 'NOT Writable') . "<br>";
    }
    
    exit;
}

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

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
    
    require_once 'controllers/UserController.php';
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
    require_once 'views/layouts/main.php';
    ob_end_flush();
    exit;
}

// Handle user creation
if (isset($_GET['action']) && $_GET['action'] === 'create_user') {
    // Check if user has admin role
    $authController->requireRole(['admin']);
    
    require_once 'controllers/UserController.php';
    $userController = new UserController();
    
    // Process user creation
    $userController->createUser();
    
    // Redirect back to user management page is handled in the controller
    exit;
}

// Handle user deletion
if (isset($_GET['action']) && $_GET['action'] === 'delete_user') {
    // Check if user has admin role
    $authController->requireRole(['admin']);
    
    require_once 'controllers/UserController.php';
    $userController = new UserController();
    
    // Process user deletion
    $userController->deleteUser();
    
    // Redirect back to user management page is handled in the controller
    exit;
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
    require_once 'views/layouts/main.php';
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
        require_once 'views/layouts/main.php';
        ob_end_flush();
        exit;
    } else {
        // Display upload form
        $data = $logController->upload();
        $content = 'views/logs/upload.php';
        require_once 'views/layouts/main.php';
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
$perPage = $data['perPage'] ?? 25;
$perPageOptions = $data['perPageOptions'] ?? [25, 50, 75, 100];
$currentPage = $data['currentPage'] ?? 1;
$sortOrder = $data['sortOrder'] ?? 'desc';
$queryParams = $data['queryParams'] ?? '';

// Set the content for the layout
$content = 'views/logs/index.php';

// Include the layout
require_once 'views/layouts/main.php';

// At the end of index.php, flush the buffer
ob_end_flush();
?>