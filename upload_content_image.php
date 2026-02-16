<?php
/**
 * AJAX Endpoint for uploading content images
 */

header('Content-Type: application/json');

require_once __DIR__ . '/bootstrap.php';

// Check if logged in
if (!Auth::check()) {
    echo json_encode(['success' => false, 'message' => 'ไม่ได้เข้าสู่ระบบ']);
    exit;
}

// Check if file uploaded
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== 0) {
    $error_msg = 'ไม่พบไฟล์รูปภาพ';
    if (isset($_FILES['image']['error'])) {
        switch ($_FILES['image']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error_msg = 'ไฟล์มีขนาดใหญ่เกินไป';
                break;
            case UPLOAD_ERR_NO_FILE:
                $error_msg = 'ไม่ได้เลือกไฟล์';
                break;
        }
    }
    echo json_encode(['success' => false, 'message' => $error_msg]);
    exit;
}

// Upload the image
$upload_result = upload_image($_FILES['image'], NEWS_UPLOAD_DIR);

if ($upload_result['success']) {
    echo json_encode([
        'success' => true,
        'filepath' => $upload_result['filepath'],
        'filename' => $upload_result['filename'],
        'message' => 'อัพโหลดสำเร็จ'
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => $upload_result['message']
    ]);
}
