<?php
// ============================================================
// File: modules/medicines/transactions.php
// Full stock transaction and distribution history, with filters.
// Needs permission: medicine.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.view');

$medicine_model = new Medicine($pdo);

$medicine_id = (int) get_value('medicine_id');
$type        = get_value('type');
$date_from   = get_value('date_from');
$date_to     = get_value('date_to');
$q           = get_value('q');
$per_page    = 15;
$page        = get_page_number();

$total = $medicine_model->count_history($medicine_id, $type, $date_from, $date_to, $q);
$rows  = $medicine_model->search_history($medicine_id, $type, $date_from, $date_to, $q, $per_page, ($page - 1) * $per_page);
$medicines = $medicine_model->active_list();

$page_title = 'Medicine Transaction History';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/medicines/transactions.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="q" class="form-label">Resident or batch</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="medicine_id" class="form-label">Medicine</label>
                <select class="form-select" id="medicine_id" name="medicine_id">
                    <option value="0">All</option>
                    <?php foreach ($medicines as $m) : ?>
                        <option value="<?php echo e($m['id']); ?>" <?php echo $medicine_id === (int) $m['id'] ? 'selected' : ''; ?>><?php echo e($m['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="type" class="form-label">Type</label>
                <select class="form-select" id="type" name="type">
                    <option value="">All</option>
                    <?php foreach (Medicine::TYPES as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $type === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="date_from" class="form-label">From</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo e(is_valid_date($date_from) ? $date_from : ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="date_to" class="form-label">To</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo e(is_valid_date($date_to) ? $date_to : ''); ?>">
            </div>
            <div class="col-12 col-md-1 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
                <a href="<?php echo e(url('modules/medicines/transactions.php')); ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="mb-3"><a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to stock</a></div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date and time</th><th>Type</th><th>Medicine</th><th>Batch</th><th>Quantity</th><th>Balance after</th><th>Resident</th><th>Remarks</th><th>By</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $h) : ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e(format_datetime($h['created_at'])); ?></td>
                        <td>
                            <?php $colors = ['stock_in' => 'success', 'distribution' => 'primary', 'stock_out' => 'danger']; ?>
                            <span class="badge bg-<?php echo e($colors[$h['transaction_type']]); ?>"><?php echo e(Medicine::TYPES[$h['transaction_type']]); ?></span>
                        </td>
                        <td><?php echo e($h['medicine_name']); ?></td>
                        <td><?php echo e($h['batch_no']); ?></td>
                        <td><?php echo e(($h['transaction_type'] === 'stock_in' ? '+' : '−') . $h['quantity'] . ' ' . $h['unit']); ?></td>
                        <td><?php echo e($h['balance_after']); ?></td>
                        <td><?php echo e($h['resident_id'] ? Resident::full_name($h) . ' (' . $h['resident_no'] . ')' : '—'); ?></td>
                        <td><?php echo e($h['remarks'] ?? ''); ?></td>
                        <td><?php echo e($h['performed_by_name']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?><tr><td colspan="9" class="text-center text-muted py-4">No transactions found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> transaction(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'medicine_id' => $medicine_id, 'type' => $type, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
