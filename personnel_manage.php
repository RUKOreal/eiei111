<?php
/**
 * Personnel Management Page - จัดการบุคลากร
 * คณะนิติศาสตร์ มหาวิทยาลัยสวนดุสิต
 */

require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$page_title = 'จัดการบุคลากร';
$success_message = '';
$error_message = '';

// Department options
$departments = [
    'คณะกรรมการบริหาร' => 'คณะกรรมการบริหาร',
    'สายสนับสนุน' => 'สายสนับสนุน',
    'หลักสูตรนิติศาสตรบัณฑิต' => 'หลักสูตรนิติศาสตรบัณฑิต',
    'หลักสูตรรัฐศาสตรบัณฑิต' => 'หลักสูตรรัฐศาสตรบัณฑิต',
    'หลักสูตรรัฐประศาสนศาสตรบัณฑิต' => 'หลักสูตรรัฐประศาสนศาสตรบัณฑิต',
    'หลักสูตรกฎหมายมหาชนและการบริหารงานยุติธรรม' => 'หลักสูตรกฎหมายมหาชนฯ',
    'วิทยากร' => 'วิทยากร/อาจารย์พิเศษ'
];

// Handle Delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    if ($id > 0) {
        // Get photo path to delete
        $stmt = $conn->prepare("SELECT photo FROM personnel WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $personnel = $result->fetch_assoc();
        $stmt->close();
        
        // Delete photo file
        if ($personnel && $personnel['photo'] && file_exists('../' . $personnel['photo'])) {
            @unlink('../' . $personnel['photo']);
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM personnel WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $success_message = 'ลบข้อมูลบุคลากรเรียบร้อยแล้ว';
        } else {
            $error_message = 'เกิดข้อผิดพลาดในการลบข้อมูล: ' . $stmt->error;
        }
        $stmt->close();
    }
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name_prefix = sanitize_input($_POST['name_prefix'] ?? '');
    $first_name = sanitize_input($_POST['first_name']);
    $last_name = sanitize_input($_POST['last_name']);
    $position = sanitize_input($_POST['position'] ?? '');
    $academic_rank = sanitize_input($_POST['academic_rank'] ?? '');
    $department = sanitize_input($_POST['department']);
    $email = sanitize_input($_POST['email'] ?? '');
    $phone = sanitize_input($_POST['phone'] ?? '');
    $education = $_POST['education'] ?? '';
    $expertise = $_POST['expertise'] ?? '';
    $display_order = intval($_POST['display_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    $photo = '';
    
    // Handle photo upload
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $upload_dir = 'uploads/personnel/' . $department . '/';
        
        // Create directory if not exists
        if (!is_dir('../' . $upload_dir)) {
            mkdir('../' . $upload_dir, 0755, true);
        }
        
        $file_ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (in_array($file_ext, $allowed)) {
            $new_filename = time() . '_' . preg_replace('/[^a-zA-Z0-9]/', '', $first_name . $last_name) . '.' . $file_ext;
            $upload_path = '../' . $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_path)) {
                $photo = $upload_dir . $new_filename;
            } else {
                $error_message = 'ไม่สามารถอัพโหลดรูปภาพได้';
            }
        } else {
            $error_message = 'ประเภทไฟล์ไม่ถูกต้อง (อนุญาตเฉพาะ jpg, png, gif, webp)';
        }
    }
    
    if (!$error_message) {
        if (isset($_POST['personnel_id']) && $_POST['personnel_id']) {
            // Update
            $id = intval($_POST['personnel_id']);
            
            if ($photo) {
                // Delete old photo
                $stmt = $conn->prepare("SELECT photo FROM personnel WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $old = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                
                if ($old && $old['photo'] && file_exists('../' . $old['photo'])) {
                    @unlink('../' . $old['photo']);
                }
                
                $stmt = $conn->prepare("UPDATE personnel SET name_prefix=?, first_name=?, last_name=?, position=?, academic_rank=?, department=?, email=?, phone=?, education=?, expertise=?, display_order=?, is_active=?, photo=? WHERE id=?");
                $stmt->bind_param("sssssssssssiis", $name_prefix, $first_name, $last_name, $position, $academic_rank, $department, $email, $phone, $education, $expertise, $display_order, $is_active, $photo, $id);
            } else {
                $stmt = $conn->prepare("UPDATE personnel SET name_prefix=?, first_name=?, last_name=?, position=?, academic_rank=?, department=?, email=?, phone=?, education=?, expertise=?, display_order=?, is_active=? WHERE id=?");
                $stmt->bind_param("sssssssssssii", $name_prefix, $first_name, $last_name, $position, $academic_rank, $department, $email, $phone, $education, $expertise, $display_order, $is_active, $id);
            }
            
            if ($stmt->execute()) {
                $success_message = 'แก้ไขข้อมูลบุคลากรเรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาดในการแก้ไขข้อมูล: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            // Insert
            $stmt = $conn->prepare("INSERT INTO personnel (name_prefix, first_name, last_name, position, academic_rank, department, email, phone, education, expertise, display_order, is_active, photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssssssis", $name_prefix, $first_name, $last_name, $position, $academic_rank, $department, $email, $phone, $education, $expertise, $display_order, $is_active, $photo);
            
            if ($stmt->execute()) {
                $success_message = 'เพิ่มข้อมูลบุคลากรเรียบร้อยแล้ว';
            } else {
                $error_message = 'เกิดข้อผิดพลาดในการเพิ่มข้อมูล: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Filter by department
$filter_dept = isset($_GET['filter']) ? sanitize_input($_GET['filter']) : '';

// Get personnel list
$sql = "SELECT * FROM personnel";
if ($filter_dept) {
    $sql .= " WHERE department = '" . $conn->real_escape_string($filter_dept) . "'";
}
$sql .= " ORDER BY department, display_order, first_name";
$personnel_list = $conn->query($sql);

// Get personnel for edit
$edit_personnel = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_personnel = $conn->query("SELECT * FROM personnel WHERE id = $edit_id")->fetch_assoc();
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
    <style>
        /* ===== Personnel Page — Navy Blue & Gold Theme ===== */
        :root {
            --navy:        #1B2A4A;
            --navy-light:  #2C4070;
            --navy-dark:   #111D35;
            --gold:        #C8A951;
            --gold-hover:  #B8963E;
            --gold-light:  #F5EDD6;
            --bg:          #F3F4F6;
            --white:       #FFFFFF;
            --text:        #1F2937;
            --text-sec:    #6B7280;
            --border:      #D1D5DB;
            --border-light:#E5E7EB;
            --success-bg:  #D1FAE5;
            --success-tx:  #065F46;
            --error-bg:    #FEE2E2;
            --error-tx:    #991B1B;
            --radius:      10px;
            --radius-lg:   16px;
            --shadow:      0 1px 3px rgba(0,0,0,.06), 0 4px 16px rgba(0,0,0,.04);
            --shadow-lg:   0 4px 24px rgba(27,42,74,.10);
            --transition:  .25s ease;
        }

        /* Override admin.css font for this page */
        body { font-family: 'Prompt', sans-serif; background: var(--bg); overflow-x: hidden; }

        /* Fix horizontal overflow */
        .admin-wrapper {
            max-width: 100vw;
            overflow-x: hidden;
        }
        .admin-main {
            max-width: calc(100vw - 270px);
            overflow-x: hidden;
            box-sizing: border-box;
        }

        /* ---- Page Header ---- */
        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 28px;
        }
        .page-header-left h1 {
            font-size: 26px;
            font-weight: 700;
            color: var(--navy);
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 0 0 4px;
        }
        .page-header-left h1 i {
            font-size: 22px;
            background: var(--navy);
            color: var(--gold);
            width: 42px; height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius);
        }
        .page-header-left p {
            color: var(--text-sec);
            font-size: 14px;
            margin: 0;
        }
        .breadcrumb {
            font-size: 13px;
            color: var(--text-sec);
        }
        .breadcrumb a {
            color: var(--navy-light);
            text-decoration: none;
        }
        .breadcrumb a:hover { text-decoration: underline; }
        .breadcrumb span { margin: 0 6px; }

        /* ---- Alerts ---- */
        .pm-alert {
            padding: 14px 20px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 500;
            animation: slideDown .35s ease;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .pm-alert-success { background: var(--success-bg); color: var(--success-tx); border-left: 4px solid #10B981; }
        .pm-alert-error   { background: var(--error-bg);   color: var(--error-tx);   border-left: 4px solid #EF4444; }

        /* ---- Form Card ---- */
        .form-card {
            background: var(--white);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            margin-bottom: 32px;
            overflow: hidden;
        }
        .form-card-header {
            background: linear-gradient(135deg, var(--navy), var(--navy-light));
            padding: 22px 32px;
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .form-card-header i {
            font-size: 20px;
            color: var(--gold);
        }
        .form-card-header h2 {
            color: #FFF;
            font-size: 18px;
            font-weight: 600;
            margin: 0;
        }
        .form-card-header .edit-badge {
            background: var(--gold);
            color: var(--navy-dark);
            font-size: 11px;
            font-weight: 700;
            padding: 3px 12px;
            border-radius: 20px;
            margin-left: auto;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        .form-card-body {
            padding: 32px;
            overflow-x: hidden;
            box-sizing: border-box;
        }

        /* ---- Section Headings ---- */
        .section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 15px;
            font-weight: 600;
            color: var(--navy);
            margin: 0 0 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--border-light);
        }
        .section-title i {
            color: var(--gold);
            font-size: 16px;
        }
        .section-title .required-note {
            font-size: 11px;
            font-weight: 400;
            color: var(--text-sec);
            margin-left: auto;
        }
        .form-section {
            margin-bottom: 32px;
        }
        .form-section:last-child { margin-bottom: 0; }
        .section-divider {
            border: none;
            border-top: 1px dashed var(--border);
            margin: 32px 0;
        }

        /* ---- Grid ---- */
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; max-width: 100%; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; max-width: 100%; }
        .grid-4 { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 20px; max-width: 100%; }
        .grid-personal { display: grid; grid-template-columns: 1fr 2fr; gap: 32px; }

        @media (max-width: 900px) {
            .grid-personal { grid-template-columns: 1fr; }
            .grid-3, .grid-4 { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 640px) {
            .grid-2, .grid-3, .grid-4 { grid-template-columns: 1fr; }
            .form-card-body { padding: 20px; }
        }

        /* ---- Form Groups ---- */
        .fg { margin-bottom: 18px; }
        .fg label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            font-size: 13px;
            color: var(--text);
        }
        .fg label .req { color: #EF4444; margin-left: 2px; }
        .fg input[type="text"],
        .fg input[type="email"],
        .fg input[type="number"],
        .fg input[type="tel"],
        .fg select,
        .fg textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            font-family: 'Prompt', sans-serif;
            color: var(--text);
            background: var(--white);
            transition: border var(--transition), box-shadow var(--transition);
            outline: none;
            box-sizing: border-box;
        }
        .fg input:focus,
        .fg select:focus,
        .fg textarea:focus {
            border-color: var(--navy-light);
            box-shadow: 0 0 0 3px rgba(44,64,112,.12);
        }
        .fg input::placeholder,
        .fg textarea::placeholder {
            color: #9CA3AF;
        }
        .fg textarea {
            min-height: 90px;
            resize: vertical;
        }
        .fg select {
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            padding-right: 36px;
        }
        .fg .help-text {
            font-size: 12px;
            color: var(--text-sec);
            margin-top: 4px;
        }

        /* ---- Photo Upload Area ---- */
        .photo-upload-area {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .photo-dropzone {
            width: 180px;
            height: 200px;
            border: 2px dashed var(--border);
            border-radius: var(--radius-lg);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: border var(--transition), background var(--transition);
            background: #FAFBFC;
            position: relative;
            overflow: hidden;
        }
        .photo-dropzone:hover {
            border-color: var(--navy-light);
            background: #F0F4FF;
        }
        .photo-dropzone.has-image {
            border-style: solid;
            border-color: var(--gold);
        }
        .photo-dropzone .placeholder-icon {
            font-size: 36px;
            color: var(--border);
            margin-bottom: 8px;
            transition: color var(--transition);
        }
        .photo-dropzone:hover .placeholder-icon {
            color: var(--navy-light);
        }
        .photo-dropzone .placeholder-text {
            font-size: 12px;
            color: var(--text-sec);
            text-align: center;
            line-height: 1.5;
        }
        .photo-dropzone .placeholder-text strong {
            color: var(--navy-light);
        }
        .photo-dropzone input[type="file"] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
        }
        .photo-dropzone .preview-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            position: absolute;
            inset: 0;
            border-radius: 14px;
        }
        .photo-dropzone .remove-photo {
            position: absolute;
            top: 8px;
            right: 8px;
            background: rgba(239,68,68,.9);
            color: white;
            border: none;
            width: 26px; height: 26px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 12px;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2;
        }
        .photo-dropzone.has-image .remove-photo { display: flex; }
        .photo-hint {
            font-size: 11px;
            color: var(--text-sec);
            margin-top: 10px;
            text-align: center;
        }

        /* ---- Education Dynamic Rows ---- */
        .edu-rows { margin-top: 8px; overflow-x: hidden; }
        .edu-row {
            display: grid;
            grid-template-columns: 140px 1fr 160px 36px;
            gap: 12px;
            align-items: start;
            margin-bottom: 10px;
            animation: fadeIn .25s ease;
            max-width: 100%;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @media (max-width: 768px) {
            .edu-row { grid-template-columns: 1fr; }
        }
        .edu-row input, .edu-row select {
            padding: 9px 12px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 13px;
            font-family: 'Prompt', sans-serif;
            color: var(--text);
            outline: none;
            transition: border var(--transition), box-shadow var(--transition);
            box-sizing: border-box;
            width: 100%;
        }
        .edu-row input:focus, .edu-row select:focus {
            border-color: var(--navy-light);
            box-shadow: 0 0 0 3px rgba(44,64,112,.12);
        }
        .edu-row select {
            appearance: none;
            -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-color: #fff;
            padding-right: 32px;
        }
        .edu-remove-btn {
            width: 36px; height: 36px;
            border: 1.5px solid #FCA5A5;
            background: #FFF5F5;
            color: #EF4444;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all var(--transition);
            font-size: 13px;
        }
        .edu-remove-btn:hover { background: #EF4444; color: white; border-color: #EF4444; }
        .add-edu-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 18px;
            border: 1.5px dashed var(--navy-light);
            background: transparent;
            color: var(--navy-light);
            border-radius: 8px;
            font-size: 13px;
            font-family: 'Prompt', sans-serif;
            font-weight: 500;
            cursor: pointer;
            transition: all var(--transition);
            margin-top: 4px;
        }
        .add-edu-btn:hover {
            background: var(--navy-light);
            color: white;
            border-color: var(--navy-light);
        }

        /* Hidden textarea that stores actual data */
        .edu-hidden-textarea { display: none; }

        /* ---- Toggle Switch ---- */
        .toggle-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px 0;
        }
        .toggle-switch {
            position: relative;
            width: 48px; height: 26px;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider {
            position: absolute;
            inset: 0;
            background: var(--border);
            border-radius: 26px;
            cursor: pointer;
            transition: background var(--transition);
        }
        .toggle-slider::before {
            content: '';
            position: absolute;
            width: 20px; height: 20px;
            left: 3px; bottom: 3px;
            background: white;
            border-radius: 50%;
            transition: transform var(--transition);
            box-shadow: 0 1px 3px rgba(0,0,0,.15);
        }
        .toggle-switch input:checked + .toggle-slider {
            background: #10B981;
        }
        .toggle-switch input:checked + .toggle-slider::before {
            transform: translateX(22px);
        }
        .toggle-label {
            font-size: 14px;
            font-weight: 500;
            color: var(--text);
        }
        .toggle-label span {
            font-size: 12px;
            color: var(--text-sec);
            display: block;
        }

        /* ---- Action Buttons ---- */
        .form-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-top: 24px;
            border-top: 1px solid var(--border-light);
            margin-top: 8px;
        }
        .btn-navy {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 32px;
            background: linear-gradient(135deg, var(--navy), var(--navy-light));
            color: #FFF;
            border: none;
            border-radius: var(--radius);
            font-family: 'Prompt', sans-serif;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition);
            box-shadow: 0 2px 8px rgba(27,42,74,.25);
        }
        .btn-navy:hover {
            box-shadow: 0 4px 16px rgba(27,42,74,.35);
            transform: translateY(-1px);
        }
        .btn-gold {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 32px;
            background: var(--gold);
            color: var(--navy-dark);
            border: none;
            border-radius: var(--radius);
            font-family: 'Prompt', sans-serif;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition);
            box-shadow: 0 2px 8px rgba(200,169,81,.25);
        }
        .btn-gold:hover {
            background: var(--gold-hover);
            box-shadow: 0 4px 16px rgba(200,169,81,.35);
            transform: translateY(-1px);
        }
        .btn-ghost {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 28px;
            background: transparent;
            color: var(--text-sec);
            border: 1.5px solid var(--border);
            border-radius: var(--radius);
            font-family: 'Prompt', sans-serif;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            transition: all var(--transition);
            text-decoration: none;
        }
        .btn-ghost:hover {
            background: var(--border-light);
            color: var(--text);
            border-color: #B0B5BE;
        }

        /* ---- Personnel List Card ---- */
        .list-card {
            background: var(--white);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        .list-card-header {
            padding: 20px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid var(--border-light);
            flex-wrap: wrap;
            gap: 14px;
        }
        .list-card-header h2 {
            font-size: 17px;
            font-weight: 600;
            color: var(--navy);
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }
        .list-card-header h2 i {
            color: var(--gold);
        }
        .filter-select {
            padding: 8px 36px 8px 14px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-family: 'Prompt', sans-serif;
            font-size: 13px;
            color: var(--text);
            outline: none;
            appearance: none;
            -webkit-appearance: none;
            background: white url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8.825a.5.5 0 0 1-.354-.146l-4-4a.5.5 0 1 1 .708-.708L6 7.617l3.646-3.646a.5.5 0 1 1 .708.708l-4 4A.5.5 0 0 1 6 8.825Z'/%3E%3C/svg%3E") no-repeat right 12px center;
            transition: border var(--transition);
        }
        .filter-select:focus { border-color: var(--navy-light); }

        /* Table */
        .pm-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .pm-table thead {
            background: linear-gradient(135deg, #F8FAFC, #F1F5F9);
        }
        .pm-table th {
            padding: 13px 14px;
            text-align: left;
            font-weight: 600;
            font-size: 12px;
            color: var(--navy);
            text-transform: uppercase;
            letter-spacing: .4px;
            border-bottom: 2px solid var(--border-light);
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .pm-table td {
            padding: 14px 14px;
            border-bottom: 1px solid #F3F4F6;
            vertical-align: middle;
            font-size: 14px;
            word-break: break-word;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .pm-table tbody tr {
            transition: background var(--transition);
        }
        .pm-table tbody tr:hover {
            background: #F8FAFC;
        }
        .pm-photo {
            width: 44px; height: 44px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--border-light);
        }
        .pm-name-cell .name {
            font-weight: 600;
            color: var(--text);
            font-size: 14px;
        }
        .pm-name-cell .rank {
            font-size: 12px;
            color: var(--text-sec);
        }
        .pm-badge {
            display: inline-block;
            background: #EEF2FF;
            color: var(--navy-light);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .pm-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .pm-status.active   { background: var(--success-bg); color: var(--success-tx); }
        .pm-status.inactive { background: var(--error-bg);   color: var(--error-tx); }
        .pm-actions {
            display: flex;
            gap: 6px;
        }
        .pm-act-btn {
            width: 34px; height: 34px;
            border: none;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 13px;
            transition: all var(--transition);
            text-decoration: none;
        }
        .pm-act-edit {
            background: #FEF3C7;
            color: #D97706;
        }
        .pm-act-edit:hover { background: #F59E0B; color: white; }
        .pm-act-delete {
            background: #FEE2E2;
            color: #EF4444;
        }
        .pm-act-delete:hover { background: #EF4444; color: white; }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-sec);
        }
        .empty-state i {
            font-size: 48px;
            color: var(--border);
            display: block;
            margin-bottom: 16px;
        }
        .empty-state p { margin: 0; font-size: 14px; }

        .table-responsive { overflow-x: auto; max-width: 100%; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="admin-main">

            <!-- Page Header -->
            <div class="page-header">
                <div class="page-header-left">
                    <h1>
                        <i class="fas fa-users"></i>
                        จัดการบุคลากร
                    </h1>
                    <p>เพิ่ม แก้ไข และลบข้อมูลบุคลากรคณะนิติศาสตร์</p>
                </div>
                <div class="breadcrumb">
                    <a href="dashboard.php">แดชบอร์ด</a>
                    <span>/</span>
                    จัดการบุคลากร
                </div>
            </div>

            <!-- Alerts -->
            <?php if ($success_message): ?>
                <div class="pm-alert pm-alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="pm-alert pm-alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <!-- ===================== ADD / EDIT FORM ===================== -->
            <div class="form-card">
                <div class="form-card-header">
                    <i class="fas fa-<?php echo $edit_personnel ? 'user-edit' : 'user-plus'; ?>"></i>
                    <h2><?php echo $edit_personnel ? 'แก้ไขข้อมูลบุคลากร' : 'เพิ่มบุคลากรใหม่'; ?></h2>
                    <?php if ($edit_personnel): ?>
                        <span class="edit-badge">กำลังแก้ไข #<?php echo $edit_personnel['id']; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-card-body">
                    <form method="POST" enctype="multipart/form-data" id="personnelForm">
                        <?php echo CSRF::field(); ?>
                        <?php if ($edit_personnel): ?>
                            <input type="hidden" name="personnel_id" value="<?php echo $edit_personnel['id']; ?>">
                        <?php endif; ?>

                        <!-- ===== Section 1 : Personal Info ===== -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-id-card"></i> ข้อมูลส่วนตัว
                                <span class="required-note"><span style="color:#EF4444;">*</span> = จำเป็นต้องกรอก</span>
                            </h3>

                            <div class="grid-personal">
                                <!-- Left: Photo Upload -->
                                <div class="photo-upload-area">
                                    <div class="photo-dropzone <?php echo ($edit_personnel && $edit_personnel['photo']) ? 'has-image' : ''; ?>" id="photoDropzone">
                                        <?php if ($edit_personnel && $edit_personnel['photo']): ?>
                                            <img src="<?php echo SITE_URL . '/' . $edit_personnel['photo']; ?>" class="preview-img" id="photoPreview" alt="Current photo">
                                        <?php else: ?>
                                            <img src="" class="preview-img" id="photoPreview" alt="" style="display:none;">
                                        <?php endif; ?>
                                        <button type="button" class="remove-photo" id="removePhoto" title="ลบรูป"><i class="fas fa-times"></i></button>
                                        <i class="fas fa-camera placeholder-icon" id="placeholderIcon" <?php echo ($edit_personnel && $edit_personnel['photo']) ? 'style="display:none"' : ''; ?>></i>
                                        <div class="placeholder-text" id="placeholderText" <?php echo ($edit_personnel && $edit_personnel['photo']) ? 'style="display:none"' : ''; ?>>
                                            <strong>คลิกเพื่ออัปโหลด</strong><br>
                                            หรือลากไฟล์มาวาง
                                        </div>
                                        <input type="file" id="photo" name="photo" accept="image/*">
                                    </div>
                                    <div class="photo-hint">JPG, PNG, WebP · ไม่เกิน 2MB</div>
                                </div>

                                <!-- Right: Name Fields -->
                                <div>
                                    <div class="grid-3">
                                        <div class="fg">
                                            <label for="name_prefix">คำนำหน้าชื่อ</label>
                                            <select id="name_prefix" name="name_prefix">
                                                <option value="">-- เลือก --</option>
                                                <option value="นาย" <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'นาย') ? 'selected' : ''; ?>>นาย</option>
                                                <option value="นาง" <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'นาง') ? 'selected' : ''; ?>>นาง</option>
                                                <option value="นางสาว" <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'นางสาว') ? 'selected' : ''; ?>>นางสาว</option>
                                                <option value="ดร." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'ดร.') ? 'selected' : ''; ?>>ดร.</option>
                                                <option value="ผศ." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'ผศ.') ? 'selected' : ''; ?>>ผศ.</option>
                                                <option value="ผศ.ดร." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'ผศ.ดร.') ? 'selected' : ''; ?>>ผศ.ดร.</option>
                                                <option value="รศ." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'รศ.') ? 'selected' : ''; ?>>รศ.</option>
                                                <option value="รศ.ดร." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'รศ.ดร.') ? 'selected' : ''; ?>>รศ.ดร.</option>
                                                <option value="ศ." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'ศ.') ? 'selected' : ''; ?>>ศ.</option>
                                                <option value="ศ.ดร." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'ศ.ดร.') ? 'selected' : ''; ?>>ศ.ดร.</option>
                                                <option value="อาจารย์ ดร." <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'อาจารย์ ดร.') ? 'selected' : ''; ?>>อาจารย์ ดร.</option>
                                                <option value="อาจารย์" <?php echo ($edit_personnel && $edit_personnel['name_prefix'] == 'อาจารย์') ? 'selected' : ''; ?>>อาจารย์</option>
                                            </select>
                                        </div>
                                        <div class="fg">
                                            <label for="first_name">ชื่อ <span class="req">*</span></label>
                                            <input type="text" id="first_name" name="first_name" required placeholder="ชื่อจริง"
                                                   value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['first_name']) : ''; ?>">
                                        </div>
                                        <div class="fg">
                                            <label for="last_name">นามสกุล <span class="req">*</span></label>
                                            <input type="text" id="last_name" name="last_name" required placeholder="นามสกุล"
                                                   value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['last_name']) : ''; ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr class="section-divider">

                        <!-- ===== Section 2 : Position Details ===== -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-briefcase"></i> ตำแหน่งและสังกัด
                            </h3>

                            <div class="grid-2">
                                <div class="fg">
                                    <label for="academic_rank">ตำแหน่งทางวิชาการ</label>
                                    <input type="text" id="academic_rank" name="academic_rank"
                                           placeholder="เช่น ผู้ช่วยศาสตราจารย์, รองศาสตราจารย์"
                                           value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['academic_rank']) : ''; ?>">
                                </div>
                                <div class="fg">
                                    <label for="position">ตำแหน่งบริหาร</label>
                                    <input type="text" id="position" name="position"
                                           placeholder="เช่น หัวหน้าสาขา, รองคณบดี"
                                           value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['position']) : ''; ?>">
                                </div>
                            </div>
                            <div class="grid-2">
                                <div class="fg">
                                    <label for="department">สังกัด/หน่วยงาน <span class="req">*</span></label>
                                    <select id="department" name="department" required>
                                        <option value="">-- เลือกหน่วยงาน --</option>
                                        <?php foreach ($departments as $key => $label): ?>
                                            <option value="<?php echo $key; ?>"
                                                    <?php echo ($edit_personnel && $edit_personnel['department'] == $key) ? 'selected' : ''; ?>>
                                                <?php echo $label; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="fg">
                                    <label for="display_order">ลำดับการแสดงผล</label>
                                    <input type="number" id="display_order" name="display_order" min="0" placeholder="0"
                                           value="<?php echo $edit_personnel ? $edit_personnel['display_order'] : '0'; ?>">
                                    <div class="help-text">ตัวเลขน้อย = แสดงก่อน</div>
                                </div>
                            </div>
                        </div>

                        <hr class="section-divider">

                        <!-- ===== Section 3 : Contact ===== -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-address-book"></i> ข้อมูลติดต่อ
                            </h3>
                            <div class="grid-2">
                                <div class="fg">
                                    <label for="email"><i class="fas fa-envelope" style="color:var(--text-sec);margin-right:4px;font-size:12px;"></i> อีเมล</label>
                                    <input type="email" id="email" name="email" placeholder="example@dusit.ac.th"
                                           value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['email']) : ''; ?>">
                                </div>
                                <div class="fg">
                                    <label for="phone"><i class="fas fa-phone" style="color:var(--text-sec);margin-right:4px;font-size:12px;"></i> เบอร์โทรศัพท์</label>
                                    <input type="tel" id="phone" name="phone" placeholder="0-2244-5xxx"
                                           value="<?php echo $edit_personnel ? htmlspecialchars($edit_personnel['phone']) : ''; ?>">
                                </div>
                            </div>
                        </div>

                        <hr class="section-divider">

                        <!-- ===== Section 4 : Education & Expertise ===== -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-graduation-cap"></i> ประวัติการศึกษาและความเชี่ยวชาญ
                            </h3>

                            <div class="fg">
                                <label>ประวัติการศึกษา</label>
                                <div class="edu-rows" id="eduRows">
                                    <!-- Dynamic rows will be populated by JS -->
                                </div>
                                <button type="button" class="add-edu-btn" id="addEduRow">
                                    <i class="fas fa-plus"></i> เพิ่มวุฒิการศึกษา
                                </button>
                                <textarea class="edu-hidden-textarea" id="education" name="education"><?php echo $edit_personnel ? htmlspecialchars($edit_personnel['education']) : ''; ?></textarea>
                            </div>

                            <div class="fg" style="margin-top: 24px;">
                                <label for="expertise">ความเชี่ยวชาญ</label>
                                <textarea id="expertise" name="expertise" rows="4"
                                          placeholder="กรอกความเชี่ยวชาญ (บรรทัดละ 1 หัวข้อ)&#10;เช่น&#10;กฎหมายแพ่งและพาณิชย์&#10;กฎหมายมหาชน"><?php echo $edit_personnel ? htmlspecialchars($edit_personnel['expertise']) : ''; ?></textarea>
                            </div>
                        </div>

                        <hr class="section-divider">

                        <!-- ===== Status Toggle ===== -->
                        <div class="toggle-wrap">
                            <label class="toggle-switch">
                                <input type="checkbox" id="is_active" name="is_active" value="1"
                                       <?php echo (!$edit_personnel || $edit_personnel['is_active']) ? 'checked' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <div class="toggle-label">
                                แสดงบนเว็บไซต์
                                <span>เปิดเพื่อให้ข้อมูลบุคลากรปรากฏบนหน้าเว็บไซต์สาธารณะ</span>
                            </div>
                        </div>

                        <!-- ===== Action Buttons ===== -->
                        <div class="form-actions">
                            <button type="submit" class="btn-gold">
                                <i class="fas fa-save"></i>
                                <?php echo $edit_personnel ? 'บันทึกการแก้ไข' : 'บันทึกข้อมูลบุคลากร'; ?>
                            </button>
                            <?php if ($edit_personnel): ?>
                                <a href="personnel_manage.php" class="btn-ghost">
                                    <i class="fas fa-times"></i> ยกเลิก
                                </a>
                            <?php else: ?>
                                <button type="reset" class="btn-ghost" id="resetFormBtn">
                                    <i class="fas fa-undo"></i> ล้างฟอร์ม
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ===================== PERSONNEL LIST ===================== -->
            <div class="list-card">
                <div class="list-card-header">
                    <h2><i class="fas fa-list-ul"></i> รายชื่อบุคลากร</h2>
                    <form method="GET">
                        <select name="filter" class="filter-select" onchange="this.form.submit()">
                            <option value="">-- แสดงทั้งหมด --</option>
                            <?php foreach ($departments as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo ($filter_dept == $key) ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="pm-table">
                        <thead>
                            <tr>
                                <th style="width:60px;">รูป</th>
                                <th style="width:22%;">ชื่อ-นามสกุล</th>
                                <th style="width:20%;">ตำแหน่งบริหาร</th>
                                <th style="width:20%;">สังกัด</th>
                                <th style="width:60px;">ลำดับ</th>
                                <th style="width:70px;">สถานะ</th>
                                <th style="width:80px;text-align:center;">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($personnel_list && $personnel_list->num_rows > 0): ?>
                                <?php while ($person = $personnel_list->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <?php if ($person['photo']): ?>
                                                <img src="<?php echo SITE_URL . '/' . implode('/', array_map('rawurlencode', explode('/', $person['photo']))); ?>" class="pm-photo" alt="">
                                            <?php else: ?>
                                                <div class="pm-photo" style="background:var(--border-light);display:flex;align-items:center;justify-content:center;">
                                                    <i class="fas fa-user" style="color:var(--border);font-size:18px;"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="pm-name-cell">
                                                <div class="name"><?php echo htmlspecialchars($person['name_prefix'] . $person['first_name'] . ' ' . $person['last_name']); ?></div>
                                                <?php if ($person['academic_rank']): ?>
                                                    <div class="rank"><?php echo htmlspecialchars($person['academic_rank']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($person['position'] ?: '-'); ?></td>
                                        <td><span class="pm-badge"><?php echo htmlspecialchars($person['department']); ?></span></td>
                                        <td style="text-align:center;"><?php echo $person['display_order']; ?></td>
                                        <td>
                                            <?php if ($person['is_active']): ?>
                                                <span class="pm-status active"><i class="fas fa-circle" style="font-size:6px;"></i> แสดง</span>
                                            <?php else: ?>
                                                <span class="pm-status inactive"><i class="fas fa-circle" style="font-size:6px;"></i> ซ่อน</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="pm-actions" style="justify-content:center;">
                                                <a href="?edit=<?php echo $person['id']; ?>" class="pm-act-btn pm-act-edit" title="แก้ไข">
                                                    <i class="fas fa-pen"></i>
                                                </a>
                                                <a href="?delete=<?php echo $person['id']; ?><?php echo $filter_dept ? '&filter=' . urlencode($filter_dept) : ''; ?>"
                                                   class="pm-act-btn pm-act-delete" title="ลบ"
                                                   onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบข้อมูลนี้?')">
                                                    <i class="fas fa-trash-alt"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <i class="fas fa-user-slash"></i>
                                            <p>ยังไม่มีข้อมูลบุคลากร</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>

    <!-- ===================== JAVASCRIPT ===================== -->
    <script>
    document.addEventListener('DOMContentLoaded', function () {

        // ---- Photo Upload Preview ----
        const photoInput    = document.getElementById('photo');
        const dropzone      = document.getElementById('photoDropzone');
        const preview       = document.getElementById('photoPreview');
        const removeBtn     = document.getElementById('removePhoto');
        const placeholderI  = document.getElementById('placeholderIcon');
        const placeholderT  = document.getElementById('placeholderText');

        photoInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    dropzone.classList.add('has-image');
                    placeholderI.style.display = 'none';
                    placeholderT.style.display = 'none';
                };
                reader.readAsDataURL(this.files[0]);
            }
        });

        removeBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            photoInput.value = '';
            preview.src = '';
            preview.style.display = 'none';
            dropzone.classList.remove('has-image');
            placeholderI.style.display = '';
            placeholderT.style.display = '';
        });

        // ---- Dynamic Education Rows ----
        const eduContainer  = document.getElementById('eduRows');
        const eduTextarea   = document.getElementById('education');
        const addEduBtn     = document.getElementById('addEduRow');

        const degreeOptions = [
            { value: 'ปริญญาตรี', label: 'ปริญญาตรี' },
            { value: 'ปริญญาโท',  label: 'ปริญญาโท' },
            { value: 'ปริญญาเอก', label: 'ปริญญาเอก' },
            { value: 'อื่นๆ',      label: 'อื่นๆ' }
        ];

        function createEduRow(degree, detail, institution) {
            const row = document.createElement('div');
            row.className = 'edu-row';

            // Degree select
            let selectHTML = '<select class="edu-degree">';
            selectHTML += '<option value="">ระดับ</option>';
            degreeOptions.forEach(opt => {
                selectHTML += '<option value="' + opt.value + '"' + (opt.value === degree ? ' selected' : '') + '>' + opt.label + '</option>';
            });
            selectHTML += '</select>';

            row.innerHTML = selectHTML +
                '<input type="text" class="edu-detail" placeholder="สาขาวิชา / ชื่อปริญญา" value="' + escapeAttr(detail) + '">' +
                '<input type="text" class="edu-inst" placeholder="สถาบัน" value="' + escapeAttr(institution) + '">' +
                '<button type="button" class="edu-remove-btn" title="ลบ"><i class="fas fa-times"></i></button>';

            row.querySelector('.edu-remove-btn').addEventListener('click', function () {
                row.remove();
                syncEduToTextarea();
            });

            row.querySelectorAll('input, select').forEach(el => {
                el.addEventListener('input', syncEduToTextarea);
                el.addEventListener('change', syncEduToTextarea);
            });

            eduContainer.appendChild(row);
        }

        function syncEduToTextarea() {
            const rows = eduContainer.querySelectorAll('.edu-row');
            const lines = [];
            rows.forEach(r => {
                const deg  = r.querySelector('.edu-degree').value;
                const det  = r.querySelector('.edu-detail').value.trim();
                const inst = r.querySelector('.edu-inst').value.trim();
                if (deg || det || inst) {
                    lines.push([deg, det, inst].filter(Boolean).join(' | '));
                }
            });
            eduTextarea.value = lines.join('\n');
        }

        function escapeAttr(str) {
            return str.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }

        // Populate from existing textarea
        const existingEdu = eduTextarea.value.trim();
        if (existingEdu) {
            existingEdu.split('\n').forEach(line => {
                line = line.trim();
                if (!line) return;
                const parts = line.split('|').map(s => s.trim());
                const degree = parts[0] || '';
                const detail = parts[1] || '';
                const inst   = parts[2] || '';
                // Try to match degree
                const matchedDegree = degreeOptions.find(o => degree.indexOf(o.value) !== -1);
                if (matchedDegree) {
                    createEduRow(matchedDegree.value, detail || degree.replace(matchedDegree.value, '').trim(), inst);
                } else {
                    createEduRow('', degree + (detail ? ' ' + detail : ''), inst);
                }
            });
        } else {
            createEduRow('', '', '');
        }

        addEduBtn.addEventListener('click', function () {
            createEduRow('', '', '');
        });

        // Sync before submit
        document.getElementById('personnelForm').addEventListener('submit', function () {
            syncEduToTextarea();
        });

        // ---- Reset Form ----
        const resetBtn = document.getElementById('resetFormBtn');
        if (resetBtn) {
            resetBtn.addEventListener('click', function (e) {
                e.preventDefault();
                document.getElementById('personnelForm').reset();
                // Reset photo
                removeBtn.click();
                // Reset edu rows
                eduContainer.innerHTML = '';
                createEduRow('', '', '');
                eduTextarea.value = '';
            });
        }

        // ---- Smooth scroll to form on edit ----
        <?php if ($edit_personnel): ?>
        document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
        <?php endif; ?>
    });
    </script>
</body>
</html>
