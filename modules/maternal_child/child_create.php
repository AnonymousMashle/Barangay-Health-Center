<?php
// ============================================================
// File: modules/maternal_child/child_create.php
// Register a child health record (children under 6 years old).
// Step 1: choose the child. Step 2: fill in the form.
// Needs permission: maternal.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_permission('maternal.manage');

$resident_model = new Resident($pdo);
$child_model    = new ChildHealth($pdo);
$min_birth      = date('Y-m-d', strtotime('-6 years'));

$resident_id = (int) get_value('resident_id');
$resident    = null;
$mothers     = [];
if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active']) {
        set_flash('danger', 'Please choose an active resident.');
        redirect('modules/maternal_child/child_create.php');
    }
    if ($resident['birth_date'] < $min_birth) {
        set_flash('danger', 'Child health records are for children under 6 years old.');
        redirect('modules/maternal_child/child_create.php');
    }
    $existing = $child_model->find_by_resident($resident_id);
    if ($existing) {
        set_flash('warning', 'This child already has a child health record.');
        redirect('modules/maternal_child/child_view.php?id=' . (int) $existing['id']);
    }
    $mothers = $child_model->mother_candidates($resident['household_id'] !== null ? (int) $resident['household_id'] : null, $resident_id);
}

$errors = [];
$form   = ['mother_resident_id' => '', 'birth_weight_kg' => '', 'birth_length_cm' => '', 'status' => 'active', 'notes' => ''];

if ($resident && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $child_model->validate_child($mothers);

    if (!$errors) {
        try {
            $new_id = $child_model->create($resident_id, $form, current_user_id());
            $audit->record(current_user_id(), 'child_record_registered', 'maternal_child', 'child_record', $new_id,
                'Child health record registered for resident ' . $resident['resident_no']);
            set_flash('success', 'Child health record registered.');
            redirect('modules/maternal_child/child_view.php?id=' . $new_id);
        } catch (PDOException $e) {
            error_log('Register child record failed: ' . $e->getMessage());
            $errors[] = 'The record could not be saved. Please try again.';
        }
    }
}

$is_edit    = false;
$page_title = 'Register Child Health Record';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the child';
    $picker_url     = url('modules/maternal_child/child_create.php');
    $picker_extra   = [];
    $picker_q       = get_value('q');
    $found          = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, '', '', 'active', 20, 0) : [];
    // only children under 6
    $picker_results = array_values(array_filter($found, fn($r) => $r['birth_date'] >= $min_birth));
    require __DIR__ . '/../../includes/partials/resident_picker.php';
} else {
    ?>
    <p class="text-muted">Child: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>, <?php echo e(calculate_age($resident['birth_date'])); ?>)
       &middot; <a href="<?php echo e(url('modules/maternal_child/child_create.php')); ?>">Choose another child</a></p>
    <?php if ($errors) : ?>
        <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php
    $action_url = url('modules/maternal_child/child_create.php?resident_id=' . $resident_id);
    $cancel_url = url('modules/maternal_child/index.php?view=children');
    require __DIR__ . '/../../includes/partials/child_form.php';
}

require_once __DIR__ . '/../../includes/footer.php';
