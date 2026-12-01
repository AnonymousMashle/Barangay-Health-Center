<?php
// ============================================================
// File: modules/accounts/verify.php
// Link ONE pending resident account to ONE resident record.
// Needs permission: account.verify
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('account.verify');

$id      = (int) get_value('id');
$account = $user_model->find_by_id($id);

// Must be a pending, unlinked resident account
if (!$account || $account['role_name'] !== 'resident' || $account['status'] !== 'pending' || $account['resident_id'] !== null) {
    set_flash('danger', 'That registration is not waiting for verification.');
    redirect('modules/accounts/pending.php');
}

// ----- Link action -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $resident_id = (int) post_value('resident_id');
    $resident    = $user_model->find_resident_basic($resident_id);

    if (!$resident || (int) $resident['is_active'] !== 1) {
        set_flash('danger', 'Please choose a valid resident record.');
    } elseif ((int) $resident['linked_accounts'] > 0) {
        set_flash('danger', 'That resident already has an account.');
    } else {
        try {
            if ($user_model->link_resident($id, $resident_id)) {
                $audit->record(current_user_id(), 'account_verified', 'accounts', 'user', $id,
                    'Account linked to resident ' . $resident['resident_no']);
                set_flash('success', 'Account verified and linked to ' . $resident['resident_no'] . '. The resident can now log in.');
                redirect('modules/accounts/pending.php');
            }
            set_flash('danger', 'The account could not be linked. It may have been processed already.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                set_flash('danger', 'That resident already has an account.');
            } else {
                error_log('Link resident failed: ' . $e->getMessage());
                set_flash('danger', 'Something went wrong. Please try again.');
            }
        }
    }
    redirect('modules/accounts/verify.php?id=' . $id);
}

// ----- Search residents by name -----
$q       = get_value('q');
$results = [];
$searched = false;
if (mb_strlen($q) >= 2) {
    $searched = true;
    $results  = $user_model->find_unlinked_residents($q, 20);
}

$page_title = 'Verify Account';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-header">Registration details</div>
    <ul class="list-group list-group-flush">
        <li class="list-group-item">Name entered: <strong><?php echo e($account['full_name']); ?></strong></li>
        <li class="list-group-item">Username: <?php echo e($account['username']); ?></li>
        <li class="list-group-item">Email: <?php echo e($account['email']); ?></li>
        <li class="list-group-item">Registered: <?php echo e(format_datetime($account['created_at'])); ?></li>
    </ul>
</div>

<div class="card">
    <div class="card-header">Find the matching resident record</div>
    <div class="card-body">
        <p class="small text-muted">Check the person's ID first. Only residents without an account are shown.</p>
        <form method="get" action="<?php echo e(url('modules/accounts/verify.php')); ?>" class="row g-2 mb-3">
            <input type="hidden" name="id" value="<?php echo e($id); ?>">
            <div class="col-12 col-md-8">
                <input type="text" class="form-control" name="q" maxlength="100"
                       placeholder="Type at least 2 letters of the resident's name" value="<?php echo e($q); ?>" required>
            </div>
            <div class="col-12 col-md-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/accounts/pending.php')); ?>" class="btn btn-outline-secondary">Back</a>
            </div>
        </form>

        <?php if ($searched) : ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Resident no.</th><th>Name</th><th>Birth date</th><th>Sex</th><th>Address</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($results as $r) :
                            $full_name = trim($r['first_name'] . ' ' . ($r['middle_name'] ?? '') . ' ' . $r['last_name']);
                            ?>
                            <tr>
                                <td><?php echo e($r['resident_no']); ?></td>
                                <td><?php echo e($full_name); ?></td>
                                <td><?php echo e(format_date($r['birth_date'])); ?></td>
                                <td><?php echo e($r['sex']); ?></td>
                                <td><?php echo e($r['address']); ?></td>
                                <td class="text-end">
                                    <form method="post" action="<?php echo e(url('modules/accounts/verify.php?id=' . $id)); ?>" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="resident_id" value="<?php echo e($r['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-success"
                                                data-confirm="Link the account of <?php echo e($account['full_name']); ?> to <?php echo e($full_name); ?> (<?php echo e($r['resident_no']); ?>)?">
                                            <i class="bi bi-link-45deg me-1"></i>Link
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$results) : ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">
                                No matching resident without an account. If the person is not registered yet, a BHW must register them first.
                            </td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
