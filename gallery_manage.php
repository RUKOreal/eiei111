<?php
/**
 * Gallery Management Page
 */

// Prevent caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการแกลเลอรี่';
$success_message = '';
$error_message = '';

// Handle Delete with Prepared Statement
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    // Get image path to delete
    $stmt = $conn->prepare("SELECT image_path FROM gallery WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $image = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($image && file_exists('../' . $image['image_path'])) {
        unlink('../' . $image['image_path']);
    }
    
    $stmt = $conn->prepare("DELETE FROM gallery WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $success_message = 'ลบรูปภาพเรียบร้อยแล้ว';
    } else {
        $error_message = 'เกิดข้อผิดพลาดในการลบรูปภาพ';
    }
    $stmt->close();
}

// Handle Edit with Prepared Statement (must be before Upload)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_id']) && !empty($_POST['edit_id'])) {
    $id = intval($_POST['edit_id']);
    // Decode HTML entities first to prevent double encoding
    $title = isset($_POST['edit_title']) ? sanitize_input(html_entity_decode($_POST['edit_title'], ENT_QUOTES, 'UTF-8')) : '';
    $description = isset($_POST['edit_description']) ? sanitize_input(html_entity_decode($_POST['edit_description'], ENT_QUOTES, 'UTF-8')) : '';
    $category = isset($_POST['edit_category']) ? sanitize_input($_POST['edit_category']) : '';
    $upload_date = isset($_POST['edit_upload_date']) ? sanitize_input($_POST['edit_upload_date']) : date('Y-m-d');
    
    // Debug: show what we're updating (disabled)
    // echo "ID: $id, Title: $title, Category: $category, Date: $upload_date"; exit;
    
    $stmt = $conn->prepare("UPDATE gallery SET title=?, category=?, description=?, upload_date=? WHERE id=?");
    if ($stmt) {
        $stmt->bind_param("ssssi", $title, $category, $description, $upload_date, $id);
        
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: gallery_manage.php?success=edit");
            exit;
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการแก้ไขรูปภาพ: ' . $stmt->error;
            $stmt->close();
        }
    } else {
        $error_message = 'เกิดข้อผิดพลาดในการเตรียมคำสั่ง: ' . $conn->error;
    }
}

// Check for success message from redirect
if (isset($_GET['success']) && $_GET['success'] == 'edit') {
    $success_message = 'แก้ไขรูปภาพเรียบร้อยแล้ว';
}

// Handle Upload with Prepared Statement
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['images']) && $_FILES['images']['error'][0] != 4) {
    $title = sanitize_input($_POST['title']);
    $description = sanitize_input($_POST['description']);
    $category = sanitize_input($_POST['category']);
    $upload_date = isset($_POST['upload_date']) && $_POST['upload_date'] ? sanitize_input($_POST['upload_date']) : date('Y-m-d');
    
    $uploaded_count = 0;
    $files = $_FILES['images'];
    
    // Prepare insert statement once
    $stmt = $conn->prepare("INSERT INTO gallery (title, image_path, category, description, upload_date) VALUES (?, ?, ?, ?, ?)");
    
    // Handle multiple file upload
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] == 0) {
            $file = [
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i]
            ];
            
            $upload_result = upload_image($file, GALLERY_UPLOAD_DIR);
            
            if ($upload_result['success']) {
                $image_path = GALLERY_UPLOAD_DIR . $upload_result['filename'];
                $image_title = $title ?: $files['name'][$i];
                
                $stmt->bind_param("sssss", $image_title, $image_path, $category, $description, $upload_date);
                
                if ($stmt->execute()) {
                    $uploaded_count++;
                }
            }
        }
    }
    $stmt->close();
    
    if ($uploaded_count > 0) {
        $success_message = "อัพโหลดรูปภาพสำเร็จ $uploaded_count รูป";
    } else {
        // Show detailed error if available
        if (isset($upload_result) && isset($upload_result['message'])) {
            $error_message = $upload_result['message'];
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการอัพโหลดรูปภาพ';
        }
    }
}

// Get all gallery images
$gallery_list = $conn->query("SELECT * FROM gallery ORDER BY upload_date DESC, created_at DESC");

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
        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .gallery-item {
            position: relative;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        .gallery-item img {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        .gallery-item-info {
            padding: 10px;
            background: white;
        }
        .gallery-item-info h4 {
            font-size: 14px;
            margin-bottom: 5px;
        }
        .gallery-item-info p {
            font-size: 12px;
            color: #6b7280;
        }
        .delete-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #ef4444;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .gallery-item:hover .delete-btn {
            opacity: 1;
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
        .edit-btn {
            position: absolute;
            top: 10px;
            right: 50px;
            background: #2563eb;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .gallery-item:hover .edit-btn {
            opacity: 1;
        }
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background-color: #fff;
            padding: 30px;
            border-radius: 12px;
            width: 500px;
            max-width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .modal-header h2 {
            margin: 0;
            color: #003d7a;
        }
        .close-btn {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #6b7280;
        }
        .close-btn:hover {
            color: #ef4444;
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="admin-main">
            <div class="admin-header">
                <h1><i class="fas fa-images"></i> จัดการแกลเลอรี่</h1>
                <p>อัพโหลดและจัดการรูปภาพกิจกรรม</p>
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
            
            <!-- Upload Form -->
            <div class="form-container">
                <h2>อัพโหลดรูปภาพ</h2>
                
                <form method="POST" enctype="multipart/form-data">
                    <?php echo CSRF::field(); ?>
                    <div class="form-group">
                        <label for="images">เลือกรูปภาพ (สามารถเลือกได้หลายรูป) *</label>
                        <input type="file" id="images" name="images[]" accept="image/*" multiple required>
                    </div>
                    
                    <div class="form-group">
                        <label for="title">ชื่อรูปภาพ (ถ้าไม่ระบุจะใช้ชื่อไฟล์)</label>
                        <input type="text" id="title" name="title">
                    </div>
                    
                    <div class="form-group">
                        <label for="description">คำอธิบาย</label>
                        <textarea id="description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="category">หมวดหมู่ *</label>
                        <select id="category" name="category" required>
                            <option value="ภาพกิจกรรม">ภาพกิจกรรม</option>
                            <option value="ภาพวิจัย">ภาพวิจัย</option>
                            <option value="อื่นๆ">อื่นๆ</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="upload_date">วันที่ (ถ้าไม่ระบุจะใช้วันนี้)</label>
                        <input type="date" id="upload_date" name="upload_date" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> อัพโหลดรูปภาพ
                    </button>
                </form>
            </div>
            
            <!-- Gallery Grid -->
            <div class="content-card">
                <div class="card-header">
                    <h2><i class="fas fa-images"></i> รูปภาพทั้งหมด (<?php echo $gallery_list->num_rows; ?> รูป)</h2>
                </div>
                
                <div class="gallery-grid">
                    <?php while ($image = $gallery_list->fetch_assoc()): ?>
                        <div class="gallery-item">
                            <img src="<?php echo SITE_URL . '/' . $image['image_path']; ?>" alt="<?php echo htmlspecialchars($image['title']); ?>">
                            <button class="edit-btn" 
                                    data-id="<?php echo $image['id']; ?>"
                                    data-title="<?php echo htmlspecialchars(html_entity_decode($image['title'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                    data-description="<?php echo htmlspecialchars(html_entity_decode($image['description'] ?? '', ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                    data-category="<?php echo htmlspecialchars($image['category'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-date="<?php echo $image['upload_date']; ?>"
                                    onclick="openEditModal(this)">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="delete-btn" onclick="if(confirm('คุณแน่ใจหรือไม่ที่จะลบรูปภาพนี้?')) location.href='?delete=<?php echo $image['id']; ?>'">
                                <i class="fas fa-trash"></i>
                            </button>
                            <div class="gallery-item-info">
                                <h4><?php echo htmlspecialchars($image['title']); ?></h4>
                                <p><span class="badge"><?php echo $image['category']; ?></span></p>
                                <p><?php echo format_thai_date($image['upload_date'], 'short'); ?></p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Edit Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-edit"></i> แก้ไขรูปภาพ</h2>
                <button class="close-btn" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST">
                <?php echo CSRF::field(); ?>
                <input type="hidden" id="edit_id" name="edit_id">
                
                <div class="form-group">
                    <label for="edit_title">ชื่อรูปภาพ *</label>
                    <input type="text" id="edit_title" name="edit_title" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_description">คำอธิบาย</label>
                    <textarea id="edit_description" name="edit_description" rows="3"></textarea>
                </div>
                
                <div class="form-group">
                    <label for="edit_category">หมวดหมู่ *</label>
                    <select id="edit_category" name="edit_category" required>
                        <option value="ภาพกิจกรรม">ภาพกิจกรรม</option>
                        <option value="ภาพวิจัย">ภาพวิจัย</option>
                        <option value="อื่นๆ">อื่นๆ</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="edit_upload_date">วันที่ *</label>
                    <input type="date" id="edit_upload_date" name="edit_upload_date" required>
                </div>
                
                <div class="action-btns">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> บันทึกการแก้ไข
                    </button>
                    <button type="button" class="btn btn-outline" onclick="closeEditModal()">
                        <i class="fas fa-times"></i> ยกเลิก
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
    function openEditModal(btn) {
        document.getElementById('edit_id').value = btn.dataset.id;
        document.getElementById('edit_title').value = btn.dataset.title;
        document.getElementById('edit_description').value = btn.dataset.description;
        document.getElementById('edit_category').value = btn.dataset.category;
        document.getElementById('edit_upload_date').value = btn.dataset.date;
        document.getElementById('editModal').classList.add('show');
    }
    
    function closeEditModal() {
        document.getElementById('editModal').classList.remove('show');
    }
    
    // Close modal when clicking outside
    document.getElementById('editModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeEditModal();
        }
    });
    </script>
</body>
</html>
