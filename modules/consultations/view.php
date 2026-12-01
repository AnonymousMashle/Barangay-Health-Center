<?php
// ============================================================
// File: modules/consultations/view.php
// One consultation. Needs permission: consultation.view
// (Void needs: consultation.update)
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/Resident.php';
require_once __DIR__ . '/../../classes/Consultation.php';
require_permission('consultation.view');

$consult_model = new Consultation($pdo);

$id           = (int) get_value('id');
$consultation = $consult_model->find($id);
if (!$consultation) {
    render_error_page(404, 'Consultation Not Found', 'That consultation does not exist.');
}

// ----- Void (POST only) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('consultation.update');

    if (post_value('action') === 'void') {
        $reason = post_value('void_reason');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            set_flash('danger', 'Please give a reason of 5 to 255 characters.');
        } elseif ($consult_model->void($id, $reason, current_user_id())) {
            $audit->record(current_user_id(), 'consultation_voided', 'consultations', 'consultation', $id,
                'Consultation voided for resident ' . $consultation['resident_no']);
            set_flash('success', 'Consultation voided. The record is kept for the history.');
        } else {
            set_flash('danger', 'This consultation was already voided.');
        }
    }
    redirect('modules/consultations/view.php?id=' . $id);
}

$is_active  = $consultation['status'] === 'active';
$page_title = 'Consultation';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h2 class="h4 mb-1"><?php echo e(format_date($consultation['consultation_date'])); ?>
            <?php echo $is_active ? '<span class="badge bg-success fs-6">Active</span>' : '<span class="badge bg-danger fs-6">Voided</span>'; ?></h2>
        <a href="<?php echo e(url('modules/residents/view.php?id=' . (int) $consultation['resident_id'])); ?>">
            <?php echo e(Resident::full_name($consultation)); ?></a>
        <span class="text-muted">(<?php echo e($consultation['resident_no']); ?>)</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?php echo e(url('modules/consultations/index.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to list</a>
        <?php if ($is_active && has_permission('consultation.update')) : ?>
            <a href="<?php echo e(url('modules/consultations/edit.php?id=' . $id)); ?>" class="btn btn-primary">
                <i class="bi bi-pencil-square me-1"></i>Edit / add assessment
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$is_active) : ?>
    <div class="alert alert-danger"><strong>Voided:</strong> <?php echo e($consultation['void_reason']); ?></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Visit and vital signs</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Main complaint:</strong> <?php echo e($consultation['chief_complaint']); ?></li>
                <li class="list-group-item"><strong>Symptoms:</strong> <?php echo nl2br(e($consultation['symptoms'] ?? '—')); ?></li>
                <li class="list-group-item"><strong>Blood pressure:</strong> <?php echo e($consultation['blood_pressure'] ?? '—'); ?></li>
                <li class="list-group-item"><strong>Temperature:</strong> <?php echo e($consultation['temperature_c'] !== null ? $consultation['temperature_c'] . ' °C' : '—'); ?></li>
                <li class="list-group-item"><strong>Pulse:</strong> <?php echo e($consultation['pulse_rate'] !== null ? $consultation['pulse_rate'] . ' per minute' : '—'); ?></li>
                <li class="list-group-item"><strong>Weight:</strong> <?php echo e($consultation['weight_kg'] !== null ? $consultation['weight_kg'] . ' kg' : '—'); ?></li>
            </ul>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Assessment and treatment</div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item"><strong>Assessment:</strong> <?php echo nl2br(e($consultation['assessment'] ?? 'Not recorded yet')); ?></li>
                <li class="list-group-item"><strong>Treatment / recommendations:</strong> <?php echo nl2br(e($consultation['treatment'] ?? 'Not recorded yet')); ?></li>
                <li class="list-group-item"><strong>Follow-up date:</strong> <?php echo e(format_date($consultation['follow_up_date'])); ?></li>
                <li class="list-group-item"><strong>Visible to resident online:</strong> <?php echo $consultation['visible_to_patient'] ? 'Yes' : 'No'; ?></li>
            </ul>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header">Who recorded this</div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item">Created by <strong><?php echo e($consultation['created_by_name']); ?></strong> on <?php echo e(format_datetime($consultation['created_at'])); ?></li>
                <li class="list-group-item">Last updated:
                    <?php echo $consultation['updated_by_name']
                        ? 'by <strong>' . e($consultation['updated_by_name']) . '</strong> on ' . e(format_datetime($consultation['updated_at']))
                        : 'not updated since it was created'; ?></li>
            </ul>
        </div>
    </div>

    <?php if ($is_active && has_permission('consultation.update')) : ?>
        <div class="col-12">
            <div class="card border-danger">
                <div class="card-header text-danger">Void this consultation</div>
                <div class="card-body">
                    <p class="small text-muted">Use this only if the record was entered by mistake. It is kept in the history but marked as voided.</p>
                    <form method="post" action="<?php echo e(url('modules/consultations/view.php?id=' . $id)); ?>" class="row g-2">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="void">
                        <div class="col-12 col-md-8">
                            <input type="text" class="form-control" name="void_reason" maxlength="255" minlength="5" required placeholder="Reason for voiding">
                        </div>
                        <div class="col-12 col-md-4">
                            <button type="submit" class="btn btn-outline-danger" data-confirm="Void this consultation? This cannot be undone.">
                                <i class="bi bi-x-octagon me-1"></i>Void consultation
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
