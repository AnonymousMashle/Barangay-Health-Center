<?php
// ============================================================
// File: includes/partials/child_form.php
// Child health record form (create and edit).
// The page defines: $form, $mothers, $action_url, $cancel_url, $is_edit
// ============================================================

/**
 * Variables that the page including this file provides.
 * (These lines only tell the code editor that the variables exist. They do nothing when the page runs.)
 * @var array $form values to show in the form
 * @var array $mothers possible mothers (same household)
 * @var string $action_url where the form is sent
 * @var string $cancel_url where Cancel goes
 * @var bool $is_edit true on the edit page
 */
?>
<form method="post" action="<?php echo e($action_url); ?>" autocomplete="off">
    <?php echo csrf_field(); ?>
    <div class="card mb-3">
        <div class="card-header">Birth information</div>
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label for="mother_resident_id" class="form-label">Mother (from the same household)</label>
                <select class="form-select" id="mother_resident_id" name="mother_resident_id">
                    <option value="">Not listed</option>
                    <?php foreach ($mothers as $m) : ?>
                        <option value="<?php echo e($m['id']); ?>" <?php echo (string) $form['mother_resident_id'] === (string) $m['id'] ? 'selected' : ''; ?>>
                            <?php echo e(Resident::full_name($m) . ' (' . $m['resident_no'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="birth_weight_kg" class="form-label">Birth weight (kg)</label>
                <input type="number" step="0.01" min="0.3" max="10" class="form-control" id="birth_weight_kg" name="birth_weight_kg" value="<?php echo e($form['birth_weight_kg']); ?>">
            </div>
            <div class="col-md-3">
                <label for="birth_length_cm" class="form-label">Birth length (cm)</label>
                <input type="number" step="0.1" min="20" max="70" class="form-control" id="birth_length_cm" name="birth_length_cm" value="<?php echo e($form['birth_length_cm']); ?>">
            </div>
            <?php if ($is_edit) : ?>
                <div class="col-md-4">
                    <label for="status" class="form-label">Record status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="active" <?php echo $form['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="closed" <?php echo $form['status'] === 'closed' ? 'selected' : ''; ?>>Closed (child grew out of the program)</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-12">
                <label for="notes" class="form-label">Notes</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?php echo e($form['notes']); ?></textarea>
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save</button>
    <a href="<?php echo e($cancel_url); ?>" class="btn btn-outline-secondary">Cancel</a>
</form>
