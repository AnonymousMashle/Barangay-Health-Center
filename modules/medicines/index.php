<?php
// ============================================================
// File: modules/medicines/index.php
// Medicine stock list with low-stock, near-expiry and expired alerts.
// Needs permission: medicine.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.view');

$medicine_model = new Medicine($pdo);
$near_days      = (int) get_setting($pdo, 'near_expiry_days', '60');

$q        = get_value('q');
$status   = get_value('status');
if (!in_array($status, ['active', 'inactive', 'all'], true)) {
    $status = 'active';
}
$low_only = get_value('low') === '1';
$per_page = 10;
$page     = get_page_number();

$total = $medicine_model->count_medicines($q, $status, $low_only);
$rows  = $medicine_model->search_medicines($q, $status, $low_only, $per_page, ($page - 1) * $per_page);

$low_count     = $medicine_model->low_stock_count();
$near_expiry   = $medicine_model->near_expiry_list($near_days, 5);
$expired_stock = $medicine_model->expired_list(5);

$page_title = 'Medicine Inventory';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row g-3 mb-3">
    <?php
    echo stat_card('Medicines at low stock', $low_count, $low_count > 0 ? 'red' : 'green', 'bi-exclamation-triangle');
    echo stat_card('Batches expiring within ' . $near_days . ' days', count($near_expiry), count($near_expiry) > 0 ? 'orange' : 'green', 'bi-hourglass-split');
    echo stat_card('Expired batches still in stock', count($expired_stock), count($expired_stock) > 0 ? 'red' : 'green', 'bi-x-octagon');
    ?>
</div>

<?php if ($near_expiry || $expired_stock) : ?>
    <div class="row g-3 mb-3">
        <?php if ($expired_stock) : ?>
            <div class="col-lg-6">
                <div class="alert alert-danger mb-0">
                    <strong>Expired stock (remove with "Stock out"):</strong>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($expired_stock as $b) : ?>
                            <li><?php echo e($b['name'] . ' - batch ' . $b['batch_no'] . ' - ' . $b['quantity_on_hand'] . ' ' . $b['unit'] . ' (expired ' . format_date($b['expiry_date']) . ')'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($near_expiry) : ?>
            <div class="col-lg-6">
                <div class="alert alert-warning mb-0">
                    <strong>Expiring soon:</strong>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($near_expiry as $b) : ?>
                            <li><?php echo e($b['name'] . ' - batch ' . $b['batch_no'] . ' - ' . $b['quantity_on_hand'] . ' ' . $b['unit'] . ' (expires ' . format_date($b['expiry_date']) . ')'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/medicines/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="q" class="form-label">Search</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100" placeholder="Medicine name" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="low" name="low" value="1" <?php echo $low_only ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="low">Low stock only</label>
                </div>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php if (has_permission('medicine.manage')) : ?>
        <a href="<?php echo e(url('modules/medicines/form.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Add medicine</a>
        <a href="<?php echo e(url('modules/medicines/stock_in.php')); ?>" class="btn btn-outline-success"><i class="bi bi-box-arrow-in-down me-1"></i>Stock in</a>
    <?php endif; ?>
    <?php if (has_permission('medicine.distribute')) : ?>
        <a href="<?php echo e(url('modules/medicines/distribute.php')); ?>" class="btn btn-primary"><i class="bi bi-person-heart me-1"></i>Distribute to a resident</a>
        <a href="<?php echo e(url('modules/medicines/stock_out.php')); ?>" class="btn btn-outline-danger"><i class="bi bi-box-arrow-up me-1"></i>Stock out</a>
    <?php endif; ?>
    <a href="<?php echo e(url('modules/medicines/transactions.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-clock-history me-1"></i>Transaction history</a>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Medicine</th><th>Form</th><th>Available</th><th>Low-stock level</th><th>Nearest expiry</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row) :
                    $is_low = (int) $row['available'] <= (int) $row['reorder_level'];
                    ?>
                    <tr>
                        <td><?php echo e($row['name']); ?><div class="small text-muted"><?php echo e($row['generic_name'] ?? ''); ?></div></td>
                        <td><?php echo e($row['form'] ?? '—'); ?></td>
                        <td>
                            <strong><?php echo e($row['available'] . ' ' . $row['unit']); ?></strong>
                            <?php echo $is_low && $row['is_active'] ? '<span class="badge bg-danger ms-1">LOW STOCK</span>' : ''; ?>
                            <?php echo (int) $row['expired_qty'] > 0 ? '<div class="small text-danger">+ ' . e($row['expired_qty']) . ' expired</div>' : ''; ?>
                        </td>
                        <td><?php echo e($row['reorder_level']); ?></td>
                        <td><?php echo e(format_date($row['nearest_expiry'])); ?></td>
                        <td><?php echo $row['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/medicines/view.php?id=' . (int) $row['id'])); ?>"><i class="bi bi-eye me-1"></i>View</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?><tr><td colspan="7" class="text-center text-muted py-4">No medicines found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> medicine(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'status' => $status, 'low' => $low_only ? '1' : '']); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
