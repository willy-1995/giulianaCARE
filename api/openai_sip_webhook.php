
<?php
// api/openai_sip_webhook.php

error_reporting(E_ALL);
ini_set('display_errors', '0');

$logFile = __DIR__ . '/openai_sip_debug.log';

// --------------------------------------------------
// LOGGING
// --------------------------------------------------
function sipLog($message) {
    global $logFile;

    file_put_contents(
        $logFile,
        date('Y-m-d H:i:s') . " | " . $message . PHP_EOL,
        FILE_APPEND
    );
}

// --------------------------------------------------
// HTTP RESPONSE
// --------------------------------------------------
function respond($status, $message) {
    http_response_code($status);
    header('Content-Type: application/json');

    echo json_encode([
        'message' => $message
    ]);

    exit;
}

// --------------------------------------------------
// START
// --------------------------------------------------
sipLog("WEBHOOK START");

try {

    // --------------------------------------------------
    // 1. ENVLOADER
    // --------------------------------------------------
    require_once __DIR__ . '/envloader.php';

    sipLog("ENVLOADER SUCCESS");

    // --------------------------------------------------
    // 2. COMPOSER AUTOLOAD
    // --------------------------------------------------
    require_once __DIR__ . '/vendor/autoload.php';

    sipLog("AUTOLOAD SUCCESS");

    // --------------------------------------------------
    // 3. BODY LESEN
    // --------------------------------------------------
    $body = file_get_contents('php://input');

    if ($body === false || $body === '') {
        sipLog("EMPTY BODY");
        respond(400, "Empty body");
    }

    sipLog("BODY LENGTH: " . strlen($body));

    // --------------------------------------------------
    // 4. HEADERS LESEN
    // --------------------------------------------------
    $headers = getallheaders();

    if (!is_array($headers)) {
        $headers = [];
    }

    $normalizedHeaders = [];

    foreach ($headers as $name => $value) {
        $normalizedHeaders[strtolower($name)] = $value;
    }

    $webhookId = $normalizedHeaders['webhook-id'] ?? null;
    $webhookTimestamp = $normalizedHeaders['webhook-timestamp'] ?? null;
    $webhookSignature = $normalizedHeaders['webhook-signature'] ?? null;

    if (
        !$webhookId ||
        !$webhookTimestamp ||
        !$webhookSignature
    ) {
        sipLog("WEBHOOK HEADERS MISSING");
        respond(400, "Missing webhook headers");
    }

    sipLog("WEBHOOK HEADERS FOUND");

    // --------------------------------------------------
    // 5. WEBHOOK SECRET
    // --------------------------------------------------
    $secret = $_ENV['OPENAI_WEBHOOK_SECRET'] ?? null;

    if (!$secret) {
        sipLog("WEBHOOK SECRET MISSING");
        respond(500, "Webhook secret missing");
    }

    // --------------------------------------------------
    // 6. SIGNATUR PRÜFEN
    // --------------------------------------------------
    $webhook = new \StandardWebhooks\Webhook($secret);

    $webhook->verify($body, [
        'webhook-id' => $webhookId,
        'webhook-timestamp' => $webhookTimestamp,
        'webhook-signature' => $webhookSignature
    ]);

    sipLog("SIGNATURE VALID");

    // --------------------------------------------------
    // 7. JSON DEKODIEREN
    // --------------------------------------------------
    $event = json_decode($body, true);

    if (!is_array($event)) {
        sipLog("INVALID JSON");
        respond(400, "Invalid JSON");
    }

    $eventType = $event['type'] ?? null;
    $dataType = $event['data']['type'] ?? null;
    $sessionId = $event['data']['session_id'] ?? null;

    sipLog("EVENT TYPE: " . ($eventType ?? 'UNKNOWN'));
    sipLog("DATA TYPE: " . ($dataType ?? 'UNKNOWN'));

    // --------------------------------------------------
    // 8. EVENT PRÜFEN
    // --------------------------------------------------
    if ($eventType !== 'live.transport.incoming') {
        sipLog("EVENT IGNORED");
        respond(200, "Event ignored");
    }

    if ($dataType !== 'sip') {
        sipLog("NON-SIP EVENT IGNORED");
        respond(200, "Non-SIP event ignored");
    }

    if (!$sessionId) {
        sipLog("SESSION ID MISSING");
        respond(400, "Session ID missing");
    }

    sipLog("SESSION ID RECEIVED");

    // --------------------------------------------------
    // 9. OPENAI API KEY
    // --------------------------------------------------
    $apiKey = $_ENV['API_KEY_OPENAI'] ?? null;

    if (!$apiKey) {
        sipLog("OPENAI API KEY MISSING");
        respond(500, "OpenAI API key missing");
    }

    // --------------------------------------------------
    // 10. ACCEPT URL
    // --------------------------------------------------
    $url = 'https://api.openai.com/v1/live/sessions/'
        . rawurlencode($sessionId)
        . '/accept';

    // --------------------------------------------------
    // 11. SESSION CONFIGURATION
    // --------------------------------------------------
    $payload = [
        'session' => [
            'type' => 'live',
            'model' => 'gpt-live-1',
            'instructions' =>
                'Du bist ein deutschsprachiger Telefonassistent. '
                . 'Sprich ruhig, freundlich, klar und verständlich. '
                . 'Führe ein natürliches Gespräch auf Deutsch. '
                . 'Warte auf den Gesprächspartner und reagiere auf seine Aussagen.',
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

    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
    );

    if ($jsonPayload === false) {
        sipLog("JSON PAYLOAD ENCODING FAILED");
        respond(500, "Payload encoding failed");
    }

    sipLog("ACCEPT REQUEST PREPARED");

    // --------------------------------------------------
    // 12. CURL REQUEST
    // --------------------------------------------------
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => false
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);

    $curlInfo = curl_getinfo($ch);

    curl_close($ch);

    // --------------------------------------------------
    // 13. CURL DIAGNOSTICS
    // --------------------------------------------------
    sipLog("OPENAI HTTP STATUS: " . $httpCode);

    sipLog("CURL ERRNO: " . $curlErrno);

    sipLog(
        "CURL ERROR: "
        . ($curlError ?: "NONE")
    );

    sipLog(
        "CURL TOTAL TIME: "
        . ($curlInfo['total_time'] ?? 'UNKNOWN')
    );

    sipLog(
        "CURL CONTENT TYPE: "
        . ($curlInfo['content_type'] ?? 'UNKNOWN')
    );

    sipLog(
        "OPENAI RESPONSE: "
        . ($response !== false ? $response : "FALSE")
    );

    // --------------------------------------------------
    // 14. CURL CONNECTION ERROR
    // --------------------------------------------------
    if ($response === false || $curlError) {

        sipLog("CURL CONNECTION FAILED");

        respond(
            500,
            "OpenAI connection error"
        );
    }

    // --------------------------------------------------
    // 15. SUCCESS
    // --------------------------------------------------
    if ($httpCode >= 200 && $httpCode < 300) {

        sipLog("SIP SESSION ACCEPTED");

        respond(
            200,
            "SIP session accepted"
        );
    }

    // --------------------------------------------------
    // 16. OPENAI API ERROR
    // --------------------------------------------------
    sipLog("OPENAI ACCEPTANCE FAILED");

    respond(
        500,
        "OpenAI acceptance failed"
    );

} catch (\Throwable $e) {

    // --------------------------------------------------
    // 17. EXCEPTION
    // --------------------------------------------------
    sipLog(
        "ERROR: "
        . $e->getMessage()
    );

    respond(
        500,
        "Webhook processing error"
    );
}
