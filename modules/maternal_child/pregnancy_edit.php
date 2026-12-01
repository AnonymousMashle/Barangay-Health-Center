<?php
// ============================================================
// File: modules/maternal_child/pregnancy_edit.php
// Edit a pregnancy (dates, risk, status, delivery). Needs permission: maternal.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Pregnancy.php';
require_permission('maternal.manage');

$pregnancy_model = new Pregnancy($pdo);

$id        = (int) get_value('id');
$pregnancy = $pregnancy_model->find($id);
if (!$pregnancy) {
    render_error_page(404, 'Pregnancy Not Found', 'That pregnancy record does not exist.');
}

$errors = [];
$form   = [
    'lmp_date' => $pregnancy['lmp_date'], 'expected_delivery_date' => $pregnancy['expected_delivery_date'],
    'gravida' => (string) $pregnancy['gravida'], 'para' => (string) $pregnancy['para'],
    'risk_level' => $pregnancy['risk_level'], 'notes' => (string) $pregnancy['notes'],
    'status' => $pregnancy['status'], 'delivery_date' => (string) $pregnancy['delivery_date'],
    'outcome_notes' => (string) $pregnancy['outcome_notes'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $pregnancy_model->validate_pregnancy(true);

    // Only one ongoing pregnancy per resident
    if (!$errors && $form['status'] === 'ongoing' && $pregnancy['status'] !== 'ongoing') {
        $other = $pregnancy_model->ongoing_for_resident((int) $pregnancy['resident_id']);
        if ($other) {
            $errors[] = 'This resident already has another ongoing pregnancy.';
        }
    }

    if (!$errors) {
        try {
            $pregnancy_model->update($id, $form);
            $note = 'Pregnancy record updated';
            if ($form['status'] !== $pregnancy['status']) {
                $note .= '; status changed from ' . $pregnancy['status'] . ' to ' . $form['status'];
            }
            $audit->record(current_user_id(), 'pregnancy_updated', 'maternal_child', 'pregnancy', $id, $note);
            set_flash('success', 'Pregnancy record updated.');
            redirect('modules/maternal_child/pregnancy_view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Update pregnancy failed: ' . $e->getMessage());
            $errors[] = 'The pregnancy could not be saved. Please try again.';
        }
    }
}

$is_edit    = true;
$action_url = url('modules/maternal_child/pregnancy_edit.php?id=' . $id);
$cancel_url = url('modules/maternal_child/pregnancy_view.php?id=' . $id);
$page_title = 'Edit Pregnancy';
require_once __DIR__ . '/../../includes/header.php';
?>
<p class="text-muted">Mother: <strong><?php echo e(Resident::full_name($pregnancy)); ?></strong> (<?php echo e($pregnancy['resident_no']); ?>)</p>
<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/partials/pregnancy_form.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
