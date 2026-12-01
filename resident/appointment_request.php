<?php
// ============================================================
// File: resident/appointment_request.php
// A resident asks for an appointment in 2 steps: 1) choose a date  2) choose a free time.
// The request is "pending" until health center staff approve or reject it.
// Needs permission: appointment.request
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/Appointment.php';
require_permission('appointment.request');

$resident_id = $_SESSION['resident_id'] ?? null;
$appt_model  = new Appointment($pdo);

$date        = get_value('date');
$date_errors = [];
$errors      = [];
$slots       = [];
$form        = ['service_type' => 'consultation', 'time' => '', 'reason' => ''];

if ($resident_id !== null && $date !== '') {
    // Check the date itself (the first time slot is only used so the same checker can be reused)
    $slot_list   = $appt_model->slot_times();
    $date_errors = $appt_model->check_schedule($date, $slot_list[0], 'resident');

    if (!$date_errors) {
        $counts   = $appt_model->slot_counts($date);
        $capacity = $appt_model->capacity();
        foreach ($slot_list as $t) {
            $slots[] = [
                'time'  => $t,
                'full'  => ($counts[$t] ?? 0) >= $capacity,
                'mine'  => $appt_model->resident_has_conflict((int) $resident_id, $date, $t),
            ];
        }
    }
}

if ($resident_id !== null && $slots && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = [
        'service_type' => post_value('service_type'),
        'time'         => post_value('time'),
        'reason'       => post_value('reason'),
    ];

    if (!array_key_exists($form['service_type'], Appointment::SERVICES)) {
        $errors[] = 'Please choose a service.';
    }
    if (mb_strlen($form['reason']) > 255) {
        $errors[] = 'The reason must be 255 characters or less.';
    }
    if ($form['service_type'] === 'other' && mb_strlen($form['reason']) < 3) {
        $errors[] = 'Please tell us the reason for your visit.';
    }
    $errors = array_merge($errors, $appt_model->check_schedule($date, $form['time'], 'resident'));

    if (!$errors) {
        try {
            $new_id = $appt_model->create_request((int) $resident_id, $form['service_type'], $form['reason'], $date, $form['time'], current_user_id());
            $audit->record(current_user_id(), 'appointment_requested', 'appointments', 'appointment', $new_id, 'Appointment requested by the resident');
            set_flash('success', 'Your request was sent. The health center will approve or reject it. Check "My Appointments" for the answer.');
            redirect('resident/appointments.php');
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Request appointment failed: ' . $e->getMessage());
            $errors[] = 'Your request could not be saved. Please try again.';
        }
    }
}

$page_title = 'Request an Appointment';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($resident_id === null) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <div class="row"><div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header">Step 1: Choose a date</div>
            <div class="card-body">
                <form method="get" action="<?php echo e(url('resident/appointment_request.php')); ?>" class="row g-2">
                    <div class="col-12 col-md-7">
                        <input type="date" class="form-control" name="date" required
                               min="<?php echo e(date('Y-m-d', strtotime('+1 day'))); ?>" max="<?php echo e(date('Y-m-d', strtotime('+60 days'))); ?>"
                               value="<?php echo e(is_valid_date($date) ? $date : ''); ?>">
                    </div>
                    <div class="col-12 col-md-5"><button type="submit" class="btn btn-primary">Show available times</button></div>
                </form>
                <div class="form-text">The health center is open Monday to Friday, 8:00 AM to 12:00 PM and 1:00 PM to 4:00 PM.</div>
                <?php foreach ($date_errors as $error) : ?>
                    <div class="alert alert-danger mt-3 mb-0"><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($slots) : ?>
            <?php if ($errors) : ?>
                <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">Step 2: Choose a time on <?php echo e(format_date($date, 'l, M d, Y')); ?></div>
                <div class="card-body">
                    <form method="post" action="<?php echo e(url('resident/appointment_request.php?date=' . urlencode($date))); ?>" autocomplete="off">
                        <?php echo csrf_field(); ?>
                        <div class="mb-3">
                            <label for="service_type" class="form-label">Service <span class="required-mark">*</span></label>
                            <select class="form-select" id="service_type" name="service_type" required>
                                <?php foreach (Appointment::SERVICES as $value => $label) : ?>
                                    <option value="<?php echo e($value); ?>" <?php echo $form['service_type'] === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="time" class="form-label">Time <span class="required-mark">*</span></label>
                            <select class="form-select" id="time" name="time" required>
                                <option value="">Choose a time...</option>
                                <?php foreach ($slots as $s) : ?>
                                    <option value="<?php echo e($s['time']); ?>" <?php echo ($s['full'] || $s['mine']) ? 'disabled' : ''; ?>
                                            <?php echo $form['time'] === $s['time'] ? 'selected' : ''; ?>>
                                        <?php echo e(format_time($s['time'] . ':00') . ($s['full'] ? ' (full)' : ($s['mine'] ? ' (you already have an appointment)' : ''))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="reason" class="form-label">Reason for the visit</label>
                            <input type="text" class="form-control" id="reason" name="reason" maxlength="255" value="<?php echo e($form['reason']); ?>">
                        </div>
                        <button type="submit" class="btn btn-success"><i class="bi bi-send me-1"></i>Send request</button>
                        <a href="<?php echo e(url('resident/appointments.php')); ?>" class="btn btn-outline-secondary">Cancel</a>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div></div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
