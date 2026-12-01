<?php
// ============================================================
// File: modules/maternal_child/child_edit.php
// Edit a child health record. Needs permission: maternal.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_permission('maternal.manage');

$child_model = new ChildHealth($pdo);

$id    = (int) get_value('id');
$child = $child_model->find($id);
if (!$child) {
    render_error_page(404, 'Record Not Found', 'That child health record does not exist.');
}

$mothers = $child_model->mother_candidates($child['household_id'] !== null ? (int) $child['household_id'] : null, (int) $child['resident_id']);
$errors  = [];
$form    = [
    'mother_resident_id' => (string) ($child['mother_resident_id'] ?? ''),
    'birth_weight_kg'    => (string) $child['birth_weight_kg'],
    'birth_length_cm'    => (string) $child['birth_length_cm'],
    'status'             => $child['status'],
    'notes'              => (string) $child['notes'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    // keep the current mother selectable even if she is no longer in the household list
    $allowed = $mothers;
    if ($child['mother_resident_id'] !== null) {
        $allowed[] = ['id' => $child['mother_resident_id']];
    }
    [$form, $errors] = $child_model->validate_child($allowed);

    if (!$errors) {
        try {
            $child_model->update($id, $form);
            $audit->record(current_user_id(), 'child_record_updated', 'maternal_child', 'child_record', $id,
                'Child health record updated for resident ' . $child['resident_no']);
            set_flash('success', 'Child health record updated.');
            redirect('modules/maternal_child/child_view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Update child record failed: ' . $e->getMessage());
            $errors[] = 'The record could not be saved. Please try again.';
        }
    }
}

$is_edit    = true;
$action_url = url('modules/maternal_child/child_edit.php?id=' . $id);
$cancel_url = url('modules/maternal_child/child_view.php?id=' . $id);
$page_title = 'Edit Child Health Record';
require_once __DIR__ . '/../../includes/header.php';
?>
<p class="text-muted">Child: <strong><?php echo e(Resident::full_name($child)); ?></strong> (<?php echo e($child['resident_no']); ?>)</p>
<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/partials/child_form.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
