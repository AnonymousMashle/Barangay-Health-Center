<?php
// ============================================================
// File: logout.php
// Logout only works from the Logout button (a POST form with a CSRF token).
// ============================================================

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_logged_in()) {
    redirect(is_logged_in() ? 'index.php' : 'login.php');
}

require_csrf();

$audit->record(current_user_id(), 'logout', 'auth', 'user', current_user_id(), 'User logged out');
destroy_session();

start_session_if_needed();               // new empty session just to show the message
set_flash('success', 'You have been logged out.');
redirect('login.php');
