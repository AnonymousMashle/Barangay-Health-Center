<?php
// ============================================================
// File: change_password.php
// Any logged-in user can change their own password here.
// Users with a temporary password are sent here first.
// ============================================================

require_once __DIR__ . '/includes/auth.php';
require_login();

$errors = [];
$forced = ($_SESSION['must_change_password'] ?? 0) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $current = (isset($_POST['current_password']) && is_string($_POST['current_password'])) ? $_POST['current_password'] : '';
    $new     = (isset($_POST['new_password']) && is_string($_POST['new_password'])) ? $_POST['new_password'] : '';
    $confirm = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';

    $account = $user_model->find_by_id(current_user_id());

    if (!$account || !password_verify($current, $account['password_hash'])) {
        $errors[] = 'Your current password is not correct.';
    }
    foreach (password_errors($new) as $problem) {
        $errors[] = $problem;
    }
    if ($new !== $confirm) {
        $errors[] = 'The new passwords do not match.';
    }
    if ($new === $current) {
        $errors[] = 'The new password must be different from the current password.';
    }

    if (!$errors) {
        $user_model->set_password(current_user_id(), password_hash($new, PASSWORD_DEFAULT), false);
        session_regenerate_id(true);                     // new session ID after a security change
        $_SESSION['must_change_password'] = 0;
        $audit->record(current_user_id(), 'password_changed', 'auth', 'user', current_user_id(), 'User changed own password');
        set_flash('success', 'Your password has been changed.');
        redirect(dashboard_path($_SESSION['role']));
    }
}

$page_title = 'Change Password';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row">
    <div class="col-lg-6">
        <?php if ($forced) : ?>
            <div class="alert alert-warning">You are using a temporary password. Please choose a new password to continue.</div>
        <?php endif; ?>

        <?php if ($errors) : ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error) : ?>
                        <li><?php echo e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post" action="<?php echo e(url('change_password.php')); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password"
                               maxlength="100" required autocomplete="current-password">
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password"
                               maxlength="72" required autocomplete="new-password">
                        <div class="form-text">At least 8 characters, with letters and numbers.</div>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Confirm new password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               maxlength="72" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-key me-1"></i>Change password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
