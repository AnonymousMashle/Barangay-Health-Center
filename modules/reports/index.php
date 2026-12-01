<?php
// ============================================================
// File: modules/reports/index.php
// Reports and analytics dashboard (Module 7).
// Everything shown is AGGREGATE (counts and totals), never individual records.
// Needs permission: report.view.   CSV export and printing need: report.export
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_once __DIR__ . '/../../classes/Appointment.php';
require_once __DIR__ . '/../../classes/Report.php';
require_permission('report.view');

$can_export = has_permission('report.export');
[$from, $to] = report_date_range(get_value('from'), get_value('to'));

$report         = new Report($pdo);
$medicine_model = new Medicine($pdo);

$totals        = $report->resident_totals();
$monthly       = $report->consultations_by_month($from, $to);
$coverage      = $report->vaccination_coverage();
$due           = $report->vaccination_due();
$maternal      = $report->maternal($from, $to);
$child         = $report->child($from, $to);
$nutrition     = $report->nutrition_status();
$stock         = $medicine_model->search_medicines('', 'active', false, 1000, 0);
$distribution  = $report->medicine_distribution($from, $to);
$appointments  = $report->appointments($from, $to);
$low_stock     = $medicine_model->low_stock_count();
$consult_total = array_sum($monthly);
$appt_total    = array_sum($appointments['by_status']);

// Draws a chart. The numbers travel in the data-chart attribute and reports.js draws it.
function report_chart(string $type, array $labels, array $datasets, string $description, bool $horizontal = false): void
{
    $spec = ['type' => $type, 'labels' => array_values($labels), 'datasets' => $datasets, 'horizontal' => $horizontal];
    echo '<div class="chart-box"><canvas role="img" aria-label="' . e($description) . '" data-chart="'
       . e(json_encode($spec, JSON_UNESCAPED_UNICODE)) . '"></canvas></div>';
}

$extra_scripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js', 'assets/js/reports.js'];
$page_title    = 'Health Reports and Analytics';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/reports/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label for="from" class="form-label">From</label>
                <input type="date" class="form-control" id="from" name="from" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($from); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="to" class="form-label">To</label>
                <input type="date" class="form-control" id="to" name="to" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($to); ?>">
            </div>
            <div class="col-12 col-md-6 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Apply dates</button>
                <a href="<?php echo e(url('modules/reports/index.php')); ?>" class="btn btn-outline-secondary">Last 6 months</a>
                <?php if ($can_export) : ?>
                    <button type="button" class="btn btn-outline-success" data-print><i class="bi bi-printer me-1"></i>Print / Save as PDF</button>
                <?php endif; ?>
            </div>
        </form>
        <?php if ($can_export) : ?>
            <div class="mt-3 small">
                <strong>Download as CSV (opens in Excel):</strong>
                <?php foreach (Report::EXPORTS as $key => $label) : ?>
                    <a class="btn btn-sm btn-outline-secondary ms-1 mb-1"
                       href="<?php echo e(url('modules/reports/export.php?report=' . $key . '&from=' . $from . '&to=' . $to)); ?>"><?php echo e($label); ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$can_export) : ?>
    <div class="print-restricted alert alert-secondary">Printing of reports is limited to authorized users.</div>
<?php endif; ?>

<div class="<?php echo $can_export ? '' : 'no-print-report'; ?>">
    <div class="print-only">
        <h2 class="h4"><?php echo e(get_setting($pdo, 'health_center_name', APP_SHORT_NAME)); ?> &mdash; Health Report</h2>
        <div>Period: <?php echo e(format_date($from)); ?> to <?php echo e(format_date($to)); ?>
            &middot; Printed <?php echo e(format_datetime(date('Y-m-d H:i:s'))); ?> by <?php echo e($_SESSION['full_name']); ?></div>
    </div>

    <p class="text-muted small no-print">Period: <strong><?php echo e(format_date($from)); ?></strong> to <strong><?php echo e(format_date($to)); ?></strong>.
       Numbers about the current situation (residents, vaccination, stock) are as of today.</p>

    <!-- Overview -->
    <div class="row g-3 mb-3">
        <?php
        echo stat_card('Registered residents', $totals['total'], '', 'bi-people');
        echo stat_card('Registered households', $totals['households'], 'green', 'bi-house');
        echo stat_card('Consultations in the period', $consult_total, '', 'bi-clipboard2-pulse');
        echo stat_card('Appointments in the period', $appt_total, 'green', 'bi-calendar-check');
        ?>
    </div>

    <!-- Residents -->
    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header">Residents by age group</div>
                <div class="card-body">
                    <?php report_chart('bar', ['0-4 years', '5-17 years', '18-59 years', '60 and above'],
                        [['label' => 'Residents', 'data' => [$totals['age_0_4'], $totals['age_5_17'], $totals['age_18_59'], $totals['age_60_plus']]]],
                        'Bar chart of residents by age group'); ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">Residents by sex</div>
                <div class="card-body">
                    <?php report_chart('doughnut', ['Male', 'Female'], [['data' => [$totals['male'], $totals['female']]]], 'Doughnut chart of residents by sex'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Consultations -->
    <div class="card mb-3">
        <div class="card-header">Monthly consultations</div>
        <div class="card-body row g-3">
            <div class="col-lg-8">
                <?php report_chart('bar', array_map(fn($m) => date('M Y', strtotime($m . '-01')), array_keys($monthly)),
                    [['label' => 'Consultations', 'data' => array_values($monthly)]], 'Bar chart of consultations per month'); ?>
            </div>
            <div class="col-lg-4">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Month</th><th class="text-end">Consultations</th></tr></thead>
                    <tbody>
                        <?php foreach ($monthly as $month => $count) : ?>
                            <tr><td><?php echo e(date('F Y', strtotime($month . '-01'))); ?></td><td class="text-end"><?php echo e($count); ?></td></tr>
                        <?php endforeach; ?>
                        <tr class="table-light"><th>Total</th><th class="text-end"><?php echo e($consult_total); ?></th></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Vaccination -->
    <div class="card mb-3">
        <div class="card-header">Vaccination coverage</div>
        <div class="card-body row g-3">
            <div class="col-lg-6">
                <?php report_chart('bar', array_column($coverage, 'name'), [
                    ['label' => 'Started', 'data' => array_map('intval', array_column($coverage, 'started'))],
                    ['label' => 'Completed', 'data' => array_map('intval', array_column($coverage, 'completed'))],
                    ['label' => 'Overdue', 'data' => array_map('intval', array_column($coverage, 'overdue'))],
                ], 'Bar chart of vaccination progress per vaccine'); ?>
            </div>
            <div class="col-lg-6">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Vaccine</th><th>Started</th><th>Completed</th><th>Overdue</th><th>Completion rate</th></tr></thead>
                        <tbody>
                            <?php foreach ($coverage as $c) : ?>
                                <tr>
                                    <td><?php echo e($c['name']); ?></td>
                                    <td><?php echo e($c['started']); ?></td>
                                    <td><?php echo e($c['completed']); ?></td>
                                    <td><?php echo e($c['overdue']); ?></td>
                                    <td><?php echo (int) $c['started'] > 0 ? e(round(100 * $c['completed'] / $c['started'])) . '%' : '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-text">Counts residents with a valid record. "Completion rate" = completed &divide; started. A coverage rate against the target population for each vaccine must be set by the health center.</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Upcoming vaccination schedules (next 30 days) and overdue</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>Vaccine</th><th>Overdue residents</th><th>Due in the next 30 days</th></tr></thead>
                <tbody>
                    <?php foreach ($due as $d) : ?>
                        <tr><td><?php echo e($d['name']); ?></td><td><?php echo e($d['overdue']); ?></td><td><?php echo e($d['upcoming']); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$due) : ?><tr><td colspan="3" class="text-center text-muted py-3">Nothing is overdue or due soon.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Maternal and child -->
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Maternal health</div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <?php
                        echo stat_card('Ongoing pregnancies', $maternal['ongoing'] ?? 0, '', 'bi-heart-pulse');
                        echo stat_card('High-risk pregnancies', $maternal['high_risk'] ?? 0, 'red', 'bi-exclamation-triangle');
                        ?>
                    </div>
                    <?php report_chart('bar', ['First trimester', 'Second trimester', 'Third trimester'],
                        [['label' => 'Ongoing pregnancies', 'data' => [$maternal['first_trimester'] ?? 0, $maternal['second_trimester'] ?? 0, $maternal['third_trimester'] ?? 0]]],
                        'Bar chart of ongoing pregnancies by trimester'); ?>
                    <table class="table table-sm mt-3 mb-0">
                        <tbody>
                            <tr><td>Deliveries in the period</td><td class="text-end"><?php echo e($maternal['delivered'] ?? 0); ?></td></tr>
                            <tr><td>Prenatal visits completed in the period</td><td class="text-end"><?php echo e($maternal['visits_completed'] ?? 0); ?></td></tr>
                            <tr><td>Prenatal visits missed in the period</td><td class="text-end"><?php echo e($maternal['visits_missed'] ?? 0); ?></td></tr>
                            <tr><td>Prenatal visits scheduled in the next 30 days</td><td class="text-end"><?php echo e($maternal['visits_upcoming'] ?? 0); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">Child health</div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <?php echo stat_card('Active child health records', $child['active_children'] ?? 0, 'green', 'bi-person-hearts'); ?>
                    </div>
                    <?php if ($nutrition) :
                        report_chart('doughnut', array_map(fn($k) => ChildHealth::NUTRITION[$k] ?? $k, array_keys($nutrition)),
                            [['data' => array_values($nutrition)]], 'Doughnut chart of nutrition status of children');
                    else : ?>
                        <p class="text-muted">No completed child health visits yet.</p>
                    <?php endif; ?>
                    <table class="table table-sm mt-3 mb-0">
                        <tbody>
                            <tr><td>Visits completed in the period</td><td class="text-end"><?php echo e($child['visits_completed'] ?? 0); ?></td></tr>
                            <tr><td>Visits missed in the period</td><td class="text-end"><?php echo e($child['visits_missed'] ?? 0); ?></td></tr>
                            <tr><td>Visits scheduled in the next 30 days</td><td class="text-end"><?php echo e($child['visits_upcoming'] ?? 0); ?></td></tr>
                        </tbody>
                    </table>
                    <div class="form-text">Nutrition status comes from each active child's most recent completed visit.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Medicines -->
    <div class="card mb-3">
        <div class="card-header">Medicine stock levels (as of today)</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Medicine</th><th>Available (unexpired)</th><th>Low-stock level</th><th>Expired stock</th><th>Level</th></tr></thead>
                <tbody>
                    <?php foreach ($stock as $m) : $is_low = (int) $m['available'] <= (int) $m['reorder_level']; ?>
                        <tr>
                            <td><?php echo e($m['name']); ?></td>
                            <td><?php echo e($m['available'] . ' ' . $m['unit']); ?></td>
                            <td><?php echo e($m['reorder_level']); ?></td>
                            <td><?php echo e($m['expired_qty']); ?></td>
                            <td><?php echo $is_low ? '<span class="badge bg-danger">LOW</span>' : '<span class="badge bg-success">OK</span>'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Medicine distribution in the period</div>
        <div class="card-body row g-3">
            <div class="col-lg-6">
                <?php if ($distribution) :
                    report_chart('bar', array_column($distribution, 'name'),
                        [['label' => 'Quantity distributed', 'data' => array_map('intval', array_column($distribution, 'quantity'))]],
                        'Bar chart of medicine distributed', true);
                else : ?>
                    <p class="text-muted mb-0">No medicine was distributed in this period.</p>
                <?php endif; ?>
            </div>
            <div class="col-lg-6">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Medicine</th><th>Quantity</th><th>Times given</th></tr></thead>
                    <tbody>
                        <?php foreach ($distribution as $d) : ?>
                            <tr><td><?php echo e($d['name']); ?></td><td><?php echo e($d['quantity'] . ' ' . $d['unit']); ?></td><td><?php echo e($d['times_given']); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Appointments -->
    <div class="card mb-3">
        <div class="card-header">Appointment statistics (by appointment date)</div>
        <div class="card-body row g-3">
            <div class="col-lg-5">
                <?php if ($appt_total > 0) :
                    report_chart('doughnut',
                        array_map(fn($k) => Appointment::STATUSES[$k], array_keys($appointments['by_status'])),
                        [['data' => array_values($appointments['by_status'])]], 'Doughnut chart of appointments by status');
                else : ?>
                    <p class="text-muted mb-0">No appointments in this period.</p>
                <?php endif; ?>
            </div>
            <div class="col-lg-7">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <thead><tr><th>Status</th><th class="text-end">Count</th></tr></thead>
                            <tbody>
                                <?php foreach (Appointment::STATUSES as $key => $label) : ?>
                                    <tr><td><?php echo e($label); ?></td><td class="text-end"><?php echo e($appointments['by_status'][$key] ?? 0); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <thead><tr><th>Service</th><th class="text-end">Count</th></tr></thead>
                            <tbody>
                                <?php foreach (Appointment::SERVICES as $key => $label) : ?>
                                    <tr><td><?php echo e($label); ?></td><td class="text-end"><?php echo e($appointments['by_service'][$key] ?? 0); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
