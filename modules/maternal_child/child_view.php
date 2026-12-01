<?php
// ============================================================
// File: modules/maternal_child/child_view.php
// One child: growth visits and vaccination progress. Needs permission: maternal.view
// (the vaccination summary also needs vaccination.view)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('maternal.view');

$child_model = new ChildHealth($pdo);

$id    = (int) get_value('id');
$child = $child_model->find($id);
if (!$child) {
    render_error_page(404, 'Record Not Found', 'That child health record does not exist.');
}

$visits   = $child_model->visits($id);
$active   = $child['status'] === 'active' && $child['resident_active'];
$progress = has_permission('vaccination.view') ? (new Vaccination($pdo))->progress_for_resident((int) $child['resident_id']) : [];
$today    = date('Y-m-d');

$page_title = 'Child Health Record';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e(Resident::full_name($child)); ?></h2>
        <a href="<?php echo e(url('modules/residents/view.php?id=' . (int) $child['resident_id'])); ?>"><?php echo e($child['resident_no']); ?></a>
        <span class="text-muted">&middot; <?php echo e(calculate_age($child['birth_date'])); ?> &middot; <?php echo e($child['sex']); ?></span>
        <span class="badge bg-<?php echo $child['status'] === 'active' ? 'success' : 'secondary'; ?> ms-1"><?php echo e(ucfirst($child['status'])); ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/maternal_child/index.php?view=children')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <?php if (has_permission('maternal.record_visit') && $active) : ?>
            <a href="<?php echo e(url('modules/maternal_child/child_visit.php?child_id=' . $id)); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Schedule / record a visit</a>
        <?php endif; ?>
        <?php if (has_permission('maternal.manage')) : ?>
            <a href="<?php echo e(url('modules/maternal_child/child_edit.php?id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>Edit</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">Birth information</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Date of birth:</strong> <?php echo e(format_date($child['birth_date'])); ?></li>
                <li class="list-group-item"><strong>Mother:</strong>
                    <?php echo $child['mother_id']
                        ? '<a href="' . e(url('modules/residents/view.php?id=' . (int) $child['mother_id'])) . '">' . e($child['mother_first'] . ' ' . $child['mother_last']) . '</a>'
                        : 'Not listed'; ?></li>
                <li class="list-group-item"><strong>Birth weight:</strong> <?php echo e($child['birth_weight_kg'] !== null ? $child['birth_weight_kg'] . ' kg' : '—'); ?>
                    &nbsp; <strong>Length:</strong> <?php echo e($child['birth_length_cm'] !== null ? $child['birth_length_cm'] . ' cm' : '—'); ?></li>
                <li class="list-group-item"><strong>Notes:</strong> <?php echo nl2br(e($child['notes'] ?? '—')); ?></li>
            </ul>
        </div>
    </div>

    <?php if (has_permission('vaccination.view')) : ?>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Vaccination schedule</span>
                    <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/vaccinations/card.php?id=' . (int) $child['resident_id'])); ?>">Vaccination card</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Vaccine</th><th>Doses</th><th>Next dose due</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($progress as $p) : ?>
                                <tr>
                                    <td><?php echo e($p['name']); ?></td>
                                    <td><?php echo e($p['last_dose'] . ' of ' . $p['total_doses']); ?></td>
                                    <td><?php echo $p['complete'] ? '—' : e(format_date($p['next_due_date'])); ?></td>
                                    <td>
                                        <?php if ($p['complete']) : ?><span class="badge bg-success">Complete</span>
                                        <?php elseif ($p['overdue']) : ?><span class="badge bg-danger">Overdue</span>
                                        <?php else : ?><span class="badge bg-primary">In progress</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$progress) : ?><tr><td colspan="4" class="text-center text-muted py-3">No vaccinations recorded.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card">
            <div class="card-header">Growth and health visits</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Scheduled</th><th>Visit date</th><th>Weight</th><th>Height</th><th>Nutrition</th><th>Development notes</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($visits as $v) :
                            $badge = ['scheduled' => 'primary', 'completed' => 'success', 'missed' => 'danger', 'cancelled' => 'secondary'][$v['status']] ?? 'secondary';
                            ?>
                            <tr>
                                <td class="text-nowrap"><?php echo e(format_date($v['scheduled_date'])); ?>
                                    <?php echo ($v['status'] === 'scheduled' && $v['scheduled_date'] < $today) ? '<span class="badge bg-danger">Overdue</span>' : ''; ?></td>
                                <td><?php echo e(format_date($v['visit_date'])); ?></td>
                                <td><?php echo e($v['weight_kg'] !== null ? $v['weight_kg'] . ' kg' : '—'); ?></td>
                                <td><?php echo e($v['height_cm'] !== null ? $v['height_cm'] . ' cm' : '—'); ?></td>
                                <td><?php echo e($v['status'] === 'completed' ? ChildHealth::NUTRITION[$v['nutrition_status']] : '—'); ?></td>
                                <td><?php echo e($v['development_notes'] ?? ''); ?></td>
                                <td><span class="badge bg-<?php echo e($badge); ?>"><?php echo e(ucfirst($v['status'])); ?></span></td>
                                <td class="text-end">
                                    <?php if ($active && has_permission('maternal.record_visit') && in_array($v['status'], ['scheduled', 'completed'], true)) : ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/maternal_child/child_visit.php?id=' . (int) $v['id'])); ?>">
                                            <?php echo $v['status'] === 'scheduled' ? 'Record visit' : 'Edit'; ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$visits) : ?><tr><td colspan="8" class="text-center text-muted py-4">No visits scheduled or recorded yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
