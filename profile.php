<?php
/**
 * Admin Profile Page - โปรไฟล์ผู้ดูแลระบบ
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'โปรไฟล์ผู้ดูแล';
$success_message = '';
$error_message = '';
$user = Auth::user();

// Fetch fresh user data
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT * FROM admin_users WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    header('Location: logout.php');
    exit;
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $full_name = sanitize_input($_POST['full_name'] ?? '');
        $email     = sanitize_input($_POST['email'] ?? '');

        if (empty($full_name) || empty($email)) {
            $error_message = 'กรุณากรอกชื่อและอีเมลให้ครบถ้วน';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'รูปแบบอีเมลไม่ถูกต้อง';
        } else {
            // Check email uniqueness
            $stmt = $conn->prepare("SELECT id FROM admin_users WHERE email = ? AND id != ?");
            $stmt->bind_param("si", $email, $admin_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $error_message = 'อีเมลนี้ถูกใช้งานแล้ว';
            }
            $stmt->close();

            if (empty($error_message)) {
                $stmt = $conn->prepare("UPDATE admin_users SET full_name = ?, email = ? WHERE id = ?");
                $stmt->bind_param("ssi", $full_name, $email, $admin_id);
                if ($stmt->execute()) {
                    $_SESSION['admin_fullname'] = $full_name;
                    $admin['full_name'] = $full_name;
                    $admin['email'] = $email;
                    $success_message = 'อัปเดตข้อมูลโปรไฟล์เรียบร้อยแล้ว';
                } else {
                    $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }

    if ($action === 'change_password') {
        $current_pass = $_POST['current_password'] ?? '';
        $new_pass     = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        if (empty($current_pass) || empty($new_pass) || empty($confirm_pass)) {
            $error_message = 'กรุณากรอกรหัสผ่านให้ครบทุกช่อง';
        } elseif (!password_verify($current_pass, $admin['password'])) {
            $error_message = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        } elseif (strlen($new_pass) < 6) {
            $error_message = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร';
        } elseif ($new_pass !== $confirm_pass) {
            $error_message = 'รหัสผ่านใหม่และยืนยันรหัสผ่านไม่ตรงกัน';
        } else {
            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed, $admin_id);
            if ($stmt->execute()) {
                $success_message = 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Role labels
$role_labels = [
    'super_admin' => ['label' => 'Super Admin', 'color' => '#EF4444', 'bg' => '#FEE2E2'],
    'admin'       => ['label' => 'Admin', 'color' => '#3B82F6', 'bg' => '#DBEAFE'],
    'editor'      => ['label' => 'Editor', 'color' => '#10B981', 'bg' => '#D1FAE5'],
];
$rl = $role_labels[$admin['role']] ?? ['label' => $admin['role'], 'color' => '#6B7280', 'bg' => '#F3F4F6'];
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
    <style>
        :root {
            --navy:#1B2A4A; --navy-light:#2C4070; --navy-dark:#111D35;
            --gold:#C8A951; --gold-hover:#B8963E;
            --bg:#F3F4F6; --white:#FFFFFF; --text:#1F2937; --text-sec:#6B7280;
            --border:#D1D5DB; --border-light:#E5E7EB;
            --radius:10px; --radius-lg:16px;
            --shadow:0 1px 3px rgba(0,0,0,.06),0 4px 16px rgba(0,0,0,.04);
            --transition:.25s ease;
        }
        body { font-family:'Prompt',sans-serif; }

        .pg-head { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; margin-bottom:24px; }
        .pg-head h1 { font-size:24px; font-weight:700; color:var(--navy); display:flex; align-items:center; gap:12px; margin:0 0 4px; }
        .pg-head h1 i { font-size:20px; background:var(--navy); color:var(--gold); width:40px; height:40px; display:inline-flex; align-items:center; justify-content:center; border-radius:var(--radius); }
        .pg-head p { color:var(--text-sec); font-size:13px; margin:0; }
        .pg-bc { font-size:12px; color:var(--text-sec); }
        .pg-bc a { color:var(--navy-light); text-decoration:none; }

        .pf-alert { padding:14px 20px; border-radius:var(--radius); margin-bottom:18px; display:flex; align-items:center; gap:10px; font-size:14px; font-weight:500; animation:slideD .35s ease; }
        @keyframes slideD { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
        .pf-alert-ok  { background:#D1FAE5; color:#065F46; border-left:4px solid #10B981; }
        .pf-alert-err { background:#FEE2E2; color:#991B1B; border-left:4px solid #EF4444; }

        .pf-grid { display:grid; grid-template-columns:320px 1fr; gap:24px; align-items:start; }
        @media(max-width:900px) { .pf-grid { grid-template-columns:1fr; } }

        /* Profile card */
        .pf-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; text-align:center; }
        .pf-card-top { background:linear-gradient(135deg,var(--navy),var(--navy-light)); padding:40px 24px 24px; position:relative; }
        .pf-avatar { width:90px; height:90px; border-radius:50%; background:linear-gradient(135deg,#2C4070,#1B2A4A); border:4px solid rgba(200,169,81,.5); display:flex; align-items:center; justify-content:center; margin:0 auto 14px; }
        .pf-avatar i { font-size:36px; color:var(--gold); }
        .pf-card-top h3 { color:#fff; font-size:18px; font-weight:600; margin:0 0 4px; }
        .pf-card-top .pf-username { color:rgba(255,255,255,.5); font-size:12px; }
        .pf-role { display:inline-block; padding:4px 16px; border-radius:20px; font-size:11px; font-weight:600; margin-top:10px; }
        .pf-card-body { padding:20px 24px; }
        .pf-info-row { display:flex; align-items:center; gap:10px; padding:12px 0; border-bottom:1px solid var(--border-light); font-size:13px; }
        .pf-info-row:last-child { border-bottom:none; }
        .pf-info-row i { width:18px; text-align:center; color:var(--border); font-size:14px; }
        .pf-info-row .lbl { color:var(--text-sec); min-width:70px; }
        .pf-info-row .val { color:var(--text); font-weight:500; flex:1; word-break:break-all; }

        /* Form cards */
        .fm-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:24px; }
        .fm-head { background:linear-gradient(135deg,var(--navy),var(--navy-light)); padding:18px 24px; display:flex; align-items:center; gap:10px; }
        .fm-head i { font-size:16px; color:var(--gold); }
        .fm-head h2 { color:#fff; font-size:15px; font-weight:600; margin:0; }
        .fm-body { padding:24px; }
        .fg { margin-bottom:18px; }
        .fg label { display:block; margin-bottom:5px; font-weight:500; font-size:12px; color:var(--text); }
        .fg label .req { color:#EF4444; }
        .fg input { width:100%; padding:10px 14px; border:1.5px solid var(--border); border-radius:8px; font-size:13px; font-family:inherit; color:var(--text); outline:none; transition:border var(--transition),box-shadow var(--transition); box-sizing:border-box; }
        .fg input:focus { border-color:var(--navy-light); box-shadow:0 0 0 3px rgba(44,64,112,.12); }
        .fg input:read-only { background:#F9FAFB; color:var(--text-sec); cursor:not-allowed; }
        .fg .fg-help { font-size:11px; color:var(--text-sec); margin-top:4px; }

        .fm-actions { padding-top:18px; border-top:1px solid var(--border-light); }
        .btn-gold { display:inline-flex; align-items:center; gap:8px; padding:10px 24px; background:var(--gold); color:var(--navy-dark); border:none; border-radius:var(--radius); font-family:inherit; font-size:13px; font-weight:600; cursor:pointer; transition:all var(--transition); }
        .btn-gold:hover { background:var(--gold-hover); transform:translateY(-1px); }

        /* Password strength */
        .pw-strength { height:4px; border-radius:4px; background:#E5E7EB; margin-top:6px; overflow:hidden; }
        .pw-strength-bar { height:100%; border-radius:4px; transition:width .3s ease, background .3s ease; width:0; }
        .pw-hint { font-size:11px; color:var(--text-sec); margin-top:4px; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="admin-main">
            <div class="pg-head">
                <div>
                    <h1><i class="fas fa-user-cog"></i> โปรไฟล์ผู้ดูแล</h1>
                    <p>จัดการข้อมูลส่วนตัวและเปลี่ยนรหัสผ่าน</p>
                </div>
                <div class="pg-bc">
                    <a href="dashboard.php">แดชบอร์ด</a> / โปรไฟล์ผู้ดูแล
                </div>
            </div>

            <?php if ($success_message): ?>
                <div class="pf-alert pf-alert-ok"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="pf-alert pf-alert-err"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="pf-grid">
                <!-- Left: Profile Card -->
                <div>
                    <div class="pf-card">
                        <div class="pf-card-top">
                            <div class="pf-avatar"><i class="fas fa-user"></i></div>
                            <h3><?php echo htmlspecialchars($admin['full_name']); ?></h3>
                            <div class="pf-username">@<?php echo htmlspecialchars($admin['username']); ?></div>
                            <span class="pf-role" style="background:<?php echo $rl['bg']; ?>;color:<?php echo $rl['color']; ?>;">
                                <?php echo $rl['label']; ?>
                            </span>
                        </div>
                        <div class="pf-card-body">
                            <div class="pf-info-row">
                                <i class="fas fa-envelope"></i>
                                <span class="lbl">อีเมล</span>
                                <span class="val"><?php echo htmlspecialchars($admin['email']); ?></span>
                            </div>
                            <div class="pf-info-row">
                                <i class="fas fa-shield-alt"></i>
                                <span class="lbl">บทบาท</span>
                                <span class="val"><?php echo $rl['label']; ?></span>
                            </div>
                            <div class="pf-info-row">
                                <i class="fas fa-clock"></i>
                                <span class="lbl">เข้าสู่ระบบ</span>
                                <span class="val"><?php echo $admin['last_login'] ? format_thai_date($admin['last_login'], 'short') : 'ไม่ทราบ'; ?></span>
                            </div>
                            <div class="pf-info-row">
                                <i class="fas fa-calendar-plus"></i>
                                <span class="lbl">สร้างเมื่อ</span>
                                <span class="val"><?php echo format_thai_date($admin['created_at'], 'short'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Edit Forms -->
                <div>
                    <!-- Update Profile -->
                    <div class="fm-card">
                        <div class="fm-head">
                            <i class="fas fa-user-edit"></i>
                            <h2>แก้ไขข้อมูลส่วนตัว</h2>
                        </div>
                        <div class="fm-body">
                            <form method="POST">
                                <?php echo CSRF::field(); ?>
                                <input type="hidden" name="action" value="update_profile">
                                <div class="fg">
                                    <label>ชื่อผู้ใช้</label>
                                    <input type="text" value="<?php echo htmlspecialchars($admin['username']); ?>" readonly>
                                    <div class="fg-help">ชื่อผู้ใช้ไม่สามารถเปลี่ยนได้</div>
                                </div>
                                <div class="fg">
                                    <label>ชื่อ-นามสกุล <span class="req">*</span></label>
                                    <input type="text" name="full_name" required
                                           value="<?php echo htmlspecialchars($admin['full_name']); ?>"
                                           placeholder="ชื่อ-นามสกุล">
                                </div>
                                <div class="fg">
                                    <label>อีเมล <span class="req">*</span></label>
                                    <input type="email" name="email" required
                                           value="<?php echo htmlspecialchars($admin['email']); ?>"
                                           placeholder="email@example.com">
                                </div>
                                <div class="fm-actions">
                                    <button type="submit" class="btn-gold"><i class="fas fa-save"></i> บันทึก</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="fm-card">
                        <div class="fm-head">
                            <i class="fas fa-lock"></i>
                            <h2>เปลี่ยนรหัสผ่าน</h2>
                        </div>
                        <div class="fm-body">
                            <form method="POST">
                                <?php echo CSRF::field(); ?>
                                <input type="hidden" name="action" value="change_password">
                                <div class="fg">
                                    <label>รหัสผ่านปัจจุบัน <span class="req">*</span></label>
                                    <input type="password" name="current_password" required placeholder="กรอกรหัสผ่านปัจจุบัน">
                                </div>
                                <div class="fg">
                                    <label>รหัสผ่านใหม่ <span class="req">*</span></label>
                                    <input type="password" name="new_password" required placeholder="อย่างน้อย 6 ตัวอักษร" id="newPass">
                                    <div class="pw-strength"><div class="pw-strength-bar" id="pwBar"></div></div>
                                    <div class="pw-hint" id="pwHint"></div>
                                </div>
                                <div class="fg">
                                    <label>ยืนยันรหัสผ่านใหม่ <span class="req">*</span></label>
                                    <input type="password" name="confirm_password" required placeholder="กรอกรหัสผ่านใหม่อีกครั้ง">
                                </div>
                                <div class="fm-actions">
                                    <button type="submit" class="btn-gold"><i class="fas fa-key"></i> เปลี่ยนรหัสผ่าน</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const pw = document.getElementById('newPass');
        const bar = document.getElementById('pwBar');
        const hint = document.getElementById('pwHint');
        if (pw) {
            pw.addEventListener('input', function() {
                const v = this.value;
                let score = 0;
                if (v.length >= 6) score++;
                if (v.length >= 10) score++;
                if (/[A-Z]/.test(v)) score++;
                if (/[0-9]/.test(v)) score++;
                if (/[^A-Za-z0-9]/.test(v)) score++;

                const levels = [
                    { w: '0%', c: '#E5E7EB', t: '' },
                    { w: '20%', c: '#EF4444', t: 'อ่อนมาก' },
                    { w: '40%', c: '#F59E0B', t: 'อ่อน' },
                    { w: '60%', c: '#F59E0B', t: 'ปานกลาง' },
                    { w: '80%', c: '#10B981', t: 'แข็งแรง' },
                    { w: '100%', c: '#059669', t: 'แข็งแรงมาก' },
                ];
                const l = levels[score] || levels[0];
                bar.style.width = l.w;
                bar.style.background = l.c;
                hint.textContent = v.length > 0 ? 'ความแข็งแรง: ' + l.t : '';
                hint.style.color = l.c;
            });
        }
    });
    </script>
</body>
</html>
