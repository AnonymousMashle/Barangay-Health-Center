<?php
// ============================================================
// File: modules/medicines/stock_in.php
// Record a delivery (stock in). Needs permission: medicine.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.manage');

$medicine_model = new Medicine($pdo);
$medicines      = $medicine_model->active_list();

$errors = [];
$form   = ['medicine_id' => (string) (int) get_value('medicine_id'), 'batch_no' => '', 'expiry_date' => '', 'quantity' => '', 'remarks' => ''];
if ($form['medicine_id'] === '0') {
    $form['medicine_id'] = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = [
        'medicine_id' => post_value('medicine_id'), 'batch_no' => post_value('batch_no'),
        'expiry_date' => post_value('expiry_date'), 'quantity' => post_value('quantity'), 'remarks' => post_value('remarks'),
    ];

    $medicine = $medicine_model->find((int) $form['medicine_id']);
    if (!$medicine || !$medicine['is_active']) {
        $errors[] = 'Please choose an active medicine.';
    }
    $batch_length = mb_strlen($form['batch_no']);
    if ($batch_length < 1 || $batch_length > 50) {
        $errors[] = 'Batch number is required (up to 50 characters).';
    }
    if (!is_valid_date($form['expiry_date']) || $form['expiry_date'] <= date('Y-m-d')) {
        $errors[] = 'The expiry date must be a valid date in the future. Expired medicine cannot be added to stock.';
    }
    $quantity = filter_var($form['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    if ($quantity === false) {
        $errors[] = 'Quantity must be a whole number from 1 to 1,000,000.';
    }
    if (mb_strlen($form['remarks']) > 255) {
        $errors[] = 'Remarks must be 255 characters or less.';
    }

    if (!$errors) {
        try {
            $batch_id = $medicine_model->stock_in((int) $medicine['id'], $form['batch_no'], $form['expiry_date'], $quantity, $form['remarks'], current_user_id());
            $audit->record(current_user_id(), 'stock_in', 'medicines', 'medicine_batch', $batch_id,
                'Stock in: ' . $quantity . ' of ' . $medicine['name'] . ', batch ' . $form['batch_no']);
            set_flash('success', 'Stock recorded: ' . $quantity . ' ' . $medicine['unit'] . ' of ' . $medicine['name'] . '.');
            redirect('modules/medicines/view.php?id=' . (int) $medicine['id']);
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();            // a rule was broken: safe to show
        } catch (PDOException $e) {
            error_log('Stock in failed: ' . $e->getMessage());
            $errors[] = 'The stock could not be saved. Please try again.';
        }
    }
}

$page_title = 'Stock In';
require_once __DIR__ . '/../../includes/header.php';
?>
<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row"><div class="col-lg-7">
    <div class="card"><div class="card-body">
        <form method="post" action="<?php echo e(url('modules/medicines/stock_in.php')); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="medicine_id" class="form-label">Medicine <span class="required-mark">*</span></label>
                <select class="form-select" id="medicine_id" name="medicine_id" required>
                    <option value="">Choose a medicine...</option>
                    <?php foreach ($medicines as $m) : ?>
                        <option value="<?php echo e($m['id']); ?>" <?php echo $form['medicine_id'] === (string) $m['id'] ? 'selected' : ''; ?>><?php echo e($m['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="batch_no" class="form-label">Batch number <span class="required-mark">*</span></label>
                    <input type="text" class="form-control" id="batch_no" name="batch_no" maxlength="50" value="<?php echo e($form['batch_no']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label for="expiry_date" class="form-label">Expiry date <span class="required-mark">*</span></label>
                    <input type="date" class="form-control" id="expiry_date" name="expiry_date" min="<?php echo e(date('Y-m-d', strtotime('+1 day'))); ?>" value="<?php echo e($form['expiry_date']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label for="quantity" class="form-label">Quantity <span class="required-mark">*</span></label>
                    <input type="number" class="form-control" id="quantity" name="quantity" min="1" max="1000000" value="<?php echo e($form['quantity']); ?>" required>
                </div>
            </div>
            <div class="mb-3">
                <label for="remarks" class="form-label">Remarks</label>
                <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" placeholder="Delivery from the municipal health office" value="<?php echo e($form['remarks']); ?>">
            </div>
            <div class="alert alert-info small">If the batch number already exists for this medicine, the quantity is added to that batch (the expiry date must match).</div>
            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Record stock in</button>
            <a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div></div>
</div></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
