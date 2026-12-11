<?php
/**
 * GiulianaCare – Commissions API
 * CRUD und API-Endpoint in einer Datei.
 */

require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/envloader.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/auth/jwt.php';

header('Content-Type: application/json; charset=UTF-8');

function commissionsJsonResponse(int $status, array $payload): void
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
 * CRUD-Klasse für Vermittlungen.
 */
class CommissionManager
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

    public function getAll(int $institutionId): array
    {
        // Den Commission-Status anhand des bereits von Stripe gepflegten User-Status synchronisieren.
        // Die Stripe-Webhook-Datei selbst muss dafür nicht verändert werden.
        $syncStmt = $this->conn->prepare("
            UPDATE commissions c
            INNER JOIN users u ON u.id = c.customer_user_id
            SET c.status = CASE
                WHEN u.subscription_status IN ('active', 'cancel_pending') THEN 'confirmed'
                ELSE 'registered'
            END
            WHERE c.institution_id = :institution_id
              AND c.customer_user_id IS NOT NULL
              AND c.status <> 'cancelled'
        ");
        $syncStmt->execute([':institution_id' => $institutionId]);

        $stmt = $this->conn->prepare("
            SELECT
                c.id,
                c.institution_id,
                c.institution_member_id,
                m.member_name,
                c.customer_name,
                c.customer_email,
                c.customer_user_id,
                c.status,
                c.commission_amount,
                c.registered_at,
                c.created_at,
                c.updated_at
            FROM commissions c
            INNER JOIN institution_members m
                ON m.id = c.institution_member_id
               AND m.institution_id = c.institution_id
            WHERE c.institution_id = :institution_id
            ORDER BY c.created_at DESC, c.id DESC
        ");
        $stmt->execute([':institution_id' => $institutionId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $institutionId, array $data): int
    {
        $memberId = filter_var(
            $data['institution_member_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        $customerName = trim((string)($data['customer_name'] ?? ''));
        $customerEmail = strtolower(trim((string)($data['customer_email'] ?? '')));

        if (!$memberId || $customerName === '' ||
            !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Bitte Mitarbeiter, Kundenname und gültige Kunden-E-Mail angeben.'
            );
        }

        if (!$this->memberBelongsToInstitution((int)$memberId, $institutionId, true)) {
            throw new DomainException(
                'Der ausgewählte Mitarbeiter gehört nicht zu dieser Institution oder ist deaktiviert.'
            );
        }

        $amount = $data['commission_amount'] ?? null;
        if ($amount !== null && $amount !== '' &&
            (!is_numeric($amount) || (float)$amount < 0)) {
            throw new InvalidArgumentException(
                'Die Provision muss eine gültige positive Zahl sein.'
            );
        }

        $stmt = $this->conn->prepare("
            INSERT INTO commissions (
                institution_id,
                institution_member_id,
                customer_name,
                customer_email,
                status,
                commission_amount
            ) VALUES (
                :institution_id,
                :institution_member_id,
                :customer_name,
                :customer_email,
                'pending',
                :commission_amount
            )
        ");

        $stmt->execute([
            ':institution_id' => $institutionId,
            ':institution_member_id' => (int)$memberId,
            ':customer_name' => $customerName,
            ':customer_email' => $customerEmail,
            ':commission_amount' => ($amount === '' ? null : $amount)
        ]);

        return (int)$this->conn->lastInsertId();
    }

    public function update(int $institutionId, int $id, array $data): bool
    {
        $existing = $this->getById($institutionId, $id);
        if (!$existing) {
            return false;
        }

        $memberId = isset($data['institution_member_id'])
            ? filter_var($data['institution_member_id'], FILTER_VALIDATE_INT)
            : (int)$existing['institution_member_id'];

        $customerName = array_key_exists('customer_name', $data)
            ? trim((string)$data['customer_name'])
            : $existing['customer_name'];

        $customerEmail = array_key_exists('customer_email', $data)
            ? strtolower(trim((string)$data['customer_email']))
            : $existing['customer_email'];

        $status = $data['status'] ?? $existing['status'];
        $allowedStatuses = ['pending', 'registered', 'confirmed', 'cancelled'];

        if (!$memberId || $customerName === '' ||
            !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ungültige Mitarbeiter- oder Kundendaten.');
        }

        if (!in_array($status, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Ungültiger Vermittlungsstatus.');
        }

        if (!$this->memberBelongsToInstitution((int)$memberId, $institutionId, false)) {
            throw new DomainException('Der ausgewählte Mitarbeiter gehört nicht zu dieser Institution.');
        }

        $amount = array_key_exists('commission_amount', $data)
            ? $data['commission_amount']
            : $existing['commission_amount'];

        if ($amount !== null && $amount !== '' &&
            (!is_numeric($amount) || (float)$amount < 0)) {
            throw new InvalidArgumentException('Die Provision muss eine gültige positive Zahl sein.');
        }

        $stmt = $this->conn->prepare("
            UPDATE commissions
            SET
                institution_member_id = :member_id,
                customer_name = :customer_name,
                customer_email = :customer_email,
                status = :status,
                commission_amount = :commission_amount
            WHERE id = :id
              AND institution_id = :institution_id
        ");

        return $stmt->execute([
            ':member_id' => (int)$memberId,
            ':customer_name' => $customerName,
            ':customer_email' => $customerEmail,
            ':status' => $status,
            ':commission_amount' => ($amount === '' ? null : $amount),
            ':id' => $id,
            ':institution_id' => $institutionId
        ]);
    }

    public function delete(int $institutionId, int $id): bool
    {
        $stmt = $this->conn->prepare("
            DELETE FROM commissions
            WHERE id = :id
              AND institution_id = :institution_id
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
            FROM commissions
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

    private function memberBelongsToInstitution(
        int $memberId,
        int $institutionId,
        bool $mustBeActive
    ): bool {
        $sql = "
            SELECT id
            FROM institution_members
            WHERE id = :member_id
              AND institution_id = :institution_id
        ";

        if ($mustBeActive) {
            $sql .= " AND is_active = 1";
        }

        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            ':member_id' => $memberId,
            ':institution_id' => $institutionId
        ]);

        return (bool)$stmt->fetchColumn();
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

    $manager = new CommissionManager();
    $institutionId = $manager->getInstitutionIdByUserId($currentUserId);

    if (!$institutionId) {
        commissionsJsonResponse(403, [
            'success' => false,
            'message' => 'Keine Berechtigung. Es wurde keine Institution für diesen Account gefunden.'
        ]);
    }

    switch ($method) {
        case 'GET':
            commissionsJsonResponse(200, [
                'success' => true,
                'commissions' => $manager->getAll($institutionId)
            ]);

        case 'POST':
            $id = $manager->create($institutionId, $input);
            commissionsJsonResponse(201, [
                'success' => true,
                'message' => 'Vermittlung wurde angelegt.',
                'id' => $id
            ]);

        case 'PUT':
        case 'PATCH':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                commissionsJsonResponse(400, [
                    'success' => false,
                    'message' => 'Eine gültige Vermittlungs-ID ist erforderlich.'
                ]);
            }

            if (!$manager->update($institutionId, (int)$id, $input)) {
                commissionsJsonResponse(404, [
                    'success' => false,
                    'message' => 'Vermittlung nicht gefunden oder nicht geändert.'
                ]);
            }

            commissionsJsonResponse(200, [
                'success' => true,
                'message' => 'Vermittlung wurde aktualisiert.'
            ]);

        case 'DELETE':
            $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                commissionsJsonResponse(400, [
                    'success' => false,
                    'message' => 'Eine gültige Vermittlungs-ID ist erforderlich.'
                ]);
            }

            if (!$manager->delete($institutionId, (int)$id)) {
                commissionsJsonResponse(404, [
                    'success' => false,
                    'message' => 'Vermittlung nicht gefunden.'
                ]);
            }

            commissionsJsonResponse(200, [
                'success' => true,
                'message' => 'Vermittlung wurde gelöscht.'
            ]);

        default:
            header('Allow: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            commissionsJsonResponse(405, [
                'success' => false,
                'message' => 'HTTP-Methode nicht erlaubt.'
            ]);
    }
} catch (InvalidArgumentException $e) {
    commissionsJsonResponse(400, [
        'success' => false,
        'message' => $e->getMessage()
    ]);
} catch (DomainException $e) {
    commissionsJsonResponse(403, [
        'success' => false,
        'message' => $e->getMessage()
    ]);
} catch (PDOException $e) {
    error_log('[commissions_manager] ' . $e->getMessage());

    if ($e->getCode() === '23000') {
        commissionsJsonResponse(409, [
            'success' => false,
            'message' => 'Der Datensatz kollidiert mit einer bestehenden Zuordnung oder einem bereits vorhandenen Eintrag.'
        ]);
    }

    commissionsJsonResponse(500, [
        'success' => false,
        'message' => 'Datenbankfehler beim Verarbeiten der Vermittlung.'
    ]);
} catch (Throwable $e) {
    error_log('[commissions_manager] ' . $e->getMessage());
    commissionsJsonResponse(500, [
        'success' => false,
        'message' => 'Interner Serverfehler.'
    ]);
}
