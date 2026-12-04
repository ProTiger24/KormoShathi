<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) { echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit; }

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$sender_name = $_SESSION['first_name'] ?? 'Someone';
$method = $_SERVER['REQUEST_METHOD'];

// 🟢 last_active ping: প্রতি ৩০ সেকেন্ডে একবার (প্রতি request এ না)
$doPing = (time() - ($_SESSION['last_ping'] ?? 0)) > 30;
if ($doPing) { $_SESSION['last_ping'] = time(); }

// 🟢 সবচেয়ে গুরুত্বপূর্ণ: session lock ছেড়ে দাও।
// না ছাড়লে polling request চলাকালীন message send request লাইনে দাঁড়িয়ে থাকে।
session_write_close();

$db = (new Database())->getConnection();
if (!$db) { http_response_code(500); echo json_encode(['success' => false, 'message' => 'Database connection failed']); exit; }

if ($doPing) {
    try { $db->prepare("UPDATE users SET last_active = NOW() WHERE id = ?")->execute([$user_id]); } catch (Exception $e) {}
}

// 🟢 Cloudinary credentials
function getCloudinaryCreds() {
    $cloud_url = getenv('CLOUDINARY_URL');
    if (!$cloud_url) {
        $env_path = __DIR__ . '/../.env';
        if (file_exists($env_path)) {
            foreach (file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (strpos(trim($line), 'CLOUDINARY_URL=') === 0) {
                    $cloud_url = trim(explode('=', $line, 2)[1] ?? '', " \"'");
                    break;
                }
            }
        }
    }
    if (!$cloud_url) return null;
    preg_match('/cloudinary:\/\/(.*):(.*)@(.*)/', $cloud_url, $m);
    if (empty($m[1]) || empty($m[2]) || empty($m[3])) return null;
    return ['api_key' => $m[1], 'api_secret' => $m[2], 'cloud_name' => trim($m[3])];
}

// Fallback: server দিয়ে upload (পুরনো frontend এর জন্য)। নতুন frontend browser থেকে সরাসরি upload করবে।
function uploadToCloudinary($file_tmp_path, $public_id) {
    $c = getCloudinaryCreds();
    if (!$c) return ['error' => 'CLOUDINARY_URL not configured'];

    $timestamp = time();
    $signature = sha1("public_id=$public_id&timestamp=$timestamp" . $c['api_secret']);

    $ch = curl_init("https://api.cloudinary.com/v1_1/{$c['cloud_name']}/auto/upload");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, [
        'file' => new CURLFile($file_tmp_path),
        'api_key' => $c['api_key'],
        'timestamp' => $timestamp,
        'public_id' => $public_id,
        'signature' => $signature
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $result = json_decode($response, true);
    if ($httpCode == 200 && isset($result['secure_url'])) return ['success' => true, 'url' => $result['secure_url']];
    return ['error' => $result['error']['message'] ?? 'Upload failed'];
}

function getLastSeen($last_active) {
    if (empty($last_active) || strtotime($last_active) < strtotime('2001-01-01')) return 'Offline';
    $diff = time() - strtotime($last_active);
    if ($diff < 120) return 'Active now';
    if ($diff < 3600) return floor($diff / 60) . ' mins ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    return date('d M', strtotime($last_active));
}

if ($method == 'GET') {
    $action = $_GET['action'] ?? '';

    // 🟢 Browser থেকে সরাসরি Cloudinary তে upload করার জন্য signature (secret browser এ যায় না)
    if ($action == 'sign_upload') {
        $c = getCloudinaryCreds();
        if (!$c) { echo json_encode(['success' => false, 'error' => 'CLOUDINARY_URL not configured']); exit; }
        $public_id = 'kormoshathi/chat/' . uniqid() . '_' . time();
        $timestamp = time();
        echo json_encode([
            'success' => true,
            'cloud_name' => $c['cloud_name'],
            'api_key' => $c['api_key'],
            'timestamp' => $timestamp,
            'public_id' => $public_id,
            'signature' => sha1("public_id=$public_id&timestamp=$timestamp" . $c['api_secret'])
        ]);
        exit;
    }

    if ($action == 'get_contacts') {
        $contacts = [];
        $stmtUser = $db->prepare("SELECT department FROM users WHERE id = ?");
        $stmtUser->execute([$user_id]);
        $my_dept = $stmtUser->fetchColumn();

        // 🟢 সব group এর last message time এক query তে
        $groupLast = $db->query("SELECT m.conversation_id, MAX(m.created_at) FROM messages m JOIN conversations c ON c.id = m.conversation_id AND c.type = 'group' GROUP BY m.conversation_id")->fetchAll(PDO::FETCH_KEY_PAIR);

        // 🟢 সব individual chat এর last message time এক query তে
        $stmt = $db->prepare("
            SELECT cm2.user_id, MAX(m.created_at)
            FROM conversation_members cm1
            JOIN conversations c ON c.id = cm1.conversation_id AND c.type = 'individual'
            JOIN conversation_members cm2 ON cm2.conversation_id = cm1.conversation_id AND cm2.user_id != cm1.user_id
            JOIN messages m ON m.conversation_id = cm1.conversation_id
            WHERE cm1.user_id = ?
            GROUP BY cm2.user_id
        ");
        $stmt->execute([$user_id]);
        $userLast = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        // Groups
        $groups = $db->query("SELECT id, name FROM conversations WHERE type = 'group' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($groups as $g) {
            if ($user_type === 'hr' || $g['name'] === $my_dept) {
                $contacts[] = [
                    'id' => $g['id'], 'unique_id' => 'g_' . $g['id'],
                    'first_name' => $g['name'] . ' Group', 'last_name' => '',
                    'user_type' => 'group', 'initials' => strtoupper(substr($g['name'],0,2)),
                    'is_online' => true, 'is_group' => true, 'last_seen' => 'Group Chat',
                    'profile_picture' => null, 'last_message_time' => $groupLast[$g['id']] ?? '1970-01-01 00:00:00'
                ];
            }
        }

        // Users
        if ($user_type === 'hr') {
            $stmt = $db->prepare("SELECT id, first_name, last_name, user_type, last_active, profile_picture FROM users WHERE id != ? ORDER BY user_type DESC, first_name ASC");
            $stmt->execute([$user_id]);
        } else {
            $stmt = $db->prepare("SELECT id, first_name, last_name, user_type, last_active, profile_picture FROM users WHERE id != ? AND (user_type = 'hr' OR (user_type = 'employee' AND department = ?)) ORDER BY user_type DESC, first_name ASC");
            $stmt->execute([$user_id, $my_dept]);
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $is_online = (strtotime($u['last_active']) > strtotime('-2 minutes'));
            $contacts[] = [
                'id' => $u['id'], 'unique_id' => 'u_' . $u['id'],
                'first_name' => $u['first_name'], 'last_name' => $u['last_name'],
                'user_type' => $u['user_type'], 'initials' => strtoupper(substr($u['first_name'],0,1) . substr($u['last_name'],0,1)),
                'is_online' => $is_online, 'is_group' => false, 'last_seen' => getLastSeen($u['last_active']),
                'profile_picture' => $u['profile_picture'], 'last_message_time' => $userLast[$u['id']] ?? '1970-01-01 00:00:00'
            ];
        }

        usort($contacts, function($a, $b) { return strtotime($b['last_message_time']) - strtotime($a['last_message_time']); });
        echo json_encode(['success' => true, 'data' => $contacts]);
        exit;
    }

    if ($action == 'get_messages') {
        $contact_id = $_GET['contact_id'] ?? 0;
        $is_group = $_GET['is_group'] ?? 0;
        $after_id = (int)($_GET['after_id'] ?? 0); // optional: শুধু নতুন message আনতে

        if ($is_group == 1) {
            $conv_id = $contact_id;
        } else {
            $stmt = $db->prepare("SELECT c.id FROM conversations c JOIN conversation_members cm1 ON c.id = cm1.conversation_id AND cm1.user_id = ? JOIN conversation_members cm2 ON c.id = cm2.conversation_id AND cm2.user_id = ? WHERE c.type = 'individual' LIMIT 1");
            $stmt->execute([$user_id, $contact_id]);
            $conv = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$conv) {
                $db->prepare("INSERT INTO conversations (type) VALUES ('individual')")->execute();
                $conv_id = $db->lastInsertId();
                $db->prepare("INSERT INTO conversation_members (conversation_id, user_id) VALUES (?, ?), (?, ?)")->execute([$conv_id, $user_id, $conv_id, $contact_id]);
            } else {
                $conv_id = $conv['id'];
            }
        }

        $sql = "SELECT m.*, u.first_name, u.last_name FROM messages m JOIN users u ON m.sender_id = u.id WHERE m.conversation_id = ?";
        $params = [$conv_id];
        if ($after_id > 0) { $sql .= " AND m.id > ?"; $params[] = $after_id; }
        $sql .= " ORDER BY m.created_at ASC, m.id ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $db->prepare("UPDATE messages SET is_read = 1 WHERE conversation_id = ? AND sender_id != ? AND is_read = 0")->execute([$conv_id, $user_id]);
        echo json_encode(['success' => true, 'conversation_id' => $conv_id, 'messages' => $messages]);
        exit;
    }
}

if ($method == 'POST') {
    try {
        $conv_id = $_POST['conversation_id'] ?? 0;
        $receiver_id = $_POST['receiver_id'] ?? 0;
        $is_group = $_POST['is_group'] ?? 0;
        $message = trim($_POST['message'] ?? '');

        $attachment = null; $file_name = null;

        // 🟢 নতুন পদ্ধতি: browser আগেই Cloudinary তে upload করেছে, শুধু URL আসছে
        $attachment_url = trim($_POST['attachment_url'] ?? '');
        if ($attachment_url !== '') {
            $c = getCloudinaryCreds();
            $prefix = $c ? 'https://res.cloudinary.com/' . $c['cloud_name'] . '/' : null;
            if ($prefix && strpos($attachment_url, $prefix) === 0) {
                $attachment = $attachment_url;
                $file_name = substr(trim($_POST['file_name'] ?? 'file'), 0, 200);
            }
        }
        // পুরনো পদ্ধতি (fallback): server দিয়ে upload
        elseif (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $public_id = 'kormoshathi/chat/' . uniqid() . '_' . time();
            $upload_result = uploadToCloudinary($_FILES['file']['tmp_name'], $public_id);
            if (isset($upload_result['success'])) {
                $attachment = $upload_result['url'];
                $file_name = $_FILES['file']['name'];
            }
        }

        if (!$conv_id && $receiver_id && !$is_group) {
            $stmt = $db->prepare("SELECT c.id FROM conversations c JOIN conversation_members cm1 ON c.id = cm1.conversation_id AND cm1.user_id = ? JOIN conversation_members cm2 ON c.id = cm2.conversation_id AND cm2.user_id = ? WHERE c.type = 'individual' LIMIT 1");
            $stmt->execute([$user_id, $receiver_id]);
            $conv = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($conv) {
                $conv_id = $conv['id'];
            } else {
                $db->prepare("INSERT INTO conversations (type) VALUES ('individual')")->execute();
                $conv_id = $db->lastInsertId();
                $db->prepare("INSERT INTO conversation_members (conversation_id, user_id) VALUES (?, ?), (?, ?)")->execute([$conv_id, $user_id, $conv_id, $receiver_id]);
            }
        }

        if ($conv_id && ($message !== '' || $attachment)) {
            $stmt = $db->prepare("INSERT INTO messages (conversation_id, sender_id, message, attachment, file_name) VALUES (?, ?, ?, ?, ?)");
            if ($stmt->execute([$conv_id, $user_id, $message, $attachment, $file_name])) {

                // 🟢 Notification: loop এর বদলে একটাই query
                if ($is_group == 1) {
                    $g_stmt = $db->prepare("SELECT name FROM conversations WHERE id = ?");
                    $g_stmt->execute([$conv_id]);
                    $g_name = $g_stmt->fetchColumn();
                    $db->prepare("INSERT INTO notifications (user_id, title, message, type) SELECT id, 'New Group Message', ?, 'info' FROM users WHERE user_type = 'hr' AND id != ?")
                       ->execute(["$sender_name sent a message in $g_name Group", $user_id]);
                } elseif ($receiver_id) {
                    $db->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'info')")->execute([$receiver_id, "New Message", "$sender_name sent you a message."]);
                }
                echo json_encode(['success' => true, 'conversation_id' => $conv_id]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Database error: ' . implode(" ", $stmt->errorInfo())]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Empty message or invalid conversation']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
?>