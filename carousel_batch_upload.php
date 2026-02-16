<?php
/**
 * Batch Carousel Upload - Upload 5 images at once
 * Temporary tool - delete after use
 */
require_once __DIR__ . '/bootstrap.php';
Auth::requireAuth();

$message = '';
$message_type = '';

// Get existing carousel items
$carousel = $conn->query("SELECT id, title, sort_order FROM carousel ORDER BY sort_order ASC LIMIT 5");
$items = [];
if ($carousel) {
    while ($row = $carousel->fetch_assoc()) {
        $items[] = $row;
    }
}

// Handle upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['images'])) {
    $uploaded = 0;
    $errors = [];
    
    for ($i = 0; $i < count($_FILES['images']['name']); $i++) {
        if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) continue;
        if (empty($_FILES['images']['name'][$i])) continue;
        
        $tmp = $_FILES['images']['tmp_name'][$i];
        $ext = strtolower(pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION));
        
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $errors[] = $_FILES['images']['name'][$i] . ': ไม่ใช่ไฟล์รูปภาพ';
            continue;
        }
        
        $filename = uniqid() . '_' . time() . '.' . $ext;
        $dest = ROOT_PATH . '/uploads/carousel/' . $filename;
        $db_path = 'uploads/carousel/' . $filename;
        
        if (move_uploaded_file($tmp, $dest)) {
            if (isset($items[$i])) {
                // Update existing carousel item
                $stmt = $conn->prepare("UPDATE carousel SET image = ? WHERE id = ?");
                $stmt->bind_param("si", $db_path, $items[$i]['id']);
                $stmt->execute();
                $stmt->close();
            } else {
                // Insert new carousel item
                $title = $_POST['titles'][$i] ?? 'Slide ' . ($i + 1);
                $sort = $i + 1;
                $stmt = $conn->prepare("INSERT INTO carousel (title, image, sort_order, is_active) VALUES (?, ?, ?, 1)");
                $stmt->bind_param("ssi", $title, $db_path, $sort);
                $stmt->execute();
                $stmt->close();
            }
            $uploaded++;
        } else {
            $errors[] = $_FILES['images']['name'][$i] . ': อัปโหลดล้มเหลว';
        }
    }
    
    if ($uploaded > 0) {
        $message = "อัปโหลดสำเร็จ $uploaded รูป!";
        $message_type = 'success';
        // Refresh items
        $carousel = $conn->query("SELECT id, title, sort_order FROM carousel ORDER BY sort_order ASC LIMIT 5");
        $items = [];
        if ($carousel) while ($row = $carousel->fetch_assoc()) $items[] = $row;
    }
    if (!empty($errors)) {
        $message .= ' Errors: ' . implode(', ', $errors);
        $message_type = $uploaded > 0 ? 'success' : 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>อัปโหลดรูป Carousel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Prompt', sans-serif; background: #f0f2f5; min-height: 100vh; padding: 30px; }
        .container { max-width: 900px; margin: 0 auto; }
        h1 { color: #0e7a6e; margin-bottom: 8px; font-size: 28px; }
        .subtitle { color: #666; margin-bottom: 30px; font-size: 14px; }
        
        .msg { padding: 15px 20px; border-radius: 12px; margin-bottom: 20px; font-weight: 500; }
        .msg.success { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .msg.error { background: #fee2e2; color: #991b1b; border-left: 4px solid #ef4444; }
        
        .upload-form { background: #fff; border-radius: 16px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        
        .drop-zone {
            border: 3px dashed #0e7a6e;
            border-radius: 16px;
            padding: 50px 30px;
            text-align: center;
            background: #f0faf8;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 25px;
        }
        .drop-zone:hover, .drop-zone.dragover {
            background: #d5f0ec;
            border-color: #0a5e54;
            transform: scale(1.01);
        }
        .drop-zone i { font-size: 48px; color: #0e7a6e; margin-bottom: 15px; display: block; }
        .drop-zone p { color: #333; font-size: 16px; margin-bottom: 8px; }
        .drop-zone small { color: #888; }
        
        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .preview-item {
            position: relative;
            border-radius: 12px;
            overflow: hidden;
            background: #f8f8f8;
            border: 2px solid #e0e0e0;
            aspect-ratio: 16/10;
        }
        .preview-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .preview-item .label {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0,0,0,0.7);
            color: #fff;
            padding: 6px 10px;
            font-size: 11px;
            text-align: center;
        }
        .preview-item .remove {
            position: absolute;
            top: 5px;
            right: 5px;
            width: 24px;
            height: 24px;
            background: #ef4444;
            color: #fff;
            border: none;
            border-radius: 50%;
            cursor: pointer;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .btn-upload {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: linear-gradient(135deg, #0e7a6e, #0a5e54);
            color: #fff;
            padding: 14px 40px;
            border: none;
            border-radius: 30px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.3s;
        }
        .btn-upload:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(14,122,110,0.4); }
        .btn-upload:disabled { background: #ccc; cursor: not-allowed; transform: none; box-shadow: none; }
        
        .actions { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; }
        .btn-link { color: #0e7a6e; text-decoration: none; font-weight: 600; font-size: 14px; }
        .btn-link:hover { text-decoration: underline; }
        
        .warn { margin-top: 20px; padding: 12px 18px; background: #fef3c7; border-radius: 10px; color: #92400e; font-size: 13px; }
        .warn i { margin-right: 6px; }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-images"></i> อัปโหลดรูป Carousel</h1>
        <p class="subtitle">เลือก 5 รูปพร้อมกัน หรือลากวางไฟล์ ระบบจะอัปเดต Carousel ทั้ง 5 สไลด์ให้อัตโนมัติ</p>
        
        <?php if ($message): ?>
            <div class="msg <?php echo $message_type; ?>"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <div class="upload-form">
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <?php echo CSRF::field(); ?>
                <div class="drop-zone" id="dropZone">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p>ลากวางรูปภาพ 5 รูปที่นี่</p>
                    <small>หรือคลิกเพื่อเลือกไฟล์ (JPG, PNG, WEBP)</small>
                    <input type="file" name="images[]" id="fileInput" multiple accept="image/*" style="display:none">
                </div>
                
                <div class="preview-grid" id="previewGrid"></div>
                
                <div class="actions">
                    <button type="submit" class="btn-upload" id="btnUpload" disabled>
                        <i class="fas fa-upload"></i> อัปโหลดทั้งหมด
                    </button>
                    <a href="carousel_manage.php" class="btn-link"><i class="fas fa-arrow-left"></i> กลับไปจัดการ Carousel</a>
                    <a href="../index.php" class="btn-link"><i class="fas fa-home"></i> ดูหน้าแรก</a>
                </div>
            </form>
            
            <div class="warn">
                <i class="fas fa-info-circle"></i>
                รูปจะถูกอัปเดตตามลำดับที่เลือก: รูปที่ 1 → Slide 1, รูปที่ 2 → Slide 2, ... 
                รองรับ JPG, PNG, WEBP ขนาดไม่เกิน 10MB ต่อรูป
            </div>
        </div>
    </div>
    
    <script>
    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('fileInput');
    const previewGrid = document.getElementById('previewGrid');
    const btnUpload = document.getElementById('btnUpload');
    const form = document.getElementById('uploadForm');
    let selectedFiles = [];
    
    const slideNames = [
        <?php foreach ($items as $item): ?>
        "<?php echo addslashes($item['title']); ?>",
        <?php endforeach; ?>
    ];
    
    dropZone.addEventListener('click', () => fileInput.click());
    dropZone.addEventListener('dragover', (e) => { e.preventDefault(); dropZone.classList.add('dragover'); });
    dropZone.addEventListener('dragleave', () => dropZone.classList.remove('dragover'));
    dropZone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropZone.classList.remove('dragover');
        handleFiles(e.dataTransfer.files);
    });
    fileInput.addEventListener('change', () => handleFiles(fileInput.files));
    
    function handleFiles(files) {
        selectedFiles = Array.from(files).slice(0, 5);
        renderPreviews();
    }
    
    function renderPreviews() {
        previewGrid.innerHTML = '';
        const dt = new DataTransfer();
        
        selectedFiles.forEach((file, i) => {
            dt.items.add(file);
            const div = document.createElement('div');
            div.className = 'preview-item';
            
            const img = document.createElement('img');
            img.src = URL.createObjectURL(file);
            div.appendChild(img);
            
            const label = document.createElement('div');
            label.className = 'label';
            label.textContent = slideNames[i] ? 'Slide ' + (i+1) + ': ' + slideNames[i] : 'Slide ' + (i+1);
            div.appendChild(label);
            
            const btn = document.createElement('button');
            btn.className = 'remove';
            btn.type = 'button';
            btn.innerHTML = '<i class="fas fa-times"></i>';
            btn.onclick = () => { selectedFiles.splice(i, 1); renderPreviews(); };
            div.appendChild(btn);
            
            previewGrid.appendChild(div);
        });
        
        fileInput.files = dt.files;
        btnUpload.disabled = selectedFiles.length === 0;
        
        if (selectedFiles.length > 0) {
            dropZone.querySelector('p').textContent = selectedFiles.length + ' รูปพร้อมอัปโหลด';
        } else {
            dropZone.querySelector('p').textContent = 'ลากวางรูปภาพ 5 รูปที่นี่';
        }
    }
    </script>
</body>
</html>
