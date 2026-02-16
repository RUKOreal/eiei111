<?php
/**
 * Recreate Upload Folders Script
 * This script will delete and recreate the upload folders so PHP becomes the owner
 * 
 * WARNING: This will DELETE all existing uploaded files!
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once '../config/config.php';
require_once '../includes/functions.php';

// Security check - must be logged in as admin
if (!is_admin_logged_in()) {
    die('<h1 style="color:red">Access Denied - Please login as admin first</h1>');
}

echo "<h1>🔧 Recreate Upload Folders</h1>";

$folders = [
    ROOT_PATH . '/uploads',
    ROOT_PATH . '/uploads/news',
    ROOT_PATH . '/uploads/gallery',
    ROOT_PATH . '/uploads/activities',
];

// Check for existing files first
echo "<h2>Step 1: Checking for existing files...</h2>";
$has_files = false;
foreach ($folders as $folder) {
    if (is_dir($folder)) {
        $files = glob($folder . '/*');
        $file_count = count($files);
        if ($file_count > 0 && $folder != ROOT_PATH . '/uploads') {
            echo "<p>⚠️ <b>$folder</b> contains <b>$file_count</b> files/folders</p>";
            $has_files = true;
        }
    }
}

// Handle confirmation
if ($has_files && !isset($_GET['confirm'])) {
    echo "<div style='background:#fff3cd; border:2px solid #ffc107; padding:20px; border-radius:10px; margin:20px 0;'>";
    echo "<h3 style='color:#856404'>⚠️ Warning: Existing Files Found!</h3>";
    echo "<p>The folders contain uploaded files. Proceeding will <b>DELETE ALL</b> of them.</p>";
    echo "<p><a href='?confirm=1' style='background:#dc3545; color:white; padding:10px 20px; text-decoration:none; border-radius:5px;'>🗑️ Yes, Delete Everything and Recreate</a></p>";
    echo "<p><a href='news_manage.php' style='color:#6c757d;'>Cancel</a></p>";
    echo "</div>";
    exit;
}

echo "<h2>Step 2: Deleting old folders...</h2>";

// Function to recursively delete a directory
function deleteDirectory($dir) {
    if (!is_dir($dir)) return true;
    
    $files = array_diff(scandir($dir), ['.', '..']);
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? deleteDirectory($path) : unlink($path);
    }
    return rmdir($dir);
}

// Delete in reverse order (deepest first)
$folders_reverse = array_reverse($folders);
foreach ($folders_reverse as $folder) {
    if (is_dir($folder)) {
        if (deleteDirectory($folder)) {
            echo "<p>✅ Deleted: $folder</p>";
        } else {
            echo "<p style='color:red'>❌ Failed to delete: $folder</p>";
        }
    } else {
        echo "<p>⏭️ Skipped (doesn't exist): $folder</p>";
    }
}

echo "<h2>Step 3: Recreating folders with PHP ownership...</h2>";

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        if (mkdir($folder, 0777, true)) {
            chmod($folder, 0777); // Ensure permissions are set
            echo "<p>✅ Created: $folder (chmod 0777)</p>";
        } else {
            echo "<p style='color:red'>❌ Failed to create: $folder</p>";
        }
    }
}

echo "<h2>Step 4: Verification...</h2>";
echo "<table border='1' cellspacing='0' cellpadding='8'>";
echo "<tr><th>Folder</th><th>Exists</th><th>Writable</th><th>Permissions</th></tr>";

foreach ($folders as $folder) {
    $name = str_replace(ROOT_PATH, '', $folder);
    $exists = is_dir($folder);
    $writable = is_writable($folder);
    $perms = $exists ? substr(sprintf('%o', fileperms($folder)), -4) : '-';
    
    echo "<tr>";
    echo "<td>$name</td>";
    echo "<td style='color:" . ($exists ? 'green' : 'red') . "'>" . ($exists ? '✅ YES' : '❌ NO') . "</td>";
    echo "<td style='color:" . ($writable ? 'green' : 'red') . "'>" . ($writable ? '✅ YES' : '❌ NO') . "</td>";
    echo "<td>$perms</td>";
    echo "</tr>";
}
echo "</table>";

// Final test
$test_file = ROOT_PATH . '/uploads/news/test_write_' . time() . '.txt';
if (file_put_contents($test_file, 'test')) {
    unlink($test_file);
    echo "<h2 style='color:green'>✅ SUCCESS! Upload folders are now writable!</h2>";
    echo "<p><a href='news_manage.php' style='background:#28a745; color:white; padding:10px 20px; text-decoration:none; border-radius:5px;'>👉 Go to News Management</a></p>";
} else {
    echo "<h2 style='color:red'>❌ FAILED - Still cannot write to folder</h2>";
    echo "<p>Please contact your hosting support.</p>";
}
?>
