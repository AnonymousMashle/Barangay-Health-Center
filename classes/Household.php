<?php
// ============================================================
// File: classes/Household.php
// All database work for households. Prepared statements everywhere.
// ============================================================

class Household
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Searching ----------

    private function build_filters(string $q, string $purok, string $status): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[] = '(h.household_no LIKE :q1 OR h.address LIKE :q2)';
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if ($purok !== '') {
            $where[] = 'h.purok = :purok';
            $params[':purok'] = $purok;
        }
        if ($status === 'active') {
            $where[] = 'h.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'h.is_active = 0';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_households(string $q, string $purok, string $status): int
    {
        [$where, $params] = $this->build_filters($q, $purok, $status);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM households h' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_households(string $q, string $purok, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $purok, $status);
        // $limit and $offset are forced to whole numbers, so they are safe in the query
        $sql = 'SELECT h.*,
                       (SELECT COUNT(*) FROM residents r WHERE r.household_id = h.id AND r.is_active = 1) AS member_count
                FROM households h' . $where . '
                ORDER BY h.household_no
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- Single household ----------

    public function find(int $id): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM households WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // Active households for drop-down lists
    public function active_list(): array
    {
        return $this->pdo->query('SELECT id, household_no, purok, address FROM households WHERE is_active = 1 ORDER BY household_no')->fetchAll();
    }

    public function purok_list(): array
    {
        return $this->pdo->query("SELECT DISTINCT purok FROM households WHERE purok IS NOT NULL AND purok <> '' ORDER BY purok")
                         ->fetchAll(PDO::FETCH_COLUMN);
    }

    public function members(int $household_id): array
    {
        $sql = 'SELECT id, resident_no, first_name, middle_name, last_name, birth_date, sex, relationship_to_head, is_active
                FROM residents WHERE household_id = :id
                ORDER BY is_active DESC, birth_date';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $household_id]);
        return $stmt->fetchAll();
    }

    public function count_active_members(int $household_id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM residents WHERE household_id = :id AND is_active = 1');
        $stmt->execute([':id' => $household_id]);
        return (int) $stmt->fetchColumn();
    }

    // ---------- Changing households ----------

    // Next number like HH-0004. Must run inside a transaction (FOR UPDATE locks the row).
    private function next_household_no(): string
    {
        $last = $this->pdo->query('SELECT household_no FROM households ORDER BY household_no DESC LIMIT 1 FOR UPDATE')->fetchColumn();
        $number = $last ? (int) substr($last, 3) : 0;
        return 'HH-' . str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    public function create(string $purok, string $address, string $remarks, int $user_id): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO households (household_no, purok, address, remarks, created_by)
                 VALUES (:household_no, :purok, :address, :remarks, :created_by)'
            );
            $stmt->execute([
                ':household_no' => $this->next_household_no(),
                ':purok'        => $purok !== '' ? $purok : null,
                ':address'      => $address,
                ':remarks'      => $remarks !== '' ? $remarks : null,
                ':created_by'   => $user_id,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, string $purok, string $address, string $remarks): void
    {
        $stmt = $this->pdo->prepare('UPDATE households SET purok = :purok, address = :address, remarks = :remarks WHERE id = :id');
        $stmt->execute([
            ':purok'   => $purok !== '' ? $purok : null,
            ':address' => $address,
            ':remarks' => $remarks !== '' ? $remarks : null,
            ':id'      => $id,
        ]);
    }

    public function set_active(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE households SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }
}
