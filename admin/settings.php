<?php
// admin/settings.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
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
    die("DB Error: Could not connect.");
}

$page_name = 'settings';
$msg = '';
$msgType = 'success';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$configSchema = [
    'max_daily_scans' => [
        'label' => 'Max Daily Scans Per Farmer',
        'type' => 'int',
        'default' => '50',
        'min' => 1,
        'max' => 10000,
        'section' => 'operations',
        'help' => 'Soft limit for daily scan submissions per account.'
    ],
    'backup_retention_days' => [
        'label' => 'Backup Retention (Days)',
        'type' => 'int',
        'default' => '30',
        'min' => 1,
        'max' => 365,
        'section' => 'operations',
        'help' => 'How long backup archives should be kept.'
    ],
    'app_timezone' => [
        'label' => 'System Timezone',
        'type' => 'select',
        'default' => 'Asia/Manila',
        'section' => 'operations',
        'options' => ['Asia/Manila', 'UTC', 'Asia/Singapore', 'Australia/Sydney'],
        'help' => 'Affects timestamps in admin views and generated reports.'
    ],
    'auto_backup_enabled' => [
        'label' => 'Enable Automatic Backups',
        'type' => 'bool',
        'default' => '1',
        'section' => 'security',
        'help' => 'Runs scheduled backups at configured intervals.'
    ],
    'notify_high_risk' => [
        'label' => 'Notify On High-Risk Detections',
        'type' => 'bool',
        'default' => '1',
        'section' => 'security',
        'help' => 'Sends alerts when severe disease detections are recorded.'
    ],
    'maintenance_mode' => [
        'label' => 'Maintenance Mode',
        'type' => 'bool',
        'default' => '0',
        'section' => 'security',
        'help' => 'Temporarily limits platform access for maintenance windows.'
    ],
];

$sections = [
    'operations' => ['title' => 'Operational Policy', 'icon' => 'fa-gears'],
    'security' => ['title' => 'Security Controls', 'icon' => 'fa-shield-halved'],
];

function normalizeValue($raw, $meta) {
    $type = $meta['type'];
    if ($type === 'number') {
        if (!is_numeric($raw)) {
            return $meta['default'];
        }
        $num = (float)$raw;
        $num = max($meta['min'], min($meta['max'], $num));
        return number_format($num, 2, '.', '');
    }
    if ($type === 'int') {
        if (!is_numeric($raw)) {
            return $meta['default'];
        }
        $num = (int)$raw;
        $num = max($meta['min'], min($meta['max'], $num));
        return (string)$num;
    }
    if ($type === 'bool') {
        return (!empty($raw) && ($raw === '1' || $raw === 1 || $raw === 'on')) ? '1' : '0';
    }
    if ($type === 'select') {
        $val = trim((string)$raw);
        if (in_array($val, $meta['options'], true)) {
            return $val;
        }
        return $meta['default'];
    }
    return trim((string)$raw);
}

function fetchSettings(PDO $pdo) {
    $map = [];
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $map[$row['setting_key']] = $row['setting_value'];
    }
    return $map;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $msg = 'Invalid request token. Please refresh and try again.';
        $msgType = 'danger';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            $pdo->beginTransaction();
            $sql = "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
            $stmt = $pdo->prepare($sql);

            if ($action === 'save_config') {
                foreach ($configSchema as $key => $meta) {
                    $incoming = $meta['type'] === 'bool' ? ($_POST[$key] ?? '0') : ($_POST[$key] ?? '');
                    $clean = normalizeValue($incoming, $meta);
                    $stmt->execute([$key, $clean]);
                }
                $msg = 'New system configuration has been deployed successfully.';
            } elseif ($action === 'reset_defaults') {
                foreach ($configSchema as $key => $meta) {
                    $stmt->execute([$key, $meta['default']]);
                }
                $msg = 'Configuration reset to recommended defaults.';
            } else {
                throw new RuntimeException('Unsupported action');
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = 'Unable to apply configuration changes right now.';
            $msgType = 'danger';
        }
    }
}

$stored = fetchSettings($pdo);
$current = [];
foreach ($configSchema as $key => $meta) {
    $current[$key] = array_key_exists($key, $stored) ? $stored[$key] : $meta['default'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>System Settings</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --admin-bg: #f4f7fe;
            --sidebar-width: 260px;
            --sidebar-bg: #111c44;
            --primary: #1a7f64;
            --accent: #ffb703;
            --ink: #223042;
        }
        body { background: linear-gradient(145deg, #edf4ff 0%, #f7fbff 45%, #eef8f5 100%); font-family: 'Plus Jakarta Sans', sans-serif; }
        .sidebar {
            width: var(--sidebar-width); height: 100vh; position: fixed; top: 0; left: 0;
            background: var(--sidebar-bg); color: white; padding: 24px;
            border-right: 1px solid rgba(255,255,255,0.08);
        }
        .brand { font-size: 1.5rem; font-weight: 800; margin-bottom: 20px; display: flex; align-items: center; letter-spacing: 1px; }
        .nav-link {
            color: #a3aed0; padding: 14px 10px; margin-bottom: 5px; border-radius: 10px;
            font-weight: 500; display: flex; align-items: center; gap: 12px; text-decoration: none; transition: 0.2s;
        }
        .nav-link:hover, .nav-link.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { border-right: 4px solid var(--accent); border-radius: 10px 0 0 10px; }
        .main-content { margin-left: var(--sidebar-width); padding: 32px; }
        .hero {
            background: radial-gradient(circle at top right, rgba(255,183,3,0.2), transparent 45%), #ffffff;
            border-radius: 22px;
            padding: 22px 24px;
            box-shadow: 0 10px 32px rgba(9, 30, 66, 0.08);
            border: 1px solid #e7eef7;
            margin-bottom: 16px;
        }
        .hero-title { color: var(--ink); font-weight: 800; margin: 0; }
        .hero-sub { color: #5b6f86; margin-top: 6px; }
        .grid-card {
            background: #fff;
            border-radius: 18px;
            border: 1px solid #e8edf4;
            box-shadow: 0 8px 24px rgba(18, 38, 63, 0.06);
            padding: 22px;
            height: 100%;
        }
        .section-head { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .section-head i { color: var(--primary); }
        .section-head h5 { font-weight: 800; margin: 0; color: var(--ink); font-size: 1rem; }
        .hint { font-size: 0.78rem; color: #64748b; margin-top: 6px; }
        .form-label { font-weight: 700; font-size: 0.86rem; color: #2f3f52; }
        .form-control, .form-select { border-radius: 12px; border: 1px solid #d6deea; }
        .form-control:focus, .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 0.2rem rgba(26,127,100,.13); }
        .toggle-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 14px; border: 1px solid #e5ecf5; border-radius: 12px; margin-top: 12px; }
        .actions {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e5ecf5;
            padding: 14px;
            box-shadow: 0 6px 18px rgba(18, 38, 63, 0.06);
            position: sticky;
            bottom: 16px;
            z-index: 10;
        }
        .btn-primary { background: var(--primary); border-color: var(--primary); font-weight: 700; }
        .btn-warning { font-weight: 700; }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div class="brand"><i class="fas fa-seedling text-success me-2"></i> FARM<span class="text-white">NEXUS</span></div>
        <small class="fw-bold text-uppercase text-light mb-4 d-block opacity-75" style="font-size:0.7rem;">Admin Panel</small>
        <div class="nav flex-column">
            <a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="users.php" class="nav-link"><i class="fas fa-users"></i>Manage Farmer</a>
            <a href="scans.php" class="nav-link"><i class="fas fa-database"></i> Scan History</a>
            <a href="settings.php" class="nav-link active"><i class="fas fa-sliders-h"></i> System Settings</a>
            <a href="security.php" class="nav-link"><i class="fas fa-lock"></i> Security & Privacy</a>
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
        <div class="hero">
            <h3 class="hero-title">System Configuration Studio</h3>
            <div class="hero-sub">Centralized policy control for operations and security behavior.</div>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-<?php echo $msgType; ?> d-flex align-items-center rounded-3 border-0 shadow-sm mb-3">
                <i class="fas <?php echo $msgType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> me-2"></i>
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="save_config">

            <div class="row g-3">
                <?php foreach ($sections as $sectionKey => $meta): ?>
                    <div class="col-xl-6">
                        <div class="grid-card">
                            <div class="section-head">
                                <i class="fas <?php echo $meta['icon']; ?>"></i>
                                <h5><?php echo htmlspecialchars($meta['title']); ?></h5>
                            </div>

                            <?php foreach ($configSchema as $key => $field): ?>
                                <?php if ($field['section'] !== $sectionKey) { continue; } ?>

                                <?php if ($field['type'] === 'bool'): ?>
                                    <div class="toggle-row">
                                        <div>
                                            <div class="fw-semibold" style="font-size:0.9rem;"><?php echo htmlspecialchars($field['label']); ?></div>
                                            <div class="hint"><?php echo htmlspecialchars($field['help']); ?></div>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="<?php echo htmlspecialchars($key); ?>" value="1" <?php echo $current[$key] === '1' ? 'checked' : ''; ?>>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="mt-3">
                                        <label class="form-label"><?php echo htmlspecialchars($field['label']); ?></label>

                                        <?php if ($field['type'] === 'select'): ?>
                                            <select class="form-select" name="<?php echo htmlspecialchars($key); ?>">
                                                <?php foreach ($field['options'] as $opt): ?>
                                                    <option value="<?php echo htmlspecialchars($opt); ?>" <?php echo $current[$key] === $opt ? 'selected' : ''; ?>><?php echo htmlspecialchars($opt); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input
                                                class="form-control"
                                                type="<?php echo $field['type'] === 'number' || $field['type'] === 'int' ? 'number' : 'text'; ?>"
                                                name="<?php echo htmlspecialchars($key); ?>"
                                                value="<?php echo htmlspecialchars((string)$current[$key]); ?>"
                                                <?php echo isset($field['min']) ? 'min="' . htmlspecialchars((string)$field['min']) . '"' : ''; ?>
                                                <?php echo isset($field['max']) ? 'max="' . htmlspecialchars((string)$field['max']) . '"' : ''; ?>
                                                <?php echo isset($field['step']) ? 'step="' . htmlspecialchars((string)$field['step']) . '"' : ''; ?>
                                                <?php echo isset($field['placeholder']) ? 'placeholder="' . htmlspecialchars($field['placeholder']) . '"' : ''; ?>
                                            >
                                        <?php endif; ?>

                                        <div class="hint"><?php echo htmlspecialchars($field['help']); ?></div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="actions mt-3 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-primary px-4">
                    <i class="fas fa-save me-2"></i>Deploy Configuration
                </button>
        </form>

                <form method="POST" onsubmit="return confirm('Reset all managed settings to defaults?');">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="reset_defaults">
                    <button type="submit" class="btn btn-warning px-4 text-dark">
                        <i class="fas fa-rotate-left me-2"></i>Reset Defaults
                    </button>
                </form>
            </div>
    </div>

</body>
</html>