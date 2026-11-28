<?php
// 1. Output-Buffering aktivieren (schützt vor kaputten JSON-Responses)
ob_start();

// Fehler-Logging konfigurieren
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/my_php_errors.log');

header("Content-Type: application/json; charset=UTF-8");

try {
    // Config & Database laden
    require_once __DIR__ . "/config.php";
    require_once __DIR__ . "/database.php";

    // --- 1. WEBHOOK-JSON SOFORT AUSLESEN ---
    $rawInput = file_get_contents('php://input');

    if (!empty($rawInput)) {
        file_put_contents(
            __DIR__ . '/vapi_webhook_debug.log',
            date('Y-m-d H:i:s') . " - " . $rawInput . "\n\n",
            FILE_APPEND
        );
    }

    $input = json_decode($rawInput, true);

    if (!is_array($input)) {
        $input = [];
    }

    // --- 2. VAPI WEBHOOKS DIREKT ABFANGEN ---
    $messageType = $input['message']['type'] ?? '';

    if (
        $messageType === 'tool-calls'
        || isset($input['message']['toolCalls'])
        || isset($input['toolCalls'])
    ) {
        $dbInstance = new Database();
        $db = $dbInstance->getConnection();

        handleVapiToolCall($db, $input);
        exit;
    }

    if ($messageType === 'end-of-call-report') {
        $dbInstance = new Database();
        $db = $dbInstance->getConnection();

        handleVapiWebhook($db, $input);

        echo json_encode(["success" => true]);
        exit;
    }

    // --- 3. STANDARD FORMULAR- & API-ANFRAGEN ---
    if (
        $_SERVER['REQUEST_METHOD'] === 'POST'
        && isset($_POST['action'])
    ) {
        require_once __DIR__ . "/cors.php";
        require_once __DIR__ . "/envloader.php";
        require_once __DIR__ . "/rate_limiter.php";

        $action = $_POST['action'] ?? null;
        $clientId = $_POST['clientId'] ?? $_POST['client_id'] ?? null;
        $callType = $_POST['call_type'] ?? 'call_1';
        $directPhoneNumber = $_POST['phone_number'] ?? null;

        $dbInstance = new Database();
        $db = $dbInstance->getConnection();

        switch ($action) {
            case 'start':
                if ($clientId) {
                    initializeCallStatus(
                        $db,
                        (int)$clientId,
                        $callType
                    );

                    executeCall(
                        $db,
                        (int)$clientId,
                        'tel1',
                        1,
                        $callType
                    );

                    echo json_encode([
                        "success" => true,
                        "message" => "Anruf gestartet."
                    ]);
                    exit;
                } else {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Keine Client ID übergeben."
                    ]);
                    exit;
                }

            case 'test_call':
                checkRateLimit(
                    'landingpage_test_call',
                    2,
                    3600
                );

                if ($directPhoneNumber) {
                    executeDirectTestCall($directPhoneNumber);

                    echo json_encode([
                        "success" => true,
                        "message" => "Testanruf gestartet."
                    ]);
                    exit;
                } else {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Keine Telefonnummer übergeben."
                    ]);
                    exit;
                }

            default:
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "Aktion nicht erkannt."
                ]);
                exit;
        }
    }
} catch (PDOException $e) {
    error_log("Database Error (Vapi Webhook): " . $e->getMessage());
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Ein interner Datenbankfehler ist aufgetreten."
    ]);
    exit;
} catch (Exception $e) {
    error_log("Server Error (Vapi Webhook): " . $e->getMessage());
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Ein unerwarteter Serverfehler ist aufgetreten."
    ]);
    exit;
}


// ==================================================
// VAPI TOOL CALLS
// ==================================================

function handleVapiToolCall($db, $data)
{
    while (ob_get_level()) {
        ob_end_clean();
    }

    $toolCalls = $data['message']['toolCalls']
        ?? $data['message']['toolCallList']
        ?? [];

    $metadata = $data['message']['call']['metadata']
        ?? $data['message']['metadata']
        ?? [];

    $metadata = array_merge(
        $data['message']['call']['assistantOverrides']['variableValues'] ?? [],
        $metadata
    );

    $clientId = isset($metadata['clientId']) ? (int)$metadata['clientId'] : 0;
    $callType = $metadata['callType'] ?? 'call_1';

    $results = [];
    $reason = 'Unwohlsein / Vorfall geäußert';
    $notifyEmergency = false;

    foreach ($toolCalls as $toolCall) {
        $toolCallId = $toolCall['id'] ?? null;
        $functionName = $toolCall['function']['name'] ?? $toolCall['name'] ?? '';

        $rawArgs = $toolCall['function']['arguments']
            ?? $toolCall['arguments']
            ?? '{}';
        $args = is_array($rawArgs) ? $rawArgs : (json_decode($rawArgs, true) ?: []);

        // --------------------------------------------------
        // 1. BESCHWERDE (WIE KOPFSCHMERZEN) SOFORT SPEICHERN
        // --------------------------------------------------
        if ($functionName === 'reportIncident') {
            $reason = trim((string)($args['reason'] ?? 'Unwohlsein'));
            $severity = strtolower(trim((string)($args['severity'] ?? 'mild')));
            $isSevere = ($severity === 'severe');

            if ($clientId > 0) {
                try {
                    $statusLabel = $isSevere
                        ? "Schwerer Vorfall: $reason"
                        : "Beschwerde (Kopfschmerzen o.ä.): $reason";

                    $stmt = $db->prepare("
                        UPDATE call_status
                        SET status = 'incident_reported',
                            summary = ?
                        WHERE client_id = ?
                          AND call_type = ?
                          AND status IN ('calling', 'incident_reported')
                        ORDER BY id DESC
                        LIMIT 1
                    ");
                    $stmt->execute([
                        $statusLabel,
                        $clientId,
                        $callType
                    ]);

                    logClientIncident($db, $clientId, "[$severity] $reason");

                    $notifyEmergency = true;
                } catch (Exception $e) {
                    error_log("DB ERROR (reportIncident): " . $e->getMessage());
                }
            }

            if ($isSevere) {
                $msg = 'Beschwerde und schwere Symptome erfasst. Die Notfallkontakte werden automatisch informiert. Sage: "Das klingt ernst. Ich habe Ihre Notfallkontakte informiert. Bei akuten oder lebensbedrohlichen Symptomen wählen Sie bitte sofort eins eins zwei." Führe das Gespräch weiter, frage nach den Symptomen und beende es nicht automatisch.';
            } else {
                $msg = 'Beschwerde erfasst und Notfallkontakte automatisch benachrichtigt. Sage empathisch, dass die Notfallkontakte informiert wurden. Stelle anschließend gezielte Rückfragen zur Beschwerde (Beginn, Stärke, Verlauf, weitere Symptome und bei Medikamenten Name und Einnahmezeit). Beende das Gespräch nicht automatisch.';
            }

            $results[] = [
                'toolCallId' => $toolCallId,
                'result' => $msg
            ];
        }

        // --------------------------------------------------
        // 2. ANTWORT AUF DIE NOTFALLKONTAKT-FRAGE
        // --------------------------------------------------
        if ($functionName === 'confirmNotifyContacts') {
            $wantsNotification = !empty($args['notify']);
            $reason = trim((string)($args['reason'] ?? 'Beschwerden'));

            if ($clientId > 0) {
                try {
                    $infoText = $wantsNotification
                        ? "Beschwerde: $reason | Notfallkontakte auf Wunsch informiert."
                        : "Beschwerde: $reason | Keine Benachrichtigung gewünscht.";

                    $stmt = $db->prepare("
                        UPDATE call_status
                        SET status = 'incident_reported',
                            summary = ?
                        WHERE client_id = ?
                          AND call_type = ?
                        ORDER BY id DESC
                        LIMIT 1
                    ");
                    $stmt->execute([
                        $infoText,
                        $clientId,
                        $callType
                    ]);

                    if ($wantsNotification) {
                        $notifyEmergency = true;
                    }
                } catch (Exception $e) {
                    error_log("DB ERROR (confirmNotifyContacts): " . $e->getMessage());
                }
            }

            $msg = 'Beschwerde dokumentiert. Fahre mit angemessenen Rückfragen fort und beende das Gespräch nicht automatisch.';

            $results[] = [
                'toolCallId' => $toolCallId,
                'result' => $msg
            ];
        }

        // --------------------------------------------------
        // 3. MEDIKATION DOKUMENTIEREN
        // --------------------------------------------------
        if ($functionName === 'confirmMedication') {
            $answer = trim((string)($args['response'] ?? 'Antwort erfasst'));

            if ($clientId > 0) {
                $stmt = $db->prepare("
                    UPDATE call_status
                    SET medication_checked = 1,
                        medication_response = ?,
                        status = 'completed',
                        summary = ?
                    WHERE client_id = ?
                      AND call_type = ?
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $stmt->execute([
                    $answer,
                    "Medikation abgefragt ($answer).",
                    $clientId,
                    $callType
                ]);
            }

            $results[] = [
                'toolCallId' => $toolCallId,
                'result' => 'Gespeichert. Sage exakt: "Vielen Dank, ich wünsche Ihnen noch einen schönen Tag. Auf Wiederhören!" und rufe sofort endCall auf.'
            ];
        }

        // --------------------------------------------------
        // 4. WOHLBEFINDEN & ABSCHLUSS
        // --------------------------------------------------
        if ($functionName === 'confirmWellbeing') {
            if ($clientId > 0) {
                $upd = $db->prepare("
                    UPDATE call_status
                    SET status = 'completed',
                        summary = 'Wohlbefinden bestätigt.'
                    WHERE client_id = ?
                      AND call_type = ?
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $upd->execute([$clientId, $callType]);
            }

            $results[] = [
                'toolCallId' => $toolCallId,
                'result' => 'Gespeichert. Sage exakt: "Vielen Dank, ich wünsche Ihnen noch einen schönen Tag. Auf Wiederhören!" und rufe sofort endCall auf.'
            ];
        }
    }

    // Antwort sofort an Vapi senden
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');

    $jsonResponse = json_encode(['results' => $results]);

    if (function_exists('fastcgi_finish_request')) {
        echo $jsonResponse;
        session_write_close();
        fastcgi_finish_request();
    } else {
        header("Content-Length: " . strlen($jsonResponse));
        header("Connection: close");
        echo $jsonResponse;
        flush();
    }

    if ($notifyEmergency && $clientId > 0) {
        try {
            notifyEmergencyContacts($db, $clientId, $reason);
            error_log("SUCCESS: Emergency contacts notified in background for client $clientId");
        } catch (Exception $e) {
            error_log("NOTIFICATION ERROR: " . $e->getMessage());
        }
    }

    exit;
}


// ==================================================
// ANRUF STARTEN
// ==================================================

function executeCall(
    $db,
    $clientId,
    $telType,
    $cycle,
    $callType = 'call_1'
) {
    error_log(
        "CALL START [Versuch $cycle]: Client ID $clientId | Typ: $callType | Nummerntyp: $telType"
    );

    $stmt = $db->prepare("
        SELECT
            title,
            firstname,
            lastname,
            tel1,
            tel2,
            call_1,
            call_2,
            call_3,
            medication_1,
            medication_2,
            medication_3
        FROM clients
        WHERE id = ?
          AND status = 'active'
    ");

    $stmt->execute([$clientId]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        error_log("VAPI ERROR: Client ID $clientId nicht in Datenbank gefunden oder inaktiv.");
        return;
    }

    $phone = ($telType === 'tel1')
        ? ($client['tel1'] ?? '')
        : ($client['tel2'] ?? '');

    if (empty($phone)) {
        error_log("VAPI ERROR: Keine Telefonnummer ($telType) für Client ID $clientId vorhanden.");
        if ($telType === 'tel1') {
            escalateCall($db, $clientId, $cycle, 'tel1', $callType);
        }
        return;
    }

    $phone = preg_replace('/[^0-9+]/', '', $phone);
    if (strpos($phone, '0') === 0) {
        $phone = '+49' . substr($phone, 1);
    }

    $titlePrefix = !empty($client['title']) ? trim($client['title']) . ' ' : '';
    $fullName = trim(($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? ''));

    $currentMedication = '';
    switch ($callType) {
        case 'call_2':
            $currentMedication = trim($client['medication_2'] ?? '');
            break;
        case 'call_3':
            $currentMedication = trim($client['medication_3'] ?? '');
            break;
        case 'call_1':
        default:
            $currentMedication = trim($client['medication_1'] ?? '');
            break;
    }

    $hasMedication = !empty($currentMedication);
    $medicationBlock = $hasMedication
        ? "MEDIKATION:\nHinterlegt: \"$currentMedication\". Frage danach nach dem Wohlbefinden und rufe confirmMedication auf."
        : "MEDIKATION:\nKeine. Wenn alles gut ist, rufe confirmWellbeing auf.";

    $systemPrompt = <<<PROMPT
Du bist die telefonische Assistenz der Seniorenbetreuung von Dschuliana Kär.
Sprich extrem kurz, empathisch und professionell.

ABSOLUTE GESETZE:
1. SIEZEN: Verwende immer "Sie" und "Ihnen".
2. KEINE FÜLLWÖRTER: Sage NIEMALS "Warte mal kurz", "Moment mal" oder Ähnliches.
3. NOTRUF: Du bist kein Notruf (eins eins zwei). Bei akut lebensbedrohlichen Symptomen weise ausdrücklich darauf hin, selbst sofort eins eins zwei zu wählen.
4. BEI BESCHWERDEN (Kopfschmerzen, Schmerzen, Schwindel, Unwohlsein, "geht mir nicht gut"):
   - Reagiere empathisch und ruhig.
   - Rufe `reportIncident` zur Dokumentation auf, aber beende das Gespräch dadurch NICHT.
   - Notfallkontakte werden automatisch informiert. Frage NIEMALS, ob sie informiert werden sollen. Teile mit, dass sie informiert wurden.
   - Stelle anschließend gezielte Rückfragen: Beginn und Verlauf, Stärke (z.B. Skala 1-10), Ort/Art der Beschwerden, weitere Symptome und bei Medikamenteneinnahme welches Mittel, wie viel und wann. Stelle die Fragen einzeln und reagiere auf die Antworten; keine starre Checkliste am Stück.
   - Prüfe bei alarmierenden Symptomen, ob unmittelbare Hilfe erforderlich ist und empfehle bei akuten/lebensbedrohlichen Symptomen eins eins zwei.
   - Beende das Gespräch nicht abrupt. Nach Dokumentation und Rückfragen frage, ob noch etwas Wichtiges zu berichten ist. Verabschiede erst angemessen, wenn die Situation geklärt und die nötigen Schritte erfolgt sind.
5. AUFLEGEN: Rufe `endCall` nur nach einem angemessenen Gesprächsabschluss auf. Beschwerden, eine Tool-Antwort oder eine kurze Pause sind KEIN Grund, aufzulegen. Sag nicht automatisch "Auf Wiederhören".

GESPRÄCHSSCHRITTE:
- Wenn Beschwerden genannt werden -> `reportIncident` aufrufen, dann Gespräch mit gezielten Rückfragen fortsetzen.
- Wenn keine Beschwerden ("Mir geht es gut") -> $medicationBlock
PROMPT;

    $silentToolMessages = [
        ['type' => 'request-start', 'content' => ''],
        ['type' => 'request-response-delayed', 'content' => '']
    ];

    $payload = [
        'assistantId' => VAPI_ASSISTANT_ID,
        'phoneNumberId' => VAPI_PHONE_ID,

        'assistantOverrides' => [
            'firstMessage' =>
            "Guten Tag " . $titlePrefix . $fullName
                . ", hier ist die Assistenz von Dschuliana Kär. Ich wollte kurz fragen, ob bei Ihnen alles in Ordnung ist?",

            'transcriber' => [
                'provider' => 'deepgram',
                'model' => 'nova-2',
                'language' => 'de',
                'endpointing' => 150
            ],
            'startSpeakingPlan' => [
                'waitSeconds' => 0.1,
                'smartEndpointingEnabled' => true
            ],
            'responseDelaySeconds' => 0.1,
            'backchannelingEnabled' => false,
            'endCallPhrases' => ["Auf Wiederhören!", "Auf Wiederhören."],
            'endCallFunctionEnabled' => true,

            'model' => [
                'provider' => 'azure-openai',
                'model' => 'gpt-5.4-mini',
                'temperature' => 0.0,
                'maxTokens' => 150,

                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $systemPrompt
                    ]
                ],

                'tools' => [
                    ['type' => 'endCall'],
                    [
                        'type' => 'function',
                        'messages' => $silentToolMessages,
                        'function' => [
                            'name' => 'reportIncident',
                            'description' => 'SOFORT aufrufen bei Kopfschmerzen, Schmerzen, Schwindel oder Unwohlsein.',
                            'parameters' => [
                                'type' => 'object',
                                'properties' => [
                                    'reason' => [
                                        'type' => 'string',
                                        'description' => 'Die genaue Beschwerde.'
                                    ],
                                    'severity' => [
                                        'type' => 'string',
                                        'enum' => ['mild', 'severe'],
                                        'description' => '"severe" bei schweren Notfällen, "mild" bei Kopfschmerzen/Unwohlsein.'
                                    ]
                                ],
                                'required' => ['reason', 'severity']
                            ]
                        ],
                        'async' => false
                    ],
                    [
                        'type' => 'function',
                        'messages' => $silentToolMessages,
                        'function' => [
                            'name' => 'confirmNotifyContacts',
                            'description' => 'Aufrufen nach der Antwort des Klienten zur Notfallkontakt-Frage.',
                            'parameters' => [
                                'type' => 'object',
                                'properties' => [
                                    'notify' => [
                                        'type' => 'boolean',
                                        'description' => 'true bei Ja, false bei Nein.'
                                    ],
                                    'reason' => [
                                        'type' => 'string',
                                        'description' => 'Die Beschwerde.'
                                    ]
                                ],
                                'required' => ['notify', 'reason']
                            ]
                        ],
                        'async' => false
                    ],
                    [
                        'type' => 'function',
                        'messages' => $silentToolMessages,
                        'function' => [
                            'name' => 'confirmMedication',
                            'description' => 'Dokumentiert die Medikation.',
                            'parameters' => [
                                'type' => 'object',
                                'properties' => [
                                    'response' => ['type' => 'string'],
                                    'wellbeing_confirmed' => ['type' => 'boolean']
                                ],
                                'required' => ['response', 'wellbeing_confirmed']
                            ]
                        ],
                        'async' => false
                    ],
                    [
                        'type' => 'function',
                        'messages' => $silentToolMessages,
                        'function' => [
                            'name' => 'confirmWellbeing',
                            'description' => 'Bestätigt das Wohlbefinden ohne Medikation.',
                            'parameters' => [
                                'type' => 'object',
                                'properties' => new stdClass()
                            ]
                        ],
                        'async' => false
                    ]
                ]
            ],

            'variableValues' => [
                'clientId' => (string)$clientId,
                'cycle' => (string)$cycle,
                'telType' => $telType,
                'callType' => $callType
            ]
        ],

        'customer' => ['number' => $phone],
        'metadata' => [
            'clientId' => (string)$clientId,
            'cycle' => (string)$cycle,
            'telType' => $telType,
            'callType' => $callType
        ]
    ];

    $ch = curl_init('https://api.vapi.ai/call/phone');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . VAPI_PRIVATE_KEY,
        'Content-Type: application/json'
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 201) {
        $updateStmt = $db->prepare("
            UPDATE call_status
            SET last_tel_used = ?,
                attempt_cycle = ?,
                status = 'calling'
            WHERE client_id = ?
              AND call_type = ?
              AND status = 'calling'
            ORDER BY id DESC
            LIMIT 1
        ");
        $updateStmt->execute([$telType, $cycle, $clientId, $callType]);
    } else {
        $maskedPhone = substr($phone, 0, 5) . '******' . substr($phone, -2);
        error_log("VAPI CRITICAL ERROR [Client ID: $clientId | Tel: $maskedPhone]: HTTP $httpCode | cURL Err: $curlError | Response: $response");
        escalateCall($db, $clientId, $cycle, $telType, $callType);
    }
}


// ==================================================
// NOTFALL PROTOKOLLIEREN
// ==================================================

function logClientIncident(
    PDO $db,
    int $clientId,
    string $reason
): void {
    $stmt = $db->prepare("
        INSERT INTO client_incidents (
            client_id,
            reason,
            created_at
        )
        VALUES (?, ?, NOW())
    ");

    $stmt->execute([
        $clientId,
        $reason
    ]);
}


// ==================================================
// VAPI ABSCHLUSS-WEBHOOK
// ==================================================

function handleVapiWebhook($db, $data)
{
    $message = $data['message'] ?? [];

    $endedReason = $message['endedReason']
        ?? $message['call']['endedReason']
        ?? '';

    $summary = $message['analysis']['summary'] ?? '';
    $transcript = $message['transcript'] ?? '';

    if (!is_string($transcript)) {
        $transcript = '';
    }

    $metadata = $message['call']['metadata']
        ?? $message['metadata']
        ?? $data['metadata']
        ?? [];

    $metadata = array_merge(
        $message['call']['assistantOverrides']['variableValues'] ?? [],
        $metadata
    );

    $clientId = isset($metadata['clientId']) ? (int)$metadata['clientId'] : null;
    $cycle = isset($metadata['cycle']) ? (int)$metadata['cycle'] : 1;
    $telType = $metadata['telType'] ?? 'tel1';
    $callType = $metadata['callType'] ?? 'call_1';

    if (!$clientId) {
        error_log("VAPI WEBHOOK ERROR: Konnte Client ID nicht auslesen!");
        return;
    }

    $stmt = $db->prepare("
        SELECT
            id,
            status,
            attempt_cycle,
            last_tel_used,
            call_type
        FROM call_status
        WHERE client_id = ?
          AND call_type = ?
          AND attempt_cycle = ?
          AND last_tel_used = ?
          AND status = 'calling'
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([
        $clientId,
        $callType,
        $cycle,
        $telType
    ]);

    $state = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$state
        || $state['status'] !== 'calling'
        || (int)$state['attempt_cycle'] !== $cycle
        || $state['last_tel_used'] !== $telType
        || $state['call_type'] !== $callType
    ) {
        error_log(
            "VAPI WEBHOOK IGNORIERT: Client $clientId, Zyklus $cycle, $telType, Status/Versuch nicht mehr aktuell."
        );
        return;
    }

    $failedReasons = [
        'customer-did-not-answer',
        'voicemail',
        'phone-call-provider-closed-call',
        'pipeline-error-twilio-execution-failed'
    ];

    $isVoicemail = false;
    $voicemailKeywords = [
        'voicemail',
        'anrufbeantworter',
        'sprachbox',
        'piepton'
    ];

    $isUnreachableAnnouncement = (bool)preg_match(
        '/(?:^|[\s.!?])die angerufene person ist nicht erreichbar[.!?]?/iu',
        $transcript
    );

    $conversationMessages = $message['artifact']['messages']
        ?? $message['messages']
        ?? [];

    if (!$isUnreachableAnnouncement && is_array($conversationMessages)) {
        foreach ($conversationMessages as $entry) {
            if (!is_array($entry) || ($entry['role'] ?? '') !== 'user') {
                continue;
            }

            $spoken = trim((string)($entry['message'] ?? $entry['content'] ?? ''));

            if (preg_match('/^die angerufene person ist nicht erreichbar[.!?]?$/iu', $spoken)) {
                $isUnreachableAnnouncement = true;
                break;
            }
        }
    }

    foreach ($voicemailKeywords as $keyword) {
        if (
            stripos($summary, $keyword) !== false
            || stripos($transcript, $keyword) !== false
        ) {
            $isVoicemail = true;
            break;
        }
    }

    if (
        in_array($endedReason, $failedReasons, true)
        || $isVoicemail
        || $isUnreachableAnnouncement
    ) {
        error_log(
            "VAPI INFO: Anruf nicht erreicht ($endedReason). Eskalation für Client ID $clientId ($telType, Cycle $cycle)..."
        );

        escalateCall($db, $clientId, $cycle, $telType, $callType);
        return;
    }

    error_log(
        "VAPI UNKLARES GESPRÄCHSERGEBNIS: Client $clientId, endedReason=$endedReason. Keine automatische Nichterreichbarkeitseskalation."
    );

    $stmt = $db->prepare("
        UPDATE call_status
        SET status = 'review_required',
            summary = ?
        WHERE id = ?
          AND status = 'calling'
    ");

    $stmt->execute([
        "Gesprächsausgang unklar: " . $summary,
        $state['id']
    ]);
}


// ==================================================
// ESKALATION: TEL1 -> TEL2
// ==================================================

function escalateCall(
    $db,
    $clientId,
    $cycle,
    $telType,
    $callType = 'call_1'
) {
    error_log(
        "ESKALATION AUFGERUFEN: Client=$clientId | Cycle=$cycle | TelType=$telType | CallType=$callType"
    );

    $stmt = $db->prepare("
        SELECT
            id,
            status,
            attempt_cycle,
            last_tel_used,
            call_type
        FROM call_status
        WHERE client_id = ?
          AND call_type = ?
          AND attempt_cycle = ?
          AND last_tel_used = ?
          AND status = 'calling'
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([
        $clientId,
        $callType,
        $cycle,
        $telType
    ]);

    $state = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$state
        || $state['status'] !== 'calling'
        || (int)$state['attempt_cycle'] !== (int)$cycle
        || $state['last_tel_used'] !== $telType
        || $state['call_type'] !== $callType
    ) {
        error_log("ESKALATION ABGEBROCHEN: Vorgang nicht mehr aktuell für Client $clientId.");
        return;
    }

    $stmt = $db->prepare("
        SELECT
            title,
            firstname,
            lastname,
            tel1,
            tel2
        FROM clients
        WHERE id = ?
    ");

    $stmt->execute([$clientId]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        return;
    }

    if ($telType === 'tel1') {
        if (!empty($client['tel2'])) {
            $lockStmt = $db->prepare("
                UPDATE call_status
                SET last_tel_used = 'tel2'
                WHERE id = ?
                  AND status = 'calling'
                  AND attempt_cycle = ?
                  AND last_tel_used = 'tel1'
                  AND call_type = ?
            ");

            $lockStmt->execute([
                $state['id'],
                $cycle,
                $callType
            ]);

            if ($lockStmt->rowCount() === 1) {
                error_log("ESKALATION: Wechsel von tel1 zu tel2 für Client ID $clientId (Cycle $cycle)");
                executeCall($db, $clientId, 'tel2', $cycle, $callType);
            }
        } else {
            handleFailedCycle($db, $clientId, $cycle, $callType);
        }
    } elseif ($telType === 'tel2') {
        handleFailedCycle($db, $clientId, $cycle, $callType);
    }
}


// ==================================================
// ZYKLUS FEHLGESCHLAGEN
// ==================================================

function handleFailedCycle(
    $db,
    $clientId,
    $cycle,
    $callType
) {
    if ((int)$cycle === 1) {
        $stmt = $db->prepare("
            UPDATE call_status
            SET status = 'retry_scheduled',
                attempt_cycle = 2,
                scheduled_time = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
            WHERE client_id = ?
              AND status = 'calling'
              AND attempt_cycle = 1
              AND call_type = ?
            ORDER BY id DESC
            LIMIT 1
        ");

        $stmt->execute([$clientId, $callType]);

        if ($stmt->rowCount() === 1) {
            error_log("RETRY SCHEDULED: Klient ID $clientId für Retry (Versuch 2 in 15 Min) vorgemerkt.");
        }
    } else {
        $stmt = $db->prepare("
            UPDATE call_status
            SET status = 'failed',
                summary = ?
            WHERE client_id = ?
              AND status = 'calling'
              AND attempt_cycle = 2
              AND call_type = ?
            ORDER BY id DESC
            LIMIT 1
        ");

        $stmt->execute([
            'Niemand erreicht nach 2 Zyklen (tel1 & tel2).',
            $clientId,
            $callType
        ]);

        if ($stmt->rowCount() === 1) {
            notifyEmergencyContacts($db, $clientId, null);
            error_log("CALL FAILED: Klient ID $clientId nach 2 Zyklen endgültig nicht erreicht. Notfallkontakte EINMALIG benachrichtigt.");
        }
    }
}


// ==================================================
// NOTFALLKONTAKTE BENACHRICHTIGEN
// ==================================================

function notifyEmergencyContacts(
    PDO $db,
    int $clientId,
    ?string $customReason = null
): void {
    if ($clientId <= 0) {
        return;
    }

    $stmt = $db->prepare("
        SELECT
            lastname,
            firstname,
            title,
            sms_status
        FROM clients
        WHERE id = ?
    ");

    $stmt->execute([$clientId]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        return;
    }

    $clientName = trim(
        ($client['title'] ?? '') . ' ' . $client['firstname'] . ' ' . $client['lastname']
    );

    $smsEnabled = !empty($client['sms_status']);

    $stmtContacts = $db->prepare("
        SELECT
            lastname,
            firstname,
            email,
            tel1
        FROM contacts
        WHERE client_id = ?
    ");

    $stmtContacts->execute([$clientId]);
    $contacts = $stmtContacts->fetchAll(PDO::FETCH_ASSOC);

    if (empty($contacts)) {
        return;
    }

    $subject = "NOTFALL-ALARM: $clientName benötigt Hilfe!";

    $messageText = $customReason
        ? "giulianaCARE Warnung: $clientName hat im Telefonat angegeben, dass es ihm/ihr nicht gut geht.\n\nSymptome/Grund: $customReason\n\nBitte werden Sie umgehend aktiv!"
        : "giulianaCARE Warnung: $clientName konnte nach automatischen Anrufversuchen nicht erreicht werden. Bitte werden Sie umgehend aktiv!";

    foreach ($contacts as $contact) {
        if (!empty($contact['email'])) {
            $headers = [
                'From' => 'info@giuliana-care.de',
                'Reply-To' => 'info@giuliana-care.de',
                'Content-Type' => 'text/plain; charset=UTF-8',
                'X-Mailer' => 'PHP/' . phpversion()
            ];

            mail($contact['email'], $subject, $messageText, $headers);
        }

        if ($smsEnabled && !empty($contact['tel1'])) {
            sendSmsNotification($contact['tel1'], $messageText);
        }
    }
}


// ==================================================
// SMS BENACHRICHTIGUNG
// ==================================================

function sendSmsNotification(
    string $phoneNumber,
    string $message
): void {
    if (
        !defined('TWILIO_ACCOUNT_SID')
        || !defined('TWILIO_AUTH_TOKEN')
        || !defined('TWILIO_PHONE_NUMBER')
    ) {
        return;
    }

    $url = "https://api.twilio.com/2010-04-01/Accounts/" . TWILIO_ACCOUNT_SID . "/Messages.json";

    $postData = [
        'From' => TWILIO_PHONE_NUMBER,
        'To' => $phoneNumber,
        'Body' => $message
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
    curl_setopt($ch, CURLOPT_USERPWD, TWILIO_ACCOUNT_SID . ':' . TWILIO_AUTH_TOKEN);
    curl_exec($ch);
    curl_close($ch);
}


// ==================================================
// ANRUFSTATUS INITIALISIEREN
// ==================================================

function initializeCallStatus(
    $db,
    $clientId,
    $callType = 'call_1'
) {
    $column = [
        'call_1' => 'medication_1',
        'call_2' => 'medication_2',
        'call_3' => 'medication_3'
    ][$callType] ?? 'medication_1';

    $stmt = $db->prepare("
        SELECT $column
        FROM clients
        WHERE id = ?
    ");

    $stmt->execute([$clientId]);

    $medicationRequired = trim((string)$stmt->fetchColumn()) !== '' ? 1 : 0;

    $stmt = $db->prepare("
        INSERT INTO call_status (
            client_id,
            attempt_cycle,
            last_tel_used,
            call_type,
            status,
            scheduled_time,
            medication_required,
            medication_checked,
            medication_response
        )
        VALUES (
            ?,
            1,
            'tel1',
            ?,
            'calling',
            NOW(),
            ?,
            0,
            NULL
        )
        ON DUPLICATE KEY UPDATE
            status = 'calling',
            attempt_cycle = 1,
            last_tel_used = 'tel1',
            call_type = ?,
            scheduled_time = NOW(),
            medication_required = ?,
            medication_checked = 0,
            medication_response = NULL
    ");

    $stmt->execute([
        $clientId,
        $callType,
        $medicationRequired,
        $callType,
        $medicationRequired
    ]);
}


// ==================================================
// STATUS AKTUALISIEREN
// ==================================================

function updateCallStatus(
    $db,
    $clientId,
    $status,
    $summary
) {
    $stmt = $db->prepare("
        UPDATE call_status
        SET status = ?,
            summary = ?
        WHERE client_id = ?
    ");

    $stmt->execute([
        $status,
        $summary,
        $clientId
    ]);
}


// ==================================================
// DIREKTER TESTANRUF
// ==================================================

function executeDirectTestCall($phone)
{
    $systemPrompt = "Du bist ein freundlicher Test-Assistent. Sieze den Angerufenen, verabschiede dich höflich mit 'Auf Wiederhören!' und rufe sofort endCall auf.";

    $payload = [
        'assistantId' => VAPI_ASSISTANT_ID,
        'phoneNumberId' => VAPI_PHONE_ID,

        'assistantOverrides' => [
            'firstMessage' => "Guten Tag! Dies ist ein Testanruf.",
            'transcriber' => [
                'provider' => 'deepgram',
                'model' => 'nova-2',
                'language' => 'de',
                'endpointing' => 150
            ],
            'startSpeakingPlan' => [
                'waitSeconds' => 0.1,
                'smartEndpointingEnabled' => true
            ],
            'responseDelaySeconds' => 0.1,
            'backchannelingEnabled' => false,
            'endCallPhrases' => ["Auf Wiederhören!", "Auf Wiederhören."],
            'endCallFunctionEnabled' => true,

            'model' => [
                'provider' => 'azure-openai',
                'model' => 'gpt-5.4-mini',
                'maxTokens' => 150,

                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $systemPrompt
                    ]
                ],
                'tools' => [
                    ['type' => 'endCall']
                ]
            ]
        ],

        'customer' => [
            'number' => $phone
        ]
    ];

    $ch = curl_init('https://api.vapi.ai/call/phone');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . VAPI_PRIVATE_KEY,
        'Content-Type: application/json'
    ]);

    curl_exec($ch);
    curl_close($ch);
}
