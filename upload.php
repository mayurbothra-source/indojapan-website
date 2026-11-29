<?php
// ══════════════════════════════════════════════
// Indo Japan — Admin API
// Handles: login, logout, file uploads, data saves
// ══════════════════════════════════════════════

require_once __DIR__ . '/config.php';

session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: ' . BASE_URL);
header('Access-Control-Allow-Methods: POST, GET');
header('Access-Control-Allow-Headers: Content-Type');

// ── Helpers ──────────────────────────────────
function respond($ok, $data = []) {
    echo json_encode(array_merge(['ok' => $ok], $data));
    exit;
}
function respondError($msg) {
    respond(false, ['error' => $msg]);
}
function isLoggedIn() {
    return isset($_SESSION['ij_admin'])
        && $_SESSION['ij_admin'] === true
        && isset($_SESSION['ij_ts'])
        && (time() - $_SESSION['ij_ts']) < SESSION_TTL;
}
function requireLogin() {
    if (!isLoggedIn()) respondError('Not authenticated');
}
function readJSON($file) {
    $path = DATA_DIR . $file;
    if (!file_exists($path)) return [];
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : [];
}
function writeJSON($file, $data) {
    $path = DATA_DIR . $file;
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
function safeFilename($name) {
    $name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
    return strtolower(substr($name, 0, 120));
}
function ensureDir($dir) {
    if (!is_dir($dir)) mkdir($dir, 0755, true);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ══════════════════════════════════════════════
// PUBLIC: Login
// ══════════════════════════════════════════════
if ($action === 'login') {
    $user = trim($_POST['user'] ?? '');
    $pass = trim($_POST['pass'] ?? '');
    if ($user === ADMIN_USER && $pass === ADMIN_PASS) {
        $_SESSION['ij_admin'] = true;
        $_SESSION['ij_ts']    = time();
        respond(true, ['message' => 'Logged in']);
    } else {
        respondError('Invalid username or password');
    }
}

// ══════════════════════════════════════════════
// PUBLIC: Logout
// ══════════════════════════════════════════════
if ($action === 'logout') {
    session_destroy();
    respond(true);
}

// ══════════════════════════════════════════════
// PUBLIC: Check session
// ══════════════════════════════════════════════
if ($action === 'check_session') {
    respond(true, ['loggedIn' => isLoggedIn()]);
}

// ══════════════════════════════════════════════
// PUBLIC: Read data (visitors can read)
// ══════════════════════════════════════════════
if ($action === 'get_datasheets') {
    respond(true, ['datasheets' => readJSON('datasheets.json')]);
}
if ($action === 'get_property') {
    $prop = $_GET['prop'] ?? $_POST['prop'] ?? '';
    if (!in_array($prop, ['a', 'b'])) respondError('Invalid property');
    $defaults = [
        'a' => ['name'=>'Indo Japan House',   'address'=>'Salt Lake Sec V, Kolkata',                 'occupancy'=>'fully-leased', 'floors'=>[]],
        'b' => ['name'=>'Indo Japan Silicon', 'address'=>'Bengal Silicon Valley, New Town, Kolkata',  'occupancy'=>'fully-vacant', 'floors'=>[]]
    ];
    $data = readJSON('property_' . $prop . '.json');
    if (empty($data)) $data = $defaults[$prop];
    respond(true, ['property' => $data]);
}
if ($action === 'get_tenants') {
    respond(true, ['tenants' => readJSON('tenants.json') ?: []]);
}
if ($action === 'get_customers') {
    respond(true, ['customers' => readJSON('customers.json') ?: []]);
}
if ($action === 'get_unit_images') {
    $unit_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['unit_id'] ?? $_GET['unit_id'] ?? '');
    if (!$unit_id) respondError('unit_id required');
    respond(true, ['images' => readJSON('unit_images_' . $unit_id . '.json') ?: []]);
}
if ($action === 'get_property_images') {
    $prop = $_GET['prop'] ?? $_POST['prop'] ?? '';
    if (!in_array($prop, ['a', 'b'])) respondError('Invalid property');
    respond(true, ['images' => readJSON('property_images_' . $prop . '.json') ?: []]);
}

// ══════════════════════════════════════════════
// All actions below require login
// ══════════════════════════════════════════════
requireLogin();

// ── Upload datasheet PDF ──────────────────────
if ($action === 'upload_datasheet') {
    $name     = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $version  = trim($_POST['version'] ?? 'Rev 1.0');

    if (!$name)     respondError('Product name required');
    if (!in_array($category, ['smd','through-hole','automotive','ic'])) respondError('Invalid category');
    if (empty($_FILES['file'])) respondError('No file uploaded');

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK)  respondError('Upload error: ' . $file['error']);
    if ($file['size'] > MAX_PDF_MB * 1024 * 1024) respondError('File too large (max ' . MAX_PDF_MB . 'MB)');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') respondError('Only PDF files allowed');

    ensureDir(ASSETS_DS);
    $filename  = safeFilename(pathinfo($file['name'], PATHINFO_FILENAME)) . '_' . time() . '.pdf';
    $destPath  = ASSETS_DS . $filename;
    $publicUrl = BASE_URL . '/assets/datasheets/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) respondError('Failed to save file');

    $sheets = readJSON('datasheets.json');
    $wattage     = trim($_POST['wattage']     ?? '');
    $voltage     = trim($_POST['voltage']     ?? '');
    $lumen       = trim($_POST['lumen']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $edit_id     = trim($_POST['edit_id']     ?? '');

    $newEntry = [
        'id'          => $edit_id ?: uniqid(),
        'name'        => $name,
        'category'    => $category,
        'version'     => $version,
        'date'        => date('d M Y'),
        'fileName'    => $file['name'],
        'fileUrl'     => $publicUrl,
        'wattage'     => $wattage,
        'voltage'     => $voltage,
        'lumen'       => $lumen,
        'description' => $description,
    ];

    if($edit_id) {
        // Replace existing entry, delete old file if PDF changed
        $updated = [];
        foreach($sheets as $s) {
            if($s['id'] === $edit_id) {
                if(isset($s['fileUrl'])) {
                    $oldPath = ASSETS_DS . basename(parse_url($s['fileUrl'], PHP_URL_PATH));
                    if(file_exists($oldPath) && $oldPath !== $destPath) @unlink($oldPath);
                }
                $updated[] = $newEntry;
            } else { $updated[] = $s; }
        }
        $sheets = $updated;
    } else {
        $sheets[] = $newEntry;
    }
    writeJSON('datasheets.json', $sheets);
    respond(true, ['message' => 'Datasheet added', 'url' => $publicUrl]);
}

// ── Update datasheet specs/description (no file re-upload) ──
if ($action === 'update_datasheet') {
    $id          = trim($_POST['id']          ?? '');
    $name        = trim($_POST['name']        ?? '');
    $category    = trim($_POST['category']    ?? '');
    $version     = trim($_POST['version']     ?? '');
    $wattage     = trim($_POST['wattage']     ?? '');
    $voltage     = trim($_POST['voltage']     ?? '');
    $lumen       = trim($_POST['lumen']       ?? '');
    $description = trim($_POST['description'] ?? '');
    if(!$id || !$name) respondError('ID and name required');
    $sheets  = readJSON('datasheets.json');
    $updated = false;
    foreach($sheets as &$s) {
        if($s['id'] === $id) {
            $s['name']        = $name;
            $s['category']    = in_array($category,['smd','through-hole','automotive','ic']) ? $category : $s['category'];
            $s['version']     = $version ?: ($s['version'] ?? '');
            $s['wattage']     = $wattage;
            $s['voltage']     = $voltage;
            $s['lumen']       = $lumen;
            $s['description'] = $description;
            $updated = true;
        }
    }
    if(!$updated) respondError('Datasheet not found');
    writeJSON('datasheets.json', $sheets);
    respond(true, ['message' => 'Datasheet updated']);
}

// ── Delete datasheet ──────────────────────────
if ($action === 'delete_datasheet') {
    $id = trim($_POST['id'] ?? '');
    if (!$id) respondError('ID required');

    $sheets  = readJSON('datasheets.json');
    $updated = [];
    $deleted = null;
    foreach ($sheets as $s) {
        if ($s['id'] === $id) { $deleted = $s; }
        else { $updated[] = $s; }
    }
    if ($deleted) {
        // Delete the physical file
        $path = ASSETS_DS . basename(parse_url($deleted['fileUrl'], PHP_URL_PATH));
        if (file_exists($path)) unlink($path);
    }
    writeJSON('datasheets.json', $updated);
    respond(true);
}

// ── Save property data ────────────────────────
if ($action === 'save_property') {
    $prop = trim($_POST['prop'] ?? '');
    if (!in_array($prop, ['a', 'b'])) respondError('Invalid property');

    $raw  = $_POST['data'] ?? '';
    $data = json_decode($raw, true);
    if (!is_array($data)) respondError('Invalid data');

    // Sanitise — only allow known keys
    $allowed = ['name','address','occupancy','floors'];
    $clean   = array_intersect_key($data, array_flip($allowed));
    writeJSON('property_' . $prop . '.json', $clean);
    respond(true);
}

// ── Upload property image ─────────────────────
if ($action === 'upload_property_image') {
    $prop = trim($_POST['prop'] ?? '');
    if (!in_array($prop, ['a', 'b'])) respondError('Invalid property');
    if (empty($_FILES['file'])) respondError('No file uploaded');

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error');
    if ($file['size'] > MAX_IMG_MB * 1024 * 1024) respondError('Image too large (max ' . MAX_IMG_MB . 'MB)');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) respondError('Only JPG, PNG or WEBP allowed');

    $dir = ($prop === 'a') ? ASSETS_PROP_A : ASSETS_PROP_B;
    ensureDir($dir);

    $filename  = safeFilename(pathinfo($file['name'], PATHINFO_FILENAME)) . '_' . time() . '.' . $ext;
    $destPath  = $dir . $filename;
    $publicUrl = BASE_URL . '/assets/property/' . $prop . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) respondError('Failed to save image');

    $images = readJSON('property_images_' . $prop . '.json');
    $images[] = ['url' => $publicUrl, 'name' => $file['name'], 'id' => uniqid()];
    writeJSON('property_images_' . $prop . '.json', $images);
    respond(true, ['url' => $publicUrl, 'images' => $images]);
}

// ── Delete property image ─────────────────────
if ($action === 'delete_property_image') {
    $prop = trim($_POST['prop'] ?? '');
    $id   = trim($_POST['id']   ?? '');
    if (!in_array($prop, ['a','b'])) respondError('Invalid property');

    $images  = readJSON('property_images_' . $prop . '.json');
    $updated = [];
    foreach ($images as $img) {
        if ($img['id'] === $id) {
            $dir  = ($prop === 'a') ? ASSETS_PROP_A : ASSETS_PROP_B;
            $path = $dir . basename(parse_url($img['url'], PHP_URL_PATH));
            if (file_exists($path)) unlink($path);
        } else {
            $updated[] = $img;
        }
    }
    writeJSON('property_images_' . $prop . '.json', $updated);
    respond(true, ['images' => $updated]);
}

// ── Save tenants ──────────────────────────────
if ($action === 'save_tenants') {
    $raw     = $_POST['data'] ?? '';
    $tenants = json_decode($raw, true);
    if (!is_array($tenants)) respondError('Invalid data');
    writeJSON('tenants.json', $tenants);
    respond(true);
}

// ── Upload tenant logo ────────────────────────
if ($action === 'upload_tenant_logo') {
    if (empty($_FILES['file'])) respondError('No file uploaded');
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error');
    if ($file['size'] > MAX_IMG_MB * 1024 * 1024) respondError('Image too large');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','svg'])) respondError('Invalid image type');

    ensureDir(ASSETS_TENANTS);
    $filename  = safeFilename(pathinfo($file['name'], PATHINFO_FILENAME)) . '_' . time() . '.' . $ext;
    $destPath  = ASSETS_TENANTS . $filename;
    $publicUrl = BASE_URL . '/assets/tenants/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) respondError('Failed to save');
    respond(true, ['url' => $publicUrl]);
}

// ── Change admin password ─────────────────────
if ($action === 'change_password') {
    $current = $_POST['current'] ?? '';
    $newpass = $_POST['new']     ?? '';
    if ($current !== ADMIN_PASS) respondError('Current password incorrect');
    if (strlen($newpass) < 8)    respondError('New password must be at least 8 characters');

    $configPath = __DIR__ . '/config.php';
    $config     = file_get_contents($configPath);
    $config     = preg_replace(
        "/define\('ADMIN_PASS',\s*'[^']*'\)/",
        "define('ADMIN_PASS', '" . addslashes($newpass) . "')",
        $config
    );
    file_put_contents($configPath, $config);
    respond(true, ['message' => 'Password updated']);
}

// ── Upload unit image ─────────────────────────
if ($action === 'upload_unit_image') {
    $unit_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['unit_id'] ?? '');
    $prop    = $_POST['prop'] ?? 'a';
    if (!$unit_id) respondError('unit_id required');
    if (!in_array($prop, ['a','b'])) $prop = 'a';
    if (empty($_FILES['file'])) respondError('No file uploaded');

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error');
    if ($file['size'] > MAX_IMG_MB * 1024 * 1024) respondError('Image too large (max ' . MAX_IMG_MB . 'MB)');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp'])) respondError('Only JPG, PNG or WEBP allowed');

    $dir = __DIR__ . '/assets/units/' . $unit_id . '/';
    ensureDir($dir);

    $filename  = safeFilename(pathinfo($file['name'], PATHINFO_FILENAME)) . '_' . time() . '.' . $ext;
    $destPath  = $dir . $filename;
    $publicUrl = BASE_URL . '/assets/units/' . $unit_id . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) respondError('Failed to save image');

    $images   = readJSON('unit_images_' . $unit_id . '.json');
    $images[] = ['id' => uniqid(), 'url' => $publicUrl, 'name' => $file['name']];
    writeJSON('unit_images_' . $unit_id . '.json', $images);
    respond(true, ['images' => $images]);
}

// ── Delete unit image ─────────────────────────
if ($action === 'delete_unit_image') {
    $unit_id  = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['unit_id'] ?? '');
    $image_id = trim($_POST['image_id'] ?? '');
    if (!$unit_id || !$image_id) respondError('unit_id and image_id required');

    $images  = readJSON('unit_images_' . $unit_id . '.json');
    $updated = [];
    foreach ($images as $img) {
        if ($img['id'] === $image_id) {
            $path = __DIR__ . '/assets/units/' . $unit_id . '/' . basename(parse_url($img['url'], PHP_URL_PATH));
            if (file_exists($path)) @unlink($path);
        } else {
            $updated[] = $img;
        }
    }
    writeJSON('unit_images_' . $unit_id . '.json', $updated);
    respond(true, ['images' => $updated]);
}

// ── Save customers ────────────────────────────
if ($action === 'save_customers') {
    $raw       = $_POST['data'] ?? '';
    $customers = json_decode($raw, true);
    if (!is_array($customers)) respondError('Invalid data');
    writeJSON('customers.json', $customers);
    respond(true);
}

// ── Upload customer logo ──────────────────────
if ($action === 'upload_customer_logo') {
    if (empty($_FILES['file'])) respondError('No file uploaded');
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) respondError('Upload error');
    if ($file['size'] > MAX_IMG_MB * 1024 * 1024) respondError('Image too large');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','svg'])) respondError('Invalid image type');

    $dir = __DIR__ . '/assets/customers/';
    ensureDir($dir);
    $filename  = safeFilename(pathinfo($file['name'], PATHINFO_FILENAME)) . '_' . time() . '.' . $ext;
    $destPath  = $dir . $filename;
    $publicUrl = BASE_URL . '/assets/customers/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) respondError('Failed to save');
    respond(true, ['url' => $publicUrl]);
}

respondError('Unknown action: ' . htmlspecialchars($action));
