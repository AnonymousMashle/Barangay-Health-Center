<?php
// ============================================================
// File: classes/AuditLog.php
// Writes important activities to the audit_logs table.
// Rule: NEVER put passwords, tokens or medical details in the description.
// ============================================================

class AuditLog
{
    public function __construct(private PDO $pdo)
    {
    }

    // Example: $audit->record($user_id, 'resident_created', 'residents', 'resident', $id, 'Resident registered');
    public function record(
        ?int $user_id,
        string $action,
        string $module,
        ?string $record_type = null,
        ?int $record_id = null,
        ?string $description = null,
        ?string $username_attempted = null
    ): void {
        try {
            $sql = 'INSERT INTO audit_logs
                        (user_id, username_attempted, action, module, record_type, record_id, description, ip_address)
                    VALUES
                        (:user_id, :username, :action, :module, :record_type, :record_id, :description, :ip)';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':user_id'     => $user_id,
                ':username'    => $username_attempted !== null ? mb_substr($username_attempted, 0, 50) : null,
                ':action'      => mb_substr($action, 0, 50),
                ':module'      => mb_substr($module, 0, 30),
                ':record_type' => $record_type,
                ':record_id'   => $record_id,
                ':description' => $description !== null ? mb_substr($description, 0, 255) : null,
                ':ip'          => mb_substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45),
            ]);
        } catch (PDOException $e) {
            // A logging problem must not break the page, but we keep the error for the developer
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }

    // Latest entries (used by the admin dashboard)
    public function recent(int $limit = 8): array
    {
        // $limit is forced to a whole number first, so it is safe to put in the query
        $sql = 'SELECT a.created_at, a.action, a.description, a.username_attempted, u.username
                FROM audit_logs a
                LEFT JOIN users u ON u.id = a.user_id
                ORDER BY a.id DESC
                LIMIT ' . (int) $limit;
        return $this->pdo->query($sql)->fetchAll();
    }

    // ---------- Reading the log (administrators only, see modules/audit/index.php) ----------

    private function build_filters(string $q, string $action, string $date_from, string $date_to): array
    {
        $where  = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(u.username LIKE :q1 OR u.full_name LIKE :q2 OR a.username_attempted LIKE :q3 OR a.description LIKE :q4)';
            $like = '%' . escape_like($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }
        if ($action !== '') {
            $where[] = 'a.action = :action';
            $params[':action'] = $action;
        }
        if (is_valid_date($date_from)) {
            $where[] = 'a.created_at >= :date_from';
            $params[':date_from'] = $date_from;
        }
        if (is_valid_date($date_to)) {
            $where[] = 'a.created_at < :date_to_next';
            $params[':date_to_next'] = date('Y-m-d', strtotime($date_to . ' +1 day'));
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function count_entries(string $q, string $action, string $date_from, string $date_to): int
    {
        [$where, $params] = $this->build_filters($q, $action, $date_from, $date_to);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search_entries(string $q, string $action, string $date_from, string $date_to, int $limit, int $offset): array
    {
        [$where, $params] = $this->build_filters($q, $action, $date_from, $date_to);
        $sql = 'SELECT a.id, a.created_at, a.action, a.module, a.record_type, a.record_id, a.description,
                       a.ip_address, a.username_attempted, u.username, u.full_name
                FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id'
             . $where . ' ORDER BY a.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // All action names that appear in the log (for the filter drop-down)
    public function actions(): array
    {
        return $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    }
}
