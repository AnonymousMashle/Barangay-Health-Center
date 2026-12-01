<?php
// ============================================================
// File: resident/vaccinations.php
// A resident sees ONLY their own vaccinations.
// There is no id in the address: the resident is taken from the server-side
// session, so changing the address cannot show someone else's records.
// Needs permission: own.vaccination.view
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/Vaccination.php';
require_permission('own.vaccination.view');

$resident_id = $_SESSION['resident_id'] ?? null;
$progress = [];
$records  = [];
if ($resident_id !== null) {
    $vacc_model = new Vaccination($pdo);
    $progress   = $vacc_model->progress_for_resident((int) $resident_id);
    // hide voided records from the resident
    $records = array_filter($vacc_model->records_for_resident((int) $resident_id), fn($r) => $r['status'] === 'valid');
}

$page_title = 'My Vaccinations';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($resident_id === null) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <div class="card mb-3">
        <div class="card-header">My vaccination progress</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Vaccine</th><th>Doses</th><th>Next dose due</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($progress as $p) : ?>
                        <tr>
                            <td><?php echo e($p['name']); ?></td>
                            <td><?php echo e($p['last_dose'] . ' of ' . $p['total_doses']); ?></td>
                            <td><?php echo $p['complete'] ? '—' : e(format_date($p['next_due_date'])); ?></td>
                            <td>
                                <?php if ($p['complete']) : ?><span class="badge bg-success">Complete</span>
                                <?php elseif ($p['overdue']) : ?><span class="badge bg-danger">Overdue - please visit the health center</span>
                                <?php else : ?><span class="badge bg-primary">In progress</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$progress) : ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No vaccinations recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">My vaccination history</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date given</th><th>Vaccine</th><th>Dose</th></tr></thead>
                <tbody>
                    <?php foreach ($records as $r) : ?>
                        <tr>
                            <td><?php echo e(format_date($r['date_given'])); ?></td>
                            <td><?php echo e($r['vaccine_name']); ?></td>
                            <td><?php echo e($r['dose_number'] . ' of ' . $r['total_doses']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$records) : ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">Nothing recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
