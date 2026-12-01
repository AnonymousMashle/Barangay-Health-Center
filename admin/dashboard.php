<?php
// ============================================================
// File: admin/dashboard.php
// Starter dashboard (numbers come from the database).
// Charts and full analytics are built in the Reports phase.
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../classes/Medicine.php';
$low_stock = (new Medicine($pdo))->low_stock_count();

// These queries have no user input, so plain query() is safe here
$total_users     = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$active_users    = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
$pending_users   = $user_model->count_pending_accounts();
$total_residents = (int) $pdo->query('SELECT COUNT(*) FROM residents WHERE is_active = 1')->fetchColumn();
$recent_activity = $audit->recent(8);

$page_title = 'Administrator Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <?php
    echo stat_card('Total users', $total_users, '', 'bi-person-gear');
    echo stat_card('Active users', $active_users, 'green', 'bi-person-check');
    echo stat_card('Accounts waiting for verification', $pending_users, 'orange', 'bi-hourglass-split');
    echo stat_card('Registered residents', $total_residents, '', 'bi-people');
    echo stat_card('Medicines at low stock', $low_stock, $low_stock > 0 ? 'red' : 'green', 'bi-capsule');
    ?>
</div>

<div class="card">
    <div class="card-header">Recent system activity</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
            <tbody>
                <?php foreach ($recent_activity as $log) : ?>
                    <tr>
                        <td><?php echo e(format_datetime($log['created_at'])); ?></td>
                        <td><?php echo e($log['username'] ?? ($log['username_attempted'] ?? 'unknown')); ?></td>
                        <td><code><?php echo e($log['action']); ?></code></td>
                        <td><?php echo e($log['description'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recent_activity) : ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">No activity recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
