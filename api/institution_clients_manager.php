<?php

require_once "cors.php";
require_once "envloader.php";
require_once "database.php";
require_once __DIR__ . "/auth/jwt.php";

header("Content-Type: application/json; charset=UTF-8");

try {
    // Der aktuell angemeldete Nutzer muss Eigentümer einer Einrichtung sein.
    $currentUserId = getUserIdFromToken();

    $database = new Database();
    $db = $database->getConnection();

    $stmtInstitution = $db->prepare("
        SELECT id, registration_code
        FROM institutions
        WHERE user_id = :user_id
        LIMIT 1
    ");
    $stmtInstitution->execute([
        ":user_id" => $currentUserId
    ]);
    $institution = $stmtInstitution->fetch(PDO::FETCH_ASSOC);

    if (!$institution) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Keine Berechtigung. Einrichtung nicht gefunden."
        ]);
        exit;
    }

    $institutionId = (int)$institution["id"];

    // Kundenprofile ausschließlich über Nutzer laden, die dieser Einrichtung zugeordnet sind.
    $stmtClients = $db->prepare("
        SELECT
            c.*,
            u.id AS user_id,
            u.email,
            u.price,
            u.subscription_status
        FROM clients c
        INNER JOIN users u ON u.id = c.user_id
        WHERE u.institution_id = :institution_id
        ORDER BY c.lastname ASC, c.firstname ASC
    ");
    $stmtClients->execute([
        ":institution_id" => $institutionId
    ]);
    $clients = $stmtClients->fetchAll(PDO::FETCH_ASSOC);

    // Protokolle derselben Kunden laden und anhand der client_id zuordnen.
    $stmtProtocol = $db->prepare("
        SELECT
            ci.id,
            ci.client_id,
            ci.reason,
            ci.created_at
        FROM client_incidents ci
        INNER JOIN clients c ON c.id = ci.client_id
        INNER JOIN users u ON u.id = c.user_id
        WHERE u.institution_id = :institution_id
        ORDER BY ci.created_at DESC
    ");
    $stmtProtocol->execute([
        ":institution_id" => $institutionId
    ]);
    $protocolRows = $stmtProtocol->fetchAll(PDO::FETCH_ASSOC);

    $protocolByClient = [];
    foreach ($protocolRows as $entry) {
        $clientId = (int)$entry["client_id"];
        if (!isset($protocolByClient[$clientId])) {
            $protocolByClient[$clientId] = [];
        }
        $protocolByClient[$clientId][] = $entry;
    }

    foreach ($clients as &$client) {
        $client["id"] = (int)$client["id"];
        $client["user_id"] = (int)$client["user_id"];
        $client["protocol"] = $protocolByClient[$client["id"]] ?? [];
    }
    unset($client);

    echo json_encode([
        "success" => true,
        "clients" => $clients,
        "registration_code" => $institution["registration_code"]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log("Institution clients load error: " . $e->getMessage());

    $message = $e instanceof Exception &&
        (str_contains($e->getMessage(), "Token") ||
         str_contains($e->getMessage(), "Authorization") ||
         str_contains($e->getMessage(), "JWT"));

    http_response_code($message ? 401 : 500);
    echo json_encode([
        "success" => false,
        "message" => $message
            ? $e->getMessage()
            : "Die Kunden der Einrichtung konnten nicht geladen werden."
    ], JSON_UNESCAPED_UNICODE);
}
