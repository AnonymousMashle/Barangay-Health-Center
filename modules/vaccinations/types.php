<?php
// ============================================================
// File: modules/vaccinations/types.php
// Manage vaccine types (name, number of doses, days between doses).
// Needs permission: vaccination.types
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('vaccination.types');

$vacc_model = new Vaccination($pdo);

$edit_id = (int) get_value('id');
$editing = $edit_id > 0 ? $vacc_model->find_type($edit_id) : false;
if ($edit_id > 0 && !$editing) {
    set_flash('danger', 'That vaccine type does not exist.');
    redirect('modules/vaccinations/types.php');
}

$errors = [];
$form   = [
    'name'          => $editing['name'] ?? '',
    'description'   => $editing['description'] ?? '',
    'total_doses'   => (string) ($editing['total_doses'] ?? '1'),
    'interval_days' => (string) ($editing['interval_days'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_value('action');

    if ($action === 'toggle') {
        $type = $vacc_model->find_type((int) post_value('type_id'));
        if ($type) {
            $new_state = !$type['is_active'];
            $vacc_model->set_type_active((int) $type['id'], $new_state);
            $audit->record(current_user_id(), 'vaccine_type_updated', 'vaccinations', 'vaccine_type', (int) $type['id'],
                ($new_state ? 'Vaccine type activated: ' : 'Vaccine type deactivated: ') . $type['name']);
            set_flash('success', 'Vaccine type ' . ($new_state ? 'activated.' : 'deactivated.'));
        }
        redirect('modules/vaccinations/types.php');
    }

    // save (add or edit)
    $form['name']          = post_value('name');
    $form['description']   = post_value('description');
    $form['total_doses']   = post_value('total_doses');
    $form['interval_days'] = post_value('interval_days');

    $name_length = mb_strlen($form['name']);
    if ($name_length < 2 || $name_length > 80) {
        $errors[] = 'Vaccine name is required (2 to 80 characters).';
    }
    if (mb_strlen($form['description']) > 255) {
        $errors[] = 'Description must be 255 characters or less.';
    }
    $doses = filter_var($form['total_doses'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
    if ($doses === false) {
        $errors[] = 'Total doses must be a whole number from 1 to 10.';
    }
    $interval = null;
    if ($form['interval_days'] !== '') {
        $interval = filter_var($form['interval_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
        if ($interval === false) {
            $errors[] = 'Days between doses must be a whole number from 1 to 3650.';
            $interval = null;
        }
    } elseif ($doses !== false && $doses > 1) {
        $errors[] = 'Please enter the days between doses for a vaccine with more than one dose.';
    }
    if (!$errors && $vacc_model->type_name_exists($form['name'], $edit_id)) {
        $errors[] = 'A vaccine type with that name already exists.';
    }

    if (!$errors) {
        try {
            if ($editing) {
                $vacc_model->update_type($edit_id, $form['name'], $form['description'], $doses, $interval);
                $audit->record(current_user_id(), 'vaccine_type_updated', 'vaccinations', 'vaccine_type', $edit_id, 'Vaccine type updated: ' . $form['name']);
                set_flash('success', 'Vaccine type updated.');
            } else {
                $new_id = $vacc_model->create_type($form['name'], $form['description'], $doses, $interval);
                $audit->record(current_user_id(), 'vaccine_type_created', 'vaccinations', 'vaccine_type', $new_id, 'Vaccine type created: ' . $form['name']);
                set_flash('success', 'Vaccine type added.');
            }
            redirect('modules/vaccinations/types.php');
        } catch (PDOException $e) {
            error_log('Save vaccine type failed: ' . $e->getMessage());
            $errors[] = 'The vaccine type could not be saved. Please try again.';
        }
    }
}

$types      = $vacc_model->types(false);
$page_title = 'Vaccine Types';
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

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Vaccine</th><th>Doses</th><th>Days between</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($types as $t) : ?>
                            <tr>
                                <td><?php echo e($t['name']); ?><div class="small text-muted"><?php echo e($t['description'] ?? ''); ?></div></td>
                                <td><?php echo e($t['total_doses']); ?></td>
                                <td><?php echo e($t['interval_days'] ?? '—'); ?></td>
                                <td><?php echo $t['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/vaccinations/types.php?id=' . (int) $t['id'])); ?>">Edit</a>
                                    <form method="post" action="<?php echo e(url('modules/vaccinations/types.php')); ?>" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="type_id" value="<?php echo e($t['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-<?php echo $t['is_active'] ? 'danger' : 'success'; ?>"
                                                data-confirm="<?php echo $t['is_active'] ? 'Deactivate' : 'Activate'; ?> <?php echo e($t['name']); ?>?">
                                            <?php echo $t['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><?php echo $editing ? 'Edit vaccine type' : 'Add vaccine type'; ?></div>
            <div class="card-body">
                <form method="post" action="<?php echo e(url('modules/vaccinations/types.php' . ($editing ? '?id=' . $edit_id : ''))); ?>" autocomplete="off">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="save">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name <span class="required-mark">*</span></label>
                        <input type="text" class="form-control" id="name" name="name" maxlength="80" value="<?php echo e($form['name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <input type="text" class="form-control" id="description" name="description" maxlength="255" value="<?php echo e($form['description']); ?>">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="total_doses" class="form-label">Total doses <span class="required-mark">*</span></label>
                            <input type="number" class="form-control" id="total_doses" name="total_doses" min="1" max="10" value="<?php echo e($form['total_doses']); ?>" required>
                        </div>
                        <div class="col-6">
                            <label for="interval_days" class="form-label">Days between doses</label>
                            <input type="number" class="form-control" id="interval_days" name="interval_days" min="1" max="3650" value="<?php echo e($form['interval_days']); ?>">
                        </div>
                    </div>
                    <div class="alert alert-info small">Check the schedule with your health center. These values decide when a dose is "overdue".</div>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save</button>
                    <?php if ($editing) : ?>
                        <a href="<?php echo e(url('modules/vaccinations/types.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
