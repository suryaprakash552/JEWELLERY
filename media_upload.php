<?php
// media_upload.php - Upload and manage restaurant media (photos/videos)

require_once __DIR__ . '/config.php';

$uploadDir = __DIR__ . '/uploads/media/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Database connection
$db = new mysqli(DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT ?? 3306);
if ($db->connect_error) {
    die('Database connection failed: ' . $db->connect_error);
}
$db->set_charset('utf8mb4');

$table = DB_PREFIX . 'restaurant_media';

// Create table if not exists
$db->query("CREATE TABLE IF NOT EXISTS `{$table}` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `url` VARCHAR(500) NOT NULL DEFAULT '',
    `restaurant_ids` TEXT NULL,
    `description` TEXT NULL,
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `date_added` DATETIME NOT NULL,
    `date_modified` DATETIME NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Migrate existing table: add description if missing
$colRes = $db->query("SHOW COLUMNS FROM `{$table}`");
$columns = [];
if ($colRes) {
    while ($col = $colRes->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
}
if (!in_array('description', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `description` TEXT NULL AFTER `restaurant_ids`");
}

session_start();

// Logout (shared session with offer_banners.php)
if (isset($_GET['logout'])) {
    unset($_SESSION['offer_banner_user']);
    header('Location: media_upload.php');
    exit;
}

// Login handler - authenticate against customer table (shared with offer_banners.php)
$loginError = '';
if (isset($_POST['login_email'])) {
    $loginEmail = trim($_POST['login_email'] ?? '');
    $loginPassword = (string)($_POST['login_password'] ?? '');

    $stmt = $db->prepare("SELECT * FROM `" . DB_PREFIX . "customer` WHERE LCASE(`email`) = ? AND `status` = '1'");
    $stmt->bind_param('s', $loginEmail);
    $stmt->execute();
    $customer = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $valid = false;
    if ($customer) {
        $hash = $customer['password'];
        if (password_verify($loginPassword, $hash)) {
            $valid = true;
        } elseif (!empty($customer['salt']) && $hash === sha1($customer['salt'] . sha1($customer['salt'] . sha1($loginPassword)))) {
            // OpenCart legacy salted sha1
            $valid = true;
        } elseif ($hash === md5($loginPassword)) {
            // Legacy md5
            $valid = true;
        }
    }

    if ($valid) {
        $_SESSION['offer_banner_user'] = [
            'customer_id' => $customer['customer_id'],
            'name' => trim($customer['firstname'] . ' ' . $customer['lastname']),
            'email' => $customer['email'],
        ];
        header('Location: media_upload.php');
        exit;
    }

    $loginError = 'Invalid email or password.';
}

// Auth gate - show login page if not authenticated
if (empty($_SESSION['offer_banner_user'])) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - Restaurant Media</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                background: #FAFAFA;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .login-card {
                background: white;
                border-radius: 12px;
                box-shadow: 0 2px 12px rgba(0,0,0,0.08);
                padding: 35px;
                width: 100%;
                max-width: 400px;
            }
            h1 { color: #333; font-size: 24px; margin-bottom: 5px; }
            .subtitle { color: #666; font-size: 14px; margin-bottom: 25px; }
            .form-group { margin-bottom: 18px; }
            label { display: block; margin-bottom: 8px; color: #333; font-weight: 600; font-size: 14px; }
            input[type="email"], input[type="password"] {
                width: 100%;
                padding: 12px 15px;
                border: 2px solid #e0e0e0;
                border-radius: 8px;
                font-size: 15px;
            }
            input:focus { outline: none; border-color: #EF6C00; }
            .btn {
                width: 100%;
                padding: 14px;
                border: none;
                border-radius: 8px;
                font-size: 16px;
                font-weight: 600;
                cursor: pointer;
                background: #EF6C00;
                color: white;
            }
            .btn:hover { background: #d95f00; }
            .error {
                background: #f8d7da;
                color: #721c24;
                border: 1px solid #f5c6cb;
                padding: 12px 15px;
                border-radius: 8px;
                margin-bottom: 20px;
                font-size: 14px;
            }
            .back-link {
                display: inline-block;
                margin-bottom: 15px;
                color: #EF6C00;
                text-decoration: none;
                font-weight: 600;
                font-size: 14px;
            }
            .back-link:hover { text-decoration: underline; }
        </style>
    </head>
    <body>
        <div class="login-card">
            <a href="send_notification.php" class="back-link">&larr; Back to Send Notification</a>
            <h1>Restaurant Media</h1>
            <p class="subtitle">Please login to continue</p>
            <?php if ($loginError): ?>
                <div class="error"><?php echo htmlspecialchars($loginError); ?></div>
            <?php endif; ?>
            <form method="POST" action="media_upload.php">
                <div class="form-group">
                    <label for="login_email">Email</label>
                    <input type="email" id="login_email" name="login_email" required autofocus>
                </div>
                <div class="form-group">
                    <label for="login_password">Password</label>
                    <input type="password" id="login_password" name="login_password" required>
                </div>
                <button type="submit" class="btn">Login</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$message = '';
$messageType = '';
$editMedia = null;

// Load media for editing
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ?");
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editMedia = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Fetch restaurants for selection
$restaurants = [];
$restTable = DB_PREFIX . 'restuarant';
$res = $db->query("SELECT id, name FROM `{$restTable}` WHERE status = 1 ORDER BY name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $restaurants[] = $row;
    }
}

$restaurantMap = [];
foreach ($restaurants as $r) {
    $restaurantMap[$r['id']] = $r['name'];
}

function mediaRestaurants($idsStr, $map) {
    if (empty($idsStr)) return 'All Restaurants';
    $ids = array_filter(array_map('intval', explode(',', $idsStr)));
    $names = [];
    foreach ($ids as $id) {
        $names[] = $map[$id] ?? ('#' . $id);
    }
    return implode(', ', $names);
}

function isMediaImage($url) {
    return (bool)preg_match('/\.(jpg|jpeg|png|gif|webp|bmp|svg)$/i', $url);
}

// Handle delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $db->prepare("SELECT url FROM `{$table}` WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $filePath = __DIR__ . '/' . ltrim($row['url'], '/');
        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }

    $stmt = $db->prepare("DELETE FROM `{$table}` WHERE id = ?");
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    $message = $ok ? 'Media deleted successfully.' : 'Failed to delete media.';
    $messageType = $ok ? 'success' : 'error';
    header('Location: media_upload.php?msg=' . urlencode($message) . '&type=' . $messageType);
    exit;
}

// Handle status toggle
if (isset($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    $stmt = $db->prepare("UPDATE `{$table}` SET status = 1 - status, date_modified = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    header('Location: media_upload.php');
    exit;
}

// Handle edit (update description, restaurants, status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['edit_id'])) {
    $editId = (int)$_POST['edit_id'];
    $restaurantIds = $_POST['restaurant_ids'] ?? [];
    if (!is_array($restaurantIds)) {
        $restaurantIds = [$restaurantIds];
    }
    $restaurantIds = array_map('intval', $restaurantIds);
    $restaurantIdsStr = implode(',', $restaurantIds);
    $description = trim($_POST['description'] ?? '');
    $status = isset($_POST['status']) ? 1 : 0;

    $stmt = $db->prepare("UPDATE `{$table}` SET restaurant_ids=?, description=?, status=?, date_modified=NOW() WHERE id=?");
    $stmt->bind_param('ssii', $restaurantIdsStr, $description, $status, $editId);
    $ok = $stmt->execute();
    $stmt->close();

    $message = $ok ? 'Media updated successfully.' : 'Failed to update media.';
    $messageType = $ok ? 'success' : 'error';
    header('Location: media_upload.php?msg=' . urlencode($message) . '&type=' . $messageType);
    exit;
}

// Handle upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['media'])) {
    $restaurantIds = $_POST['restaurant_ids'] ?? [];
    if (!is_array($restaurantIds)) {
        $restaurantIds = [$restaurantIds];
    }
    $restaurantIds = array_map('intval', $restaurantIds);
    $restaurantIdsStr = implode(',', $restaurantIds);
    $description = trim($_POST['description'] ?? '');
    $status = isset($_POST['status']) ? 1 : 0;

    $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'mp4', 'mov', 'webm', 'm4v', 'avi', 'mkv'];
    $maxSize = 100 * 1024 * 1024; // 100MB

    $uploaded = 0;
    $errors = [];
    $now = date('Y-m-d H:i:s');

    $files = $_FILES['media'];
    $fileCount = is_array($files['name']) ? count($files['name']) : 1;

    for ($i = 0; $i < $fileCount; $i++) {
        $fileName = is_array($files['name']) ? $files['name'][$i] : $files['name'];
        $fileTmp = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
        $fileSize = is_array($files['size']) ? $files['size'][$i] : $files['size'];
        $fileError = is_array($files['error']) ? $files['error'][$i] : $files['error'];

        if ($fileError === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($fileError !== UPLOAD_ERR_OK) {
            $errors[] = "$fileName: upload error (code $fileError)";
            continue;
        }
        if ($fileSize > $maxSize) {
            $errors[] = "$fileName: file too large (max 100MB)";
            continue;
        }

        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt)) {
            $errors[] = "$fileName: file type not allowed";
            continue;
        }

        $safeName = time() . '_' . $i . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
        $destPath = $uploadDir . $safeName;

        if (move_uploaded_file($fileTmp, $destPath)) {
            $url = 'uploads/media/' . $safeName;
            $stmt = $db->prepare("INSERT INTO `{$table}` (url, restaurant_ids, description, status, date_added, date_modified) VALUES (?,?,?,?,?,NOW())");
            $stmt->bind_param('sssis', $url, $restaurantIdsStr, $description, $status, $now);
            $stmt->execute();
            $stmt->close();
            $uploaded++;
        } else {
            $errors[] = "$fileName: failed to save file";
        }
    }

    if ($uploaded > 0) {
        $message = "$uploaded file(s) uploaded successfully.";
        $messageType = 'success';
        if (!empty($errors)) {
            $message .= ' ' . count($errors) . ' file(s) failed.';
        }
    } else {
        $message = 'No files uploaded.' . (!empty($errors) ? ' ' . implode(' | ', $errors) : '');
        $messageType = 'error';
    }

    header('Location: media_upload.php?msg=' . urlencode($message) . '&type=' . $messageType);
    exit;
}

// Fetch media list
$media = [];
$res = $db->query("SELECT * FROM `{$table}` ORDER BY id DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $media[] = $row;
    }
}

if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
    $messageType = $_GET['type'] ?? 'success';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restaurant Media Upload</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #FAFAFA;
            min-height: 100vh;
            padding: 20px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        h1 { color: #333; margin-bottom: 5px; font-size: 28px; }
        .subtitle { color: #666; margin-bottom: 25px; font-size: 14px; }
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            padding: 30px;
            margin-bottom: 30px;
        }
        .form-group { margin-bottom: 18px; }
        label { display: block; margin-bottom: 8px; color: #333; font-weight: 600; font-size: 14px; }
        input[type="file"], select, textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
        }
        input[type="file"]:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #EF6C00;
        }
        .checkbox-list {
            max-height: 180px;
            overflow-y: auto;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 12px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 0;
            cursor: pointer;
            font-size: 14px;
            color: #333;
        }
        .checkbox-item input { width: auto; }
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-primary { background: #EF6C00; color: white; }
        .btn-primary:hover { background: #d95f00; }
        .btn-small { padding: 6px 12px; font-size: 13px; }
        .btn-edit { background: #17a2b8; color: white; text-decoration: none; display: inline-block; }
        .btn-delete { background: #dc3545; color: white; text-decoration: none; display: inline-block; }
        .message {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .table-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th, td { padding: 10px 8px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        th { color: #555; font-weight: 600; }
        .media-thumb {
            width: 90px;
            height: 60px;
            object-fit: cover;
            border-radius: 6px;
            background: #f0f0f0;
        }
        .media-video {
            width: 90px;
            height: 60px;
            border-radius: 6px;
            background: #333;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
        }
        .actions { white-space: nowrap; }
        .actions a, .actions button { margin-right: 5px; }
        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            color: #EF6C00;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover { text-decoration: underline; }
        .file-hint { font-size: 12px; color: #888; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div>
                <a href="send_notification.php" class="back-link">&larr; Back to Send Notification</a>
                <h1>Restaurant Media</h1>
                <p class="subtitle">Upload photos and videos for restaurants</p>
            </div>
            <div style="font-size:14px;color:#666;">
                Logged in as <strong><?php echo htmlspecialchars($_SESSION['offer_banner_user']['email']); ?></strong>
                &nbsp;|&nbsp;
                <a href="media_upload.php?logout=1" style="color:#c0392b;">Logout</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>" id="messageBox">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2 style="margin-bottom:20px;font-size:20px;color:#333;"><?php echo $editMedia ? 'Edit Media' : 'Upload Media'; ?></h2>
            <form method="POST" enctype="multipart/form-data">
                <?php if ($editMedia): ?>
                    <input type="hidden" name="edit_id" value="<?php echo (int)$editMedia['id']; ?>">
                <?php endif; ?>
                <div class="form-group" <?php echo $editMedia ? 'style="display:none;"' : ''; ?>>
                    <label for="media">Photos / Videos (select multiple)</label>
                    <input type="file" id="media" name="media[]" accept="image/*,video/*" multiple <?php echo $editMedia ? '' : 'required'; ?>>
                    <div class="file-hint">Allowed: JPG, PNG, GIF, WEBP, SVG, MP4, MOV, WEBM, AVI, MKV — max 100MB per file</div>
                </div>
                <?php if ($editMedia): ?>
                    <div class="form-group">
                        <label>Current File</label>
                        <div style="font-size:13px;color:#555;word-break:break-all;background:#f8f9fa;padding:10px;border-radius:6px;"><?php echo htmlspecialchars($editMedia['url']); ?></div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Select Restaurants (leave empty for all)</label>
                    <div class="checkbox-list">
                        <?php
                        $editRestIds = !empty($editMedia['restaurant_ids']) ? array_map('intval', explode(',', $editMedia['restaurant_ids'])) : [];
                        foreach ($restaurants as $r):
                        ?>
                            <label class="checkbox-item">
                                <input type="checkbox" name="restaurant_ids[]" value="<?php echo $r['id']; ?>" <?php echo in_array($r['id'], $editRestIds) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($r['name']); ?> (#<?php echo $r['id']; ?>)
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Description (applies to all selected files)</label>
                    <textarea id="description" name="description" placeholder="Enter description"><?php echo htmlspecialchars($editMedia['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label class="checkbox-item" style="padding-top:10px;">
                        <input type="checkbox" name="status" value="1" <?php echo !$editMedia || !empty($editMedia['status']) ? 'checked' : ''; ?>>
                        Active (visible in app)
                    </label>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo $editMedia ? 'Update' : 'Upload'; ?></button>
                <?php if ($editMedia): ?>
                    <a href="media_upload.php" class="btn btn-small btn-delete" style="margin-left:10px;text-decoration:none;">Cancel</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <h2 style="margin-bottom:20px;font-size:20px;color:#333;">Uploaded Media (<?php echo count($media); ?>)</h2>
            <?php if (empty($media)): ?>
                <p style="color:#666;">No media uploaded yet.</p>
            <?php else: ?>
                <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Preview</th>
                            <th>URL</th>
                            <th>Restaurants</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th>Uploaded</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($media as $m): ?>
                            <tr>
                                <td>
                                    <?php if (isMediaImage($m['url'])): ?>
                                        <img src="<?php echo htmlspecialchars($m['url']); ?>" class="media-thumb" alt="">
                                    <?php else: ?>
                                        <div class="media-video">VIDEO</div>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width:250px;word-break:break-all;font-size:12px;"><?php echo htmlspecialchars($m['url']); ?></td>
                                <td><?php echo htmlspecialchars(mediaRestaurants($m['restaurant_ids'], $restaurantMap)); ?></td>
                                <td style="max-width:200px;"><?php echo htmlspecialchars($m['description'] ?? ''); ?></td>
                                <td>
                                    <a href="media_upload.php?toggle=<?php echo $m['id']; ?>" class="btn btn-small <?php echo !empty($m['status']) ? 'btn-edit' : 'btn-delete'; ?>">
                                        <?php echo !empty($m['status']) ? 'ON' : 'OFF'; ?>
                                    </a>
                                </td>
                                <td><?php echo !empty($m['date_added']) ? date('d M Y h:i A', strtotime($m['date_added'])) : '-'; ?></td>
                                <td class="actions">
                                    <a href="media_upload.php?edit=<?php echo $m['id']; ?>" class="btn btn-small btn-edit">Edit</a>
                                    <a href="media_upload.php?delete=<?php echo $m['id']; ?>" class="btn btn-small btn-delete" onclick="return confirm('Delete this media file?');">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        setTimeout(function() {
            const box = document.getElementById('messageBox');
            if (box) box.style.display = 'none';
        }, 4000);
    </script>
</body>
</html>
