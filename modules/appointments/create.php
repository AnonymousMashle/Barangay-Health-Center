<?php
// ============================================================
// File: modules/appointments/create.php
// Staff books an appointment for a resident (walk-in or phone call).
// It is approved right away. Needs permission: appointment.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Appointment.php';
require_permission('appointment.manage');

$resident_model = new Resident($pdo);
$appt_model     = new Appointment($pdo);

$resident_id = (int) get_value('resident_id');
$resident    = null;
if ($resident_id > 0) {
    $resident = $resident_model->find($resident_id);
    if (!$resident || !$resident['is_active']) {
        set_flash('danger', 'Please choose an active resident.');
        redirect('modules/appointments/create.php');
    }
}

$errors = [];
$form   = ['service_type' => 'consultation', 'date' => '', 'time' => '', 'reason' => ''];
$slots  = $appt_model->slot_times();

if ($resident && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = ['service_type' => post_value('service_type'), 'date' => post_value('date'), 'time' => post_value('time'), 'reason' => post_value('reason')];

    if (!array_key_exists($form['service_type'], Appointment::SERVICES)) {
        $errors[] = 'Please choose a service.';
    }
    if (mb_strlen($form['reason']) > 255) {
        $errors[] = 'The reason must be 255 characters or less.';
    }
    $errors = array_merge($errors, $appt_model->check_schedule($form['date'], $form['time'], 'staff'));

    if (!$errors) {
        try {
            $new_id = $appt_model->create_booked($resident_id, $form['service_type'], $form['reason'], $form['date'], $form['time'], current_user_id());
            $audit->record(current_user_id(), 'appointment_booked', 'appointments', 'appointment', $new_id, 'Appointment booked for resident ' . $resident['resident_no']);
            set_flash('success', 'Appointment booked and approved.');
            redirect('modules/appointments/view.php?id=' . $new_id);
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Book appointment failed: ' . $e->getMessage());
            $errors[] = 'The appointment could not be saved. Please try again.';
        }
    }
}

$page_title = 'Book an Appointment';
require_once __DIR__ . '/../../includes/header.php';

if (!$resident) {
    $picker_title   = 'Step 1: Choose the resident';
    $picker_url     = url('modules/appointments/create.php');
    $picker_extra   = [];
    $picker_q       = get_value('q');
    $picker_results = mb_strlen($picker_q) >= 2 ? $resident_model->search_residents($picker_q, '', '', 'active', 10, 0) : [];
    require __DIR__ . '/../../includes/partials/resident_picker.php';
} else {
    ?>
    <p class="text-muted">Resident: <strong><?php echo e(Resident::full_name($resident)); ?></strong> (<?php echo e($resident['resident_no']); ?>)
       &middot; <a href="<?php echo e(url('modules/appointments/create.php')); ?>">Choose another resident</a></p>

    <?php if ($errors) : ?>
        <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="row"><div class="col-lg-7">
        <div class="card"><div class="card-body">
            <form method="post" action="<?php echo e(url('modules/appointments/create.php?resident_id=' . $resident_id)); ?>" autocomplete="off">
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label for="service_type" class="form-label">Service <span class="required-mark">*</span></label>
                    <select class="form-select" id="service_type" name="service_type" required>
                        <?php foreach (Appointment::SERVICES as $value => $label) : ?>
                            <option value="<?php echo e($value); ?>" <?php echo $form['service_type'] === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="date" class="form-label">Date <span class="required-mark">*</span></label>
                        <input type="date" class="form-control" id="date" name="date" min="<?php echo e(date('Y-m-d')); ?>" max="<?php echo e(date('Y-m-d', strtotime('+90 days'))); ?>" value="<?php echo e($form['date']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="time" class="form-label">Time <span class="required-mark">*</span></label>
                        <select class="form-select" id="time" name="time" required>
                            <option value="">Choose...</option>
                            <?php foreach ($slots as $t) : ?>
                                <option value="<?php echo e($t); ?>" <?php echo $form['time'] === $t ? 'selected' : ''; ?>><?php echo e(format_time($t . ':00')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="reason" class="form-label">Reason</label>
                    <input type="text" class="form-control" id="reason" name="reason" maxlength="255" value="<?php echo e($form['reason']); ?>">
                </div>
                <div class="alert alert-info small">The system refuses a time that is already full or where the resident already has an appointment.</div>
                <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Book appointment</button>
                <a href="<?php echo e(url('modules/appointments/index.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
            </form>
        </div></div>
    </div></div>
    <?php
}
require_once __DIR__ . '/../../includes/footer.php';
