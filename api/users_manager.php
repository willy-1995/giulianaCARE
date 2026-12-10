
<?php

require_once __DIR__ . "/cors.php";
require_once "envloader.php";
require_once "users_crud.php";
require_once __DIR__ . "/auth/jwt.php";

header("Content-Type: application/json; charset=UTF-8");

$input = json_decode(file_get_contents("php://input"), true);
$method = $_SERVER['REQUEST_METHOD'];
$userManager = new UserManager();

try {
    switch ($method) {

        // ==========================================
        // CREATE (REGISTRIERUNG)
        // ==========================================
        case 'POST':

            // Prüfen, ob gültiges JSON übermittelt wurde
            if (!is_array($input)) {
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "Ungültiges JSON-Format."
                ]);
                exit;
            }

            // Pflichtfelder prüfen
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

            // ==========================================
            // INSTITUTIONSCODE PRÜFEN
            // ==========================================

            $institutionId = null;

            $institutionCode = strtoupper(
                trim((string)($input['institution_code'] ?? ''))
            );

            // Nur prüfen, wenn ein Code eingegeben wurde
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

                // Code existiert nicht
                if (!$institution) {
                    http_response_code(400);

                    echo json_encode([
                        "success" => false,
                        "message" => "Der eingegebene Registrierungscode ist ungültig."
                    ]);

                    exit;
                }

                // Gefundene Institution-ID übernehmen
                $institutionId = (int)$institution['id'];

                // Für die anschließende Speicherung bereitstellen
                $input['institution_id'] = $institutionId;
            }

            // ==========================================
            // PRÜFEN, OB E-MAIL BEREITS EXISTIERT
            // ==========================================

            $existingUser = $userManager->getUserByEmail($input['email']);

            if ($existingUser) {

                // 1. Fall: Nutzer ist bereits aktiv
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

                // 2. Fall: Nutzer existiert, hat aber noch nicht bezahlt
                // Passwort prüfen, damit niemand fremde Accounts übernehmen kann
                if (!password_verify($input['password'], $existingUser['password'])) {
                    http_response_code(401);

                    echo json_encode([
                        "success" => false,
                        "message" => "E-Mail bereits registriert. Das eingegebene Passwort ist jedoch falsch."
                    ]);

                    exit;
                }

                // Passwort stimmt -> Bestehende ID weiterverwenden
                // Passwort stimmt -> Bestehende ID weiterverwenden
                $userId = (int)$existingUser['id'];

                // Falls ein Institutionscode eingegeben wurde,
                // bestehenden User der Institution zuordnen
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

                // Neuen Token ausstellen
                $token = createJWT(
                    $userId,
                    $input['email'],
                    $input['price']
                );
            } else {

                // 3. Fall: Ganz normaler neuer Account
                $userId = $userManager->createUser($input);

                $token = createJWT(
                    (int)$userId,
                    $input['email'],
                    $input['price']
                );
            }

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

            // ==========================================
            // ZUGEORDNETE NUTZER EINER EINRICHTUNG LADEN
            // ==========================================

            if (isset($_GET['institution_users']) && $_GET['institution_users'] === '1') {

                $db = $userManager->getDb();

                // Institution anhand des angemeldeten Einrichtungskontos ermitteln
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

                // Prüfen, ob der angemeldete Account eine Einrichtung ist
                if (!$institution) {
                    http_response_code(403);

                    echo json_encode([
                        "success" => false,
                        "message" => "Keine Berechtigung. Einrichtung nicht gefunden."
                    ]);

                    exit;
                }

                $institutionId = (int)$institution['id'];

                // Alle dieser Einrichtung zugeordneten Nutzer laden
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

            // ==========================================
            // NORMALE USER-DATEN LADEN
            // ==========================================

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
            } catch (Exception $e) {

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

            // Aktuellen Nutzer laden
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

            // Account löschen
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

    // Datenbankfehler intern protokollieren
    error_log("Database Error: " . $e->getMessage());

    http_response_code(409);

    $msg = str_contains($e->getMessage(), 'Duplicate entry')
        ? "Diese E-Mail-Adresse ist bereits vergeben."
        : "Ein Datenbankfehler ist aufgetreten.";

    echo json_encode([
        "success" => false,
        "message" => $msg
    ]);
} catch (Exception $e) {

    // Serverfehler intern protokollieren
    error_log("Server Error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Ein unerwarteter Serverfehler ist aufgetreten."
    ]);
}
