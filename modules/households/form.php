<?php
// ============================================================
// File: modules/households/form.php
// Add a household (no id in the address) or edit one (?id=3).
// Needs permission: household.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Household.php';
require_permission('household.manage');

$household_model = new Household($pdo);

$id        = (int) get_value('id');
$is_edit   = $id > 0;
$household = null;

if ($is_edit) {
    $household = $household_model->find($id);
    if (!$household) {
        render_error_page(404, 'Household Not Found', 'That household does not exist.');
    }
    if (!$household['is_active']) {
        set_flash('warning', 'This household is inactive. Reactivate it before editing.');
        redirect('modules/households/view.php?id=' . $id);
    }
}

$errors = [];
$form   = [
    'purok'   => $household['purok'] ?? '',
    'address' => $household['address'] ?? '',
    'remarks' => $household['remarks'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $form['purok']   = post_value('purok');
    $form['address'] = post_value('address');
    $form['remarks'] = post_value('remarks');

    if (mb_strlen($form['purok']) > 50) {
        $errors[] = 'Purok must be 50 characters or less.';
    }
    $address_length = mb_strlen($form['address']);
    if ($address_length < 1 || $address_length > 255) {
        $errors[] = 'Address is required (up to 255 characters).';
    }
    if (mb_strlen($form['remarks']) > 255) {
        $errors[] = 'Remarks must be 255 characters or less.';
    }

    if (!$errors) {
        try {
            if ($is_edit) {
                $household_model->update($id, $form['purok'], $form['address'], $form['remarks']);
                $audit->record(current_user_id(), 'household_updated', 'households', 'household', $id, 'Household updated: ' . $household['household_no']);
                set_flash('success', 'Household updated.');
            } else {
                $id = $household_model->create($form['purok'], $form['address'], $form['remarks'], current_user_id());
                $created = $household_model->find($id);
                $audit->record(current_user_id(), 'household_created', 'households', 'household', $id, 'Household created: ' . $created['household_no']);
                set_flash('success', 'Household ' . $created['household_no'] . ' created.');
            }
            redirect('modules/households/view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Save household failed: ' . $e->getMessage());
            $errors[] = 'The household could not be saved. Please try again.';
        }
    }
}

$page_title = $is_edit ? 'Edit Household' : 'Add Household';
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

<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <form method="post" action="<?php echo e(url('modules/households/form.php' . ($is_edit ? '?id=' . $id : ''))); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <?php if ($is_edit) : ?>
                        <div class="mb-3">
                            <label class="form-label">Household number</label>
                            <input type="text" class="form-control" value="<?php echo e($household['household_no']); ?>" disabled>
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label for="purok" class="form-label">Purok</label>
                        <input type="text" class="form-control" id="purok" name="purok" maxlength="50" placeholder="Purok 1"
                               value="<?php echo e($form['purok']); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="address" name="address" maxlength="255"
                               value="<?php echo e($form['address']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Remarks</label>
                        <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255"
                               value="<?php echo e($form['remarks']); ?>">
                    </div>
                    <?php if (!$is_edit) : ?>
                        <div class="alert alert-info small">The household number is created automatically when you save.</div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save household</button>
                    <a href="<?php echo e(url($is_edit ? 'modules/households/view.php?id=' . $id : 'modules/households/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
