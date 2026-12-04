<?php
/**
 * Local configuration example (safe to commit).
 * Copy to db.php, then change values for YOUR local MySQL installation.
 * Do not commit db.php or hard-code production credentials.
 */
$host = getenv('AF_GYM_DB_HOST') ?: '127.0.0.1';
$username = getenv('AF_GYM_DB_USER') ?: 'root';
$passwordFromEnv = getenv('AF_GYM_DB_PASSWORD');
$password = $passwordFromEnv === false ? '' : $passwordFromEnv;
$database = getenv('AF_GYM_DB_NAME') ?: 'af_gymmanagement_v2_db';
$port = (int) (getenv('AF_GYM_DB_PORT') ?: 3306);

try {
    $conn = new mysqli($host, $username, $password, $database, $port);
    if (!$conn->set_charset('utf8mb4')) {
        throw new RuntimeException('Unable to set database character encoding.');
    }
} catch (Throwable $ex) {
    error_log('AF Gym database connection error: ' . $ex->getMessage());
    http_response_code(503);
    exit('The service is temporarily unavailable. Please try again later.');
}
