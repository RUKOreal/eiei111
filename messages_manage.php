<?php
/**
 * Messages Management Page - จัดการข้อความ
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการข้อความ';
$success_message = '';
$error_message = '';

// Tab: contact or dean
$tab = isset($_GET['tab']) ? $_GET['tab'] : 'contact';

// Handle mark as read
if (isset($_GET['read'])) {
    $id = intval($_GET['read']);
    $table = ($tab === 'dean') ? 'dean_messages' : 'contact_messages';
    $stmt = $conn->prepare("UPDATE $table SET is_read = 1 WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $success_message = 'อ่านข้อความเรียบร้อยแล้ว';
    }
    $stmt->close();
}

// Handle mark all as read
if (isset($_GET['readall'])) {
    $table = ($tab === 'dean') ? 'dean_messages' : 'contact_messages';
    $conn->query("UPDATE $table SET is_read = 1 WHERE is_read = 0");
    $success_message = 'อ่านข้อความทั้งหมดเรียบร้อยแล้ว';
}

// Handle delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $table = ($tab === 'dean') ? 'dean_messages' : 'contact_messages';
    $stmt = $conn->prepare("DELETE FROM $table WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $success_message = 'ลบข้อความเรียบร้อยแล้ว';
    } else {
        $error_message = 'เกิดข้อผิดพลาดในการลบข้อความ';
    }
    $stmt->close();
}

// Get messages
if ($tab === 'dean') {
    $messages = $conn->query("SELECT * FROM dean_messages ORDER BY created_at DESC");
    $unread_count = $conn->query("SELECT COUNT(*) as c FROM dean_messages WHERE is_read = 0")->fetch_assoc()['c'];
} else {
    $messages = $conn->query("SELECT * FROM contact_messages ORDER BY created_at DESC");
    $unread_count = $conn->query("SELECT COUNT(*) as c FROM contact_messages WHERE is_read = 0")->fetch_assoc()['c'];
}

// Get counts for tabs
$contact_count = $conn->query("SELECT COUNT(*) as c FROM contact_messages WHERE is_read = 0")->fetch_assoc()['c'];

// Dean messages table might not exist yet
$dean_count = 0;
$dean_check = $conn->query("SHOW TABLES LIKE 'dean_messages'");
if ($dean_check && $dean_check->num_rows > 0) {
    $dean_count = $conn->query("SELECT COUNT(*) as c FROM dean_messages WHERE is_read = 0")->fetch_assoc()['c'];
}

// View single message
$view_message = null;
if (isset($_GET['view'])) {
    $view_id = intval($_GET['view']);
    $table = ($tab === 'dean') ? 'dean_messages' : 'contact_messages';
    $stmt = $conn->prepare("SELECT * FROM $table WHERE id = ?");
    $stmt->bind_param("i", $view_id);
    $stmt->execute();
    $view_message = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    // Mark as read
    if ($view_message && !$view_message['is_read']) {
        $stmt = $conn->prepare("UPDATE $table SET is_read = 1 WHERE id = ?");
        $stmt->bind_param("i", $view_id);
        $stmt->execute();
        $stmt->close();
    }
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
        .tabs { display: flex; gap: 5px; margin-bottom: 20px; }
        .tab-btn { padding: 10px 20px; border: 1px solid #d1d5db; border-radius: 8px 8px 0 0; background: #f3f4f6; color: #374151; text-decoration: none; font-weight: 500; display: flex; align-items: center; gap: 8px; }
        .tab-btn.active { background: white; border-bottom: 2px solid white; color: #2563eb; font-weight: 600; }
        .tab-badge { background: #ef4444; color: white; padding: 2px 8px; border-radius: 20px; font-size: 11px; }
        .content-card { background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid #e5e7eb; }
        .card-header h2 { font-size: 18px; color: #1f2937; display: flex; align-items: center; gap: 10px; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        .data-table th { background: #f8fafc; font-weight: 600; color: #374151; font-size: 13px; }
        .data-table tbody tr:hover { background: #f8fafc; }
        .data-table tbody tr.unread { background: #eff6ff; font-weight: 600; }
        .data-table tbody tr.unread:hover { background: #dbeafe; }
        .action-btns { display: flex; gap: 8px; }
        .btn-sm { padding: 6px 12px; font-size: 12px; border-radius: 6px; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .btn-primary { background: #3b82f6; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-success { background: #10b981; color: white; }
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .message-view { background: white; border-radius: 12px; padding: 30px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .message-view .meta { color: #6b7280; font-size: 14px; margin-bottom: 15px; }
        .message-view .meta span { margin-right: 20px; }
        .message-view .body { background: #f8fafc; padding: 20px; border-radius: 8px; line-height: 1.8; }
        .table-responsive { overflow-x: auto; }
        .empty-state { text-align: center; padding: 60px 20px; color: #9ca3af; }
        .empty-state i { font-size: 48px; margin-bottom: 15px; display: block; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>
        
        <main class="admin-main">
            <div class="admin-header">
                <h1><i class="fas fa-envelope"></i> จัดการข้อความ</h1>
                <p>ดูและจัดการข้อความจากผู้เยี่ยมชมเว็บไซต์</p>
            </div>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>
            
            <!-- Tabs -->
            <div class="tabs">
                <a href="?tab=contact" class="tab-btn <?php echo $tab === 'contact' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope"></i> ข้อความติดต่อ
                    <?php if ($contact_count > 0): ?><span class="tab-badge"><?php echo $contact_count; ?></span><?php endif; ?>
                </a>
                <a href="?tab=dean" class="tab-btn <?php echo $tab === 'dean' ? 'active' : ''; ?>">
                    <i class="fas fa-user-tie"></i> สายตรงคณบดี
                    <?php if ($dean_count > 0): ?><span class="tab-badge"><?php echo $dean_count; ?></span><?php endif; ?>
                </a>
            </div>
            
            <?php if ($view_message): ?>
                <!-- View Single Message -->
                <div class="message-view">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h2><?php echo htmlspecialchars($view_message['subject'] ?? 'ไม่มีหัวข้อ'); ?></h2>
                        <a href="?tab=<?php echo $tab; ?>" class="btn-sm btn-primary"><i class="fas fa-arrow-left"></i> กลับ</a>
                    </div>
                    <div class="meta">
                        <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($view_message['name'] ?? $view_message['sender_name'] ?? ''); ?></span>
                        <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($view_message['email'] ?? $view_message['sender_email'] ?? ''); ?></span>
                        <?php if (!empty($view_message['sender_phone'])): ?>
                            <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($view_message['sender_phone']); ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-clock"></i> <?php echo format_thai_date($view_message['created_at']); ?></span>
                    </div>
                    <div class="body">
                        <?php echo nl2br(htmlspecialchars($view_message['message'])); ?>
                    </div>
                </div>
            <?php else: ?>
                <!-- Messages List -->
                <div class="content-card">
                    <div class="card-header">
                        <h2><i class="fas fa-list"></i> รายการข้อความ <?php echo ($tab === 'dean') ? '(สายตรงคณบดี)' : '(ติดต่อเรา)'; ?></h2>
                        <?php if ($unread_count > 0): ?>
                            <a href="?tab=<?php echo $tab; ?>&readall=1" class="btn-sm btn-success"><i class="fas fa-check-double"></i> อ่านทั้งหมด</a>
                        <?php endif; ?>
                    </div>
                    
                    <div class="table-responsive">
                        <?php if ($messages && $messages->num_rows > 0): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>สถานะ</th>
                                        <th>ชื่อผู้ส่ง</th>
                                        <th>อีเมล</th>
                                        <th>หัวข้อ</th>
                                        <th>วันที่</th>
                                        <th>จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($msg = $messages->fetch_assoc()): ?>
                                        <tr class="<?php echo $msg['is_read'] ? '' : 'unread'; ?>">
                                            <td>
                                                <?php if (!$msg['is_read']): ?>
                                                    <span style="color: #3b82f6;"><i class="fas fa-circle" style="font-size: 8px;"></i> ใหม่</span>
                                                <?php else: ?>
                                                    <span style="color: #9ca3af;"><i class="far fa-circle" style="font-size: 8px;"></i> อ่านแล้ว</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($msg['name'] ?? $msg['sender_name'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($msg['email'] ?? $msg['sender_email'] ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars(truncate_text($msg['subject'] ?? $msg['message'], 60)); ?></td>
                                            <td><?php echo time_ago($msg['created_at']); ?></td>
                                            <td>
                                                <div class="action-btns">
                                                    <a href="?tab=<?php echo $tab; ?>&view=<?php echo $msg['id']; ?>" class="btn-sm btn-primary" title="ดู">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="?tab=<?php echo $tab; ?>&delete=<?php echo $msg['id']; ?>" class="btn-sm btn-danger" title="ลบ"
                                                       onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบข้อความนี้?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <h3>ไม่มีข้อความ</h3>
                                <p>ยังไม่มีข้อความในหมวดนี้</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
