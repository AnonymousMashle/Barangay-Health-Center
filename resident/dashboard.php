<?php
// ============================================================
// File: resident/dashboard.php
// A resident only ever sees information tied to THEIR OWN resident_id,
// which comes from the server-side session, never from the URL.
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_role('resident');

$resident_id = $_SESSION['resident_id'] ?? null;
$upcoming = 0;
$vaccinations = 0;

if ($resident_id !== null) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments
                           WHERE resident_id = :rid AND status IN ('pending', 'approved') AND scheduled_date >= CURDATE()");
    $stmt->execute([':rid' => $resident_id]);
    $upcoming = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM vaccination_records WHERE resident_id = :rid AND status = 'valid'");
    $stmt->execute([':rid' => $resident_id]);
    $vaccinations = (int) $stmt->fetchColumn();
}

$page_title = 'My Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<p class="lead">Welcome, <?php echo e($_SESSION['full_name']); ?>.</p>

<?php if ($resident_id === null) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <div class="row g-3">
        <?php
        echo stat_card('Upcoming appointments', $upcoming, 'green', 'bi-calendar-check');
        echo stat_card('Vaccination records on file', $vaccinations, '', 'bi-shield-check');
        ?>
    </div>
    <?php if (has_permission('appointment.request')) : ?>
        <div class="mt-4">
            <a href="<?php echo e(url('resident/appointment_request.php')); ?>" class="btn btn-success"><i class="bi bi-calendar-plus me-1"></i>Request an appointment</a>
            <a href="<?php echo e(url('resident/appointments.php')); ?>" class="btn btn-outline-primary">My appointments</a>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
