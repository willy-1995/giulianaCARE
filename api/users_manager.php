<?php

// ==================================================
// PRODUKTIONS-ERROR-LOGGING
// ==================================================

error_reporting(E_ALL);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

$requestId = bin2hex(random_bytes(8));
$logFile = __DIR__ . '/users_error.log';

/**
 * Fehler in users_error.log schreiben.
 * Die Datei wird automatisch erstellt, falls sie fehlt.
 */
function logUserError(string $message, array $context = []): void
{
    global $requestId, $logFile;

    $entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'request_id' => $requestId,
        'endpoint' => 'users_manager.php',
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
        'origin' => $_SERVER['HTTP_ORIGIN'] ?? 'UNKNOWN',
        'message' => $message,
        'context' => $context
    ];

    $line = json_encode(
        $entry,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

    $result = @file_put_contents(
        $logFile,
        $line,
        FILE_APPEND | LOCK_EX
    );

    // Falls die Logdatei nicht beschreibbar ist:
    if ($result === false) {
        error_log('[GIULIANACARE] ' . $line);
    }
}

// Logdatei beim ersten Aufruf automatisch anlegen.
if (!file_exists($logFile)) {
    if (@touch($logFile)) {
        @chmod($logFile, 0640);
    } else {
        error_log('[GIULIANACARE] users_error.log konnte nicht erstellt werden.');
    }
}

// Nicht abgefangene schwerwiegende PHP-Fehler protokollieren.
register_shutdown_function(function (): void {
    $error = error_get_last();

    if ($error !== null && in_array(
        $error['type'],
        [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR],
        true
    )) {
        logUserError('Fatal PHP Error', [
            'error' => $error['message'],
            'file' => $error['file'],
            'line' => $error['line']
        ]);
    }
});


// ==================================================
// API INITIALISIERUNG
// ==================================================

require_once __DIR__ . "/cors.php";
// CORS-DIAGNOSE
$headersSent = headers_sent($sentFile, $sentLine);

file_put_contents(
    __DIR__ . '/users_error.log',
    date('Y-m-d H:i:s') .
    ' | CORS CHECK | ' .
    json_encode([
        'origin' => $_SERVER['HTTP_ORIGIN'] ?? 'UNKNOWN',
        'headers_sent' => $headersSent,
        'sent_file' => $sentFile ?? null,
        'sent_line' => $sentLine ?? null,
        'headers' => headers_list()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) .
    PHP_EOL,
    FILE_APPEND | LOCK_EX
);
require_once __DIR__ . "/envloader.php";
require_once __DIR__ . "/users_crud.php";
require_once __DIR__ . "/auth/jwt.php";

header("Content-Type: application/json; charset=UTF-8");

$input = json_decode(file_get_contents("php://input"), true);
$method = $_SERVER['REQUEST_METHOD'];
$userManager = new UserManager();

/**
 * Verknüpft eine Registrierung mit einer zuvor angelegten Commission.
 * Bereits signierte oder aktive Vermittlungen werden nicht zurückgestuft.
 */
function markMatchingCommissionsAsSigned(PDO $db, int $userId, string $email): void
{
    $stmt = $db->prepare("
        UPDATE commissions
        SET
            customer_user_id = :user_id,
            status = 'registered',
            registered_at = COALESCE(registered_at, CURRENT_TIMESTAMP)
        WHERE LOWER(TRIM(customer_email)) = :email
          AND status = 'pending'
    ");

    $stmt->execute([
        ':user_id' => $userId,
        ':email' => strtolower(trim($email))
    ]);
}

try {

    switch ($method) {

        // ==========================================
        // CREATE (REGISTRIERUNG)
        // ==========================================

        case 'POST':

            if (!is_array($input)) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => "Ungültiges JSON-Format."
                ]);

                exit;
            }

            if (
                empty($input['email']) ||
                empty($input['password']) ||
                empty($input['country']) ||
                empty($input['price']) ||
                !isset($input['agb_accepted'])
            ) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => "Bitte alle Felder ausfüllen."
                ]);

                exit;
            }

            // INSTITUTIONSCODE PRÜFEN

            $institutionId = null;

            $institutionCode = strtoupper(
                trim((string)($input['institution_code'] ?? ''))
            );

            if ($institutionCode !== '') {

                $db = $userManager->getDb();

                $sqlInstitution = "
                    SELECT id
                    FROM institutions
                    WHERE registration_code = :registration_code
                    LIMIT 1
                ";

                $stmtInstitution = $db->prepare($sqlInstitution);

                $stmtInstitution->execute([
                    ':registration_code' => $institutionCode
                ]);

                $institution = $stmtInstitution->fetch(PDO::FETCH_ASSOC);

                if (!$institution) {
                    http_response_code(400);

                    echo json_encode([
                        "success" => false,
                        "message" => "Der eingegebene Registrierungscode ist ungültig."
                    ]);

                    exit;
                }

                $institutionId = (int)$institution['id'];
                $input['institution_id'] = $institutionId;
            }

            // PRÜFEN, OB E-MAIL BEREITS EXISTIERT

            $existingUser = $userManager->getUserByEmail($input['email']);

            if ($existingUser) {

                // Nutzer ist bereits aktiv
                if (
                    isset($existingUser['subscription_status']) &&
                    $existingUser['subscription_status'] === 'active'
                ) {
                    http_response_code(409);

                    echo json_encode([
                        "success" => false,
                        "message" => "Diese E-Mail-Adresse ist bereits registriert und aktiv. Bitte logge dich ein."
                    ]);

                    exit;
                }

                // Passwort prüfen
                if (!password_verify($input['password'], $existingUser['password'])) {
                    http_response_code(401);

                    echo json_encode([
                        "success" => false,
                        "message" => "E-Mail bereits registriert. Das eingegebene Passwort ist jedoch falsch."
                    ]);

                    exit;
                }

                $userId = (int)$existingUser['id'];

                // Institution zuordnen
                if ($institutionId !== null) {

                    $assigned = $userManager->assignInstitutionToUser(
                        $userId,
                        $institutionId
                    );

                    if (!$assigned) {
                        http_response_code(409);

                        echo json_encode([
                            "success" => false,
                            "message" => "Dieser Account ist bereits einer anderen Einrichtung zugeordnet."
                        ]);

                        exit;
                    }
                }

                $token = createJWT(
                    $userId,
                    $input['email'],
                    $input['price']
                );
            } else {

                // Neuen Account erstellen
                $userId = $userManager->createUser($input);

                $token = createJWT(
                    (int)$userId,
                    $input['email'],
                    $input['price']
                );
            }

            // Prüfen, ob für diese E-Mail bereits eine Commission angelegt wurde.
            // Bei einem Treffer wird der Kunde mit seinem User-Account verknüpft.
            markMatchingCommissionsAsSigned(
                $userManager->getDb(),
                (int)$userId,
                (string)$input['email']
            );

            http_response_code(201);

            echo json_encode([
                "success" => true,
                "message" => "Registrierung erfolgreich!",
                "token" => $token,
                "userId" => $userId,
                "subscription_status" => "unpaid"
            ]);

            break;


        // ==========================================
        // READ (USER-DATEN LADEN)
        // ==========================================

        case 'GET':

            $currentUserId = getUserIdFromToken();

            // Zugeordnete Nutzer einer Einrichtung laden

            if (
                isset($_GET['institution_users']) &&
                $_GET['institution_users'] === '1'
            ) {

                $db = $userManager->getDb();

                $stmtInstitution = $db->prepare("
                    SELECT id, registration_code
                    FROM institutions
                    WHERE user_id = :user_id
                    LIMIT 1
                ");

                $stmtInstitution->execute([
                    ':user_id' => $currentUserId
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

                $institutionId = (int)$institution['id'];

                $stmtUsers = $db->prepare("
                    SELECT
                        id,
                        email,
                        price,
                        subscription_status
                    FROM users
                    WHERE institution_id = :institution_id
                    ORDER BY id DESC
                ");

                $stmtUsers->execute([
                    ':institution_id' => $institutionId
                ]);

                $institutionUsers = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    "success" => true,
                    "users" => $institutionUsers,
                    "registration_code" => $institution['registration_code']
                ]);

                break;
            }

            // Normale User-Daten laden

            $userData = $userManager->getUser($currentUserId);

            if ($userData) {

                unset($userData['password']);

                echo json_encode([
                    "success" => true,
                    "user" => $userData
                ]);
            } else {

                http_response_code(404);

                echo json_encode([
                    "success" => false,
                    "message" => "User nicht gefunden."
                ]);
            }

            break;


        // ==========================================
        // UPDATE (PROFIL / PASSWORT AKTUALISIEREN)
        // ==========================================

        case 'PUT':

            $currentUserId = getUserIdFromToken();

            try {

                if ($userManager->updateUser($currentUserId, $input)) {

                    echo json_encode([
                        "success" => true,
                        "message" => "Aktualisierung erfolgreich."
                    ]);
                } else {

                    http_response_code(400);

                    echo json_encode([
                        "success" => false,
                        "message" => "Update fehlgeschlagen."
                    ]);
                }
            } catch (Throwable $e) {

                logUserError("Fehler beim Profil- oder Passwortupdate", [
                    'user_id' => $currentUserId,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString()
                ]);

                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => $e->getMessage()
                ]);
            }

            break;


        // ==========================================
        // DELETE (ACCOUNT LÖSCHEN)
        // ==========================================

        case 'DELETE':

            $currentUserId = getUserIdFromToken();

            $userData = $userManager->getUser($currentUserId);

            if (!$userData) {
                http_response_code(404);

                echo json_encode([
                    "success" => false,
                    "message" => "Nutzer nicht gefunden."
                ]);

                break;
            }

            // Account nur bei unpaid oder canceled löschen

            $allowedStatuses = ['unpaid', 'canceled'];
            $subscriptionStatus = $userData['subscription_status'] ?? '';

            if (!in_array($subscriptionStatus, $allowedStatuses, true)) {
                http_response_code(409);

                echo json_encode([
                    "success" => false,
                    "message" => "Dein Account kann erst nach Ablauf deines Abonnements gelöscht werden."
                ]);

                break;
            }

            if ($userManager->deleteUser($currentUserId)) {

                echo json_encode([
                    "success" => true,
                    "message" => "Account gelöscht."
                ]);
            } else {

                http_response_code(500);

                echo json_encode([
                    "success" => false,
                    "message" => "Fehler beim Löschen."
                ]);
            }

            break;


        // ==========================================
        // UNBEKANNTE REQUEST-METHODE
        // ==========================================

        default:

            http_response_code(405);

            echo json_encode([
                "success" => false,
                "message" => "Methode nicht erlaubt."
            ]);

            break;
    }
} catch (PDOException $e) {

    logUserError("Database Error", [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);

    http_response_code(409);

    $msg = str_contains($e->getMessage(), 'Duplicate entry')
        ? "Diese E-Mail-Adresse ist bereits vergeben."
        : "Ein Datenbankfehler ist aufgetreten.";

    echo json_encode([
        "success" => false,
        "message" => $msg
    ]);
} catch (Throwable $e) {

    logUserError("Server Error", [
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Ein unerwarteter Serverfehler ist aufgetreten."
    ]);
}
