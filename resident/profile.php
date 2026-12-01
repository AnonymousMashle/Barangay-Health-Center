<?php
// ============================================================
// File: resident/profile.php
// A resident views their own information and can update their contact details.
// The resident id comes from the server-side session, never from the address.
// Name, birth date, sex and household can only be changed by health center staff.
// Needs permission: own.profile.view  (updating needs: own.profile.update)
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/Resident.php';
require_permission('own.profile.view');

$resident_id    = $_SESSION['resident_id'] ?? null;
$resident_model = new Resident($pdo);
$resident       = $resident_id !== null ? $resident_model->find((int) $resident_id) : false;

$errors = [];
$form   = [];
if ($resident) {
    $form = [
        'contact_number'  => (string) $resident['contact_number'],
        'address'         => $resident['address'],
        'ec_name'         => $resident['emergency_contact_name'],
        'ec_number'       => $resident['emergency_contact_number'],
        'ec_relationship' => (string) $resident['emergency_contact_relationship'],
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        require_permission('own.profile.update');

        $form = [
            'contact_number'  => preg_replace('/[\s-]/', '', post_value('contact_number')),
            'address'         => post_value('address'),
            'ec_name'         => post_value('ec_name'),
            'ec_number'       => preg_replace('/[\s-]/', '', post_value('ec_number')),
            'ec_relationship' => post_value('ec_relationship'),
        ];

        if ($form['contact_number'] !== '' && !is_valid_phone($form['contact_number'])) {
            $errors[] = 'Contact number must be a Philippine mobile number like 09171234567.';
        }
        if (mb_strlen($form['address']) < 1 || mb_strlen($form['address']) > 255) {
            $errors[] = 'Address is required (up to 255 characters).';
        }
        if (mb_strlen($form['ec_name']) < 2 || mb_strlen($form['ec_name']) > 100) {
            $errors[] = 'Emergency contact name is required (2 to 100 characters).';
        }
        if (!is_valid_phone($form['ec_number'])) {
            $errors[] = 'Emergency contact number must be a Philippine mobile number like 09171234567.';
        }
        if (mb_strlen($form['ec_relationship']) > 30) {
            $errors[] = 'Emergency contact relationship must be 30 characters or less.';
        }

        if (!$errors) {
            try {
                // The WHERE id comes from the session, so a resident can only change their OWN record
                $stmt = $pdo->prepare(
                    'UPDATE residents SET contact_number = :contact, address = :address,
                            emergency_contact_name = :ec_name, emergency_contact_number = :ec_number,
                            emergency_contact_relationship = :ec_rel, updated_by = :user
                     WHERE id = :id AND is_active = 1'
                );
                $stmt->execute([
                    ':contact' => $form['contact_number'] !== '' ? $form['contact_number'] : null,
                    ':address' => $form['address'],
                    ':ec_name' => $form['ec_name'],
                    ':ec_number' => $form['ec_number'],
                    ':ec_rel'  => $form['ec_relationship'] !== '' ? $form['ec_relationship'] : null,
                    ':user'    => current_user_id(),
                    ':id'      => (int) $resident_id,
                ]);
                $audit->record(current_user_id(), 'resident_self_updated', 'residents', 'resident', (int) $resident_id,
                    'Contact details updated by the resident');
                set_flash('success', 'Your information was updated.');
                redirect('resident/profile.php');
            } catch (PDOException $e) {
                error_log('Resident self-update failed: ' . $e->getMessage());
                $errors[] = 'Your information could not be saved. Please try again.';
            }
        }
    }
}

$page_title = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!$resident) : ?>
    <div class="alert alert-warning">Your account is not linked to a resident record yet. Please visit the health center.</div>
<?php else : ?>
    <?php if ($errors) : ?>
        <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $error) : ?><li><?php echo e($error); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">Information kept by the health center</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item"><strong>Resident number:</strong> <?php echo e($resident['resident_no']); ?></li>
                    <li class="list-group-item"><strong>Name:</strong> <?php echo e(Resident::full_name($resident)); ?></li>
                    <li class="list-group-item"><strong>Date of birth:</strong> <?php echo e(format_date($resident['birth_date'])); ?> (<?php echo e(calculate_age($resident['birth_date'])); ?>)</li>
                    <li class="list-group-item"><strong>Sex:</strong> <?php echo e($resident['sex']); ?></li>
                    <li class="list-group-item"><strong>Household:</strong> <?php echo e($resident['household_no'] ?? 'Not assigned'); ?></li>
                    <li class="list-group-item small text-muted">To change your name, birth date or household, please visit the health center.</li>
                </ul>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">Contact details you can update</div>
                <div class="card-body">
                    <form method="post" action="<?php echo e(url('resident/profile.php')); ?>" autocomplete="off">
                        <?php echo csrf_field(); ?>
                        <div class="mb-3">
                            <label for="contact_number" class="form-label">Contact number</label>
                            <input type="text" class="form-control" id="contact_number" name="contact_number" maxlength="15" placeholder="09171234567" value="<?php echo e($form['contact_number']); ?>">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Address <span class="required-mark">*</span></label>
                            <input type="text" class="form-control" id="address" name="address" maxlength="255" value="<?php echo e($form['address']); ?>" required>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label for="ec_name" class="form-label">Emergency contact <span class="required-mark">*</span></label>
                                <input type="text" class="form-control" id="ec_name" name="ec_name" maxlength="100" value="<?php echo e($form['ec_name']); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="ec_number" class="form-label">Their number <span class="required-mark">*</span></label>
                                <input type="text" class="form-control" id="ec_number" name="ec_number" maxlength="15" value="<?php echo e($form['ec_number']); ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label for="ec_relationship" class="form-label">Relationship</label>
                                <input type="text" class="form-control" id="ec_relationship" name="ec_relationship" maxlength="30" value="<?php echo e($form['ec_relationship']); ?>">
                            </div>
                        </div>
                        <?php if (has_permission('own.profile.update')) : ?>
                            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save changes</button>
                        <?php endif; ?>
                        <a href="<?php echo e(url('change_password.php')); ?>" class="btn btn-outline-secondary"><i class="bi bi-key me-1"></i>Change password</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
