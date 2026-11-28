
<?php

ini_set('display_errors', '0');
error_reporting(E_ALL);

$logFile = __DIR__ . '/openai_sip_debug.log';

function debugLog(string $message): void
{
    global $logFile;
    error_log(date('Y-m-d H:i:s') . ' | ' . $message . PHP_EOL, 3, $logFile);
}

register_shutdown_function(function () {
    $error = error_get_last();

    if ($error !== null) {
        debugLog('SHUTDOWN ERROR: ' . json_encode($error));
    }
});

debugLog('SCRIPT START');

$headers = function_exists('getallheaders') ? getallheaders() : [];

debugLog('HEADERS READ');

$body = file_get_contents('php://input');

debugLog('BODY READ: ' . strlen($body));

$json = json_decode($body, true);

debugLog('JSON DECODE: ' . (is_array($json) ? 'SUCCESS' : 'FAILED'));

echo json_encode([
    'success' => true,
    'message' => 'Diagnostic script executed'
]);

debugLog('SCRIPT END');

exit;
