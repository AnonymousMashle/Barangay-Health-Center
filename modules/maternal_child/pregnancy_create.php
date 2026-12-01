<?php
// ============================================================
// File: modules/maternal_child/pregnancy_create.php
// Register a pregnancy. Step 1: choose the mother. Step 2: fill in the form.
// Needs permission: maternal.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Pregnancy.php';
require_permission('maternal.manage');

$resident_model  = new Resident($pdo);
$pregnancy_model = new Pregnancy($pdo);

$resident_id = (int) get_value('resident_id');
$resident    = null;
if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active'] || $resident['sex'] !== 'Female') {
        set_flash('danger', 'Please choose an active female resident.');
        redirect('modules/maternal_child/pregnancy_create.php');
    }
    $existing = $pregnancy_model->ongoing_for_resident($resident_id);
    if ($existing) {
        set_flash('warning', 'This resident already has an ongoing pregnancy record.');
        redirect('modules/maternal_child/pregnancy_view.php?id=' . (int) $existing['id']);
    }
}

$errors = [];
$form   = ['lmp_date' => '', 'expected_delivery_date' => '', 'gravida' => '1', 'para' => '0', 'risk_level' => 'normal', 'notes' => ''];

if ($resident && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $pregnancy_model->validate_pregnancy(false);

    if (!$errors) {
        try {
            $new_id = $pregnancy_model->create($resident_id, $form, current_user_id());
            $audit->record(current_user_id(), 'pregnancy_registered', 'maternal_child', 'pregnancy', $new_id,
                'Pregnancy registered for resident ' . $resident['resident_no']);
            set_flash('success', 'Pregnancy registered.');
            redirect('modules/maternal_child/pregnancy_view.php?id=' . $new_id);
        } catch (PDOException $e) {
            error_log('Register pregnancy failed: ' . $e->getMessage());
            $errors[] = 'The pregnancy could not be saved. Please try again.';
        }
    }
}

$is_edit = false;
$page_title = 'Register Pregnancy';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the mother';
    $picker_url     = url('modules/maternal_child/pregnancy_create.php');
    $picker_extra   = [];
    $picker_q       = get_value('q');
    $picker_results = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, 'Female', '', 'active', 10, 0) : [];
    require __DIR__ . '/../../includes/partials/resident_picker.php';
} else {
    ?>
    <p class="text-muted">Mother: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>, <?php echo e(calculate_age($resident['birth_date'])); ?>)
       &middot; <a href="<?php echo e(url('modules/maternal_child/pregnancy_create.php')); ?>">Choose another resident</a></p>
    <?php if ($errors) : ?>
        <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php
    $action_url = url('modules/maternal_child/pregnancy_create.php?resident_id=' . $resident_id);
    $cancel_url = url('modules/maternal_child/index.php');
    require __DIR__ . '/../../includes/partials/pregnancy_form.php';
}

require_once __DIR__ . '/../../includes/footer.php';
