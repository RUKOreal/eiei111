<?php
/**
 * Activities Management Page - จัดการกิจกรรม
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการกิจกรรม';
$success_message = '';
$error_message = '';
$user = Auth::user();

// Handle Delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        $stmt = $conn->prepare("SELECT image FROM activities WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $activity = $result->fetch_assoc();
        $stmt->close();

        if ($activity && $activity['image'] && strpos($activity['image'], 'uploads/') === 0) {
            $image_path = '../' . $activity['image'];
            if (file_exists($image_path)) {
                @unlink($image_path);
            }
        }

        $stmt = $conn->prepare("DELETE FROM activities WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $success_message = 'ลบกิจกรรมเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการลบ';
        }
        $stmt->close();
    }
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = sanitize_input($_POST['title'] ?? '');
    $description = $_POST['description'] ?? '';
    $event_date  = $_POST['event_date'] ?? null;
    $location    = sanitize_input($_POST['location'] ?? '');
    $edit_id     = intval($_POST['edit_id'] ?? 0);

    if (empty($title)) {
        $error_message = 'กรุณากรอกชื่อกิจกรรม';
    } else {
        $image_path = null;

        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload = upload_image($_FILES['image'], 'uploads/activities/');
            if ($upload['success']) {
                $image_path = $upload['filepath'];
            } else {
                $error_message = $upload['message'];
            }
        }

        if (empty($error_message)) {
            if ($edit_id > 0) {
                // UPDATE
                if ($image_path) {
                    // Delete old image
                    $old = $conn->query("SELECT image FROM activities WHERE id = $edit_id")->fetch_assoc();
                    if ($old && $old['image'] && strpos($old['image'], 'uploads/') === 0) {
                        $old_path = '../' . $old['image'];
                        if (file_exists($old_path)) @unlink($old_path);
                    }
                    $stmt = $conn->prepare("UPDATE activities SET title=?, description=?, image=?, event_date=?, location=? WHERE id=?");
                    $stmt->bind_param("sssssi", $title, $description, $image_path, $event_date, $location, $edit_id);
                } else {
                    $stmt = $conn->prepare("UPDATE activities SET title=?, description=?, event_date=?, location=? WHERE id=?");
                    $stmt->bind_param("ssssi", $title, $description, $event_date, $location, $edit_id);
                }
                if ($stmt->execute()) {
                    $success_message = 'แก้ไขกิจกรรมเรียบร้อยแล้ว';
                } else {
                    $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                // INSERT
                $stmt = $conn->prepare("INSERT INTO activities (title, description, image, event_date, location) VALUES (?,?,?,?,?)");
                $stmt->bind_param("sssss", $title, $description, $image_path, $event_date, $location);
                if ($stmt->execute()) {
                    $success_message = 'เพิ่มกิจกรรมเรียบร้อยแล้ว';
                } else {
                    $error_message = 'เกิดข้อผิดพลาด: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// Fetch edit data
$edit_activity = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    $edit_activity = $conn->query("SELECT * FROM activities WHERE id = $eid")->fetch_assoc();
}

// Fetch all activities
$activities = $conn->query("SELECT * FROM activities ORDER BY event_date DESC, created_at DESC")->fetch_all(MYSQLI_ASSOC);
$total = count($activities);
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

        .am-alert { padding:14px 20px; border-radius:var(--radius); margin-bottom:18px; display:flex; align-items:center; gap:10px; font-size:14px; font-weight:500; animation:slideD .35s ease; }
        @keyframes slideD { from{opacity:0;transform:translateY(-8px)} to{opacity:1;transform:translateY(0)} }
        .am-alert-ok  { background:#D1FAE5; color:#065F46; border-left:4px solid #10B981; }
        .am-alert-err { background:#FEE2E2; color:#991B1B; border-left:4px solid #EF4444; }

        /* Form card */
        .fm-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:28px; }
        .fm-head { background:linear-gradient(135deg,var(--navy),var(--navy-light)); padding:20px 28px; display:flex; align-items:center; gap:12px; }
        .fm-head i { font-size:18px; color:var(--gold); }
        .fm-head h2 { color:#fff; font-size:17px; font-weight:600; margin:0; }
        .fm-head .edit-badge { margin-left:auto; background:rgba(200,169,81,.2); color:var(--gold); padding:4px 14px; border-radius:20px; font-size:12px; font-weight:600; }
        .fm-body { padding:28px; }
        .fm-grid { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
        @media(max-width:768px) { .fm-grid { grid-template-columns:1fr; } }
        .fg { margin-bottom:16px; }
        .fg label { display:block; margin-bottom:5px; font-weight:500; font-size:12px; color:var(--text); }
        .fg label .req { color:#EF4444; }
        .fg input,.fg select,.fg textarea { width:100%; padding:10px 14px; border:1.5px solid var(--border); border-radius:8px; font-size:13px; font-family:inherit; color:var(--text); outline:none; transition:border var(--transition),box-shadow var(--transition); box-sizing:border-box; }
        .fg input:focus,.fg select:focus,.fg textarea:focus { border-color:var(--navy-light); box-shadow:0 0 0 3px rgba(44,64,112,.12); }
        .fg textarea { min-height:100px; resize:vertical; }

        /* Image upload */
        .img-upload { border:2px dashed var(--border); border-radius:var(--radius); padding:24px; text-align:center; cursor:pointer; transition:all var(--transition); background:#FAFAFA; }
        .img-upload:hover { border-color:var(--navy-light); background:#F0F4FF; }
        .img-upload i { font-size:28px; color:var(--border); margin-bottom:8px; }
        .img-upload p { color:var(--text-sec); font-size:12px; margin:4px 0 0; }
        .img-upload input[type="file"] { display:none; }
        .img-preview { margin-top:12px; position:relative; display:inline-block; }
        .img-preview img { max-height:150px; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.1); }
        .img-preview .remove-btn { position:absolute; top:-8px; right:-8px; width:24px; height:24px; background:#EF4444; color:#fff; border:2px solid #fff; border-radius:50%; display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:10px; }

        .fm-actions { display:flex; gap:10px; padding-top:20px; border-top:1px solid var(--border-light); }
        .btn-gold { display:inline-flex; align-items:center; gap:8px; padding:11px 28px; background:var(--gold); color:var(--navy-dark); border:none; border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:600; cursor:pointer; transition:all var(--transition); }
        .btn-gold:hover { background:var(--gold-hover); transform:translateY(-1px); }
        .btn-ghost { display:inline-flex; align-items:center; gap:8px; padding:11px 24px; background:transparent; color:var(--text-sec); border:1.5px solid var(--border); border-radius:var(--radius); font-family:inherit; font-size:14px; font-weight:500; cursor:pointer; text-decoration:none; transition:all var(--transition); }
        .btn-ghost:hover { background:var(--border-light); color:var(--text); }

        /* Table card */
        .tbl-card { background:var(--white); border-radius:var(--radius-lg); box-shadow:var(--shadow); overflow:hidden; margin-bottom:28px; }
        .tbl-head { padding:18px 24px; display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid var(--border-light); }
        .tbl-head h2 { font-size:16px; font-weight:600; color:var(--navy); margin:0; display:flex; align-items:center; gap:8px; }
        .tbl-head h2 i { color:var(--gold); }
        .tbl-head .count { font-size:12px; background:var(--border-light); padding:3px 12px; border-radius:12px; color:var(--text-sec); }

        .am-table { width:100%; border-collapse:collapse; }
        .am-table thead { background:linear-gradient(135deg,#F8FAFC,#F1F5F9); }
        .am-table th { padding:12px 16px; text-align:left; font-weight:600; font-size:11px; color:var(--navy); text-transform:uppercase; letter-spacing:.4px; border-bottom:2px solid var(--border-light); }
        .am-table td { padding:14px 16px; border-bottom:1px solid #F3F4F6; vertical-align:middle; font-size:13px; }
        .am-table tbody tr { transition:background var(--transition); }
        .am-table tbody tr:hover { background:#F8FAFC; }

        .act-thumb { width:80px; height:54px; object-fit:cover; border-radius:8px; background:#F3F4F6; }
        .act-no-img { width:80px; height:54px; border-radius:8px; background:#F3F4F6; display:flex; align-items:center; justify-content:center; color:var(--border); font-size:18px; }
        .act-title { font-weight:600; color:var(--text); display:block; margin-bottom:2px; }
        .act-desc { font-size:12px; color:var(--text-sec); display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; max-width:300px; }
        .act-date { font-size:12px; color:var(--text-sec); white-space:nowrap; }
        .act-loc { font-size:12px; color:var(--text-sec); display:flex; align-items:center; gap:4px; }
        .act-loc i { color:var(--border); }

        .a-btn { width:32px; height:32px; border:none; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; font-size:12px; transition:all var(--transition); text-decoration:none; }
        .a-edit { background:#FEF3C7; color:#D97706; }
        .a-edit:hover { background:#F59E0B; color:white; }
        .a-del { background:#FEE2E2; color:#EF4444; }
        .a-del:hover { background:#EF4444; color:white; }

        .empty-state { text-align:center; padding:50px 20px; color:var(--text-sec); }
        .empty-state i { font-size:44px; color:var(--border); display:block; margin-bottom:14px; }

        .table-responsive { overflow-x:auto; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <main class="admin-main">
            <!-- Page Header -->
            <div class="pg-head">
                <div>
                    <h1><i class="fas fa-calendar-check"></i> จัดการกิจกรรม</h1>
                    <p>เพิ่ม แก้ไข และลบกิจกรรมของคณะนิติศาสตร์</p>
                </div>
                <div class="pg-bc">
                    <a href="dashboard.php">แดชบอร์ด</a> / จัดการกิจกรรม
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($success_message): ?>
                <div class="am-alert am-alert-ok"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="am-alert am-alert-err"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>

            <!-- Add/Edit Form -->
            <div class="fm-card">
                <div class="fm-head">
                    <i class="fas fa-<?php echo $edit_activity ? 'edit' : 'plus-circle'; ?>"></i>
                    <h2><?php echo $edit_activity ? 'แก้ไขกิจกรรม' : 'เพิ่มกิจกรรมใหม่'; ?></h2>
                    <?php if ($edit_activity): ?>
                        <span class="edit-badge">กำลังแก้ไข #<?php echo $edit_activity['id']; ?></span>
                    <?php endif; ?>
                </div>
                <div class="fm-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo CSRF::field(); ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_activity ? $edit_activity['id'] : ''; ?>">

                        <div class="fg">
                            <label>ชื่อกิจกรรม <span class="req">*</span></label>
                            <input type="text" name="title" required placeholder="เช่น สัมมนาวิชาการด้านนิติศาสตร์"
                                   value="<?php echo $edit_activity ? htmlspecialchars($edit_activity['title']) : ''; ?>">
                        </div>

                        <div class="fm-grid">
                            <div class="fg">
                                <label>วันที่จัดกิจกรรม</label>
                                <input type="date" name="event_date"
                                       value="<?php echo $edit_activity ? $edit_activity['event_date'] : ''; ?>">
                            </div>
                            <div class="fg">
                                <label>สถานที่</label>
                                <input type="text" name="location" placeholder="เช่น ห้องประชุม ชั้น 5 อาคาร 32"
                                       value="<?php echo $edit_activity ? htmlspecialchars($edit_activity['location']) : ''; ?>">
                            </div>
                        </div>

                        <div class="fg">
                            <label>รายละเอียด</label>
                            <textarea name="description" placeholder="รายละเอียดเพิ่มเติมเกี่ยวกับกิจกรรม"><?php echo $edit_activity ? htmlspecialchars($edit_activity['description']) : ''; ?></textarea>
                        </div>

                        <div class="fg">
                            <label>รูปภาพ <?php echo $edit_activity ? '(เปลี่ยนรูปใหม่ หรือปล่อยว่างเพื่อใช้รูปเดิม)' : ''; ?></label>
                            <label class="img-upload" id="uploadArea">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <p>คลิกเพื่อเลือกรูปภาพ หรือลากไฟล์มาวาง</p>
                                <p style="font-size:11px;color:#9CA3AF;">รองรับ JPG, PNG, GIF, WebP (สูงสุด 5MB)</p>
                                <input type="file" name="image" accept="image/*" id="imageInput">
                            </label>
                            <div id="imagePreview" style="margin-top:10px;">
                                <?php if ($edit_activity && $edit_activity['image']): ?>
                                    <div class="img-preview">
                                        <img src="<?php echo SITE_URL . '/' . $edit_activity['image']; ?>" alt="current">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="fm-actions">
                            <button type="submit" class="btn-gold">
                                <i class="fas fa-save"></i> <?php echo $edit_activity ? 'บันทึกการแก้ไข' : 'เพิ่มกิจกรรม'; ?>
                            </button>
                            <?php if ($edit_activity): ?>
                                <a href="activities_manage.php" class="btn-ghost"><i class="fas fa-times"></i> ยกเลิก</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Activities List -->
            <div class="tbl-card">
                <div class="tbl-head">
                    <h2><i class="fas fa-calendar-alt"></i> รายการกิจกรรม</h2>
                    <span class="count"><?php echo $total; ?> รายการ</span>
                </div>
                <div class="table-responsive">
                    <table class="am-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>รูปภาพ</th>
                                <th>กิจกรรม</th>
                                <th>วันที่</th>
                                <th>สถานที่</th>
                                <th style="text-align:center;">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($activities)): ?>
                            <tr><td colspan="6"><div class="empty-state"><i class="fas fa-calendar-times"></i><p>ยังไม่มีกิจกรรม</p></div></td></tr>
                            <?php else: $n=0; foreach ($activities as $act): $n++; ?>
                            <tr>
                                <td style="color:var(--text-sec);"><?php echo $n; ?></td>
                                <td>
                                    <?php if ($act['image']): ?>
                                        <img src="<?php echo SITE_URL . '/' . $act['image']; ?>" alt="" class="act-thumb">
                                    <?php else: ?>
                                        <div class="act-no-img"><i class="fas fa-image"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="act-title"><?php echo htmlspecialchars($act['title']); ?></span>
                                    <?php if ($act['description']): ?>
                                        <span class="act-desc"><?php echo htmlspecialchars(mb_substr($act['description'], 0, 120)); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($act['event_date']): ?>
                                        <span class="act-date"><?php echo format_thai_date($act['event_date'], 'short'); ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--border);">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($act['location']): ?>
                                        <span class="act-loc"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($act['location']); ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--border);">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display:flex;gap:4px;justify-content:center;">
                                        <a href="?edit=<?php echo $act['id']; ?>" class="a-btn a-edit" title="แก้ไข"><i class="fas fa-pen"></i></a>
                                        <a href="?delete=<?php echo $act['id']; ?>" class="a-btn a-del" title="ลบ" onclick="return confirm('ลบกิจกรรมนี้?')"><i class="fas fa-trash-alt"></i></a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Image preview
        const input = document.getElementById('imageInput');
        const preview = document.getElementById('imagePreview');
        const area = document.getElementById('uploadArea');

        if (input) {
            input.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.innerHTML = '<div class="img-preview"><img src="' + e.target.result + '" alt="preview"><div class="remove-btn" onclick="clearImage()"><i class="fas fa-times"></i></div></div>';
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }

        // Scroll to form on edit
        <?php if ($edit_activity): ?>
        document.querySelector('.fm-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
        <?php endif; ?>
    });

    function clearImage() {
        document.getElementById('imageInput').value = '';
        document.getElementById('imagePreview').innerHTML = '';
    }
    </script>
</body>
</html>
