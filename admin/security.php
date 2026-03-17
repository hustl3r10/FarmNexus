<?php
// admin/security.php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// DB Connection
$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("DB Error"); }

// --- SET PAGE NAME FOR ACTIVE SIDEBAR LINK ---
$page_name = 'security'; 
$msg = "";
$error = "";

// --- CREATE admins TABLE (if not exists) + seed from settings ---
$pdo->exec("CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");
if ((int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() === 0) {
    $seed = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('admin_username','admin_password_hash','admin_email')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $su = $seed['admin_username'] ?? 'admin';
    $sh = $seed['admin_password_hash'] ?? password_hash('admin123', PASSWORD_DEFAULT);
    $se = isset($seed['admin_email']) && $seed['admin_email'] !== '' ? $seed['admin_email'] : null;
    $pdo->prepare("INSERT INTO admins (username, password_hash, email) VALUES (?,?,?)")->execute([$su, $sh, $se]);
}

// --- HANDLE ADMIN CRUD ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adm_action = $_POST['action'] ?? '';

    if ($adm_action === 'update_admin_profile') {
        $admin_id        = (int)($_POST['admin_id'] ?? 0);
        $new_username    = trim($_POST['new_username'] ?? '');
        $new_admin_email = trim($_POST['new_admin_email'] ?? '');
        $new_password    = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (!empty($new_password) && $new_password !== $confirm_password) {
            $error = "New Password and Confirmation do not match.";
        } elseif (empty($new_username)) {
            $error = "Username cannot be empty.";
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE username = ? AND id != ?");
            $chk->execute([$new_username, $admin_id]);
            if ($chk->fetchColumn() > 0) {
                $error = "That username is already in use by another admin.";
            } else {
                try {
                    $email_val = $new_admin_email !== '' ? $new_admin_email : null;
                    if (!empty($new_password)) {
                        $h = password_hash($new_password, PASSWORD_DEFAULT);
                        $pdo->prepare("UPDATE admins SET username=?, email=?, password_hash=? WHERE id=?")->execute([$new_username, $email_val, $h, $admin_id]);
                    } else {
                        $pdo->prepare("UPDATE admins SET username=?, email=? WHERE id=?")->execute([$new_username, $email_val, $admin_id]);
                    }
                    $msg = "Admin updated successfully!";
                } catch (Exception $e) {
                    $error = "Database error during update.";
                }
            }
        }

    } elseif ($adm_action === 'add_admin') {
        $a_username    = trim($_POST['a_username'] ?? '');
        $a_email       = trim($_POST['a_email'] ?? '');
        $a_password    = $_POST['a_password'] ?? '';
        $a_confirm_pwd = $_POST['a_confirm_password'] ?? '';

        if (empty($a_username) || empty($a_password)) {
            $error = "Username and password are required.";
        } elseif ($a_password !== $a_confirm_pwd) {
            $error = "Passwords do not match.";
        } elseif (strlen($a_password) < 8) {
            $error = "Password must be at least 8 characters.";
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE username = ?");
            $chk->execute([$a_username]);
            if ($chk->fetchColumn() > 0) {
                $error = "Admin username already exists.";
            } else {
                $h = password_hash($a_password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO admins (username, password_hash, email) VALUES (?,?,?)")->execute([$a_username, $h, $a_email !== '' ? $a_email : null]);
                $msg = "Admin '{$a_username}' added successfully.";
            }
        }

    } elseif ($adm_action === 'delete_admin') {
        $del_id = (int)($_POST['admin_id'] ?? 0);
        $total  = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
        if ($total <= 1) {
            $error = "Cannot remove the only admin account.";
        } else {
            $del_row = $pdo->prepare("SELECT username FROM admins WHERE id = ?");
            $del_row->execute([$del_id]);
            $del_name = $del_row->fetchColumn();
            if ($del_name) {
                $pdo->prepare("DELETE FROM admins WHERE id = ?")->execute([$del_id]);
                $msg = "Admin '{$del_name}' removed.";
            }
        }
    }
}

$test_user_id = 1;

// --- HANDLE FARMER CRUD ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f_action = $_POST['action'] ?? '';

    if ($f_action === 'add_farmer') {
        $f_username = trim($_POST['f_username'] ?? '');
        $f_fullname = trim($_POST['f_fullname'] ?? '');
        $f_email    = trim($_POST['f_email'] ?? '');
        $f_phone    = trim($_POST['f_phone'] ?? '');
        $f_location = trim($_POST['f_location'] ?? '');
        $f_password = $_POST['f_password'] ?? '';
        if (empty($f_username) || empty($f_email) || empty($f_password)) {
            $error = "Username, email and password are required.";
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username=? OR email=?");
            $chk->execute([$f_username, $f_email]);
            if ($chk->fetchColumn() > 0) {
                $error = "Username or email already exists.";
            } else {
                $ins = $pdo->prepare("INSERT INTO users (username, full_name, email, phone, location, password, created_at) VALUES (?,?,?,?,?,?,NOW())");
                $ins->execute([$f_username, $f_fullname, $f_email, $f_phone, $f_location, password_hash($f_password, PASSWORD_DEFAULT)]);
                $msg = "Farmer '{$f_username}' added successfully.";
            }
        }
    } elseif ($f_action === 'edit_farmer') {
        $f_id       = (int)($_POST['f_id'] ?? 0);
        $f_username = trim($_POST['f_username'] ?? '');
        $f_fullname = trim($_POST['f_fullname'] ?? '');
        $f_email    = trim($_POST['f_email'] ?? '');
        $f_phone    = trim($_POST['f_phone'] ?? '');
        $f_location = trim($_POST['f_location'] ?? '');
        $f_password = $_POST['f_password'] ?? '';
        if (empty($f_username) || empty($f_email)) {
            $error = "Username and email are required.";
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM users WHERE (username=? OR email=?) AND id != ?");
            $chk->execute([$f_username, $f_email, $f_id]);
            if ($chk->fetchColumn() > 0) {
                $error = "Username or email already in use by another user.";
            } else {
                if (!empty($f_password)) {
                    $upd = $pdo->prepare("UPDATE users SET username=?, full_name=?, email=?, phone=?, location=?, password=? WHERE id=?");
                    $upd->execute([$f_username, $f_fullname, $f_email, $f_phone, $f_location, password_hash($f_password, PASSWORD_DEFAULT), $f_id]);
                } else {
                    $upd = $pdo->prepare("UPDATE users SET username=?, full_name=?, email=?, phone=?, location=? WHERE id=?");
                    $upd->execute([$f_username, $f_fullname, $f_email, $f_phone, $f_location, $f_id]);
                }
                $msg = "Farmer updated successfully.";
            }
        }
    } elseif ($f_action === 'delete_farmer') {
        $f_id = (int)($_POST['f_id'] ?? 0);
        $d_stmt = $pdo->prepare("SELECT username FROM users WHERE id=?");
        $d_stmt->execute([$f_id]);
        $d_name = $d_stmt->fetchColumn();
        if ($d_name) {
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$f_id]);
            $msg = "Farmer '{$d_name}' deleted.";
        }
    }
}

// --- FETCH FARMERS ---
$farmer_search = trim($_GET['q'] ?? '');
$f_params = [];
$f_sql = "SELECT id, username, full_name, email, phone, location, created_at FROM users";
if ($farmer_search) {
    $f_sql .= " WHERE username LIKE ? OR full_name LIKE ? OR email LIKE ?";
    $f_params = ["%$farmer_search%", "%$farmer_search%", "%$farmer_search%"];
}
$f_sql .= " ORDER BY created_at DESC";
$f_stmt = $pdo->prepare($f_sql);
$f_stmt->execute($f_params);
$farmers = $f_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- FETCH ADMINS LIST ---
$admins_list = $pdo->query("SELECT id, username, email, created_at FROM admins ORDER BY created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
$session_admin = $_SESSION['admin_username'] ?? ($admins_list[0]['username'] ?? 'admin');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Security & Privacy - Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f7fe; font-family: 'Plus Jakarta Sans', sans-serif; }
        .sidebar { width: 260px; height: 100vh; position: fixed; background: #111c44; color: white; padding: 24px; }
        .main-content { margin-left: 260px; padding: 30px; }
        .nav-link { color: #a3aed0; padding: 14px 10px; margin-bottom: 5px; border-radius: 10px; font-weight: 500; display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .nav-link:hover, .nav-link.active { background: rgba(255,255,255,0.1); color: white; border-right: 4px solid #4318FF; }
        .card-custom { background: white; border: none; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); padding: 30px; }
        .log-table th { font-weight: 700; color: #7f8c8d; font-size: 0.8rem; }
        .log-table td { font-size: 0.9rem; }
        .btn-action { width: 100%; border-radius: 10px; font-weight: 700; }
        .alert-item { background: #f8f9fa; border-radius: 8px; padding: 10px 15px; margin-bottom: 10px; border-left: 4px solid #f1c40f; }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="brand"><i class="fas fa-seedling text-success me-2"></i> FARM<span class="text-white">NEXUS</span></div>
        <small class="fw-bold text-uppercase text-light mb-4 d-block opacity-75" style="font-size:0.7rem;">Admin Panel</small>
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Manage Farmert</a>
            <a href="scans.php" class="nav-link"><i class="fas fa-database"></i> Scan History</a>
            <a href="settings.php" class="nav-link"><i class="fas fa-sliders-h"></i> System Settings</a>
            <a href="security.php" class="nav-link active"><i class="fas fa-lock"></i> Security & Privacy</a>
            <li class="nav-item">
                    <a class="nav-link" href="dataset.php">
                        <i class="fa-solid fa-circle-nodes"></i>
                        Dataset Manager
                    </a>
            </li> 
            <div style="margin-top: auto; padding-top: 100px;">
                <a href="../logout.php?redirect=admin" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <h3 class="fw-bold mb-4">Security & Compliance Center</h3>

        <?php if($msg): ?>
            <div class="alert alert-success d-flex align-items-center rounded-3"><i class="fas fa-check-circle me-2"></i> <?php echo $msg; ?></div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-danger d-flex align-items-center rounded-3"><i class="fas fa-times-circle me-2"></i> <?php echo $error; ?></div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <div class="col-12">
                <div class="card-custom">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0"><i class="fas fa-user-shield me-2 text-primary"></i>Manage Admin</h5>
                        <button class="btn btn-primary btn-sm px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#addAdminModal">
                            <i class="fas fa-plus me-1"></i> Add Admin
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th class="small text-muted fw-bold">Username</th>
                                    <th class="small text-muted fw-bold">Email</th>
                                    <th class="small text-muted fw-bold">Role</th>
                                    <th class="small text-muted fw-bold">Created</th>
                                    <th class="small text-muted fw-bold">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($admins_list as $adm): ?>
                                <tr>
                                    <td class="fw-bold">
                                        <i class="fas fa-user-circle text-primary me-2"></i>
                                        <?php echo htmlspecialchars($adm['username']); ?>
                                        <?php if ($adm['username'] === $session_admin): ?><span class="badge bg-success bg-opacity-10 text-success ms-1">You</span><?php endif; ?>
                                    </td>
                                    <td class="text-muted small"><?php echo $adm['email'] ? htmlspecialchars($adm['email']) : '<span class="text-warning">Not set</span>'; ?></td>
                                    <td><span class="badge bg-primary bg-opacity-10 text-primary fw-semibold">Super Admin</span></td>
                                    <td class="small text-muted"><?php echo date('M d, Y', strtotime($adm['created_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary me-1"
                                            data-bs-toggle="modal" data-bs-target="#editAdminModal"
                                            data-id="<?php echo $adm['id']; ?>"
                                            data-username="<?php echo htmlspecialchars($adm['username'], ENT_QUOTES); ?>"
                                            data-email="<?php echo htmlspecialchars($adm['email'] ?? '', ENT_QUOTES); ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal" data-bs-target="#deleteAdminModal"
                                            data-id="<?php echo $adm['id']; ?>"
                                            data-username="<?php echo htmlspecialchars($adm['username'], ENT_QUOTES); ?>"
                                            <?php if (count($admins_list) <= 1): ?>disabled title="Cannot remove the only admin"<?php endif; ?>>
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mt-2 mb-0"><?php echo count($admins_list); ?> admin(s) registered.</p>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-5">
            
            <div class="col-lg-5">
                <div class="card-custom">
                    <h5 class="fw-bold mb-4"><i class="fas fa-user-lock me-2 text-primary"></i>Data Privacy & Portability</h5>
                    
                    <p class="small text-muted mb-4">Manage requests for personal data deletion and export.</p>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small text-muted">Data Deletion (Right to be Forgotten)</label>
                            <input type="hidden" name="action" value="delete_user_data">
                            <button type="submit" class="btn btn-sm btn-outline-danger btn-action" onclick="return confirm('WARNING: Permanently delete ALL data for User ID <?php echo $test_user_id; ?>?');">
                                <i class="fas fa-eraser me-2"></i>Trigger Data Deletion
                            </button>
                            <p class="small text-danger mt-1">This includes scans, images, and user history.</p>
                        </div>
                    </form>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small text-muted">Data Export (GDPR/CCPA)</label>
                            <input type="hidden" name="action" value="download_data">
                            <button type="submit" class="btn btn-sm btn-outline-primary btn-action">
                                <i class="fas fa-download me-2"></i>Download User Data
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Manage Users Column -->
            <div class="col-lg-7">
                <div class="card-custom">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold mb-0"><i class="fas fa-users me-2 text-success"></i>Manage Users</h5>
                        <button class="btn btn-success btn-sm px-3 fw-bold" data-bs-toggle="modal" data-bs-target="#addFarmerModal">
                            <i class="fas fa-plus me-1"></i> Add Farmer
                        </button>
                    </div>

                    <form method="GET" class="mb-3">
                        <div class="input-group">
                            <input type="text" name="q" class="form-control" placeholder="Search username, name or email..." value="<?php echo htmlspecialchars($farmer_search); ?>">
                            <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                            <?php if ($farmer_search): ?><a href="security.php" class="btn btn-outline-danger"><i class="fas fa-times"></i></a><?php endif; ?>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th class="small text-muted fw-bold">#</th>
                                    <th class="small text-muted fw-bold">Username</th>
                                    <th class="small text-muted fw-bold">Full Name</th>
                                    <th class="small text-muted fw-bold">Email</th>
                                    <th class="small text-muted fw-bold">Location</th>
                                    <th class="small text-muted fw-bold">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($farmers)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No users found.</td></tr>
                                <?php else: ?>
                                <?php foreach ($farmers as $f): ?>
                                <tr>
                                    <td class="text-muted small"><?php echo $f['id']; ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($f['username']); ?></td>
                                    <td><?php echo htmlspecialchars($f['full_name'] ?? '—'); ?></td>
                                    <td class="small text-muted"><?php echo htmlspecialchars($f['email']); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($f['location'] ?? '—'); ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary me-1"
                                            data-bs-toggle="modal" data-bs-target="#editFarmerModal"
                                            data-id="<?php echo $f['id']; ?>"
                                            data-username="<?php echo htmlspecialchars($f['username'], ENT_QUOTES); ?>"
                                            data-fullname="<?php echo htmlspecialchars($f['full_name'] ?? '', ENT_QUOTES); ?>"
                                            data-email="<?php echo htmlspecialchars($f['email'], ENT_QUOTES); ?>"
                                            data-phone="<?php echo htmlspecialchars($f['phone'] ?? '', ENT_QUOTES); ?>"
                                            data-location="<?php echo htmlspecialchars($f['location'] ?? '', ENT_QUOTES); ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal" data-bs-target="#deleteFarmerModal"
                                            data-id="<?php echo $f['id']; ?>"
                                            data-username="<?php echo htmlspecialchars($f['username'], ENT_QUOTES); ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mt-2 mb-0"><?php echo count($farmers); ?> user(s) found.</p>
                </div>
            </div>

        </div>
    </div>

<!-- Edit Admin Modal -->
<div class="modal fade" id="editAdminModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="update_admin_profile">
            <input type="hidden" name="admin_id" id="admin_edit_id">
            <div class="modal-header"><h5 class="modal-title fw-bold"><i class="fas fa-user-shield me-2 text-primary"></i>Edit Admin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small">Username <span class="text-danger">*</span></label>
                    <input type="text" name="new_username" id="admin_edit_username" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small">Admin Email <small class="text-muted">(for password reset OTP)</small></label>
                    <input type="email" name="new_admin_email" id="admin_edit_email" class="form-control" placeholder="admin@example.com">
                </div>
                <div class="mb-3">
                    <label class="form-label small">New Password <small class="text-muted">(leave blank to keep current)</small></label>
                    <input type="password" name="new_password" class="form-control" placeholder="••••••••" minlength="8">
                </div>
                <div class="mb-3">
                    <label class="form-label small">Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" placeholder="••••••••">
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold px-4"><i class="fas fa-save me-2"></i>Save Changes</button></div>
        </form>
    </div>
</div>

<!-- Add Admin Modal -->
<div class="modal fade" id="addAdminModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add_admin">
            <div class="modal-header"><h5 class="modal-title fw-bold"><i class="fas fa-user-plus me-2 text-primary"></i>Add New Admin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label small">Username <span class="text-danger">*</span></label><input type="text" name="a_username" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small">Email <small class="text-muted">(for password reset OTP)</small></label><input type="email" name="a_email" class="form-control" placeholder="admin@example.com"></div>
                <div class="mb-3"><label class="form-label small">Password <span class="text-danger">*</span></label><input type="password" name="a_password" class="form-control" required minlength="8"></div>
                <div class="mb-3"><label class="form-label small">Confirm Password <span class="text-danger">*</span></label><input type="password" name="a_confirm_password" class="form-control" required minlength="8"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold px-4"><i class="fas fa-user-plus me-2"></i>Add Admin</button></div>
        </form>
    </div>
</div>

<!-- Delete Admin Modal -->
<div class="modal fade" id="deleteAdminModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="delete_admin">
            <input type="hidden" name="admin_id" id="delete_admin_id">
            <div class="modal-header"><h5 class="modal-title fw-bold text-danger">Remove Admin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3 d-block"></i>
                <p>Remove admin <strong id="delete_admin_username"></strong>?<br><small class="text-muted">This action cannot be undone.</small></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger fw-bold px-4">Remove</button></div>
        </form>
    </div>
</div>

<!-- Add Farmer Modal -->
<div class="modal fade" id="addFarmerModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add_farmer">
            <div class="modal-header"><h5 class="modal-title fw-bold">Add New Farmer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label small">Username <span class="text-danger">*</span></label><input type="text" name="f_username" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small">Full Name</label><input type="text" name="f_fullname" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">Email <span class="text-danger">*</span></label><input type="email" name="f_email" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small">Phone</label><input type="text" name="f_phone" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">Location</label><input type="text" name="f_location" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">Password <span class="text-danger">*</span></label><input type="password" name="f_password" class="form-control" required minlength="8"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success fw-bold px-4">Add Farmer</button></div>
        </form>
    </div>
</div>

<!-- Edit Farmer Modal -->
<div class="modal fade" id="editFarmerModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="edit_farmer">
            <input type="hidden" name="f_id" id="edit_f_id">
            <div class="modal-header"><h5 class="modal-title fw-bold">Edit Farmer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label small">Username <span class="text-danger">*</span></label><input type="text" name="f_username" id="edit_f_username" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small">Full Name</label><input type="text" name="f_fullname" id="edit_f_fullname" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">Email <span class="text-danger">*</span></label><input type="email" name="f_email" id="edit_f_email" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small">Phone</label><input type="text" name="f_phone" id="edit_f_phone" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">Location</label><input type="text" name="f_location" id="edit_f_location" class="form-control"></div>
                <div class="mb-3"><label class="form-label small">New Password <small class="text-muted">(leave blank to keep current)</small></label><input type="password" name="f_password" class="form-control" minlength="8"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold px-4">Save Changes</button></div>
        </form>
    </div>
</div>

<!-- Delete Farmer Modal -->
<div class="modal fade" id="deleteFarmerModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="delete_farmer">
            <input type="hidden" name="f_id" id="delete_f_id">
            <div class="modal-header"><h5 class="modal-title fw-bold text-danger">Delete Farmer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3 d-block"></i>
                <p>Delete farmer <strong id="delete_f_username"></strong>?<br><small class="text-muted">All scan history will remain in the database.</small></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger fw-bold px-4">Delete</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const editAdminModal = document.getElementById('editAdminModal');
editAdminModal.addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('admin_edit_id').value       = btn.dataset.id;
    document.getElementById('admin_edit_username').value = btn.dataset.username;
    document.getElementById('admin_edit_email').value    = btn.dataset.email;
});
const deleteAdminModal = document.getElementById('deleteAdminModal');
deleteAdminModal.addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('delete_admin_id').value             = btn.dataset.id;
    document.getElementById('delete_admin_username').textContent = btn.dataset.username;
});
const editFarmerModal = document.getElementById('editFarmerModal');
editFarmerModal.addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('edit_f_id').value       = btn.dataset.id;
    document.getElementById('edit_f_username').value = btn.dataset.username;
    document.getElementById('edit_f_fullname').value = btn.dataset.fullname;
    document.getElementById('edit_f_email').value    = btn.dataset.email;
    document.getElementById('edit_f_phone').value    = btn.dataset.phone;
    document.getElementById('edit_f_location').value = btn.dataset.location;
});
const deleteFarmerModal = document.getElementById('deleteFarmerModal');
deleteFarmerModal.addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('delete_f_id').value          = btn.dataset.id;
    document.getElementById('delete_f_username').textContent = btn.dataset.username;
});
</script>

</body>
</html>