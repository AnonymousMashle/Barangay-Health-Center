<?php
// ============================================================
// File: privacy.php
// Privacy Notice. Open to everyone (needed before registering).
// ============================================================

require_once __DIR__ . '/includes/init.php';

$page_title  = 'Privacy Notice';
$show_layout = is_logged_in();
require_once __DIR__ . '/includes/header.php';
?>

<div class="<?php echo $show_layout ? '' : 'auth-card-wide mx-auto'; ?>">
    <div class="alert alert-warning small">
        <strong>Draft for classroom demonstration.</strong> The health center and its Data Protection Officer must review
        and approve this notice before real use. This system has not been assessed or certified for compliance with
        any law or regulation.
    </div>

    <div class="card">
        <div class="card-body">
            <?php if (!$show_layout) : ?>
                <h1 class="h3 mb-3">Privacy Notice</h1>
            <?php endif; ?>

            <p>This notice explains how <?php echo e(APP_NAME); ?> handles your personal information,
               in line with the Data Privacy Act of 2012 (Republic Act No. 10173).</p>

            <h2 class="h5 mt-4">1. What we collect</h2>
            <p>Only what the health center needs to give you health services: your name, birth date, sex, address,
               contact details, household, emergency contact, health profile (such as blood type, allergies and
               conditions), consultations, vaccinations, maternal and child health records, medicines received,
               and appointment requests. We also keep your account details and a record of activity in the system.</p>

            <h2 class="h5 mt-4">2. Why we collect it</h2>
            <p>To register residents, give and record consultations and vaccinations, monitor maternal and child
               health, manage medicine supplies, schedule appointments, and prepare health statistics for the barangay
               and the municipality.</p>

            <h2 class="h5 mt-4">3. Who can see it</h2>
            <p>Only authorized health center personnel can see health records, and only the parts they need for their
               work. Residents can see only their own information. The Municipal Health Officer sees summary
               statistics, not individual records. Staff activity in the system is recorded in an audit log.</p>

            <h2 class="h5 mt-4">4. How we protect it</h2>
            <p>Passwords are stored in scrambled (hashed) form, access depends on your role, sessions expire after a
               period of inactivity, and important actions are logged.</p>

            <h2 class="h5 mt-4">5. How long we keep it</h2>
            <p>Health records are kept for as long as needed to provide health services and as required by applicable
               rules. The health center will decide the exact retention periods. Records are archived or deactivated
               instead of being erased immediately, so that important medical history is not lost by mistake.</p>

            <h2 class="h5 mt-4">6. Your rights</h2>
            <p>Under the Data Privacy Act you have the right to be informed, to access your personal information,
               to correct it, to object to its processing, to request its removal or blocking in the cases the law
               allows, to receive a copy of your data in a usable form, to claim damages if you were harmed by
               misuse of your data, and to complain to the National Privacy Commission.</p>

            <h2 class="h5 mt-4">7. Contact</h2>
            <p class="mb-0">Data Protection Officer: <em>[to be filled in by the barangay health center]</em></p>
        </div>
    </div>

    <p class="mt-3 text-center">
        <a href="<?php echo e(url($show_layout ? 'index.php' : 'login.php')); ?>"><i class="bi bi-arrow-left me-1"></i>Back</a>
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
