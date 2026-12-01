<?php
// ============================================================
// File: modules/residents/view.php
// Resident profile: personal information, emergency contact, health profile,
// household members and registration history.
// Needs permission: resident.view
// (Deactivate / reactivate needs: resident.deactivate)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Household.php';
require_once __DIR__ . '/../../classes/Consultation.php';
require_once __DIR__ . '/../../classes/Vaccination.php';
require_permission('resident.view');

$resident_model  = new Resident($pdo);
$household_model = new Household($pdo);

$id       = (int) get_value('id');
$resident = $resident_model->find($id);
if (!$resident) {
    render_error_page(404, 'Resident Not Found', 'That resident record does not exist.');
}

// ----- Deactivate / reactivate (POST only) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('resident.deactivate');
    $action = post_value('action');

    if ($action === 'deactivate') {
        if ($resident_model->has_active_account($id)) {
            set_flash('danger', 'This resident has an active online account. Deactivate the user account first.');
        } else {
            $resident_model->set_active($id, false, current_user_id());
            $audit->record(current_user_id(), 'resident_deactivated', 'residents', 'resident', $id, 'Resident record deactivated');
            set_flash('success', 'Resident record deactivated. The health history is kept.');
        }
    } elseif ($action === 'reactivate') {
        $resident_model->set_active($id, true, current_user_id());
        $audit->record(current_user_id(), 'resident_reactivated', 'residents', 'resident', $id, 'Resident record reactivated');
        set_flash('success', 'Resident record reactivated.');
    }
    redirect('modules/residents/view.php?id=' . $id);
}

$profile = $resident_model->find_health_profile($id);
$history = $resident_model->history($id);
$members = [];
if ($resident['household_id'] !== null) {
    // other people in the same household
    foreach ($household_model->members((int) $resident['household_id']) as $member) {
        if ((int) $member['id'] !== $id) {
            $members[] = $member;
        }
    }
}

// Summaries from other modules (shown only to users who may see those records)
$consultations    = has_permission('consultation.view') ? (new Consultation($pdo))->history_for_resident($id, 5) : [];
$vaccine_progress = has_permission('vaccination.view') ? (new Vaccination($pdo))->progress_for_resident($id) : [];

$full_name  = Resident::full_name($resident);
$page_title = 'Resident Profile';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e($full_name); ?></h2>
        <span class="text-muted"><?php echo e($resident['resident_no']); ?></span>
        <?php echo $resident['is_active'] ? '<span class="badge bg-success ms-1">Active</span>' : '<span class="badge bg-secondary ms-1">Inactive</span>'; ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/residents/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to list</a>
        <?php if (has_permission('resident.update') && $resident['is_active']) : ?>
            <a href="<?php echo e(url('modules/residents/edit.php?id=' . $id)); ?>" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i>Edit</a>
        <?php endif; ?>
        <?php if (has_permission('resident.deactivate')) : ?>
            <form method="post" action="<?php echo e(url('modules/residents/view.php?id=' . $id)); ?>" class="d-inline">
                <?php echo csrf_field(); ?>
                <?php if ($resident['is_active']) : ?>
                    <input type="hidden" name="action" value="deactivate">
                    <button type="submit" class="btn btn-outline-danger"
                            data-confirm="Deactivate <?php echo e($full_name); ?>? The record and health history are kept, but the resident will be hidden from normal lists.">
                        <i class="bi bi-person-dash me-1"></i>Deactivate
                    </button>
                <?php else : ?>
                    <input type="hidden" name="action" value="reactivate">
                    <button type="submit" class="btn btn-outline-success" data-confirm="Reactivate <?php echo e($full_name); ?>?">
                        <i class="bi bi-person-check me-1"></i>Reactivate
                    </button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Personal information</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Date of birth:</strong> <?php echo e(format_date($resident['birth_date'])); ?> (<?php echo e(calculate_age($resident['birth_date'])); ?>)</li>
                <li class="list-group-item"><strong>Sex:</strong> <?php echo e($resident['sex']); ?></li>
                <li class="list-group-item"><strong>Contact number:</strong> <?php echo e($resident['contact_number'] ?? '—'); ?></li>
                <li class="list-group-item"><strong>Address:</strong> <?php echo e($resident['address']); ?></li>
                <li class="list-group-item"><strong>Household:</strong>
                    <?php if ($resident['household_id'] !== null) : ?>
                        <a href="<?php echo e(url('modules/households/view.php?id=' . (int) $resident['household_id'])); ?>"><?php echo e($resident['household_no']); ?></a>
                        <?php echo $resident['purok'] ? '(' . e($resident['purok']) . ')' : ''; ?>
                        &middot; <?php echo e($resident['relationship_to_head'] ?? 'relationship not set'); ?>
                    <?php else : ?>
                        Not assigned
                    <?php endif; ?>
                </li>
                <li class="list-group-item"><strong>Registered:</strong> <?php echo e(format_date($resident['registration_date'])); ?>
                    by <?php echo e($resident['created_by_name'] ?? 'unknown'); ?></li>
                <?php if ($resident['updated_by_name']) : ?>
                    <li class="list-group-item"><strong>Last updated:</strong> <?php echo e(format_datetime($resident['updated_at'])); ?> by <?php echo e($resident['updated_by_name']); ?></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card mb-3">
            <div class="card-header">Emergency contact</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Name:</strong> <?php echo e($resident['emergency_contact_name']); ?></li>
                <li class="list-group-item"><strong>Number:</strong> <?php echo e($resident['emergency_contact_number']); ?></li>
                <li class="list-group-item"><strong>Relationship:</strong> <?php echo e($resident['emergency_contact_relationship'] ?? '—'); ?></li>
            </ul>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Basic health profile</span>
                <?php if (has_permission('resident.update') && $resident['is_active']) : ?>
                    <a href="<?php echo e(url('modules/residents/health_profile.php?id=' . $id)); ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-pencil-square me-1"></i>Edit
                    </a>
                <?php endif; ?>
            </div>
            <?php if ($profile) : ?>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item"><strong>Blood type:</strong> <?php echo e($profile['blood_type']); ?></li>
                    <li class="list-group-item"><strong>Height:</strong> <?php echo e($profile['height_cm'] !== null ? $profile['height_cm'] . ' cm' : '—'); ?>
                        &nbsp; <strong>Weight:</strong> <?php echo e($profile['weight_kg'] !== null ? $profile['weight_kg'] . ' kg' : '—'); ?></li>
                    <li class="list-group-item"><strong>Allergies:</strong> <?php echo e($profile['allergies'] ?? '—'); ?></li>
                    <li class="list-group-item"><strong>Chronic conditions:</strong> <?php echo e($profile['chronic_conditions'] ?? '—'); ?></li>
                    <li class="list-group-item"><strong>Notes:</strong> <?php echo nl2br(e($profile['notes'] ?? '—')); ?></li>
                    <li class="list-group-item small text-muted">Updated <?php echo e(format_datetime($profile['updated_at'])); ?>
                        <?php echo $profile['updated_by_name'] ? 'by ' . e($profile['updated_by_name']) : ''; ?></li>
                </ul>
            <?php else : ?>
                <div class="card-body text-muted">No health profile recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($members) : ?>
        <div class="col-12">
            <div class="card">
                <div class="card-header">Other household members</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Resident no.</th><th>Name</th><th>Relationship</th><th>Age</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($members as $m) : ?>
                                <tr>
                                    <td><?php echo e($m['resident_no']); ?></td>
                                    <td><?php echo e(Resident::full_name($m)); ?></td>
                                    <td><?php echo e($m['relationship_to_head'] ?? '—'); ?></td>
                                    <td><?php echo e(calculate_age($m['birth_date'])); ?></td>
                                    <td><?php echo $m['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/residents/view.php?id=' . (int) $m['id'])); ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (has_permission('consultation.view')) : ?>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Recent consultations</span>
                    <?php if (has_permission('consultation.create') && $resident['is_active']) : ?>
                        <a class="btn btn-sm btn-success" href="<?php echo e(url('modules/consultations/create.php?resident_id=' . $id)); ?>"><i class="bi bi-plus-lg me-1"></i>Record</a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            <?php foreach ($consultations as $c) : ?>
                                <tr class="<?php echo $c['status'] === 'voided' ? 'text-muted' : ''; ?>">
                                    <td class="text-nowrap"><?php echo e(format_date($c['consultation_date'])); ?></td>
                                    <td><?php echo e($c['chief_complaint']); ?> <?php echo $c['status'] === 'voided' ? '<span class="badge bg-danger">Voided</span>' : ''; ?></td>
                                    <td class="text-end"><a href="<?php echo e(url('modules/consultations/view.php?id=' . (int) $c['id'])); ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$consultations) : ?>
                                <tr><td class="text-center text-muted py-3">No consultations recorded.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($consultations) : ?>
                    <div class="card-footer small">
                        <a href="<?php echo e(url('modules/consultations/index.php?q=' . urlencode($resident['resident_no']) . '&status=all')); ?>">All consultations of this resident</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (has_permission('vaccination.view')) : ?>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Vaccination progress</span>
                    <span>
                        <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/vaccinations/card.php?id=' . $id)); ?>">Card</a>
                        <?php if (has_permission('vaccination.record') && $resident['is_active']) : ?>
                            <a class="btn btn-sm btn-success" href="<?php echo e(url('modules/vaccinations/create.php?resident_id=' . $id)); ?>"><i class="bi bi-plus-lg me-1"></i>Record</a>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            <?php foreach ($vaccine_progress as $v) : ?>
                                <tr>
                                    <td><?php echo e($v['name']); ?></td>
                                    <td><?php echo e($v['last_dose'] . ' of ' . $v['total_doses']); ?></td>
                                    <td>
                                        <?php if ($v['complete']) : ?><span class="badge bg-success">Complete</span>
                                        <?php elseif ($v['overdue']) : ?><span class="badge bg-danger">Overdue</span>
                                        <?php else : ?><span class="badge bg-primary">In progress</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$vaccine_progress) : ?>
                                <tr><td class="text-center text-muted py-3">No vaccinations recorded.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12">
        <div class="card">
            <div class="card-header">Registration history</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Date and time</th><th>Action</th><th>Details</th><th>By</th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $h) : ?>
                            <tr>
                                <td><?php echo e(format_datetime($h['created_at'])); ?></td>
                                <td><code><?php echo e($h['action']); ?></code></td>
                                <td><?php echo e($h['description'] ?? ''); ?></td>
                                <td><?php echo e($h['full_name'] ?? 'unknown'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$history) : ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No history recorded for this resident yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
