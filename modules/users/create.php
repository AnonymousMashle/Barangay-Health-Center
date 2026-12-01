<?php
// ============================================================
// File: modules/users/create.php
// Create a STAFF account (admin, BHW, nurse, municipal officer).
// The system makes a temporary password; the user must change it at first login.
// Resident accounts are not created here: residents register themselves
// and staff verify them in "Account Verification".
// Needs permission: user.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('user.manage');

$staff_roles    = $user_model->staff_roles();
$allowed_roles  = array_map('intval', array_column($staff_roles, 'id'));
$errors         = [];
$form           = ['full_name' => '', 'username' => '', 'email' => '', 'role_id' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $form['full_name'] = post_value('full_name');
    $form['username']  = post_value('username');
    $form['email']     = post_value('email');
    $form['role_id']   = (int) post_value('role_id');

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
    if (!in_array($form['role_id'], $allowed_roles, true)) {
        $errors[] = 'Please choose a valid role.';
    }
    if (!$errors && $user_model->username_exists($form['username'])) {
        $errors[] = 'That username is already taken.';
    }
    if (!$errors && $user_model->email_exists($form['email'])) {
        $errors[] = 'That email address is already used by another account.';
    }

    if (!$errors) {
        $temp_password = generate_temp_password();
        try {
            $new_id = $user_model->create_user([
                'role_id'                => $form['role_id'],
                'username'               => $form['username'],
                'email'                  => $form['email'],
                'password_hash'          => password_hash($temp_password, PASSWORD_DEFAULT),
                'full_name'              => $form['full_name'],
                'status'                 => 'active',
                'must_change_password'   => 1,
                'privacy_notice_version' => get_setting($pdo, 'privacy_notice_version', '1.0'),
            ]);
            $audit->record(current_user_id(), 'user_created', 'users', 'user', $new_id, 'Staff account created: ' . $form['username']);

            // The temporary password is shown ONCE on the next page. It is never stored in readable form.
            set_flash('warning', 'Account created for ' . $form['username'] . '. Temporary password: ' . $temp_password
                . ' (write it down now; it will not be shown again. The user must change it at first login.)');
            redirect('modules/users/index.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'That username or email is already in use.';
            } else {
                error_log('Create user failed: ' . $e->getMessage());
                $errors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}

$page_title = 'Add Staff Account';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row">
    <div class="col-lg-7">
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
                <form method="post" action="<?php echo e(url('modules/users/create.php')); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full name <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100"
                               value="<?php echo e($form['full_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="username" class="form-label">Username <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="username" name="username" maxlength="30"
                               value="<?php echo e($form['username']); ?>" required>
                        <div class="form-text">4 to 30 characters: letters, numbers, dot and underscore.</div>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email <span class="required-mark">*</span></label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100"
                               value="<?php echo e($form['email']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="role_id" class="form-label">Role <span class="required-mark">*</span></label>
                        <select class="form-select" id="role_id" name="role_id" required>
                            <option value="">Choose a role...</option>
                            <?php foreach ($staff_roles as $role) : ?>
                                <option value="<?php echo e($role['id']); ?>" <?php echo $form['role_id'] === (int) $role['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($role['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="alert alert-info small">A temporary password will be generated and shown once after you save.</div>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Create account</button>
                    <a href="<?php echo e(url('modules/users/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
