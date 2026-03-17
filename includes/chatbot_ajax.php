<?php
// includes/chatbot_ajax.php — Standalone AJAX endpoint for chatbot
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load local API keys (gitignored)
$_local_cfg = __DIR__ . '/config.local.php';
if (file_exists($_local_cfg)) { require_once $_local_cfg; }

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Session expired. Please refresh the page.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['message'])) {
    echo json_encode(['error' => 'Invalid request']);
    exit;
}

$userMessage = trim($_POST['message']);
if ($userMessage === '') {
    echo json_encode(['error' => 'Empty message']);
    exit;
}

$user_id = $_SESSION['user_id'];
$host = 'localhost'; $db = 'agrosafe_db'; $u = 'root'; $p = '';
$pdo = null;
$user_location = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $u, $p);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->prepare("SELECT location FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user_data) {
        $user_location = $user_data['location'] ?? '';
    }
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', trim((string)(getenv('OPENAI_API_KEY') ?: '')));
}

if (OPENAI_API_KEY === '') {
    echo json_encode(['error' => 'AI service is unavailable. Configure the OpenAI API key and try again.']);
    exit;
}

// Build conversation history for context
$recentHistory = [];
try {
    $stmt = $pdo->prepare("SELECT user_message, bot_response FROM chatbot_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 8");
    $stmt->execute([$user_id]);
    $recentHistory = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (Exception $e) {
    $recentHistory = [];
}

// Build OpenAI messages array
$messages = [
    [
        'role' => 'system',
        'content' => 'You are FarmNexus AI, a real-time agricultural assistant for Filipino farmers. Give practical, accurate, concise answers focused on crops, pests, disease, weather, irrigation, soil, farm operations, and farm economics. Use plain language. If relevant, use short bullet points. If the user location is provided, adapt the advice to that location. Do not invent field measurements or live data that were not provided.'
    ]
];

if ($user_location !== '') {
    $messages[] = [
        'role' => 'system',
        'content' => 'User farming location: ' . $user_location
    ];
}

foreach ($recentHistory as $entry) {
    if (!empty($entry['user_message'])) {
        $messages[] = ['role' => 'user', 'content' => $entry['user_message']];
    }
    if (!empty($entry['bot_response'])) {
        $messages[] = ['role' => 'assistant', 'content' => $entry['bot_response']];
    }
}

$messages[] = ['role' => 'user', 'content' => $userMessage];

$payload = [
    'model'       => 'gpt-4o-mini',
    'messages'    => $messages,
    'temperature' => 0.4,
    'max_tokens'  => 500
];

$openAiHeaders = [
    'Content-Type: application/json',
    'Authorization: Bearer ' . OPENAI_API_KEY
];

$openAiProject = trim((string)(getenv('OPENAI_PROJECT_ID') ?: ''));
if ($openAiProject !== '') {
    $openAiHeaders[] = 'OpenAI-Project: ' . $openAiProject;
}

$openAiOrg = trim((string)(getenv('OPENAI_ORG_ID') ?: ''));
if ($openAiOrg !== '') {
    $openAiHeaders[] = 'OpenAI-Organization: ' . $openAiOrg;
}

$ch = curl_init('https://api.openai.com/v1/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, $openAiHeaders);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200 || !$response) {
    $decodedError = json_decode((string)$response, true);
    $errorType = $decodedError['error']['type'] ?? '';
    $errorMessage = $decodedError['error']['message'] ?? '';

    if ($errorType === 'insufficient_quota') {
        $errorMessage = 'OpenAI quota/billing is not active for the API project key in use. Enable billing for the same project, generate a new API key, and set OPENAI_API_KEY in Apache environment.';
    }

    if ($errorMessage === '') {
        $errorMessage = 'AI service request failed (HTTP ' . $httpCode . ').';
    }

    if ($curlError) {
        $errorMessage .= ' (' . $curlError . ')';
    }

    echo json_encode(['error' => $errorMessage]);
    exit;
}

$decoded = json_decode($response, true);
$botResponse = trim($decoded['choices'][0]['message']['content'] ?? '');

if ($botResponse === '') {
    echo json_encode(['error' => 'AI returned an empty response. Please try again.']);
    exit;
}

// Save to history
try {
    $stmt = $pdo->prepare("INSERT INTO chatbot_history (user_id, user_message, bot_response, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$user_id, $userMessage, $botResponse]);
} catch (Exception $e) {
    // Keep chat working even if history logging fails.
}

echo json_encode([
    'response'  => $botResponse,
    'timestamp' => date('H:i')
]);
