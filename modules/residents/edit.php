<?php
// ============================================================
// File: modules/residents/edit.php
// Edit a resident's information. Needs permission: resident.update
// The resident number and registration date never change.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Household.php';
require_permission('resident.update');

$resident_model  = new Resident($pdo);
$household_model = new Household($pdo);

$id       = (int) get_value('id');
$resident = $resident_model->find($id);
if (!$resident) {
    render_error_page(404, 'Resident Not Found', 'That resident record does not exist.');
}
if (!$resident['is_active']) {
    set_flash('warning', 'This resident is inactive. Reactivate the record before editing it.');
    redirect('modules/residents/view.php?id=' . $id);
}

$households = $household_model->active_list();
$errors     = [];

// Start with the saved values
$form = [
    'first_name'      => $resident['first_name'],
    'middle_name'     => (string) $resident['middle_name'],
    'last_name'       => $resident['last_name'],
    'birth_date'      => $resident['birth_date'],
    'sex'             => $resident['sex'],
    'contact_number'  => (string) $resident['contact_number'],
    'address'         => $resident['address'],
    'household_id'    => (string) ($resident['household_id'] ?? ''),
    'relationship'    => (string) $resident['relationship_to_head'],
    'ec_name'         => $resident['emergency_contact_name'],
    'ec_number'       => $resident['emergency_contact_number'],
    'ec_relationship' => (string) $resident['emergency_contact_relationship'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $current_household = $resident['household_id'] !== null ? (int) $resident['household_id'] : null;
    [$new_form, $errors] = $resident_model->validate_form(false, $current_household);
    $form = $new_form;

    if (!$errors) {
        $duplicate = $resident_model->find_duplicate($form['first_name'], $form['last_name'], $form['birth_date'], $id);
        if ($duplicate) {
            $errors[] = 'Another resident with the same name and birth date already exists (' . $duplicate['resident_no'] . ').';
        }
    }

    if (!$errors) {
        try {
            // Work out WHICH fields changed (we log the field names, not the personal values)
            $before = [
                'first_name' => $resident['first_name'], 'middle_name' => (string) $resident['middle_name'],
                'last_name' => $resident['last_name'], 'birth_date' => $resident['birth_date'], 'sex' => $resident['sex'],
                'contact_number' => (string) $resident['contact_number'], 'address' => $resident['address'],
                'household_id' => (string) ($resident['household_id'] ?? ''), 'relationship' => (string) $resident['relationship_to_head'],
                'ec_name' => $resident['emergency_contact_name'], 'ec_number' => $resident['emergency_contact_number'],
                'ec_relationship' => (string) $resident['emergency_contact_relationship'],
            ];
            $changed = [];
            foreach ($before as $field => $old_value) {
                if ((string) $form[$field] !== (string) $old_value) {
                    $changed[] = $field;
                }
            }

            $resident_model->update($id, $form, current_user_id());
            $audit->record(current_user_id(), 'resident_updated', 'residents', 'resident', $id,
                $changed ? 'Updated: ' . implode(', ', $changed) : 'Saved with no changes');
            set_flash('success', 'Resident information updated.');
            redirect('modules/residents/view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Update resident failed: ' . $e->getMessage());
            $errors[] = 'The changes could not be saved. Please try again.';
        }
    }
}

$mode          = 'edit';
$action_url    = url('modules/residents/edit.php?id=' . $id);
$extra_scripts = ['assets/js/residents.js'];
$page_title    = 'Edit Resident';
require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($errors) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error) : ?>
                <li><?php echo e($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/partials/resident_form.php'; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
