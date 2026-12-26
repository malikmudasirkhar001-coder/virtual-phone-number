<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// --- بنیادی سیٹنگز ---
define('DEFAULT_FIVESIM_API_KEY', 'YOUR_5SIM_API_KEY_HERE');
define('FIVESIM_BASE_URL', 'https://5sim.net/v1');
define('DEFAULT_PROFIT_MARGIN', '1.30'); // 1.30 = 30% منافع

// ایڈمن لاگ ان کی معلومات (اپنی مرضی سے بدل لیں)
define('ADMIN_EMAIL', 'admin@yourdomain.com');
define('ADMIN_PASSWORD', 'Admin@1234');

define('DB_FILE', __DIR__ . '/panel_database.db');

function getDB() {
    $db = new PDO('sqlite:' . DB_FILE);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $db;
}

function initDB() {
    $db = getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT,
        email TEXT UNIQUE,
        password_hash TEXT,
        balance REAL DEFAULT 0.0,
        is_blocked INTEGER DEFAULT 0,
        created_at TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY,
        value TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT,
        code TEXT,
        expires_at TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        method TEXT,
        sender_number TEXT,
        tid TEXT,
        amount REAL,
        sms_proof TEXT,
        status TEXT DEFAULT 'pending',
        admin_note TEXT,
        created_at TEXT
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        fivesim_order_id INTEGER,
        country TEXT,
        service TEXT,
        phone TEXT,
        price REAL,
        otp_code TEXT,
        status TEXT,
        created_at TEXT
    )");

    $stmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
    $stmt->execute(['fivesim_api_key', DEFAULT_FIVESIM_API_KEY]);
    $stmt->execute(['profit_margin', DEFAULT_PROFIT_MARGIN]);

    $checkAdmin = $db->prepare("SELECT id FROM users WHERE email = ?");
    $checkAdmin->execute([ADMIN_EMAIL]);
    if (!$checkAdmin->fetch()) {
        $ins = $db->prepare("INSERT INTO users (name, email, password_hash, balance, created_at) VALUES (?, ?, ?, ?, ?)");
        $ins->execute(['Admin', ADMIN_EMAIL, password_hash(ADMIN_PASSWORD, PASSWORD_DEFAULT), 9999.0, date('c')]);
    }
}

initDB();

function getSetting($key, $default = '') {
    $db = getDB();
    $stmt = $db->prepare("SELECT value FROM settings WHERE key = ?");
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return ($row && $row['value'] !== '') ? $row['value'] : $default;
}

function setSetting($key, $value) {
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value");
    $stmt->execute([$key, (string)$value]);
}

function jsonOut($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getInput() {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

function requireLogin() {
    if (empty($_SESSION['user_id'])) {
        jsonOut(['error' => 'پہلے لاگ ان کریں'], 401);
    }
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['is_blocked'] == 1) {
        session_destroy();
        jsonOut(['error' => 'آپ کا اکاؤنٹ بلاک کر دیا گیا ہے'], 403);
    }
    return $user;
}

function requireAdmin() {
    if (empty($_SESSION['user_email']) || $_SESSION['user_email'] !== ADMIN_EMAIL) {
        jsonOut(['error' => 'صرف ایڈمن رسائی ممکن ہے'], 403);
    }
}

function curl5sim($url, $useAuth = false) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $headers = ['Accept: application/json'];
    if ($useAuth) {
        $apiKey = getSetting('fivesim_api_key', DEFAULT_FIVESIM_API_KEY);
        $headers[] = 'Authorization: Bearer ' . $apiKey;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => $body];
}

$action = $_GET['action'] ?? '';
$data = getInput();

switch ($action) {
    case 'register':
        $name = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        if (!$email || !$password) jsonOut(['error' => 'ای میل اور پاسورڈ ضروری ہے'], 400);
        try {
            $db = getDB();
            $stmt = $db->prepare("INSERT INTO users (name, email, password_hash, balance, created_at) VALUES (?, ?, ?, 0.0, ?)");
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), date('c')]);
            $id = $db->lastInsertId();
            $_SESSION['user_id'] = $id;
            $_SESSION['user_email'] = $email;
            jsonOut(['message' => 'اکاؤنٹ بن گیا!', 'user' => ['name' => $name, 'email' => $email, 'balance' => 0.0]]);
        } catch (PDOException $e) {
            jsonOut(['error' => 'یہ ای میل پہلے سے رجسٹرڈ ہے'], 400);
        }
        break;

    case 'login':
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            jsonOut(['error' => 'غلط ای میل یا پاسورڈ'], 400);
        }
        if ($user['is_blocked'] == 1) {
            jsonOut(['error' => 'آپ کا اکاؤنٹ ایڈمن کی طرف سے بلاک کر دیا گیا ہے'], 403);
        }
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        jsonOut([
            'message' => 'خوش آمدید!',
            'is_admin' => ($user['email'] === ADMIN_EMAIL),
            'user' => ['name' => $user['name'], 'email' => $user['email'], 'balance' => (float)$user['balance']]
        ]);
        break;

    case 'logout':
        session_destroy();
        jsonOut(['message' => 'لاگ آؤٹ ہو گئے']);
        break;

    case 'me':
        $user = requireLogin();
        jsonOut([
            'user' => ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'balance' => (float)$user['balance']],
            'is_admin' => ($user['email'] === ADMIN_EMAIL)
        ]);
        break;

    case 'forgot_password':
        $email = strtolower(trim($data['email'] ?? ''));
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if (!$stmt->fetch()) jsonOut(['error' => 'یہ ای میل رجسٹرڈ نہیں ہے'], 404);
        $code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = date('c', strtotime('+15 minutes'));
        $db->prepare("INSERT INTO password_resets (email, code, expires_at) VALUES (?, ?, ?)")->execute([$email, $code, $expires]);
        
        $subject = "Password Reset Code - Shadow OTP 3D";
        $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: noreply@" . $_SERVER['HTTP_HOST'] . "\r\n";
        $body = "<div style='font-family:sans-serif;padding:20px;background:#0f172a;color:#fff;border-radius:10px;'>
                 <h2 style='color:#38bdf8;'>پاسورڈ ری سیٹ کی درخواست</h2>
                 <p>آپ کا 6 ہندسوں کا کوڈ:</p><h1 style='letter-spacing:5px;color:#4ade80;'>{$code}</h1>
                 <p>یہ کوڈ 15 منٹ تک کارآمد ہے۔</p></div>";
        if (@mail($email, $subject, $body, $headers)) {
            jsonOut(['message' => '6 ہندسوں کا کوڈ آپ کی ای میل پر بھیج دیا گیا ہے!']);
        }
        jsonOut(['error' => 'ای میل بھیجنے میں مسئلہ آیا (Hostinger Email سیٹنگز چیک کریں)'], 500);
        break;

    case 'reset_password':
        $email = strtolower(trim($data['email'] ?? ''));
        $code = trim($data['code'] ?? '');
        $newPass = $data['new_password'] ?? '';
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM password_resets WHERE email = ? AND code = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$email, $code]);
        $row = $stmt->fetch();
        if (!$row || strtotime($row['expires_at']) < time()) {
            jsonOut(['error' => 'غلط یا ایکسپائرڈ کوڈ'], 400);
        }
        $db->prepare("UPDATE users SET password_hash = ? WHERE email = ?")->execute([password_hash($newPass, PASSWORD_DEFAULT), $email]);
        $db->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);
        jsonOut(['message' => 'پاسورڈ کامیابی سے تبدیل ہو گیا! اب لاگ ان کریں۔']);
        break;

    case 'payment_request':
        $user = requireLogin();
        $method = trim($data['method'] ?? '');
        $sender = trim($data['sender_number'] ?? '');
        $tid = trim($data['tid'] ?? '');
        $amount = floatval($data['amount'] ?? 0);
        $sms = trim($data['sms_proof'] ?? '');
        if ($amount <= 0 || !$tid || !$sender) jsonOut(['error' => 'رقم، نمبر اور TID لازمی لکھیں'], 400);
        $db = getDB();
        $db->prepare("INSERT INTO payments (user_id, method, sender_number, tid, amount, sms_proof, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)")
           ->execute([$user['id'], $method, $sender, $tid, $amount, $sms, date('c')]);
        jsonOut(['message' => 'آپ کی پیمنٹ ریکویسٹ ایڈمن کو بھیج دی گئی ہے، ویریفائی ہونے پر بیلنس ایڈ ہو جائے گا۔']);
        break;

    case 'payment_history':
        $user = requireLogin();
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 20");
        $stmt->execute([$user['id']]);
        jsonOut(['payments' => $stmt->fetchAll()]);
        break;

    case 'prices':
        $country = preg_replace('/[^a-z]/', '', strtolower($_GET['country'] ?? 'russia'));
        $margin = floatval(getSetting('profit_margin', DEFAULT_PROFIT_MARGIN));
        $res = curl5sim(FIVESIM_BASE_URL . "/guest/prices?country={$country}", false);
        if ($res['status'] !== 200) jsonOut(['error' => 'ریٹس لوڈ نہیں ہو سکے'], 500);
        $raw = json_decode($res['body'], true);
        $countryData = $raw[$country] ?? [];
        $services = [];
        foreach ($countryData as $sName => $ops) {
            $minCost = null;
            $total = 0;
            foreach ($ops as $op => $info) {
                $cost = floatval($info['cost'] ?? 0);
                $count = intval($info['count'] ?? 0);
                if ($count > 0 && ($minCost === null || $cost < $minCost)) {
                    $minCost = $cost;
                }
                $total += $count;
            }
            if ($minCost !== null && $total > 0) {
                $price = round($minCost * $margin, 2);
                if ($price <= $minCost) $price = round($minCost + 0.02, 2);
                $services[] = ['service' => $sName, 'price' => $price, 'count' => $total];
            }
        }
        jsonOut(['services' => $services]);
        break;

    case 'buy':
        $user = requireLogin();
        $country = $data['country'] ?? '';
        $service = $data['service'] ?? '';
        $price = floatval($data['price'] ?? 0);
        if ($user['balance'] < $price) jsonOut(['error' => 'آپ کا بیلنس کم ہے، پہلے پیمنٹ ایڈ کریں۔'], 400);
        $res = curl5sim(FIVESIM_BASE_URL . "/user/buy/activation/{$country}/any/{$service}", true);
        if ($res['status'] !== 200) jsonOut(['error' => 'نمبر دستیاب نہیں ہے یا سرور بیلنس/API Key کا مسئلہ ہے۔'], 400);
        $order = json_decode($res['body'], true);
        $db = getDB();
        $db->prepare("UPDATE users SET balance = balance - ? WHERE id = ?")->execute([$price, $user['id']]);
        $db->prepare("INSERT INTO orders (user_id, fivesim_order_id, country, service, phone, price, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'PENDING', ?)")
           ->execute([$user['id'], $order['id'], $country, $service, $order['phone'], $price, date('c')]);
        $newBal = $user['balance'] - $price;
        jsonOut(['id' => $order['id'], 'phone' => $order['phone'], 'balance' => round($newBal, 2)]);
        break;

    case 'check':
        requireLogin();
        $orderId = intval($_GET['order_id'] ?? 0);
        $res = curl5sim(FIVESIM_BASE_URL . "/user/check/{$orderId}", true);
        if ($res['status'] === 200) {
            $d = json_decode($res['body'], true);
            $code = $d['sms'][0]['code'] ?? null;
            if ($code) {
                $db = getDB();
                $db->prepare("UPDATE orders SET otp_code = ?, status = 'COMPLETED' WHERE fivesim_order_id = ?")->execute([$code, $orderId]);
            }
            jsonOut(['code' => $code, 'status' => $d['status'] ?? '']);
        }
        jsonOut(['error' => 'چیک نہیں ہو سکا'], 400);
        break;

    case 'cancel':
        $user = requireLogin();
        $orderId = intval($_GET['order_id'] ?? 0);
        $res = curl5sim(FIVESIM_BASE_URL . "/user/cancel/{$orderId}", true);
        if ($res['status'] === 200) {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM orders WHERE fivesim_order_id = ? AND user_id = ?");
            $stmt->execute([$orderId, $user['id']]);
            $order = $stmt->fetch();
            if ($order && $order['status'] === 'PENDING') {
                $db->prepare("UPDATE orders SET status = 'CANCELED' WHERE id = ?")->execute([$order['id']]);
                $db->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$order['price'], $user['id']]);
            }
            jsonOut(['message' => 'آرڈر کینسل اور رقم واپس ہو گئی']);
        }
        jsonOut(['error' => 'کینسل نہیں ہو سکا'], 400);
        break;

    // --- ایڈمن پینل APIs ---
    case 'admin_data':
        requireAdmin();
        $db = getDB();
        $payments = $db->query("SELECT p.*, u.email, u.name FROM payments p JOIN users u ON p.user_id = u.id ORDER BY p.id DESC")->fetchAll();
        $stmt = $db->prepare("SELECT id, name, email, balance, is_blocked, created_at FROM users WHERE email != ?");
        $stmt->execute([ADMIN_EMAIL]);
        $users = $stmt->fetchAll();
        jsonOut([
            'payments' => $payments,
            'users' => $users,
            'settings' => [
                'fivesim_api_key' => getSetting('fivesim_api_key', DEFAULT_FIVESIM_API_KEY),
                'profit_margin' => getSetting('profit_margin', DEFAULT_PROFIT_MARGIN)
            ]
        ]);
        break;

    case 'admin_settings':
        requireAdmin();
        $apiKey = trim($data['fivesim_api_key'] ?? '');
        $margin = trim($data['profit_margin'] ?? '1.30');
        if (!$apiKey) jsonOut(['error' => 'API Key خالی نہیں ہو سکتی'], 400);
        $pm = floatval($margin);
        if ($pm < 1.0) jsonOut(['error' => 'پرافٹ مارجن کم از کم 1.0 ہونا چاہیے (مثلاً 1.30 = 30% منافع)'], 400);
        setSetting('fivesim_api_key', $apiKey);
        setSetting('profit_margin', (string)$pm);
        jsonOut(['message' => 'نئی API Key اور پرافٹ مارجن محفوظ ہو گئے!']);
        break;

    case 'admin_payment_action':
        requireAdmin();
        $pid = intval($data['pid'] ?? 0);
        $act = $data['act'] ?? '';
        $note = trim($data['note'] ?? '');
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM payments WHERE id = ?");
        $stmt->execute([$pid]);
        $p = $stmt->fetch();
        if (!$p || $p['status'] !== 'pending') jsonOut(['error' => 'یہ پیمنٹ پہلے ہی پروسیس ہو چکی ہے'], 400);
        if ($act === 'approve') {
            $db->prepare("UPDATE payments SET status = 'approved', admin_note = ? WHERE id = ?")->execute([$note ?: 'Approved', $pid]);
            $db->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$p['amount'], $p['user_id']]);
        } elseif ($act === 'reject') {
            $db->prepare("UPDATE payments SET status = 'rejected', admin_note = ? WHERE id = ?")->execute([$note ?: 'Wrong Proof / TID', $pid]);
        }
        jsonOut(['message' => "پیمنٹ {$act} ہو گئی!"]);
        break;

    case 'admin_toggle_block':
        requireAdmin();
        $uid = intval($data['uid'] ?? 0);
        $db = getDB();
        $stmt = $db->prepare("SELECT is_blocked FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $u = $stmt->fetch();
        if ($u) {
            $newStatus = $u['is_blocked'] == 1 ? 0 : 1;
            $db->prepare("UPDATE users SET is_blocked = ? WHERE id = ?")->execute([$newStatus, $uid]);
        }
        jsonOut(['message' => 'یوزر اسٹیٹس اپ ڈیٹ ہو گیا']);
        break;

    default:
        jsonOut(['error' => 'Invalid API action'], 404);
}
