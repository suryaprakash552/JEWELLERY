<?php
// offer_banners.php - Manage offer banners

require_once __DIR__ . '/config.php';

$uploadDir = __DIR__ . '/uploads/banners/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Database connection
$db = new mysqli(DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT ?? 3306);
if ($db->connect_error) {
    die('Database connection failed: ' . $db->connect_error);
}
$db->set_charset('utf8mb4');

$table = DB_PREFIX . 'offer_banners';

// Create table if not exists
$db->query("CREATE TABLE IF NOT EXISTS `{$table}` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(255) NOT NULL,
    `heading` VARCHAR(255) NOT NULL DEFAULT '',
    `image` VARCHAR(255) NOT NULL DEFAULT '',
    `restaurant_ids` TEXT NULL,
    `description` TEXT NULL,
    `offer_from` DATETIME NULL,
    `offer_to` DATETIME NULL,
    `offer_days` VARCHAR(100) NULL,
    `offer_time_from` TIME NULL,
    `offer_time_to` TIME NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `promotion_banner` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `color` VARCHAR(20) NOT NULL DEFAULT '#EF6C00',
    `offer_type` VARCHAR(20) NOT NULL DEFAULT 'flat',
    `offer_value` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `status` TINYINT(1) NOT NULL DEFAULT 1,
    `date_added` DATETIME NOT NULL,
    `date_modified` DATETIME NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Migrate existing table: drop timing, add new columns if missing
$colRes = $db->query("SHOW COLUMNS FROM `{$table}`");
$columns = [];
if ($colRes) {
    while ($col = $colRes->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
}
if (in_array('timing', $columns)) {
    $db->query("ALTER TABLE `{$table}` DROP COLUMN `timing`");
}
if (!in_array('offer_from', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `offer_from` DATETIME NULL AFTER `description`");
}
if (!in_array('offer_to', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `offer_to` DATETIME NULL AFTER `offer_from`");
}
if (!in_array('offer_days', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `offer_days` VARCHAR(100) NULL AFTER `offer_to`");
}
if (!in_array('offer_time_from', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `offer_time_from` TIME NULL AFTER `offer_days`");
}
if (!in_array('offer_time_to', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `offer_time_to` TIME NULL AFTER `offer_time_from`");
}
if (!in_array('is_default', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `is_default` TINYINT(1) NOT NULL DEFAULT 0 AFTER `offer_to`");
}
if (!in_array('promotion_banner', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `promotion_banner` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_default`");
}
if (!in_array('sort_order', $columns)) {
    $db->query("ALTER TABLE `{$table}` ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0 AFTER `is_default`");
}

session_start();

// Logout
if (isset($_GET['logout'])) {
    unset($_SESSION['offer_banner_user']);
    header('Location: offer_banners.php');
    exit;
}

// Login handler - authenticate against customer table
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
        header('Location: offer_banners.php');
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
        <title>Login - Offer Banners</title>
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
            <h1>Offer Banners</h1>
            <p class="subtitle">Please login to continue</p>
            <?php if ($loginError): ?>
                <div class="error"><?php echo htmlspecialchars($loginError); ?></div>
            <?php endif; ?>
            <form method="POST" action="offer_banners.php">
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
$editBanner = null;

// Fetch restaurants for dropdown
$restaurants = [];
$restTable = DB_PREFIX . 'restuarant';
$res = $db->query("SELECT id, name FROM `{$restTable}` WHERE status = 1 ORDER BY name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $restaurants[] = $row;
    }
}

// Handle status toggle
if (isset($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    $stmt = $db->prepare("UPDATE `{$table}` SET status = 1 - status, date_modified = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    header('Location: offer_banners.php');
    exit;
}

// Handle promotion banner toggle
if (isset($_GET['ptoggle'])) {
    $id = (int)$_GET['ptoggle'];
    $stmt = $db->prepare("UPDATE `{$table}` SET promotion_banner = 1 - promotion_banner, date_modified = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    header('Location: offer_banners.php');
    exit;
}

// Handle delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $db->prepare("DELETE FROM `{$table}` WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        $message = 'Banner deleted successfully.';
        $messageType = 'success';
    } else {
        $message = 'Failed to delete banner.';
        $messageType = 'error';
    }
    $stmt->close();
    header('Location: offer_banners.php?msg=' . urlencode($message) . '&type=' . $messageType);
    exit;
}

// Handle edit load
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $editBanner = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $heading = trim($_POST['heading'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $offerFrom = !empty($_POST['offer_from']) ? date('Y-m-d H:i:s', strtotime($_POST['offer_from'])) : null;
    $offerTo = !empty($_POST['offer_to']) ? date('Y-m-d H:i:s', strtotime($_POST['offer_to'])) : null;
    $validDays = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    $offerDaysArr = $_POST['offer_days'] ?? [];
    if (!is_array($offerDaysArr)) {
        $offerDaysArr = [$offerDaysArr];
    }
    $offerDaysArr = array_values(array_intersect($offerDaysArr, $validDays));
    $offerDaysStr = implode(',', $offerDaysArr);
    $offerTimeFrom = !empty($_POST['offer_time_from']) ? date('H:i:s', strtotime($_POST['offer_time_from'])) : null;
    $offerTimeTo = !empty($_POST['offer_time_to']) ? date('H:i:s', strtotime($_POST['offer_time_to'])) : null;
    $isDefault = isset($_POST['is_default']) ? 1 : 0;
    $promotionBanner = isset($_POST['promotion_banner']) ? 1 : 0;
    $status = isset($_POST['status']) ? 1 : 0;
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $color = trim($_POST['color'] ?? '#EF6C00');
    $offerType = in_array($_POST['offer_type'] ?? '', ['flat', 'percentage']) ? $_POST['offer_type'] : 'flat';
    $offerValue = (float)($_POST['offer_value'] ?? 0);
    $restaurantIds = $_POST['restaurant_ids'] ?? [];
    if (!is_array($restaurantIds)) {
        $restaurantIds = [$restaurantIds];
    }
    $restaurantIds = array_map('intval', $restaurantIds);
    $restaurantIdsStr = implode(',', $restaurantIds);

    if (empty($title)) {
        $message = 'Title is required.';
        $messageType = 'error';
    } else {
        // Handle image upload
        $imagePath = $editBanner['image'] ?? '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $fileType = mime_content_type($_FILES['image']['tmp_name']);
            if (in_array($fileType, $allowedTypes)) {
                $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $_FILES['image']['name']);
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $fileName)) {
                    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $imagePath = $protocol . '://' . $_SERVER['HTTP_HOST'] . '/uploads/banners/' . $fileName;
                    // Remove old image if it was a local upload
                    if (!empty($editBanner['image']) && strpos($editBanner['image'], '/uploads/banners/') !== false) {
                        $oldFile = __DIR__ . '/uploads/banners/' . basename($editBanner['image']);
                        if (file_exists($oldFile)) {
                            unlink($oldFile);
                        }
                    }
                }
            }
        }

        if ($id > 0) {
            $stmt = $db->prepare("UPDATE `{$table}` SET title=?, heading=?, image=?, restaurant_ids=?, description=?, offer_from=?, offer_to=?, offer_days=?, offer_time_from=?, offer_time_to=?, is_default=?, promotion_banner=?, sort_order=?, color=?, offer_type=?, offer_value=?, status=?, date_modified=NOW() WHERE id=?");
            $stmt->bind_param('ssssssssssiiissdii', $title, $heading, $imagePath, $restaurantIdsStr, $description, $offerFrom, $offerTo, $offerDaysStr, $offerTimeFrom, $offerTimeTo, $isDefault, $promotionBanner, $sortOrder, $color, $offerType, $offerValue, $status, $id);
            $ok = $stmt->execute();
            $stmt->close();
            $message = $ok ? 'Banner updated successfully.' : 'Failed to update banner.';
            $messageType = $ok ? 'success' : 'error';
        } else {
            $stmt = $db->prepare("INSERT INTO `{$table}` (title, heading, image, restaurant_ids, description, offer_from, offer_to, offer_days, offer_time_from, offer_time_to, is_default, promotion_banner, sort_order, color, offer_type, offer_value, status, date_added, date_modified) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())");
            $stmt->bind_param('ssssssssssiiissdi', $title, $heading, $imagePath, $restaurantIdsStr, $description, $offerFrom, $offerTo, $offerDaysStr, $offerTimeFrom, $offerTimeTo, $isDefault, $promotionBanner, $sortOrder, $color, $offerType, $offerValue, $status);
            $ok = $stmt->execute();
            $stmt->close();
            $message = $ok ? 'Banner added successfully.' : 'Failed to add banner.';
            $messageType = $ok ? 'success' : 'error';
        }

        if ($messageType === 'success') {
            header('Location: offer_banners.php?msg=' . urlencode($message) . '&type=success');
            exit;
        }
        // Reload edit data on error
        if ($id > 0) {
            $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $editBanner = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

// Flash messages via GET
if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
    $messageType = $_GET['type'] ?? 'success';
}

// Fetch all banners
$banners = [];
$res = $db->query("SELECT * FROM `{$table}` ORDER BY sort_order ASC, id DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $banners[] = $row;
    }
}

// Map restaurant names
$restaurantMap = [];
foreach ($restaurants as $r) {
    $restaurantMap[$r['id']] = $r['name'];
}

function dtLocal($dt) {
    if (empty($dt)) return '';
    $t = strtotime($dt);
    return $t ? date('Y-m-d\TH:i', $t) : '';
}

function bannerRestaurants($idsStr, $map) {
    if (empty($idsStr)) return 'All Restaurants';
    $ids = array_filter(array_map('intval', explode(',', $idsStr)));
    $names = [];
    foreach ($ids as $id) {
        $names[] = $map[$id] ?? ('#' . $id);
    }
    return implode(', ', $names);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offer Banners</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #FAFAFA;
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        h1 {
            color: #333;
            margin-bottom: 5px;
            font-size: 28px;
        }
        .subtitle {
            color: #666;
            margin-bottom: 25px;
            font-size: 14px;
        }
        .card {
            background: #FFFFFF;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
            padding: 30px;
            margin-bottom: 25px;
        }
        .form-group {
            margin-bottom: 18px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }
        input[type="text"], input[type="number"], input[type="datetime-local"], input[type="time"], textarea, select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: border-color 0.3s;
        }
        input[type="text"]:focus,
        input[type="number"]:focus,
        input[type="datetime-local"]:focus,
        input[type="time"]:focus,
        textarea:focus,
        select:focus {
            outline: none;
            border-color: #EF6C00;
        }
        textarea { resize: vertical; min-height: 80px; }
        select[multiple] {
            min-height: 120px;
        }
        .row {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        .row .form-group { flex: 1; }
        .color-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        input[type="color"] {
            width: 50px;
            height: 42px;
            padding: 2px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            cursor: pointer;
            background: #fff;
        }
        .btn {
            padding: 14px 30px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-primary {
            background: #EF6C00;
            color: white;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 5px 20px rgba(239,108,0,0.4); }
        .btn-secondary {
            background: #6c757d;
            color: white;
            text-decoration: none;
            display: inline-block;
        }
        .btn-small {
            padding: 6px 14px;
            font-size: 13px;
            border-radius: 6px;
        }
        .btn-edit { background: #0d6efd; color: #fff; text-decoration: none; }
        .btn-delete { background: #dc3545; color: #fff; text-decoration: none; }
        .message {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            display: none;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
            display: block;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            display: block;
        }
        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }
        th, td {
            padding: 10px 8px;
            text-align: left;
            border-bottom: 1px solid #eee;
            font-size: 14px;
        }
        th { color: #555; font-weight: 600; }
        .banner-img {
            width: 80px;
            height: 50px;
            object-fit: cover;
            border-radius: 6px;
        }
        .color-dot {
            display: inline-block;
            width: 18px;
            height: 18px;
            border-radius: 4px;
            border: 1px solid #ddd;
            vertical-align: middle;
        }
        .actions { white-space: nowrap; }
        .actions a { margin-right: 6px; }
        .checkbox-list {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 12px 15px;
            max-height: 200px;
            overflow-y: auto;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 0;
            font-weight: 400;
            font-size: 14px;
            cursor: pointer;
        }
        .checkbox-item input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: #EF6C00;
        }
        .file-name {
            color: #EF6C00;
            font-size: 13px;
            margin-top: 6px;
            display: block;
        }
        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            color: #EF6C00;
            text-decoration: none;
            font-weight: 600;
        }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="container">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <div>
                <a href="send_notification.php" class="back-link">&larr; Back to Send Notification</a>
                <h1>Offer Banners</h1>
                <p class="subtitle">Create and manage offer banners</p>
            </div>
            <div style="font-size:14px;color:#666;">
                Logged in as <strong><?php echo htmlspecialchars($_SESSION['offer_banner_user']['email']); ?></strong>
                &nbsp;|&nbsp;
                <a href="offer_banners.php?logout=1" style="color:#c0392b;">Logout</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>" id="messageBox">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2 style="margin-bottom:20px;font-size:20px;color:#333;"><?php echo $editBanner ? 'Edit Banner' : 'Add New Banner'; ?></h2>
            <form method="POST" enctype="multipart/form-data" id="bannerForm">
                <input type="hidden" name="id" value="<?php echo $editBanner['id'] ?? 0; ?>">

                <div class="row">
                    <div class="form-group">
                        <label for="title">Title *</label>
                        <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($editBanner['title'] ?? ''); ?>" placeholder="Banner title" required>
                    </div>
                    <div class="form-group">
                        <label for="heading">Heading</label>
                        <input type="text" id="heading" name="heading" value="<?php echo htmlspecialchars($editBanner['heading'] ?? ''); ?>" placeholder="Banner heading">
                    </div>
                </div>

                <div class="form-group">
                    <label>Image</label>
                    <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                    <div class="file-name" id="fileName"></div>
                    <div id="imagePreview" style="display:none;margin-top:10px;">
                        <img id="previewImg" src="" style="max-width:200px;border-radius:8px;">
                    </div>
                    <?php if (!empty($editBanner['image'])): ?>
                        <div style="margin-top:8px;">
                            <div style="font-size:12px;color:#666;margin-bottom:4px;">Current image:</div>
                            <img src="<?php echo htmlspecialchars($editBanner['image']); ?>" style="max-width:200px;border-radius:8px;">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Select Restaurants</label>
                    <div class="checkbox-list">
                        <?php
                        $selectedIds = !empty($editBanner['restaurant_ids']) ? array_map('intval', explode(',', $editBanner['restaurant_ids'])) : [];
                        foreach ($restaurants as $r):
                        ?>
                            <label class="checkbox-item">
                                <input type="checkbox" name="restaurant_ids[]" value="<?php echo $r['id']; ?>" <?php echo in_array($r['id'], $selectedIds) ? 'checked' : ''; ?>>
                                <?php echo htmlspecialchars($r['name']); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" placeholder="Banner description"><?php echo htmlspecialchars($editBanner['description'] ?? ''); ?></textarea>
                </div>

                <div class="row">
                    <div class="form-group">
                        <label for="offer_from">Offer From</label>
                        <input type="datetime-local" id="offer_from" name="offer_from" value="<?php echo htmlspecialchars(dtLocal($editBanner['offer_from'] ?? '')); ?>">
                    </div>
                    <div class="form-group">
                        <label for="offer_to">Offer To</label>
                        <input type="datetime-local" id="offer_to" name="offer_to" value="<?php echo htmlspecialchars(dtLocal($editBanner['offer_to'] ?? '')); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Offer Days</label>
                    <div class="checkbox-list" style="display:flex;flex-wrap:wrap;gap:12px;max-height:none;">
                        <?php
                        $weekDays = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
                        $selectedDays = !empty($editBanner['offer_days']) ? explode(',', $editBanner['offer_days']) : [];
                        foreach ($weekDays as $day):
                        ?>
                            <label class="checkbox-item" style="padding:4px 0;">
                                <input type="checkbox" name="offer_days[]" value="<?php echo $day; ?>" <?php echo in_array($day, $selectedDays) ? 'checked' : ''; ?>>
                                <?php echo ucfirst($day); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="row">
                    <div class="form-group">
                        <label for="offer_time_from">Day Offer From</label>
                        <input type="time" id="offer_time_from" name="offer_time_from" value="<?php echo htmlspecialchars(!empty($editBanner['offer_time_from']) ? substr($editBanner['offer_time_from'], 0, 5) : ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="offer_time_to">Day offer To</label>
                        <input type="time" id="offer_time_to" name="offer_time_to" value="<?php echo htmlspecialchars(!empty($editBanner['offer_time_to']) ? substr($editBanner['offer_time_to'], 0, 5) : ''); ?>">
                    </div>
                </div>

                <div class="row">
                    <div class="form-group">
                        <label>Color</label>
                        <div class="color-group">
                            <input type="color" id="colorPicker" value="<?php echo htmlspecialchars($editBanner['color'] ?? '#EF6C00'); ?>">
                            <input type="text" id="color" name="color" value="<?php echo htmlspecialchars($editBanner['color'] ?? '#EF6C00'); ?>" placeholder="#EF6C00" maxlength="20">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="sort_order">Sort Order</label>
                        <input type="number" id="sort_order" name="sort_order" min="0" step="1" value="<?php echo htmlspecialchars($editBanner['sort_order'] ?? '0'); ?>" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label>Default</label>
                        <label class="checkbox-item" style="padding-top:10px;">
                            <input type="checkbox" name="is_default" value="1" <?php echo !empty($editBanner['is_default']) ? 'checked' : ''; ?>>
                            Set as default banner
                        </label>
                    </div>
                    <div class="form-group">
                        <label>Promotion Banner</label>
                        <label class="checkbox-item" style="padding-top:10px;">
                            <input type="checkbox" name="promotion_banner" value="1" <?php echo !empty($editBanner['promotion_banner']) ? 'checked' : ''; ?>>
                            Show in promotions
                        </label>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <label class="checkbox-item" style="padding-top:10px;">
                            <input type="checkbox" name="status" value="1" <?php echo !isset($editBanner) || !empty($editBanner['status']) ? 'checked' : ''; ?>>
                            Active (ON)
                        </label>
                    </div>
                </div>

                <div class="row">
                    <div class="form-group">
                        <label for="offer_type">Offer Type</label>
                        <select id="offer_type" name="offer_type">
                            <option value="flat" <?php echo (($editBanner['offer_type'] ?? 'flat') === 'flat') ? 'selected' : ''; ?>>Flat</option>
                            <option value="percentage" <?php echo (($editBanner['offer_type'] ?? '') === 'percentage') ? 'selected' : ''; ?>>Percentage</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="offer_value">Offer Value</label>
                        <input type="number" id="offer_value" name="offer_value" step="0.01" min="0" value="<?php echo htmlspecialchars($editBanner['offer_value'] ?? '0'); ?>" placeholder="0">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" id="saveBtn"><?php echo $editBanner ? 'Update Banner' : 'Add Banner'; ?></button>
                <?php if ($editBanner): ?>
                    <a href="offer_banners.php" class="btn btn-secondary" style="margin-left:10px;">Cancel</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <h2 style="margin-bottom:20px;font-size:20px;color:#333;">Existing Banners</h2>
            <?php if (empty($banners)): ?>
                <p style="color:#666;">No banners added yet.</p>
            <?php else: ?>
                <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Title</th>
                            <th>Heading</th>
                            <th>Restaurants</th>
                            <th>Order</th>
                            <th>Offer Period</th>
                            <th>Days</th>
                            <th>Daily Time</th>
                            <th>Default</th>
                            <th>Promo</th>
                            <th>Color</th>
                            <th>Offer</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($banners as $b): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($b['image'])): ?>
                                        <img src="<?php echo htmlspecialchars($b['image']); ?>" class="banner-img" alt="">
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($b['title']); ?></td>
                                <td><?php echo htmlspecialchars($b['heading']); ?></td>
                                <td><?php echo htmlspecialchars(bannerRestaurants($b['restaurant_ids'], $restaurantMap)); ?></td>
                                <td><?php echo (int)$b['sort_order']; ?></td>
                                <td><?php echo !empty($b['offer_from']) || !empty($b['offer_to']) ? htmlspecialchars(($b['offer_from'] ? date('d M Y h:i A', strtotime($b['offer_from'])) : '-') . ' → ' . ($b['offer_to'] ? date('d M Y h:i A', strtotime($b['offer_to'])) : '-')) : '-'; ?></td>
                                <td><?php echo !empty($b['offer_days']) ? htmlspecialchars(implode(', ', array_map('ucfirst', explode(',', $b['offer_days'])))) : 'Every day'; ?></td>
                                <td><?php echo (!empty($b['offer_time_from']) || !empty($b['offer_time_to'])) ? htmlspecialchars((!empty($b['offer_time_from']) ? date('h:i A', strtotime($b['offer_time_from'])) : '-') . ' - ' . (!empty($b['offer_time_to']) ? date('h:i A', strtotime($b['offer_time_to'])) : '-')) : '-'; ?></td>
                                <td><?php echo !empty($b['is_default']) ? 'Yes' : 'No'; ?></td>
                                <td>
                                    <a href="offer_banners.php?ptoggle=<?php echo $b['id']; ?>" class="btn btn-small <?php echo !empty($b['promotion_banner']) ? 'btn-edit' : 'btn-delete'; ?>">
                                        <?php echo !empty($b['promotion_banner']) ? 'ON' : 'OFF'; ?>
                                    </a>
                                </td>
                                <td><span class="color-dot" style="background:<?php echo htmlspecialchars($b['color']); ?>"></span></td>
                                <td><?php echo ucfirst($b['offer_type']); ?>: <?php echo $b['offer_type'] === 'percentage' ? $b['offer_value'] . '%' : '$' . number_format($b['offer_value'], 2); ?></td>
                                <td>
                                    <span class="btn btn-small <?php echo !empty($b['status']) ? 'btn-edit' : 'btn-delete'; ?>" style="cursor:default;">
                                        <?php echo !empty($b['status']) ? 'ON' : 'OFF'; ?>
                                    </span>
                                </td>
                                <td class="actions">
                                    <a href="offer_banners.php?edit=<?php echo $b['id']; ?>" class="btn btn-small btn-edit">Edit</a>
                                    <a href="offer_banners.php?delete=<?php echo $b['id']; ?>" class="btn btn-small btn-delete" onclick="return confirm('Delete this banner?');">Delete</a>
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
        function previewImage(input) {
            const fileName = document.getElementById('fileName');
            const preview = document.getElementById('imagePreview');
            const previewImg = document.getElementById('previewImg');

            if (input.files && input.files[0]) {
                fileName.textContent = input.files[0].name;
                const reader = new FileReader();
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Sync color picker and text input
        const colorPicker = document.getElementById('colorPicker');
        const colorText = document.getElementById('color');
        colorPicker.addEventListener('input', function() {
            colorText.value = this.value;
        });
        colorText.addEventListener('input', function() {
            if (/^#[0-9a-fA-F]{6}$/.test(this.value)) {
                colorPicker.value = this.value;
            }
        });

        document.getElementById('bannerForm').addEventListener('submit', function() {
            document.getElementById('saveBtn').disabled = true;
            document.getElementById('saveBtn').textContent = 'Saving...';
        });

        const messageBox = document.getElementById('messageBox');
        if (messageBox) {
            setTimeout(function() {
                messageBox.style.display = 'none';
            }, 5000);
        }
    </script>
</body>
</html>
