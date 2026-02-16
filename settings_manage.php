<?php
/**
 * Settings Management Page - ตั้งค่าเว็บไซต์
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'ตั้งค่าเว็บไซต์';
$success_message = '';
$error_message = '';
$user = Auth::user();

// Setting groups definition
$setting_groups = [
    'general' => [
        'label' => 'ข้อมูลทั่วไป',
        'icon'  => 'fas fa-globe',
        'fields' => [
            'site_name'    => ['label' => 'ชื่อเว็บไซต์ (ภาษาไทย)', 'type' => 'text', 'placeholder' => 'คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต'],
            'site_name_en' => ['label' => 'ชื่อเว็บไซต์ (English)', 'type' => 'text', 'placeholder' => 'Faculty of Law, Suan Dusit University'],
            'site_description' => ['label' => 'คำอธิบายเว็บไซต์', 'type' => 'textarea', 'placeholder' => 'คำอธิบายสั้นๆ เกี่ยวกับเว็บไซต์'],
            'site_keywords' => ['label' => 'คำสำคัญ (SEO Keywords)', 'type' => 'text', 'placeholder' => 'นิติศาสตร์, สวนดุสิต, กฎหมาย'],
        ]
    ],
    'contact' => [
        'label' => 'ข้อมูลติดต่อ',
        'icon'  => 'fas fa-address-card',
        'fields' => [
            'site_email'   => ['label' => 'อีเมล', 'type' => 'email', 'placeholder' => 'law@dusit.ac.th'],
            'site_phone'   => ['label' => 'เบอร์โทรศัพท์', 'type' => 'text', 'placeholder' => '0-2244-5000'],
            'site_fax'     => ['label' => 'แฟกซ์', 'type' => 'text', 'placeholder' => '0-2244-5001'],
            'site_address' => ['label' => 'ที่อยู่', 'type' => 'textarea', 'placeholder' => 'ที่อยู่สำหรับแสดงบนเว็บไซต์'],
            'google_map'   => ['label' => 'Google Map Embed URL', 'type' => 'text', 'placeholder' => 'https://www.google.com/maps/embed?...'],
        ]
    ],
    'social' => [
        'label' => 'โซเชียลมีเดีย',
        'icon'  => 'fas fa-share-alt',
        'fields' => [
            'facebook_page' => ['label' => 'Facebook Page URL', 'type' => 'text', 'placeholder' => 'https://www.facebook.com/...'],
            'line_id'       => ['label' => 'LINE ID', 'type' => 'text', 'placeholder' => '@lawdusit'],
            'youtube_url'   => ['label' => 'YouTube Channel', 'type' => 'text', 'placeholder' => 'https://www.youtube.com/...'],
            'instagram_url' => ['label' => 'Instagram', 'type' => 'text', 'placeholder' => 'https://www.instagram.com/...'],
            'twitter_url'   => ['label' => 'Twitter / X', 'type' => 'text', 'placeholder' => 'https://x.com/...'],
        ]
    ],
    'footer' => [
        'label' => 'ส่วนท้ายเว็บไซต์',
        'icon'  => 'fas fa-shoe-prints',
        'fields' => [
            'footer_text'   => ['label' => 'ข้อความ Footer', 'type' => 'text', 'placeholder' => '© 2569 คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต'],
            'footer_about'  => ['label' => 'เกี่ยวกับ (Footer)', 'type' => 'textarea', 'placeholder' => 'ข้อความสั้นๆ เกี่ยวกับคณะ'],
        ]
    ],
];

// Handle Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    $count = 0;
    foreach ($setting_groups as $group_key => $group) {
        foreach ($group['fields'] as $key => $field) {
            if (isset($_POST['settings'][$key])) {
                $value = trim($_POST['settings'][$key]);

                // Check if exists
                $stmt = $conn->prepare("SELECT id FROM settings WHERE setting_key = ?");
                $stmt->bind_param("s", $key);
                $stmt->execute();
                $existing = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($existing) {
                    $stmt = $conn->prepare("UPDATE settings SET setting_value = ?, setting_group = ? WHERE setting_key = ?");
                    $stmt->bind_param("sss", $value, $group_key, $key);
                } else {
                    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $key, $value, $group_key);
                }
                $stmt->execute();
                $stmt->close();
                $count++;
            }
        }
    }
    $success_message = "บันทึกการตั้งค่าเรียบร้อยแล้ว ($count รายการ)";
}

// Fetch all current settings
$current_settings = [];
$result = $conn->query("SELECT setting_key, setting_value, setting_group FROM settings");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $current_settings[$row['setting_key']] = $row['setting_value'];
    }
}

// Active tab
$active_tab = $_GET['tab'] ?? 'general';
if (!isset($setting_groups[$active_tab])) $active_tab = 'general';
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
            --gold:#C8A951; --gold-hover:#B8963E; --gold-light:#F5EDD6;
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

        .sm-alert { padding:14px 20px; border-radius:var(--radius); margin-bottom:18px; display:flex; align-items:center; gap:10px; font-size:14px; font-weight:500; animation:slideD .35s ease; }
        @keyframes slideD { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
        .sm-alert-ok  { background:#D1FAE5; color:#065F46; border-left:4px solid #10B981; }
        .sm-alert-err { background:#FEE2E2; color:#991B1B; border-left:4px solid #EF4444; }

        /* Layout: sidebar tabs + content */
        .st-layout { display:grid; grid-template-columns:240px 1fr; gap:24px; align-items:start; }
        @media(max-width:900px) { .st-layout { grid-template-columns:1fr; } }

        /* Tab sidebar */
        .st-tabs { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; position:sticky; top:20px; }
        .st-tabs-head { padding:18px 20px; background:linear-gradient(135deg,var(--navy),var(--navy-light)); }
        .st-tabs-head h3 { color:#fff; font-size:14px; font-weight:600; margin:0; display:flex; align-items:center; gap:8px; }
        .st-tabs-head h3 i { color:var(--gold); }
        .st-tab-list { padding:8px; }
        .st-tab { display:flex; align-items:center; gap:10px; padding:12px 16px; border-radius:8px; text-decoration:none; color:var(--text-sec); font-size:13px; font-weight:500; transition:all var(--transition); margin-bottom:2px; }
        .st-tab i { width:18px; text-align:center; font-size:14px; }
        .st-tab:hover { background:#F0F4FF; color:var(--navy); }
        .st-tab.active { background:rgba(200,169,81,.12); color:var(--navy); font-weight:600; }
        .st-tab.active i { color:var(--gold); }

        /* Content area */
        .fm-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:24px; }
        .fm-head { background:linear-gradient(135deg,var(--navy),var(--navy-light)); padding:20px 28px; display:flex; align-items:center; gap:12px; }
        .fm-head i { font-size:18px; color:var(--gold); }
        .fm-head h2 { color:#fff; font-size:17px; font-weight:600; margin:0; }
        .fm-body { padding:28px; }

        .fg { margin-bottom:20px; }
        .fg label { display:block; margin-bottom:6px; font-weight:500; font-size:13px; color:var(--text); }
        .fg .fg-key { font-size:10px; font-family:monospace; color:var(--text-sec); background:#F3F4F6; padding:2px 8px; border-radius:4px; margin-left:6px; }
        .fg input,.fg textarea { width:100%; padding:11px 14px; border:1.5px solid var(--border); border-radius:8px; font-size:13px; font-family:inherit; color:var(--text); outline:none; transition:border var(--transition),box-shadow var(--transition); box-sizing:border-box; }
        .fg input:focus,.fg textarea:focus { border-color:var(--navy-light); box-shadow:0 0 0 3px rgba(44,64,112,.12); }
        .fg textarea { min-height:90px; resize:vertical; }
        .fg .fg-help { font-size:11px; color:var(--text-sec); margin-top:4px; }

        .fm-actions { display:flex; gap:10px; padding-top:22px; border-top:1px solid var(--border-light); }
        .btn-gold { display:inline-flex; align-items:center; gap:8px; padding:12px 32px; background:var(--gold); color:var(--navy-dark); border:none; border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:600; cursor:pointer; transition:all var(--transition); }
        .btn-gold:hover { background:var(--gold-hover); transform:translateY(-1px); }
        .btn-ghost { display:inline-flex; align-items:center; gap:8px; padding:12px 24px; background:transparent; color:var(--text-sec); border:1.5px solid var(--border); border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:500; cursor:pointer; text-decoration:none; transition:all var(--transition); }
        .btn-ghost:hover { background:var(--border-light); color:var(--text); }

        /* Social icons next to labels */
        .social-icon { width:28px; height:28px; border-radius:6px; display:inline-flex; align-items:center; justify-content:center; font-size:12px; color:#fff; margin-right:6px; vertical-align:middle; }
        .social-icon.fb { background:#1877F2; }
        .social-icon.line { background:#06C755; }
        .social-icon.yt { background:#FF0000; }
        .social-icon.ig { background:linear-gradient(45deg,#f09433,#e6683c,#dc2743,#cc2366,#bc1888); }
        .social-icon.tw { background:#1DA1F2; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="admin-main">
            <!-- Page Header -->
            <div class="pg-head">
                <div>
                    <h1><i class="fas fa-cog"></i> ตั้งค่าเว็บไซต์</h1>
                    <p>จัดการข้อมูลทั่วไป ข้อมูลติดต่อ และโซเชียลมีเดียของคณะนิติศาสตร์</p>
                </div>
                <div class="pg-bc">
                    <a href="dashboard.php">แดชบอร์ด</a> / ตั้งค่าเว็บไซต์
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($success_message): ?>
                <div class="sm-alert sm-alert-ok"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="sm-alert sm-alert-err"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>

            <form method="POST">
                <?php echo CSRF::field(); ?>
                <input type="hidden" name="action" value="save_settings">

                <div class="st-layout">
                    <!-- Tab Sidebar -->
                    <div class="st-tabs">
                        <div class="st-tabs-head">
                            <h3><i class="fas fa-sliders-h"></i> หมวดการตั้งค่า</h3>
                        </div>
                        <div class="st-tab-list">
                            <?php foreach ($setting_groups as $gk => $g): ?>
                                <a href="?tab=<?php echo $gk; ?>" class="st-tab <?php echo $active_tab === $gk ? 'active' : ''; ?>" onclick="event.preventDefault(); switchTab('<?php echo $gk; ?>');">
                                    <i class="<?php echo $g['icon']; ?>"></i> <?php echo $g['label']; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Content -->
                    <div class="st-content">
                        <?php foreach ($setting_groups as $gk => $g): ?>
                        <div class="fm-card settings-panel" id="panel-<?php echo $gk; ?>" style="<?php echo $active_tab !== $gk ? 'display:none;' : ''; ?>">
                            <div class="fm-head">
                                <i class="<?php echo $g['icon']; ?>"></i>
                                <h2><?php echo $g['label']; ?></h2>
                            </div>
                            <div class="fm-body">
                                <?php foreach ($g['fields'] as $key => $field):
                                    $val = $current_settings[$key] ?? '';
                                    $social_icons = [
                                        'facebook_page' => '<span class="social-icon fb"><i class="fab fa-facebook-f"></i></span>',
                                        'line_id'       => '<span class="social-icon line"><i class="fab fa-line"></i></span>',
                                        'youtube_url'   => '<span class="social-icon yt"><i class="fab fa-youtube"></i></span>',
                                        'instagram_url' => '<span class="social-icon ig"><i class="fab fa-instagram"></i></span>',
                                        'twitter_url'   => '<span class="social-icon tw"><i class="fab fa-twitter"></i></span>',
                                    ];
                                ?>
                                <div class="fg">
                                    <label>
                                        <?php echo $social_icons[$key] ?? ''; ?>
                                        <?php echo $field['label']; ?>
                                        <span class="fg-key"><?php echo $key; ?></span>
                                    </label>
                                    <?php if ($field['type'] === 'textarea'): ?>
                                        <textarea name="settings[<?php echo $key; ?>]" placeholder="<?php echo $field['placeholder'] ?? ''; ?>"><?php echo htmlspecialchars($val); ?></textarea>
                                    <?php else: ?>
                                        <input type="<?php echo $field['type']; ?>" name="settings[<?php echo $key; ?>]"
                                               value="<?php echo htmlspecialchars($val); ?>"
                                               placeholder="<?php echo $field['placeholder'] ?? ''; ?>">
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>

                                <div class="fm-actions">
                                    <button type="submit" class="btn-gold"><i class="fas fa-save"></i> บันทึกการตั้งค่า</button>
                                    <button type="reset" class="btn-ghost"><i class="fas fa-undo"></i> รีเซ็ต</button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </form>
        </main>
    </div>

    <script>
    function switchTab(tab) {
        // Hide all panels
        document.querySelectorAll('.settings-panel').forEach(p => p.style.display = 'none');
        // Show selected
        document.getElementById('panel-' + tab).style.display = '';
        // Update active tab
        document.querySelectorAll('.st-tab').forEach(t => t.classList.remove('active'));
        document.querySelector('.st-tab[onclick*="' + tab + '"]').classList.add('active');
        // Update URL without reload
        history.replaceState(null, '', '?tab=' + tab);
    }
    </script>
</body>
</html>
