<?php
// ============================================================
// File: index.php
// Sends logged-in users to their dashboard, everyone else to the login page.
// ============================================================

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $dashboard = dashboard_path($_SESSION['role'] ?? '');
    redirect($dashboard !== '' ? $dashboard : 'login.php');
}
redirect('login.php');
