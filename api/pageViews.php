
<?php

require_once "../cors.php";
require_once "../database.php";

header("Content-Type: application/json; charset=UTF-8");

$database = new Database();
$pdo = $database->getConnection();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Methode nicht erlaubt."
    ]);
    exit;
}

$input = json_decode(file_get_contents("php://input"), true);

$page = $input["page"] ?? "";

$allowedPages = ["telecare", "landing"];

if (!in_array($page, $allowedPages, true)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Ungültige Seite."
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO page_views (page) VALUES (:page)"
    );

    $stmt->execute([
        ":page" => $page
    ]);

    echo json_encode([
        "success" => true
    ]);
} catch (PDOException $e) {
    error_log("Analytics-Fehler: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Seitenaufruf konnte nicht gespeichert werden."
    ]);
}
