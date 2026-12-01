<?php
// ============================================================
// File: classes/Vaccination.php
// Vaccine types and vaccination records.
//   - A series is COMPLETE when the highest dose given reaches the vaccine's total_doses.
//   - A series is OVERDUE when it is not complete and the next due date has passed.
// Wrong records are VOIDED (kept in the database), never deleted.
// ============================================================

class Vaccination
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Vaccine types ----------

    public function types(bool $active_only = true): array
    {
        $sql = 'SELECT * FROM vaccine_types' . ($active_only ? ' WHERE is_active = 1' : '') . ' ORDER BY name';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function find_type(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM vaccine_types WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function type_name_exists(string $name, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM vaccine_types WHERE name = :name AND id <> :id');
        $stmt->execute([':name' => $name, ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create_type(string $name, string $description, int $total_doses, ?int $interval_days): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO vaccine_types (name, description, total_doses, interval_days)
             VALUES (:name, :description, :total_doses, :interval_days)'
        );
        $stmt->execute([
            ':name'          => $name,
            ':description'   => $description !== '' ? $description : null,
            ':total_doses'   => $total_doses,
            ':interval_days' => $interval_days,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update_type(int $id, string $name, string $description, int $total_doses, ?int $interval_days): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE vaccine_types SET name = :name, description = :description,
                    total_doses = :total_doses, interval_days = :interval_days
             WHERE id = :id'
        );
        $stmt->execute([
            ':name'          => $name,
            ':description'   => $description !== '' ? $description : null,
            ':total_doses'   => $total_doses,
            ':interval_days' => $interval_days,
            ':id'            => $id,
        ]);
    }

    public function set_type_active(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE vaccine_types SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }

    // ---------- One resident ----------

    // All records of a resident (valid and voided), newest first
    public function records_for_resident(int $resident_id): array
    {
        $sql = 'SELECT vr.*, vt.name AS vaccine_name, vt.total_doses, u.full_name AS administered_by_name
                FROM vaccination_records vr
                JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                JOIN users u ON u.id = vr.administered_by
                WHERE vr.resident_id = :id
                ORDER BY vr.date_given DESC, vr.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetchAll();
    }

    // One line per vaccine: how many doses, complete or overdue, next due date
    public function progress_for_resident(int $resident_id): array
    {
        $sql = "SELECT vr.vaccine_type_id, vt.name, vt.total_doses, vr.dose_number, vr.date_given, vr.next_due_date
                FROM vaccination_records vr
                JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                WHERE vr.resident_id = :id AND vr.status = 'valid'
                ORDER BY vt.name, vr.dose_number";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $resident_id]);

        $progress = [];
        $today    = date('Y-m-d');
        foreach ($stmt->fetchAll() as $row) {
            // rows come ordered by dose, so the last row of each vaccine is its highest dose
            $progress[$row['vaccine_type_id']] = [
                'name'          => $row['name'],
                'total_doses'   => (int) $row['total_doses'],
                'last_dose'     => (int) $row['dose_number'],
                'last_date'     => $row['date_given'],
                'next_due_date' => $row['next_due_date'],
            ];
        }
        foreach ($progress as $key => $item) {
            $progress[$key]['complete'] = $item['last_dose'] >= $item['total_doses'];
            $progress[$key]['overdue']  = !$progress[$key]['complete']
                && $item['next_due_date'] !== null && $item['next_due_date'] < $today;
        }
        return array_values($progress);
    }

    public function last_dose(int $resident_id, int $vaccine_type_id): int
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(MAX(dose_number), 0) FROM vaccination_records
                                     WHERE resident_id = :rid AND vaccine_type_id = :vid AND status = 'valid'");
        $stmt->execute([':rid' => $resident_id, ':vid' => $vaccine_type_id]);
        return (int) $stmt->fetchColumn();
    }

    public function dose_exists(int $resident_id, int $vaccine_type_id, int $dose_number): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM vaccination_records
                                     WHERE resident_id = :rid AND vaccine_type_id = :vid AND dose_number = :dose AND status = 'valid'");
        $stmt->execute([':rid' => $resident_id, ':vid' => $vaccine_type_id, ':dose' => $dose_number]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // Date of the next dose = date given + the vaccine's interval (empty when no interval)
    public static function suggest_next_due(string $date_given, ?int $interval_days): string
    {
        if ($interval_days === null || !is_valid_date($date_given)) {
            return '';
        }
        return date('Y-m-d', strtotime($date_given . ' +' . (int) $interval_days . ' days'));
    }

    // ---------- One record ----------

    public function find_record(int $id): array|false
    {
        $sql = 'SELECT vr.*, vt.name AS vaccine_name, vt.total_doses,
                       r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date,
                       u.full_name AS administered_by_name
                FROM vaccination_records vr
                JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                JOIN residents r ON r.id = vr.resident_id
                JOIN users u ON u.id = vr.administered_by
                WHERE vr.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ---------- Validation ----------

    // Checks the "record a dose" form. $type is the vaccine type row.
    public function validate_record(array $type, string $birth_date, bool $is_new): array
    {
        $errors = [];
        $d = [
            'dose_number'   => post_value('dose_number'),
            'date_given'    => post_value('date_given'),
            'next_due_date' => post_value('next_due_date'),
            'batch_lot_no'  => post_value('batch_lot_no'),
            'remarks'       => post_value('remarks'),
        ];

        if ($is_new) {
            $dose = filter_var($d['dose_number'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => (int) $type['total_doses']]]);
            if ($dose === false) {
                $errors[] = 'Dose number must be a whole number from 1 to ' . (int) $type['total_doses'] . '.';
            }
        }

        if (!is_valid_date($d['date_given'])) {
            $errors[] = 'Please enter a valid date when the vaccine was given.';
        } elseif ($d['date_given'] > date('Y-m-d')) {
            $errors[] = 'The vaccination date cannot be in the future.';
        } elseif ($d['date_given'] < $birth_date) {
            $errors[] = 'The vaccination date cannot be before the resident was born.';
        }

        if ($d['next_due_date'] !== '') {
            if (!is_valid_date($d['next_due_date'])) {
                $errors[] = 'Please enter a valid date for the next dose.';
            } elseif (is_valid_date($d['date_given']) && $d['next_due_date'] <= $d['date_given']) {
                $errors[] = 'The next dose must be scheduled after the date given.';
            }
        }
        if (mb_strlen($d['batch_lot_no']) > 50) {
            $errors[] = 'Batch / lot number must be 50 characters or less.';
        }
        if (mb_strlen($d['remarks']) > 255) {
            $errors[] = 'Remarks must be 255 characters or less.';
        }
        return [$d, $errors];
    }

    // ---------- Saving ----------

    private function or_null(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }

    public function create_record(int $resident_id, int $vaccine_type_id, array $d, bool $is_final_dose, int $user_id): int
    {
        $sql = 'INSERT INTO vaccination_records
                    (resident_id, vaccine_type_id, dose_number, date_given, next_due_date, batch_lot_no, administered_by, remarks)
                VALUES
                    (:resident_id, :vaccine_type_id, :dose_number, :date_given, :next_due_date, :batch_lot_no, :administered_by, :remarks)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':resident_id'     => $resident_id,
            ':vaccine_type_id' => $vaccine_type_id,
            ':dose_number'     => (int) $d['dose_number'],
            // the last dose of a series has no "next dose"
            ':next_due_date'   => $is_final_dose ? null : $this->or_null($d['next_due_date']),
            ':date_given'      => $d['date_given'],
            ':batch_lot_no'    => $this->or_null($d['batch_lot_no']),
            ':administered_by' => $user_id,
            ':remarks'         => $this->or_null($d['remarks']),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update_record(int $id, array $d, bool $is_final_dose): bool
    {
        $sql = "UPDATE vaccination_records SET date_given = :date_given, next_due_date = :next_due_date,
                       batch_lot_no = :batch_lot_no, remarks = :remarks
                WHERE id = :id AND status = 'valid'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':date_given'    => $d['date_given'],
            ':next_due_date' => $is_final_dose ? null : $this->or_null($d['next_due_date']),
            ':batch_lot_no'  => $this->or_null($d['batch_lot_no']),
            ':remarks'       => $this->or_null($d['remarks']),
            ':id'            => $id,
        ]);
        return $stmt->rowCount() === 1;
    }

    // "Delete" = void with a reason (the reason is written at the start of the remarks)
    public function void_record(int $id, string $reason): bool
    {
        $sql = "UPDATE vaccination_records SET status = 'voided', remarks = :remarks
                WHERE id = :id AND status = 'valid'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':remarks' => 'VOIDED: ' . $reason, ':id' => $id]);
        return $stmt->rowCount() === 1;
    }

    // ---------- Lists for the staff pages ----------

    // Overdue / upcoming = residents whose LATEST dose of an unfinished series has a next due date
    // that has passed (overdue) or falls in the next 30 days (upcoming).
    private function due_from_where(string $mode, string $q): array
    {
        $params = [];
        $sql = " FROM vaccination_records vr
                 JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                 JOIN residents r ON r.id = vr.resident_id
                 LEFT JOIN households h ON h.id = r.household_id
                 WHERE vr.status = 'valid' AND r.is_active = 1
                   AND vr.dose_number = (SELECT MAX(v2.dose_number) FROM vaccination_records v2
                                         WHERE v2.resident_id = vr.resident_id
                                           AND v2.vaccine_type_id = vr.vaccine_type_id
                                           AND v2.status = 'valid')
                   AND vr.dose_number < vt.total_doses
                   AND vr.next_due_date IS NOT NULL";

        if ($mode === 'upcoming') {
            $sql .= ' AND vr.next_due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
        } else {
            $sql .= ' AND vr.next_due_date < CURDATE()';
        }
        if ($q !== '') {
            $sql .= " AND (CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        return [$sql, $params];
    }

    public function count_due(string $mode, string $q): int
    {
        [$from, $params] = $this->due_from_where($mode, $q);
        $stmt = $this->pdo->prepare('SELECT COUNT(*)' . $from);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function due_list(string $mode, string $q, int $limit, int $offset): array
    {
        [$from, $params] = $this->due_from_where($mode, $q);
        $sql = 'SELECT r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name, r.contact_number,
                       h.purok, vt.name AS vaccine_name, vr.dose_number, vt.total_doses, vr.next_due_date'
             . $from
             . ' ORDER BY vr.next_due_date, r.last_name LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // All records, with search and filters
    private function record_filters(string $q, int $vaccine_id, string $date_from, string $date_to): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($vaccine_id > 0) {
            $where[] = 'vr.vaccine_type_id = :vaccine_id';
            $params[':vaccine_id'] = $vaccine_id;
        }
        if (is_valid_date($date_from)) {
            $where[] = 'vr.date_given >= :date_from';
            $params[':date_from'] = $date_from;
        }
        if (is_valid_date($date_to)) {
            $where[] = 'vr.date_given <= :date_to';
            $params[':date_to'] = $date_to;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_records(string $q, int $vaccine_id, string $date_from, string $date_to): int
    {
        [$where, $params] = $this->record_filters($q, $vaccine_id, $date_from, $date_to);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM vaccination_records vr JOIN residents r ON r.id = vr.resident_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_records(string $q, int $vaccine_id, string $date_from, string $date_to, int $limit, int $offset): array
    {
        [$where, $params] = $this->record_filters($q, $vaccine_id, $date_from, $date_to);
        $sql = 'SELECT vr.id, vr.dose_number, vr.date_given, vr.next_due_date, vr.status,
                       vt.name AS vaccine_name, vt.total_doses,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name
                FROM vaccination_records vr
                JOIN vaccine_types vt ON vt.id = vr.vaccine_type_id
                JOIN residents r ON r.id = vr.resident_id'
             . $where
             . ' ORDER BY vr.date_given DESC, vr.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
