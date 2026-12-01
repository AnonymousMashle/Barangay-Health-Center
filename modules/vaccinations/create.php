<?php
// ============================================================
// File: modules/vaccinations/create.php
// Record a vaccine dose in 3 steps: 1) choose resident  2) choose vaccine  3) fill in the dose.
// Needs permission: vaccination.record
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('vaccination.record');

$resident_model = new Resident($pdo);
$vacc_model     = new Vaccination($pdo);

$resident_id = (int) get_value('resident_id');
$vaccine_id  = (int) get_value('vaccine_id');
$resident    = null;
$type        = null;

if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active']) {
        set_flash('danger', 'Please choose an active resident.');
        redirect('modules/vaccinations/create.php');
    }
}
if ($resident && $vaccine_id > 0) {
    $type = $vacc_model->find_type($vaccine_id);
    if (!$type || !$type['is_active']) {
        set_flash('danger', 'Please choose an active vaccine.');
        redirect('modules/vaccinations/create.php?resident_id=' . $resident_id);
    }
}

$errors = [];
$form   = [];
if ($type) {
    $last_dose = $vacc_model->last_dose($resident_id, $vaccine_id);
    $today     = date('Y-m-d');
    $form = [
        'dose_number'   => (string) min($last_dose + 1, (int) $type['total_doses']),
        'date_given'    => $today,
        'next_due_date' => Vaccination::suggest_next_due($today, $type['interval_days'] !== null ? (int) $type['interval_days'] : null),
        'batch_lot_no'  => '',
        'remarks'       => '',
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        [$form, $errors] = $vacc_model->validate_record($type, $resident['birth_date'], true);

        if (!$errors && $vacc_model->dose_exists($resident_id, $vaccine_id, (int) $form['dose_number'])) {
            $errors[] = 'Dose ' . (int) $form['dose_number'] . ' of this vaccine is already recorded for this resident.';
        }

        if (!$errors) {
            try {
                $is_final = (int) $form['dose_number'] >= (int) $type['total_doses'];
                $new_id = $vacc_model->create_record($resident_id, $vaccine_id, $form, $is_final, current_user_id());
                $audit->record(current_user_id(), 'vaccination_recorded', 'vaccinations', 'vaccination', $new_id,
                    $type['name'] . ' dose ' . (int) $form['dose_number'] . ' recorded for resident ' . $resident['resident_no']);
                set_flash('success', $type['name'] . ' dose ' . (int) $form['dose_number'] . ' recorded.'
                    . ($is_final ? ' The series is now complete.' : ''));
                redirect('modules/vaccinations/card.php?id=' . $resident_id);
            } catch (PDOException $e) {
                error_log('Record vaccination failed: ' . $e->getMessage());
                $errors[] = 'The vaccination could not be saved. Please try again.';
            }
        }
    }
}

$page_title = 'Record a Vaccination';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the resident';
    $picker_url     = url('modules/vaccinations/create.php');
    $picker_extra   = [];
    $picker_q       = get_value('q');
    $picker_results = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, '', '', 'active', 10, 0) : [];
    require __DIR__ . '/../../includes/partials/resident_picker.php';

} elseif (!$type) {
    $types = $vacc_model->types(true);
    ?>
    <p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>)
       &middot; <a href="<?php echo e(url('modules/vaccinations/create.php')); ?>">Choose another resident</a></p>
    <div class="card">
        <div class="card-header">Step 2: Choose the vaccine</div>
        <div class="card-body">
            <form method="get" action="<?php echo e(url('modules/vaccinations/create.php')); ?>" class="row g-2">
                <input type="hidden" name="resident_id" value="<?php echo e($resident_id); ?>">
                <div class="col-12 col-md-8">
                    <select class="form-select" name="vaccine_id" required>
                        <option value="">Choose a vaccine...</option>
                        <?php foreach ($types as $t) : ?>
                            <option value="<?php echo e($t['id']); ?>"><?php echo e($t['name'] . ' (' . $t['total_doses'] . ' dose' . ($t['total_doses'] > 1 ? 's' : '') . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-4"><button type="submit" class="btn btn-primary">Continue</button></div>
            </form>
        </div>
    </div>
    <?php
} else {
    ?>
    <p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>)
       &middot; Vaccine: <strong><?php echo e($type['name']); ?></strong> (<?php echo e($type['total_doses']); ?> dose<?php echo $type['total_doses'] > 1 ? 's' : ''; ?>)
       &middot; Doses already given: <strong><?php echo e($last_dose); ?></strong></p>

    <?php if ($errors) : ?>
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error) : ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row"><div class="col-lg-7">
        <div class="card"><div class="card-body">
            <form method="post" action="<?php echo e(url('modules/vaccinations/create.php?resident_id=' . $resident_id . '&vaccine_id=' . $vaccine_id)); ?>" autocomplete="off">
                <?php echo csrf_field(); ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="dose_number" class="form-label">Dose number <span class="required-mark">*</span></label>
                        <input type="number" class="form-control" id="dose_number" name="dose_number" min="1" max="<?php echo e($type['total_doses']); ?>"
                               value="<?php echo e($form['dose_number']); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="date_given" class="form-label">Date given <span class="required-mark">*</span></label>
                        <input type="date" class="form-control" id="date_given" name="date_given" max="<?php echo e(date('Y-m-d')); ?>"
                               value="<?php echo e($form['date_given']); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="next_due_date" class="form-label">Next dose due</label>
                        <input type="date" class="form-control" id="next_due_date" name="next_due_date" value="<?php echo e($form['next_due_date']); ?>">
                        <div class="form-text">Ignored for the last dose of the series.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="batch_lot_no" class="form-label">Batch / lot number</label>
                        <input type="text" class="form-control" id="batch_lot_no" name="batch_lot_no" maxlength="50" value="<?php echo e($form['batch_lot_no']); ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="remarks" class="form-label">Remarks</label>
                        <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" value="<?php echo e($form['remarks']); ?>">
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save vaccination</button>
                    <a href="<?php echo e(url('modules/residents/view.php?id=' . $resident_id)); ?>" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div></div>
    </div></div>
    <?php
}

require_once __DIR__ . '/../../includes/footer.php';
