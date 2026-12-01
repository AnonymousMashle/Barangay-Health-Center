<?php
// ============================================================
// File: modules/accounts/pending.php
// Resident accounts waiting for verification. Needs permission: account.verify
// Staff confirm the person's identity (for example by checking an ID at the
// health center) and then link the account to the right resident record.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('account.verify');

// Reject a registration (the account is deactivated, nothing is deleted)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (post_value('action') === 'reject') {
        $reject_id = (int) post_value('user_id');
        $account   = $user_model->find_by_id($reject_id);

        // Only a pending, unlinked RESIDENT account can be rejected here
        if ($account && $account['role_name'] === 'resident' && $account['status'] === 'pending' && $account['resident_id'] === null) {
            $user_model->set_status($reject_id, 'inactive');
            $audit->record(current_user_id(), 'account_rejected', 'accounts', 'user', $reject_id, 'Resident registration rejected');
            set_flash('success', 'Registration rejected.');
        } else {
            set_flash('danger', 'That registration cannot be rejected.');
        }
    }
    redirect('modules/accounts/pending.php');
}

$pending = $user_model->pending_accounts();

$page_title = 'Account Verification';
require_once __DIR__ . '/../../includes/header.php';
?>

<p class="text-muted">Residents who registered online appear here. Confirm each person's identity, then link the account
   to their resident record. Until then they cannot log in.</p>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Registered</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php foreach ($pending as $row) : ?>
                    <tr>
                        <td><?php echo e($row['full_name']); ?></td>
                        <td><?php echo e($row['username']); ?></td>
                        <td><?php echo e($row['email']); ?></td>
                        <td><?php echo e(format_datetime($row['created_at'])); ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-primary" href="<?php echo e(url('modules/accounts/verify.php?id=' . (int) $row['id'])); ?>">
                                <i class="bi bi-person-check me-1"></i>Review
                            </a>
                            <form method="post" action="<?php echo e(url('modules/accounts/pending.php')); ?>" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="user_id" value="<?php echo e($row['id']); ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                        data-confirm="Reject the registration of <?php echo e($row['full_name']); ?>? They will not be able to log in.">
                                    <i class="bi bi-x-lg me-1"></i>Reject
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pending) : ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No registrations are waiting for verification.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
