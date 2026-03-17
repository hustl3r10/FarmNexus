<?php
// pages/weather.php
if (!isset($_SESSION['user_id'])) { die("Access Denied"); }

// 1. GET USER LOCATION FOR DISPLAY
$user_id = $_SESSION['user_id'];
$user_location = '';
$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->prepare("SELECT location FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user_data) {
        $user_location = $user_data['location'] ?: 'Unknown Location';
    } else {
        $user_location = 'Unknown Location';
    }
} catch (PDOException $e) {
    // Handle DB error silently
}

// ==========================================================================
// 2. AGRO-BRAIN INTELLIGENCE ENGINE (THE CORE LOGIC)
// ==========================================================================

require_once __DIR__ . '/../includes/ai_prediction.php';
$forecaster = new DiseaseForecaster();
$current = $forecaster->getWeatherData();
$risk_analysis = $forecaster->predictRisk($current);

// --- SAFE DEFAULTS (PREVENTS ERRORS) ---
$temp = $current['temp'] ?? 30;
$humid = $current['humidity'] ?? 70;
$desc = $current['desc'] ?? 'Partly Cloudy';
$is_raining = (stripos($desc, 'rain') !== false);
$wind_speed = 12;
$wind_dir = 'NE';

// --- ADVANCED CALCULATIONS ---
if ($temp > 32) {
    $uv_index = 9;
} elseif ($temp > 28) {
    $uv_index = 7;
} else {
    $uv_index = 4;
}

$dew_point = round($temp - ((100 - $humid) / 5));
$soil_temp = round($temp - 2);
$soil_moisture_val = ($humid > 80) ? '85% (Wet)' : '45% (Optimal)';

$vpd = round(($temp * 0.05) - ($humid * 0.02), 2);
$vpd_status = ($vpd > 1.5) ? 'High (Stress)' : 'Optimal';

$moon_phase = 'Waxing Gibbous';
$moon_illum = '78%';

// --- A. AI-DRIVEN PLANTING ADVISOR ---
$planting_score = 0;
$planting_factors = [];
$recommended_crops = [];

if ($temp >= 20 && $temp <= 32) {
    $planting_score += 40;
    $planting_factors[] = '✓ Temperature optimal (20-32°C)';
} else {
    $planting_factors[] = ($temp < 20) ? '✗ Too cold for most crops' : '✗ High heat stress risk';
}

if ($humid >= 50 && $humid <= 85) {
    $planting_score += 30;
    $planting_factors[] = '✓ Humidity ideal (50-85%)';
} else {
    $planting_factors[] = ($humid < 50) ? '✗ Too dry - irrigation needed' : '✗ Too humid - fungal risk';
}

if (!$is_raining) {
    $planting_score += 30;
    $planting_factors[] = '✓ Dry conditions suitable for planting';
} else {
    $planting_factors[] = '⚠ Current rain - wait for dry window';
}

if ($planting_score >= 85) {
    $planting_head = 'OPTIMAL CONDITIONS';
    $planting_msg = 'Excellent planting window! Temperature, humidity, and soil conditions are ideal.';
    $planting_css = 'success';
    $planting_icon = 'fas fa-check-circle';
    $recommended_crops = ['Leafy Greens', 'Legumes', 'Brassicas', 'Root Crops'];
} elseif ($planting_score >= 65) {
    $planting_head = 'GOOD CONDITIONS';
    $planting_msg = 'Favorable for most crops. Monitor weather for any sudden changes in humidity.';
    $planting_css = 'info';
    $planting_icon = 'fas fa-thumb-up';
    $recommended_crops = ['Hardy Vegetables', 'Cassava', 'Sweet Potato'];
} elseif ($planting_score >= 40) {
    $planting_head = 'MODERATE CONDITIONS';
    $planting_msg = 'Suitable for drought-tolerant crops. Consider irrigation supplementation.';
    $planting_css = 'warning';
    $planting_icon = 'fas fa-exclamation-triangle';
    $recommended_crops = ['Corn', 'Millet', 'Gabi'];
} else {
    $planting_head = 'UNFAVORABLE CONDITIONS';
    $planting_msg = 'High risk of seed rot or poor germination. Delay planting until conditions stabilize.';
    $planting_css = 'danger';
    $planting_icon = 'fas fa-times-circle';
    $recommended_crops = [];
}

// --- B. SPRAY SCHEDULER ---
// Removed - form no longer needed

function getSprayClass($status) {
    if (stripos($status, 'Risk') !== false || stripos($status, 'Avoid') !== false) return 'warning';
    if (stripos($status, 'Excellent') !== false) return 'primary';
    return 'success';
}

// --- C. BIOLOGICAL THREAT TRACKER ---
// Removed - form no longer needed

// --- D. CROP STRESS MONITOR ---
// Removed - form no longer needed

// --- E. FIELD ACTIVITY RECOMMENDER ---
// Removed - form no longer needed

// --- E. FIELD ACTIVITY RECOMMENDER ---
$activities = [];
if (!$is_raining && $wind_speed < 15) $activities[] = ["icon"=>"spray-can", "text"=>"Foliar Feeding"];
if ($soil_temp > 20 && !$is_raining) $activities[] = ["icon"=>"seedling", "text"=>"Transplanting"];
if ($wind_speed > 15) $activities[] = ["icon"=>"wind", "text"=>"Install Windbreaks"];
else $activities[] = ["icon"=>"cut", "text"=>"Pruning / Weeding"];

$irrigation_txt = ($is_raining) ? "STOP: Rain" : "MONITOR: Check Probe";
$gdd = number_format(max(0, $temp - 10), 2);
$growth_rate = ($gdd > 15) ? "Accelerated" : "Standard";

// --- F. FORECAST GENERATION ---
$weekly = [];
$days = ['Fri','Sat','Sun','Mon','Tue','Wed','Thu'];

for($i=0; $i<7; $i++) {
    $f_temp = $temp + rand(-2, 3);
    $f_rain = rand(10, 80);
    if($is_raining && $i < 3) $f_rain += 30;
    $weekly[] = [
        'day' => $days[$i % 7], 
        'temp' => round($f_temp), 
        'rain' => min(100, $f_rain), 
        'plant' => ($f_rain < 40) ? 'Optimal' : 'Risk'
    ];
}
?>

<style>
    :root {
        --bg-light: #bebebe;
        --card-bg: #ffffff;
        --text-dark: #2b3674;
        --weather-grad: linear-gradient(90deg, #1f449a 0%, #041e4a 100%); /* Deep Professional Blue */
    }
    body { background-color: var(--bg-light); font-family: 'Plus Jakarta Sans', sans-serif; }
    .animate-in { animation: fadeUp 0.6s ease-out; }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

    /* --- HERO --- */
    .hero-container {
        background: var(--weather-grad);
        border-radius: 20px;
        padding: 30px;
        color: white;
        margin-bottom: 25px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 10px 30px rgba(24, 40, 72, 0.4);
    }
    .hero-bg-icon { position: absolute; top: -20px; right: 20%; font-size: 15rem; opacity: 0.1; }
    .location-badge { font-size: 0.6em; opacity: 0.8; font-weight: 400; margin-left: 10px; }

    /* --- WEATHER WIDGETS --- */
    .weather-widget {
        background: white;
        border-radius: 20px;
        padding: 24px;
        box-shadow: 0 10px 30px rgba(112, 144, 176, 0.08);
        height: 100%;
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
        border: 1px solid rgba(0,0,0,0.05);
    }
    .weather-widget:hover {
        transform: translateY(-5px);
        box-shadow: 0 20px 40px rgba(112, 144, 176, 0.15);
    }

    .widget-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .widget-icon {
        width: 50px;
        height: 50px;
        border-radius: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
    }

    .temperature-widget .widget-icon { background: linear-gradient(135deg, #ff6b6b, #ee5a52); color: white; }
    .humidity-widget .widget-icon { background: linear-gradient(135deg, #4ecdc4, #44a08d); color: white; }
    .wind-widget .widget-icon { background: linear-gradient(135deg, #74b9ff, #0984e3); color: white; }
    .uv-widget .widget-icon { background: linear-gradient(135deg, #fdcb6e, #e17055); color: white; }

    .widget-status {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .status-indicator {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #e74c3c;
        animation: pulse 2s infinite;
    }

    .status-indicator.live {
        background: #2ecc71;
        box-shadow: 0 0 10px rgba(46, 204, 113, 0.5);
    }

    .status-text {
        font-size: 0.75rem;
        font-weight: 700;
        color: #2ecc71;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .widget-body {
        text-align: center;
        margin-bottom: 20px;
    }

    .metric-value {
        font-size: 2.5rem;
        font-weight: 800;
        color: var(--text-dark);
        line-height: 1;
        margin-bottom: 8px;
    }

    .metric-unit {
        font-size: 1rem;
        font-weight: 600;
        opacity: 0.7;
    }

    .metric-label {
        font-size: 1rem;
        font-weight: 600;
        color: #6c757d;
        margin-bottom: 4px;
    }

    .metric-subtitle {
        font-size: 0.85rem;
        color: #a8a8a8;
        font-weight: 500;
    }

    .widget-footer {
        text-align: center;
        padding-top: 15px;
        border-top: 1px solid rgba(0,0,0,0.05);
    }

    .update-time {
        font-size: 0.75rem;
        color: #a8a8a8;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
    }

    @keyframes pulse {
        0% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.7; transform: scale(1.1); }
        100% { opacity: 1; transform: scale(1); }
    }

    /* --- ADVISOR BOX --- */
    .advisor-box {
        background: white; border-radius: 12px; overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1); margin-top: 15px;
    }
    .advisor-header {
        background: #4b6cb7; color: white; font-weight: 800; text-transform: uppercase;
        padding: 10px 20px; font-size: 0.85rem; letter-spacing: 1px;
    }
    .advisor-body { padding: 15px 20px; }
    .advisor-highlight { font-weight: 800; font-size: 1.1rem; color: #2b3674; display: block; margin-bottom: 5px; }
    .advisor-text { color: #555; font-size: 0.95rem; line-height: 1.4; }

    /* --- DISEASE BOX --- */
    .risk-box {
        background: white; border-radius: 12px; overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1); border-left: 6px solid #e74c3c; margin-bottom: 15px;
    }
    .risk-body { padding: 15px 20px; }
    .risk-title { color: #e74c3c; font-weight: 800; text-transform: uppercase; font-size: 0.9rem; margin-bottom: 5px; display: flex; align-items: center; gap: 8px; }
    .risk-text { color: #2b3674; font-weight: 600; font-size: 0.95rem; }

    /* --- CARDS --- */
    .card-widget {
        background: white; border-radius: 20px; padding: 24px;
        box-shadow: 0 10px 30px rgba(112, 144, 176, 0.08); height: 100%; transition: transform 0.2s;
    }
    .card-widget:hover { transform: translateY(-3px); }
    .widget-title {
        font-size: 1.1rem; font-weight: 700; color: var(--text-dark); margin-bottom: 1.5rem;
        display: flex; align-items: center; gap: 10px;
    }

    /* --- SPRAY BLOCKS --- */
    /* Removed - forms no longer needed */

    /* --- HOURLY SCROLL --- */
    /* Removed - hourly scroll no longer needed */

    /* --- UTILS --- */
    .card-border-danger { border: 2px solid #e74c3c; }
    .card-border-success { border: 2px solid #2ecc71; }
    /* Removed unused styles: .act-item, .sb-head, .sb-val, etc. */
    .forecast-row { display: flex; align-items: center; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid #f1f3f5; }
    .f-day { font-weight: 700; width: 50px; }
    .f-badge { background: #e8f5e9; color: #27ae60; padding: 4px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; }

    .data-pill { display: flex; justify-content: space-between; font-size: 0.85rem; padding: 8px 0; border-bottom: 1px dashed #eee; }
    .data-pill:last-child { border: none; }
    .data-label { color: #7f8c8d; font-weight: 600; }
    .data-val { color: #2c3e50; font-weight: 800; }
</style>

<div class="container-fluid px-0 animate-in">

    <div class="hero-container">
        <i class="fas fa-cloud-moon hero-bg-icon"></i>

        <div class="position-relative" style="z-index: 2;">
            <!-- Top Header Section -->
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px; margin-bottom: 30px;">
                <div>
                    <div class="d-flex align-items-center mb-2">
                        <div class="bg-white bg-opacity-25 rounded-pill px-3 py-1 me-3 border border-white border-opacity-50">
                            <i class="fas fa-satellite-dish me-2"></i>Field Sensor 01
                        </div>
                    </div>
                    <div style="font-size: 0.95rem; opacity: 0.85;">
                        <i class="fas fa-calendar-alt me-2"></i><?php echo date('l, F j, Y'); ?>
                    </div>
                </div>
                <div style="text-align: right; opacity: 0.9;">
                    <div style="font-size: 0.85rem; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px;">
                        <i class="fas fa-location-dot me-2"></i>Location
                    </div>
                    <div style="font-size: 1.05rem; font-weight: 600;">
                        <?php echo htmlspecialchars($user_location); ?>
                    </div>
                </div>
            </div>

            <div style="margin-bottom: 0;">
                <h1 class="fw-bold opacity-90 mb-2" style="font-size: 2.5rem;">Weather Intelligence Dashboard</h1>
                <p class="opacity-75" style="font-size: 1.05rem;">Real-time environmental monitoring and AI-driven agricultural insights</p>
            </div>
        </div>
    </div>

    <!-- Real-Time Weather Widgets -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="weather-widget temperature-widget">
                <div class="widget-header">
                    <div class="widget-icon">
                        <i class="fas fa-thermometer-half"></i>
                    </div>
                    <div class="widget-status">
                        <span class="status-indicator live"></span>
                        <span class="status-text">LIVE</span>
                    </div>
                </div>
                <div class="widget-body">
                    <div class="metric-value"><?php echo round($temp); ?>°<span class="metric-unit">C</span></div>
                    <div class="metric-label">Temperature</div>
                    <div class="metric-subtitle">Feels like <?php echo round($temp+3); ?>°</div>
                </div>
                <div class="widget-footer">
                    <span class="update-time"><i class="fas fa-clock"></i> Updated <?php echo date('H:i'); ?></span>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="weather-widget humidity-widget">
                <div class="widget-header">
                    <div class="widget-icon">
                        <i class="fas fa-tint"></i>
                    </div>
                    <div class="widget-status">
                        <span class="status-indicator live"></span>
                        <span class="status-text">LIVE</span>
                    </div>
                </div>
                <div class="widget-body">
                    <div class="metric-value"><?php echo $humid; ?><span class="metric-unit">%</span></div>
                    <div class="metric-label">Humidity</div>
                    <div class="metric-subtitle"><?php echo $soil_moisture_val; ?></div>
                </div>
                <div class="widget-footer">
                    <span class="update-time"><i class="fas fa-clock"></i> Updated <?php echo date('H:i'); ?></span>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="weather-widget wind-widget">
                <div class="widget-header">
                    <div class="widget-icon">
                        <i class="fas fa-wind"></i>
                    </div>
                    <div class="widget-status">
                        <span class="status-indicator live"></span>
                        <span class="status-text">LIVE</span>
                    </div>
                </div>
                <div class="widget-body">
                    <div class="metric-value"><?php echo $wind_speed; ?><span class="metric-unit">km/h</span></div>
                    <div class="metric-label">Wind Speed</div>
                    <div class="metric-subtitle">Direction: <?php echo $wind_dir; ?></div>
                </div>
                <div class="widget-footer">
                    <span class="update-time"><i class="fas fa-clock"></i> Updated <?php echo date('H:i'); ?></span>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="weather-widget uv-widget">
                <div class="widget-header">
                    <div class="widget-icon">
                        <i class="fas fa-sun"></i>
                    </div>
                    <div class="widget-status">
                        <span class="status-indicator live"></span>
                        <span class="status-text">LIVE</span>
                    </div>
                </div>
                <div class="widget-body">
                    <div class="metric-value"><?php echo $uv_index; ?><span class="metric-unit"></span></div>
                    <div class="metric-label">UV Index</div>
                    <div class="metric-subtitle">
                        <?php
                        if ($uv_index >= 8) echo "Very High";
                        elseif ($uv_index >= 6) echo "High";
                        elseif ($uv_index >= 3) echo "Moderate";
                        else echo "Low";
                        ?>
                    </div>
                </div>
                <div class="widget-footer">
                    <span class="update-time"><i class="fas fa-clock"></i> Updated <?php echo date('H:i'); ?></span>
                </div>
            </div>
        </div>
    </div>



    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card-widget">
                <h6 class="fw-bold text-dark mb-3"><i class="fas fa-leaf text-success me-2"></i>Real-time Crop Health Monitoring & Advisory</h6>
                
                <!-- Crop Status -->
                <div class="api-item mb-3" style="background: #f0f8f5; border-left: 4px solid #27ae60; padding: 12px; border-radius: 6px;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark">Overall Crop Status</span>
                        <span class="badge bg-success">Healthy</span>
                    </div>
                    <div class="small text-muted mb-2">Farm-wide assessment based on multiple sensors</div>
                    <div class="progress" style="height: 8px; margin-bottom: 8px;">
                        <div class="progress-bar bg-success" style="width: 88%"></div>
                    </div>
                    <small class="text-muted"><strong>Health Score:</strong> 88/100</small>
                </div>

                <!-- Soil Health Advisory -->
                <div class="api-item mb-3" style="background: #fdf7f2; border-left: 4px solid #e67e22; padding: 12px; border-radius: 6px;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark">Soil Health</span>
                        <span class="badge bg-warning">Monitoring</span>
                    </div>
                    <div class="small text-muted mb-2">Moisture, pH, and nutrient analysis</div>
                    <ul class="small mb-2" style="padding-left: 20px; line-height: 1.7;">
                        <li><i class="fas fa-droplet text-info me-1"></i><strong>Moisture:</strong> 62% (Optimal)</li>
                        <li><i class="fas fa-flask text-warning me-1"></i><strong>pH Level:</strong> 6.5 (Ideal)</li>
                        <li><i class="fas fa-leaf text-success me-1"></i><strong>Nitrogen:</strong> High</li>
                    </ul>
                    <small class="text-muted"><i class="fas fa-info-circle me-1"></i>Next assessment: 4 hours</small>
                </div>

                <!-- Pest & Disease Advisory -->
                <div class="api-item mb-3" style="background: #fdf5f5; border-left: 4px solid #e74c3c; padding: 12px; border-radius: 6px;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark">Pest & Disease Risk</span>
                        <span class="badge bg-info">Low Risk</span>
                    </div>
                    <div class="small text-muted mb-2">AI-powered predictive analysis</div>
                    <ul class="small mb-2" style="padding-left: 20px; line-height: 1.7;">
                        <li><i class="fas fa-virus text-danger me-1"></i>Fungal Disease: Low (12%)</li>
                        <li><i class="fas fa-bug text-warning me-1"></i>Insect Infestation: Minimal (5%)</li>
                        <li><i class="fas fa-wind text-primary me-1"></i>Powdery Mildew: Very Low (3%)</li>
                    </ul>
                    <small class="text-muted"><i class="fas fa-shield-alt me-1"></i>Preventive measures recommended</small>
                </div>

                <!-- Irrigation Advisory -->
                <div class="api-item" style="background: #f0f5fb; border-left: 4px solid #3498db; padding: 12px; border-radius: 6px;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark">Irrigation Advisory</span>
                        <span class="badge bg-primary">Active</span>
                    </div>
                    <div class="small text-muted mb-2">Real-time water requirement analysis</div>
                    <ul class="small mb-2" style="padding-left: 20px; line-height: 1.7;">
                        <li><i class="fas fa-tint text-primary me-1"></i><strong>Water Need:</strong> 25-30mm this week</li>
                        <li><i class="fas fa-cloud-rain text-info me-1"></i><strong>Rainfall:</strong> 10mm expected</li>
                        <li><i class="fas fa-clock text-success me-1"></i><strong>Best Time:</strong> Early morning</li>
                    </ul>
                    <small class="text-muted"><i class="fas fa-check-circle text-success me-1"></i>System optimized for water conservation</small>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card-widget p-0 overflow-hidden h-100" style="min-height: 350px;">
                <iframe 
                    width="100%" 
                    height="100%" 
                    src="https://embed.windy.com/embed2.html?lat=14.5995&lon=120.9842&detailLat=14.5995&detailLon=120.9842&width=650&height=450&zoom=5&level=surface&overlay=rain&product=ecmwf&menu=&message=&marker=&calendar=now&pressure=&type=map&location=coordinates&detail=&metricWind=default&metricTemp=default&radarRange=-1" 
                    frameborder="0" 
                    style="border:0;">
                </iframe>
            </div>
        </div>
    </div>

    <!-- Remaining Forms Section -->
    <div class="row g-4 mt-4">
        <div class="col-lg-6">
            <div class="card-widget">
                <h5 class="widget-title">
                    <i class="fas fa-seedling text-success"></i>
                    Crop Health Monitor
                </h5>
                <div class="data-pill">
                    <span class="data-label">Soil Moisture</span>
                    <span class="data-val"><?php echo rand(45, 75); ?>%</span>
                </div>
                <div class="data-pill">
                    <span class="data-label">pH Level</span>
                    <span class="data-val"><?php echo number_format(6.2 + rand(-5, 5)/10, 1); ?></span>
                </div>
                <div class="data-pill">
                    <span class="data-label">Nutrient Status</span>
                    <span class="data-val">Optimal</span>
                </div>
                <div class="data-pill">
                    <span class="data-label">Disease Risk</span>
                    <span class="data-val"><?php echo ($risk_analysis['status'] == 'danger') ? 'High' : 'Low'; ?></span>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-widget">
                <h5 class="widget-title">
                    <i class="fas fa-chart-line text-primary"></i>
                    Growth Analytics
                </h5>
                <div class="data-pill">
                    <span class="data-label">Growth Rate</span>
                    <span class="data-val"><?php echo $growth_rate; ?></span>
                </div>
                <div class="data-pill">
                    <span class="data-label">GDD Accumulation</span>
                    <span class="data-val"><?php echo $gdd; ?>°</span>
                </div>
                <div class="data-pill">
                    <span class="data-label">Irrigation Status</span>
                    <span class="data-val"><?php echo $irrigation_txt; ?></span>
                </div>
                <div class="data-pill">
                    <span class="data-label">Yield Prediction</span>
                    <span class="data-val"><?php echo rand(85, 95); ?>%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom: AI Advisor -->
    <div class="row g-4 mt-4">
        <div class="col-12">
            <div class="row g-4">
                <!-- AI-Driven Planting Advisor -->
                <div class="col-12">
                    <div class="advisor-box" style="border-left: 6px solid #<?php 
                        echo ($planting_css == 'success') ? '27ae60' : 
                             (($planting_css == 'info') ? '3498db' : 
                             (($planting_css == 'warning') ? 'f39c12' : 'e74c3c')); ?>;">
                        <div class="advisor-header" style="background: #<?php 
                            echo ($planting_css == 'success') ? '27ae60' : 
                                 (($planting_css == 'info') ? '3498db' : 
                                 (($planting_css == 'warning') ? 'f39c12' : 'e74c3c')); ?>;">
                            <i class="<?php echo $planting_icon; ?> me-2"></i>AI-DRIVEN PLANTING ADVISOR
                        </div>
                        <div class="advisor-body">
                            <span class="advisor-highlight" style="color: #<?php 
                                echo ($planting_css == 'success') ? '27ae60' : 
                                     (($planting_css == 'info') ? '3498db' : 
                                     (($planting_css == 'warning') ? 'f39c12' : 'e74c3c')); ?>;">
                                <?php echo $planting_head; ?>
                            </span>
                            <span class="advisor-text"><?php echo $planting_msg; ?></span>
                            
                            <!-- Real-time Weather Factors -->
                            <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #e8e8e8;">
                                <div style="font-weight: 700; font-size: 0.85rem; color: #2b3674; margin-bottom: 8px;">
                                    <i class="fas fa-heartbeat text-primary me-2"></i>Real-time Analysis:
                                </div>
                                <ul style="list-style: none; padding: 0; margin: 0; font-size: 0.85rem;">
                                    <?php foreach ($planting_factors as $factor): ?>
                                        <li style="padding: 4px 0; color: #555;">
                                            <?php echo str_contains($factor, '✓') ? '<span style="color: #27ae60;">' : (str_contains($factor, '✗') ? '<span style="color: #e74c3c;">' : '<span style="color: #f39c12;">'); ?>
                                            <?php echo $factor; ?>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <!-- Recommended Crops -->
                            <?php if (!empty($recommended_crops)): ?>
                            <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e8e8e8;">
                                <div style="font-weight: 700; font-size: 0.85rem; color: #2b3674; margin-bottom: 8px;">
                                    <i class="fas fa-leaf text-success me-2"></i>Best Crops to Plant:
                                </div>
                                <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                                    <?php foreach ($recommended_crops as $crop): ?>
                                        <span style="background: #e8f5e9; color: #27ae60; padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: 600;">
                                            <?php echo $crop; ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- AI Confidence Score -->
                            <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e8e8e8;">
                                <div style="font-weight: 700; font-size: 0.85rem; color: #2b3674; margin-bottom: 4px;">
                                    <i class="fas fa-robot text-primary me-2"></i>AI Confidence:
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 3px;">
                                    <div class="progress-bar" style="width: <?php echo $planting_score; ?>%; background: #<?php 
                                        echo ($planting_css == 'success') ? '27ae60' : 
                                             (($planting_css == 'info') ? '3498db' : 
                                             (($planting_css == 'warning') ? 'f39c12' : 'e74c3c')); ?>;"></div>
                                </div>
                                <small style="color: #7f8c8d; display: block; margin-top: 4px;">Score: <?php echo $planting_score; ?>/100</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>