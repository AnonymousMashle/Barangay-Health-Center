<?php
// ============================================================
// File: modules/consultations/index.php
// Consultation list: search by resident, filter by date and status.
// Needs permission: consultation.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Consultation.php';
require_permission('consultation.view');

$consult_model = new Consultation($pdo);

$q         = get_value('q');
$date_from = get_value('date_from');
$date_to   = get_value('date_to');
$status    = get_value('status');
if (!in_array($status, ['active', 'voided', 'all'], true)) {
    $status = 'active';
}
$per_page = 10;
$page     = get_page_number();

$total = $consult_model->count_consultations($q, $date_from, $date_to, $status);
$rows  = $consult_model->search_consultations($q, $date_from, $date_to, $status, $per_page, ($page - 1) * $per_page);

$page_title = 'Consultations';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/consultations/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="q" class="form-label">Search</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100"
                       placeholder="Resident name, number or complaint" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="date_from" class="form-label">From</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo e(is_valid_date($date_from) ? $date_from : ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="date_to" class="form-label">To</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo e(is_valid_date($date_to) ? $date_to : ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <?php foreach (['active' => 'Active', 'voided' => 'Voided', 'all' => 'All'] as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/consultations/index.php')); ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<?php if (has_permission('consultation.create')) : ?>
    <div class="mb-3">
        <a href="<?php echo e(url('modules/consultations/create.php')); ?>" class="btn btn-success">
            <i class="bi bi-plus-lg me-1"></i>New consultation
        </a>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Resident</th><th>Main complaint</th><th>Assessment</th><th>Recorded by</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr class="<?php echo $row['status'] === 'voided' ? 'text-muted' : ''; ?>">
                        <td class="text-nowrap"><?php echo e(format_date($row['consultation_date'])); ?></td>
                        <td>
                            <?php echo e(Resident::full_name($row)); ?>
                            <div class="small text-muted"><?php echo e($row['resident_no']); ?></div>
                        </td>
                        <td><?php echo e($row['chief_complaint']); ?></td>
                        <td><?php echo $row['assessment'] ? '<span class="badge bg-success">Recorded</span>' : '<span class="badge bg-warning text-dark">Waiting for nurse</span>'; ?></td>
                        <td><?php echo e($row['created_by_name']); ?></td>
                        <td><?php echo $row['status'] === 'active' ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Voided</span>'; ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/consultations/view.php?id=' . (int) $row['id'])); ?>"><i class="bi bi-eye me-1"></i>View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No consultations found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> consultation(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'date_from' => $date_from, 'date_to' => $date_to, 'status' => $status]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
