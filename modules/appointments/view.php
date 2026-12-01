<?php
// ============================================================
// File: modules/appointments/view.php
// One appointment. Staff with appointment.manage can approve, reject, reschedule,
// complete or cancel it. Needs permission: appointment.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Appointment.php';
require_permission('appointment.view');

$appt_model = new Appointment($pdo);

$id          = (int) get_value('id');
$appointment = $appt_model->find($id);
if (!$appointment) {
    render_error_page(404, 'Appointment Not Found', 'That appointment does not exist.');
}
$self = 'modules/appointments/view.php?id=' . $id;

// ----- Staff decisions (POST only) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('appointment.manage');

    $action  = post_value('action');
    $date    = post_value('date');
    $time    = post_value('time');
    $remarks = post_value('remarks');
    $resno   = $appointment['resident_no'];

    try {
        if (mb_strlen($remarks) > 255) {
            throw new RuntimeException('The remarks must be 255 characters or less.');
        }

        if ($action === 'approve' || $action === 'reschedule') {
            $problems = $appt_model->check_schedule($date, $time, 'staff');
            if ($problems) {
                throw new RuntimeException(implode(' ', $problems));
            }
            if ($action === 'approve') {
                $appt_model->approve($id, $date, $time, $remarks, current_user_id());
                $audit->record(current_user_id(), 'appointment_approved', 'appointments', 'appointment', $id, 'Appointment approved for resident ' . $resno);
                set_flash('success', 'Appointment approved for ' . format_date($date) . ' at ' . format_time($time . ':00') . '.');
            } else {
                $appt_model->reschedule($id, $date, $time, $remarks, current_user_id());
                $audit->record(current_user_id(), 'appointment_rescheduled', 'appointments', 'appointment', $id, 'Appointment rescheduled for resident ' . $resno);
                set_flash('success', 'Appointment rescheduled to ' . format_date($date) . ' at ' . format_time($time . ':00') . '.');
            }
        } elseif ($action === 'reject') {
            if (mb_strlen($remarks) < 3) {
                throw new RuntimeException('Please give a reason so the resident knows why.');
            }
            $appt_model->reject($id, $remarks, current_user_id());
            $audit->record(current_user_id(), 'appointment_rejected', 'appointments', 'appointment', $id, 'Appointment rejected for resident ' . $resno);
            set_flash('success', 'Appointment rejected.');
        } elseif ($action === 'complete') {
            $appt_model->complete($id, $remarks, current_user_id());
            $audit->record(current_user_id(), 'appointment_completed', 'appointments', 'appointment', $id, 'Appointment completed for resident ' . $resno);
            set_flash('success', 'Appointment marked as completed.');
        } elseif ($action === 'cancel') {
            if (mb_strlen($remarks) < 3) {
                throw new RuntimeException('Please give a reason so the resident knows why.');
            }
            $appt_model->cancel($id, $remarks, current_user_id());
            $audit->record(current_user_id(), 'appointment_cancelled', 'appointments', 'appointment', $id, 'Appointment cancelled by staff for resident ' . $resno);
            set_flash('success', 'Appointment cancelled.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $e) {
        set_flash('danger', $e->getMessage());       // a rule was broken: safe to show
    } catch (PDOException $e) {
        error_log('Appointment action failed: ' . $e->getMessage());
        set_flash('danger', 'The change could not be saved. Please try again.');
    }
    redirect($self);
}

$can_manage = has_permission('appointment.manage');
$status     = $appointment['status'];
$slots      = $appt_model->slot_times();
$cur_time   = substr($appointment['scheduled_time'], 0, 5);
if (!in_array($cur_time, $slots, true)) {
    $slots[] = $cur_time;
    sort($slots);
}
$today = date('Y-m-d');

$page_title = 'Appointment';
require_once __DIR__ . '/../../includes/header.php';

// small helper to draw the time drop-down
function appointment_time_select(array $slots, string $selected): void
{
    echo '<select class="form-select" name="time" required>';
    foreach ($slots as $t) {
        echo '<option value="' . e($t) . '"' . ($t === $selected ? ' selected' : '') . '>' . e(format_time($t . ':00')) . '</option>';
    }
    echo '</select>';
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e(format_date($appointment['scheduled_date'], 'l, M d, Y')); ?> at <?php echo e(format_time($appointment['scheduled_time'])); ?>
            <?php echo Appointment::status_badge($status); ?></h2>
        <a href="<?php echo e(url('modules/residents/view.php?id=' . (int) $appointment['resident_id'])); ?>"><?php echo e(Resident::full_name($appointment)); ?></a>
        <span class="text-muted">(<?php echo e($appointment['resident_no']); ?>)</span>
    </div>
    <a href="<?php echo e(url('modules/appointments/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to list</a>
</div>

<div class="card mb-3">
    <div class="card-header">Details</div>
    <ul class="list-group list-group-flush">
        <li class="list-group-item"><strong>Service:</strong> <?php echo e(Appointment::SERVICES[$appointment['service_type']]); ?></li>
        <li class="list-group-item"><strong>Reason:</strong> <?php echo e($appointment['reason'] ?? '—'); ?></li>
        <li class="list-group-item"><strong>Contact number:</strong> <?php echo e($appointment['contact_number'] ?? '—'); ?></li>
        <li class="list-group-item"><strong>Originally requested for:</strong> <?php echo e(format_date($appointment['requested_date']) . ' at ' . format_time($appointment['requested_time'])); ?></li>
        <li class="list-group-item"><strong>Requested by:</strong> <?php echo e($appointment['requested_by_name']); ?> on <?php echo e(format_datetime($appointment['created_at'])); ?></li>
        <li class="list-group-item"><strong>Handled by:</strong>
            <?php echo $appointment['handled_by_name'] ? e($appointment['handled_by_name']) . ' on ' . e(format_datetime($appointment['handled_at'])) : 'Not handled yet'; ?></li>
        <li class="list-group-item"><strong>Staff remarks:</strong> <?php echo e($appointment['staff_remarks'] ?? '—'); ?></li>
    </ul>
</div>

<?php if ($can_manage && $status === 'pending') : ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-success">
                <div class="card-header text-success">Approve this request</div>
                <div class="card-body">
                    <p class="small text-muted">Change the date or time if the requested slot does not suit the health center. The resident will see the final schedule.</p>
                    <form method="post" action="<?php echo e(url($self)); ?>" class="row g-2">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="approve">
                        <div class="col-md-6">
                            <label class="form-label">Date</label>
                            <input type="date" class="form-control" name="date" min="<?php echo e($today); ?>" value="<?php echo e($appointment['scheduled_date']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Time</label>
                            <?php appointment_time_select($slots, $cur_time); ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks for the resident (optional)</label>
                            <input type="text" class="form-control" name="remarks" maxlength="255">
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Approve</button></div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-danger">
                <div class="card-header text-danger">Reject this request</div>
                <div class="card-body">
                    <form method="post" action="<?php echo e(url($self)); ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="reject">
                        <label class="form-label">Reason (shown to the resident) <span class="required-mark">*</span></label>
                        <input type="text" class="form-control mb-2" name="remarks" maxlength="255" minlength="3" required>
                        <button type="submit" class="btn btn-outline-danger" data-confirm="Reject this appointment request?"><i class="bi bi-x-lg me-1"></i>Reject</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php elseif ($can_manage && $status === 'approved') : ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Reschedule</div>
                <div class="card-body">
                    <form method="post" action="<?php echo e(url($self)); ?>" class="row g-2">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="reschedule">
                        <div class="col-md-6">
                            <label class="form-label">New date</label>
                            <input type="date" class="form-control" name="date" min="<?php echo e($today); ?>" value="<?php echo e($appointment['scheduled_date']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">New time</label>
                            <?php appointment_time_select($slots, $cur_time); ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks for the resident (optional)</label>
                            <input type="text" class="form-control" name="remarks" maxlength="255">
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-primary" data-confirm="Move this appointment to the new date and time?"><i class="bi bi-calendar2-week me-1"></i>Reschedule</button></div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header">Mark as completed</div>
                <div class="card-body">
                    <?php if ($appointment['scheduled_date'] > $today) : ?>
                        <div class="text-muted small">Available on the appointment date.</div>
                    <?php else : ?>
                        <form method="post" action="<?php echo e(url($self)); ?>" class="row g-2">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="complete">
                            <div class="col-12"><input type="text" class="form-control" name="remarks" maxlength="255" placeholder="Remarks (optional)"></div>
                            <div class="col-12"><button type="submit" class="btn btn-success" data-confirm="Mark this appointment as completed?"><i class="bi bi-check2-circle me-1"></i>Completed</button></div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card border-danger">
                <div class="card-header text-danger">Cancel the appointment</div>
                <div class="card-body">
                    <form method="post" action="<?php echo e(url($self)); ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="cancel">
                        <input type="text" class="form-control mb-2" name="remarks" maxlength="255" minlength="3" required placeholder="Reason (shown to the resident)">
                        <button type="submit" class="btn btn-outline-danger" data-confirm="Cancel this appointment?"><i class="bi bi-x-octagon me-1"></i>Cancel appointment</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
