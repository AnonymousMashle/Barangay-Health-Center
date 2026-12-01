<?php
// ============================================================
// File: modules/appointments/index.php
// Appointment list for staff: search, filter by status, service and date.
// Needs permission: appointment.view
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Appointment.php';
require_permission('appointment.view');

$appt_model = new Appointment($pdo);

$q         = get_value('q');
$status    = get_value('status');
if ($status === '') {
    $status = 'pending';                        // open requests first
}
$service   = get_value('service');
$date_from = get_value('date_from');
$date_to   = get_value('date_to');
$per_page  = 10;
$page      = get_page_number();

$total = $appt_model->count_appointments($q, $status, $service, $date_from, $date_to);
$rows  = $appt_model->search_appointments($q, $status, $service, $date_from, $date_to, $per_page, ($page - 1) * $per_page);

$pending_count  = $appt_model->count_with_status('pending');
$today_approved = $appt_model->count_approved_today();
$today          = date('Y-m-d');

$page_title = 'Appointments';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="row g-3 mb-3">
    <?php
    echo stat_card('Pending requests', $pending_count, $pending_count > 0 ? 'orange' : 'green', 'bi-hourglass-split');
    echo stat_card('Approved for today', $today_approved, '', 'bi-calendar-check');
    ?>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/appointments/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="q" class="form-label">Search resident</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100" placeholder="Name or resident number" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
                    <?php foreach (Appointment::STATUSES as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="service" class="form-label">Service</label>
                <select class="form-select" id="service" name="service">
                    <option value="">All</option>
                    <?php foreach (Appointment::SERVICES as $value => $label) : ?>
                        <option value="<?php echo e($value); ?>" <?php echo $service === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="date_from" class="form-label">From</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo e(is_valid_date($date_from) ? $date_from : ''); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="date_to" class="form-label">To</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo e(is_valid_date($date_to) ? $date_to : ''); ?>">
            </div>
            <div class="col-12 col-md-1 d-flex gap-2">
                <button type="submit" class="btn btn-primary" title="Search"><i class="bi bi-search"></i></button>
                <a href="<?php echo e(url('modules/appointments/index.php')); ?>" class="btn btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?php echo e(url('modules/appointments/index.php?status=approved&date_from=' . $today . '&date_to=' . $today)); ?>" class="btn btn-outline-primary">
        <i class="bi bi-calendar-day me-1"></i>Today's schedule
    </a>
    <?php if (has_permission('appointment.manage')) : ?>
        <a href="<?php echo e(url('modules/appointments/create.php')); ?>" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Book for a resident</a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Time</th><th>Resident</th><th>Service</th><th>Reason</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e(format_date($row['scheduled_date'])); ?>
                            <?php echo ($row['status'] === 'pending' && $row['scheduled_date'] < $today) ? '<span class="badge bg-danger">Date passed</span>' : ''; ?></td>
                        <td class="text-nowrap"><?php echo e(format_time($row['scheduled_time'])); ?></td>
                        <td><?php echo e(Resident::full_name($row)); ?><div class="small text-muted"><?php echo e($row['resident_no']); ?></div></td>
                        <td><?php echo e(Appointment::SERVICES[$row['service_type']]); ?></td>
                        <td><?php echo e($row['reason'] ?? '—'); ?></td>
                        <td><?php echo Appointment::status_badge($row['status']); ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/appointments/view.php?id=' . (int) $row['id'])); ?>">
                                <?php echo (has_permission('appointment.manage') && in_array($row['status'], ['pending', 'approved'], true)) ? 'Review' : 'View'; ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?><tr><td colspan="7" class="text-center text-muted py-4">No appointments found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> appointment(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'status' => $status, 'service' => $service, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
