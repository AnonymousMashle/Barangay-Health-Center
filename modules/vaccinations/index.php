<?php
// ============================================================
// File: modules/vaccinations/index.php
// Three tabs: Overdue, Upcoming (next 30 days) and All records.
// Needs permission: vaccination.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('vaccination.view');

$vacc_model = new Vaccination($pdo);

$view = get_value('view');
if (!in_array($view, ['overdue', 'upcoming', 'records'], true)) {
    $view = 'overdue';
}
$q         = get_value('q');
$vaccine   = (int) get_value('vaccine');
$date_from = get_value('date_from');
$date_to   = get_value('date_to');
$per_page  = 10;
$page      = get_page_number();
$offset    = ($page - 1) * $per_page;

if ($view === 'records') {
    $total = $vacc_model->count_records($q, $vaccine, $date_from, $date_to);
    $rows  = $vacc_model->search_records($q, $vaccine, $date_from, $date_to, $per_page, $offset);
} else {
    $total = $vacc_model->count_due($view, $q);
    $rows  = $vacc_model->due_list($view, $q, $per_page, $offset);
}
$types = $vacc_model->types(false);

$page_title = 'Vaccination Monitoring';
require_once __DIR__ . '/../../includes/header.php';
?>

<ul class="nav nav-tabs mb-3">
    <?php foreach (['overdue' => 'Overdue', 'upcoming' => 'Upcoming (30 days)', 'records' => 'All records'] as $key => $label) : ?>
        <li class="nav-item">
            <a class="nav-link <?php echo $view === $key ? 'active' : ''; ?>" href="<?php echo e(url('modules/vaccinations/index.php?view=' . $key)); ?>"><?php echo e($label); ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/vaccinations/index.php')); ?>" class="row g-2 align-items-end">
            <input type="hidden" name="view" value="<?php echo e($view); ?>">
            <div class="col-12 col-md-4">
                <label for="q" class="form-label">Search resident</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100" placeholder="Name or resident number" value="<?php echo e($q); ?>">
            </div>
            <?php if ($view === 'records') : ?>
                <div class="col-6 col-md-2">
                    <label for="vaccine" class="form-label">Vaccine</label>
                    <select class="form-select" id="vaccine" name="vaccine">
                        <option value="0">All</option>
                        <?php foreach ($types as $t) : ?>
                            <option value="<?php echo e($t['id']); ?>" <?php echo $vaccine === (int) $t['id'] ? 'selected' : ''; ?>><?php echo e($t['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="date_from" class="form-label">Given from</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo e(is_valid_date($date_from) ? $date_from : ''); ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label for="date_to" class="form-label">Given to</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo e(is_valid_date($date_to) ? $date_to : ''); ?>">
                </div>
            <?php endif; ?>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/vaccinations/index.php?view=' . $view)); ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php if (has_permission('vaccination.record')) : ?>
        <a href="<?php echo e(url('modules/vaccinations/create.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Record a vaccination</a>
    <?php endif; ?>
    <?php if (has_permission('vaccination.types')) : ?>
        <a href="<?php echo e(url('modules/vaccinations/types.php')); ?>" class="btn btn-outline-primary"><i class="bi bi-list-ul me-1"></i>Vaccine types</a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <?php if ($view === 'records') : ?>
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Date given</th><th>Resident</th><th>Vaccine</th><th>Dose</th><th>Next dose</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr class="<?php echo $row['status'] === 'voided' ? 'text-muted' : ''; ?>">
                            <td class="text-nowrap"><?php echo e(format_date($row['date_given'])); ?></td>
                            <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                            <td><?php echo e($row['vaccine_name']); ?></td>
                            <td><?php echo e($row['dose_number'] . ' of ' . $row['total_doses']); ?></td>
                            <td><?php echo e(format_date($row['next_due_date'])); ?></td>
                            <td><?php echo $row['status'] === 'valid' ? '<span class="badge bg-success">Valid</span>' : '<span class="badge bg-danger">Voided</span>'; ?></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/vaccinations/card.php?id=' . (int) $row['resident_id'])); ?>">Card</a>
                                <?php if (has_permission('vaccination.record') && $row['status'] === 'valid') : ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?php echo e(url('modules/vaccinations/edit.php?id=' . (int) $row['id'])); ?>">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No vaccination records found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php else : ?>
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Resident</th><th>Purok</th><th>Contact</th><th>Vaccine</th><th>Last dose</th><th>Next dose due</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                            <td><?php echo e($row['purok'] ?? '—'); ?></td>
                            <td><?php echo e($row['contact_number'] ?? '—'); ?></td>
                            <td><?php echo e($row['vaccine_name']); ?></td>
                            <td><?php echo e($row['dose_number'] . ' of ' . $row['total_doses']); ?></td>
                            <td class="text-nowrap">
                                <span class="badge bg-<?php echo $view === 'overdue' ? 'danger' : 'info text-dark'; ?>"><?php echo e(format_date($row['next_due_date'])); ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/vaccinations/card.php?id=' . (int) $row['resident_id'])); ?>">Card</a>
                                <?php if (has_permission('vaccination.record')) : ?>
                                    <a class="btn btn-sm btn-success" href="<?php echo e(url('modules/vaccinations/create.php?resident_id=' . (int) $row['resident_id'])); ?>">Record dose</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">
                            <?php echo $view === 'overdue' ? 'No overdue vaccinations.' : 'No vaccinations are due in the next 30 days.'; ?>
                        </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> found</span>
        <?php render_pagination($total, $per_page, $page, ['view' => $view, 'q' => $q, 'vaccine' => $vaccine, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
