<?php
// ============================================================
// File: register.php
// Residents can create their own account here.
// The account starts as "pending" and has NO access until staff verify the person
// and link the account to a resident record. The role is always "resident":
// it is never taken from the form, so nobody can register as staff.
// ============================================================

require_once __DIR__ . '/includes/auth.php';
require_guest();

$errors = [];
$form   = ['full_name' => '', 'username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $form['full_name'] = post_value('full_name');
    $form['username']  = post_value('username');
    $form['email']     = post_value('email');
    $password          = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
    $confirm           = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';
    $consent           = post_value('consent') === '1';

    // ----- Server-side validation (JavaScript is not enough) -----
    $name_length = mb_strlen($form['full_name']);
    if ($name_length < 2 || $name_length > 100) {
        $errors[] = 'Full name must be between 2 and 100 characters.';
    }
    if (!preg_match('/^[A-Za-z0-9._]{4,30}$/', $form['username'])) {
        $errors[] = 'Username must be 4 to 30 characters and use only letters, numbers, dots and underscores.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 100) {
        $errors[] = 'Please enter a valid email address.';
    }
    foreach (password_errors($password) as $problem) {
        $errors[] = $problem;
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }
    if (!$consent) {
        $errors[] = 'You must read and accept the Privacy Notice to register.';
    }

    // ----- Duplicates -----
    if (!$errors) {
        if ($user_model->username_exists($form['username'])) {
            $errors[] = 'That username is already taken. Please choose another.';
        }
        if ($user_model->email_exists($form['email'])) {
            $errors[] = 'That email address is already registered.';
        }
    }

    // ----- Save -----
    if (!$errors) {
        try {
            $new_id = $user_model->create_user([
                'role_id'                => $user_model->get_role_id('resident'),   // always resident
                'username'               => $form['username'],
                'email'                  => $form['email'],
                'password_hash'          => password_hash($password, PASSWORD_DEFAULT),
                'full_name'              => $form['full_name'],
                'status'                 => 'pending',                               // no access yet
                'must_change_password'   => 0,
                'privacy_notice_version' => get_setting($pdo, 'privacy_notice_version', '1.0'),
            ]);
            $audit->record($new_id, 'user_registered', 'auth', 'user', $new_id, 'Resident account registered (pending verification)');
            set_flash('success', 'Registration received. Please visit the health center so staff can verify your identity. You can log in after your account is verified.');
            redirect('login.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {            // two people registered the same name at the same moment
                $errors[] = 'That username or email is already registered.';
            } else {
                error_log('Registration failed: ' . $e->getMessage());
                $errors[] = 'Something went wrong. Please try again later.';
            }
        }
    }
}

$page_title  = 'Create an Account';
$show_layout = false;
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-card card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h4 mb-1">Create a resident account</h1>
        <p class="text-muted small">After you register, health center staff must verify your identity before you can log in.</p>

        <?php if ($errors) : ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error) : ?>
                        <li><?php echo e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(url('register.php')); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="full_name" class="form-label">Full name <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100"
                       value="<?php echo e($form['full_name']); ?>" required>
                <div class="form-text">Write your name exactly as it appears on your ID.</div>
            </div>
            <div class="mb-3">
                <label for="username" class="form-label">Username <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="username" name="username" maxlength="30"
                       value="<?php echo e($form['username']); ?>" required autocomplete="username">
                <div class="form-text">4 to 30 characters: letters, numbers, dot and underscore.</div>
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email <span class="required-mark">*</span></label>
                <input type="email" class="form-control" id="email" name="email" maxlength="100"
                       value="<?php echo e($form['email']); ?>" required autocomplete="email">
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Password <span class="required-mark">*</span></label>
                <input type="password" class="form-control" id="password" name="password" maxlength="72"
                       required autocomplete="new-password">
                <div class="form-text">At least 8 characters, with letters and numbers.</div>
            </div>
            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirm password <span class="required-mark">*</span></label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" maxlength="72"
                       required autocomplete="new-password">
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required>
                <label class="form-check-label small" for="consent">
                    I have read the <a href="<?php echo e(url('privacy.php')); ?>" target="_blank" rel="noopener">Privacy Notice</a>
                    and I agree to the collection and use of my personal information for health center services.
                </label>
            </div>
            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-person-plus me-1"></i>Register
            </button>
        </form>

        <hr>
        <p class="text-center small mb-0">Already registered? <a href="<?php echo e(url('login.php')); ?>">Log in</a></p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
