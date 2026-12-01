<?php
// ============================================================
// File: modules/audit/index.php
// Audit log viewer: who did what, and when. Administrators only (audit.view).
// The log never contains passwords, tokens or medical details.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('audit.view');

$q         = get_value('q');
$action    = get_value('action');
$date_from = get_value('date_from');
$date_to   = get_value('date_to');
$per_page  = 20;
$page      = get_page_number();

$total   = $audit->count_entries($q, $action, $date_from, $date_to);
$rows    = $audit->search_entries($q, $action, $date_from, $date_to, $per_page, ($page - 1) * $per_page);
$actions = $audit->actions();

$page_title = 'Audit Logs';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/audit/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="q" class="form-label">Search</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100" placeholder="User or details" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="action" class="form-label">Activity</label>
                <select class="form-select" id="action" name="action">
                    <option value="">All</option>
                    <?php foreach ($actions as $a) : ?>
                        <option value="<?php echo e($a); ?>" <?php echo $action === $a ? 'selected' : ''; ?>><?php echo e($a); ?></option>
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
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/audit/index.php')); ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead><tr><th>Date and time</th><th>User</th><th>Activity</th><th>Module</th><th>Record</th><th>Details</th><th>IP address</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e(format_datetime($row['created_at'])); ?></td>
                        <td><?php echo e($row['username'] ?? ($row['username_attempted'] ? $row['username_attempted'] . ' (not logged in)' : 'unknown')); ?></td>
                        <td><code><?php echo e($row['action']); ?></code></td>
                        <td><?php echo e($row['module']); ?></td>
                        <td><?php echo e($row['record_type'] ? $row['record_type'] . ($row['record_id'] ? ' #' . $row['record_id'] : '') : '—'); ?></td>
                        <td><?php echo e($row['description'] ?? ''); ?></td>
                        <td><?php echo e($row['ip_address'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?><tr><td colspan="7" class="text-center text-muted py-4">No log entries found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> entr<?php echo $total === 1 ? 'y' : 'ies'; ?> found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'action' => $action, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
