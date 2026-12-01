<?php
// ============================================================
// File: modules/residents/health_profile.php
// Edit the basic health profile of a resident. Needs permission: resident.update
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_permission('resident.update');

$resident_model = new Resident($pdo);

$id       = (int) get_value('id');
$resident = $resident_model->find($id);
if (!$resident) {
    render_error_page(404, 'Resident Not Found', 'That resident record does not exist.');
}
if (!$resident['is_active']) {
    set_flash('warning', 'This resident is inactive. Reactivate the record before editing it.');
    redirect('modules/residents/view.php?id=' . $id);
}

$saved   = $resident_model->find_health_profile($id);
$profile = [
    'blood_type'         => $saved['blood_type'] ?? 'Unknown',
    'height_cm'          => (string) ($saved['height_cm'] ?? ''),
    'weight_kg'          => (string) ($saved['weight_kg'] ?? ''),
    'allergies'          => (string) ($saved['allergies'] ?? ''),
    'chronic_conditions' => (string) ($saved['chronic_conditions'] ?? ''),
    'notes'              => (string) ($saved['notes'] ?? ''),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$new_profile, $errors] = $resident_model->validate_health_profile();
    $profile = $new_profile;

    if (!$errors) {
        try {
            $changed = [];
            foreach (['blood_type', 'height_cm', 'weight_kg', 'allergies', 'chronic_conditions', 'notes'] as $field) {
                $old = $field === 'height_cm' || $field === 'weight_kg'
                    ? (string) ($saved[$field] ?? '')
                    : (string) ($saved[$field] ?? ($field === 'blood_type' ? 'Unknown' : ''));
                // compare numbers as numbers (so 170 and 170.0 count as the same)
                $same = ($field === 'height_cm' || $field === 'weight_kg')
                    ? ($old === '' ? $profile[$field] === '' : ($profile[$field] !== '' && (float) $profile[$field] === (float) $old))
                    : $profile[$field] === $old;
                if (!$same) {
                    $changed[] = $field;
                }
            }

            $resident_model->write_health_profile($id, $profile, current_user_id());
            // The log lists WHICH fields changed, never the medical details themselves
            $audit->record(current_user_id(), 'health_profile_updated', 'residents', 'resident', $id,
                $changed ? 'Health profile updated: ' . implode(', ', $changed) : 'Health profile saved with no changes');
            set_flash('success', 'Health profile saved.');
            redirect('modules/residents/view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Save health profile failed: ' . $e->getMessage());
            $errors[] = 'The health profile could not be saved. Please try again.';
        }
    }
}

$page_title = 'Edit Health Profile';
require_once __DIR__ . '/../../includes/header.php';
?>

<p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>)</p>

<?php if ($errors) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error) : ?>
                <li><?php echo e($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <form method="post" action="<?php echo e(url('modules/residents/health_profile.php?id=' . $id)); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="row g-3">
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
                            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000"><?php echo e($profile['notes']); ?></textarea>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save health profile</button>
                        <a href="<?php echo e(url('modules/residents/view.php?id=' . $id)); ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
