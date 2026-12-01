<?php
// ============================================================
// File: modules/reports/export.php
// Downloads one report as a CSV file (opens in Excel).
// Needs permission: report.export. The report name must be in the fixed list.
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../classes/ChildHealth.php';
require_once __DIR__ . '/../../classes/Medicine.php';
require_once __DIR__ . '/../../classes/Appointment.php';
require_once __DIR__ . '/../../classes/Report.php';
require_permission('report.export');

$name = get_value('report');
if (!array_key_exists($name, Report::EXPORTS)) {
    render_error_page(404, 'Report Not Found', 'That report does not exist.');
}
[$from, $to] = report_date_range(get_value('from'), get_value('to'));

$report = new Report($pdo);
$table  = $report->export_table($name, $from, $to, new Medicine($pdo));
if ($table === null) {
    render_error_page(404, 'Report Not Found', 'That report does not exist.');
}
[$header, $rows] = $table;

$audit->record(current_user_id(), 'report_exported', 'reports', 'report', null, 'Report exported as CSV: ' . $name);

// A cell that starts with = + - or @ could be run as a formula by Excel, so we neutralize it
function csv_safe($value)
{
    if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

$filename = 'report_' . $name . '_' . $from . '_to_' . $to . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

echo "\xEF\xBB\xBF";                                   // lets Excel read the file as UTF-8
$out = fopen('php://output', 'w');
fputcsv($out, [csv_safe(Report::EXPORTS[$name])]);
fputcsv($out, ['Period', $from . ' to ' . $to]);
fputcsv($out, ['Generated', date('Y-m-d H:i:s') . ' by ' . csv_safe($_SESSION['full_name'])]);
fputcsv($out, []);
fputcsv($out, array_map('csv_safe', $header));
foreach ($rows as $row) {
    fputcsv($out, array_map('csv_safe', $row));
}
fclose($out);
exit;
