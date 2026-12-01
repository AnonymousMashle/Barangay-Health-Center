<?php
// ============================================================
// File: classes/Report.php
// Statistics for the reports page and the CSV export (Module 7).
// Everything here is AGGREGATE: counts and totals only. No names or personal
// details, so the Municipal Health Officer can see these reports safely.
// ============================================================

class Report
{
    public function __construct(private PDO $pdo)
    {
    }

    // List of months ('2026-06', '2026-07', ...) between two dates
    public static function month_range(string $from, string $to): array
    {
        $months = [];
        $cursor = new DateTime(date('Y-m-01', strtotime($from)));
        $end    = new DateTime(date('Y-m-01', strtotime($to)));
        while ($cursor <= $end && count($months) < 61) {
            $months[] = $cursor->format('Y-m');
            $cursor->modify('+1 month');
        }
        return $months;
    }

    private function one(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ? array_map('intval', $row) : [];
    }

    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- Residents ----------

    public function resident_totals(): array
    {
        $sql = "SELECT COUNT(*) AS total,
                       COALESCE(SUM(sex = 'Male'), 0) AS male,
                       COALESCE(SUM(sex = 'Female'), 0) AS female,
                       COALESCE(SUM(birth_date > DATE_SUB(CURDATE(), INTERVAL 5 YEAR)), 0) AS age_0_4,
                       COALESCE(SUM(birth_date <= DATE_SUB(CURDATE(), INTERVAL 5 YEAR)
                                    AND birth_date > DATE_SUB(CURDATE(), INTERVAL 18 YEAR)), 0) AS age_5_17,
                       COALESCE(SUM(birth_date <= DATE_SUB(CURDATE(), INTERVAL 18 YEAR)
                                    AND birth_date > DATE_SUB(CURDATE(), INTERVAL 60 YEAR)), 0) AS age_18_59,
                       COALESCE(SUM(birth_date <= DATE_SUB(CURDATE(), INTERVAL 60 YEAR)), 0) AS age_60_plus
                FROM residents WHERE is_active = 1";
        $totals = $this->one($sql);
        $totals['households'] = (int) $this->pdo->query('SELECT COUNT(*) FROM households WHERE is_active = 1')->fetchColumn();
        return $totals;
    }

    // ---------- Consultations ----------

    // [ '2026-06' => 12, '2026-07' => 0, ... ] (months without consultations show 0)
    public function consultations_by_month(string $from, string $to): array
    {
        $found = [];
        foreach ($this->rows(
            "SELECT DATE_FORMAT(consultation_date, '%Y-%m') AS ym, COUNT(*) AS c
             FROM consultations WHERE status = 'active' AND consultation_date BETWEEN :f AND :t
             GROUP BY ym ORDER BY ym",
            [':f' => $from, ':t' => $to]
        ) as $row) {
            $found[$row['ym']] = (int) $row['c'];
        }
        $result = [];
        foreach (self::month_range($from, $to) as $month) {
            $result[$month] = $found[$month] ?? 0;
        }
        return $result;
    }

    // ---------- Vaccination ----------

    // Per vaccine: residents who started, completed, and are overdue.
    // "Completed" = the highest valid dose reached the vaccine's total doses.
    public function vaccination_coverage(): array
    {
        $sql = "SELECT vt.name, vt.total_doses,
                       COUNT(DISTINCT x.resident_id) AS started,
                       COALESCE(SUM(x.last_dose >= vt.total_doses), 0) AS completed,
                       COALESCE(SUM(x.last_dose < vt.total_doses AND x.next_due_date IS NOT NULL
                                    AND x.next_due_date < CURDATE()), 0) AS overdue
                FROM vaccine_types vt
                LEFT JOIN (
                    SELECT vr.resident_id, vr.vaccine_type_id, vr.dose_number AS last_dose, vr.next_due_date
                    FROM vaccination_records vr
                    JOIN residents r ON r.id = vr.resident_id AND r.is_active = 1
                    WHERE vr.status = 'valid'
                      AND vr.dose_number = (SELECT MAX(v2.dose_number) FROM vaccination_records v2
                                            WHERE v2.resident_id = vr.resident_id
                                              AND v2.vaccine_type_id = vr.vaccine_type_id
                                              AND v2.status = 'valid')
                ) x ON x.vaccine_type_id = vt.id
                WHERE vt.is_active = 1
                GROUP BY vt.id, vt.name, vt.total_doses
                ORDER BY vt.name";
        return $this->rows($sql);
    }

    // Per vaccine: unfinished series that are overdue, and due within the next 30 days
    public function vaccination_due(): array
    {
        $sql = "SELECT vt.name,
                       COALESCE(SUM(vr.next_due_date < CURDATE()), 0) AS overdue,
                       COALESCE(SUM(vr.next_due_date >= CURDATE()), 0) AS upcoming
                FROM vaccination_records vr
                JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                JOIN residents r ON r.id = vr.resident_id AND r.is_active = 1
                WHERE vr.status = 'valid'
                  AND vr.dose_number = (SELECT MAX(v2.dose_number) FROM vaccination_records v2
                                        WHERE v2.resident_id = vr.resident_id
                                          AND v2.vaccine_type_id = vr.vaccine_type_id
                                          AND v2.status = 'valid')
                  AND vr.dose_number < vt.total_doses
                  AND vr.next_due_date IS NOT NULL
                  AND vr.next_due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                GROUP BY vt.id, vt.name
                ORDER BY vt.name";
        return $this->rows($sql);
    }

    // ---------- Maternal and child health ----------

    public function maternal(string $from, string $to): array
    {
        $pregnancies = $this->one(
            "SELECT COUNT(*) AS ongoing,
                    COALESCE(SUM(p.risk_level = 'high'), 0) AS high_risk,
                    COALESCE(SUM(DATEDIFF(CURDATE(), p.lmp_date) DIV 7 < 14), 0) AS first_trimester,
                    COALESCE(SUM(DATEDIFF(CURDATE(), p.lmp_date) DIV 7 BETWEEN 14 AND 27), 0) AS second_trimester,
                    COALESCE(SUM(DATEDIFF(CURDATE(), p.lmp_date) DIV 7 >= 28), 0) AS third_trimester
             FROM pregnancy_records p JOIN residents r ON r.id = p.resident_id
             WHERE p.status = 'ongoing' AND r.is_active = 1"
        );
        $delivered = $this->one(
            "SELECT COUNT(*) AS delivered FROM pregnancy_records
             WHERE status = 'delivered' AND delivery_date BETWEEN :f AND :t",
            [':f' => $from, ':t' => $to]
        );
        $visits = $this->one(
            "SELECT COALESCE(SUM(status = 'completed' AND visit_date BETWEEN :f1 AND :t1), 0) AS visits_completed,
                    COALESCE(SUM(status = 'missed' AND scheduled_date BETWEEN :f2 AND :t2), 0) AS visits_missed,
                    COALESCE(SUM(status = 'scheduled' AND scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)), 0) AS visits_upcoming
             FROM prenatal_visits",
            [':f1' => $from, ':t1' => $to, ':f2' => $from, ':t2' => $to]
        );
        return array_merge($pregnancies, $delivered, $visits);
    }

    public function child(string $from, string $to): array
    {
        $records = $this->one(
            "SELECT COUNT(*) AS active_children FROM child_health_records c
             JOIN residents r ON r.id = c.resident_id WHERE c.status = 'active' AND r.is_active = 1"
        );
        $visits = $this->one(
            "SELECT COALESCE(SUM(status = 'completed' AND visit_date BETWEEN :f1 AND :t1), 0) AS visits_completed,
                    COALESCE(SUM(status = 'missed' AND scheduled_date BETWEEN :f2 AND :t2), 0) AS visits_missed,
                    COALESCE(SUM(status = 'scheduled' AND scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)), 0) AS visits_upcoming
             FROM child_health_visits",
            [':f1' => $from, ':t1' => $to, ':f2' => $from, ':t2' => $to]
        );
        return array_merge($records, $visits);
    }

    // Nutrition status from each active child's most recent completed visit
    public function nutrition_status(): array
    {
        $sql = "SELECT v.nutrition_status AS status, COUNT(*) AS c
                FROM child_health_visits v
                JOIN child_health_records c ON c.id = v.child_record_id
                WHERE c.status = 'active' AND v.status = 'completed'
                  AND v.id = (SELECT v2.id FROM child_health_visits v2
                              WHERE v2.child_record_id = v.child_record_id AND v2.status = 'completed'
                              ORDER BY v2.visit_date DESC, v2.id DESC LIMIT 1)
                GROUP BY v.nutrition_status";
        $result = [];
        foreach ($this->rows($sql) as $row) {
            $result[$row['status']] = (int) $row['c'];
        }
        return $result;
    }

    // ---------- Medicine ----------

    public function medicine_distribution(string $from, string $to): array
    {
        $sql = "SELECT m.name, m.unit, SUM(t.quantity) AS quantity, COUNT(*) AS times_given
                FROM medicine_transactions t
                JOIN medicine_batches b ON b.id = t.batch_id
                JOIN medicines m ON m.id = b.medicine_id
                WHERE t.transaction_type = 'distribution'
                  AND t.created_at >= :f AND t.created_at < :t_next
                GROUP BY m.id, m.name, m.unit
                ORDER BY quantity DESC";
        return $this->rows($sql, [':f' => $from, ':t_next' => date('Y-m-d', strtotime($to . ' +1 day'))]);
    }

    // ---------- Appointments ----------

    public function appointments(string $from, string $to): array
    {
        $by_status  = [];
        $by_service = [];
        foreach ($this->rows(
            'SELECT status, COUNT(*) AS c FROM appointments WHERE scheduled_date BETWEEN :f AND :t GROUP BY status',
            [':f' => $from, ':t' => $to]
        ) as $row) {
            $by_status[$row['status']] = (int) $row['c'];
        }
        foreach ($this->rows(
            'SELECT service_type, COUNT(*) AS c FROM appointments WHERE scheduled_date BETWEEN :f AND :t GROUP BY service_type',
            [':f' => $from, ':t' => $to]
        ) as $row) {
            $by_service[$row['service_type']] = (int) $row['c'];
        }
        return ['by_status' => $by_status, 'by_service' => $by_service];
    }

    // ---------- CSV export tables ----------

    public const EXPORTS = [
        'residents'             => 'Residents summary',
        'consultations'         => 'Monthly consultations',
        'vaccination_coverage'  => 'Vaccination coverage',
        'vaccination_due'       => 'Upcoming and overdue vaccinations',
        'maternal'              => 'Maternal health statistics',
        'child'                 => 'Child health statistics',
        'medicine_stock'        => 'Medicine stock levels',
        'medicine_distribution' => 'Medicine distribution',
        'appointments'          => 'Appointment statistics',
    ];

    // Returns [header row, data rows] for one report name, or null if the name is unknown
    public function export_table(string $name, string $from, string $to, Medicine $medicine_model): ?array
    {
        switch ($name) {
            case 'residents':
                $t = $this->resident_totals();
                return [['Measure', 'Count'], [
                    ['Registered residents', $t['total']], ['Households', $t['households']],
                    ['Male', $t['male']], ['Female', $t['female']],
                    ['Age 0-4', $t['age_0_4']], ['Age 5-17', $t['age_5_17']],
                    ['Age 18-59', $t['age_18_59']], ['Age 60 and above', $t['age_60_plus']],
                ]];
            case 'consultations':
                $rows = [];
                foreach ($this->consultations_by_month($from, $to) as $month => $count) {
                    $rows[] = [$month, $count];
                }
                return [['Month', 'Consultations'], $rows];
            case 'vaccination_coverage':
                $rows = [];
                foreach ($this->vaccination_coverage() as $r) {
                    $rows[] = [$r['name'], $r['total_doses'], $r['started'], $r['completed'], $r['overdue']];
                }
                return [['Vaccine', 'Doses in series', 'Residents who started', 'Residents completed', 'Residents overdue'], $rows];
            case 'vaccination_due':
                $rows = [];
                foreach ($this->vaccination_due() as $r) {
                    $rows[] = [$r['name'], $r['overdue'], $r['upcoming']];
                }
                return [['Vaccine', 'Overdue', 'Due in the next 30 days'], $rows];
            case 'maternal':
                $m = $this->maternal($from, $to);
                return [['Measure', 'Count'], [
                    ['Ongoing pregnancies', $m['ongoing']], ['High-risk pregnancies', $m['high_risk']],
                    ['First trimester', $m['first_trimester']], ['Second trimester', $m['second_trimester']],
                    ['Third trimester', $m['third_trimester']], ['Deliveries in the period', $m['delivered']],
                    ['Prenatal visits completed in the period', $m['visits_completed']],
                    ['Prenatal visits missed in the period', $m['visits_missed']],
                    ['Prenatal visits scheduled in the next 30 days', $m['visits_upcoming']],
                ]];
            case 'child':
                $c = $this->child($from, $to);
                $rows = [
                    ['Active child health records', $c['active_children']],
                    ['Visits completed in the period', $c['visits_completed']],
                    ['Visits missed in the period', $c['visits_missed']],
                    ['Visits scheduled in the next 30 days', $c['visits_upcoming']],
                ];
                foreach ($this->nutrition_status() as $status => $count) {
                    $rows[] = ['Nutrition status: ' . (ChildHealth::NUTRITION[$status] ?? $status), $count];
                }
                return [['Measure', 'Count'], $rows];
            case 'medicine_stock':
                $rows = [];
                foreach ($medicine_model->search_medicines('', 'active', false, 1000, 0) as $m) {
                    $rows[] = [$m['name'], $m['unit'], $m['available'], $m['reorder_level'],
                               ((int) $m['available'] <= (int) $m['reorder_level']) ? 'LOW' : 'OK', $m['expired_qty']];
                }
                return [['Medicine', 'Unit', 'Available (unexpired)', 'Low-stock level', 'Stock level', 'Expired quantity'], $rows];
            case 'medicine_distribution':
                $rows = [];
                foreach ($this->medicine_distribution($from, $to) as $r) {
                    $rows[] = [$r['name'], $r['unit'], $r['quantity'], $r['times_given']];
                }
                return [['Medicine', 'Unit', 'Total quantity distributed', 'Number of distributions'], $rows];
            case 'appointments':
                $a = $this->appointments($from, $to);
                $rows = [];
                foreach (Appointment::STATUSES as $key => $label) {
                    $rows[] = ['Status: ' . $label, $a['by_status'][$key] ?? 0];
                }
                foreach (Appointment::SERVICES as $key => $label) {
                    $rows[] = ['Service: ' . $label, $a['by_service'][$key] ?? 0];
                }
                return [['Measure', 'Count'], $rows];
        }
        return null;
    }
}
