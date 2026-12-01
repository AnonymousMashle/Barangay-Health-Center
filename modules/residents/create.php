<?php
// ============================================================
// File: modules/residents/create.php
// Register a new resident (and their first health profile in one transaction).
// Needs permission: resident.create
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Household.php';
require_permission('resident.create');

$resident_model  = new Resident($pdo);
$household_model = new Household($pdo);
$households      = $household_model->active_list();

$errors  = [];
$form    = [
    'first_name' => '', 'middle_name' => '', 'last_name' => '', 'birth_date' => '', 'sex' => '',
    'contact_number' => '', 'address' => '', 'household_id' => '', 'relationship' => '',
    'ec_name' => '', 'ec_number' => '', 'ec_relationship' => '', 'registration_date' => date('Y-m-d'),
];
$profile = ['blood_type' => 'Unknown', 'height_cm' => '', 'weight_kg' => '', 'allergies' => '', 'chronic_conditions' => '', 'notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    [$form, $form_errors]       = $resident_model->validate_form(true);
    [$profile, $profile_errors] = $resident_model->validate_health_profile();
    $errors = array_merge($form_errors, $profile_errors);

    // Duplicate registration check (same first name, last name and birth date)
    if (!$errors) {
        $duplicate = $resident_model->find_duplicate($form['first_name'], $form['last_name'], $form['birth_date']);
        if ($duplicate) {
            $errors[] = 'A resident with the same name and birth date is already registered (' . $duplicate['resident_no'] . '). Please search for that record instead of registering again.';
        }
    }

    if (!$errors) {
        try {
            $new = $resident_model->create($form, $profile, current_user_id());
            $audit->record(current_user_id(), 'resident_created', 'residents', 'resident', $new['id'], 'Resident registered: ' . $new['resident_no']);
            set_flash('success', 'Resident registered with number ' . $new['resident_no'] . '.');
            redirect('modules/residents/view.php?id=' . $new['id']);
        } catch (PDOException $e) {
            error_log('Register resident failed: ' . $e->getMessage());
            $errors[] = 'The resident could not be saved. Please try again.';
        }
    }
}

$mode       = 'create';
$action_url = url('modules/residents/create.php');
$extra_scripts = ['assets/js/residents.js'];
$page_title = 'Register Resident';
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
