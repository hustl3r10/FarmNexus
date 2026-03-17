<?php
// includes/diagnosis_ajax.php — Dedicated AJAX endpoint for AI crop diagnosis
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Invalid request method']);
    exit;
}

$symptomsInput = $_POST['symptom'] ?? [];
$affectedSize   = (int)($_POST['affected_size']   ?? 0);
$totalLandSize  = (int)($_POST['total_land_size']  ?? 1000);
$severity       = (int)($_POST['severity']         ?? 1);

if (!$symptomsInput || !$affectedSize || !$totalLandSize) {
    echo json_encode(['error' => 'Please fill all required fields']);
    exit;
}

if (!is_array($symptomsInput)) {
    $symptomsInput = explode(',', $symptomsInput);
}

$symptomsString = implode(', ', array_map('trim', array_map('htmlspecialchars', $symptomsInput)));

// --- OpenAI call ---
$prompt = "Agricultural Disease Diagnosis:\nSymptoms: {$symptomsString}\nAffected: {$affectedSize}sqm of {$totalLandSize}sqm\n\nProvide ONLY valid JSON with no markdown:\n{\"disease\":\"name\",\"confidence\":\"percent\",\"treatment\":\"treatment text\",\"water_needed\":\"liters as number\",\"chemical_amount\":\"amount as number\",\"recovery_time\":\"days as number\",\"application_frequency\":\"freq text\",\"prevention_tips\":\"tips text\"}";

$payload = [
    'model'       => 'gpt-4o-mini',
    'messages'    => [
        ['role' => 'system', 'content' => 'You are an expert agricultural scientist. Always respond with valid JSON only, no markdown, no explanations.'],
        ['role' => 'user',   'content' => $prompt]
    ],
    'temperature' => 0.3,
    'max_tokens'  => 400
];

$ch = curl_init('https://api.openai.com/v1/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . OPENAI_API_KEY
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response  = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($curlError || $httpCode !== 200) {
    $decoded     = json_decode((string)$response, true);
    $apiMessage  = $decoded['error']['message'] ?? '';
    $errorText   = $apiMessage ?: ('AI service request failed (HTTP ' . $httpCode . ')');
    if ($curlError) $errorText .= ' – ' . $curlError;
    echo json_encode(['error' => $errorText]);
    exit;
}

$decoded = json_decode($response, true);
$content = trim($decoded['choices'][0]['message']['content'] ?? '');
// Strip markdown code fences if model includes them
$content = preg_replace('/^```json?\s*|\s*```$/m', '', $content);

$ai = json_decode($content, true);
if (!is_array($ai)) {
    echo json_encode(['error' => 'AI returned an unreadable response. Please try again.']);
    exit;
}

// --- Financial calculations ---
$loss_rate      = ($severity == 2) ? 0.60 : 0.20;
$potential_loss = ($affectedSize * 150.00) * $loss_rate;
$treatment_cost = ((float)($ai['chemical_amount'] ?? 1) * 45.00) + 500.00;
$roi            = $potential_loss - $treatment_cost;

$recovery_days = (int)($ai['recovery_time'] ?? 7);
$target_date   = date('M d', strtotime("+{$recovery_days} days"));

echo json_encode([
    'success'          => true,
    'timestamp'        => date('h:i A'),
    'disease'          => htmlspecialchars($ai['disease']               ?? 'Unknown'),
    'confidence'       => $ai['confidence']                            ?? '85%',
    'treatment'        => htmlspecialchars($ai['treatment']             ?? 'N/A'),
    'water_amount'     => (float)($ai['water_needed']                  ?? 10),
    'chemical_amount'  => (float)($ai['chemical_amount']               ?? 1),
    'recovery_time'    => $recovery_days . ' days',
    'apply_frequency'  => htmlspecialchars($ai['application_frequency'] ?? 'Every 3 days'),
    'prevention_tips'  => htmlspecialchars($ai['prevention_tips']       ?? 'Regular monitoring recommended'),
    'potential_loss'   => number_format($potential_loss, 2),
    'treatment_cost'   => number_format($treatment_cost, 2),
    'roi'              => number_format($roi, 2),
    'recovery_days'    => $recovery_days,
    'target_date'      => $target_date,
]);
