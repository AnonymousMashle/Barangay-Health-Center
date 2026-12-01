<?php
// ============================================================
// File: modules/medicines/distribute.php
// Give medicine to a resident. Step 1: choose the resident. Step 2: choose batch and quantity.
// Needs permission: medicine.distribute
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_permission('medicine.distribute');

$resident_model = new Resident($pdo);
$medicine_model = new Medicine($pdo);

$resident_id = (int) get_value('resident_id');
$medicine_id = (int) get_value('medicine_id');
$resident    = null;
if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active']) {
        set_flash('danger', 'Please choose an active resident.');
        redirect('modules/medicines/distribute.php');
    }
}

$batches = $medicine_model->distributable_batches($medicine_id);
$errors  = [];
$form    = ['batch_id' => '', 'quantity' => '', 'remarks' => ''];

if ($resident && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = ['batch_id' => post_value('batch_id'), 'quantity' => post_value('quantity'), 'remarks' => post_value('remarks')];

    $quantity = filter_var($form['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    $batch_id = (int) $form['batch_id'];
    if ($batch_id <= 0) {
        $errors[] = 'Please choose a batch.';
    }
    if ($quantity === false) {
        $errors[] = 'Quantity must be a whole number of 1 or more.';
    }
    if (mb_strlen($form['remarks']) > 255) {
        $errors[] = 'Remarks must be 255 characters or less.';
    }

    if (!$errors) {
        try {
            $medicine_model->remove_stock($batch_id, $quantity, 'distribution', $resident_id, $form['remarks'], current_user_id());
            $audit->record(current_user_id(), 'medicine_distributed', 'medicines', 'medicine_batch', $batch_id,
                'Distributed ' . $quantity . ' unit(s) to resident ' . $resident['resident_no']);
            set_flash('success', 'Distribution recorded for ' . $resident['resident_no'] . '.');
            redirect('modules/medicines/transactions.php?type=distribution');
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Distribution failed: ' . $e->getMessage());
            $errors[] = 'The distribution could not be saved. Please try again.';
        }
    }
}

$page_title = 'Distribute Medicine';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the resident who receives the medicine';
    $picker_url     = url('modules/medicines/distribute.php');
    $picker_extra   = $medicine_id > 0 ? ['medicine_id' => $medicine_id] : [];
    $picker_q       = get_value('q');
    $picker_results = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, '', '', 'active', 10, 0) : [];
    require __DIR__ . '/../../includes/partials/resident_picker.php';
} else {
    ?>
    <p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>)
       &middot; <a href="<?php echo e(url('modules/medicines/distribute.php' . ($medicine_id > 0 ? '?medicine_id=' . $medicine_id : ''))); ?>">Choose another resident</a></p>

    <?php if ($errors) : ?>
        <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="row"><div class="col-lg-7">
        <div class="card"><div class="card-body">
            <?php if (!$batches) : ?>
                <div class="alert alert-warning mb-0">There is no unexpired stock available to distribute.</div>
            <?php else : ?>
                <form method="post" action="<?php echo e(url('modules/medicines/distribute.php?resident_id=' . $resident_id . ($medicine_id > 0 ? '&medicine_id=' . $medicine_id : ''))); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="batch_id" class="form-label">Medicine and batch <span class="required-mark">*</span></label>
                        <select class="form-select" id="batch_id" name="batch_id" required>
                            <option value="">Choose...</option>
                            <?php foreach ($batches as $b) : ?>
                                <option value="<?php echo e($b['id']); ?>" <?php echo $form['batch_id'] === (string) $b['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($b['name'] . ' | batch ' . $b['batch_no'] . ' | expires ' . format_date($b['expiry_date']) . ' | ' . $b['quantity_on_hand'] . ' ' . $b['unit'] . ' left'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Batches that expire first are listed first. Use those first.</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="quantity" class="form-label">Quantity <span class="required-mark">*</span></label>
                            <input type="number" class="form-control" id="quantity" name="quantity" min="1" value="<?php echo e($form['quantity']); ?>" required>
                        </div>
                        <div class="col-md-8">
                            <label for="remarks" class="form-label">Remarks</label>
                            <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" value="<?php echo e($form['remarks']); ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Record distribution</button>
                    <a href="<?php echo e(url('modules/medicines/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
                </form>
            <?php endif; ?>
        </div></div>
    </div></div>
    <?php
}
require_once __DIR__ . '/../../includes/footer.php';
