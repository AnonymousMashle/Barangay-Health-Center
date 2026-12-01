<?php
// ============================================================
// File: resident/appointments.php
// A resident's own appointments, with their status, and a Cancel button.
// The resident id comes from the server-side session, never from the address,
// and the cancel query also checks that the appointment belongs to this resident.
// Needs permission: appointment.view_own
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/Appointment.php';
require_permission('appointment.view_own');

$resident_id = $_SESSION['resident_id'] ?? null;
$appt_model  = new Appointment($pdo);

if ($resident_id !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (post_value('action') === 'cancel') {
        $appointment_id = (int) post_value('appointment_id');
        if ($appt_model->cancel_by_resident($appointment_id, (int) $resident_id)) {
            $audit->record(current_user_id(), 'appointment_cancelled', 'appointments', 'appointment', $appointment_id, 'Appointment cancelled by the resident');
            set_flash('success', 'Your appointment was cancelled.');
        } else {
            set_flash('danger', 'That appointment cannot be cancelled.');
        }
    }
    redirect('resident/appointments.php');
}

$per_page = 10;
$page     = get_page_number();
$total    = $resident_id !== null ? $appt_model->count_for_resident((int) $resident_id) : 0;
$rows     = $resident_id !== null ? $appt_model->list_for_resident((int) $resident_id, $per_page, ($page - 1) * $per_page) : [];
$today    = date('Y-m-d');

$page_title = 'My Appointments';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($resident_id === null) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <?php if (has_permission('appointment.request')) : ?>
        <div class="mb-3">
            <a href="<?php echo e(url('resident/appointment_request.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Request an appointment</a>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Date</th><th>Time</th><th>Service</th><th>Reason</th><th>Status</th><th>Message from the health center</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td class="text-nowrap"><?php echo e(format_date($row['scheduled_date'])); ?></td>
                            <td class="text-nowrap"><?php echo e(format_time($row['scheduled_time'])); ?></td>
                            <td><?php echo e(Appointment::SERVICES[$row['service_type']]); ?></td>
                            <td><?php echo e($row['reason'] ?? '—'); ?></td>
                            <td><?php echo Appointment::status_badge($row['status']); ?></td>
                            <td><?php echo e($row['staff_remarks'] ?? ''); ?></td>
                            <td class="text-end">
                                <?php if (in_array($row['status'], ['pending', 'approved'], true) && $row['scheduled_date'] >= $today) : ?>
                                    <form method="post" action="<?php echo e(url('resident/appointments.php')); ?>" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="appointment_id" value="<?php echo e($row['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Cancel your appointment on <?php echo e(format_date($row['scheduled_date'])); ?> at <?php echo e(format_time($row['scheduled_time'])); ?>?">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows) : ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">You have no appointments yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
            <span class="small text-muted"><?php echo e($total); ?> appointment(s)</span>
            <?php render_pagination($total, $per_page, $page); ?>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
