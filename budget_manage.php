<?php
/**
 * Budget Management Page - ระบบจัดการงบประมาณ
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการงบประมาณ';
$success_message = '';
$error_message = '';

// Current fiscal year (Thai: ปีงบประมาณ = Oct prev year - Sep this year)
$current_month = (int)date('n');
$current_year_ad = (int)date('Y');
$default_fiscal_year = ($current_month >= 10) ? $current_year_ad + 544 : $current_year_ad + 543;

// Filter
$filter_year = isset($_GET['year']) ? intval($_GET['year']) : $default_fiscal_year;
$filter_category = isset($_GET['cat']) ? $_GET['cat'] : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// View mode: dashboard | list | add | edit | transactions
$view = isset($_GET['view']) ? $_GET['view'] : 'dashboard';

// Budget categories
$categories = ['งบบุคลากร', 'งบดำเนินงาน', 'งบลงทุน', 'งบอุดหนุน', 'งบรายจ่ายอื่น'];
$statuses = ['รออนุมัติ', 'อนุมัติ', 'กำลังดำเนินการ', 'เสร็จสิ้น', 'ยกเลิก'];
$tx_types = ['เบิกจ่าย', 'คืนงบ', 'โอนงบ', 'ปรับปรุง'];

// Category colors for charts/badges
$cat_colors = [
    'งบบุคลากร'     => ['bg' => '#3B82F6', 'light' => '#DBEAFE', 'icon' => 'fas fa-users'],
    'งบดำเนินงาน'   => ['bg' => '#10B981', 'light' => '#D1FAE5', 'icon' => 'fas fa-cog'],
    'งบลงทุน'       => ['bg' => '#F59E0B', 'light' => '#FEF3C7', 'icon' => 'fas fa-building'],
    'งบอุดหนุน'     => ['bg' => '#8B5CF6', 'light' => '#EDE9FE', 'icon' => 'fas fa-hand-holding-heart'],
    'งบรายจ่ายอื่น' => ['bg' => '#EF4444', 'light' => '#FEE2E2', 'icon' => 'fas fa-file-invoice'],
];
$status_colors = [
    'รออนุมัติ'       => ['bg' => '#FEF3C7', 'text' => '#92400E'],
    'อนุมัติ'         => ['bg' => '#DBEAFE', 'text' => '#1E40AF'],
    'กำลังดำเนินการ'  => ['bg' => '#D1FAE5', 'text' => '#065F46'],
    'เสร็จสิ้น'       => ['bg' => '#E5E7EB', 'text' => '#374151'],
    'ยกเลิก'         => ['bg' => '#FEE2E2', 'text' => '#991B1B'],
];

// ===== HANDLE DELETE BUDGET =====
if (isset($_GET['delete_budget'])) {
    $id = intval($_GET['delete_budget']);
    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM budget_items WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $success_message = 'ลบรายการงบประมาณเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการลบ: ' . $stmt->error;
        }
        $stmt->close();
    }
}

// ===== HANDLE DELETE TRANSACTION =====
if (isset($_GET['delete_tx'])) {
    $tx_id = intval($_GET['delete_tx']);
    $budget_id = intval($_GET['bid'] ?? 0);
    if ($tx_id > 0) {
        // Get transaction amount to subtract from spent
        $tx = $conn->query("SELECT * FROM budget_transactions WHERE id = $tx_id")->fetch_assoc();
        if ($tx) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("DELETE FROM budget_transactions WHERE id = ?");
                $stmt->bind_param("i", $tx_id);
                $stmt->execute();
                $stmt->close();

                // Update spent_amount
                if ($tx['transaction_type'] === 'เบิกจ่าย') {
                    $stmt2 = $conn->prepare("UPDATE budget_items SET spent_amount = spent_amount - ? WHERE id = ?");
                    $stmt2->bind_param("di", $tx['amount'], $tx['budget_id']);
                    $stmt2->execute();
                    $stmt2->close();
                }

                $conn->commit();
                $success_message = 'ลบรายการเบิกจ่ายเรียบร้อยแล้ว';
            } catch (Exception $e) {
                $conn->rollback();
                $error_message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
            }
        }
    }
    $view = 'transactions';
}

// ===== HANDLE ADD/EDIT BUDGET =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'save_budget') {
        $fiscal_year     = intval($_POST['fiscal_year']);
        $category        = sanitize_input($_POST['category']);
        $budget_name     = sanitize_input($_POST['budget_name']);
        $description     = $_POST['description'] ?? '';
        $department      = sanitize_input($_POST['department'] ?? 'คณะนิติศาสตร์');
        $allocated       = floatval($_POST['allocated_amount']);
        $status          = sanitize_input($_POST['status']);
        $approved_by     = sanitize_input($_POST['approved_by'] ?? '');
        $approved_date   = $_POST['approved_date'] ?: null;
        $start_date      = $_POST['start_date'] ?: null;
        $end_date        = $_POST['end_date'] ?: null;
        $notes           = $_POST['notes'] ?? '';

        if (isset($_POST['budget_id']) && $_POST['budget_id']) {
            // UPDATE
            $id = intval($_POST['budget_id']);
            $stmt = $conn->prepare("UPDATE budget_items SET fiscal_year=?, category=?, budget_name=?, description=?, department=?, allocated_amount=?, status=?, approved_by=?, approved_date=?, start_date=?, end_date=?, notes=? WHERE id=?");
            $stmt->bind_param("issssdssssssi", $fiscal_year, $category, $budget_name, $description, $department, $allocated, $status, $approved_by, $approved_date, $start_date, $end_date, $notes, $id);
            if ($stmt->execute()) {
                $success_message = 'แก้ไขรายการงบประมาณเรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
            }
            $stmt->close();
            $view = 'list';
        } else {
            // INSERT
            $stmt = $conn->prepare("INSERT INTO budget_items (fiscal_year, category, budget_name, description, department, allocated_amount, status, approved_by, approved_date, start_date, end_date, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("issssdssssss", $fiscal_year, $category, $budget_name, $description, $department, $allocated, $status, $approved_by, $approved_date, $start_date, $end_date, $notes);
            if ($stmt->execute()) {
                $success_message = 'เพิ่มรายการงบประมาณเรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
            }
            $stmt->close();
            $view = 'list';
        }
    }

    if ($action === 'save_transaction') {
        $budget_id        = intval($_POST['budget_id']);
        $transaction_type = sanitize_input($_POST['transaction_type']);
        $amount           = floatval($_POST['amount']);
        $tx_description   = sanitize_input($_POST['tx_description']);
        $reference_no     = sanitize_input($_POST['reference_no'] ?? '');
        $transaction_date = $_POST['transaction_date'];
        $vendor           = sanitize_input($_POST['vendor'] ?? '');
        $created_by       = htmlspecialchars($user['full_name'] ?? $_SESSION['admin_fullname'] ?? 'Admin');

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO budget_transactions (budget_id, transaction_type, amount, description, reference_no, transaction_date, vendor, created_by) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param("isdsssss", $budget_id, $transaction_type, $amount, $tx_description, $reference_no, $transaction_date, $vendor, $created_by);
            $stmt->execute();
            $stmt->close();

            // Update spent_amount on budget_items
            if ($transaction_type === 'เบิกจ่าย') {
                $stmt2 = $conn->prepare("UPDATE budget_items SET spent_amount = spent_amount + ? WHERE id = ?");
                $stmt2->bind_param("di", $amount, $budget_id);
                $stmt2->execute();
                $stmt2->close();
            } elseif ($transaction_type === 'คืนงบ') {
                $stmt2 = $conn->prepare("UPDATE budget_items SET spent_amount = GREATEST(0, spent_amount - ?) WHERE id = ?");
                $stmt2->bind_param("di", $amount, $budget_id);
                $stmt2->execute();
                $stmt2->close();
            }

            $conn->commit();
            $success_message = 'บันทึกรายการเบิกจ่ายเรียบร้อยแล้ว';
        } catch (Exception $e) {
            $conn->rollback();
            $error_message = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
        $view = 'transactions';
    }
}

// ===== FETCH DATA =====
$user = Auth::user();

// Dashboard summary for selected year
$summary_sql = "SELECT 
    COALESCE(SUM(allocated_amount), 0) as total_allocated,
    COALESCE(SUM(spent_amount), 0) as total_spent,
    COUNT(*) as total_items
    FROM budget_items WHERE fiscal_year = ?";
$stmt = $conn->prepare($summary_sql);
$stmt->bind_param("i", $filter_year);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_remaining = $summary['total_allocated'] - $summary['total_spent'];
$usage_percent = $summary['total_allocated'] > 0 ? round(($summary['total_spent'] / $summary['total_allocated']) * 100, 1) : 0;

// Per-category summary
$cat_summary_sql = "SELECT category, 
    COALESCE(SUM(allocated_amount), 0) as allocated, 
    COALESCE(SUM(spent_amount), 0) as spent,
    COUNT(*) as cnt
    FROM budget_items WHERE fiscal_year = ? GROUP BY category ORDER BY category";
$stmt = $conn->prepare($cat_summary_sql);
$stmt->bind_param("i", $filter_year);
$stmt->execute();
$cat_summary = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Budget list
$list_sql = "SELECT * FROM budget_items WHERE fiscal_year = ?";
$list_params = [$filter_year];
$list_types = "i";
if ($filter_category) {
    $list_sql .= " AND category = ?";
    $list_params[] = $filter_category;
    $list_types .= "s";
}
if ($filter_status) {
    $list_sql .= " AND status = ?";
    $list_params[] = $filter_status;
    $list_types .= "s";
}
$list_sql .= " ORDER BY category, budget_name";
$stmt = $conn->prepare($list_sql);
$stmt->bind_param($list_types, ...$list_params);
$stmt->execute();
$budget_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Available fiscal years
$years_result = $conn->query("SELECT DISTINCT fiscal_year FROM budget_items ORDER BY fiscal_year DESC");
$available_years = [];
while ($yr = $years_result->fetch_assoc()) {
    $available_years[] = $yr['fiscal_year'];
}
if (!in_array($default_fiscal_year, $available_years)) {
    array_unshift($available_years, $default_fiscal_year);
}

// Edit budget data
$edit_budget = null;
if ($view === 'edit' && isset($_GET['id'])) {
    $eid = intval($_GET['id']);
    $edit_budget = $conn->query("SELECT * FROM budget_items WHERE id = $eid")->fetch_assoc();
}

// Transaction view
$tx_budget = null;
$tx_list = [];
if ($view === 'transactions' && isset($_GET['bid'])) {
    $bid = intval($_GET['bid']);
    $tx_budget = $conn->query("SELECT * FROM budget_items WHERE id = $bid")->fetch_assoc();
    if ($tx_budget) {
        $tx_list = $conn->query("SELECT * FROM budget_transactions WHERE budget_id = $bid ORDER BY transaction_date DESC, id DESC")->fetch_all(MYSQLI_ASSOC);
    }
}

// Monthly spending data for chart (current filter year)
$monthly_spending = [];
$fiscal_start_year = $filter_year - 543; // Convert BE to AD
// Fiscal year runs Oct(prev year) - Sep(this year)
$fy_start = ($fiscal_start_year - 1) . '-10-01';
$fy_end   = $fiscal_start_year . '-09-30';
$monthly_sql = "SELECT DATE_FORMAT(t.transaction_date, '%Y-%m') as ym,
    MONTHNAME(t.transaction_date) as month_en,
    MONTH(t.transaction_date) as month_num,
    YEAR(t.transaction_date) as yr,
    SUM(CASE WHEN t.transaction_type = 'เบิกจ่าย' THEN t.amount ELSE 0 END) as total_spent
    FROM budget_transactions t
    JOIN budget_items b ON t.budget_id = b.id
    WHERE b.fiscal_year = ?
    GROUP BY ym, month_en, month_num, yr
    ORDER BY ym ASC";
$stmt = $conn->prepare($monthly_sql);
$stmt->bind_param("i", $filter_year);
$stmt->execute();
$monthly_spending = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Thai month names for chart labels
$thai_months_short = [
    1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.',
    7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'
];

// Status count for pie chart
$status_summary_sql = "SELECT status, COUNT(*) as cnt FROM budget_items WHERE fiscal_year = ? GROUP BY status";
$stmt = $conn->prepare($status_summary_sql);
$stmt->bind_param("i", $filter_year);
$stmt->execute();
$status_summary = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ===== 3-YEAR COMPARISON REPORT DATA =====
$report_years_back = 3;
$report_dept = isset($_GET['dept']) ? intval($_GET['dept']) : 0;

// Get last 3 fiscal years that have data (or fallback to current and 2 previous)
$report_years = [];
for ($i = 0; $i < $report_years_back; $i++) {
    $report_years[] = $default_fiscal_year - $i;
}
$report_years_str = implode(',', $report_years);

// Expenditure by category for each of the 3 years
$report_expenditure = [];
$rpt_exp_sql = "SELECT fiscal_year, category,
    COALESCE(SUM(allocated_amount), 0) as allocated,
    COALESCE(SUM(spent_amount), 0) as spent
    FROM budget_items
    WHERE fiscal_year IN ($report_years_str)";
if ($report_dept > 0) {
    $rpt_exp_sql .= " AND department = ?";
}
$rpt_exp_sql .= " GROUP BY fiscal_year, category ORDER BY fiscal_year DESC, category";
$stmt = $conn->prepare($rpt_exp_sql);
if ($report_dept > 0) {
    // Use department name mapping
    $dept_names_map = [
        1 => 'คณะนิติศาสตร์',
        2 => 'หลักสูตรรัฐศาสตรบัณฑิต',
        3 => 'ศูนย์ไกล่เกลี่ย',
    ];
    $dept_filter_name = $dept_names_map[$report_dept] ?? '';
    $stmt->bind_param("s", $dept_filter_name);
}
$stmt->execute();
$report_expenditure = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Revenue data: Sum all income per year (from budget_transactions of type 'คืนงบ' or separate logic)
// For now, use budget allocation as "income plan" vs spent as "actual expenditure"
$report_yearly_totals = [];
$rpt_total_sql = "SELECT fiscal_year,
    COALESCE(SUM(allocated_amount), 0) as total_allocated,
    COALESCE(SUM(spent_amount), 0) as total_spent
    FROM budget_items
    WHERE fiscal_year IN ($report_years_str)";
if ($report_dept > 0) {
    $rpt_total_sql .= " AND department = ?";
}
$rpt_total_sql .= " GROUP BY fiscal_year ORDER BY fiscal_year ASC";
$stmt = $conn->prepare($rpt_total_sql);
if ($report_dept > 0) {
    $stmt->bind_param("s", $dept_filter_name);
}
$stmt->execute();
$report_yearly_totals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Department list for filter
$dept_list = [
    ['id' => 1, 'name' => 'คณะนิติศาสตร์'],
    ['id' => 2, 'name' => 'หลักสูตรรัฐศาสตรบัณฑิต'],
    ['id' => 3, 'name' => 'ศูนย์ไกล่เกลี่ย'],
];

// Helper: format money
function fmt_money($val) {
    return number_format($val, 2);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - ระบบจัดการเนื้อหา</title>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/admin.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <style>
        :root {
            --navy: #1B2A4A; --navy-light: #2C4070; --navy-dark: #111D35;
            --gold: #C8A951; --gold-hover: #B8963E; --gold-light: #F5EDD6;
            --bg: #F3F4F6; --white: #FFFFFF; --text: #1F2937; --text-sec: #6B7280;
            --border: #D1D5DB; --border-light: #E5E7EB;
            --radius: 10px; --radius-lg: 16px;
            --shadow: 0 1px 3px rgba(0,0,0,.06), 0 4px 16px rgba(0,0,0,.04);
            --transition: .25s ease;
        }
        body { font-family: 'Prompt', sans-serif; }

        /* Page header */
        .pg-head { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; margin-bottom:24px; }
        .pg-head-left h1 { font-size:24px; font-weight:700; color:var(--navy); display:flex; align-items:center; gap:12px; margin:0 0 4px; }
        .pg-head-left h1 i { font-size:20px; background:var(--navy); color:var(--gold); width:40px; height:40px; display:inline-flex; align-items:center; justify-content:center; border-radius:var(--radius); }
        .pg-head-left p { color:var(--text-sec); font-size:13px; margin:0; }
        .pg-bc { font-size:12px; color:var(--text-sec); }
        .pg-bc a { color:var(--navy-light); text-decoration:none; }

        /* Alerts */
        .bm-alert { padding:14px 20px; border-radius:var(--radius); margin-bottom:18px; display:flex; align-items:center; gap:10px; font-size:14px; font-weight:500; animation:slideD .35s ease; }
        @keyframes slideD { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
        .bm-alert-ok  { background:#D1FAE5; color:#065F46; border-left:4px solid #10B981; }
        .bm-alert-err { background:#FEE2E2; color:#991B1B; border-left:4px solid #EF4444; }

        /* Nav Tabs */
        .tab-nav { display:flex; gap:4px; margin-bottom:24px; background:var(--white); padding:6px; border-radius:var(--radius); box-shadow:var(--shadow); }
        .tab-link { padding:10px 22px; border-radius:8px; text-decoration:none; font-size:13px; font-weight:500; color:var(--text-sec); transition:all var(--transition); display:flex; align-items:center; gap:8px; }
        .tab-link:hover { background:#F0F4FF; color:var(--navy); }
        .tab-link.active { background:var(--navy); color:#fff; }
        .tab-link.active i { color:var(--gold); }

        /* Year Filter */
        .year-filter { display:flex; align-items:center; gap:10px; margin-bottom:20px; flex-wrap:wrap; }
        .year-btn { padding:8px 18px; border-radius:8px; border:1.5px solid var(--border); background:var(--white); font-family:inherit; font-size:13px; color:var(--text-sec); cursor:pointer; text-decoration:none; transition:all var(--transition); }
        .year-btn:hover { border-color:var(--navy-light); color:var(--navy); }
        .year-btn.active { background:var(--navy); color:#fff; border-color:var(--navy); }

        /* Summary Cards */
        .sum-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:18px; margin-bottom:28px; }
        .sum-card { background:var(--white); border-radius:var(--radius-lg); padding:22px; box-shadow:var(--shadow); position:relative; overflow:hidden; }
        .sum-card::before { content:''; position:absolute; top:0; left:0; width:4px; height:100%; }
        .sum-card.c-blue::before { background:#3B82F6; }
        .sum-card.c-green::before { background:#10B981; }
        .sum-card.c-gold::before { background:var(--gold); }
        .sum-card.c-red::before { background:#EF4444; }
        .sum-label { font-size:12px; color:var(--text-sec); font-weight:500; margin-bottom:6px; text-transform:uppercase; letter-spacing:.5px; }
        .sum-value { font-size:26px; font-weight:700; color:var(--text); }
        .sum-value small { font-size:14px; font-weight:400; color:var(--text-sec); }
        .sum-sub { font-size:12px; color:var(--text-sec); margin-top:4px; }

        /* Progress bar */
        .prog-bar-wrap { background:#E5E7EB; border-radius:20px; height:10px; overflow:hidden; margin-top:8px; }
        .prog-bar { height:100%; border-radius:20px; transition:width .6s ease; }

        /* Category breakdown */
        .cat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:18px; margin-bottom:28px; }
        .cat-card { background:var(--white); border-radius:var(--radius-lg); padding:22px; box-shadow:var(--shadow); border:1px solid var(--border-light); transition:transform .2s ease,box-shadow .2s ease; }
        .cat-card:hover { transform:translateY(-2px); box-shadow:0 4px 20px rgba(0,0,0,.08); }
        .cat-card-head { display:flex; align-items:center; gap:12px; margin-bottom:16px; padding-bottom:14px; border-bottom:1px solid var(--border-light); }
        .cat-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:16px; color:#fff; flex-shrink:0; }
        .cat-card-head .cat-name { font-size:14px; font-weight:600; color:var(--text); line-height:1.3; }
        .cat-card-head .cat-count { margin-left:auto; font-size:11px; background:var(--border-light); padding:3px 12px; border-radius:12px; color:var(--text-sec); font-weight:500; white-space:nowrap; }
        .cat-row { display:flex; justify-content:space-between; align-items:center; font-size:13px; padding:5px 0; }
        .cat-row .lbl { color:var(--text-sec); font-weight:400; }
        .cat-row .val { font-weight:600; color:var(--text); font-size:14px; }

        /* Table card */
        .tbl-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:28px; }
        .tbl-head { padding:18px 24px; display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid var(--border-light); flex-wrap:wrap; gap:12px; }
        .tbl-head h2 { font-size:16px; font-weight:600; color:var(--navy); margin:0; display:flex; align-items:center; gap:8px; }
        .tbl-head h2 i { color:var(--gold); }
        .tbl-filters { display:flex; gap:8px; flex-wrap:wrap; }
        .tbl-filters select { padding:7px 32px 7px 12px; border:1.5px solid var(--border); border-radius:8px; font-family:inherit; font-size:12px; color:var(--text); appearance:none; -webkit-appearance:none; background:white url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E") no-repeat right 10px center; outline:none; }
        .bm-table { width:100%; border-collapse:collapse; }
        .bm-table thead { background:linear-gradient(135deg,#F8FAFC,#F1F5F9); }
        .bm-table th { padding:12px 16px; text-align:left; font-weight:600; font-size:11px; color:var(--navy); text-transform:uppercase; letter-spacing:.4px; border-bottom:2px solid var(--border-light); }
        .bm-table td { padding:13px 16px; border-bottom:1px solid #F3F4F6; vertical-align:middle; font-size:13px; }
        .bm-table tbody tr { transition:background var(--transition); }
        .bm-table tbody tr:hover { background:#F8FAFC; }
        .bm-table .money { font-family:'Prompt',monospace; font-weight:600; text-align:right; white-space:nowrap; }
        .bm-table .money.green { color:#059669; }
        .bm-table .money.red { color:#DC2626; }

        /* Status & Category badges */
        .s-badge { display:inline-flex; align-items:center; gap:4px; padding:4px 12px; border-radius:20px; font-size:11px; font-weight:600; white-space:nowrap; }
        .c-badge { display:inline-block; padding:3px 10px; border-radius:6px; font-size:11px; font-weight:600; }

        /* Action buttons */
        .a-btn { width:32px; height:32px; border:none; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; font-size:12px; transition:all var(--transition); text-decoration:none; }
        .a-edit { background:#FEF3C7; color:#D97706; }
        .a-edit:hover { background:#F59E0B; color:white; }
        .a-tx { background:#DBEAFE; color:#2563EB; }
        .a-tx:hover { background:#3B82F6; color:white; }
        .a-del { background:#FEE2E2; color:#EF4444; }
        .a-del:hover { background:#EF4444; color:white; }

        /* Form card */
        .fm-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:28px; }
        .fm-head { background:linear-gradient(135deg,var(--navy),var(--navy-light)); padding:20px 28px; display:flex; align-items:center; gap:12px; }
        .fm-head i { font-size:18px; color:var(--gold); }
        .fm-head h2 { color:#fff; font-size:17px; font-weight:600; margin:0; }
        .fm-body { padding:28px; }
        .fm-section { margin-bottom:24px; }
        .fm-section-title { font-size:14px; font-weight:600; color:var(--navy); margin:0 0 16px; padding-bottom:8px; border-bottom:2px solid var(--border-light); display:flex; align-items:center; gap:8px; }
        .fm-section-title i { color:var(--gold); font-size:14px; }
        .fm-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
        .fm-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:18px; }
        @media(max-width:768px) { .fm-grid-2,.fm-grid-3 { grid-template-columns:1fr; } }
        .fg { margin-bottom:16px; }
        .fg label { display:block; margin-bottom:5px; font-weight:500; font-size:12px; color:var(--text); }
        .fg label .req { color:#EF4444; }
        .fg input,.fg select,.fg textarea { width:100%; padding:10px 14px; border:1.5px solid var(--border); border-radius:8px; font-size:13px; font-family:inherit; color:var(--text); outline:none; transition:border var(--transition),box-shadow var(--transition); box-sizing:border-box; }
        .fg input:focus,.fg select:focus,.fg textarea:focus { border-color:var(--navy-light); box-shadow:0 0 0 3px rgba(44,64,112,.12); }
        .fg textarea { min-height:80px; resize:vertical; }
        .fg select { appearance:none; -webkit-appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 14px center; padding-right:36px; }
        .fg .help { font-size:11px; color:var(--text-sec); margin-top:3px; }
        .fm-actions { display:flex; gap:10px; padding-top:20px; border-top:1px solid var(--border-light); }
        .btn-gold { display:inline-flex; align-items:center; gap:8px; padding:11px 28px; background:var(--gold); color:var(--navy-dark); border:none; border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:600; cursor:pointer; transition:all var(--transition); }
        .btn-gold:hover { background:var(--gold-hover); transform:translateY(-1px); }
        .btn-ghost { display:inline-flex; align-items:center; gap:8px; padding:11px 24px; background:transparent; color:var(--text-sec); border:1.5px solid var(--border); border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:500; cursor:pointer; text-decoration:none; transition:all var(--transition); }
        .btn-ghost:hover { background:var(--border-light); color:var(--text); }
        .btn-navy { display:inline-flex; align-items:center; gap:8px; padding:11px 24px; background:var(--navy); color:#fff; border:none; border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; transition:all var(--transition); }
        .btn-navy:hover { background:var(--navy-light); transform:translateY(-1px); }

        /* TX detail header */
        .tx-header { background:var(--white); border-radius:var(--radius-lg); padding:24px; box-shadow:var(--shadow); margin-bottom:24px; display:flex; gap:24px; align-items:center; flex-wrap:wrap; }
        .tx-header-info { flex:1; min-width:200px; }
        .tx-header-info h3 { font-size:18px; font-weight:600; color:var(--navy); margin:0 0 6px; }
        .tx-header-info p { font-size:13px; color:var(--text-sec); margin:0; }
        .tx-stat { text-align:center; padding:0 20px; border-left:1px solid var(--border-light); }
        .tx-stat .num { font-size:22px; font-weight:700; }
        .tx-stat .lbl { font-size:11px; color:var(--text-sec); }

        .empty-state { text-align:center; padding:50px 20px; color:var(--text-sec); }
        .empty-state i { font-size:44px; color:var(--border); display:block; margin-bottom:14px; }

        .table-responsive { overflow-x:auto; }

        /* Charts */
        .chart-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:28px; }
        .chart-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); padding:24px; border:1px solid var(--border-light); }
        .chart-card-title { font-size:14px; font-weight:600; color:var(--navy); margin:0 0 18px; display:flex; align-items:center; gap:8px; }
        .chart-card-title i { color:var(--gold); font-size:14px; }
        .chart-wrap { position:relative; width:100%; }
        .chart-wrap-sm { max-width:280px; margin:0 auto; }
        .chart-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:20px; margin-bottom:28px; }
        @media(max-width:1100px) { .chart-grid { grid-template-columns:1fr; } .chart-grid-3 { grid-template-columns:1fr; } }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="admin-main">
            <!-- Page Header -->
            <div class="pg-head">
                <div class="pg-head-left">
                    <h1><i class="fas fa-wallet"></i> ระบบจัดการงบประมาณ</h1>
                    <p>บริหารจัดการงบประมาณคณะนิติศาสตร์ ปีงบประมาณ <?php echo $filter_year; ?></p>
                </div>
                <div class="pg-bc">
                    <a href="dashboard.php">แดชบอร์ด</a> / จัดการงบประมาณ
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($success_message): ?>
                <div class="bm-alert bm-alert-ok"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="bm-alert bm-alert-err"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <div class="tab-nav">
                <a href="?view=dashboard&year=<?php echo $filter_year; ?>" class="tab-link <?php echo $view === 'dashboard' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-pie"></i> ภาพรวม
                </a>
                <a href="?view=list&year=<?php echo $filter_year; ?>" class="tab-link <?php echo $view === 'list' ? 'active' : ''; ?>">
                    <i class="fas fa-list-alt"></i> รายการงบประมาณ
                </a>
                <a href="?view=add" class="tab-link <?php echo ($view === 'add' || $view === 'edit') ? 'active' : ''; ?>">
                    <i class="fas fa-plus-circle"></i> <?php echo $view === 'edit' ? 'แก้ไข' : 'เพิ่มรายการ'; ?>
                </a>
                <a href="?view=report&year=<?php echo $filter_year; ?>" class="tab-link <?php echo $view === 'report' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar"></i> รายงานเปรียบเทียบ
                </a>
                <?php if ($view === 'transactions' && $tx_budget): ?>
                    <span class="tab-link active"><i class="fas fa-receipt"></i> รายการเบิกจ่าย</span>
                <?php endif; ?>
            </div>

            <!-- Year Filter -->
            <?php if ($view === 'dashboard' || $view === 'list' || $view === 'report'): ?>
            <div class="year-filter">
                <span style="font-size:13px;color:var(--text-sec);font-weight:500;">ปีงบประมาณ:</span>
                <?php foreach ($available_years as $yr): ?>
                    <a href="?view=<?php echo $view; ?>&year=<?php echo $yr; ?>" class="year-btn <?php echo $filter_year == $yr ? 'active' : ''; ?>"><?php echo $yr; ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php
            // ==================== DASHBOARD VIEW ====================
            if ($view === 'dashboard'):
            ?>

            <!-- Summary Cards -->
            <div class="sum-grid">
                <div class="sum-card c-blue">
                    <div class="sum-label">งบประมาณทั้งหมด</div>
                    <div class="sum-value"><?php echo fmt_money($summary['total_allocated']); ?> <small>บาท</small></div>
                    <div class="sum-sub"><?php echo $summary['total_items']; ?> รายการ</div>
                </div>
                <div class="sum-card c-gold">
                    <div class="sum-label">เบิกจ่ายแล้ว</div>
                    <div class="sum-value"><?php echo fmt_money($summary['total_spent']); ?> <small>บาท</small></div>
                    <div class="sum-sub"><?php echo $usage_percent; ?>% ของงบทั้งหมด</div>
                    <div class="prog-bar-wrap">
                        <div class="prog-bar" style="width:<?php echo min($usage_percent, 100); ?>%; background:<?php echo $usage_percent > 80 ? '#EF4444' : ($usage_percent > 50 ? '#F59E0B' : '#10B981'); ?>;"></div>
                    </div>
                </div>
                <div class="sum-card c-green">
                    <div class="sum-label">คงเหลือ</div>
                    <div class="sum-value" style="color:<?php echo $total_remaining >= 0 ? '#059669' : '#DC2626'; ?>;"><?php echo fmt_money($total_remaining); ?> <small>บาท</small></div>
                    <div class="sum-sub"><?php echo $summary['total_allocated'] > 0 ? round(($total_remaining / $summary['total_allocated']) * 100, 1) : 0; ?>% คงเหลือ</div>
                </div>
                <div class="sum-card c-red">
                    <div class="sum-label">สถานะกำลังดำเนินการ</div>
                    <?php
                    $active_count = 0;
                    foreach ($budget_list as $b) { if ($b['status'] === 'กำลังดำเนินการ') $active_count++; }
                    ?>
                    <div class="sum-value"><?php echo $active_count; ?> <small>รายการ</small></div>
                    <div class="sum-sub">จากทั้งหมด <?php echo $summary['total_items']; ?> รายการ</div>
                </div>
            </div>

            <!-- Charts Section -->
            <div class="chart-grid">
                <!-- Doughnut: Budget by Category -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-chart-pie"></i> สัดส่วนงบประมาณตามหมวด</h3>
                    <div class="chart-wrap chart-wrap-sm">
                        <canvas id="chartCatDoughnut"></canvas>
                    </div>
                </div>
                <!-- Bar: Allocated vs Spent -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-chart-bar"></i> เปรียบเทียบจัดสรร vs เบิกจ่าย</h3>
                    <div class="chart-wrap">
                        <canvas id="chartAllocSpent"></canvas>
                    </div>
                </div>
            </div>

            <div class="chart-grid">
                <!-- Line: Monthly Spending Trend -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-chart-line"></i> แนวโน้มการเบิกจ่ายรายเดือน</h3>
                    <div class="chart-wrap">
                        <canvas id="chartMonthly"></canvas>
                    </div>
                </div>
                <!-- Doughnut: Status Distribution -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-tasks"></i> สถานะรายการงบประมาณ</h3>
                    <div class="chart-wrap chart-wrap-sm">
                        <canvas id="chartStatus"></canvas>
                    </div>
                </div>
            </div>

            <!-- Category Breakdown -->
            <h3 style="font-size:15px;font-weight:600;color:var(--navy);margin:0 0 16px;display:flex;align-items:center;gap:8px;"><i class="fas fa-chart-bar" style="color:var(--gold);"></i> สรุปตามหมวดงบประมาณ</h3>
            <div class="cat-grid">
                <?php foreach ($cat_summary as $cs):
                    $c = $cat_colors[$cs['category']] ?? ['bg' => '#6B7280', 'light' => '#F3F4F6', 'icon' => 'fas fa-folder'];
                    $cat_remaining = $cs['allocated'] - $cs['spent'];
                    $cat_pct = $cs['allocated'] > 0 ? round(($cs['spent'] / $cs['allocated']) * 100, 1) : 0;
                ?>
                <div class="cat-card">
                    <div class="cat-card-head">
                        <div class="cat-icon" style="background:<?php echo $c['bg']; ?>;">
                            <i class="<?php echo $c['icon']; ?>"></i>
                        </div>
                        <span class="cat-name"><?php echo $cs['category']; ?></span>
                        <span class="cat-count"><?php echo $cs['cnt']; ?> รายการ</span>
                    </div>
                    <div class="cat-row"><span class="lbl"><i class="fas fa-coins" style="width:16px;color:var(--border);margin-right:4px;"></i> จัดสรร</span><span class="val"><?php echo fmt_money($cs['allocated']); ?> ฿</span></div>
                    <div class="cat-row"><span class="lbl"><i class="fas fa-arrow-circle-down" style="width:16px;color:#F59E0B;margin-right:4px;"></i> เบิกจ่าย</span><span class="val" style="color:#D97706;"><?php echo fmt_money($cs['spent']); ?> ฿</span></div>
                    <div class="cat-row"><span class="lbl"><i class="fas fa-piggy-bank" style="width:16px;color:#10B981;margin-right:4px;"></i> คงเหลือ</span><span class="val" style="color:#059669;"><?php echo fmt_money($cat_remaining); ?> ฿</span></div>
                    <div style="margin-top:12px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                            <span style="font-size:11px;color:var(--text-sec);font-weight:500;">ใช้งบไปแล้ว</span>
                            <span style="font-size:12px;font-weight:700;color:<?php echo $c['bg']; ?>;"><?php echo $cat_pct; ?>%</span>
                        </div>
                        <div class="prog-bar-wrap">
                            <div class="prog-bar" style="width:<?php echo min($cat_pct, 100); ?>%; background:<?php echo $c['bg']; ?>;"></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($cat_summary)): ?>
                    <div class="cat-card" style="grid-column:1/-1;">
                        <div class="empty-state"><i class="fas fa-chart-bar"></i><p>ยังไม่มีข้อมูลงบประมาณสำหรับปี <?php echo $filter_year; ?></p></div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Budget Items -->
            <div class="tbl-card">
                <div class="tbl-head">
                    <h2><i class="fas fa-file-invoice-dollar"></i> รายการงบประมาณล่าสุด</h2>
                    <a href="?view=list&year=<?php echo $filter_year; ?>" class="btn-ghost" style="font-size:12px;padding:8px 16px;">ดูทั้งหมด <i class="fas fa-arrow-right"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="bm-table">
                        <thead><tr><th>รายการ</th><th>หมวด</th><th style="text-align:right;">จัดสรร</th><th style="text-align:right;">เบิกจ่าย</th><th style="text-align:right;">คงเหลือ</th><th>สถานะ</th></tr></thead>
                        <tbody>
                            <?php $shown = 0; foreach ($budget_list as $b): if ($shown >= 5) break; $shown++;
                                $rem = $b['allocated_amount'] - $b['spent_amount'];
                                $sc = $status_colors[$b['status']] ?? ['bg'=>'#E5E7EB','text'=>'#374151'];
                                $cc = $cat_colors[$b['category']] ?? ['bg'=>'#6B7280','light'=>'#F3F4F6'];
                            ?>
                            <tr>
                                <td><strong style="color:var(--text);"><?php echo htmlspecialchars($b['budget_name']); ?></strong></td>
                                <td><span class="c-badge" style="background:<?php echo $cc['light']; ?>;color:<?php echo $cc['bg']; ?>;"><?php echo $b['category']; ?></span></td>
                                <td class="money"><?php echo fmt_money($b['allocated_amount']); ?></td>
                                <td class="money red"><?php echo fmt_money($b['spent_amount']); ?></td>
                                <td class="money green"><?php echo fmt_money($rem); ?></td>
                                <td><span class="s-badge" style="background:<?php echo $sc['bg']; ?>;color:<?php echo $sc['text']; ?>;"><?php echo $b['status']; ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($budget_list)): ?>
                            <tr><td colspan="6"><div class="empty-state"><i class="fas fa-folder-open"></i><p>ยังไม่มีรายการ</p></div></td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php
            // ==================== LIST VIEW ====================
            elseif ($view === 'list'):
            ?>

            <div class="tbl-card">
                <div class="tbl-head">
                    <h2><i class="fas fa-list-alt"></i> รายการงบประมาณ ปี <?php echo $filter_year; ?></h2>
                    <div class="tbl-filters">
                        <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;">
                            <input type="hidden" name="view" value="list">
                            <input type="hidden" name="year" value="<?php echo $filter_year; ?>">
                            <select name="cat" onchange="this.form.submit()">
                                <option value="">ทุกหมวด</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo $c; ?>" <?php echo $filter_category === $c ? 'selected' : ''; ?>><?php echo $c; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="status" onchange="this.form.submit()">
                                <option value="">ทุกสถานะ</option>
                                <?php foreach ($statuses as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo $filter_status === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                        <a href="?view=add" class="btn-navy" style="font-size:12px;padding:8px 16px;"><i class="fas fa-plus"></i> เพิ่มรายการ</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="bm-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>รายการ</th>
                                <th>หมวด</th>
                                <th style="text-align:right;">จัดสรร (บาท)</th>
                                <th style="text-align:right;">เบิกจ่าย (บาท)</th>
                                <th style="text-align:right;">คงเหลือ (บาท)</th>
                                <th>% ใช้</th>
                                <th>สถานะ</th>
                                <th style="text-align:center;">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n=0; foreach ($budget_list as $b): $n++;
                                $rem = $b['allocated_amount'] - $b['spent_amount'];
                                $pct = $b['allocated_amount'] > 0 ? round(($b['spent_amount'] / $b['allocated_amount']) * 100, 1) : 0;
                                $sc = $status_colors[$b['status']] ?? ['bg'=>'#E5E7EB','text'=>'#374151'];
                                $cc = $cat_colors[$b['category']] ?? ['bg'=>'#6B7280','light'=>'#F3F4F6'];
                            ?>
                            <tr>
                                <td style="color:var(--text-sec);"><?php echo $n; ?></td>
                                <td>
                                    <strong style="color:var(--text);"><?php echo htmlspecialchars($b['budget_name']); ?></strong>
                                    <?php if ($b['department'] && $b['department'] !== 'คณะนิติศาสตร์'): ?>
                                        <br><small style="color:var(--text-sec);"><?php echo htmlspecialchars($b['department']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="c-badge" style="background:<?php echo $cc['light']; ?>;color:<?php echo $cc['bg']; ?>;"><?php echo $b['category']; ?></span></td>
                                <td class="money"><?php echo fmt_money($b['allocated_amount']); ?></td>
                                <td class="money red"><?php echo fmt_money($b['spent_amount']); ?></td>
                                <td class="money green"><?php echo fmt_money($rem); ?></td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:6px;">
                                        <div style="width:50px;height:6px;background:#E5E7EB;border-radius:6px;overflow:hidden;">
                                            <div style="width:<?php echo min($pct,100); ?>%;height:100%;background:<?php echo $pct > 80 ? '#EF4444' : ($pct > 50 ? '#F59E0B' : '#10B981'); ?>;border-radius:6px;"></div>
                                        </div>
                                        <span style="font-size:11px;color:var(--text-sec);"><?php echo $pct; ?>%</span>
                                    </div>
                                </td>
                                <td><span class="s-badge" style="background:<?php echo $sc['bg']; ?>;color:<?php echo $sc['text']; ?>;"><?php echo $b['status']; ?></span></td>
                                <td>
                                    <div style="display:flex;gap:4px;justify-content:center;">
                                        <a href="?view=transactions&bid=<?php echo $b['id']; ?>" class="a-btn a-tx" title="รายการเบิกจ่าย"><i class="fas fa-receipt"></i></a>
                                        <a href="?view=edit&id=<?php echo $b['id']; ?>" class="a-btn a-edit" title="แก้ไข"><i class="fas fa-pen"></i></a>
                                        <a href="?view=list&year=<?php echo $filter_year; ?>&delete_budget=<?php echo $b['id']; ?>" class="a-btn a-del" title="ลบ" onclick="return confirm('ลบรายการนี้? รายการเบิกจ่ายทั้งหมดจะถูกลบด้วย')"><i class="fas fa-trash-alt"></i></a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($budget_list)): ?>
                            <tr><td colspan="9"><div class="empty-state"><i class="fas fa-folder-open"></i><p>ไม่พบรายการงบประมาณ</p></div></td></tr>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($budget_list)): ?>
                        <tfoot>
                            <tr style="background:#F8FAFC;font-weight:700;">
                                <td colspan="3" style="text-align:right;font-size:13px;color:var(--navy);">รวมทั้งหมด</td>
                                <td class="money" style="font-size:13px;"><?php echo fmt_money(array_sum(array_column($budget_list, 'allocated_amount'))); ?></td>
                                <td class="money red" style="font-size:13px;"><?php echo fmt_money(array_sum(array_column($budget_list, 'spent_amount'))); ?></td>
                                <td class="money green" style="font-size:13px;"><?php echo fmt_money(array_sum(array_column($budget_list, 'allocated_amount')) - array_sum(array_column($budget_list, 'spent_amount'))); ?></td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <?php
            // ==================== ADD / EDIT VIEW ====================
            elseif ($view === 'add' || $view === 'edit'):
            ?>

            <div class="fm-card">
                <div class="fm-head">
                    <i class="fas fa-<?php echo $edit_budget ? 'edit' : 'plus-circle'; ?>"></i>
                    <h2><?php echo $edit_budget ? 'แก้ไขรายการงบประมาณ' : 'เพิ่มรายการงบประมาณใหม่'; ?></h2>
                </div>
                <div class="fm-body">
                    <form method="POST">
                        <?php echo CSRF::field(); ?>
                        <input type="hidden" name="action" value="save_budget">
                        <?php if ($edit_budget): ?>
                            <input type="hidden" name="budget_id" value="<?php echo $edit_budget['id']; ?>">
                        <?php endif; ?>

                        <div class="fm-section">
                            <h3 class="fm-section-title"><i class="fas fa-info-circle"></i> ข้อมูลงบประมาณ</h3>
                            <div class="fm-grid-3">
                                <div class="fg">
                                    <label>ปีงบประมาณ (พ.ศ.) <span class="req">*</span></label>
                                    <input type="number" name="fiscal_year" required min="2560" max="2600"
                                           value="<?php echo $edit_budget ? $edit_budget['fiscal_year'] : $default_fiscal_year; ?>">
                                </div>
                                <div class="fg">
                                    <label>หมวดงบประมาณ <span class="req">*</span></label>
                                    <select name="category" required>
                                        <option value="">-- เลือกหมวด --</option>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?php echo $c; ?>" <?php echo ($edit_budget && $edit_budget['category'] === $c) ? 'selected' : ''; ?>><?php echo $c; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="fg">
                                    <label>สถานะ <span class="req">*</span></label>
                                    <select name="status" required>
                                        <?php foreach ($statuses as $s): ?>
                                            <option value="<?php echo $s; ?>" <?php echo ($edit_budget && $edit_budget['status'] === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="fg">
                                <label>ชื่อรายการงบประมาณ <span class="req">*</span></label>
                                <input type="text" name="budget_name" required placeholder="เช่น ค่าใช้จ่ายในการจัดการเรียนการสอน"
                                       value="<?php echo $edit_budget ? htmlspecialchars($edit_budget['budget_name']) : ''; ?>">
                            </div>
                            <div class="fm-grid-2">
                                <div class="fg">
                                    <label>หน่วยงาน / โครงการ</label>
                                    <input type="text" name="department" placeholder="คณะนิติศาสตร์"
                                           value="<?php echo $edit_budget ? htmlspecialchars($edit_budget['department']) : 'คณะนิติศาสตร์'; ?>">
                                </div>
                                <div class="fg">
                                    <label>งบประมาณที่ได้รับจัดสรร (บาท) <span class="req">*</span></label>
                                    <input type="number" name="allocated_amount" required step="0.01" min="0" placeholder="0.00"
                                           value="<?php echo $edit_budget ? $edit_budget['allocated_amount'] : ''; ?>">
                                </div>
                            </div>
                            <div class="fg">
                                <label>รายละเอียด</label>
                                <textarea name="description" placeholder="รายละเอียดเพิ่มเติม"><?php echo $edit_budget ? htmlspecialchars($edit_budget['description']) : ''; ?></textarea>
                            </div>
                        </div>

                        <div class="fm-section">
                            <h3 class="fm-section-title"><i class="fas fa-calendar-alt"></i> กำหนดการและการอนุมัติ</h3>
                            <div class="fm-grid-3">
                                <div class="fg">
                                    <label>วันที่เริ่มต้น</label>
                                    <input type="date" name="start_date" value="<?php echo $edit_budget ? $edit_budget['start_date'] : ''; ?>">
                                </div>
                                <div class="fg">
                                    <label>วันที่สิ้นสุด</label>
                                    <input type="date" name="end_date" value="<?php echo $edit_budget ? $edit_budget['end_date'] : ''; ?>">
                                </div>
                                <div class="fg">
                                    <label>วันที่อนุมัติ</label>
                                    <input type="date" name="approved_date" value="<?php echo $edit_budget ? $edit_budget['approved_date'] : ''; ?>">
                                </div>
                            </div>
                            <div class="fm-grid-2">
                                <div class="fg">
                                    <label>ผู้อนุมัติ</label>
                                    <input type="text" name="approved_by" placeholder="ชื่อผู้อนุมัติ"
                                           value="<?php echo $edit_budget ? htmlspecialchars($edit_budget['approved_by']) : ''; ?>">
                                </div>
                                <div class="fg">
                                    <label>หมายเหตุ</label>
                                    <input type="text" name="notes" placeholder="หมายเหตุเพิ่มเติม"
                                           value="<?php echo $edit_budget ? htmlspecialchars($edit_budget['notes']) : ''; ?>">
                                </div>
                            </div>
                        </div>

                        <div class="fm-actions">
                            <button type="submit" class="btn-gold"><i class="fas fa-save"></i> <?php echo $edit_budget ? 'บันทึกการแก้ไข' : 'บันทึกรายการ'; ?></button>
                            <a href="?view=list&year=<?php echo $filter_year; ?>" class="btn-ghost"><i class="fas fa-times"></i> ยกเลิก</a>
                        </div>
                    </form>
                </div>
            </div>

            <?php
            // ==================== TRANSACTIONS VIEW ====================
            elseif ($view === 'transactions' && $tx_budget):
                $tx_remaining = $tx_budget['allocated_amount'] - $tx_budget['spent_amount'];
                $tx_pct = $tx_budget['allocated_amount'] > 0 ? round(($tx_budget['spent_amount'] / $tx_budget['allocated_amount']) * 100, 1) : 0;
                $sc = $status_colors[$tx_budget['status']] ?? ['bg'=>'#E5E7EB','text'=>'#374151'];
                $cc = $cat_colors[$tx_budget['category']] ?? ['bg'=>'#6B7280','light'=>'#F3F4F6'];
            ?>

            <!-- Budget Info Header -->
            <div class="tx-header">
                <div class="tx-header-info">
                    <h3><?php echo htmlspecialchars($tx_budget['budget_name']); ?></h3>
                    <p>
                        <span class="c-badge" style="background:<?php echo $cc['light']; ?>;color:<?php echo $cc['bg']; ?>;"><?php echo $tx_budget['category']; ?></span>
                        <span class="s-badge" style="background:<?php echo $sc['bg']; ?>;color:<?php echo $sc['text']; ?>;margin-left:6px;"><?php echo $tx_budget['status']; ?></span>
                        &nbsp; ปีงบประมาณ <?php echo $tx_budget['fiscal_year']; ?>
                    </p>
                </div>
                <div class="tx-stat">
                    <div class="num" style="color:var(--navy);"><?php echo fmt_money($tx_budget['allocated_amount']); ?></div>
                    <div class="lbl">จัดสรร (บาท)</div>
                </div>
                <div class="tx-stat">
                    <div class="num" style="color:#D97706;"><?php echo fmt_money($tx_budget['spent_amount']); ?></div>
                    <div class="lbl">เบิกจ่าย (บาท)</div>
                </div>
                <div class="tx-stat">
                    <div class="num" style="color:<?php echo $tx_remaining >= 0 ? '#059669' : '#DC2626'; ?>;"><?php echo fmt_money($tx_remaining); ?></div>
                    <div class="lbl">คงเหลือ (บาท)</div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 380px;gap:24px;align-items:start;">
                <!-- Transaction List -->
                <div class="tbl-card" style="margin-bottom:0;">
                    <div class="tbl-head">
                        <h2><i class="fas fa-receipt"></i> รายการเบิกจ่าย (<?php echo count($tx_list); ?>)</h2>
                        <a href="?view=list&year=<?php echo $tx_budget['fiscal_year']; ?>" class="btn-ghost" style="font-size:12px;padding:7px 14px;"><i class="fas fa-arrow-left"></i> กลับ</a>
                    </div>
                    <div class="table-responsive">
                        <table class="bm-table">
                            <thead><tr><th>วันที่</th><th>รายละเอียด</th><th>ประเภท</th><th>เลขอ้างอิง</th><th style="text-align:right;">จำนวน (บาท)</th><th style="text-align:center;">ลบ</th></tr></thead>
                            <tbody>
                                <?php foreach ($tx_list as $tx):
                                    $tx_color = $tx['transaction_type'] === 'เบิกจ่าย' ? '#DC2626' : ($tx['transaction_type'] === 'คืนงบ' ? '#059669' : '#D97706');
                                ?>
                                <tr>
                                    <td style="white-space:nowrap;font-size:12px;"><?php echo format_thai_date($tx['transaction_date'], 'short'); ?></td>
                                    <td>
                                        <strong style="font-size:13px;"><?php echo htmlspecialchars($tx['description']); ?></strong>
                                        <?php if ($tx['vendor']): ?><br><small style="color:var(--text-sec);"><?php echo htmlspecialchars($tx['vendor']); ?></small><?php endif; ?>
                                    </td>
                                    <td><span class="s-badge" style="background:<?php echo $tx['transaction_type'] === 'เบิกจ่าย' ? '#FEE2E2' : '#D1FAE5'; ?>;color:<?php echo $tx_color; ?>;"><?php echo $tx['transaction_type']; ?></span></td>
                                    <td style="font-size:12px;color:var(--text-sec);"><?php echo $tx['reference_no'] ?: '-'; ?></td>
                                    <td class="money" style="color:<?php echo $tx_color; ?>;"><?php echo ($tx['transaction_type'] === 'เบิกจ่าย' ? '-' : '+') . fmt_money($tx['amount']); ?></td>
                                    <td style="text-align:center;">
                                        <a href="?view=transactions&bid=<?php echo $tx_budget['id']; ?>&delete_tx=<?php echo $tx['id']; ?>" class="a-btn a-del" onclick="return confirm('ลบรายการนี้?')" title="ลบ"><i class="fas fa-times"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($tx_list)): ?>
                                <tr><td colspan="6"><div class="empty-state" style="padding:30px;"><i class="fas fa-receipt"></i><p>ยังไม่มีรายการเบิกจ่าย</p></div></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Add Transaction Form -->
                <div class="fm-card" style="margin-bottom:0;">
                    <div class="fm-head" style="padding:16px 22px;">
                        <i class="fas fa-plus-circle"></i>
                        <h2 style="font-size:15px;">บันทึกรายการเบิกจ่าย</h2>
                    </div>
                    <div class="fm-body" style="padding:22px;">
                        <form method="POST">
                            <?php echo CSRF::field(); ?>
                            <input type="hidden" name="action" value="save_transaction">
                            <input type="hidden" name="budget_id" value="<?php echo $tx_budget['id']; ?>">

                            <div class="fg">
                                <label>ประเภทรายการ <span class="req">*</span></label>
                                <select name="transaction_type" required>
                                    <?php foreach ($tx_types as $t): ?>
                                        <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="fg">
                                <label>จำนวนเงิน (บาท) <span class="req">*</span></label>
                                <input type="number" name="amount" required step="0.01" min="0.01" placeholder="0.00">
                            </div>
                            <div class="fg">
                                <label>รายละเอียด <span class="req">*</span></label>
                                <input type="text" name="tx_description" required placeholder="เช่น จัดซื้อวัสดุสำนักงาน">
                            </div>
                            <div class="fg">
                                <label>วันที่ทำรายการ <span class="req">*</span></label>
                                <input type="date" name="transaction_date" required value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="fg">
                                <label>เลขที่เอกสารอ้างอิง</label>
                                <input type="text" name="reference_no" placeholder="เช่น PO-2569-001">
                            </div>
                            <div class="fg">
                                <label>ผู้รับเงิน / บริษัท</label>
                                <input type="text" name="vendor" placeholder="ชื่อผู้รับเงิน">
                            </div>

                            <button type="submit" class="btn-gold" style="width:100%;justify-content:center;margin-top:8px;">
                                <i class="fas fa-save"></i> บันทึกรายการ
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <?php
            // ==================== COMPARISON REPORT VIEW ====================
            elseif ($view === 'report'):
            ?>

            <!-- Department Filter -->
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:24px;flex-wrap:wrap;">
                <span style="font-size:14px;font-weight:600;color:var(--navy);display:flex;align-items:center;gap:8px;"><i class="fas fa-filter" style="color:var(--gold);"></i> กรองตามหน่วยงาน:</span>
                <form method="GET" style="display:flex;gap:8px;align-items:center;">
                    <input type="hidden" name="view" value="report">
                    <input type="hidden" name="year" value="<?php echo $filter_year; ?>">
                    <select name="dept" onchange="this.form.submit()" style="padding:9px 36px 9px 14px;border:1.5px solid var(--border);border-radius:8px;font-family:inherit;font-size:13px;color:var(--text);appearance:none;-webkit-appearance:none;background:white url(&quot;data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E&quot;) no-repeat right 10px center;outline:none;cursor:pointer;min-width:220px;">
                        <option value="0">ทุกหน่วยงาน (รวม)</option>
                        <?php foreach ($dept_list as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $report_dept == $d['id'] ? 'selected' : ''; ?>><?php echo $d['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <!-- Report Header -->
            <div style="background:linear-gradient(135deg,var(--navy),var(--navy-light));border-radius:var(--radius-lg);padding:28px 32px;margin-bottom:28px;color:#fff;">
                <div style="display:flex;align-items:center;gap:14px;margin-bottom:10px;">
                    <div style="width:48px;height:48px;background:rgba(200,169,81,.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;color:var(--gold);">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <div>
                        <h2 style="font-size:20px;font-weight:700;margin:0;">รายงานเปรียบเทียบงบประมาณ รายรับ-รายจ่าย</h2>
                        <p style="font-size:13px;margin:4px 0 0;opacity:.7;">แยกตามประเภทงบประมาณ ย้อนหลัง <?php echo $report_years_back; ?> ปี (พ.ศ. <?php echo implode(', ', $report_years); ?>)</p>
                    </div>
                </div>
                <?php if ($report_dept > 0): ?>
                    <div style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.12);padding:6px 16px;border-radius:8px;font-size:12px;margin-top:8px;">
                        <i class="fas fa-building"></i> <?php echo $dept_names_map[$report_dept] ?? 'ไม่ระบุ'; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Year-over-Year Summary Cards -->
            <div class="sum-grid" style="grid-template-columns:repeat(<?php echo count($report_years); ?>,1fr);margin-bottom:28px;">
                <?php
                $yr_colors = ['#3B82F6', '#10B981', '#F59E0B'];
                $color_idx = 0;
                foreach ($report_years as $yr):
                    $yr_data = null;
                    foreach ($report_yearly_totals as $rt) {
                        if ((int)$rt['fiscal_year'] === $yr) { $yr_data = $rt; break; }
                    }
                    $yr_allocated = $yr_data ? (float)$yr_data['total_allocated'] : 0;
                    $yr_spent = $yr_data ? (float)$yr_data['total_spent'] : 0;
                    $yr_remaining = $yr_allocated - $yr_spent;
                    $yr_pct = $yr_allocated > 0 ? round(($yr_spent / $yr_allocated) * 100, 1) : 0;
                    $c_class = ['c-blue', 'c-green', 'c-gold'][$color_idx % 3];
                ?>
                <div class="sum-card <?php echo $c_class; ?>">
                    <div class="sum-label">ปี <?php echo $yr; ?></div>
                    <div class="sum-value" style="font-size:22px;"><?php echo fmt_money($yr_allocated); ?> <small>บาท</small></div>
                    <div style="display:flex;justify-content:space-between;margin-top:8px;">
                        <div><span style="font-size:11px;color:var(--text-sec);">เบิกจ่าย</span><br><span style="font-size:14px;font-weight:600;color:#D97706;"><?php echo fmt_money($yr_spent); ?></span></div>
                        <div style="text-align:right;"><span style="font-size:11px;color:var(--text-sec);">คงเหลือ</span><br><span style="font-size:14px;font-weight:600;color:<?php echo $yr_remaining >= 0 ? '#059669' : '#DC2626'; ?>;"><?php echo fmt_money($yr_remaining); ?></span></div>
                    </div>
                    <div class="prog-bar-wrap" style="margin-top:10px;">
                        <div class="prog-bar" style="width:<?php echo min($yr_pct, 100); ?>%;background:<?php echo $yr_colors[$color_idx % 3]; ?>;"></div>
                    </div>
                    <div style="text-align:right;font-size:11px;color:var(--text-sec);margin-top:4px;">ใช้ไป <?php echo $yr_pct; ?>%</div>
                </div>
                <?php $color_idx++; endforeach; ?>
            </div>

            <!-- Charts -->
            <div class="chart-grid" style="margin-bottom:28px;">
                <!-- Bar Chart: Allocated vs Spent by Year -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-chart-bar"></i> เปรียบเทียบจัดสรร vs เบิกจ่าย (รายปี)</h3>
                    <div class="chart-wrap">
                        <canvas id="chartReportYearly"></canvas>
                    </div>
                </div>
                <!-- Grouped Bar: Expenditure by Category across Years -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-layer-group"></i> รายจ่ายตามหมวดงบ (เปรียบเทียบรายปี)</h3>
                    <div class="chart-wrap">
                        <canvas id="chartReportCategory"></canvas>
                    </div>
                </div>
            </div>

            <div class="chart-grid" style="margin-bottom:28px;">
                <!-- Stacked Bar: Category breakdown per year -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-chart-area"></i> สัดส่วนหมวดงบแต่ละปี (Stacked)</h3>
                    <div class="chart-wrap">
                        <canvas id="chartReportStacked"></canvas>
                    </div>
                </div>
                <!-- Utilization Rate Line -->
                <div class="chart-card">
                    <h3 class="chart-card-title"><i class="fas fa-percentage"></i> อัตราการใช้จ่ายงบประมาณ (%)</h3>
                    <div class="chart-wrap">
                        <canvas id="chartReportUtilization"></canvas>
                    </div>
                </div>
            </div>

            <!-- Detail Table -->
            <div class="tbl-card">
                <div class="tbl-head">
                    <h2><i class="fas fa-table"></i> ตารางเปรียบเทียบรายละเอียด</h2>
                </div>
                <div class="table-responsive">
                    <table class="bm-table">
                        <thead>
                            <tr>
                                <th>หมวดงบประมาณ</th>
                                <?php foreach ($report_years as $yr): ?>
                                    <th style="text-align:right;" colspan="2">ปี <?php echo $yr; ?></th>
                                <?php endforeach; ?>
                            </tr>
                            <tr style="background:#F1F5F9;">
                                <th></th>
                                <?php foreach ($report_years as $yr): ?>
                                    <th style="text-align:right;font-size:10px;color:var(--text-sec);text-transform:none;letter-spacing:0;">จัดสรร</th>
                                    <th style="text-align:right;font-size:10px;color:var(--text-sec);text-transform:none;letter-spacing:0;">เบิกจ่าย</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            // Build data structure: category => year => {allocated, spent}
                            $cat_year_data = [];
                            foreach ($report_expenditure as $re) {
                                $cat_year_data[$re['category']][(int)$re['fiscal_year']] = [
                                    'allocated' => (float)$re['allocated'],
                                    'spent' => (float)$re['spent']
                                ];
                            }

                            $grand_totals = [];
                            foreach ($report_years as $yr) {
                                $grand_totals[$yr] = ['allocated' => 0, 'spent' => 0];
                            }

                            foreach ($categories as $cat):
                                $cc = $cat_colors[$cat] ?? ['bg' => '#6B7280', 'light' => '#F3F4F6'];
                            ?>
                            <tr>
                                <td>
                                    <span class="c-badge" style="background:<?php echo $cc['light']; ?>;color:<?php echo $cc['bg']; ?>;">
                                        <?php echo $cat; ?>
                                    </span>
                                </td>
                                <?php foreach ($report_years as $yr):
                                    $d = $cat_year_data[$cat][$yr] ?? ['allocated' => 0, 'spent' => 0];
                                    $grand_totals[$yr]['allocated'] += $d['allocated'];
                                    $grand_totals[$yr]['spent'] += $d['spent'];
                                ?>
                                    <td class="money"><?php echo fmt_money($d['allocated']); ?></td>
                                    <td class="money red"><?php echo fmt_money($d['spent']); ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#F8FAFC;font-weight:700;">
                                <td style="text-align:right;font-size:13px;color:var(--navy);">รวมทั้งหมด</td>
                                <?php foreach ($report_years as $yr): ?>
                                    <td class="money" style="font-size:13px;"><?php echo fmt_money($grand_totals[$yr]['allocated']); ?></td>
                                    <td class="money red" style="font-size:13px;"><?php echo fmt_money($grand_totals[$yr]['spent']); ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <tr style="background:#F0FDF4;">
                                <td style="text-align:right;font-size:12px;color:#059669;font-weight:600;">คงเหลือ</td>
                                <?php foreach ($report_years as $yr):
                                    $rem_yr = $grand_totals[$yr]['allocated'] - $grand_totals[$yr]['spent'];
                                ?>
                                    <td colspan="2" class="money green" style="font-size:13px;font-weight:700;"><?php echo fmt_money($rem_yr); ?> บาท</td>
                                <?php endforeach; ?>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <?php endif; ?>

        </main>
    </div>
    <?php if ($view === 'dashboard'): ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Shared font config
        Chart.defaults.font.family = "'Prompt', 'Sarabun', sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#6B7280';

        // ===== 1. Category Doughnut Chart =====
        <?php
        $doughnut_labels = [];
        $doughnut_data = [];
        $doughnut_colors = [];
        foreach ($cat_summary as $cs) {
            $doughnut_labels[] = $cs['category'];
            $doughnut_data[] = $cs['allocated'];
            $c = $cat_colors[$cs['category']] ?? ['bg' => '#6B7280'];
            $doughnut_colors[] = $c['bg'];
        }
        ?>
        new Chart(document.getElementById('chartCatDoughnut'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($doughnut_labels, JSON_UNESCAPED_UNICODE); ?>,
                datasets: [{
                    data: <?php echo json_encode($doughnut_data); ?>,
                    backgroundColor: <?php echo json_encode($doughnut_colors); ?>,
                    borderWidth: 2,
                    borderColor: '#fff',
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                cutout: '55%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 16,
                            usePointStyle: true,
                            pointStyleWidth: 10,
                            font: { size: 11, weight: '500' }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                let val = ctx.raw.toLocaleString('th-TH', {minimumFractionDigits: 2});
                                let pct = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                pct = pct > 0 ? ((ctx.raw / pct) * 100).toFixed(1) : 0;
                                return ctx.label + ': ' + val + ' บาท (' + pct + '%)';
                            }
                        }
                    }
                }
            }
        });

        // ===== 2. Allocated vs Spent Bar Chart =====
        <?php
        $bar_labels = [];
        $bar_allocated = [];
        $bar_spent = [];
        foreach ($cat_summary as $cs) {
            $bar_labels[] = mb_substr($cs['category'], 0, 12);
            $bar_allocated[] = $cs['allocated'];
            $bar_spent[] = $cs['spent'];
        }
        ?>
        new Chart(document.getElementById('chartAllocSpent'), {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($bar_labels, JSON_UNESCAPED_UNICODE); ?>,
                datasets: [
                    {
                        label: 'จัดสรร',
                        data: <?php echo json_encode($bar_allocated); ?>,
                        backgroundColor: 'rgba(27, 42, 74, 0.8)',
                        borderColor: '#1B2A4A',
                        borderWidth: 1,
                        borderRadius: 6,
                        barPercentage: 0.7
                    },
                    {
                        label: 'เบิกจ่าย',
                        data: <?php echo json_encode($bar_spent); ?>,
                        backgroundColor: 'rgba(200, 169, 81, 0.8)',
                        borderColor: '#C8A951',
                        borderWidth: 1,
                        borderRadius: 6,
                        barPercentage: 0.7
                    }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 } }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: {
                            callback: function(v) {
                                if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M';
                                if (v >= 1000) return (v / 1000).toFixed(0) + 'K';
                                return v;
                            }
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { usePointStyle: true, pointStyleWidth: 10, padding: 16, font: { size: 11 } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                return ctx.dataset.label + ': ' + ctx.raw.toLocaleString('th-TH', {minimumFractionDigits: 2}) + ' บาท';
                            }
                        }
                    }
                }
            }
        });

        // ===== 3. Monthly Spending Line Chart =====
        <?php
        $monthly_labels = [];
        $monthly_data = [];
        foreach ($monthly_spending as $ms) {
            $m = (int)$ms['month_num'];
            $monthly_labels[] = $thai_months_short[$m] . ' ' . ($ms['yr'] + 543);
            $monthly_data[] = (float)$ms['total_spent'];
        }
        ?>
        new Chart(document.getElementById('chartMonthly'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode($monthly_labels, JSON_UNESCAPED_UNICODE); ?>,
                datasets: [{
                    label: 'ยอดเบิกจ่าย',
                    data: <?php echo json_encode($monthly_data); ?>,
                    borderColor: '#C8A951',
                    backgroundColor: 'rgba(200, 169, 81, 0.1)',
                    borderWidth: 3,
                    pointBackgroundColor: '#C8A951',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    fill: true,
                    tension: 0.35
                }]
            },
            options: {
                responsive: true,
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 } }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: {
                            callback: function(v) {
                                if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M';
                                if (v >= 1000) return (v / 1000).toFixed(0) + 'K';
                                return v;
                            }
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                return 'เบิกจ่าย: ' + ctx.raw.toLocaleString('th-TH', {minimumFractionDigits: 2}) + ' บาท';
                            }
                        }
                    }
                }
            }
        });

        // ===== 4. Status Doughnut Chart =====
        <?php
        $status_labels = [];
        $status_data = [];
        $status_chart_colors = [];
        $status_bg_map = [
            'รออนุมัติ' => '#F59E0B',
            'อนุมัติ' => '#3B82F6',
            'กำลังดำเนินการ' => '#10B981',
            'เสร็จสิ้น' => '#6B7280',
            'ยกเลิก' => '#EF4444',
        ];
        foreach ($status_summary as $ss) {
            $status_labels[] = $ss['status'];
            $status_data[] = (int)$ss['cnt'];
            $status_chart_colors[] = $status_bg_map[$ss['status']] ?? '#9CA3AF';
        }
        ?>
        new Chart(document.getElementById('chartStatus'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($status_labels, JSON_UNESCAPED_UNICODE); ?>,
                datasets: [{
                    data: <?php echo json_encode($status_data); ?>,
                    backgroundColor: <?php echo json_encode($status_chart_colors); ?>,
                    borderWidth: 2,
                    borderColor: '#fff',
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                cutout: '55%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 16,
                            usePointStyle: true,
                            pointStyleWidth: 10,
                            font: { size: 11, weight: '500' }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(ctx) {
                                let total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                let pct = total > 0 ? ((ctx.raw / total) * 100).toFixed(1) : 0;
                                return ctx.label + ': ' + ctx.raw + ' รายการ (' + pct + '%)';
                            }
                        }
                    }
                }
            }
        });
    });
    </script>
    <?php endif; ?>

    <?php if ($view === 'report'): ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        Chart.defaults.font.family = "'Prompt', 'Sarabun', sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#6B7280';

        // Color palette
        const yearColors = {
            bg: ['rgba(27,42,74,0.85)', 'rgba(200,169,81,0.85)', 'rgba(16,185,129,0.85)'],
            border: ['#1B2A4A', '#C8A951', '#10B981'],
            bgLight: ['rgba(27,42,74,0.15)', 'rgba(200,169,81,0.15)', 'rgba(16,185,129,0.15)'],
            spent: ['rgba(239,68,68,0.8)', 'rgba(245,158,11,0.8)', 'rgba(59,130,246,0.8)'],
            spentBorder: ['#EF4444', '#F59E0B', '#3B82F6']
        };

        const catBarColors = [
            '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6', '#EF4444',
            '#06B6D4', '#F97316', '#EC4899'
        ];

        const fmtMoney = (v) => v.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const fmtShort = (v) => {
            if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M';
            if (v >= 1000) return (v / 1000).toFixed(0) + 'K';
            return v;
        };

        // --- Data from PHP ---
        <?php
        $rpt_year_labels = [];
        $rpt_allocated_data = [];
        $rpt_spent_data = [];
        foreach ($report_years as $yr) {
            $rpt_year_labels[] = 'ปี ' . $yr;
            $found = false;
            foreach ($report_yearly_totals as $rt) {
                if ((int)$rt['fiscal_year'] === $yr) {
                    $rpt_allocated_data[] = (float)$rt['total_allocated'];
                    $rpt_spent_data[] = (float)$rt['total_spent'];
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $rpt_allocated_data[] = 0;
                $rpt_spent_data[] = 0;
            }
        }

        // Category data per year
        $rpt_cat_labels = $categories;
        $rpt_cat_datasets = []; // year => [values per category]
        foreach ($report_years as $yr) {
            $dataset = [];
            foreach ($categories as $cat) {
                $dataset[] = $cat_year_data[$cat][$yr]['spent'] ?? 0;
            }
            $rpt_cat_datasets[$yr] = $dataset;
        }

        // Stacked data: category => [values per year]
        $rpt_stacked_datasets = [];
        foreach ($categories as $idx => $cat) {
            $vals = [];
            foreach ($report_years as $yr) {
                $vals[] = $cat_year_data[$cat][$yr]['allocated'] ?? 0;
            }
            $rpt_stacked_datasets[] = [
                'label' => $cat,
                'data' => $vals,
                'color' => $cat_colors[$cat]['bg'] ?? '#6B7280'
            ];
        }

        // Utilization rate per year
        $rpt_util_data = [];
        foreach ($report_years as $yr) {
            $a = 0; $s = 0;
            foreach ($report_yearly_totals as $rt) {
                if ((int)$rt['fiscal_year'] === $yr) {
                    $a = (float)$rt['total_allocated'];
                    $s = (float)$rt['total_spent'];
                    break;
                }
            }
            $rpt_util_data[] = $a > 0 ? round(($s / $a) * 100, 1) : 0;
        }
        ?>

        const yearLabels = <?php echo json_encode($rpt_year_labels, JSON_UNESCAPED_UNICODE); ?>;
        const allocatedData = <?php echo json_encode($rpt_allocated_data); ?>;
        const spentData = <?php echo json_encode($rpt_spent_data); ?>;

        // ===== Chart 1: Allocated vs Spent by Year =====
        new Chart(document.getElementById('chartReportYearly'), {
            type: 'bar',
            data: {
                labels: yearLabels,
                datasets: [
                    {
                        label: 'งบจัดสรร',
                        data: allocatedData,
                        backgroundColor: yearColors.bg.slice(0, yearLabels.length),
                        borderColor: yearColors.border.slice(0, yearLabels.length),
                        borderWidth: 1,
                        borderRadius: 8,
                        barPercentage: 0.6
                    },
                    {
                        label: 'เบิกจ่ายจริง',
                        data: spentData,
                        backgroundColor: yearColors.spent.slice(0, yearLabels.length),
                        borderColor: yearColors.spentBorder.slice(0, yearLabels.length),
                        borderWidth: 1,
                        borderRadius: 8,
                        barPercentage: 0.6
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: { intersect: false, mode: 'index' },
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: { callback: fmtShort }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + fmtMoney(ctx.raw) + ' บาท'
                        }
                    }
                }
            }
        });

        // ===== Chart 2: Category Comparison across Years =====
        const catLabels = <?php echo json_encode($rpt_cat_labels, JSON_UNESCAPED_UNICODE); ?>;
        const catDatasets = [
            <?php $ci = 0; foreach ($report_years as $yr): ?>
            {
                label: 'ปี <?php echo $yr; ?>',
                data: <?php echo json_encode($rpt_cat_datasets[$yr]); ?>,
                backgroundColor: yearColors.bg[<?php echo $ci; ?>],
                borderColor: yearColors.border[<?php echo $ci; ?>],
                borderWidth: 1,
                borderRadius: 6,
                barPercentage: 0.75
            },
            <?php $ci++; endforeach; ?>
        ];

        new Chart(document.getElementById('chartReportCategory'), {
            type: 'bar',
            data: { labels: catLabels, datasets: catDatasets },
            options: {
                responsive: true,
                interaction: { intersect: false, mode: 'index' },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 }, maxRotation: 30 }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: { callback: fmtShort }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + fmtMoney(ctx.raw) + ' บาท'
                        }
                    }
                }
            }
        });

        // ===== Chart 3: Stacked Bar (Category breakdown per year) =====
        const stackedDatasets = [
            <?php foreach ($rpt_stacked_datasets as $sd): ?>
            {
                label: '<?php echo $sd['label']; ?>',
                data: <?php echo json_encode($sd['data']); ?>,
                backgroundColor: '<?php echo $sd['color']; ?>',
                borderWidth: 0,
                borderRadius: 2
            },
            <?php endforeach; ?>
        ];

        new Chart(document.getElementById('chartReportStacked'), {
            type: 'bar',
            data: { labels: yearLabels, datasets: stackedDatasets },
            options: {
                responsive: true,
                scales: {
                    x: { stacked: true, grid: { display: false } },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: { callback: fmtShort }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 16,
                            usePointStyle: true,
                            pointStyleWidth: 10,
                            font: { size: 11, weight: '500' }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => ctx.dataset.label + ': ' + fmtMoney(ctx.raw) + ' บาท'
                        }
                    }
                }
            }
        });

        // ===== Chart 4: Utilization Rate Line =====
        const utilData = <?php echo json_encode($rpt_util_data); ?>;

        new Chart(document.getElementById('chartReportUtilization'), {
            type: 'line',
            data: {
                labels: yearLabels,
                datasets: [{
                    label: 'อัตราใช้จ่าย (%)',
                    data: utilData,
                    borderColor: '#C8A951',
                    backgroundColor: 'rgba(200,169,81,0.15)',
                    borderWidth: 3,
                    pointBackgroundColor: '#C8A951',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 3,
                    pointRadius: 7,
                    pointHoverRadius: 10,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        max: 100,
                        grid: { color: 'rgba(0,0,0,0.04)' },
                        ticks: { callback: (v) => v + '%' }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => 'อัตราใช้จ่าย: ' + ctx.raw + '%'
                        }
                    }
                }
            }
        });
    });
    </script>
    <?php endif; ?>
</body>
</html>
