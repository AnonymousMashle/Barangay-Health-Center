<?php
// ============================================================
// File: bhw/dashboard.php   (starter dashboard, real database numbers)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_role('bhw');
require_once __DIR__ . '/../classes/Medicine.php';
$low_stock = (new Medicine($pdo))->low_stock_count();

$residents    = (int) $pdo->query('SELECT COUNT(*) FROM residents WHERE is_active = 1')->fetchColumn();
$households   = (int) $pdo->query('SELECT COUNT(*) FROM households WHERE is_active = 1')->fetchColumn();
$pending_accs = $user_model->count_pending_accounts();
$pending_appt = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'pending'")->fetchColumn();

$page_title = 'BHW Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-3">
    <?php
    echo stat_card('Registered residents', $residents, '', 'bi-people');
    echo stat_card('Households', $households, 'green', 'bi-house');
    echo stat_card('Accounts to verify', $pending_accs, 'orange', 'bi-person-check');
    echo stat_card('Pending appointment requests', $pending_appt, 'orange', 'bi-calendar-check');
    echo stat_card('Medicines at low stock', $low_stock, $low_stock > 0 ? 'red' : 'green', 'bi-capsule');
    ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
