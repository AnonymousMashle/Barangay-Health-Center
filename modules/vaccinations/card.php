<?php
// ============================================================
// File: modules/vaccinations/card.php
// A resident's vaccination card: progress per vaccine and the full history.
// Needs permission: vaccination.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('vaccination.view');

$resident_model = new Resident($pdo);
$vacc_model     = new Vaccination($pdo);

$id       = (int) get_value('id');
$resident = $resident_model->find($id);
if (!$resident) {
    render_error_page(404, 'Resident Not Found', 'That resident record does not exist.');
}

$progress = $vacc_model->progress_for_resident($id);
$records  = $vacc_model->records_for_resident($id);

$page_title = 'Vaccination Card';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e(Resident::full_name($resident)); ?></h2>
        <span class="text-muted"><?php echo e($resident['resident_no']); ?> &middot; <?php echo e(calculate_age($resident['birth_date'])); ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/residents/view.php?id=' . $id)); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Resident profile</a>
        <?php if (has_permission('vaccination.record') && $resident['is_active']) : ?>
            <a href="<?php echo e(url('modules/vaccinations/create.php?resident_id=' . $id)); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Record a dose</a>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Vaccination progress</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Vaccine</th><th>Doses</th><th>Last given</th><th>Next dose due</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($progress as $p) : ?>
                    <tr>
                        <td><?php echo e($p['name']); ?></td>
                        <td><?php echo e($p['last_dose'] . ' of ' . $p['total_doses']); ?></td>
                        <td><?php echo e(format_date($p['last_date'])); ?></td>
                        <td><?php echo $p['complete'] ? '—' : e(format_date($p['next_due_date'])); ?></td>
                        <td>
                            <?php if ($p['complete']) : ?>
                                <span class="badge bg-success">Complete</span>
                            <?php elseif ($p['overdue']) : ?>
                                <span class="badge bg-danger">Overdue</span>
                            <?php else : ?>
                                <span class="badge bg-primary">In progress</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$progress) : ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">No vaccinations recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">All doses</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Date given</th><th>Vaccine</th><th>Dose</th><th>Batch / lot</th><th>Given by</th><th>Remarks</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($records as $r) : ?>
                    <tr class="<?php echo $r['status'] === 'voided' ? 'text-muted' : ''; ?>">
                        <td class="text-nowrap"><?php echo e(format_date($r['date_given'])); ?></td>
                        <td><?php echo e($r['vaccine_name']); ?> <?php echo $r['status'] === 'voided' ? '<span class="badge bg-danger">Voided</span>' : ''; ?></td>
                        <td><?php echo e($r['dose_number'] . ' of ' . $r['total_doses']); ?></td>
                        <td><?php echo e($r['batch_lot_no'] ?? '—'); ?></td>
                        <td><?php echo e($r['administered_by_name']); ?></td>
                        <td><?php echo e($r['remarks'] ?? ''); ?></td>
                        <td class="text-end">
                            <?php if (has_permission('vaccination.record') && $r['status'] === 'valid') : ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?php echo e(url('modules/vaccinations/edit.php?id=' . (int) $r['id'])); ?>">Edit</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$records) : ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">Nothing recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
