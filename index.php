<?php
/**
 * Admin Index - Redirect to Dashboard or Login
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';

// If logged in, go to dashboard; otherwise go to login
if (Auth::check()) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
