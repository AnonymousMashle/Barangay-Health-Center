<?php
// ============================================================
// File: config/database.php
// Creates the database connection ($pdo) used by every page.
// Same idea as the teacher's config.php, with the typos fixed.
// ============================================================

require_once __DIR__ . '/app.php';

$db_host    = 'localhost';
$db_port    = 3307;               // XAMPP usually uses 3306. Your teacher's sample used 3307.
                                  // Check the "Port(s)" column of MySQL in the XAMPP Control Panel.
$db_name    = 'barangay_health';
$db_user    = 'root';
$db_pass    = '';                 // XAMPP's default root password is empty
$db_charset = 'utf8mb4';

// Note: it is "mysql:" (the teacher's sample had a typo "msql:")
$dsn = "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=$db_charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions we can catch
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows come back as ['column' => value]
    PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements (safer)
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
    // Make MySQL's NOW() use Philippine time, the same as PHP (see config/app.php)
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    // The real error is saved in the log file only.
    // We do NOT show it on screen because it can reveal server details.
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);

    if (APP_DEBUG) {
        die('Cannot connect to the database. Check that: (1) MySQL is running in XAMPP, '
          . '(2) the port in config/database.php matches XAMPP, '
          . '(3) you imported database/barangay_health.sql in phpMyAdmin. '
          . 'Details are in xampp/apache/logs/error.log.');
    }
    die('The system cannot connect to the database right now. Please try again later.');
}

// Remove the password variable now that we do not need it
unset($db_pass);
