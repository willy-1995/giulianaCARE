<?php

ini_set('display_errors', '0');
error_reporting(E_ALL);

$logFile = __DIR__ . '/openai_sip_debug.log';

function sigTestLog($message) {
    global $logFile;

    error_log(
        date('Y-m-d H:i:s') . ' | ' . $message . PHP_EOL,
        3,
        $logFile
    );
}

sigTestLog('SIGNATURE LIBRARY TEST START');

try {

    require_once __DIR__ . '/vendor/autoload.php';

    sigTestLog('AUTOLOAD SUCCESS');

    if (class_exists('\StandardWebhooks\Webhook')) {
        sigTestLog('STANDARD WEBHOOK CLASS FOUND');
    } else {
        sigTestLog('STANDARD WEBHOOK CLASS NOT FOUND');
    }

} catch (Throwable $e) {

    sigTestLog('ERROR: ' . $e->getMessage());

}

sigTestLog('SIGNATURE LIBRARY TEST END');

echo json_encode([
    'success' => true,
    'message' => 'Library test completed'
]);

exit;