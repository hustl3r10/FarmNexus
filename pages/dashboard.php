<?php
// pages/dashboard.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. AUTH & CONNECTION
if (!isset($_SESSION['user_id'])) { die("Access Denied"); }
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['username'] ?? 'Farmer';

$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("DB Connection Error."); }

// Fetch user location
$user_location = '';
$stmt = $pdo->prepare("SELECT location FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user_data = $stmt->fetch(PDO::FETCH_ASSOC);
if ($user_data) {
    $user_location = $user_data['location'];
}

// --- FIX: LOAD COMPOSER AUTOLOADER HERE ---
require_once __DIR__ . '/../vendor/autoload.php'; 
// ------------------------------------------

require_once __DIR__ . '/../includes/ai_prediction.php'; 
use Phpml\ModelManager;

// --- DEFINING MARKET DATA (Fix for Undefined Variable) ---
if (!isset($market_data)) {
    $market_data = [
        'crop_value' => 150.00,      
        'fungicide_cost' => 45.00,   
        'labor_cost' => 500.00       
    ];
}
// Define OpenAI API Key
if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', getenv('OPENAI_API_KEY') ?: 'sk-your-key-here');
}

// Process real-time AJAX diagnosis
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === 'diagnose') {
    header('Content-Type: application/json');
    
    $symptomsInput = $_POST['symptom'] ?? [];
    $affectedSize = (int)($_POST['affected_size'] ?? 0);
    $totalLandSize = (int)($_POST['total_land_size'] ?? 1000);
    $severity = (int)($_POST['severity'] ?? 1);
    
    if (!$symptomsInput || !$affectedSize || !$totalLandSize) {
        echo json_encode(['error' => 'Please fill all required fields']);
        exit;
    }
    
    if (!is_array($symptomsInput)) {
        $symptomsInput = [$symptomsInput];
    }
    
    $symptomsString = implode(', ', array_map('htmlspecialchars', $symptomsInput));
    
    $ai_data = getAIDiagnosis($symptomsString, $affectedSize, $totalLandSize, $severity);
    
    if (!$ai_data) {
        echo json_encode(['error' => 'AI service temporarily unavailable. Check API key.']);
        exit;
    }
    
    $loss_rate = ($severity == 2) ? 0.60 : 0.20;
    $potential_loss = ($affectedSize * 150.00) * $loss_rate;
    $treatment_cost = ((float)($ai_data['chemical_amount'] ?? 1) * 45.00) + 500.00;
    $roi = $potential_loss - $treatment_cost;
    
    $recovery_days = (int)($ai_data['recovery_time'] ?? 7);
    $target_date = date('M d', strtotime("+{$recovery_days} days"));
    
    echo json_encode([
        'success' => true,
        'timestamp' => date('h:i A'),
        'disease' => htmlspecialchars($ai_data['disease'] ?? 'Unknown'),
        'confidence' => $ai_data['confidence'] ?? '85%',
        'treatment_name' => htmlspecialchars($ai_data['treatment'] ?? 'N/A'),
        'water' => (float)($ai_data['water_needed'] ?? 10),
        'fungicide' => (float)($ai_data['chemical_amount'] ?? 1),
        'loss' => number_format($potential_loss, 2),
        'cost' => number_format($treatment_cost, 2),
        'roi' => number_format($roi, 2),
        'recovery_days' => $recovery_days,
        'frequency' => $ai_data['application_frequency'] ?? 'Every 3 days',
        'target_date' => $target_date,
        'prevention' => htmlspecialchars($ai_data['prevention_tips'] ?? 'Regular monitoring recommended')
    ]);
    exit;
}

// ---------------------------------------------------------
// 2. DIAGNOSTIC ENGINE (RUNS FIRST FOR INSTANT FEEDBACK)
// ---------------------------------------------------------
$result = null;
$scroll_to_result = false; // UX Trigger

// Real-time AI Diagnosis Function
function getAIDiagnosis($symptoms, $affectedSize, $totalLandSize, $severity) {
    $prompt = "Agricultural Disease Diagnosis:\nSymptoms: {$symptoms}\nAffected: {$affectedSize}sqm of {$totalLandSize}sqm\n\nProvide only JSON:\n{\"disease\": \"name\",\"confidence\": \"percent\",\"treatment\": \"treatment\",\"water_needed\": \"liters\",\"chemical_amount\": \"amount\",\"recovery_time\": \"days\",\"application_frequency\": \"freq\",\"prevention_tips\": \"tips\"}";

    $url = 'https://api.openai.com/v1/chat/completions';
    $data = [
        'model' => 'gpt-3.5-turbo',
        'messages' => [
            ['role' => 'system', 'content' => 'You are an agricultural expert. Respond with JSON only.'],
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.3,
        'max_tokens' => 350
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . OPENAI_API_KEY
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code == 200 && $response) {
        $result = json_decode($response, true);
        if (isset($result['choices'][0]['message']['content'])) {
            $content = $result['choices'][0]['message']['content'];
            $content = preg_replace('/^```json?\n?|\n?```$/m', '', $content);
            $json = json_decode(trim($content), true);
            return $json ?: null;
        }
    }
    
    return null;
}

// OpenAI API Function
function callOpenAI($prompt) {
    $url = 'https://api.openai.com/v1/chat/completions';
    $data = [
        'model' => 'gpt-3.5-turbo',
        'messages' => [
            ['role' => 'system', 'content' => 'You are a helpful agricultural disease diagnosis assistant. Always respond with valid JSON.'],
            ['role' => 'user', 'content' => $prompt]
        ],
        'max_tokens' => 300,
        'temperature' => 0.3
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . OPENAI_API_KEY
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code == 200) {
        $result = json_decode($response, true);
        return $result['choices'][0]['message']['content'] ?? '';
    }

    return '';
}

// ---------------------------------------------------------
// 3. INTELLIGENCE GATHERING (WEATHER & HEALTH)
// ---------------------------------------------------------

// Weather AI
$forecaster = new DiseaseForecaster($user_location);
$weather = $forecaster->getWeatherData();
$prediction = $forecaster->predictRisk($weather, $user_location);

// Farm Health Calculation
$stmt = $pdo->prepare("SELECT * FROM history WHERE user_id = ? ORDER BY date DESC LIMIT 50");
$stmt->execute([$user_id]);
$history_log = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_damage_pct = 0;
$active_issues_count = 0;

foreach ($history_log as $log) {
    $status = isset($log['status']) ? $log['status'] : 'Pending';
    
    // Only Active issues hurt the score
    if ($status !== 'Resolved') {
        $active_issues_count++;
        
        // Factor 1: Percentage of Land Affected
        if (isset($log['affected_sqm']) && isset($log['total_sqm']) && $log['total_sqm'] > 0) {
            $damage_ratio = ($log['affected_sqm'] / $log['total_sqm']) * 100;
        } else {
            $damage_ratio = 5; // Default fallback
        }
        
        // Factor 2: Severity Multiplier (Severe = 2x damage)
        $sev_multiplier = (isset($log['severity']) && $log['severity'] == 2) ? 2.0 : 1.0;
        
        $total_damage_pct += ($damage_ratio * $sev_multiplier);
    }
}

// Cap Health Score: 100 - Total Damage %
$health_score = max(0, round(100 - $total_damage_pct));

// Identify Top Threat
$active_diagnoses = [];
foreach ($history_log as $log) {
    if ((isset($log['status']) ? $log['status'] : 'Pending') !== 'Resolved') { $active_diagnoses[] = $log['diagnosis']; }
}
$counts = array_count_values($active_diagnoses);
arsort($counts);
$top_threat = !empty($counts) ? key($counts) : 'None';

// Set UI Colors & Messages
if ($health_score >= 90) {
    $insight_msg = "Farm condition is <strong>Optimal</strong>. Minimal active threats.";
    $insight_color = "success";
    $health_label = "Optimal";
} elseif ($health_score >= 70) {
    $insight_msg = "Farm is <strong>Stable</strong>. Routine maintenance recommended.";
    $insight_color = "success"; 
    $health_label = "Good";
} elseif ($health_score >= 40) {
    $insight_msg = "<strong>Alert:</strong> Significant area affected by $top_threat.";
    $insight_color = "warning";
    $health_label = "At Risk";
} else {
    $insight_msg = "<strong>CRITICAL:</strong> Widespread infection. Immediate intervention required.";
    $insight_color = "danger";
    $health_label = "Critical";
}
?>

<style>
    :root {
        --primary-gradient: linear-gradient(135deg, #000050 0%, #2730ae 100%);
        --glass-surface: rgba(255, 255, 255, 0.95);
        --radius-lg: 24px;
        --radius-md: 16px;
        --input-bg: #f3f6f8;
        --accent-glow: 0 8px 30px rgba(46, 204, 113, 0.3);
    }

    /* --- LAYOUT ANIMATIONS --- */
    .animate-fade-in { animation: fadeInUp 0.7s cubic-bezier(0.16, 1, 0.3, 1); }
    @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

    /* --- COMPONENT: MODERN CARD --- */
    .card-modern {
        background: var(--glass-surface);
        border: 1px solid rgba(0,0,0,0.05);
        border-radius: var(--radius-lg);
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.02);
        transition: all 0.3s ease;
    }
    .card-modern:hover { transform: translateY(-4px); box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.01); }

    /* --- COMPONENT: HERO HEADER --- */
    .hero-welcome {
        background: var(--primary-gradient);
        border-radius: var(--radius-lg); color: white; padding: 3rem 2.5rem;
        position: relative; overflow: hidden; margin-bottom: 2.5rem;
        box-shadow: var(--accent-glow);
    }
    .hero-pattern { position: absolute; top: -10%; right: -5%; opacity: 0.1; font-size: 18rem; transform: rotate(-10deg); }

    /* --- COMPONENT: HEALTH GAUGE --- */
    .health-gauge-container { position: relative; width: 100px; height: 100px; }
    .health-gauge {
        width: 100%; height: 100%; border-radius: 50%;
        background: conic-gradient(var(--gauge-color) var(--gauge-value), #e9ecef 0deg);
        display: flex; align-items: center; justify-content: center;
        box-shadow: inset 0 2px 10px rgba(0,0,0,0.05);
        transition: background 1.5s ease-out;
    }
    .health-gauge::before { content: ""; position: absolute; width: 82%; height: 82%; background: white; border-radius: 50%; }
    .health-gauge-text { position: absolute; z-index: 2; font-weight: 800; font-size: 1.5rem; color: #2d3436; }

    /* --- COMPONENT: FORM INPUTS (SOFT UI) --- */
    .form-label { font-size: 0.75rem; letter-spacing: 0.5px; font-weight: 700; color: #636e72; margin-bottom: 0.5rem; }
    .form-control, .form-select {
        background-color: var(--input-bg); border: 2px solid transparent;
        border-radius: 12px; padding: 14px 16px; font-weight: 600; color: #2d3436;
        transition: all 0.2s;
    }
    .form-control:focus, .form-select:focus {
        background-color: white; border-color: #2ecc71;
        box-shadow: 0 0 0 4px rgba(46, 204, 113, 0.1);
    }
    .input-group-text { background: var(--input-bg); border: none; border-radius: 12px 0 0 12px; color: #b2bec3; }

    /* --- COMPONENT: ANALYZE BUTTON (GLOW) --- */
    .btn-action {
        background: linear-gradient(135deg, #0f9b0f 0%, #00d2ff 100%);
        border: none; color: white; padding: 18px 32px;
        border-radius: 50px; font-weight: 800; font-size: 1.1rem;
        letter-spacing: 1px; text-transform: uppercase;
        box-shadow: 0 10px 30px rgba(15, 155, 15, 0.4);
        transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        width: 100%; display: flex; align-items: center; justify-content: center;
        position: relative; overflow: hidden;
    }
    .btn-action:hover { transform: translateY(-4px) scale(1.02); box-shadow: 0 20px 40px rgba(15, 155, 15, 0.6); filter: brightness(1.1); }
    .btn-action:active { transform: translateY(2px); }
    .btn-action::after {
        content: ""; position: absolute; top: 0; left: -100%; width: 100%; height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent); transition: 0.6s;
    }
    .btn-action:hover::after { left: 100%; }

    /* --- COMPONENT: TICKER --- */
    .ticker-item { transition: background 0.2s; cursor: default; }
    .ticker-item:hover { background-color: #f8f9fa; }
    
    /* UTILS */
    .animate-pulse { animation: pulse 2s infinite; }
    @keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.5; } 100% { opacity: 1; } }
</style>

<div class="container-fluid px-0 animate-fade-in">

    <div class="hero-welcome">
        <i class="fas fa-seedling hero-pattern"></i>
        <div class="position-relative" style="z-index: 2;">
            <div class="d-flex align-items-center mb-3">
                <div class="bg-white bg-opacity-25 rounded-pill px-3 py-1 d-inline-flex align-items-center me-3 backdrop-blur">
                    <span class="badge bg-white text-success rounded-circle p-1 me-2 animate-pulse"><i class="fas fa-circle" style="font-size:0.5rem"></i></span>
                    <span class="text-white small fw-bold">System Online</span>
                </div>
                <span class="text-white opacity-75 small"><?php echo date('l, F j, Y'); ?></span>
            </div>
            <h1 class="display-5 fw-bold mb-2">Hello, <?php echo htmlspecialchars($user_name); ?><?php if ($user_location) echo ' from ' . htmlspecialchars($user_location); ?>.</h1>
            <p class="fs-5 opacity-90 mb-0" style="max-width: 600px;">Your farm intelligence hub is active. Review your health metrics below or run a new diagnosis.</p>
        </div>
    </div>

    <div class="row g-4 mb-5">
        
        <div class="col-lg-6">
            <div class="card-modern h-100 p-0 overflow-hidden position-relative border-start border-4 border-<?php echo $prediction['status'] == 'danger' ? 'danger' : 'success'; ?>">
                <?php if ($prediction['status'] == 'danger'): ?>
                    <div class="position-absolute top-0 end-0 p-4 opacity-10 animate-pulse"><i class="fas fa-radar fa-5x text-danger"></i></div>
                <?php endif; ?>

                <div class="p-4 h-100">
                    <div class="d-flex align-items-center mb-3">
                        <div class="me-4 text-center ps-2">
                            <h2 class="display-4 fw-bold text-dark m-0"><?php echo round($weather['temp']); ?>°</h2>
                            <span class="badge bg-light text-dark border mt-2">HUM: <?php echo $weather['humidity']; ?>%</span>
                        </div>
                        <div class="ps-4 border-start flex-grow-1">
                            <div class="d-flex align-items-center mb-2">
                                <i class="fas fa-<?php echo $prediction['status'] == 'danger' ? 'exclamation-triangle text-danger' : 'check-circle text-success'; ?> fa-lg me-2"></i>
                                <h5 class="fw-bold m-0 text-dark">AI Forecast</h5>
                            </div>
                            <p class="text-muted mb-2 lh-sm">
                                <?php if ($prediction['status'] == 'danger'): ?>
                                    <span class="text-danger fw-bold">Risk Detected:</span> <?php echo $prediction['data']['disease']; ?> based on local conditions.
                                <?php else: ?>
                                    Environmental conditions are currently <span class="text-success fw-bold">Optimal</span>. No immediate disease vectors.
                                <?php endif; ?>
                            </p>
                            <div class="row g-2">
                                <div class="col-6">
                                    <small class="text-muted d-block">Pressure</small>
                                    <span class="fw-bold"><?php echo $weather['pressure'] ? $weather['pressure'] . ' hPa' : 'N/A'; ?></span>
                                </div>
                                <div class="col-6">
                                    <small class="text-muted d-block">Wind Speed</small>
                                    <span class="fw-bold"><?php echo $weather['wind_speed'] ? round($weather['wind_speed'], 1) . ' m/s' : 'N/A'; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-modern h-100 p-4 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                    <div class="weather-details me-4">
                        <h4 class="fw-bold text-dark m-0"><?php echo round($weather['temp']); ?>°C</h4>
                        <small class="text-muted">Humidity: <?php echo $weather['humidity']; ?>%</small><br>
                        <small class="text-muted">Condition: <?php echo ucfirst($weather['desc']); ?></small>
                    </div>
                    <div>
                        <div class="text-uppercase text-muted fw-bold small mb-1">Current Weather</div>
                        <h5 class="fw-bold text-dark m-0"><?php echo $user_location ?: 'Your Location'; ?></h5>
                        <small class="text-primary fw-bold">
                            <i class="fas fa-map-marker-alt me-1"></i> Location-based
                        </small>
                    </div>
                </div>
                <div class="ps-4 border-start w-50">
                    <small class="text-uppercase text-primary fw-bold mb-2 d-block"><i class="fas fa-cloud-sun me-1"></i> Weather API</small>
                    <p class="text-muted small mb-0 lh-sm">Real-time weather data from OpenWeatherMap API, tailored to your registered location.</p>
                </div>
            </div>
        </div>
    </div>

    <?php if ($result): ?>
    <div id="results-panel" class="mb-5 animate-fade-in">
        <div class="d-flex align-items-center mb-4">
            <div class="bg-dark text-white rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width:40px;height:40px">
                <i class="fas fa-clipboard-check"></i>
            </div>
            <div>
                <h4 class="fw-bold m-0">Diagnostic Report</h4>
                <small class="text-muted">Generated <?php echo date('h:i A'); ?></small>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card-modern h-100 p-4 position-relative overflow-hidden border-top border-4 border-success">
                    <div class="position-absolute top-0 end-0 p-3 opacity-10"><i class="fas fa-leaf fa-5x text-success"></i></div>
                    <small class="text-uppercase text-muted fw-bold">Organic Alternatives</small>
                    <h4 class="fw-bold text-success mt-2 mb-3">Sustainable Solutions</h4>
                    
                    <div class="bg-light rounded-3 p-3 mb-3">
                        <small class="text-muted d-block mb-2 fw-bold" style="font-size:0.7rem">ECO-FRIENDLY TREATMENTS</small>
                        <ul class="list-unstyled small mb-0">
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Neem oil application</li>
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Beneficial microorganisms</li>
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i> Compost tea drench</li>
                            <li class="mb-0"><i class="fas fa-check text-success me-2"></i> <?php echo htmlspecialchars($result['treatment_name']); ?> (AI recommended)</li>
                        </ul>
                    </div>

                    <small class="text-muted">AI-powered sustainable treatment reduces chemical dependency by 60-80%</small>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card-modern h-100 p-4 position-relative overflow-hidden border-top border-4 border-info">
                    <div class="position-absolute top-0 end-0 p-3 opacity-10"><i class="fas fa-shield-alt fa-5x text-info"></i></div>
                    <small class="text-uppercase text-muted fw-bold">Preventive Measures</small>
                    
                    <div class="bg-info bg-opacity-10 border border-info border-opacity-25 rounded-3 p-3 mt-3 mb-3">
                        <small class="text-info fw-bold d-block mb-1" style="font-size:0.7rem">AI-RECOMMENDED PREVENTION</small>
                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($result['prevention']); ?></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <div class="border rounded-3 p-2 text-center">
                                <small class="text-muted fw-bold" style="font-size:0.65rem">ROTATION</small>
                                <div class="fw-bold text-dark">2-3 Years</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="border rounded-3 p-2 text-center">
                                <small class="text-muted fw-bold" style="font-size:0.65rem">SOIL TEST</small>
                                <div class="fw-bold text-dark">Annual</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                        <div>
                            <small class="text-muted d-block fw-bold" style="font-size:0.65rem">AIR FLOW</small>
                            <span class="text-dark fw-bold small">Improve Spacing</span>
                        </div>
                        <div class="text-end">
                            <small class="text-muted d-block fw-bold" style="font-size:0.65rem">BIODIVERSITY</small>
                            <span class="text-success fw-bold small">Companion Planting</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card-modern h-100 p-4 position-relative overflow-hidden border-top border-4 border-primary">
                    <div class="position-absolute top-0 end-0 p-3 opacity-10"><i class="fas fa-seedling fa-5x text-primary"></i></div>
                    <small class="text-uppercase text-muted fw-bold">Sustainability Focus</small>
                    
                    <div class="text-center py-4">
                        <small class="text-primary fw-bold text-uppercase ls-1">Environmental Impact</small>
                        <h3 class="fw-bold text-primary m-0">Reduced by 45%</h3>
                        <small class="text-muted">With AI-guided sustainable practices</small>
                    </div>

                    <div class="border-top pt-3">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Water Conservation</span>
                            <span class="fw-bold text-dark small">Drip Irrigation</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Soil Health</span>
                            <span class="fw-bold text-dark small">Organic Amendments</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted small">Biodiversity</span>
                            <span class="fw-bold text-dark small">Polyculture</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php if($scroll_to_result): ?>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            document.getElementById('results-panel').scrollIntoView({ behavior: 'smooth' });
        });
    </script>
    <?php endif; ?>
    
    <?php endif; ?>

    <div class="row g-4">
        
        <div class="col-lg-8">
            <div class="card-modern h-100">
                <div class="p-4 border-bottom bg-light bg-opacity-50">
                    <div class="d-flex align-items-center">
                        <div class="bg-primary text-white rounded-circle p-2 me-3"><i class="fas fa-wand-magic-sparkles"></i></div>
                        <div>
                            <h5 class="fw-bold text-dark m-0">New Diagnosis</h5>
                            <small class="text-muted">Configure your observation parameters below.</small>
                        </div>
                    </div>
                </div>
                
                <div class="card-body p-4">
                    <form method="POST" id="diagnosisForm">
                        
                        <div class="mb-4">
                            <label class="form-label text-uppercase">Visual Observations</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-eye"></i></span>
                                <select name="symptom[]" id="symptom-select" class="form-select border-start-0 ps-3" multiple="multiple" required>
                                    <option value="" disabled>Select symptoms...</option>
                                    <optgroup label="Common Issues">
                                        <option value="yellow leaves">Yellow Leaves (General)</option>
                                        <option value="wilting">Wilting (Drooping)</option>
                                        <option value="stunted growth">Stunted Growth</option>
                                        <option value="dry leaf tips">Dry/Burnt Leaf Tips</option>
                                    </optgroup>
                                    <optgroup label="Spots & Marks">
                                        <option value="black spots">Black Spots</option>
                                        <option value="brown spots">Brown Spots</option>
                                        <option value="rust spots">Rust Colored Spots</option>
                                        <option value="white powder">White Powder (Mildew)</option>
                                        <option value="concentric rings">Target Spots (Blight)</option>
                                        <option value="water soaked spots">Water-Soaked Spots</option>
                                    </optgroup>
                                    <optgroup label="Pests & Damage">
                                        <option value="holes in leaves">Holes in Leaves</option>
                                        <option value="webbing on leaves">Webbing (Mites)</option>
                                        <option value="sticky honey dew">Sticky Residue</option>
                                        <option value="white cottony mass">White Cottony Mass</option>
                                        <option value="leaf miner tracks">Winding Tracks</option>
                                    </optgroup>
                                    <optgroup label="Roots & Fruit">
                                        <option value="rotting roots">Rotting Roots</option>
                                        <option value="galls on roots">Root Galls/Knots</option>
                                        <option value="deformed fruit">Deformed Fruit</option>
                                        <option value="blossom end rot">Rotten Fruit Bottom</option>
                                    </optgroup>
                                </select>
                            </div>
                        </div>

                        <div class="row g-4 mb-4">
                            <div class="col-md-6">
                                <label class="form-label text-uppercase">Total Farm Size</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-expand"></i></span>
                                    <input type="number" name="total_land_size" class="form-control border-start-0" placeholder="e.g. 1000" required>
                                    <span class="input-group-text">sqm</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-uppercase">Affected Area</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-ruler-combined text-danger"></i></span>
                                    <input type="number" name="affected_size" class="form-control border-start-0" placeholder="e.g. 50" required>
                                    <span class="input-group-text">sqm</span>
                                </div>
                            </div>
                        </div>

                        <div class="mb-5">
                            <label class="form-label text-uppercase">Observed Severity</label>
                            <div class="d-flex gap-3">
                                <input type="radio" class="btn-check" name="severity" id="sev1" value="1" checked>
                                <label class="btn btn-outline-success w-50 py-3 fw-bold rounded-4 border-2" for="sev1">
                                    <i class="fas fa-shield-alt me-2"></i> Mild / Early
                                </label>
                                <input type="radio" class="btn-check" name="severity" id="sev2" value="2">
                                <label class="btn btn-outline-danger w-50 py-3 fw-bold rounded-4 border-2" for="sev2">
                                    <i class="fas fa-radiation me-2"></i> Severe / Late
                                </label>
                            </div>
                        </div>

                        <button type="submit" class="btn-action">
                            <i class="fas fa-microchip me-2 fa-lg"></i> Run AI Analysis
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card-modern h-100">
                <div class="p-4 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark m-0"><i class="fas fa-seedling text-success me-2"></i>Crop Monitoring</h5>
                    <div class="spinner-grow text-success spinner-grow-sm" role="status"></div>
                </div>
                <div class="card-body p-0">
                    <div class="ticker-item p-4 border-bottom d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="bg-info bg-opacity-10 text-info rounded p-3 me-3"><i class="fas fa-tint fa-lg"></i></div>
                            <div>
                                <small class="text-muted fw-bold" style="font-size:0.7rem">SOIL MOISTURE</small>
                                <div class="fw-bold text-dark">Current Level</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <h5 class="fw-bold text-dark m-0"><?php echo rand(45, 75); ?>%</h5>
                            <small class="text-success fw-bold"><i class="fas fa-circle"></i> Optimal</small>
                        </div>
                    </div>

                    <div class="ticker-item p-4 border-bottom d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="bg-warning bg-opacity-10 text-warning rounded p-3 me-3"><i class="fas fa-thermometer-half fa-lg"></i></div>
                            <div>
                                <small class="text-muted fw-bold" style="font-size:0.7rem">SOIL TEMP</small>
                                <div class="fw-bold text-dark">Root Zone</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <h5 class="fw-bold text-dark m-0"><?php echo rand(22, 28); ?>°C</h5>
                            <small class="text-muted fw-bold">Ideal Range</small>
                        </div>
                    </div>

                    <div class="ticker-item p-4 d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="bg-success bg-opacity-10 text-success rounded p-3 me-3"><i class="fas fa-leaf fa-lg"></i></div>
                            <div>
                                <small class="text-muted fw-bold" style="font-size:0.7rem">NDVI INDEX</small>
                                <div class="fw-bold text-dark">Vegetation Health</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <h5 class="fw-bold text-dark m-0">0.<?php echo rand(65, 85); ?></h5>
                            <small class="text-success fw-bold"><i class="fas fa-arrow-up"></i> Healthy</small>
                        </div>
                    </div>

                    <div class="p-3 bg-light text-center border-top">
                        <small class="text-muted fst-italic" style="font-size: 0.7rem;">
                            <i class="fas fa-satellite-dish me-1"></i> Last updated: <?php echo date("h:i A"); ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Real-time Diagnosis Results -->
    <div id="results-panel" class="row g-4 mt-4" style="display: none;">
        <div class="col-12">
            <div class="card-modern">
                <div class="p-4 border-bottom bg-light bg-opacity-50">
                    <div class="d-flex align-items-center">
                        <div class="bg-success text-white rounded-circle p-2 me-3"><i class="fas fa-check-circle"></i></div>
                        <div>
                            <h5 class="fw-bold text-dark m-0">AI Diagnosis Report</h5>
                            <small class="text-muted">Real-time analysis powered by artificial intelligence</small>
                        </div>
                    </div>
                </div>
                
                <div class="card-body p-4">
                    <div id="results-content">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="text-muted mt-2">Analyzing your farm data...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const diagnosisForm = document.getElementById('diagnosisForm');
    const resultsPanel = document.getElementById('results-panel');
    const resultsContent = document.getElementById('results-content');
    
    diagnosisForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Collect form data
        const symptomSelect = document.getElementById('symptom-select');
        const symptoms = Array.from(symptomSelect.selectedOptions).map(opt => opt.value).join(', ');
        const totalLandSize = document.querySelector('input[name="total_land_size"]').value;
        const affectedSize = document.querySelector('input[name="affected_size"]').value;
        const severity = document.querySelector('input[name="severity"]:checked').value;
        
        // Validate inputs
        if (!symptoms || !totalLandSize || !affectedSize || !severity) {
            alert('Please fill in all fields before running analysis.');
            return;
        }
        
        // Show loading state
        resultsPanel.style.display = 'block';
        resultsContent.innerHTML = '<div class="text-center"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div><p class="text-muted mt-2">Analyzing your farm data... This may take a moment.</p></div>';
        
        // Send AJAX request
        fetch('<?php echo rtrim(dirname($_SERVER["SCRIPT_NAME"]), "/"); ?>/includes/diagnosis_ajax.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            credentials: 'include',
            body: new URLSearchParams({
                ajax: 'diagnose',
                symptom: symptoms,
                affected_size: affectedSize,
                total_land_size: totalLandSize,
                severity: severity
            })
        })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                // Build HTML for results
                let resultsHTML = `
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="bg-danger bg-opacity-10 p-4 rounded-4" style="border-left: 4px solid #dc3545;">
                                <small class="text-muted fw-bold text-uppercase d-block mb-2">Disease Identified</small>
                                <h4 class="fw-bold text-danger m-0">${data.disease || 'Loading...'}</h4>
                                <div class="mt-2">
                                    <small class="text-muted">Confidence: <strong>${data.confidence || '85'}%</strong></small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-info bg-opacity-10 p-4 rounded-4" style="border-left: 4px solid #0dcaf0;">
                                <small class="text-muted fw-bold text-uppercase d-block mb-2">Recovery Timeline</small>
                                <h4 class="fw-bold text-info m-0">${data.recovery_time || '21 days'}</h4>
                                <div class="mt-2">
                                    <small class="text-muted">With proper treatment</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="border-top pt-4 mt-4">
                        <h6 class="fw-bold text-dark mb-3"><i class="fas fa-prescription-bottle me-2 text-warning"></i>Treatment Recommendation</h6>
                        <div class="alert alert-warning border-0" role="alert">
                            <p class="mb-0">${data.treatment || 'No treatment data available'}</p>
                        </div>
                    </div>
                    
                    <div class="row g-4 mt-4">
                        <div class="col-md-6">
                            <h6 class="fw-bold text-dark mb-3"><i class="fas fa-droplet me-2 text-primary"></i>Water Application</h6>
                            <div class="bg-primary bg-opacity-10 p-3 rounded-3">
                                <h5 class="m-0 text-primary fw-bold">${data.water_amount || '0'} L</h5>
                                <small class="text-muted">Frequency: ${data.apply_frequency || 'N/A'}</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h6 class="fw-bold text-dark mb-3"><i class="fas fa-flask me-2 text-success"></i>Chemical/Fertilizer</h6>
                            <div class="bg-success bg-opacity-10 p-3 rounded-3">
                                <h5 class="m-0 text-success fw-bold">${data.chemical_amount || '0'} unit</h5>
                                <small class="text-muted">For ${affectedSize} sqm area</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="border-top pt-4 mt-4">
                        <h6 class="fw-bold text-dark mb-3"><i class="fas fa-leaf me-2 text-success"></i>Prevention Tips</h6>
                        <ul class="list-unstyled">
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i><span>${data.prevention_tips || 'Maintain proper crop rotation'}</span></li>
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i><span>Monitor weather conditions regularly</span></li>
                            <li class="mb-2"><i class="fas fa-check text-success me-2"></i><span>Practice integrated pest management</span></li>
                        </ul>
                    </div>
                    
                    <div class="row g-4 mt-4">
                        <div class="col-md-6">
                            <div class="bg-danger bg-opacity-10 p-4 rounded-4">
                                <small class="text-muted fw-bold text-uppercase d-block mb-2">Potential Loss (No Treatment)</small>
                                <h4 class="fw-bold text-danger m-0">₱${data.potential_loss || '0'}</h4>
                                <small class="text-muted">If issue spreads untreated</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-success bg-opacity-10 p-4 rounded-4">
                                <small class="text-muted fw-bold text-uppercase d-block mb-2">Treatment Cost</small>
                                <h4 class="fw-bold text-success m-0">₱${data.treatment_cost || '0'}</h4>
                                <small class="text-muted">Investment required</small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4 p-4 bg-info bg-opacity-10 rounded-4">
                        <h6 class="fw-bold text-dark mb-2"><i class="fas fa-chart-line me-2 text-info"></i>Return on Investment (ROI)</h6>
                        <h4 class="fw-bold text-info m-0">₱${data.roi || '0'}</h4>
                        <small class="text-muted">Expected savings from treatment</small>
                    </div>
                `;
                
                resultsContent.innerHTML = resultsHTML;
            } else {
                resultsContent.innerHTML = '<div class="alert alert-danger" role="alert"><i class="fas fa-exclamation-circle me-2"></i>Error: ' + (data.error || 'Unknown error occurred') + '</div>';
            }
        })
        .catch(error => {
            console.error('AJAX Error Details:', error);
            let errorMsg = 'Network error: Unable to reach server. Please check your connection and try again.';
            if (error.message.includes('HTTP error')) {
                errorMsg = 'Server error: ' + error.message + '. Please try again.';
            }
            resultsContent.innerHTML = '<div class="alert alert-danger" role="alert"><i class="fas fa-exclamation-circle me-2"></i>' + errorMsg + '</div>';
        });
    });
});
</script>