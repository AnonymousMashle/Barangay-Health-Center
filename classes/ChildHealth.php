<?php
// ============================================================
// File: classes/ChildHealth.php
// Child health records and child health visits (Module 4, child part).
// ============================================================

class ChildHealth
{
    public const NUTRITION = [
        'not_assessed'         => 'Not assessed',
        'normal'               => 'Normal',
        'underweight'          => 'Underweight',
        'severely_underweight' => 'Severely underweight',
        'overweight'           => 'Overweight',
        'stunted'              => 'Stunted',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Listing ----------

    private function build_filters(string $q, string $status): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if (in_array($status, ['active', 'closed'], true)) {
            $where[] = 'c.status = :status';
            $params[':status'] = $status;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_children(string $q, string $status): int
    {
        [$where, $params] = $this->build_filters($q, $status);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM child_health_records c JOIN residents r ON r.id = c.resident_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_children(string $q, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $status);
        $latest = "FROM child_health_visits v WHERE v.child_record_id = c.id AND v.status = 'completed'
                   ORDER BY v.visit_date DESC, v.id DESC LIMIT 1";
        $sql = "SELECT c.id, c.status, r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date,
                       m.first_name AS mother_first, m.last_name AS mother_last,
                       (SELECT v.visit_date $latest) AS last_visit,
                       (SELECT v.weight_kg $latest) AS last_weight,
                       (SELECT v.nutrition_status $latest) AS last_nutrition,
                       (SELECT MIN(v.scheduled_date) FROM child_health_visits v WHERE v.child_record_id = c.id AND v.status = 'scheduled') AS next_visit
                FROM child_health_records c
                JOIN residents r ON r.id = c.resident_id
                LEFT JOIN residents m ON m.id = c.mother_resident_id"
             . $where
             . ' ORDER BY (c.status = \'active\') DESC, r.birth_date DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- One child ----------

    public function find(int $id): array|false
    {
        $sql = 'SELECT c.*, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date, r.sex,
                       r.household_id, r.is_active AS resident_active,
                       m.id AS mother_id, m.first_name AS mother_first, m.last_name AS mother_last, m.resident_no AS mother_no,
                       u.full_name AS created_by_name
                FROM child_health_records c
                JOIN residents r ON r.id = c.resident_id
                LEFT JOIN residents m ON m.id = c.mother_resident_id
                JOIN users u ON u.id = c.created_by
                WHERE c.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function find_by_resident(int $resident_id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT id FROM child_health_records WHERE resident_id = :id');
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetch();
    }

    // Possible mothers = adult female residents of the same household
    public function mother_candidates(?int $household_id, int $exclude_resident_id): array
    {
        if ($household_id === null) {
            return [];
        }
        $sql = "SELECT id, resident_no, first_name, middle_name, last_name FROM residents
                WHERE household_id = :hid AND sex = 'Female' AND is_active = 1 AND id <> :rid
                  AND birth_date <= DATE_SUB(CURDATE(), INTERVAL 12 YEAR)
                ORDER BY first_name";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':hid' => $household_id, ':rid' => $exclude_resident_id]);
        return $stmt->fetchAll();
    }

    public function visits(int $child_record_id): array
    {
        $sql = 'SELECT v.*, u.full_name AS recorded_by_name
                FROM child_health_visits v LEFT JOIN users u ON u.id = v.recorded_by
                WHERE v.child_record_id = :id
                ORDER BY v.scheduled_date DESC, v.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $child_record_id]);
        return $stmt->fetchAll();
    }

    public function find_visit(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM child_health_visits WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ---------- Validation ----------

    public function validate_child(array $mother_candidates): array
    {
        $errors = [];
        $d = [
            'mother_resident_id' => post_value('mother_resident_id'),
            'birth_weight_kg'    => post_value('birth_weight_kg'),
            'birth_length_cm'    => post_value('birth_length_cm'),
            'status'             => post_value('status') ?: 'active',
            'notes'              => post_value('notes'),
        ];

        if ($d['mother_resident_id'] !== '') {
            $allowed = array_map('intval', array_column($mother_candidates, 'id'));
            if (!in_array((int) $d['mother_resident_id'], $allowed, true)) {
                $errors[] = 'Please choose the mother from the list.';
            }
        }
        if ($d['birth_weight_kg'] !== '') {
            $w = filter_var($d['birth_weight_kg'], FILTER_VALIDATE_FLOAT);
            if ($w === false || $w < 0.3 || $w > 10) {
                $errors[] = 'Birth weight must be a number between 0.3 and 10 kg.';
            }
        }
        if ($d['birth_length_cm'] !== '') {
            $l = filter_var($d['birth_length_cm'], FILTER_VALIDATE_FLOAT);
            if ($l === false || $l < 20 || $l > 70) {
                $errors[] = 'Birth length must be a number between 20 and 70 cm.';
            }
        }
        if (!in_array($d['status'], ['active', 'closed'], true)) {
            $errors[] = 'Please choose a valid status.';
        }
        if (mb_strlen($d['notes']) > 2000) {
            $errors[] = 'Notes must be 2000 characters or less.';
        }
        return [$d, $errors];
    }

    public function validate_visit(string $birth_date): array
    {
        $errors = [];
        $d = [
            'scheduled_date'    => post_value('scheduled_date'),
            'visit_date'        => post_value('visit_date'),
            'weight_kg'         => post_value('weight_kg'),
            'height_cm'         => post_value('height_cm'),
            'nutrition_status'  => post_value('nutrition_status') ?: 'not_assessed',
            'development_notes' => post_value('development_notes'),
        ];

        if (!is_valid_date($d['scheduled_date']) || $d['scheduled_date'] < $birth_date) {
            $errors[] = 'Please enter a valid scheduled date (not before the child was born).';
        }
        if ($d['visit_date'] !== '') {
            if (!is_valid_date($d['visit_date']) || $d['visit_date'] > date('Y-m-d') || $d['visit_date'] < $birth_date) {
                $errors[] = 'The visit date must be a valid date that is not in the future and not before the birth date.';
            }
        } elseif ($d['weight_kg'] !== '' || $d['height_cm'] !== '' || $d['development_notes'] !== '' || $d['nutrition_status'] !== 'not_assessed') {
            $errors[] = 'Enter the visit date to record the results of the visit.';
        }
        if ($d['weight_kg'] !== '') {
            $w = filter_var($d['weight_kg'], FILTER_VALIDATE_FLOAT);
            if ($w === false || $w < 0.3 || $w > 60) {
                $errors[] = 'Weight must be a number between 0.3 and 60 kg.';
            }
        }
        if ($d['height_cm'] !== '') {
            $h = filter_var($d['height_cm'], FILTER_VALIDATE_FLOAT);
            if ($h === false || $h < 20 || $h > 160) {
                $errors[] = 'Height must be a number between 20 and 160 cm.';
            }
        }
        if (!array_key_exists($d['nutrition_status'], self::NUTRITION)) {
            $errors[] = 'Please choose a valid nutrition status.';
        }
        if (mb_strlen($d['development_notes']) > 2000) {
            $errors[] = 'Development notes must be 2000 characters or less.';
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
        $sql = 'INSERT INTO child_health_records
                    (resident_id, mother_resident_id, birth_weight_kg, birth_length_cm, notes, created_by)
                VALUES (:resident_id, :mother, :bw, :bl, :notes, :created_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':resident_id' => $resident_id,
            ':mother'      => $d['mother_resident_id'] !== '' ? (int) $d['mother_resident_id'] : null,
            ':bw'          => $this->or_null($d['birth_weight_kg']),
            ':bl'          => $this->or_null($d['birth_length_cm']),
            ':notes'       => $this->or_null($d['notes']),
            ':created_by'  => $user_id,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $d): void
    {
        $sql = 'UPDATE child_health_records SET mother_resident_id = :mother, birth_weight_kg = :bw,
                       birth_length_cm = :bl, status = :status, notes = :notes
                WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':mother' => $d['mother_resident_id'] !== '' ? (int) $d['mother_resident_id'] : null,
            ':bw'     => $this->or_null($d['birth_weight_kg']),
            ':bl'     => $this->or_null($d['birth_length_cm']),
            ':status' => $d['status'],
            ':notes'  => $this->or_null($d['notes']),
            ':id'     => $id,
        ]);
    }

    public function create_visit(int $child_record_id, array $d, int $user_id): int
    {
        $completed = $d['visit_date'] !== '';
        $sql = 'INSERT INTO child_health_visits
                    (child_record_id, scheduled_date, visit_date, weight_kg, height_cm, nutrition_status,
                     development_notes, status, recorded_by)
                VALUES
                    (:child, :scheduled, :visit_date, :weight, :height, :nutrition, :notes, :status, :recorded_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':child'       => $child_record_id,
            ':scheduled'   => $d['scheduled_date'],
            ':visit_date'  => $this->or_null($d['visit_date']),
            ':weight'      => $this->or_null($d['weight_kg']),
            ':height'      => $this->or_null($d['height_cm']),
            ':nutrition'   => $d['nutrition_status'],
            ':notes'       => $this->or_null($d['development_notes']),
            ':status'      => $completed ? 'completed' : 'scheduled',
            ':recorded_by' => $completed ? $user_id : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update_visit(int $id, array $d, int $user_id): bool
    {
        $completed = $d['visit_date'] !== '';
        $sql = "UPDATE child_health_visits SET scheduled_date = :scheduled, visit_date = :visit_date, weight_kg = :weight,
                       height_cm = :height, nutrition_status = :nutrition, development_notes = :notes,
                       status = :status, recorded_by = :recorded_by
                WHERE id = :id AND status IN ('scheduled', 'completed')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':scheduled'   => $d['scheduled_date'],
            ':visit_date'  => $this->or_null($d['visit_date']),
            ':weight'      => $this->or_null($d['weight_kg']),
            ':height'      => $this->or_null($d['height_cm']),
            ':nutrition'   => $d['nutrition_status'],
            ':notes'       => $this->or_null($d['development_notes']),
            ':status'      => $completed ? 'completed' : 'scheduled',
            ':recorded_by' => $completed ? $user_id : null,
            ':id'          => $id,
        ]);
        return $stmt->rowCount() === 1;
    }

    public function set_visit_status(int $id, string $status): bool
    {
        if (!in_array($status, ['missed', 'cancelled'], true)) {
            return false;
        }
        $stmt = $this->pdo->prepare("UPDATE child_health_visits SET status = :status WHERE id = :id AND status = 'scheduled'");
        $stmt->execute([':status' => $status, ':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
