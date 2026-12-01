<?php
// ============================================================
// File: modules/residents/index.php
// List, search and filter residents. Needs permission: resident.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Household.php';
require_permission('resident.view');

$resident_model  = new Resident($pdo);
$household_model = new Household($pdo);

$q      = get_value('q');
$sex    = get_value('sex');
$purok  = get_value('purok');
$status = get_value('status');
if (!in_array($status, ['active', 'inactive', 'all'], true)) {
    $status = 'active';                   // by default show only active residents
}
$per_page = 10;
$page     = get_page_number();

$total  = $resident_model->count_residents($q, $sex, $purok, $status);
$rows   = $resident_model->search_residents($q, $sex, $purok, $status, $per_page, ($page - 1) * $per_page);
$puroks = $household_model->purok_list();

$page_title = 'Residents';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/residents/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="q" class="form-label">Search</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100"
                       placeholder="Name, resident number or contact number" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="sex" class="form-label">Sex</label>
                <select class="form-select" id="sex" name="sex">
                    <option value="">All</option>
                    <?php foreach (['Male', 'Female'] as $option) : ?>
                        <option value="<?php echo e($option); ?>" <?php echo $sex === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="purok" class="form-label">Purok</label>
                <select class="form-select" id="purok" name="purok">
                    <option value="">All</option>
                    <?php foreach ($puroks as $p) : ?>
                        <option value="<?php echo e($p); ?>" <?php echo $purok === $p ? 'selected' : ''; ?>><?php echo e($p); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/residents/index.php')); ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<?php if (has_permission('resident.create')) : ?>
    <div class="mb-3">
        <a href="<?php echo e(url('modules/residents/create.php')); ?>" class="btn btn-success">
            <i class="bi bi-person-plus me-1"></i>Register new resident
        </a>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Resident no.</th><th>Name</th><th>Age</th><th>Sex</th><th>Household</th><th>Contact</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><?php echo e($row['resident_no']); ?></td>
                        <td><?php echo e($row['last_name'] . ', ' . $row['first_name'] . ($row['middle_name'] ? ' ' . mb_substr($row['middle_name'], 0, 1) . '.' : '')); ?></td>
                        <td><?php echo e(calculate_age($row['birth_date'])); ?></td>
                        <td><?php echo e($row['sex']); ?></td>
                        <td><?php echo e($row['household_no'] ? $row['household_no'] . ($row['purok'] ? ' (' . $row['purok'] . ')' : '') : '—'); ?></td>
                        <td><?php echo e($row['contact_number'] ?? '—'); ?></td>
                        <td><?php echo $row['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/residents/view.php?id=' . (int) $row['id'])); ?>">
                                <i class="bi bi-eye me-1"></i>View
                            </a>
                            <?php if (has_permission('resident.update') && $row['is_active']) : ?>
                                <a class="btn btn-sm btn-outline-secondary" href="<?php echo e(url('modules/residents/edit.php?id=' . (int) $row['id'])); ?>">
                                    <i class="bi bi-pencil-square me-1"></i>Edit
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No residents found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> resident(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'sex' => $sex, 'purok' => $purok, 'status' => $status]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
