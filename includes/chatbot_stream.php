<?php
// includes/chatbot_stream.php — Streaming endpoint for real-time chatbot replies
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load local API keys (gitignored)
$_local_cfg = __DIR__ . '/config.local.php';
if (file_exists($_local_cfg)) { require_once $_local_cfg; }

header('Content-Type: application/x-ndjson');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(true);

$sendEvent = function (array $payload) {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n";
    flush();
};

if (!isset($_SESSION['user_id'])) {
    $sendEvent(['type' => 'error', 'error' => 'Session expired. Please refresh the page.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['message'])) {
    $sendEvent(['type' => 'error', 'error' => 'Invalid request']);
    exit;
}

$userMessage = trim($_POST['message']);
if ($userMessage === '') {
    $sendEvent(['type' => 'error', 'error' => 'Empty message']);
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
    $sendEvent(['type' => 'error', 'error' => 'Database connection failed']);
    exit;
}

if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', trim((string)(getenv('OPENAI_API_KEY') ?: '')));
}

if (OPENAI_API_KEY === '') {
    $sendEvent(['type' => 'error', 'error' => 'AI service is unavailable. Configure the OpenAI API key and try again.']);
    exit;
}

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

$messages[] = ['role' => 'user', 'content' => $userMessage];

$payload = [
    'model' => 'gpt-4o-mini',
    'messages' => $messages,
    'temperature' => 0.4,
    'max_tokens' => 500,
    'stream' => true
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
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $openAiHeaders);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_TIMEOUT, 60);

$openAiBuffer = '';
$finalResponse = '';
$rawResponse = '';

curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$openAiBuffer, &$finalResponse, &$rawResponse, $sendEvent) {
    $rawResponse .= $chunk;
    $openAiBuffer .= $chunk;

    while (($newlinePos = strpos($openAiBuffer, "\n")) !== false) {
        $line = trim(substr($openAiBuffer, 0, $newlinePos));
        $openAiBuffer = substr($openAiBuffer, $newlinePos + 1);

        if ($line === '' || strpos($line, 'data: ') !== 0) {
            continue;
        }

        $payloadLine = substr($line, 6);
        if ($payloadLine === '[DONE]') {
            continue;
        }

        $decoded = json_decode($payloadLine, true);
        if (!is_array($decoded)) {
            continue;
        }

        $delta = $decoded['choices'][0]['delta']['content'] ?? '';
        if ($delta !== '') {
            $finalResponse .= $delta;
            $sendEvent(['type' => 'delta', 'content' => $delta]);
        }
    }

    return strlen($chunk);
});

curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($curlError || $httpCode !== 200) {
    // Fallback to non-stream completion if streaming is blocked by hosting/proxy.
    $fallbackPayload = $payload;
    $fallbackPayload['stream'] = false;

    $fallbackCh = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt($fallbackCh, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($fallbackCh, CURLOPT_POST, true);
    curl_setopt($fallbackCh, CURLOPT_HTTPHEADER, $openAiHeaders);
    curl_setopt($fallbackCh, CURLOPT_POSTFIELDS, json_encode($fallbackPayload));
    curl_setopt($fallbackCh, CURLOPT_TIMEOUT, 60);

    $fallbackBody = curl_exec($fallbackCh);
    $fallbackError = curl_error($fallbackCh);
    $fallbackCode = curl_getinfo($fallbackCh, CURLINFO_HTTP_CODE);
    curl_close($fallbackCh);

    if (!$fallbackError && $fallbackCode === 200 && $fallbackBody) {
        $fallbackDecoded = json_decode($fallbackBody, true);
        $fallbackText = trim($fallbackDecoded['choices'][0]['message']['content'] ?? '');
        if ($fallbackText !== '') {
            $finalResponse = $fallbackText;
            $sendEvent(['type' => 'delta', 'content' => $fallbackText]);
        }
    }

    if ($finalResponse === '') {
        $rawDecoded = json_decode($rawResponse, true);
        $rawMessage = $rawDecoded['error']['message'] ?? '';
        $rawType = $rawDecoded['error']['type'] ?? '';

        $fallbackDecoded = json_decode((string)$fallbackBody, true);
        $fallbackMessage = $fallbackDecoded['error']['message'] ?? '';
        $fallbackType = $fallbackDecoded['error']['type'] ?? '';

        $errorMessage = $fallbackMessage ?: ($rawMessage ?: ('AI service request failed. HTTP ' . ($fallbackCode ?: $httpCode)));
        $errorType = $fallbackType ?: $rawType;

        if ($errorType === 'insufficient_quota') {
            $errorMessage = 'OpenAI quota/billing is not active for the API project key in use. Enable billing for the same project, generate a new API key, and set OPENAI_API_KEY in Apache environment.';
        }

        if ($fallbackError) {
            $errorMessage .= ' (' . $fallbackError . ')';
        } elseif ($curlError) {
            $errorMessage .= ' (' . $curlError . ')';
        }

        $sendEvent(['type' => 'error', 'error' => $errorMessage]);
        exit;
    }
}

$finalResponse = trim($finalResponse);
if ($finalResponse === '') {
    $sendEvent(['type' => 'error', 'error' => 'AI returned an empty response. Please try again.']);
    exit;
}

$sendEvent(['type' => 'done', 'timestamp' => date('H:i')]);
