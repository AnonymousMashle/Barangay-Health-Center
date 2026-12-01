<?php
// ============================================================
// File: modules/users/edit.php
// Edit a user account, deactivate/reactivate it, or reset its password.
// Needs permission: user.manage
// Safety rules:
//   - you cannot change your own role or status (so you cannot lock yourself out)
//   - resident accounts keep the resident role
//   - a resident account cannot be activated until it is linked to a resident record
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('user.manage');

$id     = (int) get_value('id');
$target = $user_model->find_by_id($id);
if (!$target) {
    render_error_page(404, 'User Not Found', 'That user account does not exist.');
}

$is_self             = ($id === current_user_id());
$is_resident_account = ($target['role_name'] === 'resident');
$staff_roles         = $user_model->staff_roles();
$allowed_roles       = array_map('intval', array_column($staff_roles, 'id'));
$errors              = [];

$form = [
    'full_name' => $target['full_name'],
    'email'     => $target['email'],
    'role_id'   => (int) $target['role_id'],
    'status'    => $target['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');

    if ($action === 'update_details') {
        $form['full_name'] = post_value('full_name');
        $form['email']     = post_value('email');
        if (!$is_self && !$is_resident_account) {
            $form['role_id'] = (int) post_value('role_id');
        }
        if (!$is_self) {
            $form['status'] = post_value('status');
        }

        $name_length = mb_strlen($form['full_name']);
        if ($name_length < 2 || $name_length > 100) {
            $errors[] = 'Full name must be between 2 and 100 characters.';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 100) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!$is_resident_account && !in_array($form['role_id'], $allowed_roles, true)) {
            $errors[] = 'Please choose a valid role.';
        }
        // Allowed statuses: active or inactive. "pending" is allowed only if it already is pending.
        $valid_status = ['active', 'inactive'];
        if ($target['status'] === 'pending') {
            $valid_status[] = 'pending';
        }
        if (!in_array($form['status'], $valid_status, true)) {
            $errors[] = 'Please choose a valid status.';
        }
        if ($is_resident_account && $form['status'] === 'active' && $target['resident_id'] === null) {
            $errors[] = 'This resident account is not linked to a resident record yet. Use Account Verification to link it first.';
        }
        if (!$errors && $user_model->email_exists($form['email'], $id)) {
            $errors[] = 'That email address is already used by another account.';
        }

        if (!$errors) {
            try {
                $user_model->update_user($id, $form['full_name'], $form['email'], $form['role_id'], $form['status']);

                $notes = 'Account details updated';
                if ($form['role_id'] !== (int) $target['role_id']) {
                    $notes .= '; role changed';
                }
                if ($form['status'] !== $target['status']) {
                    $notes .= '; status changed from ' . $target['status'] . ' to ' . $form['status'];
                }
                $audit->record(current_user_id(), 'user_updated', 'users', 'user', $id, $notes);

                set_flash('success', 'Account updated.');
                redirect('modules/users/edit.php?id=' . $id);
            } catch (PDOException $e) {
                error_log('Update user failed: ' . $e->getMessage());
                $errors[] = 'Something went wrong. Please try again.';
            }
        }

    } elseif ($action === 'reset_password') {
        if ($is_self) {
            $errors[] = 'Use "Change Password" for your own account.';
        } else {
            $temp_password = generate_temp_password();
            $user_model->set_password($id, password_hash($temp_password, PASSWORD_DEFAULT), true);
            $audit->record(current_user_id(), 'password_reset', 'users', 'user', $id, 'Password reset by administrator');

            set_flash('warning', 'Temporary password for ' . $target['username'] . ': ' . $temp_password
                . ' (write it down now; it will not be shown again. The user must change it at next login.)');
            redirect('modules/users/edit.php?id=' . $id);
        }
    } else {
        $errors[] = 'Unknown action.';
    }
}

$linked_resident = null;
if ($target['resident_id'] !== null) {
    $linked_resident = $user_model->find_resident_basic((int) $target['resident_id']);
}
$is_locked = $target['locked_until'] !== null && strtotime($target['locked_until']) > time();

$page_title = 'Edit Account';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row g-3">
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

        <?php if ($is_locked) : ?>
            <div class="alert alert-warning">
                This account is locked until <?php echo e(format_datetime($target['locked_until'])); ?> because of too many failed logins.
                Resetting the password unlocks it.
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">Account details</div>
            <div class="card-body">
                <form method="post" action="<?php echo e(url('modules/users/edit.php?id=' . $id)); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_details">

                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" value="<?php echo e($target['username']); ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full name <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100"
                               value="<?php echo e($form['full_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email <span class="required-mark">*</span></label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100"
                               value="<?php echo e($form['email']); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="role_id" class="form-label">Role</label>
                        <?php if ($is_resident_account || $is_self) : ?>
                            <input type="text" class="form-control" value="<?php echo e($target['role_label']); ?>" disabled>
                            <?php if ($is_self) : ?>
                                <div class="form-text">You cannot change your own role.</div>
                            <?php endif; ?>
                        <?php else : ?>
                            <select class="form-select" id="role_id" name="role_id" required>
                                <?php foreach ($staff_roles as $role) : ?>
                                    <option value="<?php echo e($role['id']); ?>" <?php echo $form['role_id'] === (int) $role['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($role['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <?php if ($is_self) : ?>
                            <input type="text" class="form-control" value="<?php echo e(ucfirst($target['status'])); ?>" disabled>
                            <div class="form-text">You cannot deactivate your own account.</div>
                        <?php else : ?>
                            <select class="form-select" id="status" name="status">
                                <option value="active"   <?php echo $form['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive (cannot log in)</option>
                                <?php if ($target['status'] === 'pending') : ?>
                                    <option value="pending" <?php echo $form['status'] === 'pending' ? 'selected' : ''; ?>>Pending verification</option>
                                <?php endif; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Save changes</button>
                    <a href="<?php echo e(url('modules/users/index.php')); ?>" class="btn btn-outline-secondary">Back to list</a>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">Account information</div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item">Role: <strong><?php echo e($target['role_label']); ?></strong></li>
                <li class="list-group-item">Status: <?php echo status_badge($target['status']); ?></li>
                <li class="list-group-item">Last login: <?php echo e(format_datetime($target['last_login_at'])); ?></li>
                <li class="list-group-item">Created: <?php echo e(format_datetime($target['created_at'])); ?></li>
                <li class="list-group-item">Privacy consent: <?php echo e(format_datetime($target['privacy_consent_at'])); ?>
                    (notice v<?php echo e($target['privacy_notice_version'] ?? '-'); ?>)</li>
                <?php if ($is_resident_account) : ?>
                    <li class="list-group-item">Linked resident record:
                        <?php if ($linked_resident) : ?>
                            <strong><?php echo e($linked_resident['resident_no']); ?></strong>
                            (<?php echo e($linked_resident['first_name'] . ' ' . $linked_resident['last_name']); ?>)
                        <?php else : ?>
                            <span class="text-danger">Not linked</span>
                        <?php endif; ?>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <?php if (!$is_self) : ?>
            <div class="card">
                <div class="card-header">Reset password</div>
                <div class="card-body">
                    <p class="small text-muted">Creates a new temporary password and unlocks the account.
                       The user must change it at next login.</p>
                    <form method="post" action="<?php echo e(url('modules/users/edit.php?id=' . $id)); ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="reset_password">
                        <button type="submit" class="btn btn-warning"
                                data-confirm="Reset the password of <?php echo e($target['username']); ?>? The old password will stop working.">
                            <i class="bi bi-key me-1"></i>Reset password
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
