<?php
// ============================================================
// File: classes/Medicine.php
// Medicines, batches (with expiry dates) and the stock transaction history.
//
// Rules this class enforces:
//   - Stock is kept per BATCH. A medicine's stock = the sum of its unexpired batches.
//   - Stock can never go below zero (checked in PHP, in an atomic UPDATE, and by a CHECK in the database).
//   - Every change of stock is saved TOGETHER with a history row in one database transaction.
//   - History rows are only ever added, never edited or deleted.
//   - Expired medicine cannot be distributed.
// RuntimeException messages are safe to show to the user.
// ============================================================

class Medicine
{
    public const TYPES = ['stock_in' => 'Stock in', 'distribution' => 'Distribution', 'stock_out' => 'Stock out'];

    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Stock list ----------

    private function stock_query(string $q, string $status, bool $low_only): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(m.name LIKE :q1 OR m.generic_name LIKE :q2)';
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($status === 'active') {
            $where[] = 'm.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'm.is_active = 0';
        }

        $sql = 'SELECT m.id, m.name, m.generic_name, m.form, m.unit, m.reorder_level, m.is_active,
                       COALESCE(SUM(CASE WHEN b.expiry_date >= CURDATE() THEN b.quantity_on_hand ELSE 0 END), 0) AS available,
                       COALESCE(SUM(CASE WHEN b.expiry_date < CURDATE() THEN b.quantity_on_hand ELSE 0 END), 0) AS expired_qty,
                       MIN(CASE WHEN b.expiry_date >= CURDATE() AND b.quantity_on_hand > 0 THEN b.expiry_date END) AS nearest_expiry
                FROM medicines m
                LEFT JOIN medicine_batches b ON b.medicine_id = m.id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' GROUP BY m.id, m.name, m.generic_name, m.form, m.unit, m.reorder_level, m.is_active'
             . ($low_only ? ' HAVING available <= m.reorder_level' : '');
        return [$sql, $params];
    }

    public function count_medicines(string $q, string $status, bool $low_only): int
    {
        [$sql, $params] = $this->stock_query($q, $status, $low_only);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM (' . $sql . ') AS t');
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_medicines(string $q, string $status, bool $low_only, int $limit, int $offset): array
    {
        [$sql, $params] = $this->stock_query($q, $status, $low_only);
        $stmt = $this->pdo->prepare($sql . ' ORDER BY m.name LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Active medicines with stock at or below the reorder level (unexpired stock only)
    public function low_stock_list(int $limit = 50): array
    {
        [$sql, $params] = $this->stock_query('', 'active', true);
        $stmt = $this->pdo->prepare($sql . ' ORDER BY m.name LIMIT ' . (int) $limit);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function low_stock_count(): int
    {
        return $this->count_medicines('', 'active', true);
    }

    // Batches that still have stock and expire within $days days
    public function near_expiry_list(int $days, int $limit = 50): array
    {
        $sql = 'SELECT b.id, b.batch_no, b.expiry_date, b.quantity_on_hand, m.id AS medicine_id, m.name, m.unit
                FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
                WHERE b.quantity_on_hand > 0 AND b.expiry_date >= CURDATE()
                  AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . (int) $days . ' DAY)
                ORDER BY b.expiry_date LIMIT ' . (int) $limit;
        return $this->pdo->query($sql)->fetchAll();
    }

    // Batches that are already expired but still have stock (should be removed with "Stock out")
    public function expired_list(int $limit = 50): array
    {
        $sql = 'SELECT b.id, b.batch_no, b.expiry_date, b.quantity_on_hand, m.id AS medicine_id, m.name, m.unit
                FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
                WHERE b.quantity_on_hand > 0 AND b.expiry_date < CURDATE()
                ORDER BY b.expiry_date LIMIT ' . (int) $limit;
        return $this->pdo->query($sql)->fetchAll();
    }

    // ---------- One medicine ----------

    public function find(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medicines WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function active_list(): array
    {
        return $this->pdo->query('SELECT id, name FROM medicines WHERE is_active = 1 ORDER BY name')->fetchAll();
    }

    public function name_exists(string $name, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM medicines WHERE name = :name AND id <> :id');
        $stmt->execute([':name' => $name, ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function validate_medicine(): array
    {
        $errors = [];
        $d = [
            'name'          => post_value('name'),
            'generic_name'  => post_value('generic_name'),
            'form'          => post_value('form'),
            'unit'          => post_value('unit') ?: 'pcs',
            'reorder_level' => post_value('reorder_level') === '' ? '0' : post_value('reorder_level'),
        ];
        $name_length = mb_strlen($d['name']);
        if ($name_length < 2 || $name_length > 100) {
            $errors[] = 'Medicine name is required (2 to 100 characters).';
        }
        if (mb_strlen($d['generic_name']) > 100) {
            $errors[] = 'Generic name must be 100 characters or less.';
        }
        if (mb_strlen($d['form']) > 30) {
            $errors[] = 'Form must be 30 characters or less.';
        }
        if (mb_strlen($d['unit']) > 20) {
            $errors[] = 'Unit must be 20 characters or less.';
        }
        if (filter_var($d['reorder_level'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) === false) {
            $errors[] = 'The low-stock level must be a whole number from 0 to 1,000,000.';
        }
        return [$d, $errors];
    }

    public function create_medicine(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO medicines (name, generic_name, form, unit, reorder_level)
             VALUES (:name, :generic_name, :form, :unit, :reorder_level)'
        );
        $stmt->execute($this->medicine_params($d));
        return (int) $this->pdo->lastInsertId();
    }

    public function update_medicine(int $id, array $d): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE medicines SET name = :name, generic_name = :generic_name, form = :form,
                    unit = :unit, reorder_level = :reorder_level WHERE id = :id'
        );
        $stmt->execute(array_merge($this->medicine_params($d), [':id' => $id]));
    }

    private function medicine_params(array $d): array
    {
        return [
            ':name'          => $d['name'],
            ':generic_name'  => $d['generic_name'] !== '' ? $d['generic_name'] : null,
            ':form'          => $d['form'] !== '' ? $d['form'] : null,
            ':unit'          => $d['unit'],
            ':reorder_level' => (int) $d['reorder_level'],
        ];
    }

    public function set_active(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE medicines SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }

    // ---------- Batches ----------

    public function batches(int $medicine_id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medicine_batches WHERE medicine_id = :id ORDER BY expiry_date, id');
        $stmt->execute([':id' => $medicine_id]);
        return $stmt->fetchAll();
    }

    // Batches that can be given to residents: stock left, not expired, medicine active (earliest expiry first)
    public function distributable_batches(int $medicine_id = 0): array
    {
        $sql = 'SELECT b.id, b.batch_no, b.expiry_date, b.quantity_on_hand, m.id AS medicine_id, m.name, m.unit
                FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
                WHERE b.quantity_on_hand > 0 AND b.expiry_date >= CURDATE() AND m.is_active = 1'
             . ($medicine_id > 0 ? ' AND m.id = :mid' : '')
             . ' ORDER BY m.name, b.expiry_date';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($medicine_id > 0 ? [':mid' => $medicine_id] : []);
        return $stmt->fetchAll();
    }

    // Every batch with stock, even expired (for removing damaged or expired stock)
    public function removable_batches(int $medicine_id = 0): array
    {
        $sql = 'SELECT b.id, b.batch_no, b.expiry_date, b.quantity_on_hand, m.id AS medicine_id, m.name, m.unit
                FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
                WHERE b.quantity_on_hand > 0'
             . ($medicine_id > 0 ? ' AND m.id = :mid' : '')
             . ' ORDER BY m.name, b.expiry_date';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($medicine_id > 0 ? [':mid' => $medicine_id] : []);
        return $stmt->fetchAll();
    }

    // ---------- Changing stock (always in a transaction) ----------

    public function stock_in(int $medicine_id, string $batch_no, string $expiry_date, int $quantity, string $remarks, int $user_id): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, expiry_date FROM medicine_batches WHERE medicine_id = :mid AND batch_no = :batch_no FOR UPDATE'
            );
            $stmt->execute([':mid' => $medicine_id, ':batch_no' => $batch_no]);
            $batch = $stmt->fetch();

            if ($batch) {
                if ($batch['expiry_date'] !== $expiry_date) {
                    throw new RuntimeException('That batch number already exists with a different expiry date. Check the batch number and the date.');
                }
                $stmt = $this->pdo->prepare('UPDATE medicine_batches SET quantity_on_hand = quantity_on_hand + :qty WHERE id = :id');
                $stmt->execute([':qty' => $quantity, ':id' => $batch['id']]);
                $batch_id = (int) $batch['id'];
            } else {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO medicine_batches (medicine_id, batch_no, expiry_date, quantity_on_hand)
                     VALUES (:mid, :batch_no, :expiry, :qty)'
                );
                $stmt->execute([':mid' => $medicine_id, ':batch_no' => $batch_no, ':expiry' => $expiry_date, ':qty' => $quantity]);
                $batch_id = (int) $this->pdo->lastInsertId();
            }

            $this->write_history($batch_id, 'stock_in', $quantity, null, $remarks, $user_id);
            $this->pdo->commit();
            return $batch_id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // $type is 'distribution' (to a resident) or 'stock_out' (damaged, expired, other removal)
    public function remove_stock(int $batch_id, int $quantity, string $type, ?int $resident_id, string $remarks, int $user_id): void
    {
        if (!in_array($type, ['distribution', 'stock_out'], true)) {
            throw new RuntimeException('Invalid transaction type.');
        }
        $this->pdo->beginTransaction();
        try {
            // Lock the batch row so two people cannot take the same stock at the same time
            $stmt = $this->pdo->prepare(
                'SELECT b.quantity_on_hand, b.expiry_date, m.is_active
                 FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
                 WHERE b.id = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $batch_id]);
            $batch = $stmt->fetch();

            if (!$batch) {
                throw new RuntimeException('That batch does not exist.');
            }
            if ($type === 'distribution' && $batch['expiry_date'] < date('Y-m-d')) {
                throw new RuntimeException('This batch has expired and cannot be given to residents. Use "Stock out" to remove it.');
            }
            if ($type === 'distribution' && !$batch['is_active']) {
                throw new RuntimeException('This medicine is inactive and cannot be distributed.');
            }
            if ($quantity > (int) $batch['quantity_on_hand']) {
                throw new RuntimeException('Not enough stock in this batch. Available: ' . (int) $batch['quantity_on_hand'] . '.');
            }

            // Atomic: the WHERE part makes sure the stock can never go negative
            $stmt = $this->pdo->prepare(
                'UPDATE medicine_batches SET quantity_on_hand = quantity_on_hand - :qty
                 WHERE id = :id AND quantity_on_hand >= :qty_check'
            );
            $stmt->execute([':qty' => $quantity, ':id' => $batch_id, ':qty_check' => $quantity]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Not enough stock in this batch.');
            }

            $this->write_history($batch_id, $type, $quantity, $resident_id, $remarks, $user_id);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // Adds one row to the history, with the batch balance AFTER the change
    private function write_history(int $batch_id, string $type, int $quantity, ?int $resident_id, string $remarks, int $user_id): void
    {
        $stmt = $this->pdo->prepare('SELECT quantity_on_hand FROM medicine_batches WHERE id = :id');
        $stmt->execute([':id' => $batch_id]);
        $balance = (int) $stmt->fetchColumn();

        $stmt = $this->pdo->prepare(
            'INSERT INTO medicine_transactions (batch_id, transaction_type, quantity, balance_after, resident_id, remarks, performed_by)
             VALUES (:batch_id, :type, :qty, :balance, :resident_id, :remarks, :user_id)'
        );
        $stmt->execute([
            ':batch_id'    => $batch_id,
            ':type'        => $type,
            ':qty'         => $quantity,
            ':balance'     => $balance,
            ':resident_id' => $resident_id,
            ':remarks'     => $remarks !== '' ? $remarks : null,
            ':user_id'     => $user_id,
        ]);
    }

    // ---------- History ----------

    private function history_filters(int $medicine_id, string $type, string $date_from, string $date_to, string $q): array
    {
        $where  = [];
        $params = [];
        if ($medicine_id > 0) {
            $where[] = 'm.id = :medicine_id';
            $params[':medicine_id'] = $medicine_id;
        }
        if (array_key_exists($type, self::TYPES)) {
            $where[] = 't.transaction_type = :type';
            $params[':type'] = $type;
        }
        if (is_valid_date($date_from)) {
            $where[] = 't.created_at >= :date_from';
            $params[':date_from'] = $date_from;
        }
        if (is_valid_date($date_to)) {
            $where[] = 't.created_at < :date_to_next';
            $params[':date_to_next'] = date('Y-m-d', strtotime($date_to . ' +1 day'));
        }
        if ($q !== '') {
            $where[] = "(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1 OR r.resident_no LIKE :q2 OR b.batch_no LIKE :q3)";
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    private const HISTORY_FROM = ' FROM medicine_transactions t
                JOIN medicine_batches b ON b.id = t.batch_id
                JOIN medicines m ON m.id = b.medicine_id
                LEFT JOIN residents r ON r.id = t.resident_id
                JOIN users u ON u.id = t.performed_by';

    public function count_history(int $medicine_id, string $type, string $date_from, string $date_to, string $q): int
    {
        [$where, $params] = $this->history_filters($medicine_id, $type, $date_from, $date_to, $q);
        $stmt = $this->pdo->prepare('SELECT COUNT(*)' . self::HISTORY_FROM . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_history(int $medicine_id, string $type, string $date_from, string $date_to, string $q, int $limit, int $offset): array
    {
        [$where, $params] = $this->history_filters($medicine_id, $type, $date_from, $date_to, $q);
        $sql = 'SELECT t.id, t.transaction_type, t.quantity, t.balance_after, t.remarks, t.created_at,
                       m.id AS medicine_id, m.name AS medicine_name, m.unit, b.batch_no, b.expiry_date,
                       r.id AS resident_id, r.resident_no, r.first_name, r.middle_name, r.last_name,
                       u.full_name AS performed_by_name'
             . self::HISTORY_FROM . $where
             . ' ORDER BY t.created_at DESC, t.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
