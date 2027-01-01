<?php

ini_set('display_errors', '0');

require_once __DIR__ . '/connect_inc.php';
$con = connect_database();
try {
    prepare_database($con);
} catch (PendingMigrations $exception) {
    error_log($exception->getMessage());
    http_response_code(503);
    header('Retry-After: 120');
    exit('Le site est en cours de mise à jour. Réessaie dans quelques minutes.');
}
require_once __DIR__ . '/app.php';
