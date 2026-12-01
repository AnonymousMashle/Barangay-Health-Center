<?php
// ============================================================
// File: config/app.php
// General settings used by every page.
// ============================================================

define('APP_NAME', 'Barangay Health Services and Community Health Monitoring System');
define('APP_SHORT_NAME', 'Barangay Health');

// The folder name of this project inside xampp/htdocs (no slash at the end).
// If you rename the folder, change this line too.
define('BASE_URL', '/barangay-health-system');

// true  = PHP errors are shown on screen (useful while you are coding)
// false = errors are hidden from users and only written to the log file
// IMPORTANT: set this to false before testing security and before the demo.
define('APP_DEBUG', true);

// Philippine time for all dates and times
date_default_timezone_set('Asia/Manila');

error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', APP_DEBUG ? '1' : '0');
