<?php
// ============================================================
// File: includes/csrf.php
// CSRF protection. A CSRF attack tricks a logged-in user's browser into
// sending a request (for example "deactivate this user") from another website.
// Our defence: every form carries a secret token that other sites cannot know.
//
// In every form, inside the <form> tag, print:   csrf_field()
// In every POST page, before doing anything:      require_csrf();
// ============================================================

require_once __DIR__ . '/functions.php';

// The secret token for this session (created once)
function csrf_token(): string
{
    start_session_if_needed();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// The hidden input to put inside every form
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool
{
    start_session_if_needed();
    $sent   = $_POST['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    // hash_equals compares in a way that cannot leak information through timing
    return is_string($sent) && is_string($stored) && $stored !== '' && hash_equals($stored, $sent);
}

// Stops the page if the token is missing or wrong
function require_csrf(): void
{
    if (!csrf_is_valid()) {
        render_error_page(403, 'Invalid or Expired Form', 'Your form could not be verified. Please go back, refresh the page and try again.');
    }
}
