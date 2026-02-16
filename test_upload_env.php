<?php
/**
 * Test Environment Script (Restored)
 * Place this in admin/ folder
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/config.php';

echo "<h1>Detailed Permission Check</h1>";

$dirs = [
    'uploads' => ROOT_PATH . '/uploads',
    'uploads/news' => ROOT_PATH . '/' . NEWS_UPLOAD_DIR,
];

echo "<table border='1' cellspacing='0' cellpadding='5'>";
echo "<tr><th>Path</th><th>Exists</th><th>Writable</th><th>Perms</th><th>Owner/Group</th></tr>";

foreach ($dirs as $name => $path) {
    echo "<tr>";
    echo "<td>$name</td>";
    
    if (file_exists($path)) {
        echo "<td style='color:green'>YES</td>";
        
        $is_writable = is_writable($path);
        echo "<td style='color:" . ($is_writable ? 'green' : 'red') . "'>" . ($is_writable ? 'YES' : 'NO') . "</td>";
        
        $perms = substr(sprintf('%o', fileperms($path)), -4);
        $perm_color = ($perms == '0777' || $perms == '777') ? 'green' : 'orange';
        echo "<td style='color:$perm_color'>$perms</td>";
        
        $owner = fileowner($path);
        $group = filegroup($path);
        
        // Try to get posix info if available
        if (function_exists('posix_getpwuid')) {
            $user_info = posix_getpwuid($owner);
            $owner_name = $user_info['name'];
        } else {
            $owner_name = $owner;
        }
        
        echo "<td>$owner_name (UID: $owner)</td>";
        
    } else {
        echo "<td style='color:red'>NO</td>";
        echo "<td>-</td><td>-</td><td>-</td>";
    }
    echo "</tr>";
}
echo "</table>";

echo "<h2>Current Process User</h2>";
if (function_exists('posix_getuid')) {
    $uid = posix_getuid();
    $user_info = posix_getpwuid($uid);
    echo "User: " . $user_info['name'] . " (UID: " . $uid . ")<br>";
} else {
    echo "User: " . get_current_user() . "<br>";
}

echo "<h2>Diagnostics</h2>";
if (!is_writable($dirs['uploads/news'])) {
    echo "<p style='color:red'>FAILURE: The upload folder is NOT writable.</p>";
    echo "<ul>";
    echo "<li>The current permissions are: <b>" . substr(sprintf('%o', fileperms($dirs['uploads/news'])), -4) . "</b></li>";
    echo "<li>They MUST be <b>0777</b> for this server setup.</li>";
    echo "<li>Please go back to FileZilla, right click 'news', select File Permissions, and ensure '777' is set and saved.</li>";
    echo "</ul>";
} else {
    echo "<p style='color:green'>SUCCESS: The folder is writable. You should be able to upload now.</p>";
}
?>
