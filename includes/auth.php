<?php
// ============================================================
// File: includes/auth.php
// Login protection for every page. Put this at the top of a page:
//
//     require_once __DIR__ . '/../includes/auth.php';
//     require_permission('resident.view');     // for module pages
//   or
//     require_role('admin');                    // for a role's dashboard
//
// On every request it checks (on the SERVER, not in the browser):
//   1. the user is logged in
//   2. the session has not expired from inactivity
//   3. the browser looks the same as at login (helps against session hijacking)
//   4. the account still exists and is still active
//   5. the role and permissions are loaded fresh from the database,
//      so a deactivated user or a changed role takes effect immediately
// ============================================================

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/AuditLog.php';

start_session_if_needed();

// These two objects are used by pages and by the functions below
$user_model = new User($pdo);
$audit      = new AuditLog($pdo);

// A short "fingerprint" of the browser. If it changes in the middle of a session,
// someone may have stolen the session cookie.
function session_fingerprint(): string
{
    return hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
}

// Completely removes the login session and the session cookie
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

// Logs the user out, shows a message on the login page, and stops
function force_logout(string $message, string $audit_action = ''): void
{
    global $audit;
    if ($audit_action !== '') {
        $audit->record(current_user_id(), $audit_action, 'auth');
    }
    destroy_session();
    start_session_if_needed();            // a brand new session just to carry the message
    set_flash('warning', $message);
    redirect('login.php');
}

// Called by login.php after the password was verified.
function login_user(array $user, array $permissions): void
{
    session_regenerate_id(true);          // new session ID after login: stops session fixation
    $_SESSION = [];                       // remove anything left from before
    $_SESSION['user_id']              = (int) $user['id'];
    $_SESSION['username']             = $user['username'];
    $_SESSION['full_name']            = $user['full_name'];
    $_SESSION['role']                 = $user['role_name'];
    $_SESSION['role_label']           = $user['role_label'];
    $_SESSION['resident_id']          = $user['resident_id'] !== null ? (int) $user['resident_id'] : null;
    $_SESSION['must_change_password'] = (int) $user['must_change_password'];
    $_SESSION['permissions']          = $permissions;
    $_SESSION['fingerprint']          = session_fingerprint();
    $_SESSION['last_activity']        = time();
}

// The main gate. Every protected page calls this (directly, or through
// require_permission / require_role).
function require_login(): void
{
    global $pdo, $user_model;
    start_session_if_needed();

    // 1. Logged in?
    if (empty($_SESSION['user_id'])) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }

    // 2. Inactivity timeout (the number of minutes comes from the settings table)
    $timeout = (int) get_setting($pdo, 'session_timeout_minutes', '20') * 60;
    if (time() - (int) ($_SESSION['last_activity'] ?? 0) > $timeout) {
        force_logout('Your session expired because of inactivity. Please log in again.', 'session_expired');
    }

    // 3. Same browser as at login?
    if (!hash_equals((string) ($_SESSION['fingerprint'] ?? ''), session_fingerprint())) {
        force_logout('Your session could not be verified. Please log in again.', 'session_invalid');
    }

    // 4. Account still exists and is active?
    $user = $user_model->find_for_session((int) $_SESSION['user_id']);
    if (!$user || $user['status'] !== 'active') {
        force_logout('Your account is not active. Please contact the health center.', 'session_account_inactive');
    }

    // 5. Refresh role and permissions from the database
    $_SESSION['role']                 = $user['role_name'];
    $_SESSION['role_label']           = $user['role_label'];
    $_SESSION['full_name']            = $user['full_name'];
    $_SESSION['resident_id']          = $user['resident_id'] !== null ? (int) $user['resident_id'] : null;
    $_SESSION['must_change_password'] = (int) $user['must_change_password'];
    $_SESSION['permissions']          = $user_model->get_permissions((int) $user['role_id']);
    $_SESSION['last_activity']        = time();

    // A user with a temporary password must choose a new one before doing anything else
    $this_page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($_SESSION['must_change_password'] === 1 && !in_array($this_page, ['change_password.php', 'logout.php'], true)) {
        set_flash('info', 'Please change your temporary password to continue.');
        redirect('change_password.php');
    }
}

// Page needs a specific permission. Example: require_permission('resident.create');
function require_permission(string $code): void
{
    global $audit;
    require_login();
    if (!has_permission($code)) {
        $audit->record(current_user_id(), 'access_denied', 'security', null, null, 'Missing permission: ' . $code);
        render_error_page(403, 'Access Denied', 'You do not have permission to open this page.');
    }
}

// Page belongs to one role only. Example: require_role('admin');
function require_role(string $role): void
{
    global $audit;
    require_login();
    if (($_SESSION['role'] ?? '') !== $role) {
        $audit->record(current_user_id(), 'access_denied', 'security', null, null, 'Wrong role for page: needs ' . $role);
        render_error_page(403, 'Access Denied', 'You do not have permission to open this page.');
    }
}

// For login/register pages: users who are already logged in go to their dashboard
function require_guest(): void
{
    if (is_logged_in()) {
        $dashboard = dashboard_path($_SESSION['role'] ?? '');
        redirect($dashboard !== '' ? $dashboard : 'index.php');
    }
}
