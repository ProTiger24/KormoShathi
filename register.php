<?php
require_once 'config/database.php';
$db = (new Database())->getConnection();

$rawToken = $_GET['token'] ?? '';
if ($rawToken === '') {
    exit('<body style="font-family:sans-serif;padding:40px;text-align:center"><h2 style="color:#dc3545">Valid Invitation Link Required</h2><p>Registration only by invitation from HR.</p><a href="login.php">Back to Login</a></body>');
}

$hash = hash('sha256', $rawToken);
$inv = $db->prepare("SELECT * FROM employee_registration_invites WHERE token_hash = ? AND status = 'pending' AND expires_at > NOW() LIMIT 1");
$inv->execute([$hash]);
$invite = $inv->fetch(PDO::FETCH_ASSOC);

if (!$invite) {
    exit('<body style="font-family:sans-serif;padding:40px;text-align:center"><h2 style="color:#dc3545">Invalid or Expired Link</h2><p>Please contact HR.</p></body>');
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];

$old = fn($k, $d='') => htmlspecialchars($_POST[$k] ?? $d, ENT_QUOTES, 'UTF-8');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) $errors[] = 'Security token mismatch. Reload করুন।';
    $email = $invite['invited_email'];

    foreach (['first_name','last_name','phone','date_of_birth','address'] as $f) {
        if (trim($_POST[$f] ?? '') === '') $errors[] = ucfirst(str_replace('_',' ',$f)).' is required';
    }

    $dup = $db->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
    $dup->execute([$email]);
    if ($dup->fetch()) $errors[] = 'An account with this email already exists.';

    if (!$errors) {
        $db->beginTransaction();
        try {
            $u = $db->prepare("UPDATE employee_registration_invites SET status='used' WHERE id=? AND status='pending'");
            $u->execute([$invite['id']]);
            if ($u->rowCount() !== 1) throw new Exception('Invite already used');

            $db->prepare("INSERT INTO employee_registrations (invite_id, first_name, last_name, email, phone, department, position, date_of_birth, gender, blood_group, emergency_contact, address, status, submitted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'pending', NOW())")
              ->execute([
                $invite['id'], $_POST['first_name'], $_POST['last_name'], $email, $_POST['phone'],
                $_POST['department'] ?? null, $_POST['position'] ?? null, $_POST['date_of_birth'],
                $_POST['gender'] ?? null, $_POST['blood_group'] ?? null, $_POST['emergency_contact'] ?? null, $_POST['address']
              ]);
            $db->commit();

            exit('<body style="font-family:\'DM Sans\',sans-serif;padding:80px 20px;text-align:center;background:#f5f7fb"><div style="max-width:500px;margin:auto;background:#fff;padding:40px;border-radius:16px;box-shadow:0 8px 26px rgba(26,43,70,.045)"><div style="font-size:60px;color:#198754"><i class="fa-solid fa-circle-check"></i></div><h2 style="color:#198754;font-family:\'Plus Jakarta Sans\',sans-serif;font-weight:800;">Application Submitted!</h2><p style="color:#7b8798">HR will review your application and notify you via email.</p></div></body>');
        } catch (Throwable $e) {
            $db->rollBack();
            $errors[] = 'Submission failed. Please contact HR.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Registration - KormoShathi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root { --primary: #356df3; --ink: #17263c; --muted: #7b8798; --line: #e9edf3; --page: #f5f7fb; }
        body { background: var(--page); font-family: 'DM Sans', sans-serif; color: var(--ink); padding: 40px 15px; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 16px; box-shadow: 0 8px 26px rgba(26,43,70,.045); overflow: hidden; max-width: 800px; margin: 0 auto; }
        .card-header { background: linear-gradient(135deg, #14243a 0%, #102037 100%); color: #fff; padding: 25px 30px; border-bottom: none; }
        .card-header h4 { font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 800; margin: 0; font-size: 22px; }
        .card-body { padding: 35px 30px; }
        .section-title { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 16px; font-weight: 700; color: var(--primary); border-bottom: 2px solid #edf3ff; padding-bottom: 8px; margin-bottom: 20px; margin-top: 15px; }
        .form-label { font-weight: 600; font-size: 14px; color: #435168; margin-bottom: 8px; }
        .form-control, .form-select { border: 1px solid var(--line); padding: 12px 16px; border-radius: 8px; font-size: 15px; background-color: #fbfcfe; transition: 0.2s; }
        .form-control:focus, .form-select:focus { border-color: var(--primary); background-color: #fff; box-shadow: 0 0 0 3px rgba(53,109,243,0.1); }
        .btn-primary { background: var(--primary); border: none; padding: 14px 30px; border-radius: 8px; font-weight: 600; font-size: 16px; transition: 0.2s; width: 100%; margin-top: 20px; }
        .btn-primary:hover { background: #2859d9; transform: translateY(-2px); }
        .alert-error { background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 8px; margin-bottom: 25px; font-size: 14px; border: 1px solid #f87171; }
    </style>
</head>
<body>

<div class="card">
    <div class="card-header d-flex align-items-center gap-3">
        <i class="fa-solid fa-user-plus fa-2x" style="color: #8eb5ff;"></i>
        <div>
            <h4>Employee Registration</h4>
            <div style="font-size: 13px; color: #aebdd0; margin-top: 4px;">Complete your profile for KormoShathi</div>
        </div>
    </div>
    <div class="card-body">
        
        <?php if ($errors): ?>
            <div class="alert-error">
                <?php foreach ($errors as $e) echo '<div><i class="fa-solid fa-circle-exclamation me-2"></i>'.htmlspecialchars($e).'</div>'; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            
            <div class="section-title"><i class="fa-solid fa-user-circle me-2"></i> Basic Information</div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                    <input class="form-control" name="first_name" value="<?= $old('first_name') ?>" required placeholder="Enter first name">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input class="form-control" name="last_name" value="<?= $old('last_name') ?>" required placeholder="Enter last name">
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Email (Invited)</label>
                    <input class="form-control" value="<?= htmlspecialchars($invite['invited_email']) ?>" disabled style="background-color: #e9ecef; cursor: not-allowed;">
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                    <input class="form-control" name="phone" value="<?= $old('phone') ?>" required placeholder="Enter phone number">
                </div>
            </div>

            <div class="section-title"><i class="fa-solid fa-briefcase me-2"></i> Job Information</div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Department</label>
                    <select class="form-select" name="department">
                        <option value="">Select Department</option>
                        <?php foreach (['IT','HR','Finance','Marketing','Sales','Operations'] as $d): ?>
                            <option <?= ($_POST['department']??'')===$d?'selected':'' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Position / Designation</label>
                    <input class="form-control" name="position" value="<?= $old('position') ?>" placeholder="e.g., Software Engineer">
                </div>
            </div>

            <div class="section-title"><i class="fa-solid fa-id-badge me-2"></i> Personal Information</div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">Date of Birth <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" name="date_of_birth" value="<?= $old('date_of_birth') ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Gender</label>
                    <select class="form-select" name="gender">
                        <option value="">Select</option>
                        <?php foreach (['Male','Female','Other'] as $g): ?>
                            <option <?= ($_POST['gender']??'')===$g?'selected':'' ?>><?= $g ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Blood Group</label>
                    <select class="form-select" name="blood_group">
                        <option value="">Select</option>
                        <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $b): ?>
                            <option <?= ($_POST['blood_group']??'')===$b?'selected':'' ?>><?= $b ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Emergency Contact</label>
                    <input class="form-control" name="emergency_contact" value="<?= $old('emergency_contact') ?>" placeholder="Emergency phone number">
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Address <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="address" rows="3" required placeholder="Current address"><?= $old('address') ?></textarea>
                </div>
            </div>

            <button class="btn btn-primary" type="submit">
                <i class="fa-solid fa-paper-plane me-2"></i> Submit Application
            </button>
        </form>
    </div>
</div>

</body>
</html>
