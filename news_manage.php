<?php
/**
 * News Management Page
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการข่าว';
$success_message = '';
$error_message = '';

// Handle Delete with Prepared Statement
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    if ($id > 0) {
        // Get image path to delete first
        $stmt = $conn->prepare("SELECT thumbnail FROM news WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $news = $result->fetch_assoc();
        $stmt->close();
        
        // Delete the image file if exists
        if ($news && $news['thumbnail'] && file_exists('../' . $news['thumbnail'])) {
            @unlink('../' . $news['thumbnail']);
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM news WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $success_message = 'ลบข่าวเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการลบข่าว: ' . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = 'ID ไม่ถูกต้อง';
    }
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Token validation (simple)
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        // Generate new token if not exists
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
    
    $title = sanitize_input($_POST['title']);
    $content = $_POST['content']; // Allow HTML for content
    $category = sanitize_input($_POST['category']);
    $publish_date = sanitize_input($_POST['publish_date']);
    $is_published = isset($_POST['is_published']) ? 1 : 0;
    
    $thumbnail = '';
    
    // Handle image upload
    if (isset($_FILES['thumbnail']) && $_FILES['thumbnail']['error'] == 0) {
        $upload_result = upload_image($_FILES['thumbnail'], NEWS_UPLOAD_DIR);
        if ($upload_result['success']) {
            $thumbnail = NEWS_UPLOAD_DIR . $upload_result['filename'];
        } else {
            $error_message = $upload_result['message'];
        }
    }
    
    if (isset($_POST['news_id']) && $_POST['news_id']) {
        // Update with Prepared Statement
        $id = intval($_POST['news_id']);
        
        if ($thumbnail) {
            // Delete old image
            $stmt = $conn->prepare("SELECT thumbnail FROM news WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $old_news = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            if ($old_news && $old_news['thumbnail'] && file_exists('../' . $old_news['thumbnail'])) {
                unlink('../' . $old_news['thumbnail']);
            }
            
            $stmt = $conn->prepare("UPDATE news SET title=?, content=?, category=?, publish_date=?, is_published=?, thumbnail=? WHERE id=?");
            $stmt->bind_param("ssssisi", $title, $content, $category, $publish_date, $is_published, $thumbnail, $id);
        } else {
            $stmt = $conn->prepare("UPDATE news SET title=?, content=?, category=?, publish_date=?, is_published=? WHERE id=?");
            $stmt->bind_param("ssssii", $title, $content, $category, $publish_date, $is_published, $id);
        }
        
        if ($stmt->execute()) {
            $success_message = 'แก้ไขข่าวเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการแก้ไขข่าว';
        }
        $stmt->close();
    } else {
        // Insert with Prepared Statement
        $author_id = intval($_SESSION['admin_id']);
        $stmt = $conn->prepare("INSERT INTO news (title, content, thumbnail, category, author_id, publish_date, is_published) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssisi", $title, $content, $thumbnail, $category, $author_id, $publish_date, $is_published);
        
        if ($stmt->execute()) {
            $success_message = 'เพิ่มข่าวเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการเพิ่มข่าว';
        }
        $stmt->close();
    }
}

// Get all news
$news_list = $conn->query("SELECT * FROM news ORDER BY created_at DESC");

// Get news for edit
$edit_news = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_news = $conn->query("SELECT * FROM news WHERE id = $edit_id")->fetch_assoc();
}

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - ระบบจัดการเนื้อหา</title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/admin.css">
    <?php echo CSRF::meta(); ?>
    <style>
        .form-container {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            font-family: 'Sarabun', sans-serif;
        }
        .form-group textarea {
            min-height: 200px;
            resize: vertical;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .checkbox-group input[type="checkbox"] {
            width: auto;
        }
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success {
            background: #d1fae5;
            color: #065f46;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
        }
        .action-btns {
            display: flex;
            gap: 8px;
        }
        .btn-sm {
            padding: 8px 14px;
            font-size: 13px;
            border-radius: 6px;
        }
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        .btn-danger:hover {
            background: #dc2626;
        }
        .btn-warning {
            background: #f59e0b;
            color: white;
        }
        .btn-warning:hover {
            background: #d97706;
        }
        .btn-outline {
            background: transparent;
            border: 2px solid #3b82f6;
            color: #3b82f6;
        }
        .btn-outline:hover {
            background: #3b82f6;
            color: white;
        }
        .thumbnail-preview {
            max-width: 200px;
            margin-top: 10px;
            border-radius: 8px;
        }
        
        /* Improved Table Styles */
        .content-card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }
        .card-header h2 {
            font-size: 18px;
            color: #1f2937;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card-header h2 i {
            color: #3b82f6;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
        }
        .data-table thead {
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
        }
        .data-table th {
            padding: 14px 16px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e5e7eb;
            white-space: nowrap;
        }
        .data-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f3f4f6;
            vertical-align: middle;
        }
        .data-table tbody tr:hover {
            background: #f8fafc;
        }
        .data-table tbody tr:last-child td {
            border-bottom: none;
        }
        .badge {
            display: inline-block;
            background: #e5e7eb;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            color: #374151;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-badge.published {
            background: #d1fae5;
            color: #065f46;
        }
        .status-badge.published::before {
            content: '●';
            font-size: 8px;
        }
        .status-badge.draft {
            background: #fef3c7;
            color: #92400e;
        }
        .status-badge.draft::before {
            content: '●';
            font-size: 8px;
        }
        .news-title {
            max-width: 350px;
            font-weight: 500;
            color: #1f2937;
        }
        .views-count {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #6b7280;
        }
        .views-count i {
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="admin-main">
            <div class="admin-header">
                <h1><i class="fas fa-newspaper"></i> จัดการข่าว</h1>
                <p>เพิ่ม แก้ไข และลบข่าวประชาสัมพันธ์</p>
            </div>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Add/Edit Form -->
            <div class="form-container">
                <h2><?php echo $edit_news ? 'แก้ไขข่าว' : 'เพิ่มข่าวใหม่'; ?></h2>
                
                <form method="POST" enctype="multipart/form-data" id="newsForm" onsubmit="return true;">
                    <?php echo CSRF::field(); ?>
                    <?php if ($edit_news): ?>
                        <input type="hidden" name="news_id" value="<?php echo $edit_news['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="title">หัวข้อข่าว *</label>
                        <input type="text" id="title" name="title" required 
                               value="<?php echo $edit_news ? htmlspecialchars($edit_news['title']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="content">เนื้อหาข่าว *</label>
                        <textarea id="content" name="content" required><?php echo $edit_news ? htmlspecialchars($edit_news['content']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="category">หมวดหมู่ *</label>
                            <select id="category" name="category" required>
                                <option value="ทั้งหมด" <?php echo ($edit_news && $edit_news['category'] == 'ทั้งหมด') ? 'selected' : ''; ?>>ทั้งหมด</option>
                                <option value="ประชุม / อบรม / สัมมนา" <?php echo ($edit_news && $edit_news['category'] == 'ประชุม / อบรม / สัมมนา') ? 'selected' : ''; ?>>ประชุม / อบรม / สัมมนา</option>
                                <option value="รับสมัครงาน" <?php echo ($edit_news && $edit_news['category'] == 'รับสมัครงาน') ? 'selected' : ''; ?>>รับสมัครงาน</option>
                                <option value="จัดซื้อ จัดจ้าง" <?php echo ($edit_news && $edit_news['category'] == 'จัดซื้อ จัดจ้าง') ? 'selected' : ''; ?>>จัดซื้อ จัดจ้าง</option>
                                <option value="กิจกรรมนักศึกษา" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมนักศึกษา') ? 'selected' : ''; ?>>กิจกรรมนักศึกษา</option>
                                <option value="ประกาศสัมพันธ์ศิษย์เก่า" <?php echo ($edit_news && $edit_news['category'] == 'ประกาศสัมพันธ์ศิษย์เก่า') ? 'selected' : ''; ?>>ประกาศสัมพันธ์ศิษย์เก่า</option>
                                <option value="กิจกรรมวิชาการ" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมวิชาการ') ? 'selected' : ''; ?>>กิจกรรมวิชาการ</option>
                                <option value="กิจกรรมประกันคุณภาพ" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมประกันคุณภาพ') ? 'selected' : ''; ?>>กิจกรรมประกันคุณภาพ</option>
                                <option value="กิจกรรมพัฒนานักศึกษา" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมพัฒนานักศึกษา') ? 'selected' : ''; ?>>กิจกรรมพัฒนานักศึกษา</option>
                                <option value="กิจกรรมพัฒนาบุคลากร" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมพัฒนาบุคลากร') ? 'selected' : ''; ?>>กิจกรรมพัฒนาบุคลากร</option>
                                <option value="กิจกรรมศิลปวัฒนธรรม" <?php echo ($edit_news && $edit_news['category'] == 'กิจกรรมศิลปวัฒนธรรม') ? 'selected' : ''; ?>>กิจกรรมศิลปวัฒนธรรม</option>
                                <option value="สาระน่ารู้" <?php echo ($edit_news && $edit_news['category'] == 'สาระน่ารู้') ? 'selected' : ''; ?>>สาระน่ารู้</option>
                                <option value="การบริการวิชาการในชุมชน" <?php echo ($edit_news && $edit_news['category'] == 'การบริการวิชาการในชุมชน') ? 'selected' : ''; ?>>การบริการวิชาการในชุมชน</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="publish_date">วันที่เผยแพร่ *</label>
                            <input type="date" id="publish_date" name="publish_date" required
                                   value="<?php echo $edit_news ? $edit_news['publish_date'] : date('Y-m-d'); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="thumbnail">รูปภาพหน้าปก</label>
                        <input type="file" id="thumbnail" name="thumbnail" accept="image/*">
                        <?php if ($edit_news && $edit_news['thumbnail']): ?>
                            <img src="<?php echo SITE_URL . '/' . $edit_news['thumbnail']; ?>" class="thumbnail-preview" alt="Current thumbnail">
                        <?php endif; ?>
                    </div>
                    
                    <!-- Content Images Upload Section -->
                    <div class="form-group" style="background: #f8fafc; padding: 20px; border-radius: 10px; border: 2px dashed #cbd5e1;">
                        <label style="color: #2563eb; font-size: 16px;"><i class="fas fa-images"></i> เพิ่มรูปภาพประกอบในเนื้อหา</label>
                        <p style="color: #64748b; font-size: 13px; margin-bottom: 15px;">เลือกรูปภาพได้หลายรูป แล้วกดปุ่ม "แทรกรูป" เพื่อเพิ่มรูปลงในเนื้อหา</p>
                        
                        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                            <input type="file" id="content_images" name="content_images[]" accept="image/*" multiple style="flex: 1; min-width: 200px;">
                            <button type="button" id="insert_image_btn" class="btn btn-primary" onclick="uploadAndInsertImages()">
                                <i class="fas fa-plus-circle"></i> แทรกรูป
                            </button>
                        </div>
                        
                        <div id="selected_count" style="margin-top: 8px; color: #10b981; font-size: 13px; display: none;">
                            <i class="fas fa-check-circle"></i> <span id="file_count">0</span> รูปที่เลือก
                        </div>
                        
                        <div id="upload_status" style="margin-top: 10px; display: none;">
                            <span style="color: #3b82f6;"><i class="fas fa-spinner fa-spin"></i> กำลังอัพโหลด... <span id="upload_progress">0</span>/<span id="upload_total">0</span> รูป</span>
                        </div>
                        
                        <div id="inserted_images" style="margin-top: 15px; display: flex; flex-wrap: wrap; gap: 10px;"></div>
                    </div>
                    
                    <div class="form-group">
                        <div class="checkbox-group">
                            <input type="checkbox" id="is_published" name="is_published" value="1" 
                                   <?php echo (!$edit_news || $edit_news['is_published']) ? 'checked' : ''; ?>>
                            <label for="is_published" style="margin-bottom: 0;">เผยแพร่ทันที</label>
                        </div>
                    </div>
                    
                    <div class="action-btns">
                        <button type="submit" name="submit_news" class="btn btn-primary" onclick="document.getElementById('newsForm').submit();">
                            <i class="fas fa-save"></i> <?php echo $edit_news ? 'บันทึกการแก้ไข' : 'เพิ่มข่าว'; ?>
                        </button>
                        <?php if ($edit_news): ?>
                            <a href="news_manage.php" class="btn btn-outline">
                                <i class="fas fa-times"></i> ยกเลิก
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- News List -->
            <div class="content-card">
                <div class="card-header">
                    <h2><i class="fas fa-list"></i> รายการข่าวทั้งหมด</h2>
                </div>
                
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>หัวข้อข่าว</th>
                                <th>หมวดหมู่</th>
                                <th>วันที่เผยแพร่</th>
                                <th>ยอดดู</th>
                                <th>สถานะ</th>
                                <th>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($news = $news_list->fetch_assoc()): ?>
                                <tr>
                                    <td><strong>#<?php echo $news['id']; ?></strong></td>
                                    <td class="news-title"><?php echo htmlspecialchars($news['title']); ?></td>
                                    <td><span class="badge"><?php echo $news['category']; ?></span></td>
                                    <td><?php echo format_thai_date($news['publish_date'], 'short'); ?></td>
                                    <td><span class="views-count"><i class="fas fa-eye"></i> <?php echo $news['views']; ?></span></td>
                                    <td>
                                        <?php if ($news['is_published']): ?>
                                            <span class="status-badge published">เผยแพร่แล้ว</span>
                                        <?php else: ?>
                                            <span class="status-badge draft">แบบร่าง</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-btns">
                                            <a href="?edit=<?php echo $news['id']; ?>" class="btn btn-warning btn-sm">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="?delete=<?php echo $news['id']; ?>" class="btn btn-danger btn-sm" 
                                               onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบข่าวนี้?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
</div>
        </main>
    </div>
    
    <script src="https://cdn.ckeditor.com/4.22.1/full/ckeditor.js"></script>
    <script>
    const SITE_URL = '<?php echo SITE_URL; ?>';
    let editorInstance;

    // Initialize CKEditor 4
    CKEDITOR.replace('content', {
        height: 400,
        toolbarGroups: [
            { name: 'clipboard', groups: ['clipboard', 'undo'] },
            { name: 'editing', groups: ['find', 'selection'] },
            '/',
            { name: 'basicstyles', groups: ['basicstyles', 'cleanup'] },
            { name: 'paragraph', groups: ['list', 'indent', 'blocks', 'align'] },
            { name: 'links' },
            { name: 'insert' },
            '/',
            { name: 'styles' },
            { name: 'colors' },
            { name: 'tools' }
        ],
        // Allow resizing images
        allowedContent: true,
        extraAllowedContent: 'img[*]{*}(*)'
    });
    
    editorInstance = CKEDITOR.instances.content;

    // Show selected file count
    document.getElementById('content_images').addEventListener('change', function() {
        const selectedCount = document.getElementById('selected_count');
        const fileCount = document.getElementById('file_count');
        if (this.files.length > 0) {
            fileCount.textContent = this.files.length;
            selectedCount.style.display = 'block';
        } else {
            selectedCount.style.display = 'none';
        }
    });
    
    async function uploadAndInsertImages() {
        const fileInput = document.getElementById('content_images');
        // No need to get textarea element directly as we interact with editorInstance
        const statusDiv = document.getElementById('upload_status');
        const insertedImagesDiv = document.getElementById('inserted_images');
        const progressSpan = document.getElementById('upload_progress');
        const totalSpan = document.getElementById('upload_total');
        const selectedCount = document.getElementById('selected_count');
        
        if (!fileInput.files.length) {
            alert('กรุณาเลือกรูปภาพก่อน');
            return;
        }
        
        const files = Array.from(fileInput.files);
        totalSpan.textContent = files.length;
        progressSpan.textContent = '0';
        statusDiv.style.display = 'block';
        
        let successCount = 0;
        
        let lastError = '';
        
        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            
            // Validate file type
            if (!file.type.match('image.*')) {
                continue;
            }
            
            // Create FormData
            const formData = new FormData();
            formData.append('image', file);
            
            // Include CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]');
            if (csrfToken) {
                formData.append('csrf_token', csrfToken.getAttribute('content'));
            }
            
            try {
                const response = await fetch('upload_content_image.php', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const data = await response.json();
                
                if (data.success) {
                    const imageUrl = SITE_URL + '/' + data.filepath;
                    const imageHtml = '<div style="text-align: center; display: flex; justify-content: center; margin: 20px 0;"><img src="' + imageUrl + '" alt="รูปประกอบ" style="display: block; width: 600px; max-width: 100%; height: auto; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin: 0 auto;"></div>';
                    
                    // Insert into CKEditor 4
                    var editor = CKEDITOR.instances.content;
                    if (editor) {
                        editor.insertHtml(imageHtml);
                    }
                    
                    // Show preview
                    const preview = document.createElement('div');
                    preview.style.cssText = 'position: relative; width: 80px; height: 60px; border-radius: 6px; overflow: hidden; box-shadow: 0 2px 5px rgba(0,0,0,0.1);';
                    preview.innerHTML = '<img src="' + imageUrl + '" style="width: 100%; height: 100%; object-fit: cover;"><div style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,128,0,0.3); display: flex; align-items: center; justify-content: center; color: white; font-size: 16px;"><i class="fas fa-check"></i></div>';
                    insertedImagesDiv.appendChild(preview);
                    
                    successCount++;
                } else {
                    lastError = data.message;
                }
            } catch (error) {
                console.error('Upload error:', error);
                lastError = error.message;
            }
            
            progressSpan.textContent = (i + 1).toString();
        }
        
        statusDiv.style.display = 'none';
        selectedCount.style.display = 'none';
        
        if (successCount > 0) {
            alert('เพิ่มรูปภาพ ' + successCount + ' รูป ลงในเนื้อหาเรียบร้อยแล้ว!');
        } else {
            // Show the last error message or a generic one
            alert('ไม่สามารถอัพโหลดรูปภาพได้: ' + (lastError || 'เกิดข้อผิดพลาดไม่ทราบสาเหตุ'));
        }
        
        // Clear file input
        fileInput.value = '';
    }
    </script>
</body>
</html>
