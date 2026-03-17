<?php
// admin/login.php
session_start();

// Database Connection
$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
$pdo = null;
$error = "";
$success = "";
$info = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { 
    // This error won't stop the page from loading but informs the user
    $error = "Database connection error. Please check XAMPP/MySQL service.";
}

// Ensure admins table exists and is seeded from settings
if ($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(100) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, email VARCHAR(255) DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
    if ((int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() === 0) {
        $seed = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('admin_username','admin_password_hash','admin_email')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $su = $seed['admin_username'] ?? 'admin';
        $sh = $seed['admin_password_hash'] ?? password_hash('admin123', PASSWORD_DEFAULT);
        $se = isset($seed['admin_email']) && $seed['admin_email'] !== '' ? $seed['admin_email'] : null;
        $pdo->prepare("INSERT INTO admins (username, password_hash, email) VALUES (?,?,?)")->execute([$su, $sh, $se]);
    }
}

// Check if already logged in
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header("Location: dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $action = $_POST['action'] ?? 'login';

    if ($action === 'send_email_code') {
        $reset_username = trim((string)($_POST['reset_username'] ?? ''));
        $reset_email = trim((string)($_POST['reset_email'] ?? ''));

        $stmt = $pdo->prepare("SELECT username, email FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$reset_username]);
        $adm_row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stored_username = $adm_row['username'] ?? '';
        $stored_email = trim((string)($adm_row['email'] ?? ''));

        if ($reset_username === '' || $reset_email === '') {
            $error = "Please provide admin username and email.";
        } elseif (!$adm_row) {
            $error = "Admin username not recognized.";
        } elseif ($stored_email === '') {
            $error = "Admin email is not configured. Please set it in Security & Privacy settings.";
        } elseif (strcasecmp($reset_email, $stored_email) !== 0) {
            $error = "Email does not match the registered admin email.";
        } else {
            $otp = (string)random_int(100000, 999999);
            $_SESSION['admin_reset_otp_hash'] = password_hash($otp, PASSWORD_DEFAULT);
            $_SESSION['admin_reset_otp_expires'] = time() + 600;
            $_SESSION['admin_reset_email'] = $stored_email;
            $_SESSION['admin_reset_username'] = $stored_username;

            $subject = 'FarmNexus Admin Password Reset Verification Code';
            $message = "Your FarmNexus admin verification code is: {$otp}\n\nThis code expires in 10 minutes.";
            $headers = "From: no-reply@farmnexus.local\r\nContent-Type: text/plain; charset=UTF-8\r\n";
            $sent = @mail($stored_email, $subject, $message, $headers);

            if ($sent) {
                $success = "Verification code sent to your admin email.";
            } else {
                // Localhost fallback so reset still works when SMTP is not configured.
                $info = "Email service is not configured on this server. Dev verification code: {$otp}";
            }
        }
    } elseif ($action === 'verify_email_code') {
        $reset_username = trim((string)($_POST['reset_username'] ?? ''));
        $reset_email = trim((string)($_POST['reset_email'] ?? ''));
        $email_code = trim((string)($_POST['email_code'] ?? ''));
        $new_password = (string)($_POST['new_password'] ?? '');
        $confirm_new_password = (string)($_POST['confirm_new_password'] ?? '');

        $otpHash = $_SESSION['admin_reset_otp_hash'] ?? '';
        $otpExpires = (int)($_SESSION['admin_reset_otp_expires'] ?? 0);
        $otpEmail = (string)($_SESSION['admin_reset_email'] ?? '');
        $otpUser = (string)($_SESSION['admin_reset_username'] ?? '');

        if ($reset_username === '' || $reset_email === '' || $email_code === '' || $new_password === '' || $confirm_new_password === '') {
            $error = "Please complete all verification fields.";
        } elseif ($new_password !== $confirm_new_password) {
            $error = "New password and confirmation do not match.";
        } elseif (strlen($new_password) < 8) {
            $error = "New password must be at least 8 characters.";
        } elseif (!$otpHash || !$otpExpires || time() > $otpExpires) {
            $error = "Verification code expired. Please request a new code.";
        } elseif ($reset_username !== $otpUser || strcasecmp($reset_email, $otpEmail) !== 0) {
            $error = "Username/email mismatch for this verification request.";
        } elseif (!password_verify($email_code, $otpHash)) {
            $error = "Invalid verification code.";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE username = ?");
            $stmt->execute([$hashed_password, $otpUser]);

            unset($_SESSION['admin_reset_otp_hash'], $_SESSION['admin_reset_otp_expires'], $_SESSION['admin_reset_email'], $_SESSION['admin_reset_username']);
            $success = "Password reset successful. You can now log in with your new password.";
        }
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare("SELECT id, username, password_hash FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $adm_row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($adm_row && password_verify($password, $adm_row['password_hash'])) {
            $_SESSION['user_id'] = $adm_row['id'];
            $_SESSION['role'] = 'admin';
            $_SESSION['admin_username'] = $adm_row['username'];
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Invalid Username or Password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Login - FarmNexus</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #4318FF;
            --primary-green: #2ecc71;
            --bg-dark: #111c44;
        }
        body {
            background-color: var(--bg-dark); 
            font-family: 'Plus Jakarta Sans', sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .login-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        .logo { 
            color: var(--primary-green); 
            font-size: 2.5rem; 
            font-weight: 800; 
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .logo i { margin-right: 8px; }
        .form-control { 
            border-radius: 10px; 
            padding: 12px; 
            margin-bottom: 15px;
            border: 1px solid #ccc;
            transition: border-color 0.2s;
        }
        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(67, 24, 255, 0.25);
        }
        .btn-login { 
            background: var(--primary-blue); 
            border: none; 
            color: white; 
            padding: 12px; 
            font-weight: 700; 
            border-radius: 10px;
        }
        .forgot-box {
            margin-top: 14px;
            text-align: left;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            padding: 10px 12px;
            background: #fafbff;
        }
        .forgot-box summary {
            cursor: pointer;
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 0.9rem;
            list-style: none;
        }
        .forgot-box summary::-webkit-details-marker {
            display: none;
        }
        .forgot-note {
            font-size: 0.75rem;
            color: #666;
            margin-top: 8px;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="logo">
            <i class="fas fa-seedling hero-pattern"></i> FarmNexus
        </div>
        <h4 class="fw-bold mb-4">Admin Access</h4>
        
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" role="alert">
                <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <?php if ($info): ?>
            <div class="alert alert-warning" role="alert">
                <?php echo $info; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="action" value="login">
            <input type="text" name="username" class="form-control" placeholder="Username" required>
            <input type="password" name="password" class="form-control" placeholder="Password" required>
            <button type="submit" class="btn btn-login w-100 mt-3">Log In</button>
        </form>

        <details class="forgot-box">
            <summary><i class="fas fa-key me-2"></i>Forgot Password?</summary>
            <form method="POST" class="mt-3">
                <input type="hidden" name="action" value="send_email_code">
                <input type="text" name="reset_username" class="form-control mb-2" placeholder="Admin Username" required>
                <input type="email" name="reset_email" class="form-control mb-2" placeholder="Registered Admin Email" required>
                <button type="submit" class="btn btn-outline-primary w-100">Send Verification Code</button>
            </form>

            <hr class="my-3">

            <form method="POST">
                <input type="hidden" name="action" value="verify_email_code">
                <input type="text" name="reset_username" class="form-control mb-2" placeholder="Admin Username" required>
                <input type="email" name="reset_email" class="form-control mb-2" placeholder="Registered Admin Email" required>
                <input type="text" name="email_code" class="form-control mb-2" placeholder="Email Verification Code" required>
                <input type="password" name="new_password" class="form-control mb-2" placeholder="New Password (min 8 chars)" required>
                <input type="password" name="confirm_new_password" class="form-control mb-2" placeholder="Confirm New Password" required>
                <button type="submit" class="btn btn-outline-primary w-100">Reset Password</button>
            </form>
            <div class="forgot-note">
                A 6-digit code is sent to the configured admin email and expires after 10 minutes.
            </div>
        </details>
        
        <small class="text-muted d-block mt-3">Default Credentials: admin / password</small>
    </div>
</body>
</html>