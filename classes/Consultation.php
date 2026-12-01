<?php
// ============================================================
// File: classes/Consultation.php
// All database work for consultations, plus the form validation.
// Consultations are never deleted: a wrong record is VOIDED with a reason.
// ============================================================

class Consultation
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Searching ----------

    private function build_filters(string $q, string $date_from, string $date_to, string $status): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1
                         OR CONCAT_WS(' ', r.first_name, r.last_name) LIKE :q2
                         OR r.resident_no LIKE :q3
                         OR c.chief_complaint LIKE :q4)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }
        if (is_valid_date($date_from)) {
            $where[] = 'c.consultation_date >= :date_from';
            $params[':date_from'] = $date_from;
        }
        if (is_valid_date($date_to)) {
            $where[] = 'c.consultation_date <= :date_to';
            $params[':date_to'] = $date_to;
        }
        if (in_array($status, ['active', 'voided'], true)) {
            $where[] = 'c.status = :status';
            $params[':status'] = $status;
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_consultations(string $q, string $date_from, string $date_to, string $status): int
    {
        [$where, $params] = $this->build_filters($q, $date_from, $date_to, $status);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM consultations c JOIN residents r ON r.id = c.resident_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_consultations(string $q, string $date_from, string $date_to, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $date_from, $date_to, $status);
        // $limit and $offset are forced to whole numbers, so they are safe in the query
        $sql = 'SELECT c.id, c.consultation_date, c.chief_complaint, c.status, c.assessment,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name,
                       cu.full_name AS created_by_name
                FROM consultations c
                JOIN residents r ON r.id = c.resident_id
                JOIN users cu ON cu.id = c.created_by'
             . $where
             . ' ORDER BY c.consultation_date DESC, c.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- One consultation / one resident's history ----------

    public function find(int $id): array|false
    {
        $sql = 'SELECT c.*, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date,
                       cu.full_name AS created_by_name, uu.full_name AS updated_by_name
                FROM consultations c
                JOIN residents r ON r.id = c.resident_id
                JOIN users cu ON cu.id = c.created_by
                LEFT JOIN users uu ON uu.id = c.updated_by
                WHERE c.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // For staff: includes voided records (shown with a label)
    public function history_for_resident(int $resident_id, int $limit = 5): array
    {
        $sql = 'SELECT c.id, c.consultation_date, c.chief_complaint, c.status, cu.full_name AS created_by_name
                FROM consultations c JOIN users cu ON cu.id = c.created_by
                WHERE c.resident_id = :id
                ORDER BY c.consultation_date DESC, c.id DESC
                LIMIT ' . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetchAll();
    }

    // For the resident portal: only active records that staff marked "visible to patient"
    public function visible_for_resident(int $resident_id): array
    {
        $sql = "SELECT c.consultation_date, c.chief_complaint, c.symptoms, c.assessment, c.treatment, c.follow_up_date
                FROM consultations c
                WHERE c.resident_id = :id AND c.status = 'active' AND c.visible_to_patient = 1
                ORDER BY c.consultation_date DESC, c.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetchAll();
    }

    // ---------- Validation ----------

    // Reads the consultation form. Only people allowed to update clinical records
    // ($can_clinical) can set assessment, treatment, follow-up and visibility.
    public function validate_form(bool $can_clinical, string $birth_date): array
    {
        $errors = [];
        $d = [
            'consultation_date' => post_value('consultation_date'),
            'chief_complaint'   => post_value('chief_complaint'),
            'symptoms'          => post_value('symptoms'),
            'blood_pressure'    => post_value('blood_pressure'),
            'temperature_c'     => post_value('temperature_c'),
            'pulse_rate'        => post_value('pulse_rate'),
            'weight_kg'         => post_value('weight_kg'),
            'assessment'        => '',
            'treatment'         => '',
            'follow_up_date'    => '',
            'visible_to_patient' => 0,
        ];
        if ($can_clinical) {
            $d['assessment']         = post_value('assessment');
            $d['treatment']          = post_value('treatment');
            $d['follow_up_date']     = post_value('follow_up_date');
            $d['visible_to_patient'] = post_value('visible_to_patient') === '1' ? 1 : 0;
        }

        if (!is_valid_date($d['consultation_date'])) {
            $errors[] = 'Please enter a valid consultation date.';
        } elseif ($d['consultation_date'] > date('Y-m-d')) {
            $errors[] = 'The consultation date cannot be in the future.';
        } elseif ($d['consultation_date'] < $birth_date) {
            $errors[] = 'The consultation date cannot be before the resident was born.';
        }

        $complaint_length = mb_strlen($d['chief_complaint']);
        if ($complaint_length < 2 || $complaint_length > 255) {
            $errors[] = 'The main complaint is required (2 to 255 characters).';
        }
        if (mb_strlen($d['symptoms']) > 2000) {
            $errors[] = 'Symptoms must be 2000 characters or less.';
        }
        if ($d['blood_pressure'] !== '' && !preg_match('/^\d{2,3}\/\d{2,3}$/', $d['blood_pressure'])) {
            $errors[] = 'Blood pressure must look like 120/80.';
        }
        if ($d['temperature_c'] !== '') {
            $t = filter_var($d['temperature_c'], FILTER_VALIDATE_FLOAT);
            if ($t === false || $t < 30 || $t > 45) {
                $errors[] = 'Temperature must be a number between 30 and 45 °C.';
            }
        }
        if ($d['pulse_rate'] !== '' && filter_var($d['pulse_rate'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 20, 'max_range' => 250]]) === false) {
            $errors[] = 'Pulse rate must be a whole number between 20 and 250.';
        }
        if ($d['weight_kg'] !== '') {
            $w = filter_var($d['weight_kg'], FILTER_VALIDATE_FLOAT);
            if ($w === false || $w < 0.5 || $w > 400) {
                $errors[] = 'Weight must be a number between 0.5 and 400 kg.';
            }
        }
        if (mb_strlen($d['assessment']) > 4000) {
            $errors[] = 'Assessment must be 4000 characters or less.';
        }
        if (mb_strlen($d['treatment']) > 4000) {
            $errors[] = 'Treatment must be 4000 characters or less.';
        }
        if ($d['follow_up_date'] !== '') {
            if (!is_valid_date($d['follow_up_date'])) {
                $errors[] = 'Please enter a valid follow-up date.';
            } elseif (is_valid_date($d['consultation_date']) && $d['follow_up_date'] < $d['consultation_date']) {
                $errors[] = 'The follow-up date cannot be before the consultation date.';
            }
        }

        return [$d, $errors];
    }

    // ---------- Saving ----------

    private function or_null(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }

    private function bind_values(array $d): array
    {
        return [
            ':consultation_date' => $d['consultation_date'],
            ':chief_complaint'   => $d['chief_complaint'],
            ':symptoms'          => $this->or_null($d['symptoms']),
            ':blood_pressure'    => $this->or_null($d['blood_pressure']),
            ':temperature_c'     => $this->or_null($d['temperature_c']),
            ':pulse_rate'        => $this->or_null($d['pulse_rate']),
            ':weight_kg'         => $this->or_null($d['weight_kg']),
            ':assessment'        => $this->or_null($d['assessment']),
            ':treatment'         => $this->or_null($d['treatment']),
            ':follow_up_date'    => $this->or_null($d['follow_up_date']),
            ':visible'           => (int) $d['visible_to_patient'],
        ];
    }

    public function create(int $resident_id, array $d, int $user_id): int
    {
        $sql = 'INSERT INTO consultations
                    (resident_id, consultation_date, chief_complaint, symptoms, blood_pressure, temperature_c,
                     pulse_rate, weight_kg, assessment, treatment, follow_up_date, visible_to_patient, created_by)
                VALUES
                    (:resident_id, :consultation_date, :chief_complaint, :symptoms, :blood_pressure, :temperature_c,
                     :pulse_rate, :weight_kg, :assessment, :treatment, :follow_up_date, :visible, :created_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($this->bind_values($d), [':resident_id' => $resident_id, ':created_by' => $user_id]));
        return (int) $this->pdo->lastInsertId();
    }

    // Only active consultations can be updated
    public function update(int $id, array $d, int $user_id): bool
    {
        $sql = "UPDATE consultations SET
                    consultation_date = :consultation_date, chief_complaint = :chief_complaint, symptoms = :symptoms,
                    blood_pressure = :blood_pressure, temperature_c = :temperature_c, pulse_rate = :pulse_rate,
                    weight_kg = :weight_kg, assessment = :assessment, treatment = :treatment,
                    follow_up_date = :follow_up_date, visible_to_patient = :visible, updated_by = :updated_by
                WHERE id = :id AND status = 'active'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($this->bind_values($d), [':updated_by' => $user_id, ':id' => $id]));
        return $stmt->rowCount() === 1;
    }

    // "Delete" = void with a reason. The record stays in the database.
    public function void(int $id, string $reason, int $user_id): bool
    {
        $sql = "UPDATE consultations SET status = 'voided', void_reason = :reason, updated_by = :updated_by
                WHERE id = :id AND status = 'active'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':reason' => $reason, ':updated_by' => $user_id, ':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
