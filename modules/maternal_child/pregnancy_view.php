<?php
// ============================================================
// File: modules/maternal_child/pregnancy_view.php
// One pregnancy with its prenatal visits. Needs permission: maternal.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Pregnancy.php';
require_permission('maternal.view');

$pregnancy_model = new Pregnancy($pdo);

$id        = (int) get_value('id');
$pregnancy = $pregnancy_model->find($id);
if (!$pregnancy) {
    render_error_page(404, 'Pregnancy Not Found', 'That pregnancy record does not exist.');
}

$visits    = $pregnancy_model->visits($id);
$ongoing   = $pregnancy['status'] === 'ongoing';
$completed = count(array_filter($visits, fn($v) => $v['status'] === 'completed'));
$upcoming  = count(array_filter($visits, fn($v) => $v['status'] === 'scheduled'));
$today     = date('Y-m-d');

$page_title = 'Pregnancy Record';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e(Resident::full_name($pregnancy)); ?></h2>
        <a href="<?php echo e(url('modules/residents/view.php?id=' . (int) $pregnancy['resident_id'])); ?>"><?php echo e($pregnancy['resident_no']); ?></a>
        <span class="badge bg-<?php echo $ongoing ? 'primary' : 'secondary'; ?> ms-1"><?php echo e(ucfirst($pregnancy['status'])); ?></span>
        <?php echo $pregnancy['risk_level'] === 'high' ? '<span class="badge bg-danger ms-1">High risk</span>' : ''; ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/maternal_child/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <?php if (has_permission('maternal.record_visit') && $ongoing && $pregnancy['resident_active']) : ?>
            <a href="<?php echo e(url('modules/maternal_child/prenatal_visit.php?pregnancy_id=' . $id)); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Schedule / record a visit</a>
        <?php endif; ?>
        <?php if (has_permission('maternal.manage')) : ?>
            <a href="<?php echo e(url('modules/maternal_child/pregnancy_edit.php?id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>Edit</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <?php
    echo stat_card('Weeks of pregnancy', $ongoing ? Pregnancy::weeks_since($pregnancy['lmp_date']) : '—', '', 'bi-hourglass-split');
    echo stat_card('Visits completed', $completed, 'green', 'bi-check2-circle');
    echo stat_card('Visits scheduled', $upcoming, 'orange', 'bi-calendar-event');
    echo stat_card('Expected delivery', format_date($pregnancy['expected_delivery_date']), '', 'bi-calendar-heart');
    ?>
</div>

<div class="card mb-3">
    <div class="card-header">Details</div>
    <ul class="list-group list-group-flush">
        <li class="list-group-item"><strong>LMP:</strong> <?php echo e(format_date($pregnancy['lmp_date'])); ?>
            &nbsp; <strong>Gravida:</strong> <?php echo e($pregnancy['gravida']); ?> &nbsp; <strong>Para:</strong> <?php echo e($pregnancy['para']); ?></li>
        <?php if ($pregnancy['status'] === 'delivered') : ?>
            <li class="list-group-item"><strong>Delivered on:</strong> <?php echo e(format_date($pregnancy['delivery_date'])); ?></li>
        <?php endif; ?>
        <?php if ($pregnancy['outcome_notes']) : ?>
            <li class="list-group-item"><strong>Outcome:</strong> <?php echo e($pregnancy['outcome_notes']); ?></li>
        <?php endif; ?>
        <li class="list-group-item"><strong>Notes:</strong> <?php echo nl2br(e($pregnancy['notes'] ?? '—')); ?></li>
        <li class="list-group-item small text-muted">Registered by <?php echo e($pregnancy['created_by_name']); ?> on <?php echo e(format_datetime($pregnancy['created_at'])); ?></li>
    </ul>
</div>

<div class="card">
    <div class="card-header">Prenatal visits</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Scheduled</th><th>Visit date</th><th>Weeks</th><th>BP</th><th>Weight</th><th>Notes</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($visits as $v) :
                    $badge = ['scheduled' => 'primary', 'completed' => 'success', 'missed' => 'danger', 'cancelled' => 'secondary'][$v['status']] ?? 'secondary';
                    ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e(format_date($v['scheduled_date'])); ?>
                            <?php echo ($v['status'] === 'scheduled' && $v['scheduled_date'] < $today) ? '<span class="badge bg-danger">Overdue</span>' : ''; ?></td>
                        <td><?php echo e(format_date($v['visit_date'])); ?></td>
                        <td><?php echo e($v['gestational_weeks'] ?? '—'); ?></td>
                        <td><?php echo e($v['blood_pressure'] ?? '—'); ?></td>
                        <td><?php echo e($v['weight_kg'] !== null ? $v['weight_kg'] . ' kg' : '—'); ?></td>
                        <td><?php echo e($v['notes'] ?? ''); ?></td>
                        <td><span class="badge bg-<?php echo e($badge); ?>"><?php echo e(ucfirst($v['status'])); ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($ongoing && has_permission('maternal.record_visit') && in_array($v['status'], ['scheduled', 'completed'], true)) : ?>
                                <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/maternal_child/prenatal_visit.php?id=' . (int) $v['id'])); ?>">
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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
