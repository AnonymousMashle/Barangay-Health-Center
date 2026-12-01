<?php
// ============================================================
// File: modules/maternal_child/prenatal_visit.php
// Schedule a prenatal visit, record its results, edit it, or mark it missed/cancelled.
//   New visit:       ?pregnancy_id=3
//   Existing visit:  ?id=7
// A visit becomes "completed" when you fill in the visit date.
// Needs permission: maternal.record_visit
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Pregnancy.php';
require_permission('maternal.record_visit');

$pregnancy_model = new Pregnancy($pdo);

$id           = (int) get_value('id');
$pregnancy_id = (int) get_value('pregnancy_id');
$visit        = null;

if ($id > 0) {
    $visit = $pregnancy_model->find_visit($id);
    if (!$visit) {
        render_error_page(404, 'Visit Not Found', 'That prenatal visit does not exist.');
    }
    $pregnancy_id = (int) $visit['pregnancy_id'];
}
$pregnancy = $pregnancy_model->find($pregnancy_id);
if (!$pregnancy) {
    render_error_page(404, 'Pregnancy Not Found', 'That pregnancy record does not exist.');
}
$back = 'modules/maternal_child/pregnancy_view.php?id=' . $pregnancy_id;

if ($pregnancy['status'] !== 'ongoing' || !$pregnancy['resident_active']) {
    set_flash('warning', 'Visits can only be added to an ongoing pregnancy of an active resident.');
    redirect($back);
}
if ($visit && !in_array($visit['status'], ['scheduled', 'completed'], true)) {
    set_flash('warning', 'A missed or cancelled visit cannot be edited.');
    redirect($back);
}

$errors = [];
$form   = [
    'scheduled_date' => $visit['scheduled_date'] ?? date('Y-m-d'),
    'visit_date'     => (string) ($visit['visit_date'] ?? ''),
    'blood_pressure' => (string) ($visit['blood_pressure'] ?? ''),
    'weight_kg'      => (string) ($visit['weight_kg'] ?? ''),
    'notes'          => (string) ($visit['notes'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');

    if ($visit && in_array($action, ['missed', 'cancelled'], true)) {
        if ($visit['status'] !== 'scheduled') {
            set_flash('danger', 'Only a scheduled visit can be marked ' . $action . '.');
        } elseif ($action === 'missed' && $visit['scheduled_date'] >= date('Y-m-d')) {
            set_flash('danger', 'A visit can be marked missed only after its scheduled date has passed.');
        } elseif ($pregnancy_model->set_visit_status($id, $action)) {
            $audit->record(current_user_id(), 'prenatal_visit_' . $action, 'maternal_child', 'pregnancy', $pregnancy_id,
                'Prenatal visit marked ' . $action);
            set_flash('success', 'Visit marked ' . $action . '.');
        }
        redirect($back);
    }

    [$form, $errors] = $pregnancy_model->validate_visit($pregnancy);
    if (!$errors) {
        try {
            if ($visit) {
                $saved = $pregnancy_model->update_visit($id, $form, current_user_id());
                $action_name = 'prenatal_visit_updated';
            } else {
                $pregnancy_model->create_visit($pregnancy_id, $form, current_user_id());
                $saved = true;
                $action_name = $form['visit_date'] !== '' ? 'prenatal_visit_recorded' : 'prenatal_visit_scheduled';
            }
            if ($saved) {
                $audit->record(current_user_id(), $action_name, 'maternal_child', 'pregnancy', $pregnancy_id,
                    'Prenatal visit saved for resident ' . $pregnancy['resident_no']);
                set_flash('success', $form['visit_date'] !== '' ? 'Visit recorded.' : 'Visit scheduled.');
                redirect($back);
            }
            $errors[] = 'The visit could not be saved.';
        } catch (PDOException $e) {
            error_log('Save prenatal visit failed: ' . $e->getMessage());
            $errors[] = 'The visit could not be saved. Please try again.';
        }
    }
}

$page_title = $visit ? 'Prenatal Visit' : 'Schedule / Record Prenatal Visit';
require_once __DIR__ . '/../../includes/header.php';
?>
<p class="text-muted">Mother: <strong><?php echo e(Resident::full_name($pregnancy)); ?></strong> (<?php echo e($pregnancy['resident_no']); ?>)
   &middot; LMP <?php echo e(format_date($pregnancy['lmp_date'])); ?> &middot; <?php echo e(Pregnancy::weeks_since($pregnancy['lmp_date'])); ?> weeks now</p>

<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row g-3"><div class="col-lg-8">
    <div class="card"><div class="card-body">
        <form method="post" action="<?php echo e(url('modules/maternal_child/prenatal_visit.php?' . ($visit ? 'id=' . $id : 'pregnancy_id=' . $pregnancy_id))); ?>" autocomplete="off">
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
                    <label for="blood_pressure" class="form-label">Blood pressure</label>
                    <input type="text" class="form-control" id="blood_pressure" name="blood_pressure" maxlength="7" placeholder="110/70" value="<?php echo e($form['blood_pressure']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="weight_kg" class="form-label">Weight (kg)</label>
                    <input type="number" step="0.01" min="20" max="300" class="form-control" id="weight_kg" name="weight_kg" value="<?php echo e($form['weight_kg']); ?>">
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000"><?php echo e($form['notes']); ?></textarea>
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
                <form method="post" action="<?php echo e(url('modules/maternal_child/prenatal_visit.php?id=' . $id)); ?>" class="d-grid gap-2">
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
