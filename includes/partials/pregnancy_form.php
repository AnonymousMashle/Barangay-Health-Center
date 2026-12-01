<?php
// ============================================================
// File: includes/partials/pregnancy_form.php
// Pregnancy form shared by pregnancy_create.php and pregnancy_edit.php.
// The page defines: $form, $action_url, $cancel_url, $is_edit
// ============================================================

/**
 * Variables that the page including this file provides.
 * (These lines only tell the code editor that the variables exist. They do nothing when the page runs.)
 * @var array $form values to show in the form
 * @var string $action_url where the form is sent
 * @var string $cancel_url where Cancel goes
 * @var bool $is_edit true on the edit page
 */
?>
<form method="post" action="<?php echo e($action_url); ?>" autocomplete="off">
    <?php echo csrf_field(); ?>
    <div class="card mb-3">
        <div class="card-header">Pregnancy information</div>
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label for="lmp_date" class="form-label">Last menstrual period (LMP) <span class="required-mark">*</span></label>
                <input type="date" class="form-control" id="lmp_date" name="lmp_date" max="<?php echo e(date('Y-m-d')); ?>"
                       value="<?php echo e($form['lmp_date']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="expected_delivery_date" class="form-label">Expected delivery date</label>
                <input type="date" class="form-control" id="expected_delivery_date" name="expected_delivery_date"
                       value="<?php echo e($form['expected_delivery_date']); ?>">
                <div class="form-text">Leave empty to use LMP + 280 days.</div>
            </div>
            <div class="col-md-4">
                <label for="risk_level" class="form-label">Risk level</label>
                <select class="form-select" id="risk_level" name="risk_level">
                    <option value="normal" <?php echo $form['risk_level'] === 'normal' ? 'selected' : ''; ?>>Normal</option>
                    <option value="high" <?php echo $form['risk_level'] === 'high' ? 'selected' : ''; ?>>High risk</option>
                </select>
            </div>
            <div class="col-md-4">
                <label for="gravida" class="form-label">Gravida (pregnancies, including this one) <span class="required-mark">*</span></label>
                <input type="number" class="form-control" id="gravida" name="gravida" min="1" max="20" value="<?php echo e($form['gravida']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="para" class="form-label">Para (births) <span class="required-mark">*</span></label>
                <input type="number" class="form-control" id="para" name="para" min="0" max="20" value="<?php echo e($form['para']); ?>" required>
            </div>
            <div class="col-12">
                <label for="notes" class="form-label">Notes</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?php echo e($form['notes']); ?></textarea>
            </div>
        </div>
    </div>

    <?php if ($is_edit) : ?>
        <div class="card mb-3">
            <div class="card-header">Status</div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label for="status" class="form-label">Pregnancy status</label>
                    <select class="form-select" id="status" name="status">
                        <?php foreach (['ongoing' => 'Ongoing', 'delivered' => 'Delivered', 'closed' => 'Closed (other outcome)'] as $value => $label) : ?>
                            <option value="<?php echo e($value); ?>" <?php echo $form['status'] === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="delivery_date" class="form-label">Delivery date</label>
                    <input type="date" class="form-control" id="delivery_date" name="delivery_date" max="<?php echo e(date('Y-m-d')); ?>"
                           value="<?php echo e($form['delivery_date']); ?>">
                    <div class="form-text">Needed when the status is Delivered.</div>
                </div>
                <div class="col-md-4">
                    <label for="outcome_notes" class="form-label">Outcome notes</label>
                    <input type="text" class="form-control" id="outcome_notes" name="outcome_notes" maxlength="255"
                           value="<?php echo e($form['outcome_notes']); ?>">
                </div>
            </div>
        </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save</button>
    <a href="<?php echo e($cancel_url); ?>" class="btn btn-outline-secondary">Cancel</a>
</form>
