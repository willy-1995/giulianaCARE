<?php
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/envloader.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/auth/jwt.php';

header("Content-Type: application/json; charset=UTF-8");

class InstitutionManager
{
    private $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    // ==========================================
    // CREATE: User + Institution miteinander verknüpfen
    // ==========================================
    public function createInstitution(
        string $companyName,
        string $institutionType,
        string $country,
        string $address,
        string $email,
        string $password,
        bool $agbAccepted
    ) {
        $cleanEmail = trim($email);
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Eindeutigen Registrierungscode erzeugen
        //$registrationCode = strtoupper(bin2hex(random_bytes(8)));

        $this->conn->beginTransaction();

        try {
            // 1. Login-User anlegen
            $sqlUser = "INSERT INTO `users` (`email`, `password`, `role`)
                        VALUES (:email, :password, :role)";
            $stmtUser = $this->conn->prepare($sqlUser);
            $createdUser = $stmtUser->execute([
                ':email' => $cleanEmail,
                ':password' => $hashedPassword,
                ':role' => 'institution',
            ]);

            if (!$createdUser) {
                throw new Exception("Benutzer konnte nicht in `users` gespeichert werden.");
            }
            $userId = (int)$this->conn->lastInsertId();

            // 2. Einrichtung mit users.id verknüpft speichern
            // 2. Einrichtung mit eindeutigem Registrierungscode speichern
            $sqlInstitution = "INSERT INTO `institutions` (
                    `user_id`, `company_name`, `institution_type`,
                    `country`, `address`, `email`, `password`,
                    `agb_accepted`, `registration_code`
                ) VALUES (
                    :user_id, :company_name, :institution_type,
                    :country, :address, :email, :password,
                    :agb_accepted, :registration_code
                )";

            $stmtInstitution = $this->conn->prepare($sqlInstitution);

            $createdInstitution = false;
            $maxAttempts = 5;

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {

                // Neuen zufälligen Registrierungscode erzeugen
                $registrationCode = strtoupper(bin2hex(random_bytes(8)));

                try {
                    $createdInstitution = $stmtInstitution->execute([
                        ':user_id' => $userId,
                        ':company_name' => trim($companyName),
                        ':institution_type' => trim($institutionType),
                        ':country' => trim($country),
                        ':address' => trim($address),
                        ':email' => $cleanEmail,
                        ':password' => $hashedPassword,
                        ':agb_accepted' => $agbAccepted ? 1 : 0,
                        ':registration_code' => $registrationCode
                    ]);

                    break;
                } catch (PDOException $e) {

                    $errorInfo = $e->errorInfo ?? [];

                    // Nur bei einer doppelten Registrierungscode-Kollision wiederholen
                    $isDuplicateCode =
                        isset($errorInfo[1]) &&
                        (int)$errorInfo[1] === 1062 &&
                        str_contains($e->getMessage(), 'registration_code');

                    if (!$isDuplicateCode || $attempt === $maxAttempts) {
                        throw $e;
                    }
                }
            }

            if (!$createdInstitution) {
                throw new Exception("Einrichtung konnte nicht angelegt werden.");
            }

            if (!$createdInstitution) {
                throw new Exception("Einrichtung konnte nicht in `institutions` gespeichert werden.");
            }

            $institutionId = (int)$this->conn->lastInsertId();
            $this->conn->commit();
            return $this->getInstitution($institutionId);
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    // ==========================================
    // LOGIN: User und Institution anhand User-Verknüpfung
    // ==========================================
    public function login(string $email, string $password)
    {
        $sql = "SELECT
                    u.id AS user_id,
                    u.email AS user_email,
                    u.password AS user_password,
                    u.role,
                    i.id AS institution_id,
                    i.company_name,
                    i.institution_type,
                    i.country,
                    i.address,
                    i.email,
                    i.agb_accepted,
                    i.created_at
                FROM `users` u
                INNER JOIN `institutions` i ON i.user_id = u.id
                WHERE u.email = :email AND u.role = 'institution'
                LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':email' => trim($email)]);
        $institution = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$institution || !password_verify($password, $institution['user_password'])) {
            return false;
        }

        unset($institution['user_password']);
        $institution['id'] = (int)$institution['institution_id'];
        $institution['user_id'] = (int)$institution['user_id'];
        $institution['role'] = 'institution';
        return $institution;
    }

    // READ: Einrichtung über Institution-ID
    public function getInstitution(int $id)
    {
        $sql = "SELECT `id`, `user_id`, `company_name`, `institution_type`,
               `country`, `address`, `email`, `agb_accepted`,
               `registration_code`, `created_at`
        FROM `institutions` WHERE `id` = :id LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        $institution = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$institution) return null;
        $institution['role'] = 'institution';
        return $institution;
    }

    // READ: Institution anhand der JWT-User-ID
    public function getInstitutionByUserId(int $userId)
    {
        $sql = "SELECT `id`, `user_id`, `company_name`, `institution_type`,
               `country`, `address`, `email`, `agb_accepted`,
               `registration_code`, `created_at`
        FROM `institutions` WHERE `user_id` = :user_id LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $institution = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$institution) return null;
        $institution['role'] = 'institution';
        return $institution;
    }

    // UPDATE: Einrichtungsdaten; Email/Passwort synchron in users und institutions
    public function updateInstitution(int $userId, array $data)
    {
        $institution = $this->getInstitutionByUserId($userId);
        if (!$institution) return false;

        $fields = [];
        $params = [':id' => (int)$institution['id']];
        $userFields = [];
        $userParams = [':user_id' => $userId];

        foreach (['company_name', 'institution_type', 'country', 'address'] as $field) {
            if (isset($data[$field]) && trim((string)$data[$field]) !== '') {
                $fields[] = "`$field` = :$field";
                $params[":$field"] = trim((string)$data[$field]);
            }
        }

        if (isset($data['email']) && trim($data['email']) !== '') {
            $email = trim($data['email']);
            $fields[] = '`email` = :email';
            $params[':email'] = $email;
            $userFields[] = '`email` = :email';
            $userParams[':email'] = $email;
        }

        if (isset($data['password']) && $data['password'] !== '') {
            $hash = password_hash($data['password'], PASSWORD_DEFAULT);
            $fields[] = '`password` = :password';
            $params[':password'] = $hash;
            $userFields[] = '`password` = :password';
            $userParams[':password'] = $hash;
        }

        if (empty($fields)) return false;

        $this->conn->beginTransaction();
        try {
            $sql = "UPDATE `institutions` SET " . implode(', ', $fields) . " WHERE `id` = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);

            if (!empty($userFields)) {
                $sqlUser = "UPDATE `users` SET " . implode(', ', $userFields) . " WHERE `id` = :user_id";
                $stmtUser = $this->conn->prepare($sqlUser);
                $stmtUser->execute($userParams);
            }

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) $this->conn->rollBack();
            throw $e;
        }
    }

    // DELETE: User löschen; Institution wird ebenfalls entfernt
    public function deleteInstitution(int $userId)
    {
        $this->conn->beginTransaction();
        try {
            // Institution explizit löschen, damit es auch ohne Cascade sauber funktioniert
            $stmtInstitution = $this->conn->prepare("DELETE FROM `institutions` WHERE `user_id` = :user_id");
            $stmtInstitution->execute([':user_id' => $userId]);

            $stmtUser = $this->conn->prepare("DELETE FROM `users` WHERE `id` = :user_id AND `role` = 'institution'");
            $stmtUser->execute([':user_id' => $userId]);
            $deleted = $stmtUser->rowCount() > 0;

            $this->conn->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) $this->conn->rollBack();
            throw $e;
        }
    }
}

// ==========================================
// Request-Handling (nur wenn direkt aufgerufen)
// ==========================================
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $method = $_SERVER['REQUEST_METHOD'];
    $rawInput = file_get_contents("php://input");
    $input = json_decode($rawInput, true);

    try {
        $institutionManager = new InstitutionManager();
        switch ($method) {
            case 'POST':
                if (!is_array($input)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ungültiges JSON-Format."]);
                    exit;
                }
                $action = $_GET['action'] ?? ($input['action'] ?? 'register');
                if ($action === 'login') {
                    if (empty($input['email']) || empty($input['password'])) {
                        http_response_code(400);
                        echo json_encode(["success" => false, "message" => "Bitte E-Mail und Passwort ausfüllen."]);
                        exit;
                    }
                    $institution = $institutionManager->login($input['email'], $input['password']);
                    if ($institution) {
                        // JWT enthält jetzt users.id, nicht institutions.id
                        $token = createJWT((int)$institution['user_id'], $institution['email'], $institution['role']);
                        echo json_encode(["success" => true, "message" => "Login erfolgreich.", "token" => $token, "institution" => $institution]);
                    } else {
                        http_response_code(401);
                        echo json_encode(["success" => false, "message" => "Ungültige Anmeldedaten."]);
                    }
                    break;
                }

                $companyName = trim($input['company_name'] ?? '');
                $institutionType = trim($input['institution_type'] ?? '');
                $country = trim($input['country'] ?? '');
                $address = trim($input['address'] ?? '');
                $email = trim($input['email'] ?? '');
                $password = $input['password'] ?? '';
                $agbAccepted = filter_var($input['agb_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($companyName === '' || $institutionType === '' || $country === '' || $address === '' || $email === '' || $password === '') {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Bitte alle Pflichtfelder ausfüllen."]);
                    exit;
                }
                if (!$agbAccepted) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Bitte akzeptiere die AGB und Datenschutzerklärung."]);
                    exit;
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ungültige E-Mail-Adresse."]);
                    exit;
                }
                if (strlen($password) < 8) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Das Passwort muss mindestens 8 Zeichen lang sein."]);
                    exit;
                }
                $allowedTypes = ['Pflegedienst', 'Tagespflege', 'Seniorenwohnung'];
                if (!in_array($institutionType, $allowedTypes, true)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ungültige Einrichtungsart."]);
                    exit;
                }
                $createdInstitution = $institutionManager->createInstitution($companyName, $institutionType, $country, $address, $email, $password, $agbAccepted);
                if ($createdInstitution) {
                    http_response_code(201);
                    echo json_encode(["success" => true, "message" => "Einrichtung erfolgreich registriert.", "institution" => $createdInstitution]);
                } else {
                    http_response_code(500);
                    echo json_encode(["success" => false, "message" => "Einrichtung konnte nicht angelegt werden."]);
                }
                break;

            case 'GET':
                $currentUserId = (int)getUserIdFromToken();
                $institutionData = $institutionManager->getInstitutionByUserId($currentUserId);
                if ($institutionData) {
                    echo json_encode(["success" => true, "institution" => $institutionData]);
                } else {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Zugriff verweigert."]);
                }
                break;

            case 'PUT':
                $currentUserId = (int)getUserIdFromToken();
                $existing = $institutionManager->getInstitutionByUserId($currentUserId);
                if (!$existing) {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Zugriff verweigert."]);
                    exit;
                }
                if (!is_array($input)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ungültiges JSON-Format."]);
                    exit;
                }
                if (isset($input['email']) && trim($input['email']) !== '' && !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ungültige E-Mail-Adresse."]);
                    exit;
                }
                if (isset($input['password']) && $input['password'] !== '' && strlen($input['password']) < 8) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Das Passwort muss mindestens 8 Zeichen lang sein."]);
                    exit;
                }
                $updated = $institutionManager->updateInstitution($currentUserId, $input);
                if ($updated) {
                    echo json_encode(["success" => true, "message" => "Einrichtung aktualisiert.", "institution" => $institutionManager->getInstitutionByUserId($currentUserId)]);
                } else {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Keine Änderungen vorgenommen oder Fehler beim Aktualisieren."]);
                }
                break;

            case 'DELETE':
                $currentUserId = (int)getUserIdFromToken();
                if (!$institutionManager->getInstitutionByUserId($currentUserId)) {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Zugriff verweigert."]);
                    exit;
                }
                if ($institutionManager->deleteInstitution($currentUserId)) {
                    echo json_encode(["success" => true, "message" => "User und Einrichtung gelöscht."]);
                } else {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "User konnte nicht gelöscht werden."]);
                }
                break;

            default:
                http_response_code(405);
                echo json_encode(["success" => false, "message" => "Methode nicht erlaubt."]);
                break;
        }
    } catch (PDOException $e) {
        error_log("Database Error (Institution): " . $e->getMessage());
        if ($e->getCode() === '23000') {
            http_response_code(409);
            echo json_encode(["success" => false, "message" => "Diese E-Mail-Adresse ist bereits registriert."]);
        } else {
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Ein Datenbankfehler ist aufgetreten."]);
        }
    } catch (Throwable $e) {
        error_log("Server Error (Institution): " . $e->getMessage());
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Ein Serverfehler ist aufgetreten."]);
    }
}
