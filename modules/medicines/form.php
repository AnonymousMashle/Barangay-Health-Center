<?php
// ============================================================
// File: modules/medicines/form.php
// Add a medicine (no id) or edit one (?id=3). Needs permission: medicine.manage
// Stock itself is NOT edited here: use "Stock in" / "Stock out" so every change is in the history.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.manage');

$medicine_model = new Medicine($pdo);

$id       = (int) get_value('id');
$is_edit  = $id > 0;
$medicine = null;
if ($is_edit) {
    $medicine = $medicine_model->find($id);
    if (!$medicine) {
        render_error_page(404, 'Medicine Not Found', 'That medicine does not exist.');
    }
}

$errors = [];
$form   = [
    'name'          => $medicine['name'] ?? '',
    'generic_name'  => $medicine['generic_name'] ?? '',
    'form'          => $medicine['form'] ?? '',
    'unit'          => $medicine['unit'] ?? 'pcs',
    'reorder_level' => (string) ($medicine['reorder_level'] ?? '0'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    [$form, $errors] = $medicine_model->validate_medicine();

    if (!$errors && $medicine_model->name_exists($form['name'], $id)) {
        $errors[] = 'A medicine with that name already exists.';
    }
    if (!$errors) {
        try {
            if ($is_edit) {
                $medicine_model->update_medicine($id, $form);
                $audit->record(current_user_id(), 'medicine_updated', 'medicines', 'medicine', $id, 'Medicine updated: ' . $form['name']);
                set_flash('success', 'Medicine updated.');
            } else {
                $id = $medicine_model->create_medicine($form);
                $audit->record(current_user_id(), 'medicine_created', 'medicines', 'medicine', $id, 'Medicine added: ' . $form['name']);
                set_flash('success', 'Medicine added. Now record its stock with "Stock in".');
            }
            redirect('modules/medicines/view.php?id=' . $id);
        } catch (PDOException $e) {
            error_log('Save medicine failed: ' . $e->getMessage());
            $errors[] = 'The medicine could not be saved. Please try again.';
        }
    }
}

$page_title = $is_edit ? 'Edit Medicine' : 'Add Medicine';
require_once __DIR__ . '/../../includes/header.php';
?>
<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row"><div class="col-lg-7">
    <div class="card"><div class="card-body">
        <form method="post" action="<?php echo e(url('modules/medicines/form.php' . ($is_edit ? '?id=' . $id : ''))); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="name" class="form-label">Medicine name and strength <span class="required-mark">*</span></label>
                <input type="text" class="form-control" id="name" name="name" maxlength="100" placeholder="Paracetamol 500 mg" value="<?php echo e($form['name']); ?>" required>
            </div>
            <div class="mb-3">
                <label for="generic_name" class="form-label">Generic name</label>
                <input type="text" class="form-control" id="generic_name" name="generic_name" maxlength="100" value="<?php echo e($form['generic_name']); ?>">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="form" class="form-label">Form</label>
                    <input type="text" class="form-control" id="form" name="form" maxlength="30" placeholder="tablet" value="<?php echo e($form['form']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="unit" class="form-label">Unit</label>
                    <input type="text" class="form-control" id="unit" name="unit" maxlength="20" placeholder="tablets" value="<?php echo e($form['unit']); ?>">
                </div>
                <div class="col-md-4">
                    <label for="reorder_level" class="form-label">Low-stock level</label>
                    <input type="number" class="form-control" id="reorder_level" name="reorder_level" min="0" max="1000000" value="<?php echo e($form['reorder_level']); ?>">
                </div>
            </div>
            <div class="alert alert-info small">A medicine is shown as LOW STOCK when its unexpired stock is at or below the low-stock level.</div>
            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save</button>
            <a href="<?php echo e(url($is_edit ? 'modules/medicines/view.php?id=' . $id : 'modules/medicines/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div></div>
</div></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
