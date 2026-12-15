<?php
declare(strict_types=1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$dbHost = getenv('DB_HOST') ?: 'your-mysql-host';
$dbName = getenv('DB_NAME') ?: 'your_database_name';
$dbUser = getenv('DB_USER') ?: 'your_database_username';
$dbPass = getenv('DB_PASS') ?: 'your_database_password';

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Unable to connect to the reservation database right now. Please try again later.');
}