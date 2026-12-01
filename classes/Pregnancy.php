<?php
// ============================================================
// File: classes/Pregnancy.php
// Pregnancy records and prenatal visits (Module 4, pregnancy part).
// ============================================================

class Pregnancy
{
    public function __construct(private PDO $pdo)
    {
    }

    // Completed weeks of pregnancy on a given day (default: today)
    public static function weeks_since(string $lmp_date, ?string $on_date = null): int
    {
        $start = new DateTime($lmp_date);
        $end   = new DateTime($on_date ?? 'today');
        if ($end < $start) {
            return 0;
        }
        return intdiv($start->diff($end)->days, 7);
    }

    // Usual estimate: 280 days after the last menstrual period
    public static function default_edd(string $lmp_date): string
    {
        return date('Y-m-d', strtotime($lmp_date . ' +280 days'));
    }

    // ---------- Listing ----------

    private function build_filters(string $q, string $status, string $risk): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if (in_array($status, ['ongoing', 'delivered', 'closed'], true)) {
            $where[] = 'p.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($risk, ['normal', 'high'], true)) {
            $where[] = 'p.risk_level = :risk';
            $params[':risk'] = $risk;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_pregnancies(string $q, string $status, string $risk): int
    {
        [$where, $params] = $this->build_filters($q, $status, $risk);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM pregnancy_records p JOIN residents r ON r.id = p.resident_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_pregnancies(string $q, string $status, string $risk, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $status, $risk);
        $sql = "SELECT p.id, p.lmp_date, p.expected_delivery_date, p.risk_level, p.status, p.gravida, p.para,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date,
                       (SELECT COUNT(*) FROM prenatal_visits v WHERE v.pregnancy_id = p.id AND v.status = 'completed') AS completed_visits,
                       (SELECT MIN(v.scheduled_date) FROM prenatal_visits v WHERE v.pregnancy_id = p.id AND v.status = 'scheduled') AS next_visit
                FROM pregnancy_records p
                JOIN residents r ON r.id = p.resident_id"
             . $where
             . " ORDER BY (p.status = 'ongoing') DESC, p.expected_delivery_date
                 LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- One pregnancy ----------

    public function find(int $id): array|false
    {
        $sql = 'SELECT p.*, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date, r.is_active AS resident_active,
                       u.full_name AS created_by_name
                FROM pregnancy_records p
                JOIN residents r ON r.id = p.resident_id
                JOIN users u ON u.id = p.created_by
                WHERE p.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function ongoing_for_resident(int $resident_id): array|false
    {
        $stmt = $this->pdo->prepare("SELECT id FROM pregnancy_records WHERE resident_id = :id AND status = 'ongoing' LIMIT 1");
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetch();
    }

    public function visits(int $pregnancy_id): array
    {
        $sql = 'SELECT v.*, u.full_name AS recorded_by_name
                FROM prenatal_visits v LEFT JOIN users u ON u.id = v.recorded_by
                WHERE v.pregnancy_id = :id
                ORDER BY v.scheduled_date DESC, v.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $pregnancy_id]);
        return $stmt->fetchAll();
    }

    public function find_visit(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM prenatal_visits WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ---------- Validation ----------

    public function validate_pregnancy(bool $is_edit): array
    {
        $errors = [];
        $d = [
            'lmp_date'               => post_value('lmp_date'),
            'expected_delivery_date' => post_value('expected_delivery_date'),
            'gravida'                => post_value('gravida'),
            'para'                   => post_value('para'),
            'risk_level'             => post_value('risk_level') ?: 'normal',
            'notes'                  => post_value('notes'),
            'status'                 => $is_edit ? post_value('status') : 'ongoing',
            'delivery_date'          => $is_edit ? post_value('delivery_date') : '',
            'outcome_notes'          => $is_edit ? post_value('outcome_notes') : '',
        ];

        $lmp_ok = is_valid_date($d['lmp_date']);
        if (!$lmp_ok) {
            $errors[] = 'Please enter a valid date for the last menstrual period (LMP).';
        } elseif ($d['lmp_date'] > date('Y-m-d')) {
            $errors[] = 'The LMP date cannot be in the future.';
            $lmp_ok = false;
        } elseif (!$is_edit && $d['lmp_date'] < date('Y-m-d', strtotime('-330 days'))) {
            $errors[] = 'The LMP date is more than 330 days ago. Please check it.';
            $lmp_ok = false;
        }

        if ($lmp_ok) {
            if ($d['expected_delivery_date'] === '') {
                $d['expected_delivery_date'] = self::default_edd($d['lmp_date']);
            } elseif (!is_valid_date($d['expected_delivery_date'])
                      || $d['expected_delivery_date'] <= $d['lmp_date']
                      || $d['expected_delivery_date'] > date('Y-m-d', strtotime($d['lmp_date'] . ' +310 days'))) {
                $errors[] = 'The expected delivery date must be after the LMP and within 310 days of it.';
            }
        }

        $gravida = filter_var($d['gravida'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
        $para    = filter_var($d['para'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 20]]);
        if ($gravida === false) {
            $errors[] = 'Gravida (number of pregnancies, including this one) must be a number from 1 to 20.';
        }
        if ($para === false) {
            $errors[] = 'Para (number of births) must be a number from 0 to 20.';
        }
        if ($gravida !== false && $para !== false && $para > $gravida) {
            $errors[] = 'Para cannot be higher than gravida.';
        }
        if (!in_array($d['risk_level'], ['normal', 'high'], true)) {
            $errors[] = 'Please choose a valid risk level.';
        }
        if (mb_strlen($d['notes']) > 2000) {
            $errors[] = 'Notes must be 2000 characters or less.';
        }

        if ($is_edit) {
            if (!in_array($d['status'], ['ongoing', 'delivered', 'closed'], true)) {
                $errors[] = 'Please choose a valid status.';
            }
            if ($d['status'] === 'delivered') {
                if (!is_valid_date($d['delivery_date']) || $d['delivery_date'] > date('Y-m-d')
                    || ($lmp_ok && $d['delivery_date'] < $d['lmp_date'])) {
                    $errors[] = 'Please enter a valid delivery date (not in the future, not before the LMP).';
                }
            } else {
                $d['delivery_date'] = '';
            }
            if (mb_strlen($d['outcome_notes']) > 255) {
                $errors[] = 'Outcome notes must be 255 characters or less.';
            }
        }
        return [$d, $errors];
    }

    // Visit form. A visit is "completed" when a visit date is filled in.
    public function validate_visit(array $pregnancy): array
    {
        $errors = [];
        $d = [
            'scheduled_date' => post_value('scheduled_date'),
            'visit_date'     => post_value('visit_date'),
            'blood_pressure' => post_value('blood_pressure'),
            'weight_kg'      => post_value('weight_kg'),
            'notes'          => post_value('notes'),
            'gestational_weeks' => null,
        ];
        $limit = date('Y-m-d', strtotime($pregnancy['expected_delivery_date'] . ' +30 days'));

        if (!is_valid_date($d['scheduled_date'])) {
            $errors[] = 'Please enter a valid scheduled date.';
        } elseif ($d['scheduled_date'] < $pregnancy['lmp_date'] || $d['scheduled_date'] > $limit) {
            $errors[] = 'The scheduled date must be between the LMP and about a month after the expected delivery date.';
        }

        if ($d['visit_date'] !== '') {
            if (!is_valid_date($d['visit_date']) || $d['visit_date'] > date('Y-m-d') || $d['visit_date'] < $pregnancy['lmp_date']) {
                $errors[] = 'The visit date must be a valid date that is not in the future and not before the LMP.';
            } else {
                $d['gestational_weeks'] = self::weeks_since($pregnancy['lmp_date'], $d['visit_date']);
            }
        } elseif ($d['blood_pressure'] !== '' || $d['weight_kg'] !== '' || $d['notes'] !== '') {
            $errors[] = 'Enter the visit date to record the results of the visit.';
        }

        if ($d['blood_pressure'] !== '' && !preg_match('/^\d{2,3}\/\d{2,3}$/', $d['blood_pressure'])) {
            $errors[] = 'Blood pressure must look like 110/70.';
        }
        if ($d['weight_kg'] !== '') {
            $w = filter_var($d['weight_kg'], FILTER_VALIDATE_FLOAT);
            if ($w === false || $w < 20 || $w > 300) {
                $errors[] = 'Weight must be a number between 20 and 300 kg.';
            }
        }
        if (mb_strlen($d['notes']) > 2000) {
            $errors[] = 'Notes must be 2000 characters or less.';
        }
        return [$d, $errors];
    }

    // ---------- Saving ----------

    private function or_null(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }

    public function create(int $resident_id, array $d, int $user_id): int
    {
        $sql = 'INSERT INTO pregnancy_records
                    (resident_id, lmp_date, expected_delivery_date, gravida, para, risk_level, notes, created_by)
                VALUES
                    (:resident_id, :lmp_date, :edd, :gravida, :para, :risk_level, :notes, :created_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':resident_id' => $resident_id,
            ':lmp_date'    => $d['lmp_date'],
            ':edd'         => $d['expected_delivery_date'],
            ':gravida'     => (int) $d['gravida'],
            ':para'        => (int) $d['para'],
            ':risk_level'  => $d['risk_level'],
            ':notes'       => $this->or_null($d['notes']),
            ':created_by'  => $user_id,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $d): void
    {
        $sql = 'UPDATE pregnancy_records SET lmp_date = :lmp_date, expected_delivery_date = :edd, gravida = :gravida,
                       para = :para, risk_level = :risk_level, status = :status, delivery_date = :delivery_date,
                       outcome_notes = :outcome_notes, notes = :notes
                WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':lmp_date'      => $d['lmp_date'],
            ':edd'           => $d['expected_delivery_date'],
            ':gravida'       => (int) $d['gravida'],
            ':para'          => (int) $d['para'],
            ':risk_level'    => $d['risk_level'],
            ':status'        => $d['status'],
            ':delivery_date' => $this->or_null($d['delivery_date']),
            ':outcome_notes' => $this->or_null($d['outcome_notes']),
            ':notes'         => $this->or_null($d['notes']),
            ':id'            => $id,
        ]);
    }

    public function create_visit(int $pregnancy_id, array $d, int $user_id): int
    {
        $completed = $d['visit_date'] !== '';
        $sql = 'INSERT INTO prenatal_visits
                    (pregnancy_id, scheduled_date, visit_date, gestational_weeks, blood_pressure, weight_kg, notes, status, recorded_by)
                VALUES
                    (:pregnancy_id, :scheduled_date, :visit_date, :weeks, :bp, :weight, :notes, :status, :recorded_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':pregnancy_id'   => $pregnancy_id,
            ':scheduled_date' => $d['scheduled_date'],
            ':visit_date'     => $this->or_null($d['visit_date']),
            ':weeks'          => $d['gestational_weeks'],
            ':bp'             => $this->or_null($d['blood_pressure']),
            ':weight'         => $this->or_null($d['weight_kg']),
            ':notes'          => $this->or_null($d['notes']),
            ':status'         => $completed ? 'completed' : 'scheduled',
            ':recorded_by'    => $completed ? $user_id : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // Only scheduled or completed visits can be edited
    public function update_visit(int $id, array $d, int $user_id): bool
    {
        $completed = $d['visit_date'] !== '';
        $sql = "UPDATE prenatal_visits SET scheduled_date = :scheduled_date, visit_date = :visit_date,
                       gestational_weeks = :weeks, blood_pressure = :bp, weight_kg = :weight, notes = :notes,
                       status = :status, recorded_by = :recorded_by
                WHERE id = :id AND status IN ('scheduled', 'completed')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':scheduled_date' => $d['scheduled_date'],
            ':visit_date'     => $this->or_null($d['visit_date']),
            ':weeks'          => $d['gestational_weeks'],
            ':bp'             => $this->or_null($d['blood_pressure']),
            ':weight'         => $this->or_null($d['weight_kg']),
            ':notes'          => $this->or_null($d['notes']),
            ':status'         => $completed ? 'completed' : 'scheduled',
            ':recorded_by'    => $completed ? $user_id : null,
            ':id'             => $id,
        ]);
        return $stmt->rowCount() === 1;
    }

    // A scheduled visit can be marked missed or cancelled
    public function set_visit_status(int $id, string $status): bool
    {
        if (!in_array($status, ['missed', 'cancelled'], true)) {
            return false;
        }
        $stmt = $this->pdo->prepare("UPDATE prenatal_visits SET status = :status WHERE id = :id AND status = 'scheduled'");
        $stmt->execute([':status' => $status, ':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
