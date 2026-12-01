<?php
// ============================================================
// File: classes/MaternalChild.php
// The combined list of scheduled prenatal and child health visits
// (everything still "scheduled" that is overdue or due in the next 30 days).
// ============================================================

class MaternalChild
{
    public function __construct(private PDO $pdo)
    {
    }

    private function union_sql(): string
    {
        return "SELECT 'Prenatal' AS visit_type, pv.id AS visit_id, pr.id AS parent_id, pv.scheduled_date,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name
                FROM prenatal_visits pv
                JOIN pregnancy_records pr ON pr.id = pv.pregnancy_id
                JOIN residents r ON r.id = pr.resident_id
                WHERE pv.status = 'scheduled' AND pr.status = 'ongoing' AND r.is_active = 1
                  AND pv.scheduled_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                UNION ALL
                SELECT 'Child' AS visit_type, cv.id AS visit_id, c.id AS parent_id, cv.scheduled_date,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name
                FROM child_health_visits cv
                JOIN child_health_records c ON c.id = cv.child_record_id
                JOIN residents r ON r.id = c.resident_id
                WHERE cv.status = 'scheduled' AND c.status = 'active' AND r.is_active = 1
                  AND cv.scheduled_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
    }

    public function count_scheduled(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM (' . $this->union_sql() . ') AS u')->fetchColumn();
    }

    public function list_scheduled(int $limit, int $offset): array
    {
        $sql = 'SELECT * FROM (' . $this->union_sql() . ') AS u ORDER BY u.scheduled_date, u.resident_id LIMIT '
             . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->pdo->query($sql)->fetchAll();
    }
}
