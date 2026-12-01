<?php
// ============================================================
// File: modules/maternal_child/index.php
// Three tabs: Pregnancies, Children, Scheduled visits.
// Needs permission: maternal.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Pregnancy.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_once __DIR__ . '/../../classes/MaternalChild.php';
require_permission('maternal.view');

$view = get_value('view');
if (!in_array($view, ['pregnancies', 'children', 'schedule'], true)) {
    $view = 'pregnancies';
}
$q        = get_value('q');
$status   = get_value('status');
$risk     = get_value('risk');
$per_page = 10;
$page     = get_page_number();
$offset   = ($page - 1) * $per_page;

if ($view === 'pregnancies') {
    if (!in_array($status, ['ongoing', 'delivered', 'closed', 'all'], true)) {
        $status = 'ongoing';
    }
    $model = new Pregnancy($pdo);
    $total = $model->count_pregnancies($q, $status, $risk);
    $rows  = $model->search_pregnancies($q, $status, $risk, $per_page, $offset);
} elseif ($view === 'children') {
    if (!in_array($status, ['active', 'closed', 'all'], true)) {
        $status = 'active';
    }
    $model = new ChildHealth($pdo);
    $total = $model->count_children($q, $status);
    $rows  = $model->search_children($q, $status, $per_page, $offset);
} else {
    $model = new MaternalChild($pdo);
    $total = $model->count_scheduled();
    $rows  = $model->list_scheduled($per_page, $offset);
}

$page_title = 'Maternal and Child Health';
require_once __DIR__ . '/../../includes/header.php';
?>

<ul class="nav nav-tabs mb-3">
    <?php foreach (['pregnancies' => 'Pregnancies', 'children' => 'Child health', 'schedule' => 'Scheduled visits'] as $key => $label) : ?>
        <li class="nav-item">
            <a class="nav-link <?php echo $view === $key ? 'active' : ''; ?>" href="<?php echo e(url('modules/maternal_child/index.php?view=' . $key)); ?>"><?php echo e($label); ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($view !== 'schedule') : ?>
    <div class="card mb-3">
        <div class="card-body">
            <form method="get" action="<?php echo e(url('modules/maternal_child/index.php')); ?>" class="row g-2 align-items-end">
                <input type="hidden" name="view" value="<?php echo e($view); ?>">
                <div class="col-12 col-md-4">
                    <label for="q" class="form-label">Search</label>
                    <input type="text" class="form-control" id="q" name="q" maxlength="100" placeholder="Name or resident number" value="<?php echo e($q); ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <?php
                        $options = $view === 'pregnancies'
                            ? ['ongoing' => 'Ongoing', 'delivered' => 'Delivered', 'closed' => 'Closed', 'all' => 'All']
                            : ['active' => 'Active', 'closed' => 'Closed', 'all' => 'All'];
                        foreach ($options as $value => $label) : ?>
                            <option value="<?php echo e($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($view === 'pregnancies') : ?>
                    <div class="col-6 col-md-2">
                        <label for="risk" class="form-label">Risk</label>
                        <select class="form-select" id="risk" name="risk">
                            <option value="">All</option>
                            <option value="normal" <?php echo $risk === 'normal' ? 'selected' : ''; ?>>Normal</option>
                            <option value="high" <?php echo $risk === 'high' ? 'selected' : ''; ?>>High risk</option>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                    <a href="<?php echo e(url('modules/maternal_child/index.php?view=' . $view)); ?>" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if (has_permission('maternal.manage')) : ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="<?php echo e(url('modules/maternal_child/pregnancy_create.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Register pregnancy</a>
        <a href="<?php echo e(url('modules/maternal_child/child_create.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Register child health record</a>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <?php if ($view === 'pregnancies') : ?>
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Mother</th><th>LMP</th><th>Weeks</th><th>Expected delivery</th><th>Risk</th><th>Visits done</th><th>Next visit</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                            <td><?php echo e(format_date($row['lmp_date'])); ?></td>
                            <td><?php echo $row['status'] === 'ongoing' ? e(Pregnancy::weeks_since($row['lmp_date'])) : '—'; ?></td>
                            <td><?php echo e(format_date($row['expected_delivery_date'])); ?></td>
                            <td><?php echo $row['risk_level'] === 'high' ? '<span class="badge bg-danger">High</span>' : '<span class="badge bg-success">Normal</span>'; ?></td>
                            <td><?php echo e($row['completed_visits']); ?></td>
                            <td><?php echo e(format_date($row['next_visit'])); ?></td>
                            <td><?php echo e(ucfirst($row['status'])); ?></td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/maternal_child/pregnancy_view.php?id=' . (int) $row['id'])); ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?><tr><td colspan="9" class="text-center text-muted py-4">No pregnancy records found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        <?php elseif ($view === 'children') : ?>
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Child</th><th>Age</th><th>Mother</th><th>Last visit</th><th>Weight</th><th>Nutrition</th><th>Next visit</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                            <td><?php echo e(calculate_age($row['birth_date'])); ?></td>
                            <td><?php echo e($row['mother_first'] ? $row['mother_first'] . ' ' . $row['mother_last'] : '—'); ?></td>
                            <td><?php echo e(format_date($row['last_visit'])); ?></td>
                            <td><?php echo e($row['last_weight'] !== null ? $row['last_weight'] . ' kg' : '—'); ?></td>
                            <td><?php echo e($row['last_nutrition'] ? ChildHealth::NUTRITION[$row['last_nutrition']] : '—'); ?></td>
                            <td><?php echo e(format_date($row['next_visit'])); ?></td>
                            <td><?php echo e(ucfirst($row['status'])); ?></td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/maternal_child/child_view.php?id=' . (int) $row['id'])); ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?><tr><td colspan="9" class="text-center text-muted py-4">No child health records found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        <?php else : ?>
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Scheduled date</th><th>Type</th><th>Resident</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) :
                        $overdue = $row['scheduled_date'] < date('Y-m-d');
                        $is_prenatal = $row['visit_type'] === 'Prenatal';
                        ?>
                        <tr>
                            <td class="text-nowrap"><?php echo e(format_date($row['scheduled_date'])); ?></td>
                            <td><?php echo $is_prenatal ? 'Prenatal visit' : 'Child health visit'; ?></td>
                            <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                            <td><?php echo $overdue ? '<span class="badge bg-danger">Overdue</span>' : '<span class="badge bg-info text-dark">Upcoming</span>'; ?></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?php echo e(url('modules/maternal_child/' . ($is_prenatal ? 'pregnancy_view.php' : 'child_view.php') . '?id=' . (int) $row['parent_id'])); ?>">Open</a>
                                <?php if (has_permission('maternal.record_visit')) : ?>
                                    <a class="btn btn-sm btn-success"
                                       href="<?php echo e(url('modules/maternal_child/' . ($is_prenatal ? 'prenatal_visit.php' : 'child_visit.php') . '?id=' . (int) $row['visit_id'])); ?>">Record visit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?><tr><td colspan="5" class="text-center text-muted py-4">No visits are scheduled in the next 30 days and none are overdue.</td></tr><?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> found</span>
        <?php render_pagination($total, $per_page, $page, ['view' => $view, 'q' => $q, 'status' => $status, 'risk' => $risk]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
