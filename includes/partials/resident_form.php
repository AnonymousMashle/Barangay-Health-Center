<?php
// ============================================================
// File: includes/partials/resident_form.php
// The resident form, shared by create.php and edit.php.
// The page that includes it must define:
//   $form        the values to show (array of text)
//   $households  list of active households (for the drop-down)
//   $mode        'create' or 'edit'
//   $action_url  where the form is sent
//   $profile     (create only) the health profile values
//   $resident    (edit only) the resident row from the database
// ============================================================

/**
 * Variables that the page including this file provides.
 * (These lines only tell the code editor that the variables exist. They do nothing when the page runs.)
 * @var array $form values to show in the form
 * @var array $households active households for the drop-down
 * @var string $mode 'create' or 'edit'
 * @var string $action_url where the form is sent
 * @var array $profile create only: health profile values
 * @var array $resident edit only: the resident row
 */
$is_create = ($mode === 'create');
?>
<form method="post" action="<?php echo e($action_url); ?>" autocomplete="off">
    <?php echo csrf_field(); ?>

    <div class="card mb-3">
        <div class="card-header">Personal information</div>
        <div class="card-body row g-3">
            <?php if (!$is_create) : ?>
                <div class="col-md-4">
                    <label class="form-label">Resident number</label>
                    <input type="text" class="form-control" value="<?php echo e($resident['resident_no']); ?>" disabled>
                </div>
                <div class="w-100 m-0"></div>
            <?php endif; ?>
            <div class="col-md-4">
                <label for="first_name" class="form-label">First name <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="first_name" name="first_name" maxlength="60"
                       value="<?php echo e($form['first_name']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="middle_name" class="form-label">Middle name</label>
                <input type="text" class="form-control" id="middle_name" name="middle_name" maxlength="60"
                       value="<?php echo e($form['middle_name']); ?>">
            </div>
            <div class="col-md-4">
                <label for="last_name" class="form-label">Last name <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="last_name" name="last_name" maxlength="60"
                       value="<?php echo e($form['last_name']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="birth_date" class="form-label">Date of birth <span class="required-mark">*</span></label>
                <input type="date" class="form-control" id="birth_date" name="birth_date"
                       min="1900-01-01" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['birth_date']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="sex" class="form-label">Sex <span class="required-mark">*</span></label>
                <select class="form-select" id="sex" name="sex" required>
                    <option value="">Choose...</option>
                    <?php foreach (['Male', 'Female'] as $option) : ?>
                        <option value="<?php echo e($option); ?>" <?php echo $form['sex'] === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label for="contact_number" class="form-label">Contact number</label>
                <input type="text" class="form-control" id="contact_number" name="contact_number" maxlength="15"
                       placeholder="09171234567" value="<?php echo e($form['contact_number']); ?>">
                <div class="form-text">Leave empty for babies and children without a phone.</div>
            </div>
            <?php if ($is_create) : ?>
                <div class="col-md-4">
                    <label for="registration_date" class="form-label">Registration date <span class="required-mark">*</span></label>
                    <input type="date" class="form-control" id="registration_date" name="registration_date"
                           max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['registration_date']); ?>" required>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Household and address</div>
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label for="household_id" class="form-label">Household</label>
                <select class="form-select" id="household_id" name="household_id">
                    <option value="">No household yet</option>
                    <?php foreach ($households as $h) : ?>
                        <option value="<?php echo e($h['id']); ?>" data-address="<?php echo e($h['address']); ?>"
                                <?php echo (string) $form['household_id'] === (string) $h['id'] ? 'selected' : ''; ?>>
                            <?php echo e($h['household_no'] . ' - ' . $h['address']); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php
                    // In edit mode the resident's household may be inactive and missing from the list above
                    if (!$is_create && !empty($resident['household_id'])
                        && !in_array((int) $resident['household_id'], array_map('intval', array_column($households, 'id')), true)) : ?>
                        <option value="<?php echo e($resident['household_id']); ?>" data-address="<?php echo e($resident['household_address']); ?>"
                                <?php echo (string) $form['household_id'] === (string) $resident['household_id'] ? 'selected' : ''; ?>>
                            <?php echo e($resident['household_no'] . ' (inactive)'); ?>
                        </option>
                    <?php endif; ?>
                </select>
                <div class="form-text">Household missing? Ask someone with household access to add it first.</div>
            </div>
            <div class="col-md-6">
                <label for="relationship" class="form-label">Relationship to household head</label>
                <select class="form-select" id="relationship" name="relationship">
                    <option value="">Not specified</option>
                    <?php foreach (Resident::RELATIONSHIPS as $option) : ?>
                        <option value="<?php echo e($option); ?>" <?php echo $form['relationship'] === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label for="address" class="form-label">Address <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="address" name="address" maxlength="255"
                       value="<?php echo e($form['address']); ?>" required>
                <div class="form-text">Choosing a household fills this in for you if it is empty.</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Emergency contact</div>
        <div class="card-body row g-3">
            <div class="col-md-5">
                <label for="ec_name" class="form-label">Name <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="ec_name" name="ec_name" maxlength="100"
                       value="<?php echo e($form['ec_name']); ?>" required>
            </div>
            <div class="col-md-4">
                <label for="ec_number" class="form-label">Contact number <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="ec_number" name="ec_number" maxlength="15"
                       placeholder="09171234567" value="<?php echo e($form['ec_number']); ?>" required>
            </div>
            <div class="col-md-3">
                <label for="ec_relationship" class="form-label">Relationship</label>
                <input type="text" class="form-control" id="ec_relationship" name="ec_relationship" maxlength="30"
                       value="<?php echo e($form['ec_relationship']); ?>">
            </div>
        </div>
    </div>

    <?php if ($is_create) : ?>
        <div class="card mb-3">
            <div class="card-header">Basic health profile (optional)</div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <label for="blood_type" class="form-label">Blood type</label>
                    <select class="form-select" id="blood_type" name="blood_type">
                        <?php foreach (Resident::BLOOD_TYPES as $option) : ?>
                            <option value="<?php echo e($option); ?>" <?php echo $profile['blood_type'] === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="height_cm" class="form-label">Height (cm)</label>
                    <input type="number" step="0.1" min="20" max="250" class="form-control" id="height_cm" name="height_cm"
                           value="<?php echo e($profile['height_cm']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="weight_kg" class="form-label">Weight (kg)</label>
                    <input type="number" step="0.01" min="0.5" max="400" class="form-control" id="weight_kg" name="weight_kg"
                           value="<?php echo e($profile['weight_kg']); ?>">
                </div>
                <div class="col-md-6">
                    <label for="allergies" class="form-label">Allergies</label>
                    <input type="text" class="form-control" id="allergies" name="allergies" maxlength="255"
                           value="<?php echo e($profile['allergies']); ?>">
                </div>
                <div class="col-md-6">
                    <label for="chronic_conditions" class="form-label">Chronic conditions</label>
                    <input type="text" class="form-control" id="chronic_conditions" name="chronic_conditions" maxlength="255"
                           value="<?php echo e($profile['chronic_conditions']); ?>">
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?php echo e($profile['notes']); ?></textarea>
                </div>
                <div class="col-12 form-text">Collect only what the health center really needs. Everything here is sensitive information.</div>
            </div>
        </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-success">
        <i class="bi bi-check-lg me-1"></i><?php echo $is_create ? 'Register resident' : 'Save changes'; ?>
    </button>
    <a href="<?php echo e(url($is_create ? 'modules/residents/index.php' : 'modules/residents/view.php?id=' . (int) $resident['id'])); ?>"
       class="btn btn-outline-secondary">Cancel</a>
</form>
