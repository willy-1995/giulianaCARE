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
    // CREATE: Einrichtung + User-Account anlegen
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

        $this->conn->beginTransaction();

        try {
            // 1. Einrichtung in `institutions` speichern
            $sqlInstitution = "INSERT INTO `institutions` (
                                `company_name`,
                                `institution_type`,
                                `country`,
                                `address`,
                                `email`,
                                `password`,
                                `agb_accepted`
                            ) VALUES (
                                :company_name,
                                :institution_type,
                                :country,
                                :address,
                                :email,
                                :password,
                                :agb_accepted
                            )";

            $stmtInstitution = $this->conn->prepare($sqlInstitution);
            $createdInstitution = $stmtInstitution->execute([
                ':company_name'     => trim($companyName),
                ':institution_type' => trim($institutionType),
                ':country'          => trim($country),
                ':address'          => trim($address),
                ':email'            => $cleanEmail,
                ':password'         => $hashedPassword,
                ':agb_accepted'     => $agbAccepted ? 1 : 0,
            ]);

            if (!$createdInstitution) {
                throw new Exception("Einrichtung konnte nicht in `institutions` gespeichert werden.");
            }

            $institutionId = (int)$this->conn->lastInsertId();

            // 2. Login-Datensatz in `users` mit role = 'institution' speichern
            $sqlUser = "INSERT INTO `users` (
                            `email`,
                            `password`,
                            `role`
                        ) VALUES (
                            :email,
                            :password,
                            :role
                        )";

            $stmtUser = $this->conn->prepare($sqlUser);
            $createdUser = $stmtUser->execute([
                ':email'    => $cleanEmail,
                ':password' => $hashedPassword,
                ':role'     => 'institution',
            ]);

            if (!$createdUser) {
                throw new Exception("Benutzer konnte nicht in `users` gespeichert werden.");
            }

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
    // LOGIN: Authentifizierung (E-Mail + Passwort)
    // ==========================================
    public function login(string $email, string $password)
    {
        $sql = "SELECT
                    `id`,
                    `company_name`,
                    `institution_type`,
                    `country`,
                    `address`,
                    `email`,
                    `password`,
                    `agb_accepted`,
                    `created_at`
                FROM `institutions`
                WHERE `email` = :email
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':email' => trim($email)]);
        $institution = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$institution) {
            return false;
        }

        if (!password_verify($password, $institution['password'])) {
            return false;
        }

        unset($institution['password']);
        $institution['role'] = 'institution';
        return $institution;
    }

    // ==========================================
    // READ: Einrichtung per ID laden
    // ==========================================
    public function getInstitution(int $id)
    {
        $sql = "SELECT
                    `id`,
                    `company_name`,
                    `institution_type`,
                    `country`,
                    `address`,
                    `email`,
                    `agb_accepted`,
                    `created_at`
                FROM `institutions`
                WHERE `id` = :id
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        $institution = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$institution) {
            return null;
        }

        $institution['role'] = 'institution';
        return $institution;
    }

    // ==========================================
    // UPDATE: Einrichtungsdaten aktualisieren
    // ==========================================
    public function updateInstitution(int $id, array $data)
    {
        $fields = [];
        $params = [':id' => $id];

        if (isset($data['company_name']) && trim($data['company_name']) !== '') {
            $fields[] = "`company_name` = :company_name";
            $params[':company_name'] = trim($data['company_name']);
        }

        if (isset($data['institution_type']) && trim($data['institution_type']) !== '') {
            $fields[] = "`institution_type` = :institution_type";
            $params[':institution_type'] = trim($data['institution_type']);
        }

        if (isset($data['country']) && trim($data['country']) !== '') {
            $fields[] = "`country` = :country";
            $params[':country'] = trim($data['country']);
        }

        if (isset($data['address']) && trim($data['address']) !== '') {
            $fields[] = "`address` = :address";
            $params[':address'] = trim($data['address']);
        }

        if (isset($data['email']) && trim($data['email']) !== '') {
            $fields[] = "`email` = :email";
            $params[':email'] = trim($data['email']);
        }

        if (isset($data['password']) && $data['password'] !== '') {
            $fields[] = "`password` = :password";
            $params[':password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        if (empty($fields)) {
            return false;
        }

        $sql = "UPDATE `institutions` SET " . implode(", ", $fields) . " WHERE `id` = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute($params);
    }

    // ==========================================
    // DELETE: Einrichtung löschen
    // ==========================================
    public function deleteInstitution(int $id)
    {
        $sql = "DELETE FROM `institutions` WHERE `id` = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }
}

// ==========================================
// Request-Handling (nur wenn direkt aufgerufen)
// ==========================================
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $method = $_SERVER['REQUEST_METHOD'];
    $rawInput = file_get_contents("php://input");
    $input = json_decode($rawInput, true);
    $institutionManager = new InstitutionManager();

    try {
        switch ($method) {
            // --------------------------------------
            // POST: Registrierung (Standard) oder Login (?action=login)
            // --------------------------------------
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
                        $token = createJWT((int)$institution['id'], $institution['email'], $institution['role']);
                        echo json_encode([
                            "success"     => true,
                            "message"     => "Login erfolgreich.",
                            "token"       => $token,
                            "institution" => $institution,
                        ]);
                    } else {
                        http_response_code(401);
                        echo json_encode(["success" => false, "message" => "Ungültige Anmeldedaten."]);
                    }
                    break;
                }

                // Standard: Registrierung einer neuen Einrichtung
                $companyName     = trim($input['company_name'] ?? '');
                $institutionType = trim($input['institution_type'] ?? '');
                $country         = trim($input['country'] ?? '');
                $address         = trim($input['address'] ?? '');
                $email           = trim($input['email'] ?? '');
                $password        = $input['password'] ?? '';
                $agbAccepted     = filter_var($input['agb_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if (
                    $companyName === '' ||
                    $institutionType === '' ||
                    $country === '' ||
                    $address === '' ||
                    $email === '' ||
                    $password === ''
                ) {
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

                $createdInstitution = $institutionManager->createInstitution(
                    $companyName,
                    $institutionType,
                    $country,
                    $address,
                    $email,
                    $password,
                    $agbAccepted
                );

                if ($createdInstitution) {
                    $token = createJWT(
                        (int)$createdInstitution['id'],
                        $createdInstitution['email'],
                        $createdInstitution['role']
                    );

                    http_response_code(201);
                    echo json_encode([
                        "success"     => true,
                        "message"     => "Einrichtung erfolgreich registriert.",
                        "token"       => $token,
                        "institution" => $createdInstitution,
                    ]);
                } else {
                    http_response_code(500);
                    echo json_encode(["success" => false, "message" => "Einrichtung konnte nicht angelegt werden."]);
                }
                break;

            // --------------------------------------
            // GET: Eigene Einrichtungsdaten abrufen (geschützt via JWT)
            // --------------------------------------
            case 'GET':
                $currentId = (int)getUserIdFromToken();
                $institutionData = $institutionManager->getInstitution($currentId);

                if ($institutionData && $institutionData['role'] === 'institution') {
                    echo json_encode(["success" => true, "institution" => $institutionData]);
                } else {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Zugriff verweigert."]);
                }
                break;

            // --------------------------------------
            // PUT: Eigene Einrichtungsdaten aktualisieren (geschützt via JWT)
            // --------------------------------------
            case 'PUT':
                $currentId = (int)getUserIdFromToken();
                $existing = $institutionManager->getInstitution($currentId);
                if (!$existing || $existing['role'] !== 'institution') {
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

                $updated = $institutionManager->updateInstitution($currentId, $input);

                if ($updated) {
                    echo json_encode([
                        "success"     => true,
                        "message"     => "Einrichtung aktualisiert.",
                        "institution" => $institutionManager->getInstitution($currentId),
                    ]);
                } else {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Keine Änderungen vorgenommen oder Fehler beim Aktualisieren."]);
                }
                break;

            // --------------------------------------
            // DELETE: Eigene Einrichtung löschen (geschützt via JWT)
            // --------------------------------------
            case 'DELETE':
                $currentId = (int)getUserIdFromToken();
                $existing = $institutionManager->getInstitution($currentId);
                if (!$existing || $existing['role'] !== 'institution') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Zugriff verweigert."]);
                    exit;
                }

                if ($institutionManager->deleteInstitution($currentId)) {
                    echo json_encode(["success" => true, "message" => "Einrichtung gelöscht."]);
                } else {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Einrichtung konnte nicht gelöscht werden."]);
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
    } catch (Exception $e) {
        error_log("Server Error (Institution): " . $e->getMessage());
        http_response_code(401);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}
