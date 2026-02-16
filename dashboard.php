<?php
/**
 * Admin Dashboard
 * หน้าหลักผู้ดูแลระบบที่ปลอดภัย
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';

// Require authentication
Auth::requireAuth();

// Get current user
$user = Auth::user();

// Get dashboard statistics using secure Model methods
$stats = [
    'total_news' => News::count(),
    'total_activities' => Activity::count(),
    'total_gallery' => Gallery::count(),
    'total_messages' => ContactMessage::count(['is_read' => 0]),
    'total_personnel' => Personnel::count(['is_active' => 1]),
    'total_carousel' => Carousel::count(['is_active' => 1])
];

// Get recent news
$recentNews = News::raw("SELECT n.*, u.full_name as author_name 
                        FROM news n 
                        LEFT JOIN admin_users u ON n.author_id = u.id 
                        ORDER BY n.created_at DESC LIMIT 5");

$page_title = 'แดชบอร์ด';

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
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="admin-main">
            <!-- Flash Messages -->
            <?php $flash = flash_message(); if ($flash): ?>
                <div class="flash-message flash-<?php echo $flash['type']; ?>" style="padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; background: #d1fae5; color: #065f46;">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($flash['message']); ?>
                </div>
            <?php endif; ?>
            
            <div class="admin-header">
                <h1><i class="fas fa-tachometer-alt"></i> แดชบอร์ด</h1>
                <p>ภาพรวมระบบจัดการเนื้อหา</p>
            </div>
            
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background: #3b82f6;">
                        <i class="fas fa-newspaper"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_news']; ?></h3>
                        <p>ข่าวทั้งหมด</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: #10b981;">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_activities']; ?></h3>
                        <p>กิจกรรม</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: #f59e0b;">
                        <i class="fas fa-images"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_gallery']; ?></h3>
                        <p>รูปภาพ</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background: #ef4444;">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_messages']; ?></h3>
                        <p>ข้อความใหม่</p>
                    </div>
                </div>
            </div>
            
            <!-- Recent News -->
            <div class="content-card">
                <div class="card-header">
                    <h2><i class="fas fa-newspaper"></i> ข่าวล่าสุด</h2>
                    <a href="news_manage.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> เพิ่มข่าวใหม่
                    </a>
                </div>
                
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>หัวข้อข่าว</th>
                                <th>หมวดหมู่</th>
                                <th>วันที่เผยแพร่</th>
                                <th>ยอดดู</th>
                                <th>สถานะ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($news = $recent_news->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($news['title']); ?></td>
                                    <td><span class="badge"><?php echo $news['category']; ?></span></td>
                                    <td><?php echo format_thai_date($news['publish_date'], 'short'); ?></td>
                                    <td><?php echo $news['views']; ?></td>
                                    <td>
                                        <?php if ($news['is_published']): ?>
                                            <span class="status-badge published">เผยแพร่แล้ว</span>
                                        <?php else: ?>
                                            <span class="status-badge draft">แบบร่าง</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
