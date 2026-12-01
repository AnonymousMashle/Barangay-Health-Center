<?php
// ============================================================
// File: login.php
// ============================================================

require_once __DIR__ . '/includes/auth.php';
require_guest();                         // already logged in? go to the dashboard

$errors   = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $username = post_value('username');
    // Passwords are NOT trimmed: spaces can be part of a password
    $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';

    if ($username === '' || $password === '') {
        $errors[] = 'Please enter your username and password.';
    } else {
        $max_attempts = (int) get_setting($pdo, 'max_login_attempts', '5');
        $lock_minutes = (int) get_setting($pdo, 'lockout_minutes', '15');
        $user = $user_model->find_by_username($username);

        if (!$user) {
            // Unknown username. We still check a dummy hash so the page takes the same time as a real
            // check. Otherwise an attacker could measure the delay to discover valid usernames.
            password_verify($password, '$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi');
            $audit->record(null, 'login_failed', 'auth', null, null, 'Failed login: unknown username', $username);
            $errors[] = 'Invalid username or password.';

        } elseif ($user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
            $minutes_left = (int) ceil((strtotime($user['locked_until']) - time()) / 60);
            $audit->record((int) $user['id'], 'login_blocked', 'auth', 'user', (int) $user['id'], 'Login attempt while account is locked');
            $errors[] = 'Too many failed attempts. Please try again in ' . $minutes_left . ' minute(s).';

        } elseif (!password_verify($password, $user['password_hash'])) {
            $user_model->register_failed_login($user, $max_attempts, $lock_minutes);
            $audit->record((int) $user['id'], 'login_failed', 'auth', 'user', (int) $user['id'], 'Failed login: wrong password', $username);
            $errors[] = 'Invalid username or password.';

        } elseif ($user['status'] === 'pending') {
            // Password was correct, so it is safe to explain the status
            $errors[] = 'Your registration is waiting for verification by the health center. Please visit the health center so staff can confirm your identity.';

        } elseif ($user['status'] !== 'active') {
            $audit->record((int) $user['id'], 'login_blocked', 'auth', 'user', (int) $user['id'], 'Login attempt on a deactivated account');
            $errors[] = 'Your account has been deactivated. Please contact the health center.';

        } else {
            // SUCCESS
            $permissions = $user_model->get_permissions((int) $user['role_id']);
            login_user($user, $permissions);
            $user_model->record_successful_login((int) $user['id']);
            $audit->record((int) $user['id'], 'login_success', 'auth', 'user', (int) $user['id'], 'User logged in');

            if ((int) $user['must_change_password'] === 1) {
                redirect('change_password.php');
            }
            redirect(dashboard_path($user['role_name']));
        }
    }
}

$page_title  = 'Login';
$show_layout = false;                    // login page has no sidebar
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-card card shadow-sm">
    <div class="card-body p-4">
        <div class="text-center mb-4">
            <i class="bi bi-heart-pulse-fill auth-logo"></i>
            <h1 class="h4 mt-2 mb-1"><?php echo e(APP_SHORT_NAME); ?></h1>
            <p class="text-muted small mb-0">Barangay Health Services and Community Health Monitoring System</p>
        </div>

        <?php if ($errors) : ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error) : ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(url('login.php')); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" maxlength="50"
                       value="<?php echo e($username); ?>" required autofocus autocomplete="username">
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" maxlength="100"
                       required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-box-arrow-in-right me-1"></i>Log in
            </button>
        </form>

        <hr>
        <p class="text-center small mb-1">New resident? <a href="<?php echo e(url('register.php')); ?>">Create an account</a></p>
        <p class="text-center small mb-0"><a href="<?php echo e(url('privacy.php')); ?>">Privacy Notice</a></p>
    </div>
</div>

<?php if (APP_DEBUG) : ?>
    <!-- Shown ONLY while APP_DEBUG is true. Turn APP_DEBUG off before the real demo. -->
    <div class="auth-card card mt-3 border-warning">
        <div class="card-body small">
            <strong>Demo accounts</strong> (development only) &mdash; password for all: <code>Password@123</code><br>
            <code>admin</code> &middot; <code>bhw.rosa</code> &middot; <code>nurse.liza</code> &middot;
            <code>mho.ramos</code> &middot; <code>maria.delacruz</code>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
