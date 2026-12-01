<?php
// ============================================================
// File: modules/households/view.php
// One household and its members. Needs permission: resident.view
// (Deactivate / reactivate needs: household.manage)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Household.php';
require_permission('resident.view');

$household_model = new Household($pdo);

$id        = (int) get_value('id');
$household = $household_model->find($id);
if (!$household) {
    render_error_page(404, 'Household Not Found', 'That household does not exist.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('household.manage');
    $action = post_value('action');

    if ($action === 'deactivate') {
        if ($household_model->count_active_members($id) > 0) {
            set_flash('danger', 'This household still has active members. Move them to another household first.');
        } else {
            $household_model->set_active($id, false);
            $audit->record(current_user_id(), 'household_deactivated', 'households', 'household', $id, 'Household deactivated: ' . $household['household_no']);
            set_flash('success', 'Household deactivated.');
        }
    } elseif ($action === 'reactivate') {
        $household_model->set_active($id, true);
        $audit->record(current_user_id(), 'household_reactivated', 'households', 'household', $id, 'Household reactivated: ' . $household['household_no']);
        set_flash('success', 'Household reactivated.');
    }
    redirect('modules/households/view.php?id=' . $id);
}

$members    = $household_model->members($id);
$page_title = 'Household ' . $household['household_no'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e($household['household_no']); ?>
            <?php echo $household['is_active'] ? '<span class="badge bg-success fs-6">Active</span>' : '<span class="badge bg-secondary fs-6">Inactive</span>'; ?></h2>
        <div class="text-muted"><?php echo e($household['address']); ?><?php echo $household['purok'] ? ' &middot; ' . e($household['purok']) : ''; ?></div>
        <?php if ($household['remarks']) : ?>
            <div class="small">Remarks: <?php echo e($household['remarks']); ?></div>
        <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/households/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to list</a>
        <?php if (has_permission('household.manage')) : ?>
            <?php if ($household['is_active']) : ?>
                <a href="<?php echo e(url('modules/households/form.php?id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>Edit</a>
            <?php endif; ?>
            <form method="post" action="<?php echo e(url('modules/households/view.php?id=' . $id)); ?>" class="d-inline">
                <?php echo csrf_field(); ?>
                <?php if ($household['is_active']) : ?>
                    <input type="hidden" name="action" value="deactivate">
                    <button type="submit" class="btn btn-outline-danger" data-confirm="Deactivate household <?php echo e($household['household_no']); ?>?">
                        <i class="bi bi-house-dash me-1"></i>Deactivate
                    </button>
                <?php else : ?>
                    <input type="hidden" name="action" value="reactivate">
                    <button type="submit" class="btn btn-outline-success" data-confirm="Reactivate household <?php echo e($household['household_no']); ?>?">
                        <i class="bi bi-house-check me-1"></i>Reactivate
                    </button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header">Household members</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Resident no.</th><th>Name</th><th>Relationship</th><th>Age</th><th>Sex</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($members as $m) : ?>
                    <tr>
                        <td><?php echo e($m['resident_no']); ?></td>
                        <td><?php echo e(Resident::full_name($m)); ?></td>
                        <td><?php echo e($m['relationship_to_head'] ?? '—'); ?></td>
                        <td><?php echo e(calculate_age($m['birth_date'])); ?></td>
                        <td><?php echo e($m['sex']); ?></td>
                        <td><?php echo $m['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/residents/view.php?id=' . (int) $m['id'])); ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$members) : ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">No residents are assigned to this household yet. Assign them from the resident's edit page.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
