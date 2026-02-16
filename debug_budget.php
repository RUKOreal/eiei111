<?php
/**
 * Temporary diagnostic script - DELETE after debugging
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h3>Budget Manage Diagnostic</h3>";

// 1. Check config
echo "<b>1. Loading config...</b><br>";
try {
    if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__));
    if (!defined('INCLUDES_PATH')) define('INCLUDES_PATH', ROOT_PATH . '/includes');
    require_once ROOT_PATH . '/config/config.php';
    echo "✅ Config loaded. DB_NAME=" . DB_NAME . "<br>";
} catch (Exception $e) {
    echo "❌ Config error: " . $e->getMessage() . "<br>";
}

// 2. Check database connection
echo "<b>2. Database connection...</b><br>";
if (isset($conn) && $conn instanceof mysqli) {
    if ($conn->connect_error) {
        echo "❌ Connection error: " . $conn->connect_error . "<br>";
    } else {
        echo "✅ Connected to database<br>";
    }
} else {
    echo "❌ \$conn not available<br>";
}

// 3. Check tables exist
echo "<b>3. Checking tables...</b><br>";
$tables = ['budget_items', 'budget_transactions', 'users'];
foreach ($tables as $tbl) {
    $result = $conn->query("SHOW TABLES LIKE '$tbl'");
    if ($result && $result->num_rows > 0) {
        echo "✅ Table '$tbl' exists<br>";
    } else {
        echo "❌ Table '$tbl' MISSING!<br>";
    }
}

// 4. Check required includes
echo "<b>4. Checking includes...</b><br>";
$files = ['Model.php', 'Auth.php', 'Logger.php', 'Validator.php', 'ApiResponse.php', 'functions.php'];
foreach ($files as $f) {
    $path = INCLUDES_PATH . '/' . $f;
    echo (file_exists($path) ? "✅" : "❌") . " $f " . (file_exists($path) ? "exists" : "MISSING") . "<br>";
}

// 5. Try loading includes one by one
echo "<b>5. Loading includes...</b><br>";
foreach ($files as $f) {
    try {
        require_once INCLUDES_PATH . '/' . $f;
        echo "✅ Loaded $f<br>";
    } catch (Throwable $e) {
        echo "❌ Error loading $f: " . $e->getMessage() . "<br>";
    }
}

// 6. Check Auth
echo "<b>6. Auth init...</b><br>";
try {
    if (session_status() === PHP_SESSION_NONE) session_start();
    Auth::init();
    echo "✅ Auth initialized<br>";
    echo "Logged in: " . (Auth::check() ? 'Yes' : 'No') . "<br>";
} catch (Throwable $e) {
    echo "❌ Auth error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "<br>";
}

// 7. Try the first budget query
echo "<b>7. Budget query test...</b><br>";
try {
    $current_month = (int)date('n');
    $current_year_ad = (int)date('Y');
    $default_fiscal_year = ($current_month >= 10) ? $current_year_ad + 544 : $current_year_ad + 543;
    echo "Fiscal year: $default_fiscal_year<br>";
    
    $stmt = $conn->prepare("SELECT COALESCE(SUM(allocated_amount), 0) as total_allocated, COALESCE(SUM(spent_amount), 0) as total_spent, COUNT(*) as total_items FROM budget_items WHERE fiscal_year = ?");
    if (!$stmt) {
        echo "❌ Prepare failed: " . $conn->error . "<br>";
    } else {
        $stmt->bind_param("i", $default_fiscal_year);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        echo "✅ Query OK - Total items: " . $result['total_items'] . ", Allocated: " . $result['total_allocated'] . "<br>";
        $stmt->close();
    }
} catch (Throwable $e) {
    echo "❌ Query error: " . $e->getMessage() . "<br>";
}

echo "<br><b>Done.</b> Delete this file after debugging.";
?>
