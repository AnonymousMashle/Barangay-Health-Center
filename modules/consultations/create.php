<?php
// ============================================================
// File: modules/consultations/create.php
// Record a consultation. Step 1: choose the resident. Step 2: fill in the form.
// Needs permission: consultation.create
// Only users with consultation.update (nurses) can record the assessment and treatment.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Consultation.php';
require_permission('consultation.create');

$resident_model = new Resident($pdo);
$consult_model  = new Consultation($pdo);
$can_clinical   = has_permission('consultation.update');

$resident_id = (int) get_value('resident_id');
$resident    = null;
if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active']) {
        set_flash('danger', 'Please choose an active resident.');
        redirect('modules/consultations/create.php');
    }
}

$errors = [];
$form   = [
    'consultation_date' => date('Y-m-d'), 'chief_complaint' => '', 'symptoms' => '', 'blood_pressure' => '',
    'temperature_c' => '', 'pulse_rate' => '', 'weight_kg' => '', 'assessment' => '', 'treatment' => '',
    'follow_up_date' => '', 'visible_to_patient' => 0,
];

if ($resident && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $consult_model->validate_form($can_clinical, $resident['birth_date']);

    if (!$errors) {
        try {
            $new_id = $consult_model->create($resident_id, $form, current_user_id());
            $audit->record(current_user_id(), 'consultation_created', 'consultations', 'consultation', $new_id,
                'Consultation recorded for resident ' . $resident['resident_no']);
            set_flash('success', 'Consultation recorded.');
            redirect('modules/consultations/view.php?id=' . $new_id);
        } catch (PDOException $e) {
            error_log('Create consultation failed: ' . $e->getMessage());
            $errors[] = 'The consultation could not be saved. Please try again.';
        }
    }
}

$page_title = 'New Consultation';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the resident';
    $picker_url     = url('modules/consultations/create.php');
    $picker_extra   = [];
    $picker_q       = get_value('q');
    $picker_results = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, '', '', 'active', 10, 0) : [];
    require __DIR__ . '/../../includes/partials/resident_picker.php';
} else {
    ?>
    <p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong>
       (<?php echo e($resident['resident_no']); ?>, <?php echo e(calculate_age($resident['birth_date'])); ?>)
       &middot; <a href="<?php echo e(url('modules/consultations/create.php')); ?>">Choose another resident</a></p>

    <?php if ($errors) : ?>
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error) : ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php
    $action_url = url('modules/consultations/create.php?resident_id=' . $resident_id);
    $cancel_url = url('modules/residents/view.php?id=' . $resident_id);
    require __DIR__ . '/../../includes/partials/consultation_form.php';
}

require_once __DIR__ . '/../../includes/footer.php';
