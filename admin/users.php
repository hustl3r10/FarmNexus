<?php
// admin/users.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("DB Error"); }

$page_name = 'users';
$msg = ''; $msg_type = 'success';

// --- ADD FARMER ---
if (isset($_POST['action']) && $_POST['action'] === 'add') {
    $username  = trim($_POST['username']  ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email']     ?? '');
    $phone     = trim($_POST['phone']     ?? '');
    $location  = trim($_POST['location']  ?? '');
    $password  = $_POST['password']       ?? '';

    if (!$username || !$email || !$password) {
        $msg = 'Username, email, and password are required.'; $msg_type = 'danger';
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $check->execute([$username, $email]);
        if ($check->fetch()) {
            $msg = 'Username or email already exists.'; $msg_type = 'danger';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare("INSERT INTO users (username, full_name, email, phone, location, password) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$username, $full_name, $email, $phone, $location, $hash]);
            $msg = "Farmer <strong>{$username}</strong> added successfully.";
        }
    }
}

// --- EDIT FARMER ---
if (isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id        = (int)($_POST['user_id']   ?? 0);
    $username  = trim($_POST['username']   ?? '');
    $full_name = trim($_POST['full_name']  ?? '');
    $email     = trim($_POST['email']      ?? '');
    $phone     = trim($_POST['phone']      ?? '');
    $location  = trim($_POST['location']   ?? '');
    $new_pass  = $_POST['new_password']    ?? '';

    if (!$id || !$username || !$email) {
        $msg = 'Username and email are required.'; $msg_type = 'danger';
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
        $check->execute([$username, $email, $id]);
        if ($check->fetch()) {
            $msg = 'Username or email already used by another account.'; $msg_type = 'danger';
        } else {
            if ($new_pass !== '') {
                $hash = password_hash($new_pass, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("UPDATE users SET username=?, full_name=?, email=?, phone=?, location=?, password=? WHERE id=?");
                $stmt->execute([$username, $full_name, $email, $phone, $location, $hash, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET username=?, full_name=?, email=?, phone=?, location=? WHERE id=?");
                $stmt->execute([$username, $full_name, $email, $phone, $location, $id]);
            }
            $msg = "Farmer <strong>{$username}</strong> updated successfully.";
        }
    }
}

// --- DELETE FARMER ---
if (isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int)($_POST['user_id'] ?? 0);
    if ($id) {
        $get = $pdo->prepare("SELECT username FROM users WHERE id = ?");
        $get->execute([$id]);
        $del_user = $get->fetchColumn();
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        $msg = "Farmer <strong>{$del_user}</strong> deleted successfully.";
    }
}

// --- FETCH USERS ---
$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username LIKE ? OR full_name LIKE ? OR email LIKE ? ORDER BY created_at DESC");
    $like = '%' . $search . '%';
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
}
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>User Management - Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --admin-bg: #f4f7fe;
            --sidebar-width: 260px;
            --sidebar-bg: #111c44;
            --primary: #4318FF;
            --text-dark: #2b3674;
        }
        body { background-color: var(--admin-bg); font-family: 'Plus Jakarta Sans', sans-serif; }
        .sidebar {
            width: var(--sidebar-width); height: 100vh; position: fixed; top: 0; left: 0;
            background: var(--sidebar-bg); color: white; padding: 24px;
            border-right: 1px solid rgba(255,255,255,0.1);
        }
        .brand { font-size: 1.5rem; font-weight: 800; margin-bottom: 20px; display: flex; align-items: center; letter-spacing: 1px; }
        .nav-link {
            color: #a3aed0; padding: 14px 10px; margin-bottom: 5px; border-radius: 10px;
            font-weight: 500; display: flex; align-items: center; gap: 12px; text-decoration: none; transition: 0.2s;
        }
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { background: rgba(255,255,255,0.1); color: white; border-right: 4px solid var(--primary); border-radius: 10px 0 0 10px; }
        .nav-link i { width: 20px; }
        .main-content { margin-left: var(--sidebar-width); padding: 30px; }
        .card-custom { background: white; border: none; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); padding: 24px; }
        .badge-role { background: #e8f5e9; color: #2ecc71; padding: 4px 10px; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
        .avatar-circle {
            width: 40px; height: 40px; border-radius: 50%; font-weight: 800;
            display: flex; align-items: center; justify-content: center;
            background: rgba(67,24,255,0.1); color: var(--primary); flex-shrink: 0;
        }
        .search-box { border-radius: 12px; border: 1px solid #e0e0e0; padding: 9px 16px; font-size: 0.9rem; width: 280px; }
        .search-box:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(67,24,255,0.1); }
        .btn-add { background: var(--primary); color: white; border: none; border-radius: 12px; padding: 9px 20px; font-weight: 600; font-size: 0.9rem; }
        .btn-add:hover { background: #3310cc; color: white; }
        .action-btn { border-radius: 8px; padding: 5px 10px; font-size: 0.8rem; }
        tr:hover td { background: #f8f7ff; }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="brand"><i class="fas fa-seedling text-success me-2"></i> FARM<span class="text-white">NEXUS</span></div>
        <small class="fw-bold text-uppercase text-light mb-4 d-block opacity-75" style="font-size:0.7rem;">Admin Panel</small>
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="users.php" class="nav-link active"><i class="fas fa-users"></i> Manage Farmer</a>
            <a href="scans.php" class="nav-link"><i class="fas fa-database"></i> Scan History</a>
            <a href="settings.php" class="nav-link"><i class="fas fa-sliders-h"></i> System Settings</a>
            <a href="dataset.php" class="nav-link"><i class="fa-solid fa-circle-nodes"></i> Dataset Manager</a>
            <a href="security.php" class="nav-link"><i class="fas fa-lock"></i> Security & Privacy</a>
            <div style="margin-top: auto; padding-top: 100px;">
                <a href="../logout.php?redirect=admin" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
            </div>
        </div>
    </nav>

    <div class="main-content">

        <!-- Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold text-dark mb-0">Manage Farmers</h3>
                <small class="text-muted"><?php echo count($users); ?> registered farmer<?php echo count($users) !== 1 ? 's' : ''; ?></small>
            </div>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <!-- Search -->
                <form method="GET" class="d-flex align-items-center gap-2">
                    <input type="text" name="search" class="search-box" placeholder="Search name, email..." value="<?php echo htmlspecialchars($search); ?>">
                    <?php if ($search): ?>
                        <a href="users.php" class="btn btn-outline-secondary btn-sm rounded-3">Clear</a>
                    <?php endif; ?>
                </form>
                <!-- Add Button -->
                <button class="btn-add" data-bs-toggle="modal" data-bs-target="#addModal">
                    <i class="fas fa-plus me-2"></i>Add Farmer
                </button>
            </div>
        </div>

        <!-- Alert message -->
        <?php if ($msg): ?>
            <div class="alert alert-<?php echo $msg_type; ?> rounded-3 shadow-sm border-0 d-flex align-items-center gap-2">
                <i class="fas <?php echo $msg_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                <?php echo $msg; ?>
            </div>
        <?php endif; ?>

        <!-- Table -->
        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 py-3" style="width:50px;">ID</th>
                            <th>Farmer</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Location</th>
                            <th>Joined</th>
                            <th class="text-center pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-5"><i class="fas fa-users fa-2x mb-2 d-block opacity-25"></i>No farmers found.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td class="ps-3 text-secondary fw-bold">#<?php echo $user['id']; ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="avatar-circle"><?php echo strtoupper(substr($user['username'], 0, 1)); ?></div>
                                    <div>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($user['username']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($user['full_name'] ?: '—'); ?></small>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted small"><?php echo htmlspecialchars($user['email']); ?></td>
                            <td class="text-muted small"><?php echo htmlspecialchars($user['phone'] ?: '—'); ?></td>
                            <td class="text-muted small"><?php echo htmlspecialchars($user['location'] ?: '—'); ?></td>
                            <td class="text-muted small"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td class="text-center pe-3">
                                <div class="d-flex justify-content-center gap-2">
                                    <!-- Edit -->
                                    <button class="btn btn-sm btn-outline-primary action-btn edit-btn"
                                        data-id="<?php echo $user['id']; ?>"
                                        data-username="<?php echo htmlspecialchars($user['username'], ENT_QUOTES); ?>"
                                        data-full_name="<?php echo htmlspecialchars($user['full_name'], ENT_QUOTES); ?>"
                                        data-email="<?php echo htmlspecialchars($user['email'], ENT_QUOTES); ?>"
                                        data-phone="<?php echo htmlspecialchars($user['phone'], ENT_QUOTES); ?>"
                                        data-location="<?php echo htmlspecialchars($user['location'], ENT_QUOTES); ?>"
                                        data-bs-toggle="modal" data-bs-target="#editModal">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <!-- Delete -->
                                    <button class="btn btn-sm btn-outline-danger action-btn delete-btn"
                                        data-id="<?php echo $user['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($user['username'], ENT_QUOTES); ?>"
                                        data-bs-toggle="modal" data-bs-target="#deleteModal">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ===== ADD MODAL ===== -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="fas fa-user-plus text-primary me-2"></i>Add New Farmer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body pt-3">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" class="form-control rounded-3" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Full Name</label>
                                <input type="text" name="full_name" class="form-control rounded-3">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control rounded-3" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Phone</label>
                                <input type="text" name="phone" class="form-control rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Location</label>
                                <input type="text" name="location" class="form-control rounded-3">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="addPass" class="form-control rounded-start-3" required>
                                    <button type="button" class="btn btn-outline-secondary rounded-end-3" onclick="togglePass('addPass',this)"><i class="fas fa-eye"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">Add Farmer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ===== EDIT MODAL ===== -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="fas fa-user-edit text-primary me-2"></i>Edit Farmer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body pt-3">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" id="edit_username" class="form-control rounded-3" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Full Name</label>
                                <input type="text" name="full_name" id="edit_full_name" class="form-control rounded-3">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" id="edit_email" class="form-control rounded-3" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Phone</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control rounded-3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Location</label>
                                <input type="text" name="location" id="edit_location" class="form-control rounded-3">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold small">New Password <span class="text-muted">(leave blank to keep current)</span></label>
                                <div class="input-group">
                                    <input type="password" name="new_password" id="editPass" class="form-control rounded-start-3" placeholder="Enter new password to change">
                                    <button type="button" class="btn btn-outline-secondary rounded-end-3" onclick="togglePass('editPass',this)"><i class="fas fa-eye"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-3 px-4">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ===== DELETE MODAL ===== -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content rounded-4 border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" id="delete_user_id">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold text-danger"><i class="fas fa-trash-alt me-2"></i>Delete Farmer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-center">
                        <p class="mb-1">You are about to permanently delete</p>
                        <p class="fw-bold text-dark" id="delete_name_display"></p>
                        <p class="text-muted small">This will also remove all their scan history and data. This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger rounded-3 px-4">Yes, Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Populate Edit modal
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.getElementById('edit_user_id').value   = btn.dataset.id;
                document.getElementById('edit_username').value  = btn.dataset.username;
                document.getElementById('edit_full_name').value = btn.dataset.full_name;
                document.getElementById('edit_email').value     = btn.dataset.email;
                document.getElementById('edit_phone').value     = btn.dataset.phone;
                document.getElementById('edit_location').value  = btn.dataset.location;
                document.getElementById('editPass').value       = '';
            });
        });

        // Populate Delete modal
        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.getElementById('delete_user_id').value   = btn.dataset.id;
                document.getElementById('delete_name_display').textContent = btn.dataset.name;
            });
        });

        // Toggle password visibility
        function togglePass(inputId, btn) {
            const input = document.getElementById(inputId);
            const isPass = input.type === 'password';
            input.type = isPass ? 'text' : 'password';
            btn.innerHTML = isPass ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
        }
    </script>
</body>
</html>