<?php
/**
 * GiulianaCare – Institution Members API
 * CRUD und API-Endpoint in einer Datei.
 */

require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/envloader.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/auth/jwt.php';

header('Content-Type: application/json; charset=UTF-8');

function institutionMembersJsonResponse(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * CRUD-Klasse für Mitarbeiter einer Institution.
 * Mitarbeiter haben keinen eigenen Login.
 */
class InstitutionMemberManager
{
    private PDO $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    public function getInstitutionIdByUserId(int $userId): ?int
    {
        $stmt = $this->conn->prepare("
            SELECT id
            FROM institutions
            WHERE user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int)$id : null;
    }

    public function getAll(int $institutionId, bool $includeInactive = true): array
    {
        $sql = "
            SELECT
                id,
                institution_id,
                member_name,
                email,
                phone,
                is_active,
                created_at,
                updated_at
            FROM institution_members
            WHERE institution_id = :institution_id
        ";

        if (!$includeInactive) {
            $sql .= " AND is_active = 1";
        }

        $sql .= " ORDER BY is_active DESC, member_name ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':institution_id' => $institutionId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $institutionId, array $data): int
    {
        $memberName = trim((string)($data['member_name'] ?? ''));

        if ($memberName === '') {
            throw new InvalidArgumentException('Der Mitarbeitername ist erforderlich.');
        }

        $email = $this->normalizeOptional($data['email'] ?? null);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse angeben.');
        }

        $phone = $this->normalizeOptional($data['phone'] ?? null);

        $stmt = $this->conn->prepare("
            INSERT INTO institution_members (
                institution_id,
                member_name,
                email,
                phone,
                is_active
            ) VALUES (
                :institution_id,
                :member_name,
                :email,
                :phone,
                1
            )
        ");

        $stmt->execute([
            ':institution_id' => $institutionId,
            ':member_name' => $memberName,
            ':email' => $email,
            ':phone' => $phone
        ]);

        return (int)$this->conn->lastInsertId();
    }

    public function update(int $institutionId, int $id, array $data): bool
    {
        $existing = $this->getById($institutionId, $id);
        if (!$existing) {
            return false;
        }

        $memberName = array_key_exists('member_name', $data)
            ? trim((string)$data['member_name'])
            : $existing['member_name'];

        if ($memberName === '') {
            throw new InvalidArgumentException('Der Mitarbeitername darf nicht leer sein.');
        }

        $email = array_key_exists('email', $data)
            ? $this->normalizeOptional($data['email'])
            : $existing['email'];

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Bitte eine gültige E-Mail-Adresse angeben.');
        }

        $phone = array_key_exists('phone', $data)
            ? $this->normalizeOptional($data['phone'])
            : $existing['phone'];

        $isActive = array_key_exists('is_active', $data)
            ? (int)(bool)$data['is_active']
            : (int)$existing['is_active'];

        $stmt = $this->conn->prepare("
            UPDATE institution_members
            SET
                member_name = :member_name,
                email = :email,
                phone = :phone,
                is_active = :is_active
            WHERE id = :id
              AND institution_id = :institution_id
        ");

        return $stmt->execute([
            ':member_name' => $memberName,
            ':email' => $email,
            ':phone' => $phone,
            ':is_active' => $isActive,
            ':id' => $id,
            ':institution_id' => $institutionId
        ]);
    }

    /**
     * Soft-Delete: Mitarbeiter deaktivieren.
     * Frühere Vermittlungen bleiben dadurch nachvollziehbar.
     */
    public function deactivate(int $institutionId, int $id): bool
    {
        $stmt = $this->conn->prepare("
            UPDATE institution_members
            SET is_active = 0
            WHERE id = :id
              AND institution_id = :institution_id
              AND is_active = 1
        ");

        $stmt->execute([
            ':id' => $id,
            ':institution_id' => $institutionId
        ]);

        return $stmt->rowCount() > 0;
    }

    private function getById(int $institutionId, int $id): ?array
    {
        $stmt = $this->conn->prepare("
            SELECT *
            FROM institution_members
            WHERE id = :id
              AND institution_id = :institution_id
            LIMIT 1
        ");
        $stmt->execute([
            ':id' => $id,
            ':institution_id' => $institutionId
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function normalizeOptional($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }
}

// API-Routing
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

try {
    $currentUserId = getUserIdFromToken();

    $manager = new InstitutionMemberManager();
    $institutionId = $manager->getInstitutionIdByUserId($currentUserId);

    if (!$institutionId) {
        institutionMembersJsonResponse(403, [
            'success' => false,
            'message' => 'Keine Berechtigung. Es wurde keine Institution für diesen Account gefunden.'
        ]);
    }

    switch ($method) {
        case 'GET':
            $includeInactive = !(
                isset($_GET['active_only']) &&
                $_GET['active_only'] === '1'
            );

            institutionMembersJsonResponse(200, [
                'success' => true,
                'members' => $manager->getAll($institutionId, $includeInactive)
            ]);

        case 'POST':
            $id = $manager->create($institutionId, $input);
            institutionMembersJsonResponse(201, [
                'success' => true,
                'message' => 'Mitarbeiter wurde angelegt.',
                'id' => $id
            ]);

        case 'PUT':
        case 'PATCH':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                institutionMembersJsonResponse(400, [
                    'success' => false,
                    'message' => 'Eine gültige Mitarbeiter-ID ist erforderlich.'
                ]);
            }

            if (!$manager->update($institutionId, (int)$id, $input)) {
                institutionMembersJsonResponse(404, [
                    'success' => false,
                    'message' => 'Mitarbeiter nicht gefunden oder nicht geändert.'
                ]);
            }

            institutionMembersJsonResponse(200, [
                'success' => true,
                'message' => 'Mitarbeiter wurde aktualisiert.'
            ]);

        case 'DELETE':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                institutionMembersJsonResponse(400, [
                    'success' => false,
                    'message' => 'Eine gültige Mitarbeiter-ID ist erforderlich.'
                ]);
            }

            if (!$manager->deactivate($institutionId, (int)$id)) {
                institutionMembersJsonResponse(404, [
                    'success' => false,
                    'message' => 'Aktiver Mitarbeiter nicht gefunden.'
                ]);
            }

            institutionMembersJsonResponse(200, [
                'success' => true,
                'message' => 'Mitarbeiter wurde deaktiviert.'
            ]);

        default:
            header('Allow: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            institutionMembersJsonResponse(405, [
                'success' => false,
                'message' => 'HTTP-Methode nicht erlaubt.'
            ]);
    }
} catch (InvalidArgumentException $e) {
    institutionMembersJsonResponse(400, [
        'success' => false,
        'message' => $e->getMessage()
    ]);
} catch (PDOException $e) {
    error_log('[institution_members_manager] ' . $e->getMessage());
    institutionMembersJsonResponse(500, [
        'success' => false,
        'message' => 'Datenbankfehler beim Verarbeiten der Mitarbeiter.'
    ]);
} catch (Throwable $e) {
    error_log('[institution_members_manager] ' . $e->getMessage());
    institutionMembersJsonResponse(500, [
        'success' => false,
        'message' => 'Interner Serverfehler.'
    ]);
}
