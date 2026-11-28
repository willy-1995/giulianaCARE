
<?php

/*

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

$logFile = __DIR__ . '/webhook_test.log';

$result = error_log(
    date('Y-m-d H:i:s') . " WEBHOOK TEST START\n",
    3,
    $logFile
);

echo json_encode([
    'success' => $result,
    'message' => 'Webhook PHP test',
    'log_file' => basename($logFile)
]);

exit;
*/



declare(strict_types=1);

/*
 * OpenAI SIP Webhook – Diagnostik und Anrufannahme
 * Isolierter Test ohne Telecare-Logik
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

$logFile = __DIR__ . '/openai_sip_debug.log';

function logWebhook(string $message, array $data = []): void
{
    global $logFile;

    $entry = date('Y-m-d H:i:s')
        . ' | ' . $message;

    if (!empty($data)) {
        $entry .= ' | ' . json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    $entry .= PHP_EOL;

    error_log($entry, 3, $logFile);
}

function respond(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

try {

    logWebhook('WEBHOOK START');

    // --------------------------------------------------
    // 1. Header auslesen
    // --------------------------------------------------

    $headers = function_exists('getallheaders')
        ? getallheaders()
        : [];

    // Header-Namen vereinheitlichen
    $normalizedHeaders = [];

    foreach ($headers as $key => $value) {
        $normalizedHeaders[strtolower($key)] = $value;
    }

    $webhookId = $normalizedHeaders['webhook-id'] ?? '';
    $webhookTimestamp = $normalizedHeaders['webhook-timestamp'] ?? '';
    $webhookSignature = $normalizedHeaders['webhook-signature'] ?? '';

    logWebhook('HEADER RECEIVED', [
        'webhook_id' => $webhookId,
        'timestamp' => $webhookTimestamp,
        'signature_received' => !empty($webhookSignature)
    ]);

    // --------------------------------------------------
    // 2. Request Body auslesen
    // --------------------------------------------------

    $rawBody = file_get_contents('php://input');

    logWebhook('RAW BODY RECEIVED', [
        'length' => strlen($rawBody)
    ]);

    if ($rawBody === false || $rawBody === '') {
        logWebhook('ERROR: EMPTY BODY');
        respond(400, ['error' => 'Empty request body']);
    }

    $event = json_decode($rawBody, true);

    if (!is_array($event)) {
        logWebhook('ERROR: INVALID JSON');
        respond(400, ['error' => 'Invalid JSON']);
    }

    logWebhook('JSON DECODE SUCCESS', [
        'event_id' => $event['id'] ?? null,
        'event_type' => $event['type'] ?? null
    ]);

    // --------------------------------------------------
    // 3. Umgebungsvariablen laden
    // --------------------------------------------------

    require_once __DIR__ . '/envloader.php';

    $apiKey = $_ENV['API_KEY_OPENAI'] ?? '';
    $webhookSecret = $_ENV['OPENAI_WEBHOOK_SECRET'] ?? '';

    if ($apiKey === '') {
        logWebhook('ERROR: OPENAI API KEY MISSING');
        respond(500, ['error' => 'OpenAI API key missing']);
    }

    if ($webhookSecret === '') {
        logWebhook('ERROR: WEBHOOK SECRET MISSING');
        respond(500, ['error' => 'Webhook secret missing']);
    }

    // --------------------------------------------------
    // 4. Webhook Signatur überprüfen
    // --------------------------------------------------

    if (
        $webhookId === '' ||
        $webhookTimestamp === '' ||
        $webhookSignature === ''
    ) {
        logWebhook('ERROR: SIGNATURE HEADERS MISSING');
        respond(401, ['error' => 'Missing signature headers']);
    }

    // Zeitabweichung auf maximal 5 Minuten begrenzen
    if (!is_numeric($webhookTimestamp)) {
        logWebhook('ERROR: INVALID TIMESTAMP');
        respond(401, ['error' => 'Invalid timestamp']);
    }

    if (abs(time() - (int)$webhookTimestamp) > 300) {
        logWebhook('ERROR: TIMESTAMP EXPIRED');
        respond(401, ['error' => 'Timestamp expired']);
    }

    // OpenAI Secret: whsec_ + Base64-Schlüssel
    $secret = $webhookSecret;

    if (str_starts_with($secret, 'whsec_')) {
        $secret = substr($secret, 6);
    }

    $decodedSecret = base64_decode($secret, true);

    if ($decodedSecret === false) {
        logWebhook('ERROR: INVALID SECRET FORMAT');
        respond(500, ['error' => 'Invalid webhook secret']);
    }

    $signedPayload = $webhookId
        . '.'
        . $webhookTimestamp
        . '.'
        . $rawBody;

    $expectedSignature = base64_encode(
        hash_hmac('sha256', $signedPayload, $decodedSecret, true)
    );

    $signatureValid = false;

    // Header kann mehrere Signaturen enthalten
    foreach (explode(' ', $webhookSignature) as $signaturePart) {

        $parts = explode(',', $signaturePart);

        if (count($parts) !== 2) {
            continue;
        }

        if ($parts[0] !== 'v1') {
            continue;
        }

        if (hash_equals($expectedSignature, $parts[1])) {
            $signatureValid = true;
            break;
        }
    }

    logWebhook('SIGNATURE CHECK', [
        'valid' => $signatureValid
    ]);

    if (!$signatureValid) {
        logWebhook('ERROR: SIGNATURE INVALID');
        respond(401, ['error' => 'Invalid webhook signature']);
    }

    // --------------------------------------------------
    // 5. Event überprüfen
    // --------------------------------------------------

    $eventType = $event['type'] ?? '';

    logWebhook('EVENT TYPE', [
        'type' => $eventType
    ]);

    if ($eventType !== 'live.transport.incoming') {

        logWebhook('EVENT IGNORED', [
            'type' => $eventType
        ]);

        respond(200, [
            'success' => true,
            'message' => 'Event ignored'
        ]);
    }

    $data = $event['data'] ?? [];

    if (($data['type'] ?? '') !== 'sip') {

        logWebhook('EVENT IS NOT SIP');

        respond(200, [
            'success' => true,
            'message' => 'Not a SIP event'
        ]);
    }

    $sessionId = $data['session_id'] ?? '';

    if ($sessionId === '') {
        logWebhook('ERROR: SESSION ID MISSING');
        respond(400, ['error' => 'Session ID missing']);
    }

    logWebhook('SIP SESSION DETECTED', [
        'session_id' => $sessionId
    ]);

    // --------------------------------------------------
    // 6. SIP-Anruf annehmen
    // --------------------------------------------------

    $payload = [
        'session' => [
            'type' => 'live',
            'model' => 'gpt-live-1',
            'instructions' =>
            'Du bist ein freundlicher Telefonassistent. '
                . 'Begrüße den Anrufer kurz und frage, '
                . 'wie du helfen kannst.',
            'audio' => [
                'output' => [
                    'voice' => 'marin'
                ]
            ],
            'delegation' => [
                'type' => 'client'
            ]
        ]
    ];

    $apiUrl = 'https://api.openai.com/v1/live/sessions/'
        . rawurlencode($sessionId)
        . '/accept';

    logWebhook('SENDING ACCEPT REQUEST');

    $ch = curl_init($apiUrl);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 20
    ]);

    $response = curl_exec($ch);

    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    // --------------------------------------------------
    // 7. OpenAI Antwort protokollieren
    // --------------------------------------------------

    logWebhook('OPENAI ACCEPT RESPONSE', [
        'http_code' => $httpCode,
        'curl_error' => $curlError,
        'response' => $response
    ]);

    if ($response === false || $curlError !== '') {

        logWebhook('ERROR: CURL FAILED');

        respond(500, [
            'error' => 'OpenAI connection failed'
        ]);
    }

    if ($httpCode < 200 || $httpCode >= 300) {

        logWebhook('ERROR: OPENAI ACCEPT FAILED');

        respond(500, [
            'error' => 'OpenAI failed to accept call',
            'http_code' => $httpCode
        ]);
    }

    logWebhook('SIP CALL ACCEPTED SUCCESSFULLY');

    respond(200, [
        'success' => true,
        'message' => 'SIP call accepted'
    ]);
} catch (Throwable $e) {

    logWebhook('PHP EXCEPTION', [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);

    respond(500, [
        'error' => 'Internal webhook error'
    ]);
}
