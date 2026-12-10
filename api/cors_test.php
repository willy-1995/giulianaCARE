<?php

ini_set('display_errors', '1');
error_reporting(E_ALL);

header('Content-Type: text/plain; charset=UTF-8');

echo "PHP WIRD AUSGEFÜHRT!";

$logFile = __DIR__ . '/users_error.log';

$result = file_put_contents(
    $logFile,
    date('Y-m-d H:i:s') . " - TEST ERFOLGREICH\n",
    FILE_APPEND | LOCK_EX
);

echo "\n";

echo $result !== false
    ? "LOGDATEI ERFOLGREICH BESCHRIEBEN!"
    : "FEHLER: LOGDATEI KANN NICHT BESCHRIEBEN WERDEN!";