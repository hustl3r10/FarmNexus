<?php
// admin/scans.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$host = 'localhost';
$db = 'agrosafe_db';
$u = 'root';
$p = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB Error");
}

$page_name = 'scans';
$msg = '';
$msgType = 'success';

// Handle scan status update
if (isset($_POST['action']) && $_POST['action'] === 'update_status') {
    $scanId = (int)($_POST['scan_id'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $allowed = ['Pending', 'Active', 'Resolved'];

    if ($scanId > 0 && in_array($status, $allowed, true)) {
        $stmt = $pdo->prepare("UPDATE history SET status = ? WHERE id = ?");
        $stmt->execute([$status, $scanId]);
        $msg = 'Scan status updated successfully.';
    } else {
        $msg = 'Invalid status update request.';
        $msgType = 'danger';
    }
}

// Handle scan deletion
if (isset($_POST['action']) && $_POST['action'] === 'delete_scan') {
    $scanId = (int)($_POST['scan_id'] ?? 0);
    if ($scanId > 0) {
        $stmt = $pdo->prepare("DELETE FROM history WHERE id = ?");
        $stmt->execute([$scanId]);
        $msg = 'Scan record deleted successfully.';
    } else {
        $msg = 'Invalid delete request.';
        $msgType = 'danger';
    }
}

// Filters
$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$severityFilter = trim($_GET['severity'] ?? '');
$userFilter = (int)($_GET['user_id'] ?? 0);

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(h.diagnosis LIKE ? OR h.symptom LIKE ? OR u.username LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($statusFilter !== '' && in_array($statusFilter, ['Pending', 'Active', 'Resolved'], true)) {
    $where[] = 'h.status = ?';
    $params[] = $statusFilter;
}

if ($severityFilter !== '' && in_array($severityFilter, ['1', '2'], true)) {
    $where[] = 'h.severity = ?';
    $params[] = (int)$severityFilter;
}

if ($userFilter > 0) {
    $where[] = 'h.user_id = ?';
    $params[] = $userFilter;
}

$sql = "
    SELECT h.*, u.username, u.full_name
    FROM history h
    JOIN users u ON h.user_id = u.id
";

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY h.date DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$scans = $stmt->fetchAll(PDO::FETCH_ASSOC);

$userStmt = $pdo->query("SELECT id, username FROM users ORDER BY username ASC");
$users = $userStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Global Scan Database</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --admin-bg: #f4f7fe;
            --sidebar-width: 260px;
            --sidebar-bg: #111c44;
            --primary: #4318FF;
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
        .nav-link:hover, .nav-link.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { border-right: 4px solid var(--primary); border-radius: 10px 0 0 10px; }
        .main-content { margin-left: var(--sidebar-width); padding: 30px; }
        .card-custom { background: white; border: none; border-radius: 20px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); padding: 20px; }
        .search-input, .filter-select { border-radius: 10px; border: 1px solid #d7deea; font-size: 0.9rem; }
        .table-custom th { color: #7f8c8d; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.4px; }
        .table-custom td { vertical-align: middle; }
        .badge-status { font-size: 0.72rem; padding: 6px 10px; border-radius: 999px; }
        .symptom-cell {
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="brand"><i class="fas fa-seedling text-success me-2"></i> FARM<span class="text-white">NEXUS</span></div>
        <small class="fw-bold text-uppercase text-light mb-4 d-block opacity-75" style="font-size:0.7rem;">Admin Panel</small>
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="users.php" class="nav-link"><i class="fas fa-users"></i> Manage Farmer</a>
            <a href="scans.php" class="nav-link active"><i class="fas fa-database"></i> Scan History</a>
            <a href="settings.php" class="nav-link"><i class="fas fa-sliders-h"></i> System Settings</a>
            <a href="security.php" class="nav-link"><i class="fas fa-lock"></i> Security & Privacy</a>
            <a class="nav-link" href="dataset.php"><i class="fa-solid fa-circle-nodes"></i> Dataset Manager</a>
            <div style="margin-top: auto; padding-top: 100px;">
                <a href="../logout.php?redirect=admin" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-3">
            <div>
                <h3 class="fw-bold mb-0">Manage Scan History</h3>
                <small class="text-muted"><?php echo count($scans); ?> scan record<?php echo count($scans) !== 1 ? 's' : ''; ?> shown</small>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-<?php echo $msgType; ?> rounded-3 border-0 shadow-sm mb-3">
                <i class="fas <?php echo $msgType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-2"></i><?php echo $msg; ?>
            </div>
        <?php endif; ?>

        <div class="card-custom mb-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-lg-4">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" name="q" class="form-control search-input" placeholder="Diagnosis, symptom, user..." value="<?php echo htmlspecialchars($q); ?>">
                </div>
                <div class="col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Status</label>
                    <select name="status" class="form-select filter-select">
                        <option value="">All</option>
                        <option value="Pending" <?php echo $statusFilter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Active" <?php echo $statusFilter === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Resolved" <?php echo $statusFilter === 'Resolved' ? 'selected' : ''; ?>>Resolved</option>
                    </select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Severity</label>
                    <select name="severity" class="form-select filter-select">
                        <option value="">All</option>
                        <option value="1" <?php echo $severityFilter === '1' ? 'selected' : ''; ?>>Mild</option>
                        <option value="2" <?php echo $severityFilter === '2' ? 'selected' : ''; ?>>Severe</option>
                    </select>
                </div>
                <div class="col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Farmer</label>
                    <select name="user_id" class="form-select filter-select">
                        <option value="0">All</option>
                        <?php foreach ($users as $urow): ?>
                            <option value="<?php echo (int)$urow['id']; ?>" <?php echo $userFilter === (int)$urow['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($urow['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 d-flex gap-2">
                    <button class="btn btn-primary w-100" type="submit"><i class="fas fa-filter me-1"></i>Apply</button>
                    <a href="scans.php" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </form>
        </div>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-custom table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Farmer</th>
                            <th>Symptom</th>
                            <th>Diagnosis</th>
                            <th>Severity</th>
                            <th>ROI</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($scans)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">
                                    <i class="fas fa-database fa-2x opacity-25 d-block mb-2"></i>
                                    No scan records found for this filter.
                                </td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($scans as $scan): ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?php echo date('M d, Y', strtotime($scan['date'])); ?></div>
                                <small class="text-muted"><?php echo date('h:i A', strtotime($scan['date'])); ?></small>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo htmlspecialchars($scan['username']); ?></div>
                                <small class="text-muted"><?php echo htmlspecialchars($scan['full_name'] ?: 'Farmer'); ?></small>
                            </td>
                            <td class="symptom-cell" title="<?php echo htmlspecialchars($scan['symptom'] ?? ''); ?>">
                                <?php echo htmlspecialchars($scan['symptom'] ?: 'N/A'); ?>
                            </td>
                            <td class="text-danger fw-bold"><?php echo htmlspecialchars($scan['diagnosis'] ?: 'N/A'); ?></td>
                            <td>
                                <?php if ((int)($scan['severity'] ?? 1) === 2): ?>
                                    <span class="badge bg-danger">Severe</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Mild</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold text-primary">₱<?php echo number_format((float)($scan['roi'] ?? 0), 2); ?></td>
                            <td>
                                <?php $status = $scan['status'] ?: 'Pending'; ?>
                                <?php if ($status === 'Resolved'): ?>
                                    <span class="badge-status bg-success bg-opacity-10 text-success">Resolved</span>
                                <?php elseif ($status === 'Active'): ?>
                                    <span class="badge-status bg-warning bg-opacity-10 text-warning">Active</span>
                                <?php else: ?>
                                    <span class="badge-status bg-secondary bg-opacity-10 text-secondary">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <form method="POST" class="d-flex align-items-center gap-1">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="scan_id" value="<?php echo (int)$scan['id']; ?>">
                                        <select name="status" class="form-select form-select-sm" style="min-width: 105px;">
                                            <option value="Pending" <?php echo $status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="Active" <?php echo $status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                            <option value="Resolved" <?php echo $status === 'Resolved' ? 'selected' : ''; ?>>Resolved</option>
                                        </select>
                                        <button class="btn btn-sm btn-outline-primary" type="submit" title="Save status">
                                            <i class="fas fa-save"></i>
                                        </button>
                                    </form>

                                    <form method="POST" onsubmit="return confirm('Delete this scan record permanently?');">
                                        <input type="hidden" name="action" value="delete_scan">
                                        <input type="hidden" name="scan_id" value="<?php echo (int)$scan['id']; ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit" title="Delete record">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</body>
</html>