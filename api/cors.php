
<?php

// ==================================================
// CORS KONFIGURATION
// ==================================================

$allowed_origins = [
    "http://localhost:5173",
    "http://localhost:3000",
    "https://www.giuliana-care.de",
    "https://giuliana-care.de"
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

// Nur erlaubte Origins freigeben
if (in_array($origin, $allowed_origins, true)) {

    header("Access-Control-Allow-Origin: " . $origin);
    header("Vary: Origin");

}

header("Access-Control-Allow-Credentials: true");

header(
    "Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Access-Token"
);

header(
    "Access-Control-Allow-Methods: GET, POST, PUT, PATCH, OPTIONS, DELETE"
);

// OPTIONS-Anfragen direkt beantworten
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {

    http_response_code(204);
    exit;

}
