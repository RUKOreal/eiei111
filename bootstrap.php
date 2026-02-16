<?php
/**
 * Admin Bootstrapper
 * โหลดทุกอย่างที่จำเป็นสำหรับ Admin Panel
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

// Start session with secure settings
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}

// Load configuration
if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__));
if (!defined('ADMIN_PATH')) define('ADMIN_PATH', __DIR__);
if (!defined('INCLUDES_PATH')) define('INCLUDES_PATH', ROOT_PATH . '/includes');

// Site settings
require_once ROOT_PATH . '/config/config.php';

// Load core classes
require_once INCLUDES_PATH . '/Model.php';
require_once INCLUDES_PATH . '/Auth.php';
require_once INCLUDES_PATH . '/Logger.php';
require_once INCLUDES_PATH . '/Validator.php';
require_once INCLUDES_PATH . '/ApiResponse.php';

// Helper functions
require_once INCLUDES_PATH . '/functions.php';

// Initialize Auth
Auth::init();

// Set default timezone
date_default_timezone_set('Asia/Bangkok');

// Enable debug mode for development
if (!defined('DEBUG_MODE')) define('DEBUG_MODE', true);

// Error handling
set_error_handler(function($severity, $message, $file, $line) {
    // Log errors
    Logger::error("PHP Error: $message", [
        'severity' => $severity,
        'file' => $file,
        'line' => $line
    ]);
    
    // Don't execute PHP internal error handler
    return true;
});

set_exception_handler(function($exception) {
    Logger::error("Uncaught Exception: " . $exception->getMessage(), [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ]);
    
    if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
        throw $exception;
    } else {
        http_response_code(500);
        echo 'An error occurred. Please try again later.';
    }
});

// CSRF Protection for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::middleware();
}

// Page title helper
function admin_page_title($title = '') {
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'คณะนิติศาสตร์';
    if ($title) {
        return $title . ' | ' . $siteName;
    }
    return $siteName;
}

// Flash message helper
function flash_message($type = null, $message = null) {
    if ($type === null) {
        // Get and clear flash
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }
    
    // Set flash
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// Check flash exists
function has_flash() {
    return isset($_SESSION['flash']);
}

// Get current page name
function current_page() {
    return basename($_SERVER['PHP_SELF'], '.php');
}

// Check if menu is active
function is_menu_active($page) {
    return current_page() === $page ? 'active' : '';
}

// Asset URL helper
function admin_asset($path) {
    return ADMIN_URL . '/' . ltrim($path, '/');
}
