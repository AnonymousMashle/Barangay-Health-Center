<?php
// ============================================================
// File: nurse/dashboard.php   (starter dashboard, real database numbers)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_role('nurse');
require_once __DIR__ . '/../classes/Medicine.php';
$low_stock = (new Medicine($pdo))->low_stock_count();

$residents     = (int) $pdo->query('SELECT COUNT(*) FROM residents WHERE is_active = 1')->fetchColumn();
$consults_month = (int) $pdo->query("SELECT COUNT(*) FROM consultations
                                     WHERE status = 'active' AND consultation_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
$prenatal_soon = (int) $pdo->query("SELECT COUNT(*) FROM prenatal_visits
                                    WHERE status = 'scheduled' AND scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();
$pending_appt  = (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'pending'")->fetchColumn();

$page_title = 'Nurse Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-3">
    <?php
    echo stat_card('Registered residents', $residents, '', 'bi-people');
    echo stat_card('Consultations this month', $consults_month, 'green', 'bi-clipboard2-pulse');
    echo stat_card('Prenatal visits in the next 30 days', $prenatal_soon, '', 'bi-heart-pulse');
    echo stat_card('Pending appointment requests', $pending_appt, 'orange', 'bi-calendar-check');
    echo stat_card('Medicines at low stock', $low_stock, $low_stock > 0 ? 'red' : 'green', 'bi-capsule');
    ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
