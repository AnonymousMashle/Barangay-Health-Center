<?php
// ============================================================
// File: modules/vaccinations/edit.php
// Correct a vaccination record (date, next dose, batch, remarks) or void it.
// The vaccine and dose number cannot change: void the record and enter a new one instead.
// Needs permission: vaccination.record
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('vaccination.record');

$vacc_model = new Vaccination($pdo);

$id     = (int) get_value('id');
$record = $vacc_model->find_record($id);
if (!$record) {
    render_error_page(404, 'Record Not Found', 'That vaccination record does not exist.');
}
if ($record['status'] !== 'valid') {
    set_flash('warning', 'A voided vaccination record cannot be edited.');
    redirect('modules/vaccinations/card.php?id=' . (int) $record['resident_id']);
}

$is_final = (int) $record['dose_number'] >= (int) $record['total_doses'];
$errors   = [];
$form     = [
    'dose_number'   => (string) $record['dose_number'],
    'date_given'    => $record['date_given'],
    'next_due_date' => (string) $record['next_due_date'],
    'batch_lot_no'  => (string) $record['batch_lot_no'],
    'remarks'       => (string) $record['remarks'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');

    if ($action === 'void') {
        $reason = post_value('void_reason');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 200) {
            $errors[] = 'Please give a reason of 5 to 200 characters.';
        } elseif ($vacc_model->void_record($id, $reason)) {
            $audit->record(current_user_id(), 'vaccination_voided', 'vaccinations', 'vaccination', $id,
                'Vaccination record voided for resident ' . $record['resident_no']);
            set_flash('success', 'Vaccination record voided. It stays in the history.');
            redirect('modules/vaccinations/card.php?id=' . (int) $record['resident_id']);
        } else {
            $errors[] = 'This record was already voided.';
        }
    } else {
        // For validation the dose number is fixed to the saved one
        $_POST['dose_number'] = (string) $record['dose_number'];
        [$form, $errors] = $vacc_model->validate_record(
            ['total_doses' => $record['total_doses']], $record['birth_date'], false
        );
        $form['dose_number'] = (string) $record['dose_number'];

        if (!$errors) {
            try {
                if ($vacc_model->update_record($id, $form, $is_final)) {
                    $audit->record(current_user_id(), 'vaccination_updated', 'vaccinations', 'vaccination', $id,
                        'Vaccination record updated for resident ' . $record['resident_no']);
                    set_flash('success', 'Vaccination record updated.');
                    redirect('modules/vaccinations/card.php?id=' . (int) $record['resident_id']);
                }
                $errors[] = 'The record could not be updated.';
            } catch (PDOException $e) {
                error_log('Update vaccination failed: ' . $e->getMessage());
                $errors[] = 'The record could not be saved. Please try again.';
            }
        }
    }
}

$page_title = 'Edit Vaccination Record';
require_once __DIR__ . '/../../includes/header.php';
?>

<p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($record)); ?></strong> (<?php echo e($record['resident_no']); ?>)
   &middot; <strong><?php echo e($record['vaccine_name']); ?></strong>, dose <?php echo e($record['dose_number'] . ' of ' . $record['total_doses']); ?></p>

<?php if ($errors) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error) : ?>
                <li><?php echo e($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card"><div class="card-body">
            <form method="post" action="<?php echo e(url('modules/vaccinations/edit.php?id=' . $id)); ?>" autocomplete="off">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="date_given" class="form-label">Date given <span class="required-mark">*</span></label>
                        <input type="date" class="form-control" id="date_given" name="date_given" max="<?php echo e(date('Y-m-d')); ?>"
                               value="<?php echo e($form['date_given']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="next_due_date" class="form-label">Next dose due</label>
                        <input type="date" class="form-control" id="next_due_date" name="next_due_date" value="<?php echo e($form['next_due_date']); ?>"
                               <?php echo $is_final ? 'disabled' : ''; ?>>
                        <?php if ($is_final) : ?><div class="form-text">This is the last dose of the series.</div><?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label for="batch_lot_no" class="form-label">Batch / lot number</label>
                        <input type="text" class="form-control" id="batch_lot_no" name="batch_lot_no" maxlength="50" value="<?php echo e($form['batch_lot_no']); ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="remarks" class="form-label">Remarks</label>
                        <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" value="<?php echo e($form['remarks']); ?>">
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Save changes</button>
                    <a href="<?php echo e(url('modules/vaccinations/card.php?id=' . (int) $record['resident_id'])); ?>" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div></div>
    </div>

    <div class="col-lg-5">
        <div class="card border-danger">
            <div class="card-header text-danger">Void this record</div>
            <div class="card-body">
                <p class="small text-muted">Use this if the record was entered by mistake (wrong person, vaccine or dose).
                   It stays in the history but no longer counts.</p>
                <form method="post" action="<?php echo e(url('modules/vaccinations/edit.php?id=' . $id)); ?>">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="void">
                    <input type="text" class="form-control mb-2" name="void_reason" maxlength="200" minlength="5" required placeholder="Reason for voiding">
                    <button type="submit" class="btn btn-outline-danger" data-confirm="Void this vaccination record? This cannot be undone.">
                        <i class="bi bi-x-octagon me-1"></i>Void record
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
