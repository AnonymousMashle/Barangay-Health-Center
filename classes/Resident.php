<?php
// ============================================================
// File: classes/Resident.php
// All database work for residents and their basic health profile,
// plus the validation rules for the resident forms.
// ============================================================

class Resident
{
    // Allowed values for drop-down lists (also used for validation)
    public const RELATIONSHIPS = ['Head', 'Spouse', 'Child', 'Parent', 'Sibling', 'Relative', 'Other'];
    public const BLOOD_TYPES   = ['Unknown', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function __construct(private PDO $pdo)
    {
    }

    // "Juan Santos Dela Cruz"
    public static function full_name(array $row): string
    {
        return trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    }

    // ---------- Searching and listing ----------

    private function build_filters(string $q, string $sex, string $purok, string $status): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1
                         OR CONCAT_WS(' ', r.first_name, r.last_name) LIKE :q2
                         OR r.resident_no LIKE :q3
                         OR r.contact_number LIKE :q4)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }
        if (in_array($sex, ['Male', 'Female'], true)) {
            $where[] = 'r.sex = :sex';
            $params[':sex'] = $sex;
        }
        if ($purok !== '') {
            $where[] = 'h.purok = :purok';
            $params[':purok'] = $purok;
        }
        if ($status === 'active') {
            $where[] = 'r.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'r.is_active = 0';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_residents(string $q, string $sex, string $purok, string $status): int
    {
        [$where, $params] = $this->build_filters($q, $sex, $purok, $status);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM residents r LEFT JOIN households h ON h.id = r.household_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_residents(string $q, string $sex, string $purok, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $sex, $purok, $status);
        // $limit and $offset are forced to whole numbers, so they are safe in the query
        $sql = 'SELECT r.id, r.resident_no, r.first_name, r.middle_name, r.last_name, r.birth_date, r.sex,
                       r.contact_number, r.is_active, h.household_no, h.purok
                FROM residents r LEFT JOIN households h ON h.id = r.household_id'
             . $where
             . ' ORDER BY r.last_name, r.first_name LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- One resident ----------

    public function find(int $id): array|false
    {
        $sql = 'SELECT r.*, h.household_no, h.purok, h.address AS household_address,
                       cu.full_name AS created_by_name, uu.full_name AS updated_by_name
                FROM residents r
                LEFT JOIN households h ON h.id = r.household_id
                LEFT JOIN users cu ON cu.id = r.created_by
                LEFT JOIN users uu ON uu.id = r.updated_by
                WHERE r.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function find_health_profile(int $resident_id): array|false
    {
        $stmt = $this->pdo->prepare(
            'SELECT hp.*, u.full_name AS updated_by_name
             FROM health_profiles hp LEFT JOIN users u ON u.id = hp.updated_by
             WHERE hp.resident_id = :id'
        );
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetch();
    }

    // Another resident with the same name and birth date?
    public function find_duplicate(string $first_name, string $last_name, string $birth_date, int $exclude_id = 0): array|false
    {
        $sql = 'SELECT id, resident_no FROM residents
                WHERE first_name = :first_name AND last_name = :last_name AND birth_date = :birth_date AND id <> :id
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':first_name' => $first_name, ':last_name' => $last_name, ':birth_date' => $birth_date, ':id' => $exclude_id]);
        return $stmt->fetch();
    }

    public function has_active_account(int $resident_id): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE resident_id = :id AND status = 'active'");
        $stmt->execute([':id' => $resident_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // Registration history: every logged action on this resident (no personal details are in the log text)
    public function history(int $resident_id, int $limit = 20): array
    {
        $sql = "SELECT a.created_at, a.action, a.description, u.full_name
                FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                WHERE a.record_type = 'resident' AND a.record_id = :id
                ORDER BY a.id DESC
                LIMIT " . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $resident_id]);
        return $stmt->fetchAll();
    }

    // ---------- Validation ----------

    // Reads the resident form ($_POST), checks it, and returns [cleaned values, list of errors].
    // $is_new = true on the registration form (it also has the registration date).
    public function validate_form(bool $is_new, ?int $current_household_id = null): array
    {
        $errors = [];

        $d = [
            'first_name'      => preg_replace('/\s+/', ' ', post_value('first_name')),
            'middle_name'     => preg_replace('/\s+/', ' ', post_value('middle_name')),
            'last_name'       => preg_replace('/\s+/', ' ', post_value('last_name')),
            'birth_date'      => post_value('birth_date'),
            'sex'             => post_value('sex'),
            'contact_number'  => preg_replace('/[\s-]/', '', post_value('contact_number')),
            'address'         => post_value('address'),
            'household_id'    => post_value('household_id'),
            'relationship'    => post_value('relationship'),
            'ec_name'         => post_value('ec_name'),
            'ec_number'       => preg_replace('/[\s-]/', '', post_value('ec_number')),
            'ec_relationship' => post_value('ec_relationship'),
            'registration_date' => $is_new ? post_value('registration_date') : '',
        ];

        // Names: letters, spaces, dot, apostrophe and hyphen only
        $name_pattern = '/^[\p{L}][\p{L} .\'\-]{0,59}$/u';
        if (!preg_match($name_pattern, $d['first_name'])) {
            $errors[] = 'First name is required and may contain only letters, spaces, dots, apostrophes and hyphens (up to 60 characters).';
        }
        if ($d['middle_name'] !== '' && !preg_match($name_pattern, $d['middle_name'])) {
            $errors[] = 'Middle name may contain only letters, spaces, dots, apostrophes and hyphens (up to 60 characters).';
        }
        if (!preg_match($name_pattern, $d['last_name'])) {
            $errors[] = 'Last name is required and may contain only letters, spaces, dots, apostrophes and hyphens (up to 60 characters).';
        }

        // Birth date
        if (!is_valid_date($d['birth_date'])) {
            $errors[] = 'Please enter a valid birth date.';
        } elseif ($d['birth_date'] > date('Y-m-d') || $d['birth_date'] < '1900-01-01') {
            $errors[] = 'Birth date cannot be in the future or before 1900.';
        }

        if (!in_array($d['sex'], ['Male', 'Female'], true)) {
            $errors[] = 'Please choose the sex.';
        }

        if ($d['contact_number'] !== '' && !is_valid_phone($d['contact_number'])) {
            $errors[] = 'Contact number must be a Philippine mobile number like 09171234567.';
        }

        $address_length = mb_strlen($d['address']);
        if ($address_length < 1 || $address_length > 255) {
            $errors[] = 'Address is required (up to 255 characters).';
        }

        // Household: empty is allowed. Otherwise it must exist and be active
        // (or be the household the resident already belongs to).
        if ($d['household_id'] !== '') {
            $household_id = (int) $d['household_id'];
            $stmt = $this->pdo->prepare('SELECT is_active FROM households WHERE id = :id');
            $stmt->execute([':id' => $household_id]);
            $is_active = $stmt->fetchColumn();
            if ($is_active === false || ((int) $is_active !== 1 && $household_id !== $current_household_id)) {
                $errors[] = 'Please choose a valid household.';
            }
        }

        if ($d['relationship'] !== '' && !in_array($d['relationship'], self::RELATIONSHIPS, true)) {
            $errors[] = 'Please choose a valid relationship to the household head.';
        }

        // Emergency contact (required)
        $ec_length = mb_strlen($d['ec_name']);
        if ($ec_length < 2 || $ec_length > 100) {
            $errors[] = 'Emergency contact name is required (2 to 100 characters).';
        }
        if (!is_valid_phone($d['ec_number'])) {
            $errors[] = 'Emergency contact number must be a Philippine mobile number like 09171234567.';
        }
        if (mb_strlen($d['ec_relationship']) > 30) {
            $errors[] = 'Emergency contact relationship must be 30 characters or less.';
        }

        // Registration date (only on the registration form)
        if ($is_new) {
            if ($d['registration_date'] === '') {
                $d['registration_date'] = date('Y-m-d');
            }
            if (!is_valid_date($d['registration_date']) || $d['registration_date'] > date('Y-m-d')) {
                $errors[] = 'Registration date must be a valid date that is not in the future.';
            }
        }

        return [$d, $errors];
    }

    // Same idea for the health profile fields
    public function validate_health_profile(): array
    {
        $errors = [];
        $p = [
            'blood_type'         => post_value('blood_type') ?: 'Unknown',
            'height_cm'          => post_value('height_cm'),
            'weight_kg'          => post_value('weight_kg'),
            'allergies'          => post_value('allergies'),
            'chronic_conditions' => post_value('chronic_conditions'),
            'notes'              => post_value('notes'),
        ];

        if (!in_array($p['blood_type'], self::BLOOD_TYPES, true)) {
            $errors[] = 'Please choose a valid blood type.';
        }
        if ($p['height_cm'] !== '') {
            $h = filter_var($p['height_cm'], FILTER_VALIDATE_FLOAT);
            if ($h === false || $h < 20 || $h > 250) {
                $errors[] = 'Height must be a number between 20 and 250 cm.';
            }
        }
        if ($p['weight_kg'] !== '') {
            $w = filter_var($p['weight_kg'], FILTER_VALIDATE_FLOAT);
            if ($w === false || $w < 0.5 || $w > 400) {
                $errors[] = 'Weight must be a number between 0.5 and 400 kg.';
            }
        }
        if (mb_strlen($p['allergies']) > 255) {
            $errors[] = 'Allergies must be 255 characters or less.';
        }
        if (mb_strlen($p['chronic_conditions']) > 255) {
            $errors[] = 'Chronic conditions must be 255 characters or less.';
        }
        if (mb_strlen($p['notes']) > 2000) {
            $errors[] = 'Notes must be 2000 characters or less.';
        }
        return [$p, $errors];
    }

    // ---------- Saving ----------

    private function or_null(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }

    // Next number like R-2026-0009. Must run inside a transaction (FOR UPDATE locks the row).
    private function next_resident_no(): string
    {
        $prefix = 'R-' . date('Y') . '-';
        $stmt = $this->pdo->prepare('SELECT resident_no FROM residents WHERE resident_no LIKE :prefix ORDER BY resident_no DESC LIMIT 1 FOR UPDATE');
        $stmt->execute([':prefix' => $prefix . '%']);
        $last   = $stmt->fetchColumn();
        $number = $last ? (int) substr($last, strlen($prefix)) : 0;
        return $prefix . str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    // Registers a resident AND the first health profile in ONE transaction:
    // if either part fails, nothing is saved.
    public function create(array $d, array $p, int $user_id): array
    {
        $this->pdo->beginTransaction();
        try {
            $resident_no = $this->next_resident_no();

            $sql = 'INSERT INTO residents
                        (resident_no, household_id, relationship_to_head, first_name, middle_name, last_name,
                         birth_date, sex, address, contact_number, emergency_contact_name,
                         emergency_contact_number, emergency_contact_relationship, registration_date, created_by)
                    VALUES
                        (:resident_no, :household_id, :relationship, :first_name, :middle_name, :last_name,
                         :birth_date, :sex, :address, :contact_number, :ec_name,
                         :ec_number, :ec_relationship, :registration_date, :created_by)';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':resident_no'       => $resident_no,
                ':household_id'      => $d['household_id'] !== '' ? (int) $d['household_id'] : null,
                ':relationship'      => $this->or_null($d['relationship']),
                ':first_name'        => $d['first_name'],
                ':middle_name'       => $this->or_null($d['middle_name']),
                ':last_name'         => $d['last_name'],
                ':birth_date'        => $d['birth_date'],
                ':sex'               => $d['sex'],
                ':address'           => $d['address'],
                ':contact_number'    => $this->or_null($d['contact_number']),
                ':ec_name'           => $d['ec_name'],
                ':ec_number'         => $d['ec_number'],
                ':ec_relationship'   => $this->or_null($d['ec_relationship']),
                ':registration_date' => $d['registration_date'],
                ':created_by'        => $user_id,
            ]);
            $id = (int) $this->pdo->lastInsertId();

            $this->write_health_profile($id, $p, $user_id);

            $this->pdo->commit();
            return ['id' => $id, 'resident_no' => $resident_no];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, array $d, int $user_id): void
    {
        $sql = 'UPDATE residents SET
                    household_id = :household_id, relationship_to_head = :relationship,
                    first_name = :first_name, middle_name = :middle_name, last_name = :last_name,
                    birth_date = :birth_date, sex = :sex, address = :address, contact_number = :contact_number,
                    emergency_contact_name = :ec_name, emergency_contact_number = :ec_number,
                    emergency_contact_relationship = :ec_relationship, updated_by = :updated_by
                WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':household_id'    => $d['household_id'] !== '' ? (int) $d['household_id'] : null,
            ':relationship'    => $this->or_null($d['relationship']),
            ':first_name'      => $d['first_name'],
            ':middle_name'     => $this->or_null($d['middle_name']),
            ':last_name'       => $d['last_name'],
            ':birth_date'      => $d['birth_date'],
            ':sex'             => $d['sex'],
            ':address'         => $d['address'],
            ':contact_number'  => $this->or_null($d['contact_number']),
            ':ec_name'         => $d['ec_name'],
            ':ec_number'       => $d['ec_number'],
            ':ec_relationship' => $this->or_null($d['ec_relationship']),
            ':updated_by'      => $user_id,
            ':id'              => $id,
        ]);
    }

    // Inserts the profile, or updates it if the resident already has one
    public function write_health_profile(int $resident_id, array $p, int $user_id): void
    {
        $sql = 'INSERT INTO health_profiles
                    (resident_id, blood_type, height_cm, weight_kg, allergies, chronic_conditions, notes, updated_by)
                VALUES
                    (:resident_id, :blood_type, :height_cm, :weight_kg, :allergies, :conditions, :notes, :updated_by)
                ON DUPLICATE KEY UPDATE
                    blood_type = VALUES(blood_type), height_cm = VALUES(height_cm), weight_kg = VALUES(weight_kg),
                    allergies = VALUES(allergies), chronic_conditions = VALUES(chronic_conditions),
                    notes = VALUES(notes), updated_by = VALUES(updated_by)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':resident_id' => $resident_id,
            ':blood_type'  => $p['blood_type'],
            ':height_cm'   => $this->or_null($p['height_cm']),
            ':weight_kg'   => $this->or_null($p['weight_kg']),
            ':allergies'   => $this->or_null($p['allergies']),
            ':conditions'  => $this->or_null($p['chronic_conditions']),
            ':notes'       => $this->or_null($p['notes']),
            ':updated_by'  => $user_id,
        ]);
    }

    // Residents are deactivated, never deleted, so health history is kept
    public function set_active(int $id, bool $active, int $user_id): void
    {
        $stmt = $this->pdo->prepare('UPDATE residents SET is_active = :active, updated_by = :updated_by WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':updated_by' => $user_id, ':id' => $id]);
    }
}
