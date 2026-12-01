<?php
// ============================================================
// File: resident/consultations.php
// A resident sees ONLY their own consultations that staff marked as visible.
// The resident comes from the server-side session, never from the address.
// Needs permission: own.consultation.view
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/Consultation.php';
require_permission('own.consultation.view');

$resident_id   = $_SESSION['resident_id'] ?? null;
$consultations = [];
if ($resident_id !== null) {
    $consultations = (new Consultation($pdo))->visible_for_resident((int) $resident_id);
}

$page_title = 'My Consultations';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($resident_id === null) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <p class="text-muted small">Only consultations that the health center chose to share with you are shown here.</p>

    <?php foreach ($consultations as $c) : ?>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <span><?php echo e(format_date($c['consultation_date'])); ?></span>
                <span><?php echo e($c['chief_complaint']); ?></span>
            </div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Symptoms:</strong> <?php echo nl2br(e($c['symptoms'] ?? '—')); ?></li>
                <li class="list-group-item"><strong>Assessment:</strong> <?php echo nl2br(e($c['assessment'] ?? '—')); ?></li>
                <li class="list-group-item"><strong>Treatment / advice:</strong> <?php echo nl2br(e($c['treatment'] ?? '—')); ?></li>
                <li class="list-group-item"><strong>Follow-up:</strong> <?php echo e(format_date($c['follow_up_date'])); ?></li>
            </ul>
        </div>
    <?php endforeach; ?>

    <?php if (!$consultations) : ?>
        <div class="card"><div class="card-body text-center text-muted py-4">No consultations to show yet.</div></div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
