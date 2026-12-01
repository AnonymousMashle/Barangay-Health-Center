<?php
// ============================================================
// File: modules/medicines/view.php
// One medicine: batches and recent history. Needs permission: medicine.view
// (Deactivate / reactivate needs: medicine.manage)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.view');

$medicine_model = new Medicine($pdo);

$id       = (int) get_value('id');
$medicine = $medicine_model->find($id);
if (!$medicine) {
    render_error_page(404, 'Medicine Not Found', 'That medicine does not exist.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('medicine.manage');
    $action = post_value('action');
    if ($action === 'deactivate' || $action === 'reactivate') {
        $medicine_model->set_active($id, $action === 'reactivate');
        $audit->record(current_user_id(), 'medicine_' . $action . 'd', 'medicines', 'medicine', $id, 'Medicine ' . $action . 'd: ' . $medicine['name']);
        set_flash('success', 'Medicine ' . $action . 'd.');
    }
    redirect('modules/medicines/view.php?id=' . $id);
}

$near_days = (int) get_setting($pdo, 'near_expiry_days', '60');
$today     = date('Y-m-d');
$near_date = date('Y-m-d', strtotime('+' . $near_days . ' days'));
$batches   = $medicine_model->batches($id);
$history   = $medicine_model->search_history($id, '', '', '', '', 10, 0);

$available = 0;
foreach ($batches as $b) {
    if ($b['expiry_date'] >= $today) {
        $available += (int) $b['quantity_on_hand'];
    }
}

$page_title = 'Medicine';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e($medicine['name']); ?>
            <?php echo $medicine['is_active'] ? '<span class="badge bg-success fs-6">Active</span>' : '<span class="badge bg-secondary fs-6">Inactive</span>'; ?>
            <?php echo ($available <= (int) $medicine['reorder_level'] && $medicine['is_active']) ? '<span class="badge bg-danger fs-6">LOW STOCK</span>' : ''; ?></h2>
        <div class="text-muted"><?php echo e(trim(($medicine['generic_name'] ?? '') . ' ' . ($medicine['form'] ? '(' . $medicine['form'] . ')' : ''))); ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <?php if (has_permission('medicine.manage')) : ?>
            <a href="<?php echo e(url('modules/medicines/stock_in.php?medicine_id=' . $id)); ?>" class="btn btn-success"><i class="bi bi-box-arrow-in-down me-1"></i>Stock in</a>
            <a href="<?php echo e(url('modules/medicines/form.php?id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>Edit</a>
        <?php endif; ?>
        <?php if (has_permission('medicine.distribute')) : ?>
            <a href="<?php echo e(url('modules/medicines/distribute.php?medicine_id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-person-heart me-1"></i>Distribute</a>
            <a href="<?php echo e(url('modules/medicines/stock_out.php?medicine_id=' . $id)); ?>" class="btn btn-outline-danger"><i class="bi bi-box-arrow-up me-1"></i>Stock out</a>
        <?php endif; ?>
        <?php if (has_permission('medicine.manage')) : ?>
            <form method="post" action="<?php echo e(url('modules/medicines/view.php?id=' . $id)); ?>" class="d-inline">
                <?php echo csrf_field(); ?>
                <?php if ($medicine['is_active']) : ?>
                    <input type="hidden" name="action" value="deactivate">
                    <button type="submit" class="btn btn-outline-danger" data-confirm="Deactivate <?php echo e($medicine['name']); ?>? It can no longer be distributed.">Deactivate</button>
                <?php else : ?>
                    <input type="hidden" name="action" value="reactivate">
                    <button type="submit" class="btn btn-outline-success" data-confirm="Reactivate <?php echo e($medicine['name']); ?>?">Reactivate</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <?php
    echo stat_card('Available (unexpired)', $available . ' ' . $medicine['unit'], $available <= (int) $medicine['reorder_level'] ? 'red' : 'green', 'bi-box-seam');
    echo stat_card('Low-stock level', $medicine['reorder_level'], '', 'bi-exclamation-triangle');
    ?>
</div>

<div class="card mb-3">
    <div class="card-header">Batches</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Batch no.</th><th>Expiry date</th><th>Quantity</th><th>Condition</th></tr></thead>
            <tbody>
                <?php foreach ($batches as $b) : ?>
                    <tr>
                        <td><?php echo e($b['batch_no']); ?></td>
                        <td><?php echo e(format_date($b['expiry_date'])); ?></td>
                        <td><?php echo e($b['quantity_on_hand'] . ' ' . $medicine['unit']); ?></td>
                        <td>
                            <?php if ((int) $b['quantity_on_hand'] === 0) : ?><span class="badge bg-secondary">Empty</span>
                            <?php elseif ($b['expiry_date'] < $today) : ?><span class="badge bg-danger">Expired</span>
                            <?php elseif ($b['expiry_date'] <= $near_date) : ?><span class="badge bg-warning text-dark">Expiring soon</span>
                            <?php else : ?><span class="badge bg-success">Good</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$batches) : ?><tr><td colspan="4" class="text-center text-muted py-3">No stock recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Recent transactions</span>
        <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/medicines/transactions.php?medicine_id=' . $id)); ?>">Full history</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Date and time</th><th>Type</th><th>Quantity</th><th>Batch</th><th>Resident</th><th>By</th></tr></thead>
            <tbody>
                <?php foreach ($history as $h) : ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e(format_datetime($h['created_at'])); ?></td>
                        <td><?php echo e(Medicine::TYPES[$h['transaction_type']]); ?></td>
                        <td><?php echo e(($h['transaction_type'] === 'stock_in' ? '+' : '−') . $h['quantity']); ?></td>
                        <td><?php echo e($h['batch_no']); ?></td>
                        <td><?php echo e($h['resident_id'] ? Resident::full_name($h) : '—'); ?></td>
                        <td><?php echo e($h['performed_by_name']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history) : ?><tr><td colspan="6" class="text-center text-muted py-3">No transactions yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
