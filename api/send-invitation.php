<?php
header("Content-Type: application/json; charset=UTF-8");
session_start();

// ডাটাবেস এবং ইমেইল কনফিগারেশন লোড করা
require_once '../config/database.php';
require_once '../config/email_config.php'; 

// এইচআর হিসেবে লগইন করা আছে কিনা চেক
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'hr') {
    echo json_encode(['success'=>false,'message'=>'Unauthorized access']); 
    exit;
}

$db = (new Database())->getConnection();
$input = json_decode(file_get_contents('php://input'), true);
$email = filter_var(trim($input['email'] ?? ''), FILTER_VALIDATE_EMAIL);

if (!$email) { 
    echo json_encode(['success'=>false,'message'=>'Please enter a valid email address']); 
    exit; 
}

// ডুপ্লিকেট ইমেইল চেক (ইউজার আগে থেকেই আছে কিনা)
$dup = $db->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
$dup->execute([$email]);
if ($dup->fetch()) { 
    echo json_encode(['success'=>false,'message'=>'This email is already registered as an employee']); 
    exit; 
}

// সিকিউর টোকেন তৈরি
$raw  = bin2hex(random_bytes(32));
$hash = hash('sha256', $raw);

try {
    // ডাটাবেসে ইনভাইটেশন সেভ করা (৭ দিনের মেয়াদ)
    $db->prepare("INSERT INTO employee_registration_invites (token_hash, invited_email, invited_by, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))")
       ->execute([$hash, $email, $_SESSION['user_id']]);
} catch (Throwable $e) {
    echo json_encode(['success'=>false,'message'=>'Database error: Could not create invitation']); 
    exit;
}

// সাইটের URL ডাইনামিকালি বের করা (লোকালহোস্ট এবং Render দুই জায়গায় কাজ করবে)
$isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $protocol = $isSecure ? "https" : "http";
$host = $_SERVER['HTTP_HOST'];
$baseUrl = $protocol . "://" . $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
$link = $baseUrl . '/register.php?token=' . $raw;

// ইমেইলের বডি তৈরি
$emailBody = "<div style='font-family:Segoe UI,sans-serif;max-width:600px;margin:auto;padding:20px;border:1px solid #e9edf3;border-radius:10px'>
    <h2 style='color:#2c5aa0;'>KormoShathi HR</h2>
    <p>Hello,</p>
    <p>You have been invited to join the KormoShathi HR System. Please click the button below to complete your registration.</p>
    <p style='text-align:center; margin: 30px 0;'>
        <a href='{$link}' style='display:inline-block;background:#2c5aa0;color:#fff;padding:12px 24px;text-decoration:none;border-radius:8px;font-weight:600;'>Complete Registration</a>
    </p>
    <p style='color:#6c757d;font-size:13px;'>This link is valid for 7 days and can only be used once.</p>
</div>";

// আপনার email_config.php এর sendEmail() ফাংশন কল করা
$mailSent = false;
try {
    $mailSent = sendEmail($email, 'KormoShathi - Complete Your Registration', $emailBody);
} catch (Throwable $e) {
    error_log("Email sending failed: " . $e->getMessage());
}

// ফ্রন্টএন্ডে রেসপন্স পাঠানো
echo json_encode([
    'success' => true, 
    'link' => $link, 
    'mail_sent' => $mailSent,
    'message' => $mailSent ? 'Invitation email sent successfully!' : 'Link created, but email failed to send. Copy the link below.'
]);
