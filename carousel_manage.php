<?php
/**
 * Carousel/Hero Banner Management Page
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการ Carousel';
$success_message = '';
$error_message = '';

// Handle Delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    if ($id > 0) {
        // Get image path to delete first
        $stmt = $conn->prepare("SELECT image FROM carousel WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $carousel = $result->fetch_assoc();
        $stmt->close();
        
        // Delete the image file if exists and is in uploads folder
        if ($carousel && $carousel['image'] && strpos($carousel['image'], 'uploads/') === 0) {
            $image_path = '../' . $carousel['image'];
            if (file_exists($image_path)) {
                @unlink($image_path);
            }
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM carousel WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $success_message = 'ลบ Slide เรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการลบ';
        }
        $stmt->close();
    }
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = $_POST['title'] ?? '';
    $subtitle = $_POST['subtitle'] ?? '';
    $description = $_POST['description'] ?? '';
    $button_text = $_POST['button_text'] ?? '';
    $button_link = $_POST['button_link'] ?? '';
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    $image = '';
    
    // Handle image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $upload_result = upload_image($_FILES['image'], 'uploads/carousel/');
        if ($upload_result['success']) {
            $image = $upload_result['filepath'];
        } else {
            $error_message = $upload_result['message'];
        }
    }
    
    if (empty($error_message)) {
        if (isset($_POST['carousel_id']) && $_POST['carousel_id']) {
            // Update
            $id = intval($_POST['carousel_id']);
            
            if ($image) {
                // Delete old image
                $stmt = $conn->prepare("SELECT image FROM carousel WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $old = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                
                if ($old && $old['image'] && strpos($old['image'], 'uploads/') === 0) {
                    $old_path = '../' . $old['image'];
                    if (file_exists($old_path)) {
                        @unlink($old_path);
                    }
                }
                
                $stmt = $conn->prepare("UPDATE carousel SET title=?, subtitle=?, description=?, image=?, button_text=?, button_link=?, sort_order=?, is_active=? WHERE id=?");
                $stmt->bind_param("ssssssiis", $title, $subtitle, $description, $image, $button_text, $button_link, $sort_order, $is_active, $id);
            } else {
                $stmt = $conn->prepare("UPDATE carousel SET title=?, subtitle=?, description=?, button_text=?, button_link=?, sort_order=?, is_active=? WHERE id=?");
                $stmt->bind_param("sssssiii", $title, $subtitle, $description, $button_text, $button_link, $sort_order, $is_active, $id);
            }
            
            if ($stmt->execute()) {
                $success_message = 'แก้ไข Slide เรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาดในการแก้ไข: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            // Insert
            if (empty($image)) {
                $error_message = 'กรุณาอัพโหลดรูปภาพ';
            } else {
                $stmt = $conn->prepare("INSERT INTO carousel (title, subtitle, description, image, button_text, button_link, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssii", $title, $subtitle, $description, $image, $button_text, $button_link, $sort_order, $is_active);
                
                if ($stmt->execute()) {
                    $success_message = 'เพิ่ม Slide เรียบร้อยแล้ว';
                } else {
                    $error_message = 'เกิดข้อผิดพลาดในการเพิ่ม: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all carousel items
$carousel_list = $conn->query("SELECT * FROM carousel ORDER BY sort_order ASC, id ASC");

// Get carousel for edit
$edit_carousel = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_carousel = $conn->query("SELECT * FROM carousel WHERE id = $edit_id")->fetch_assoc();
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
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .form-row-3 {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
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
            max-width: 300px;
            max-height: 150px;
            margin-top: 10px;
            border-radius: 8px;
            object-fit: cover;
        }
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
        }
        .data-table th,
        .data-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        .data-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #374151;
        }
        .data-table tbody tr:hover {
            background: #f8fafc;
        }
        .carousel-thumb {
            width: 120px;
            height: 60px;
            object-fit: cover;
            border-radius: 6px;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-badge.active {
            background: #d1fae5;
            color: #065f46;
        }
        .status-badge.inactive {
            background: #fee2e2;
            color: #991b1b;
        }
        .order-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            background: #e0e7ff;
            color: #4338ca;
            border-radius: 50%;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="admin-main">
            <div class="admin-header">
                <h1><i class="fas fa-images"></i> จัดการ Carousel</h1>
                <p>จัดการ Hero Banner บนหน้าแรก</p>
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
                <h2><?php echo $edit_carousel ? 'แก้ไข Slide' : 'เพิ่ม Slide ใหม่'; ?></h2>
                
                <form method="POST" enctype="multipart/form-data">
                    <?php echo CSRF::field(); ?>
                    <?php if ($edit_carousel): ?>
                        <input type="hidden" name="carousel_id" value="<?php echo $edit_carousel['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="subtitle">หัวข้อรอง (บรรทัดบน)</label>
                            <input type="text" id="subtitle" name="subtitle" placeholder="เช่น ยินดีต้อนรับสู่"
                                   value="<?php echo $edit_carousel ? htmlspecialchars($edit_carousel['subtitle']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="title">หัวข้อหลัก *</label>
                            <input type="text" id="title" name="title" placeholder="เช่น คณะนิติศาสตร์" required
                                   value="<?php echo $edit_carousel ? htmlspecialchars($edit_carousel['title']) : ''; ?>">
                            <small style="color: #6b7280;">ใช้ &lt;br&gt; เพื่อขึ้นบรรทัดใหม่</small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">รายละเอียด</label>
                        <textarea id="description" name="description" rows="2" placeholder="คำอธิบายสั้นๆ"><?php echo $edit_carousel ? htmlspecialchars($edit_carousel['description']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="image">รูปภาพ <?php echo $edit_carousel ? '' : '*'; ?></label>
                        <input type="file" id="image" name="image" accept="image/*" <?php echo $edit_carousel ? '' : 'required'; ?>>
                        <small style="color: #6b7280;">ขนาดแนะนำ: 1920x800 px (อัตราส่วน 2.4:1)</small>
                        <?php if ($edit_carousel && $edit_carousel['image']): ?>
                            <img src="<?php echo SITE_URL . '/' . $edit_carousel['image']; ?>" class="thumbnail-preview" alt="Current image">
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="button_text">ข้อความปุ่ม</label>
                            <input type="text" id="button_text" name="button_text" placeholder="เช่น ดูหลักสูตร"
                                   value="<?php echo $edit_carousel ? htmlspecialchars($edit_carousel['button_text']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="button_link">ลิงก์ปุ่ม</label>
                            <input type="text" id="button_link" name="button_link" placeholder="เช่น pages/courses.php"
                                   value="<?php echo $edit_carousel ? htmlspecialchars($edit_carousel['button_link']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="sort_order">ลำดับการแสดง</label>
                            <input type="number" id="sort_order" name="sort_order" min="0"
                                   value="<?php echo $edit_carousel ? $edit_carousel['sort_order'] : '0'; ?>">
                        </div>
                        <div class="form-group">
                            <div class="checkbox-group" style="margin-top: 35px;">
                                <input type="checkbox" id="is_active" name="is_active" value="1" 
                                       <?php echo (!$edit_carousel || $edit_carousel['is_active']) ? 'checked' : ''; ?>>
                                <label for="is_active" style="margin-bottom: 0;">เปิดใช้งาน</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="action-btns">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> <?php echo $edit_carousel ? 'บันทึกการแก้ไข' : 'เพิ่ม Slide'; ?>
                        </button>
                        <?php if ($edit_carousel): ?>
                            <a href="carousel_manage.php" class="btn btn-outline">
                                <i class="fas fa-times"></i> ยกเลิก
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- Carousel List -->
            <div class="content-card">
                <div class="card-header">
                    <h2><i class="fas fa-list"></i> รายการ Slide ทั้งหมด</h2>
                </div>
                
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ลำดับ</th>
                                <th>รูปภาพ</th>
                                <th>หัวข้อ</th>
                                <th>ปุ่ม</th>
                                <th>สถานะ</th>
                                <th>จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($carousel_list && $carousel_list->num_rows > 0): ?>
                                <?php while ($item = $carousel_list->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="order-badge"><?php echo $item['sort_order']; ?></span></td>
                                        <td>
                                            <img src="<?php echo SITE_URL . '/' . $item['image']; ?>" 
                                                 class="carousel-thumb" alt="<?php echo htmlspecialchars($item['title']); ?>">
                                        </td>
                                        <td>
                                            <strong><?php echo $item['title']; ?></strong>
                                            <?php if ($item['subtitle']): ?>
                                                <br><small style="color: #6b7280;"><?php echo htmlspecialchars($item['subtitle']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['button_text']): ?>
                                                <small><?php echo htmlspecialchars($item['button_text']); ?></small>
                                            <?php else: ?>
                                                <span style="color: #9ca3af;">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['is_active']): ?>
                                                <span class="status-badge active">เปิดใช้งาน</span>
                                            <?php else: ?>
                                                <span class="status-badge inactive">ปิดใช้งาน</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-btns">
                                                <a href="?edit=<?php echo $item['id']; ?>" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?delete=<?php echo $item['id']; ?>" class="btn btn-danger btn-sm" 
                                                   onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบ Slide นี้?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #6b7280; padding: 40px;">
                                        <i class="fas fa-inbox" style="font-size: 40px; margin-bottom: 10px; display: block;"></i>
                                        ยังไม่มี Slide - เพิ่ม Slide ใหม่ด้านบน
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
