<?php
// ============================================================
// File: modules/settings/index.php
// System settings (administrators only: settings.manage).
// Every value is checked against a fixed list of allowed settings and ranges.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('settings.manage');

// key => [label, kind, rules, default, help text]
$fields = [
    'health_center_name'        => ['Health center name', 'text', ['min' => 2, 'max' => 100], 'Barangay Health Center', 'Shown on printed reports.'],
    'session_timeout_minutes'   => ['Session timeout (minutes)', 'int', ['min' => 5, 'max' => 120], '20', 'Users are logged out after this many minutes of no activity.'],
    'max_login_attempts'        => ['Failed logins before lockout', 'int', ['min' => 3, 'max' => 10], '5', 'The account is locked after this many wrong passwords in a row.'],
    'lockout_minutes'           => ['Lockout length (minutes)', 'int', ['min' => 1, 'max' => 120], '15', 'How long a locked account must wait.'],
    'appointment_slot_minutes'  => ['Appointment slot length (minutes)', 'choice', ['choices' => [15, 20, 30, 60]], '30', 'Existing appointments keep their times when you change this.'],
    'appointment_slot_capacity' => ['Approved appointments per time slot', 'int', ['min' => 1, 'max' => 10], '1', 'How many approved appointments can share one time.'],
    'near_expiry_days'          => ['Medicine expiry warning (days)', 'int', ['min' => 7, 'max' => 365], '60', 'Medicine expiring within this many days is flagged.'],
    'privacy_notice_version'    => ['Privacy notice version', 'text', ['min' => 1, 'max' => 10], '1.0', 'Saved with each new account as the version the user agreed to.'],
];

$current = [];
foreach ($fields as $key => $f) {
    $current[$key] = get_setting($pdo, $key, $f[3]);
}
$errors = [];
$form   = $current;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach ($fields as $key => [$label, $kind, $rules]) {
        $value = post_value($key);
        $form[$key] = $value;

        if ($kind === 'text') {
            $length = mb_strlen($value);
            if ($length < $rules['min'] || $length > $rules['max']) {
                $errors[] = $label . ' must be ' . $rules['min'] . ' to ' . $rules['max'] . ' characters.';
            }
        } elseif ($kind === 'int') {
            if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $rules['min'], 'max_range' => $rules['max']]]) === false) {
                $errors[] = $label . ' must be a whole number from ' . $rules['min'] . ' to ' . $rules['max'] . '.';
            }
        } elseif ($kind === 'choice') {
            if (!in_array((int) $value, $rules['choices'], true) || !ctype_digit($value)) {
                $errors[] = $label . ' must be one of: ' . implode(', ', $rules['choices']) . '.';
            }
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO system_settings (setting_key, setting_value, description, updated_by)
                 VALUES (:k, :v, :d, :u)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
            );
            $changed = [];
            foreach ($fields as $key => $f) {
                if ((string) $form[$key] !== (string) $current[$key]) {
                    $changed[] = $key;
                }
                $stmt->execute([':k' => $key, ':v' => $form[$key], ':d' => $f[0], ':u' => current_user_id()]);
            }
            $audit->record(current_user_id(), 'settings_updated', 'settings', 'settings', null,
                $changed ? 'Settings changed: ' . implode(', ', $changed) : 'Settings saved with no changes');
            set_flash('success', 'Settings saved.');
            redirect('modules/settings/index.php');
        } catch (PDOException $e) {
            error_log('Save settings failed: ' . $e->getMessage());
            $errors[] = 'The settings could not be saved. Please try again.';
        }
    }
}

$page_title = 'System Settings';
require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($errors) : ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row"><div class="col-lg-8">
    <div class="card"><div class="card-body">
        <form method="post" action="<?php echo e(url('modules/settings/index.php')); ?>" autocomplete="off">
            <?php echo csrf_field(); ?>
            <?php foreach ($fields as $key => [$label, $kind, $rules, $default, $help]) : ?>
                <div class="mb-3">
                    <label for="<?php echo e($key); ?>" class="form-label"><?php echo e($label); ?></label>
                    <?php if ($kind === 'choice') : ?>
                        <select class="form-select" id="<?php echo e($key); ?>" name="<?php echo e($key); ?>">
                            <?php foreach ($rules['choices'] as $choice) : ?>
                                <option value="<?php echo e($choice); ?>" <?php echo (string) $form[$key] === (string) $choice ? 'selected' : ''; ?>><?php echo e($choice); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <input type="<?php echo $kind === 'int' ? 'number' : 'text'; ?>" class="form-control" id="<?php echo e($key); ?>" name="<?php echo e($key); ?>"
                               value="<?php echo e($form[$key]); ?>" required
                               <?php echo $kind === 'int' ? 'min="' . e($rules['min']) . '" max="' . e($rules['max']) . '"' : 'maxlength="' . e($rules['max']) . '"'; ?>>
                    <?php endif; ?>
                    <div class="form-text"><?php echo e($help); ?></div>
                </div>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save settings</button>
        </form>
    </div></div>
</div></div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
