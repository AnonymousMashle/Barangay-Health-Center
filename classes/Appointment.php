<?php
// ============================================================
// File: classes/Appointment.php
// Appointments: requests, approval, rescheduling, completion, cancellation.
//
// Scheduling rules (all checked on the SERVER):
//   - Clinic days: Monday to Friday. Hours: 8:00-12:00 and 13:00-16:00.
//   - Time slots are as long as the setting "appointment_slot_minutes" (default 30).
//   - A resident asks for a date from tomorrow up to 60 days ahead.
//   - Only APPROVED appointments fill a slot. A slot holds at most
//     "appointment_slot_capacity" approved appointments (default 1).
//   - A resident cannot have two pending/approved appointments at the same date and time,
//     and cannot have more than 3 pending requests at once.
// RuntimeException messages are safe to show to the user.
// ============================================================

class Appointment
{
    public const SERVICES = [
        'consultation'  => 'Consultation',
        'vaccination'   => 'Vaccination',
        'prenatal'      => 'Prenatal checkup',
        'child_checkup' => 'Child health checkup',
        'other'         => 'Other',
    ];
    public const STATUSES = [
        'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected',
        'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];
    public const STATUS_COLORS = [
        'pending' => 'warning text-dark', 'approved' => 'success', 'rejected' => 'danger',
        'completed' => 'primary', 'cancelled' => 'secondary',
    ];
    public const MAX_PENDING_PER_RESIDENT = 3;

    public function __construct(private PDO $pdo)
    {
    }

    public static function status_badge(string $status): string
    {
        $color = self::STATUS_COLORS[$status] ?? 'secondary';
        return '<span class="badge bg-' . $color . '">' . e(self::STATUSES[$status] ?? ucfirst($status)) . '</span>';
    }

    // ---------- Time slots ----------

    public function slot_minutes(): int
    {
        return max(10, (int) get_setting($this->pdo, 'appointment_slot_minutes', '30'));
    }

    public function capacity(): int
    {
        return max(1, (int) get_setting($this->pdo, 'appointment_slot_capacity', '1'));
    }

    // List of start times like ['08:00', '08:30', ...]
    public function slot_times(): array
    {
        $step  = $this->slot_minutes() * 60;
        $slots = [];
        foreach ([['08:00', '12:00'], ['13:00', '16:00']] as [$start, $end]) {
            $t    = strtotime('1970-01-01 ' . $start);
            $stop = strtotime('1970-01-01 ' . $end);
            while ($t + $step <= $stop) {
                $slots[] = date('H:i', $t);
                $t += $step;
            }
        }
        return $slots;
    }

    public static function is_weekday(string $date): bool
    {
        return (int) date('N', strtotime($date)) <= 5;
    }

    // Checks a date and time against the scheduling rules. $who is 'resident' or 'staff'.
    // Returns a list of problems (empty = OK).
    public function check_schedule(string $date, string $time, string $who): array
    {
        $errors = [];
        $today  = date('Y-m-d');
        $first  = $who === 'resident' ? date('Y-m-d', strtotime('+1 day')) : $today;
        $last   = date('Y-m-d', strtotime($who === 'resident' ? '+60 days' : '+90 days'));

        if (!is_valid_date($date)) {
            return ['Please choose a valid date.'];
        }
        if ($date < $first) {
            $errors[] = $who === 'resident'
                ? 'Appointments can be requested from tomorrow onward. For today, please visit the health center.'
                : 'The appointment date cannot be in the past.';
        } elseif ($date > $last) {
            $errors[] = 'The appointment date is too far ahead. The latest allowed date is ' . format_date($last) . '.';
        }
        if (!self::is_weekday($date)) {
            $errors[] = 'The health center is open Monday to Friday only.';
        }
        if (!in_array($time, $this->slot_times(), true)) {
            $errors[] = 'Please choose one of the available times (8:00 AM to 12:00 PM and 1:00 PM to 4:00 PM).';
        } elseif ($date === $today && $time <= date('H:i')) {
            $errors[] = 'That time has already passed today.';
        }
        return $errors;
    }

    // How many APPROVED appointments each time slot has on a date. Example: ['08:00' => 1]
    public function slot_counts(string $date): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT TIME_FORMAT(scheduled_time, '%H:%i') AS t, COUNT(*) AS c
             FROM appointments WHERE scheduled_date = :d AND status = 'approved' GROUP BY t"
        );
        $stmt->execute([':d' => $date]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['t']] = (int) $row['c'];
        }
        return $counts;
    }

    public function slot_is_full(string $date, string $time, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM appointments
             WHERE scheduled_date = :d AND scheduled_time = :t AND status = 'approved' AND id <> :id"
        );
        $stmt->execute([':d' => $date, ':t' => $time . ':00', ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() >= $this->capacity();
    }

    // The resident already has a pending/approved appointment at this exact date and time
    public function resident_has_conflict(int $resident_id, string $date, string $time, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM appointments
             WHERE resident_id = :rid AND scheduled_date = :d AND scheduled_time = :t
               AND status IN ('pending', 'approved') AND id <> :id"
        );
        $stmt->execute([':rid' => $resident_id, ':d' => $date, ':t' => $time . ':00', ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function pending_count_for_resident(int $resident_id): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM appointments WHERE resident_id = :rid AND status = 'pending'");
        $stmt->execute([':rid' => $resident_id]);
        return (int) $stmt->fetchColumn();
    }

    // ---------- Listing ----------

    private function build_filters(string $q, string $status, string $service, string $date_from, string $date_to): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if (array_key_exists($status, self::STATUSES)) {
            $where[] = 'a.status = :status';
            $params[':status'] = $status;
        }
        if (array_key_exists($service, self::SERVICES)) {
            $where[] = 'a.service_type = :service';
            $params[':service'] = $service;
        }
        if (is_valid_date($date_from)) {
            $where[] = 'a.scheduled_date >= :date_from';
            $params[':date_from'] = $date_from;
        }
        if (is_valid_date($date_to)) {
            $where[] = 'a.scheduled_date <= :date_to';
            $params[':date_to'] = $date_to;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_appointments(string $q, string $status, string $service, string $date_from, string $date_to): int
    {
        [$where, $params] = $this->build_filters($q, $status, $service, $date_from, $date_to);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM appointments a JOIN residents r ON r.id = a.resident_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_appointments(string $q, string $status, string $service, string $date_from, string $date_to, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $status, $service, $date_from, $date_to);
        // open requests are listed soonest first; finished ones newest first
        $order = in_array($status, ['pending', 'approved'], true)
            ? 'a.scheduled_date, a.scheduled_time, a.id'
            : 'a.scheduled_date DESC, a.scheduled_time DESC, a.id DESC';
        $sql = 'SELECT a.id, a.service_type, a.reason, a.status, a.scheduled_date, a.scheduled_time,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name
                FROM appointments a JOIN residents r ON r.id = a.resident_id'
             . $where . ' ORDER BY ' . $order . ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // The resident's own appointments. The resident id always comes from the session.
    public function count_for_resident(int $resident_id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM appointments WHERE resident_id = :rid');
        $stmt->execute([':rid' => $resident_id]);
        return (int) $stmt->fetchColumn();
    }

    public function list_for_resident(int $resident_id, int $limit, int $offset): array
    {
        $sql = 'SELECT id, service_type, reason, status, scheduled_date, scheduled_time, staff_remarks
                FROM appointments WHERE resident_id = :rid
                ORDER BY scheduled_date DESC, scheduled_time DESC, id DESC
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':rid' => $resident_id]);
        return $stmt->fetchAll();
    }

    public function count_with_status(string $status): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM appointments WHERE status = :status');
        $stmt->execute([':status' => $status]);
        return (int) $stmt->fetchColumn();
    }

    public function count_approved_today(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'approved' AND scheduled_date = CURDATE()")->fetchColumn();
    }

    public function find(int $id): array|false
    {
        $sql = 'SELECT a.*, r.resident_no, r.first_name, r.middle_name, r.last_name, r.contact_number, r.is_active AS resident_active,
                       rq.full_name AS requested_by_name, hd.full_name AS handled_by_name
                FROM appointments a
                JOIN residents r ON r.id = a.resident_id
                JOIN users rq ON rq.id = a.requested_by
                LEFT JOIN users hd ON hd.id = a.handled_by
                WHERE a.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // ---------- Creating ----------

    // A resident's request (status pending). The caller has already checked the schedule rules.
    public function create_request(int $resident_id, string $service, string $reason, string $date, string $time, int $user_id): int
    {
        $this->pdo->beginTransaction();
        try {
            if ($this->pending_count_for_resident($resident_id) >= self::MAX_PENDING_PER_RESIDENT) {
                throw new RuntimeException('You already have ' . self::MAX_PENDING_PER_RESIDENT . ' pending requests. Please wait for the health center to answer them, or cancel one.');
            }
            if ($this->resident_has_conflict($resident_id, $date, $time)) {
                throw new RuntimeException('You already have an appointment request at that date and time.');
            }
            if ($this->slot_is_full($date, $time)) {
                throw new RuntimeException('That time is already full. Please choose another time.');
            }
            $id = $this->insert($resident_id, $service, $reason, $date, $time, 'pending', $user_id, null);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // Staff booking for a walk-in or phone request: approved right away
    public function create_booked(int $resident_id, string $service, string $reason, string $date, string $time, int $user_id): int
    {
        $this->pdo->beginTransaction();
        try {
            if ($this->resident_has_conflict($resident_id, $date, $time)) {
                throw new RuntimeException('This resident already has an appointment at that date and time.');
            }
            if ($this->slot_is_full($date, $time)) {
                throw new RuntimeException('That time is already full. Please choose another time.');
            }
            $id = $this->insert($resident_id, $service, $reason, $date, $time, 'approved', $user_id, $user_id);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function insert(int $resident_id, string $service, string $reason, string $date, string $time, string $status, int $requested_by, ?int $handled_by): int
    {
        $sql = 'INSERT INTO appointments
                    (resident_id, service_type, reason, requested_date, requested_time, scheduled_date, scheduled_time,
                     status, requested_by, handled_by, handled_at)
                VALUES
                    (:rid, :service, :reason, :req_date, :req_time, :sch_date, :sch_time,
                     :status, :requested_by, :handled_by, :handled_at)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':rid'          => $resident_id,
            ':service'      => $service,
            ':reason'       => $reason !== '' ? $reason : null,
            ':req_date'     => $date,
            ':req_time'     => $time . ':00',
            ':sch_date'     => $date,
            ':sch_time'     => $time . ':00',
            ':status'       => $status,
            ':requested_by' => $requested_by,
            ':handled_by'   => $handled_by,
            ':handled_at'   => $handled_by !== null ? date('Y-m-d H:i:s') : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // ---------- Staff decisions (each runs in a transaction and locks the row) ----------

    private function lock_row(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM appointments WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('That appointment does not exist.');
        }
        return $row;
    }

    // Approve a pending request, optionally at a different date/time
    public function approve(int $id, string $date, string $time, string $remarks, int $user_id): void
    {
        $this->change($id, ['pending'], 'approved', $date, $time, $remarks, $user_id, true);
    }

    // Move an approved appointment to another date/time
    public function reschedule(int $id, string $date, string $time, string $remarks, int $user_id): void
    {
        $this->change($id, ['approved'], 'approved', $date, $time, $remarks, $user_id, true);
    }

    public function reject(int $id, string $reason, int $user_id): void
    {
        $this->change($id, ['pending'], 'rejected', null, null, $reason, $user_id, false);
    }

    public function complete(int $id, string $remarks, int $user_id): void
    {
        $this->change($id, ['approved'], 'completed', null, null, $remarks, $user_id, false);
    }

    // Staff cancel (pending or approved)
    public function cancel(int $id, string $reason, int $user_id): void
    {
        $this->change($id, ['pending', 'approved'], 'cancelled', null, null, $reason, $user_id, false);
    }

    private function change(int $id, array $allowed_from, string $new_status, ?string $date, ?string $time, string $remarks, int $user_id, bool $check_slot): void
    {
        $this->pdo->beginTransaction();
        try {
            $row = $this->lock_row($id);
            if (!in_array($row['status'], $allowed_from, true)) {
                throw new RuntimeException('This appointment is ' . $row['status'] . ' and cannot be changed that way.');
            }
            if ($new_status === 'completed' && $row['scheduled_date'] > date('Y-m-d')) {
                throw new RuntimeException('An appointment can be marked completed only on or after its date.');
            }

            $new_date = $date ?? $row['scheduled_date'];
            $new_time = $time ?? substr($row['scheduled_time'], 0, 5);

            if ($check_slot) {
                if ($this->slot_is_full($new_date, $new_time, $id)) {
                    throw new RuntimeException('That time slot is already full. Please choose another time.');
                }
                if ($this->resident_has_conflict((int) $row['resident_id'], $new_date, $new_time, $id)) {
                    throw new RuntimeException('The resident already has another appointment at that date and time.');
                }
            }

            $stmt = $this->pdo->prepare(
                'UPDATE appointments SET status = :status, scheduled_date = :d, scheduled_time = :t,
                        staff_remarks = :remarks, handled_by = :user, handled_at = NOW()
                 WHERE id = :id'
            );
            $stmt->execute([
                ':status'  => $new_status,
                ':d'       => $new_date,
                ':t'       => $new_time . ':00',
                ':remarks' => $remarks !== '' ? $remarks : null,
                ':user'    => $user_id,
                ':id'      => $id,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // A resident cancels THEIR OWN appointment. The WHERE part makes sure it belongs to them.
    public function cancel_by_resident(int $id, int $resident_id): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE appointments SET status = 'cancelled', staff_remarks = 'Cancelled by the resident', handled_at = NOW()
             WHERE id = :id AND resident_id = :rid AND status IN ('pending', 'approved') AND scheduled_date >= CURDATE()"
        );
        $stmt->execute([':id' => $id, ':rid' => $resident_id]);
        return $stmt->rowCount() === 1;
    }
}
