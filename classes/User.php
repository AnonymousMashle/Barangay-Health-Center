<?php
// ============================================================
// File: classes/User.php
// All database work for user accounts (same style as the teacher's Student class).
// Every query uses prepared statements. No user input is ever put directly in SQL.
// ============================================================

class User
{
    public function __construct(private PDO $pdo)
    {
    }

    // ---------- Finding users ----------

    public function find_by_username(string $username): array|false
    {
        $sql = 'SELECT u.*, r.name AS role_name, r.label AS role_label
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.username = :username';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':username' => $username]);
        return $stmt->fetch();
    }

    public function find_by_id(int $id): array|false
    {
        $sql = 'SELECT u.*, r.name AS role_name, r.label AS role_label
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // Used on every request to re-check the logged-in user (no password hash here)
    public function find_for_session(int $id): array|false
    {
        $sql = 'SELECT u.id, u.role_id, u.resident_id, u.full_name, u.status, u.must_change_password,
                       r.name AS role_name, r.label AS role_label
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function get_permissions(int $role_id): array
    {
        $sql = 'SELECT p.code FROM role_permissions rp
                JOIN permissions p ON p.id = rp.permission_id
                WHERE rp.role_id = :role_id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':role_id' => $role_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function get_role_id(string $role_name): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM roles WHERE name = :name');
        $stmt->execute([':name' => $role_name]);
        return (int) $stmt->fetchColumn();
    }

    // All roles except 'resident' (resident accounts come from self-registration)
    public function staff_roles(): array
    {
        return $this->pdo->query("SELECT id, name, label FROM roles WHERE name <> 'resident' ORDER BY id")->fetchAll();
    }

    public function all_roles(): array
    {
        return $this->pdo->query('SELECT id, name, label FROM roles ORDER BY id')->fetchAll();
    }

    // ---------- Login bookkeeping ----------

    public function register_failed_login(array $user, int $max_attempts, int $lock_minutes): void
    {
        $attempts = (int) $user['failed_login_attempts'] + 1;

        if ($attempts >= $max_attempts) {
            // Too many failures: lock the account for a while and start counting again afterwards
            $locked_until = date('Y-m-d H:i:s', time() + $lock_minutes * 60);
            $stmt = $this->pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = :locked WHERE id = :id');
            $stmt->execute([':locked' => $locked_until, ':id' => $user['id']]);
        } else {
            $stmt = $this->pdo->prepare('UPDATE users SET failed_login_attempts = :attempts WHERE id = :id');
            $stmt->execute([':attempts' => $attempts, ':id' => $user['id']]);
        }
    }

    public function record_successful_login(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    // ---------- Creating and changing users ----------

    public function username_exists(string $username, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :username AND id <> :id');
        $stmt->execute([':username' => $username, ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function email_exists(string $email, int $exclude_id = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND id <> :id');
        $stmt->execute([':email' => $email, ':id' => $exclude_id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // $data keys: role_id, username, email, password_hash, full_name, status,
    //             must_change_password, privacy_notice_version
    public function create_user(array $data): int
    {
        $sql = 'INSERT INTO users
                    (role_id, username, email, password_hash, full_name, status,
                     must_change_password, privacy_consent_at, privacy_notice_version)
                VALUES
                    (:role_id, :username, :email, :password_hash, :full_name, :status,
                     :must_change, NOW(), :notice_version)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':role_id'        => $data['role_id'],
            ':username'       => $data['username'],
            ':email'          => $data['email'],
            ':password_hash'  => $data['password_hash'],
            ':full_name'      => $data['full_name'],
            ':status'         => $data['status'],
            ':must_change'    => $data['must_change_password'],
            ':notice_version' => $data['privacy_notice_version'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update_user(int $id, string $full_name, string $email, int $role_id, string $status): void
    {
        $sql = 'UPDATE users SET full_name = :full_name, email = :email, role_id = :role_id, status = :status WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':full_name' => $full_name,
            ':email'     => $email,
            ':role_id'   => $role_id,
            ':status'    => $status,
            ':id'        => $id,
        ]);
    }

    public function set_status(int $id, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $id]);
    }

    // Saves a new password hash. Also clears any login lock.
    public function set_password(int $id, string $password_hash, bool $must_change): void
    {
        $sql = 'UPDATE users SET password_hash = :hash, must_change_password = :must_change,
                                 failed_login_attempts = 0, locked_until = NULL
                WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':hash' => $password_hash, ':must_change' => $must_change ? 1 : 0, ':id' => $id]);
    }

    // ---------- Listing users (search, filter, pagination) ----------

    // Builds the WHERE part from the search box and filters
    private function build_filters(string $q, int $role_id, string $status): array
    {
        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[] = '(u.full_name LIKE :q1 OR u.username LIKE :q2 OR u.email LIKE :q3)';
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        if ($role_id > 0) {
            $where[] = 'u.role_id = :role_id';
            $params[':role_id'] = $role_id;
        }
        if (in_array($status, ['active', 'pending', 'inactive'], true)) {
            $where[] = 'u.status = :status';
            $params[':status'] = $status;
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    public function count_users(string $q, int $role_id, string $status): int
    {
        [$where, $params] = $this->build_filters($q, $role_id, $status);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM users u' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_users(string $q, int $role_id, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $role_id, $status);
        // $limit and $offset are forced to whole numbers, so they are safe to put in the query
        $sql = 'SELECT u.id, u.full_name, u.username, u.email, u.status, u.last_login_at, u.resident_id,
                       r.label AS role_label
                FROM users u JOIN roles r ON r.id = u.role_id'
             . $where
             . ' ORDER BY u.full_name LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ---------- Resident account verification ----------

    public function pending_accounts(): array
    {
        $sql = "SELECT u.id, u.full_name, u.username, u.email, u.created_at
                FROM users u JOIN roles r ON r.id = u.role_id
                WHERE r.name = 'resident' AND u.status = 'pending' AND u.resident_id IS NULL
                ORDER BY u.created_at";
        return $this->pdo->query($sql)->fetchAll();
    }

    public function count_pending_accounts(): int
    {
        $sql = "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
                WHERE r.name = 'resident' AND u.status = 'pending' AND u.resident_id IS NULL";
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    // Active residents that do not have an account yet, matching a name search
    public function find_unlinked_residents(string $q, int $limit = 20): array
    {
        $like = '%' . escape_like($q) . '%';
        $sql = "SELECT r.id, r.resident_no, r.first_name, r.middle_name, r.last_name,
                       r.birth_date, r.sex, r.address
                FROM residents r
                LEFT JOIN users u ON u.resident_id = r.id
                WHERE r.is_active = 1 AND u.id IS NULL
                  AND (CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name) LIKE :q1
                       OR CONCAT_WS(' ', r.first_name, r.last_name) LIKE :q2)
                ORDER BY r.last_name, r.first_name
                LIMIT " . (int) $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':q1' => $like, ':q2' => $like]);
        return $stmt->fetchAll();
    }

    // Basic facts about one resident, plus whether an account is already linked to it
    public function find_resident_basic(int $id): array|false
    {
        $sql = 'SELECT r.id, r.resident_no, r.first_name, r.last_name, r.is_active,
                       (SELECT COUNT(*) FROM users u WHERE u.resident_id = r.id) AS linked_accounts
                FROM residents r WHERE r.id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    // Links a resident account to a resident record and activates it.
    // The WHERE conditions make sure only a pending, unlinked RESIDENT account can be linked.
    public function link_resident(int $user_id, int $resident_id): bool
    {
        $sql = "UPDATE users SET resident_id = :resident_id, status = 'active'
                WHERE id = :id AND resident_id IS NULL AND status = 'pending'
                  AND role_id = (SELECT id FROM roles WHERE name = 'resident')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':resident_id' => $resident_id, ':id' => $user_id]);
        return $stmt->rowCount() === 1;
    }
}
