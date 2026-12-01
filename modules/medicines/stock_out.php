<?php
// ============================================================
// File: modules/medicines/stock_out.php
// Remove stock that is NOT given to a resident (damaged, expired, lost...).
// A reason is required. Needs permission: medicine.distribute
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.distribute');

$medicine_model = new Medicine($pdo);
$medicine_id    = (int) get_value('medicine_id');
$batches        = $medicine_model->removable_batches($medicine_id);

$errors = [];
$form   = ['batch_id' => '', 'quantity' => '', 'remarks' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = ['batch_id' => post_value('batch_id'), 'quantity' => post_value('quantity'), 'remarks' => post_value('remarks')];

    $batch_id = (int) $form['batch_id'];
    $quantity = filter_var($form['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    if ($batch_id <= 0) {
        $errors[] = 'Please choose a batch.';
    }
    if ($quantity === false) {
        $errors[] = 'Quantity must be a whole number of 1 or more.';
    }
    $reason_length = mb_strlen($form['remarks']);
    if ($reason_length < 3 || $reason_length > 255) {
        $errors[] = 'Please give a reason (3 to 255 characters), for example "expired" or "damaged packaging".';
    }

    if (!$errors) {
        try {
            $medicine_model->remove_stock($batch_id, $quantity, 'stock_out', null, $form['remarks'], current_user_id());
            $audit->record(current_user_id(), 'stock_out', 'medicines', 'medicine_batch', $batch_id, 'Stock out: ' . $quantity . ' unit(s) removed');
            set_flash('success', 'Stock removed.');
            redirect('modules/medicines/transactions.php?type=stock_out');
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Stock out failed: ' . $e->getMessage());
            $errors[] = 'The stock change could not be saved. Please try again.';
        }
    }
}

$page_title = 'Stock Out';
require_once __DIR__ . '/../../includes/header.php';
?>
<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row"><div class="col-lg-7">
    <div class="card"><div class="card-body">
        <?php if (!$batches) : ?>
            <div class="alert alert-warning mb-0">There is no stock to remove.</div>
        <?php else : ?>
            <form method="post" action="<?php echo e(url('modules/medicines/stock_out.php' . ($medicine_id > 0 ? '?medicine_id=' . $medicine_id : ''))); ?>" autocomplete="off">
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label for="batch_id" class="form-label">Medicine and batch <span class="required-mark">*</span></label>
                    <select class="form-select" id="batch_id" name="batch_id" required>
                        <option value="">Choose...</option>
                        <?php foreach ($batches as $b) : ?>
                            <option value="<?php echo e($b['id']); ?>" <?php echo $form['batch_id'] === (string) $b['id'] ? 'selected' : ''; ?>>
                                <?php echo e($b['name'] . ' | batch ' . $b['batch_no'] . ' | expires ' . format_date($b['expiry_date']) . ($b['expiry_date'] < date('Y-m-d') ? ' (EXPIRED)' : '') . ' | ' . $b['quantity_on_hand'] . ' ' . $b['unit']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label for="quantity" class="form-label">Quantity <span class="required-mark">*</span></label>
                        <input type="number" class="form-control" id="quantity" name="quantity" min="1" value="<?php echo e($form['quantity']); ?>" required>
                    </div>
                    <div class="col-md-8">
                        <label for="remarks" class="form-label">Reason <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" value="<?php echo e($form['remarks']); ?>" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-danger" data-confirm="Remove this stock? This cannot be undone, but it is kept in the history.">
                    <i class="bi bi-box-arrow-up me-1"></i>Record stock out
                </button>
                <a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
            </form>
        <?php endif; ?>
    </div></div>
</div></div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
