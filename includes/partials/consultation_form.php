<?php
// ============================================================
// File: includes/partials/consultation_form.php
// Consultation form shared by create.php and edit.php. The page defines:
//   $form, $action_url, $cancel_url, $can_clinical (true for nurses)
// ============================================================

/**
 * Variables that the page including this file provides.
 * (These lines only tell the code editor that the variables exist. They do nothing when the page runs.)
 * @var array $form values to show in the form
 * @var string $action_url where the form is sent
 * @var string $cancel_url where Cancel goes
 * @var bool $can_clinical true for users who may record assessment and treatment
 */
?>
<form method="post" action="<?php echo e($action_url); ?>" autocomplete="off">
    <?php echo csrf_field(); ?>

    <div class="card mb-3">
        <div class="card-header">Visit details</div>
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label for="consultation_date" class="form-label">Consultation date <span class="required-mark">*</span></label>
                <input type="date" class="form-control" id="consultation_date" name="consultation_date"
                       max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['consultation_date']); ?>" required>
            </div>
            <div class="col-md-8">
                <label for="chief_complaint" class="form-label">Main complaint <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="chief_complaint" name="chief_complaint" maxlength="255"
                       value="<?php echo e($form['chief_complaint']); ?>" required>
            </div>
            <div class="col-12">
                <label for="symptoms" class="form-label">Symptoms</label>
                <textarea class="form-control" id="symptoms" name="symptoms" rows="3" maxlength="2000"><?php echo e($form['symptoms']); ?></textarea>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Vital signs</div>
        <div class="card-body row g-3">
            <div class="col-6 col-md-3">
                <label for="blood_pressure" class="form-label">Blood pressure</label>
                <input type="text" class="form-control" id="blood_pressure" name="blood_pressure" maxlength="7" placeholder="120/80"
                       value="<?php echo e($form['blood_pressure']); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="temperature_c" class="form-label">Temperature (°C)</label>
                <input type="number" step="0.1" min="30" max="45" class="form-control" id="temperature_c" name="temperature_c"
                       value="<?php echo e($form['temperature_c']); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="pulse_rate" class="form-label">Pulse (per minute)</label>
                <input type="number" step="1" min="20" max="250" class="form-control" id="pulse_rate" name="pulse_rate"
                       value="<?php echo e($form['pulse_rate']); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="weight_kg" class="form-label">Weight (kg)</label>
                <input type="number" step="0.01" min="0.5" max="400" class="form-control" id="weight_kg" name="weight_kg"
                       value="<?php echo e($form['weight_kg']); ?>">
            </div>
        </div>
    </div>

    <?php if ($can_clinical) : ?>
        <div class="card mb-3">
            <div class="card-header">Assessment and treatment</div>
            <div class="card-body row g-3">
                <div class="col-12">
                    <label for="assessment" class="form-label">Healthcare worker's assessment</label>
                    <textarea class="form-control" id="assessment" name="assessment" rows="3" maxlength="4000"><?php echo e($form['assessment']); ?></textarea>
                </div>
                <div class="col-12">
                    <label for="treatment" class="form-label">Treatment / recommendations</label>
                    <textarea class="form-control" id="treatment" name="treatment" rows="3" maxlength="4000"><?php echo e($form['treatment']); ?></textarea>
                </div>
                <div class="col-md-4">
                    <label for="follow_up_date" class="form-label">Follow-up date</label>
                    <input type="date" class="form-control" id="follow_up_date" name="follow_up_date" value="<?php echo e($form['follow_up_date']); ?>">
                </div>
                <div class="col-md-8 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="visible_to_patient" name="visible_to_patient" value="1"
                               <?php echo !empty($form['visible_to_patient']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="visible_to_patient">
                            Let the resident see this consultation in their online account
                        </label>
                    </div>
                </div>
            </div>
        </div>
    <?php else : ?>
        <div class="alert alert-info small">
            The assessment and treatment are recorded by the health center nurse after reviewing this consultation.
        </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save consultation</button>
    <a href="<?php echo e($cancel_url); ?>" class="btn btn-outline-secondary">Cancel</a>
</form>
