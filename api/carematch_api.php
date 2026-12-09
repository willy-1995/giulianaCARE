
<?php

require_once 'cors.php';
require_once 'database.php';
require_once 'mailer.php';
require_once 'envloader.php';
require_once __DIR__ . '/auth/jwt.php';

header("Content-Type: application/json; charset=UTF-8");


class CareMatchManager
{
    private $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    /**
     * Wandelt Arrays aus dem React-Formular in kommaseparierte Strings um.
     */
    private function normalizeListField($value)
    {
        if (is_array($value)) {
            return implode(', ', $value);
        }

        return $value ?? null;
    }


    /**
     * Benutzer registrieren
     */
    public function createUser($data)
    {
        $sql = "
            INSERT INTO carematch_users (
                email,
                password,
                role,
                name,
                birthday,
                price,
                gender,
                country,
                region,
                languages,
                care_insurance_billing,
                services,
                conditions,
                profile_text,
                agb_accepted,
                agb_accepted_at
            ) VALUES (
                :email,
                :password,
                :role,
                :name,
                :birthday,
                :price,
                :gender,
                :country,
                :region,
                :languages,
                :care_insurance_billing,
                :services,
                :conditions,
                :profile_text,
                :agb_accepted,
                :agb_accepted_at
            )
        ";

        $stmt = $this->conn->prepare($sql);

        $hashedPassword = password_hash(
            $data['password'],
            PASSWORD_BCRYPT
        );

        $isCaregiver = $data['role'] === 'caregiver';
        $agbAccepted = !empty($data['agb_accepted']) ? 1 : 0;

        $stmt->execute([
            ':email' => trim($data['email']),
            ':password' => $hashedPassword,
            ':role' => $data['role'],
            ':name' => trim($data['name']),
            ':birthday' => $data['birthday'],
            ':price' => $isCaregiver ? (float)($data['price'] ?? 0) : null,
            ':gender' => $data['gender'] ?? null,
            ':country' => $data['country'] ?? null,
            ':region' => $data['region'] ?? null,
            ':languages' => $this->normalizeListField(
                $data['languages'] ?? null
            ),
            ':care_insurance_billing' => $isCaregiver
                ? (int)($data['care_insurance_billing'] ?? 0)
                : 0,
            ':services' => $isCaregiver
                ? $this->normalizeListField($data['services'] ?? null)
                : null,
            ':conditions' => $data['conditions'] ?? null,
            ':profile_text' => $data['profile_text'] ?? null,
            ':agb_accepted' => $agbAccepted,
            ':agb_accepted_at' => $agbAccepted
                ? date('Y-m-d H:i:s')
                : null
        ]);

        return $this->conn->lastInsertId();
    }


    /**
     * Benutzer anhand der ID abrufen
     */
    public function getUser($id, $includePrivateBirthday = false)
    {
        $sql = "
            SELECT
                id,
                birthday,
                price,
                TIMESTAMPDIFF(YEAR, birthday, CURDATE()) AS age,
                email,
                role,
                name,
                gender,
                country,
                region,
                languages,
                care_insurance_billing,
                services,
                conditions,
                profile_text,
                agb_accepted,
                agb_accepted_at,
                created_at
            FROM carematch_users
            WHERE id = :id
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            ':id' => $id
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && !$includePrivateBirthday) {
            unset($user['birthday']);
        }
        return $user;
    }


    /**
     * Benutzer anhand der E-Mail-Adresse abrufen
     */
    public function getUserByEmail($email)
    {
        $sql = "
            SELECT *
            FROM carematch_users
            WHERE email = :email
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            ':email' => $email
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }


    /**
     * Benutzerprofil aktualisieren
     */
    public function updateUser($id, $data)
    {
        $currentUser = $this->getUser($id, true);

        if (!$currentUser) {
            return false;
        }

        $isCaregiver = $currentUser['role'] === 'caregiver';

        $sql = "
            UPDATE carematch_users
            SET
                name = :name,
                birthday = :birthday,
                price = :price,
                gender = :gender,
                country = :country,
                region = :region,
                languages = :languages,
                care_insurance_billing = :care_insurance_billing,
                services = :services,
                conditions = :conditions,
                profile_text = :profile_text
            WHERE id = :id
        ";

        $stmt = $this->conn->prepare($sql);

        return $stmt->execute([
            ':name' => $data['name'] ?? $currentUser['name'],
            ':birthday' => $data['birthday'] ?? $currentUser['birthday'],
            ':price' => $isCaregiver ? (float)($data['price'] ?? $currentUser['price'] ?? 0) : null,
            ':gender' => $data['gender'] ?? $currentUser['gender'],
            ':country' => $data['country'] ?? $currentUser['country'],
            ':region' => $data['region'] ?? $currentUser['region'],
            ':languages' => $this->normalizeListField(
                $data['languages'] ?? $currentUser['languages']
            ),
            ':care_insurance_billing' => $isCaregiver
                ? (int)($data['care_insurance_billing']
                    ?? $currentUser['care_insurance_billing'])
                : 0,
            ':services' => $isCaregiver
                ? $this->normalizeListField(
                    $data['services'] ?? $currentUser['services']
                )
                : null,
            ':conditions' => $data['conditions']
                ?? $currentUser['conditions'],
            ':profile_text' => $data['profile_text']
                ?? $currentUser['profile_text'],
            ':id' => $id
        ]);
    }


    /**
     * Profilsuche: ODER innerhalb einer Filtergruppe, UND zwischen Gruppen.
     */
    public function searchProfiles($filters, $limit = 10, $offset = 0)
    {
        $sql = "
            SELECT id, role, name,
                TIMESTAMPDIFF(YEAR, birthday, CURDATE()) AS age,
                price, gender, country, region, languages,
                care_insurance_billing, services, conditions, profile_text
            FROM carematch_users
            WHERE role = :targetRole
        ";
        $params = [':targetRole' => 'caregiver'];

        $arr = function ($v) {
            if (!is_array($v)) $v = ($v === null || $v === '') ? [] : [$v];
            return array_values(array_filter($v, function ($x) {
                return $x !== null && $x !== '';
            }));
        };

        $exact = function ($column, $values, $prefix) use (&$sql, &$params, $arr) {
            $values = $arr($values);
            if (!$values) return;
            $parts = [];
            foreach ($values as $i => $value) {
                $key = ':' . $prefix . $i;
                $parts[] = "$column = $key";
                $params[$key] = $value;
            }
            $sql .= ' AND (' . implode(' OR ', $parts) . ')';
        };

        $like = function ($column, $values, $prefix) use (&$sql, &$params, $arr) {
            $values = $arr($values);
            if (!$values) return;
            $parts = [];
            foreach ($values as $i => $value) {
                $key = ':' . $prefix . $i;
                $parts[] = "$column LIKE $key";
                $params[$key] = '%' . trim((string)$value) . '%';
            }
            $sql .= ' AND (' . implode(' OR ', $parts) . ')';
        };

        $exact('country', $filters['country'] ?? [], 'country');
        $exact('gender', $filters['gender'] ?? [], 'gender');

        $billing = $arr($filters['care_insurance_billing'] ?? []);
        if ($billing) {
            $parts = [];
            foreach ($billing as $i => $value) {
                $key = ':billing' . $i;
                $parts[] = "care_insurance_billing = $key";
                $params[$key] = (int)$value;
            }
            $sql .= ' AND (' . implode(' OR ', $parts) . ')';
        }

        if (!empty($filters['region'])) {
            $sql .= ' AND region LIKE :region';
            $params[':region'] = '%' . trim($filters['region']) . '%';
        }
        $like('languages', $filters['languages'] ?? [], 'language');
        $like('services', $filters['services'] ?? ($filters['service'] ?? []), 'service');

        if (!empty($filters['condition'])) {
            $sql .= ' AND conditions LIKE :condition';
            $params[':condition'] = '%' . trim($filters['condition']) . '%';
        }
        foreach (
            [
                'age_min' => ['TIMESTAMPDIFF(YEAR, birthday, CURDATE()) >=', 'ageMin'],
                'age_max' => ['TIMESTAMPDIFF(YEAR, birthday, CURDATE()) <=', 'ageMax'],
                'price_min' => ['price >=', 'priceMin'],
                'price_max' => ['price <=', 'priceMax']
            ] as $filter => $definition
        ) {
            if (isset($filters[$filter]) && $filters[$filter] !== '') {
                $sql .= ' AND ' . $definition[0] . ' :' . $definition[1];
                $params[':' . $definition[1]] = strpos($filter, 'price_') === 0
                    ? max(0, (float)$filters[$filter])
                    : max(0, (int)$filters[$filter]);
            }
        }

        $sql .= ' ORDER BY created_at DESC LIMIT :limit OFFSET :offset';
        $stmt = $this->conn->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(
                $key,
                is_int($value) ? $value : $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }
        $stmt->bindValue(':limit', max(1, min(100, (int)$limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, (int)$offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}


// ==========================================
// API-ROUTER / ENDPUNKT LOGIK
// ==========================================

$input = json_decode(file_get_contents("php://input"), true);
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {

    $manager = new CareMatchManager();

    switch ($method) {

        // ==================================
        // POST: REGISTRIERUNG UND LOGIN
        // ==================================

        case 'POST':

            if (!is_array($input)) {
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "Ungültige JSON-Daten."
                ]);
                exit;
            }

            if ($action === 'register') {

                // Pflichtfelder prüfen
                if (
                    empty($input['email']) ||
                    empty($input['password']) ||
                    empty($input['role']) ||
                    empty($input['name']) ||
                    empty($input['country']) ||
                    empty($input['region']) ||
                    empty($input['birthday']) ||
                    empty($input['agb_accepted'])
                ) {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Pflichtfelder fehlen."
                    ]);
                    exit;
                }

                // E-Mail prüfen
                if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Ungültige E-Mail-Adresse."
                    ]);
                    exit;
                }

                // Passwort prüfen
                if (strlen($input['password']) < 8) {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Das Passwort muss mindestens 8 Zeichen enthalten."
                    ]);
                    exit;
                }

                $birthday = DateTime::createFromFormat('!Y-m-d', $input['birthday']);
                $dateErrors = DateTime::getLastErrors();
                if (
                    !$birthday ||
                    ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count'])) ||
                    $birthday->format('Y-m-d') !== $input['birthday'] ||
                    $birthday > new DateTime('today')
                ) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Bitte gib ein gültiges Geburtsdatum an."]);
                    exit;
                }

                if (($input['role'] ?? '') === 'caregiver' &&
                    (!isset($input['price']) || !is_numeric($input['price']) || (float)$input['price'] < 0)
                ) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Bitte gib einen gültigen Stundensatz an."]);
                    exit;
                }

                // Rolle prüfen
                if (!in_array($input['role'], ['seeker', 'caregiver'], true)) {
                    http_response_code(400);
                    echo json_encode([
                        "success" => false,
                        "message" => "Ungültige Benutzerrolle."
                    ]);
                    exit;
                }

                // Prüfen, ob E-Mail bereits existiert
                if ($manager->getUserByEmail($input['email'])) {
                    http_response_code(409);
                    echo json_encode([
                        "success" => false,
                        "message" => "E-Mail bereits vergeben."
                    ]);
                    exit;
                }

                // Benutzer erstellen
                $userId = $manager->createUser($input);

                // JWT erstellen
                $token = createJWT(
                    (int)$userId,
                    $input['email'],
                    $input['role']
                );

                http_response_code(201);

                echo json_encode([
                    "success" => true,
                    "token" => $token,
                    "userId" => $userId
                ]);
            } elseif ($action === 'login') {

                $user = $manager->getUserByEmail(
                    $input['email'] ?? ''
                );

                if (
                    $user &&
                    password_verify(
                        $input['password'] ?? '',
                        $user['password']
                    )
                ) {
                    unset($user['password']);

                    $token = createJWT(
                        (int)$user['id'],
                        $user['email'],
                        $user['role']
                    );

                    echo json_encode([
                        "success" => true,
                        "token" => $token,
                        "user" => $user
                    ]);
                } else {

                    http_response_code(401);

                    echo json_encode([
                        "success" => false,
                        "message" => "Ungültige Anmeldedaten."
                    ]);
                }
            } else {

                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => "Unbekannte Aktion."
                ]);
            }

            break;


        // ==================================
        // GET: PROFIL UND PROFILSUCHE
        // ==================================

        case 'GET':

            $currentUserId = getUserIdFromToken();

            if ($action === 'profile') {

                $profileId = $_GET['id'] ?? $currentUserId;

                $user = $manager->getUser($profileId);

                if (!$user) {
                    http_response_code(404);
                    echo json_encode([
                        "success" => false,
                        "message" => "Profil nicht gefunden."
                    ]);
                    exit;
                }

                echo json_encode([
                    "success" => true,
                    "user" => $user
                ]);
            } elseif ($action === 'search') {

                $currentUser = $manager->getUser($currentUserId);

                if (!$currentUser) {
                    http_response_code(404);
                    echo json_encode([
                        "success" => false,
                        "message" => "Benutzer nicht gefunden."
                    ]);
                    exit;
                }

                $filters = $_GET;
                $filters['role'] = $currentUser['role'];

                $limit = isset($_GET['limit'])
                    ? (int)$_GET['limit']
                    : 10;

                $offset = isset($_GET['offset'])
                    ? (int)$_GET['offset']
                    : 0;

                $results = $manager->searchProfiles(
                    $filters,
                    $limit,
                    $offset
                );

                echo json_encode([
                    "success" => true,
                    "data" => $results
                ]);
            } else {

                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => "Unbekannte Aktion."
                ]);
            }

            break;


        // ==================================
        // PUT: PROFIL AKTUALISIEREN
        // ==================================

        case 'PUT':

            if (!is_array($input)) {
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "Ungültige JSON-Daten."
                ]);
                exit;
            }

            $currentUserId = getUserIdFromToken();

            if ($manager->updateUser($currentUserId, $input)) {

                echo json_encode([
                    "success" => true,
                    "message" => "Profil aktualisiert."
                ]);
            } else {

                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "message" => "Aktualisierung fehlgeschlagen."
                ]);
            }

            break;


        // ==================================
        // NICHT UNTERSTÜTZTE METHODEN
        // ==================================

        default:

            http_response_code(405);

            echo json_encode([
                "success" => false,
                "message" => "Methode nicht erlaubt."
            ]);

            break;
    }
} catch (Throwable $e) {

    error_log("CareMatch API Error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Ein Serverfehler ist aufgetreten."
    ]);
}
