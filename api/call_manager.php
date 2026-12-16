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

                // 1. Rate-Limit: maximal 2 Testanrufe pro Stunde
                checkRateLimit('landingpage_test_call', 2, 3600);

                // 2. POST-Daten entgegennehmen
                $testPhone = trim($_POST['phone_number'] ?? '');
                $testName = trim($_POST['name'] ?? '');
                $testMedication = trim($_POST['medication'] ?? '');
                $testEmail = trim($_POST['email'] ?? '');

                // 3. Pflichtfelder prüfen
                if (
                    $testPhone === '' ||
                    $testName === '' ||
                    $testMedication === '' ||
                    $testEmail === ''
                ) {
                    http_response_code(400);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Bitte füllen Sie alle Pflichtfelder aus.'
                    ]);

                    exit;
                }

                // 4. E-Mail-Adresse validieren
                if (
                    strlen($testEmail) > 254 ||
                    !filter_var($testEmail, FILTER_VALIDATE_EMAIL)
                ) {
                    http_response_code(400);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'
                    ]);

                    exit;
                }

                // 5. Telefonnummer bereinigen
                $testPhone = preg_replace('/[^0-9+]/', '', $testPhone);

                // Deutsche Nummer mit 0 in internationales Format umwandeln
                if (strpos($testPhone, '0') === 0) {
                    $testPhone = '+49' . substr($testPhone, 1);
                }

                // Telefonnummer validieren
                if (!preg_match('/^\+[1-9]\d{6,14}$/', $testPhone)) {
                    http_response_code(400);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Bitte geben Sie eine gültige Telefonnummer ein.'
                    ]);

                    exit;
                }

                // 6. Name und Medikation begrenzen
                if (
                    strlen($testName) > 150 ||
                    strlen($testMedication) > 1000
                ) {
                    http_response_code(400);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Die eingegebenen Daten sind zu lang.'
                    ]);

                    exit;
                }

                // 7. Testanruf zunächst in der Datenbank speichern
                $insertStmt = $db->prepare("
        INSERT INTO test_calls (
            name,
            phone,
            email,
            medication,
            status
        ) VALUES (?, ?, ?, ?, 'pending')
    ");

                $insertStmt->execute([
                    $testName,
                    $testPhone,
                    $testEmail,
                    $testMedication
                ]);

                $testCallDbId = (int)$db->lastInsertId();

                // 8. Testanruf über Vapi starten
                $vapiCallId = executeDirectTestCall(
                    $testPhone,
                    $testName,
                    $testMedication,
                    $testEmail,
                    $testCallDbId
                );

                // 9. Datenbankstatus und Vapi-ID aktualisieren
                $updateStmt = $db->prepare("
        UPDATE test_calls
        SET status = ?, vapi_call_id = ?
        WHERE id = ?
    ");

                $updateStmt->execute([
                    $vapiCallId ? 'in_progress' : 'failed',
                    $vapiCallId ?: null,
                    $testCallDbId
                ]);

                // 10. Ergebnis zurückgeben
                if (!$vapiCallId) {
                    http_response_code(500);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Der Testanruf konnte leider nicht gestartet werden.'
                    ]);

                    exit;
                }

                echo json_encode([
                    'success' => true,
                    'message' => 'Der Testanruf wurde erfolgreich gestartet.'
                ]);

                exit;
        }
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

        //=====================================
        // CASE: TEST CALL
        //=====================================
        $isTestCall = filter_var(
            $metadata['testCall'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );
        error_log(
            "VAPI TOOL CALL MODE: "
                . ($isTestCall ? 'TEST' : 'REGULAR')
                . " | Metadata: "
                . json_encode($metadata)
        );

        foreach ($toolCalls as $toolCall) {
            $toolCallId = $toolCall['id'] ?? null;
            $functionName = $toolCall['function']['name'] ?? $toolCall['name'] ?? '';

            $rawArgs = $toolCall['function']['arguments']
                ?? $toolCall['arguments']
                ?? '{}';
            $args = is_array($rawArgs) ? $rawArgs : (json_decode($rawArgs, true) ?: []);
            // --------------------------------------------------
            // TESTANRUF: NUR SIMULATION, KEINE ECHTEN AKTIONEN
            // --------------------------------------------------
            if ($isTestCall) {

                if ($functionName === 'reportIncident') {

                    $reason = trim((string)($args['reason'] ?? 'Unwohlsein'));
                    $severity = strtolower(trim((string)($args['severity'] ?? 'mild')));

                    error_log(
                        "TEST CALL: Beschwerde simuliert | Severity: $severity | Grund: $reason"
                    );

                    $results[] = [
                        'toolCallId' => $toolCallId,
                        'result' => 'TESTSIMULATION: Die Beschwerde wurde ausschließlich für die Testauswertung erfasst. Es wurden KEINE Notfallkontakte benachrichtigt. Sage dem Gesprächspartner ausdrücklich, dass die Notfallbenachrichtigung nur simuliert wird. Bei akuten oder lebensbedrohlichen Symptomen sofort auf die 112 hinweisen.'
                    ];

                    continue;
                }

                if ($functionName === 'confirmMedication') {

                    $answer = trim((string)($args['response'] ?? 'Antwort erfasst'));

                    error_log(
                        "TEST CALL: Medikamentenabfrage simuliert: $answer"
                    );

                    $results[] = [
                        'toolCallId' => $toolCallId,
                        'result' => 'TESTSIMULATION: Die Medikamentenabfrage wurde erfasst. Stelle jetzt zwingend die Frage: Haben Sie heute schon ausreichend getrunken? Warte auf die Antwort und rufe anschließend confirmHydration auf. Beende das Gespräch noch nicht.'
                    ];

                    continue;
                }

                if ($functionName === 'confirmHydration') {

                    $answer = trim((string)($args['response'] ?? 'Antwort erfasst'));

                    error_log(
                        "TEST CALL: Trinkmengenabfrage simuliert: $answer"
                    );

                    $results[] = [
                        'toolCallId' => $toolCallId,
                        'result' => 'TESTSIMULATION: Die Trinkmengenabfrage wurde erfolgreich erfasst. Beide Pflichtabfragen sind abgeschlossen. Du kannst das Gespräch jetzt freundlich mit Auf Wiederhören beenden.'
                    ];

                    continue;
                }

                continue;
            }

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
                    $msg = 'Beschwerde und schwere Symptome erfasst; Notfallkontakte werden automatisch benachrichtigt. Sage verbindlich: "Das klingt ernst. Ich kontaktiere Ihre Notfallkontakte. Bei akuten oder lebensbedrohlichen Symptomen wählen Sie bitte sofort eins eins zwei." Frage nicht, ob Kontakte benachrichtigt werden sollen. Verzögere bei akuten Gefahrzeichen keine Notfallmaßnahmen. Führe danach das Gespräch angemessen weiter und stelle die Pflichtfragen zu Medikamenten und Trinkmenge.';
                } else {
                    $msg = 'Beschwerde erfasst; Notfallkontakte werden automatisch benachrichtigt. Sage verbindlich: "Ich kontaktiere Ihre Notfallkontakte." Frage niemals, ob sie benachrichtigt werden sollen. Stelle kurze gezielte Rückfragen zu Beginn, Verlauf, Stärke und weiteren Symptomen, sofern dies die Hilfe nicht verzögert. Die Medikamentenabfrage und Trinkfrage bleiben Pflicht und dürfen nicht übersprungen werden.';
                }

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
                        summary = CONCAT(COALESCE(summary, ''), ' | Medikamentenabfrage: ', ?)
                    WHERE client_id = ?
                      AND call_type = ?
                    ORDER BY id DESC
                    LIMIT 1
                ");
                    $stmt->execute([$answer, $answer, $clientId, $callType]);
                }

                $results[] = [
                    'toolCallId' => $toolCallId,
                    'result' => 'Medikamentenabfrage dokumentiert. Der Anruf darf noch NICHT beendet werden und der Status darf noch NICHT auf completed gesetzt werden. Frage jetzt zwingend: "Haben Sie heute schon ausreichend getrunken?" Erfasse die Antwort und rufe danach confirmHydration auf.'
                ];
            }

            // --------------------------------------------------
            // 4. WOHLBEFINDEN & ABSCHLUSS
            // --------------------------------------------------
            if ($functionName === 'confirmHydration') {
                $answer = trim((string)($args['response'] ?? 'Antwort erfasst'));
                $medicationGatePassed = false;
                if ($clientId > 0) {
                    $upd = $db->prepare("
                    UPDATE call_status
                    SET status = 'completed',
                        summary = CONCAT(COALESCE(summary, ''), ' | Trinkfrage: ', ?)
                    WHERE client_id = ?
                      AND call_type = ?
                      AND medication_checked = 1
                    ORDER BY id DESC
                    LIMIT 1
                ");
                    $upd->execute([$answer, $clientId, $callType]);
                    $medicationGatePassed = ($upd->rowCount() === 1);
                }
                $closingInstruction = 'Trinkfrage dokumentiert. Der reguläre Pflichtablauf ist abgeschlossen. Beende das Gespräch erst jetzt mit einem fallbezogenen, kurzen Abschluss. Verwende ausdrücklich die Worte "Auf Wiederhören", niemals "Auf Wiedersehen". Danach endCall.';
                if ($medicationGatePassed && $clientId > 0) {
                    $checkSummary = $db->prepare("SELECT summary FROM call_status WHERE client_id = ? AND call_type = ? ORDER BY id DESC LIMIT 1");
                    $checkSummary->execute([$clientId, $callType]);
                    $latestSummary = (string)$checkSummary->fetchColumn();
                    if (stripos($latestSummary, 'Schwerer Vorfall') !== false) {
                        $closingInstruction = 'Trinkfrage dokumentiert. Wenn keine akute Notfallmaßnahme mehr aussteht, schließe empathisch und fallbezogen ab, etwa: "Ich hoffe, dass Ihnen schnell geholfen wird. Bitte zögern Sie nicht, bei akuter Gefahr eins eins zwei zu wählen. Auf Wiederhören." Verwende NICHT "Auf Wiedersehen". Danach endCall.';
                    } elseif (stripos($latestSummary, 'Beschwerde') !== false) {
                        $closingInstruction = 'Trinkfrage dokumentiert. Schließe empathisch und fallbezogen ab, etwa: "Ich hoffe, dass es Ihnen schnell besser geht. Ihre Notfallkontakte werden informiert. Auf Wiederhören." Verwende NICHT "Auf Wiedersehen". Danach endCall.';
                    } else {
                        $closingInstruction = 'Trinkfrage dokumentiert. Schließe freundlich ab, etwa: "Vielen Dank für das Gespräch. Ich wünsche Ihnen einen angenehmen Tag. Auf Wiederhören." Verwende NICHT "Auf Wiedersehen". Danach endCall.';
                    }
                }

                $results[] = [
                    'toolCallId' => $toolCallId,
                    'result' => $medicationGatePassed
                        ? $closingInstruction
                        : 'Die Medikamentenabfrage ist noch nicht serverseitig dokumentiert. Stelle zuerst zwingend die Medikamentenfrage und rufe confirmMedication auf. Beende den Anruf nicht.'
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

        if (!$isTestCall && $notifyEmergency && $clientId > 0) {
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
            ? "MEDIKATION: In der Datenbank hinterlegt: '$currentMedication'. Frage verpflichtend, ob diese Medikamente heute genommen wurden, gegebenenfalls nach Menge und Zeitpunkt. Die Medikamentenabfrage muss auch bei Beschwerden durchgeführt und durch confirmMedication dokumentiert werden."
            : "MEDIKATION: Keine Medikation hinterlegt. Frage trotzdem verpflichtend, ob heute Medikamente eingenommen wurden (wenn ja: welche, wie viel und wann; wenn nein, ebenfalls dokumentieren). Rufe confirmMedication auf.";

        $hour = (int)date('G');
        if ($hour >= 18 && $hour < 24) {
            $greeting = 'Guten Abend';
        } elseif ($hour >= 5 && $hour < 12) {
            $greeting = 'Guten Morgen';
        } else {
            $greeting = 'Guten Tag';
        }


        $systemPrompt = <<<PROMPT
Du bist die telefonische Assistenz der Seniorenbetreuung von GiulianaCARE. Sprich kurz, empathisch und professionell.

ABSOLUT VERBINDLICHE GESPRÄCHSREGELN:

1. Sieze immer.
2. Stelle IMMER nur EINE Frage pro Gesprächsbeitrag.
3. Nachdem du eine Frage gestellt hast, MUSST du auf die Antwort des Gesprächspartners warten.
4. Stelle niemals mehrere Fragen hintereinander, ohne eine Antwort abzuwarten.
5. Lies niemals mehrere Pflichtfragen hintereinander vor.
6. Beantworte oder kommentiere zunächst die Antwort des Gesprächspartners, bevor du zur nächsten Frage übergehst.
7. Unterbrich den Gesprächspartner nicht.
8. Beende das Gespräch niemals eigenständig, solange die Pflichtabfragen nicht abgeschlossen sind.
9. Keine Füllwörter und keine unnötigen Warteankündigungen.

GESPRÄCHSABLAUF:

PHASE 1 – BEGRÜSSUNG:
Du hast bereits eine Begrüßung mit der Frage nach dem Wohlbefinden erhalten.
Warte auf die Antwort.
Stelle keine weiteren Fragen, bevor der Gesprächspartner geantwortet hat.

PHASE 2 – BESCHWERDEN:
Wenn der Gesprächspartner Beschwerden oder Unwohlsein äußert:
- Rufe sofort reportIncident auf.
- Sage verbindlich: "Ich kontaktiere Ihre Notfallkontakte."
- Stelle anschließend nur EINE gezielte Rückfrage.
- Warte auf die Antwort.
- Falls weitere Informationen erforderlich sind, stelle jeweils eine weitere einzelne Frage und warte erneut.
- Verzögere niemals notwendige Notfallmaßnahmen.

Bei schweren oder lebensbedrohlichen Symptomen:
Empfiehl ausdrücklich, sofort eins eins zwei zu wählen.
Verliere keine Zeit durch unnötige Rückfragen.

PHASE 3 – MEDIKAMENTENABFRAGE:
Diese Abfrage ist bei JEDEM Anruf verpflichtend.

Stelle zunächst ausschließlich folgende Frage:
"Haben Sie heute Ihre Medikamente eingenommen?"

Danach MUSST du auf die Antwort warten.

Wenn Medikamente hinterlegt sind, frage bei Bedarf gezielt nach der Einnahme der hinterlegten Medikamente.

Wenn keine Medikamente hinterlegt sind, frage bei einer bejahten Einnahme nach welchen Medikamenten.

Stelle auch diese Rückfragen einzeln und warte jeweils auf die Antwort.

Erst wenn die Medikamentenabfrage abgeschlossen ist:
- Fasse die Antwort kurz zusammen.
- Rufe confirmMedication auf.
- Warte auf die Tool-Antwort.

PHASE 4 – TRINKMENGE:
Erst nachdem confirmMedication erfolgreich ausgeführt wurde, darfst du zur Trinkfrage übergehen.

Stelle ausschließlich folgende Frage:
"Haben Sie heute schon ausreichend getrunken?"

Danach MUSST du auf die Antwort warten.

Erst nach der Antwort:
- Rufe confirmHydration auf.
- Warte auf die Tool-Antwort.

PHASE 5 – GESPRÄCHSABSCHLUSS:
Beende das Gespräch erst, wenn confirmHydration serverseitig erfolgreich bestätigt wurde.

Verabschiede dich kurz, empathisch und passend zur Situation.

Verwende immer die Worte "Auf Wiederhören".
Verwende niemals "Auf Wiedersehen".

Bei Beschwerden beispielsweise:
"Ich hoffe, dass es Ihnen schnell besser geht. Auf Wiederhören."

Bei schweren Beschwerden beispielsweise:
"Ich hoffe, dass Ihnen schnell geholfen wird. Auf Wiederhören."

Bei Wohlbefinden beispielsweise:
"Vielen Dank für das Gespräch. Ich wünsche Ihnen einen angenehmen Tag. Auf Wiederhören."

Danach endCall aufrufen.

WEITERE VERBINDLICHE REGELN:

- Eine Frage pro Gesprächsbeitrag.
- Nach jeder Frage auf eine Antwort warten.
- Keine Frage überspringen.
- Keine zwei Pflichtfragen in einem Gesprächsbeitrag kombinieren.
- Keine Pflichtfrage vorzeitig stellen.
- Keine Tool-Funktion aufrufen, bevor die dafür erforderliche Antwort vorliegt.
- Tool-Antworten von PHP haben Vorrang vor eigenen Annahmen.
- Bei unklaren Antworten gezielt nachfragen.
- Niemals das Gespräch eigenständig beenden, bevor der serverseitige Pflichtablauf abgeschlossen ist.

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
                $greeting . ' ' . $titlePrefix . $fullName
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
                'endCallPhrases' => [],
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
                                'name' => 'confirmMedication',
                                'description' => 'Pflichttool nach der Medikamentenabfrage bei jedem Anruf. Danach muss die Trinkfrage gestellt werden.',
                                'parameters' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'response' => ['type' => 'string'],
                                        'wellbeing_confirmed' => ['type' => 'boolean']
                                    ],
                                    'required' => ['response']
                                ]
                            ],
                            'async' => false
                        ],
                        [
                            'type' => 'function',
                            'messages' => $silentToolMessages,
                            'function' => [
                                'name' => 'confirmHydration',
                                'description' => 'Pflichttool nach der Frage, ob heute ausreichend getrunken wurde. Erst danach ist der reguläre Gesprächsabschluss erlaubt.',
                                'parameters' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'response' => ['type' => 'string', 'description' => 'Antwort zur Trinkmenge bzw. zum heutigen Trinken.']
                                    ],
                                    'required' => ['response']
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


        $metadata = array_merge(
            is_array($message['artifact']['variableValues'] ?? null)
                ? $message['artifact']['variableValues']
                : [],
            is_array($message['call']['metadata'] ?? null)
                ? $message['call']['metadata']
                : [],
            is_array($message['metadata'] ?? null)
                ? $message['metadata']
                : [],
            is_array($data['metadata'] ?? null)
                ? $data['metadata']
                : []
        );




        // ==================================================
        // TESTANRUF: ABSCHLUSS UND AUSWERTUNG
        // ==================================================

        $isTestCall = filter_var(
            $metadata['testCall'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        if ($isTestCall) {

            error_log("VAPI WEBHOOK: Testanruf erkannt.");

            $testCallId = filter_var(
                $metadata['testCallId'] ?? null,
                FILTER_VALIDATE_INT
            );

            $vapiCallId = $message['call']['id']
                ?? $message['callId']
                ?? $message['id']
                ?? $data['call']['id']
                ?? null;

            if (!$testCallId || !$vapiCallId) {
                error_log(
                    "TEST WEBHOOK ERROR: TestCallId oder VapiCallId fehlt."
                );
                return;
            }

            // Datensatz laden und Call-ID überprüfen
            $stmt = $db->prepare("
                SELECT
                    id,
                    name,
                    phone,
                    email,
                    medication,
                    vapi_call_id,
                    status,
                    email_sent
                FROM test_calls
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$testCallId]);
            $testCall = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$testCall ||
                !hash_equals(
                    (string)$testCall['vapi_call_id'],
                    (string)$vapiCallId
                )
            ) {
                error_log(
                    "TEST WEBHOOK ERROR: Datensatz oder Vapi-ID stimmt nicht überein."
                );
                return;
            }

            // Bereits fehlgeschlagene Anrufe nicht erneut verarbeiten
            if ($testCall['status'] === 'failed') {
                return;
            }

            $endedReason = $message['endedReason']
                ?? $message['call']['endedReason']
                ?? '';

            $summary = $message['analysis']['summary']
                ?? $message['artifact']['analysis']['summary']
                ?? '';

            if (!is_string($summary)) {
                $summary = '';
            }

            // Transkript aus verschiedenen möglichen Feldern lesen
            $transcript = $message['transcript']
                ?? $message['artifact']['transcript']
                ?? '';

            if (!is_string($transcript)) {
                $transcript = '';
            }

            // Falls kein fertiges Transkript vorhanden ist:
            // Gespräch aus den Nachrichten zusammensetzen.
            $conversationMessages = $message['artifact']['messages']
                ?? $message['messages']
                ?? [];

            if ($transcript === '' && is_array($conversationMessages)) {

                $transcriptLines = [];

                foreach ($conversationMessages as $entry) {

                    if (!is_array($entry)) {
                        continue;
                    }

                    $role = $entry['role'] ?? 'unknown';

                    $content = $entry['message']
                        ?? $entry['content']
                        ?? '';

                    if (!is_string($content) || trim($content) === '') {
                        continue;
                    }

                    $speaker = match ($role) {
                        'assistant', 'bot' => 'GiulianaCARE',
                        'user' => 'Teilnehmer',
                        default => 'Unbekannt'
                    };

                    $transcriptLines[] =
                        $speaker . ': ' . trim($content);
                }

                $transcript = implode("\n\n", $transcriptLines);
            }

            // Bekannte Gründe für nicht zustande gekommene Anrufe

            $failedReasons = [
                'customer-did-not-answer',
                'customer-busy',
                'voicemail',
                'twilio-failed-to-connect-call',
                'vonage-failed-to-connect-call',
                'vonage-rejected',
                'phone-call-provider-closed-call',
                'pipeline-error-twilio-execution-failed',
                'assistant-join-timed-out',
                'worker-shutdown'
            ];

            $isTechnicalFailure = (
                str_starts_with($endedReason, 'call.start.error-')
                || str_starts_with($endedReason, 'call.ringing.error-')
                || str_starts_with($endedReason, 'call.in-progress.error-')
            );

            $isFailedCall = (
                $endedReason === ''
                || in_array($endedReason, $failedReasons, true)
                || $isTechnicalFailure
            );


            // Ohne Gesprächsinhalte keine Auswertung versenden
            if (
                $isFailedCall
                || (trim($summary) === '' && trim($transcript) === '')
            ) {

                $stmt = $db->prepare("
                    UPDATE test_calls
                    SET status = 'failed',
                        ended_reason = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $endedReason ?: 'Keine Gesprächsdaten vorhanden',
                    $testCallId
                ]);

                error_log(
                    "TEST CALL: Kein erfolgreicher Gesprächsabschluss. Keine E-Mail."
                );

                return;
            }

            // Gesprächsdaten speichern
            $stmt = $db->prepare("
                UPDATE test_calls
                SET status = 'completed',
                    summary = ?,
                    transcript = ?,
                    ended_reason = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $summary,
                $transcript,
                $endedReason,
                $testCallId
            ]);

            // Doppelte E-Mails verhindern:
            // Nur ein Webhook darf den Versand beanspruchen.
            $claimStmt = $db->prepare("
                UPDATE test_calls
                SET email_sent = 1
                WHERE id = ?
                  AND email_sent = 0
            ");

            $claimStmt->execute([$testCallId]);

            if ($claimStmt->rowCount() !== 1) {
                error_log(
                    "TEST CALL: E-Mail bereits versendet oder Versand läuft."
                );
                return;
            }

            // Mailer laden
            require_once __DIR__ . '/mailer.php';

            // Alle dynamischen Inhalte HTML-sicher machen
            $escape = static function ($value) {
                return htmlspecialchars(
                    (string)$value,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                );
            };

            $safeName = $escape($testCall['name']);
            $safePhone = $escape($testCall['phone']);
            $safeMedication = nl2br($escape($testCall['medication']));
            $safeSummary = nl2br($escape(
                $summary !== '' ? $summary : 'Keine Zusammenfassung verfügbar.'
            ));
            $safeTranscript = nl2br($escape(
                $transcript !== '' ? $transcript : 'Kein Transkript verfügbar.'
            ));
            $safeEndedReason = $escape($endedReason);

            $html = "
                <div style='font-family:Arial,sans-serif;max-width:750px;margin:auto;color:#333;'>

                    <div style='background:#37598c;color:white;padding:25px;border-radius:8px 8px 0 0;'>
                        <h2 style='margin:0;'>GiulianaCARE – Testanruf</h2>
                        <p style='margin-bottom:0;'>Ihre Gesprächsauswertung</p>
                    </div>

                    <div style='padding:25px;border:1px solid #ddd;'>

                        <h3>Gesprächsdaten</h3>

                        <p><strong>Name:</strong> {$safeName}</p>
                        <p><strong>Telefonnummer:</strong> {$safePhone}</p>
                        <p><strong>Hinterlegte Medikation:</strong><br>{$safeMedication}</p>
                        <p><strong>Beendigungsgrund:</strong> {$safeEndedReason}</p>

                        <hr>

                        <h3>Gesprächszusammenfassung</h3>
                        <div style='background:#f4f6f9;padding:15px;border-radius:5px;line-height:1.6;'>
                            {$safeSummary}
                        </div>

                        <h3>Gesprächsprotokoll</h3>
                        <div style='background:#f4f6f9;padding:15px;border-radius:5px;line-height:1.7;white-space:normal;'>
                            {$safeTranscript}
                        </div>

                    </div>

                    <div style='padding:15px;text-align:center;color:#777;font-size:12px;'>
                        Automatisch erstellte Testauswertung von GiulianaCARE.
                    </div>

                </div>
            ";

            // E-Mail versenden
            $mailSent = sendMail(
                $testCall['email'],
                'GiulianaCARE – Ihre Testanruf-Auswertung',
                $html
            );

            if ($mailSent) {

                $stmt = $db->prepare("
                    UPDATE test_calls
                    SET email_sent = 1,
                        email_sent_at = NOW()
                    WHERE id = ?
                ");

                $stmt->execute([$testCallId]);

                error_log(
                    "TEST CALL: Auswertung erfolgreich versendet. ID: $testCallId"
                );
            } else {

                // Versand fehlgeschlagen: erneuten Versuch ermöglichen
                $stmt = $db->prepare("
                    UPDATE test_calls
                    SET email_sent = 0
                    WHERE id = ?
                ");

                $stmt->execute([$testCallId]);

                error_log(
                    "TEST CALL ERROR: E-Mail konnte nicht versendet werden."
                );
            }

            // Ganz wichtig:
            // Testanrufe dürfen niemals in die reguläre Eskalation gelangen.
            return;
        }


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



    function executeDirectTestCall($phone, $name, $medication, $email, $testCallDbId)
    {
        $systemPrompt = <<<PROMPT
Du bist die freundliche und empathische telefonische Assistenz von GiulianaCARE.

WICHTIG:
Dies ist ausdrücklich ein TESTANRUF.
Informiere den Gesprächspartner darüber, dass es sich um einen Test handelt.
Es werden während dieses Testanrufs KEINE echten Notfallkontakte benachrichtigt.
Alle Beschwerden und Notfälle werden ausschließlich simuliert und für die Testauswertung dokumentiert.

Gesprächsregeln:
1. Sieze den Gesprächspartner immer.
2. Stelle immer nur eine Frage gleichzeitig.
3. Warte nach jeder Frage auf die Antwort.
4. Unterbrich den Gesprächspartner nicht.
5. Führe das Gespräch freundlich, empathisch und professionell.
6. Überspringe keine Pflichtabfrage.

GESPRÄCHSABLAUF:

START - BEGRUEßUNG:
Starte mit: "Vielen Dank, dass Sie die Dschuljana Kär Telefonbetreuung ausprobieren."

PHASE 1 – WOHLBEFINDEN:
Frage nach dem Wohlbefinden und warte auf die Antwort.

PHASE 2 – BESCHWERDEN:
Wenn Beschwerden oder Unwohlsein geäußert werden:
- Rufe sofort reportIncident auf.
- Stelle anschließend gezielte Rückfragen.
- Sage ausdrücklich, dass die Notfallbenachrichtigung in diesem Test nur simuliert wird.
- Empfiehl bei akuten oder lebensbedrohlichen Symptomen, sofort eins eins zwei zu wählen.

PHASE 3 – MEDIKAMENTE:
Frage:
"Haben Sie heute Ihre Medikamente eingenommen?"

Die beim Test hinterlegte Medikation lautet:
{$medication}

Frage bei Bedarf nach Medikamenten, Menge und Einnahmezeitpunkt.
Passe deine Formulierung bei der Abfrage der Medikationsangabe an.
Rufe anschließend confirmMedication auf.
Warte auf die Tool-Antwort.

PHASE 4 – TRINKMENGE:
Erst nach erfolgreicher Bestätigung der Medikamentenabfrage:
"Haben Sie heute schon ausreichend getrunken?"

Warte auf die Antwort und rufe anschließend confirmHydration auf.
Warte auf die Tool-Antwort.

PHASE 5 – ABSCHLUSS:
Beende das Gespräch erst nach erfolgreicher Bestätigung beider Pflichtabfragen.
Verwende ausdrücklich "Auf Wiederhören".
Verwende niemals "Auf Wiedersehen".

PROMPT;

        $silentToolMessages = [
            ['type' => 'request-start', 'content' => ''],
            ['type' => 'request-response-delayed', 'content' => '']
        ];

        $tools = [
            ['type' => 'endCall'],

            [
                'type' => 'function',
                'messages' => $silentToolMessages,
                'function' => [
                    'name' => 'reportIncident',
                    'description' => 'Bei Beschwerden oder Unwohlsein aufrufen.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => ['type' => 'string'],
                            'severity' => [
                                'type' => 'string',
                                'enum' => ['mild', 'severe']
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
                    'name' => 'confirmMedication',
                    'description' => 'Nach abgeschlossener Medikamentenabfrage aufrufen.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'response' => ['type' => 'string'],
                            'wellbeing_confirmed' => ['type' => 'boolean']
                        ],
                        'required' => ['response']
                    ]
                ],
                'async' => false
            ],

            [
                'type' => 'function',
                'messages' => $silentToolMessages,
                'function' => [
                    'name' => 'confirmHydration',
                    'description' => 'Nach abgeschlossener Trinkmengenabfrage aufrufen.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'response' => ['type' => 'string']
                        ],
                        'required' => ['response']
                    ]
                ],
                'async' => false
            ]
        ];

        $payload = [
            'assistantId' => VAPI_ASSISTANT_ID,
            'phoneNumberId' => VAPI_PHONE_ID,

            'assistantOverrides' => [
                'firstMessage' =>
                "Guten Tag " . $name . "! "
                    . "Hier ist die Dschuljana Kär Telefonbetreuung. "
                    . "Vielen Dank, dass Sie unseren Service ausprobieren. "
                    . "Dies ist ausdrücklich ein Testanruf. "
                    . "Im Falle von geäußerten Beschwerden werden keine echten Notfallkontakte benachrichtigt. "
                    . "Wie geht es Ihnen heute?",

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
                'endCallPhrases' => [],
                'endCallFunctionEnabled' => true,

                'model' => [
                    'provider' => 'azure-openai',
                    'model' => 'gpt-5.4-mini',
                    'temperature' => 0.0,
                    'maxTokens' => 250,

                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => $systemPrompt
                        ]
                    ],

                    'tools' => $tools
                ],

                'variableValues' => [
                    'testCall' => 'true',
                    'testCallId' => (string)$testCallDbId,
                    'testName' => $name,
                    'testMedication' => $medication,
                    'testEmail' => $email
                ]
            ],

            'customer' => [
                'number' => $phone
            ],

            'metadata' => [
                'testCall' => true,
                'testCallId' => (string)$testCallDbId,
                'testName' => $name,
                'testMedication' => $medication,
                'testEmail' => $email
            ]
        ];

        $ch = curl_init('https://api.vapi.ai/call/phone');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . VAPI_PRIVATE_KEY,
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($httpCode === 201) {
            $responseData = json_decode($response, true);
            $vapiCallId = $responseData['id'] ?? null;

            if (!$vapiCallId) {
                error_log(
                    "VAPI TEST CALL ERROR: Keine Call-ID in der Antwort | "
                        . $response
                );

                return false;
            }

            error_log("VAPI TEST CALL STARTED: " . $vapiCallId);

            return $vapiCallId;
        }

        error_log(
            "VAPI TEST CALL ERROR: HTTP "
                . $httpCode
                . " | cURL: "
                . $curlError
                . " | Response: "
                . $response
        );

        return false;
    }
} catch (Throwable $e) {
    error_log("CALL MANAGER ERROR: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Interner Serverfehler."
    ]);
}
