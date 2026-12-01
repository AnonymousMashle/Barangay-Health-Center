<?php
// ============================================================
// File: modules/maternal_child/child_visit.php
// Schedule a child health visit, record its results, edit it, or mark it missed/cancelled.
//   New visit:       ?child_id=2
//   Existing visit:  ?id=5
// A visit becomes "completed" when you fill in the visit date.
// Needs permission: maternal.record_visit
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_permission('maternal.record_visit');

$child_model = new ChildHealth($pdo);

$id       = (int) get_value('id');
$child_id = (int) get_value('child_id');
$visit    = null;

if ($id > 0) {
    $visit = $child_model->find_visit($id);
    if (!$visit) {
        render_error_page(404, 'Visit Not Found', 'That child health visit does not exist.');
    }
    $child_id = (int) $visit['child_record_id'];
}
$child = $child_model->find($child_id);
if (!$child) {
    render_error_page(404, 'Record Not Found', 'That child health record does not exist.');
}
$back = 'modules/maternal_child/child_view.php?id=' . $child_id;

if ($child['status'] !== 'active' || !$child['resident_active']) {
    set_flash('warning', 'Visits can only be added to an active child health record.');
    redirect($back);
}
if ($visit && !in_array($visit['status'], ['scheduled', 'completed'], true)) {
    set_flash('warning', 'A missed or cancelled visit cannot be edited.');
    redirect($back);
}

$errors = [];
$form   = [
    'scheduled_date'    => $visit['scheduled_date'] ?? date('Y-m-d'),
    'visit_date'        => (string) ($visit['visit_date'] ?? ''),
    'weight_kg'         => (string) ($visit['weight_kg'] ?? ''),
    'height_cm'         => (string) ($visit['height_cm'] ?? ''),
    'nutrition_status'  => $visit['nutrition_status'] ?? 'not_assessed',
    'development_notes' => (string) ($visit['development_notes'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');

    if ($visit && in_array($action, ['missed', 'cancelled'], true)) {
        if ($visit['status'] !== 'scheduled') {
            set_flash('danger', 'Only a scheduled visit can be marked ' . $action . '.');
        } elseif ($action === 'missed' && $visit['scheduled_date'] >= date('Y-m-d')) {
            set_flash('danger', 'A visit can be marked missed only after its scheduled date has passed.');
        } elseif ($child_model->set_visit_status($id, $action)) {
            $audit->record(current_user_id(), 'child_visit_' . $action, 'maternal_child', 'child_record', $child_id, 'Child health visit marked ' . $action);
            set_flash('success', 'Visit marked ' . $action . '.');
        }
        redirect($back);
    }

    [$form, $errors] = $child_model->validate_visit($child['birth_date']);
    if (!$errors) {
        try {
            if ($visit) {
                $saved = $child_model->update_visit($id, $form, current_user_id());
                $action_name = 'child_visit_updated';
            } else {
                $child_model->create_visit($child_id, $form, current_user_id());
                $saved = true;
                $action_name = $form['visit_date'] !== '' ? 'child_visit_recorded' : 'child_visit_scheduled';
            }
            if ($saved) {
                $audit->record(current_user_id(), $action_name, 'maternal_child', 'child_record', $child_id,
                    'Child health visit saved for resident ' . $child['resident_no']);
                set_flash('success', $form['visit_date'] !== '' ? 'Visit recorded.' : 'Visit scheduled.');
                redirect($back);
            }
            $errors[] = 'The visit could not be saved.';
        } catch (PDOException $e) {
            error_log('Save child visit failed: ' . $e->getMessage());
            $errors[] = 'The visit could not be saved. Please try again.';
        }
    }
}

$page_title = $visit ? 'Child Health Visit' : 'Schedule / Record Child Health Visit';
require_once __DIR__ . '/../../includes/header.php';
?>
<p class="text-muted">Child: <strong><?php echo e(Resident::full_name($child)); ?></strong> (<?php echo e($child['resident_no']); ?>, <?php echo e(calculate_age($child['birth_date'])); ?>)</p>

<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row g-3"><div class="col-lg-8">
    <div class="card"><div class="card-body">
        <form method="post" action="<?php echo e(url('modules/maternal_child/child_visit.php?' . ($visit ? 'id=' . $id : 'child_id=' . $child_id))); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="scheduled_date" class="form-label">Scheduled date <span class="required-mark">*</span></label>
                    <input type="date" class="form-control" id="scheduled_date" name="scheduled_date" value="<?php echo e($form['scheduled_date']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="visit_date" class="form-label">Visit date (fill in when the visit happens)</label>
                    <input type="date" class="form-control" id="visit_date" name="visit_date" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['visit_date']); ?>">
                    <div class="form-text">Leave empty to only schedule the visit.</div>
                </div>
                <div class="col-md-4">
                    <label for="weight_kg" class="form-label">Weight (kg)</label>
                    <input type="number" step="0.01" min="0.3" max="60" class="form-control" id="weight_kg" name="weight_kg" value="<?php echo e($form['weight_kg']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="height_cm" class="form-label">Height / length (cm)</label>
                    <input type="number" step="0.1" min="20" max="160" class="form-control" id="height_cm" name="height_cm" value="<?php echo e($form['height_cm']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="nutrition_status" class="form-label">Nutrition status</label>
                    <select class="form-select" id="nutrition_status" name="nutrition_status">
                        <?php foreach (ChildHealth::NUTRITION as $value => $label) : ?>
                            <option value="<?php echo e($value); ?>" <?php echo $form['nutrition_status'] === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label for="development_notes" class="form-label">Growth and development notes</label>
                    <textarea class="form-control" id="development_notes" name="development_notes" rows="3" maxlength="2000"><?php echo e($form['development_notes']); ?></textarea>
                </div>
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save</button>
                <a href="<?php echo e(url($back)); ?>" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div></div>
</div>

<?php if ($visit && $visit['status'] === 'scheduled') : ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">The visit did not happen?</div>
            <div class="card-body">
                <form method="post" action="<?php echo e(url('modules/maternal_child/child_visit.php?id=' . $id)); ?>" class="d-grid gap-2">
                    <?php echo csrf_field(); ?>
                    <?php if ($visit['scheduled_date'] < date('Y-m-d')) : ?>
                        <button type="submit" name="action" value="missed" class="btn btn-outline-danger" data-confirm="Mark this visit as missed?">Mark as missed</button>
                    <?php endif; ?>
                    <button type="submit" name="action" value="cancelled" class="btn btn-outline-secondary" data-confirm="Cancel this scheduled visit?">Cancel the visit</button>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
