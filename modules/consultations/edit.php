<?php
// ============================================================
// File: modules/consultations/edit.php
// Update a consultation (add the assessment, treatment, follow-up, visibility).
// Needs permission: consultation.update   (nurses)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Consultation.php';
require_permission('consultation.update');

$consult_model = new Consultation($pdo);

$id           = (int) get_value('id');
$consultation = $consult_model->find($id);
if (!$consultation) {
    render_error_page(404, 'Consultation Not Found', 'That consultation does not exist.');
}
if ($consultation['status'] !== 'active') {
    set_flash('warning', 'A voided consultation cannot be edited.');
    redirect('modules/consultations/view.php?id=' . $id);
}

$errors = [];
$form   = [
    'consultation_date'  => $consultation['consultation_date'],
    'chief_complaint'    => $consultation['chief_complaint'],
    'symptoms'           => (string) $consultation['symptoms'],
    'blood_pressure'     => (string) $consultation['blood_pressure'],
    'temperature_c'      => (string) $consultation['temperature_c'],
    'pulse_rate'         => (string) $consultation['pulse_rate'],
    'weight_kg'          => (string) $consultation['weight_kg'],
    'assessment'         => (string) $consultation['assessment'],
    'treatment'          => (string) $consultation['treatment'],
    'follow_up_date'     => (string) $consultation['follow_up_date'],
    'visible_to_patient' => (int) $consultation['visible_to_patient'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $consult_model->validate_form(true, $consultation['birth_date']);

    if (!$errors) {
        try {
            if ($consult_model->update($id, $form, current_user_id())) {
                $audit->record(current_user_id(), 'consultation_updated', 'consultations', 'consultation', $id,
                    'Consultation updated for resident ' . $consultation['resident_no']);
                set_flash('success', 'Consultation updated.');
                redirect('modules/consultations/view.php?id=' . $id);
            }
            $errors[] = 'The consultation could not be updated. It may have been voided.';
        } catch (PDOException $e) {
            error_log('Update consultation failed: ' . $e->getMessage());
            $errors[] = 'The consultation could not be saved. Please try again.';
        }
    }
}

$can_clinical = true;
$action_url   = url('modules/consultations/edit.php?id=' . $id);
$cancel_url   = url('modules/consultations/view.php?id=' . $id);
$page_title   = 'Edit Consultation';
require_once __DIR__ . '/../../includes/header.php';
?>

<p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($consultation)); ?></strong> (<?php echo e($consultation['resident_no']); ?>)</p>

<?php if ($errors) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error) : ?>
                <li><?php echo e($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/partials/consultation_form.php'; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
