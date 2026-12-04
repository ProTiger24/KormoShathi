<?php
session_start();
require_once '../config/helpers.php';
// HR Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'hr') { header('Location: ../login.php'); exit; }
require_once '../config/database.php';
require_once '../config/email_config.php'; // For sending emails
$db = (new Database())->getConnection();
$id = (int)($_GET['id'] ?? 0); // Get application ID from URL

// Form submission (Approve or Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $db->beginTransaction(); // Start transaction
    try {
        
        $s = $db->prepare("SELECT * FROM employee_registrations WHERE id=? AND status='pending' FOR UPDATE");
        $s->execute([$id]); $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new Exception('Application is not pending.');

        if ($action === 'approve') {
            // Check if user already exists
            $dup = $db->prepare("SELECT id FROM users WHERE email=? LIMIT 1"); $dup->execute([$r['email']]);
            if ($dup->fetch()) throw new Exception('Email already exists.');

            // Generate new Employee ID and Password
            $employee_id = 'EMP' . date('Y') . rand(1000,9999);
            $password_hash = password_hash('123456', PASSWORD_DEFAULT);
            $salary = $_POST['salary'] ?? 0;
            $join_date = $_POST['join_date'] ?? date('Y-m-d');

            // Insert new employee into users table
            $db->prepare("INSERT INTO users (employee_id, first_name, last_name, email, phone, department, position, salary, password_hash, user_type, status, join_date, blood_group, emergency_contact, date_of_birth, address, gender) VALUES (?,?,?,?,?,?,?,?,?, 'employee', 'active', ?, ?, ?, ?, ?, ?)")
              ->execute([$employee_id, $r['first_name'], $r['last_name'], $r['email'], $r['phone'], $r['department'], $r['position'], $salary, $password_hash, $join_date, $r['blood_group'], $r['emergency_contact'], $r['date_of_birth'], $r['address'], $r['gender']]);

            // Update registration status
            $db->prepare("UPDATE employee_registrations SET status='approved', reviewed_by=?, reviewed_at=NOW() WHERE id=?")->execute([$_SESSION['user_id'], $id]);
            $db->commit(); // Transaction successful

            // Send email to the new employee
            try {
                // HTTPS Fix for Render
                $isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
                $protocol = $isSecure ? "https" : "http";
                $loginUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['SCRIPT_NAME'])) . '/login.php';
                
                sendEmail($r['email'], 'KormoShathi - Your Account is Ready', "<p>Congratulations! Your account has been approved.</p><p><b>Employee ID:</b> {$employee_id}<br><b>Email:</b> {$r['email']}<br><b>Password:</b> 123456</p><p><a href='{$loginUrl}'>Login Here</a></p>");
            } catch (Throwable $e) { error_log($e->getMessage()); }

            header('Location: pending-registrations.php'); exit;

        } elseif ($action === 'reject') {
            // Rejection reason
            $reason = trim($_POST['reason'] ?? '');
            if ($reason === '') throw new Exception('Rejection reason is required.');
            
            // Update status to rejected
            $db->prepare("UPDATE employee_registrations SET status='rejected', reject_reason=?, reviewed_by=?, reviewed_at=NOW() WHERE id=?")->execute([$reason, $_SESSION['user_id'], $id]);
            $db->commit();
            
            // Send rejection email
            try { sendEmail($r['email'], 'KormoShathi - Registration Update', "<p>We regret to inform you that your application was not accepted.</p><p><b>Reason:</b><br>".nl2br(htmlspecialchars($reason))."</p>"); } catch (Throwable $e) {}
            header('Location: pending-registrations.php'); exit;
        }
    } catch (Throwable $e) { 
        // Rollback on error
        if ($db->inTransaction()) $db->rollBack(); 
        $error = 'Action failed: ' . $e->getMessage(); 
    }
}

// Load application data on page load
$s = $db->prepare("SELECT * FROM employee_registrations WHERE id=? LIMIT 1"); $s->execute([$id]); $r = $s->fetch(PDO::FETCH_ASSOC);
if (!$r) { exit('Application not found.'); }
?>
<!DOCTYPE html>
<html><head>
<meta charset="UTF-8"><title>Review Registration - KormoShathi</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
<style>
    /* Design Styles */
    body { background:#f0f2f5; font-family:'Segoe UI',sans-serif; }
    .navbar { background:linear-gradient(135deg,#2c5aa0 0%,#1e3d72 100%); padding:1rem 2rem; color:white; display:flex; justify-content:space-between; align-items:center; }
    .navbar a { color:white; text-decoration:none; background:rgba(255,255,255,0.2); padding:8px 16px; border-radius:8px; }
    .container { max-width:900px; margin:2rem auto; padding:0 20px; }
    .card { background:#fff; border-radius:15px; box-shadow:0 5px 15px rgba(0,0,0,0.1); margin-bottom:20px; overflow:hidden; }
    .card-header { background:linear-gradient(135deg,#2c5aa0 0%,#1e3d72 100%); color:white; padding:15px 20px; }
    .info-row { display:flex; padding:8px 0; border-bottom:1px solid #f0f0f0; font-size:14px; }
    .info-label { flex:0 0 150px; color:#6c757d; font-weight:600; }
    .btn-success { background:#198754; border:none; padding:12px; border-radius:8px; color:#fff; width:100%; font-weight:600; }
    .btn-danger { background:#dc3545; border:none; padding:12px; border-radius:8px; color:#fff; width:100%; font-weight:600; }
    .actions { display:flex; gap:20px; flex-wrap:wrap; } .actions > div { flex:1 1 300px; }
</style>
</head><body>
<div class="navbar"><h4 class="m-0"><i class="fas fa-file-signature me-2"></i>Review Registration</h4><a href="pending-registrations.php"><i class="fas fa-arrow-left me-2"></i>Back</a></div>
<div class="container">
    <?php if (!empty($error)): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    
    <!-- Display Application Details -->
    <div class="card">
        <div class="card-header"><h5 class="m-0"><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?> - Application</h5></div>
        <div class="card-body">
            <div class="info-row"><div class="info-label">Email</div><div class="info-value"><?= htmlspecialchars($r['email']) ?></div></div>
            <div class="info-row"><div class="info-label">Phone</div><div class="info-value"><?= htmlspecialchars($r['phone']) ?></div></div>
            <div class="info-row"><div class="info-label">Department</div><div class="info-value"><?= htmlspecialchars($r['department'] ?: '-') ?></div></div>
            <div class="info-row"><div class="info-label">Position</div><div class="info-value"><?= htmlspecialchars($r['position'] ?: '-') ?></div></div>
            <div class="info-row"><div class="info-label">DOB</div><div class="info-value"><?= htmlspecialchars($r['date_of_birth']) ?></div></div>
            <div class="info-row"><div class="info-label">Address</div><div class="info-value"><?= nl2br(htmlspecialchars($r['address'])) ?></div></div>
        </div>
    </div>

    <!-- Approve and Reject Options -->
    <div class="actions">
        <div class="card">
            <div class="card-header"><h5 class="m-0"><i class="fas fa-check me-2"></i>Approve</h5></div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="approve">
                    <div class="mb-3"><label class="form-label text-muted" style="font-size:12px;">Joining Date *</label><input type="date" class="form-control" name="join_date" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="mb-3"><label class="form-label text-muted" style="font-size:12px;">Salary (BDT) *</label><input type="number" class="form-control" name="salary" required></div>
                    <p class="text-muted" style="font-size:12px;">Default Password: <b>123456</b></p>
                    <button class="btn-success" onclick="return confirm('Are you sure you want to approve this application?')"><i class="fas fa-check me-2"></i>Approve & Activate</button>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h5 class="m-0"><i class="fas fa-times me-2"></i>Reject</h5></div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="reject">
                    <div class="mb-3"><label class="form-label text-muted" style="font-size:12px;">Reason *</label><textarea class="form-control" name="reason" rows="3" required></textarea></div>
                    <button class="btn-danger" onclick="return confirm('Are you sure you want to reject this application?')"><i class="fas fa-times me-2"></i>Reject Application</button>
                </form>
            </div>
        </div>
    </div>
</div>
</body></html>
