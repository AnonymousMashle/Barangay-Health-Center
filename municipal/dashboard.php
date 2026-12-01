<?php
// ============================================================
// File: municipal/dashboard.php
// Summary numbers only. The Municipal Health Officer never sees individual records.
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_role('mho');

$residents      = (int) $pdo->query('SELECT COUNT(*) FROM residents WHERE is_active = 1')->fetchColumn();
$consults_month = (int) $pdo->query("SELECT COUNT(*) FROM consultations
                                     WHERE status = 'active' AND consultation_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
$vaccines_year  = (int) $pdo->query("SELECT COUNT(*) FROM vaccination_records
                                     WHERE status = 'valid' AND date_given >= DATE_FORMAT(CURDATE(), '%Y-01-01')")->fetchColumn();

// A medicine is LOW STOCK when its unexpired stock is at or below its reorder level
$low_stock = (int) $pdo->query(
    "SELECT COUNT(*) FROM (
         SELECT m.id
         FROM medicines m
         LEFT JOIN medicine_batches b ON b.medicine_id = m.id AND b.expiry_date >= CURDATE()
         WHERE m.is_active = 1
         GROUP BY m.id, m.reorder_level
         HAVING COALESCE(SUM(b.quantity_on_hand), 0) <= m.reorder_level
     ) AS low"
)->fetchColumn();

$page_title = 'Municipal Health Officer Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-3">
    <?php
    echo stat_card('Registered residents', $residents, '', 'bi-people');
    echo stat_card('Consultations this month', $consults_month, 'green', 'bi-clipboard2-pulse');
    echo stat_card('Vaccine doses recorded this year', $vaccines_year, '', 'bi-shield-plus');
    echo stat_card('Medicines at low stock', $low_stock, 'red', 'bi-capsule');
    ?>
</div>

<div class="mt-4">
    <a href="<?php echo e(url('modules/reports/index.php')); ?>" class="btn btn-primary"><i class="bi bi-bar-chart-line me-1"></i>Open health reports and charts</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
