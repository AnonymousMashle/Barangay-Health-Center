<?php
// ============================================================
// File: modules/users/index.php
// List, search and filter user accounts. Needs permission: user.manage
// ============================================================

require_once __DIR__ . '/../../includes/auth.php';
require_permission('user.manage');

$q             = get_value('q');
$role_filter   = (int) get_value('role');
$status_filter = get_value('status');
$per_page      = 10;
$page          = get_page_number();

$total  = $user_model->count_users($q, $role_filter, $status_filter);
$rows   = $user_model->search_users($q, $role_filter, $status_filter, $per_page, ($page - 1) * $per_page);
$roles  = $user_model->all_roles();

$page_title = 'User Accounts';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?php echo e(url('modules/users/index.php')); ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="q" class="form-label">Search</label>
                <input type="text" class="form-control" id="q" name="q" maxlength="100"
                       placeholder="Name, username or email" value="<?php echo e($q); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="role" class="form-label">Role</label>
                <select class="form-select" id="role" name="role">
                    <option value="0">All roles</option>
                    <?php foreach ($roles as $role) : ?>
                        <option value="<?php echo e($role['id']); ?>" <?php echo $role_filter === (int) $role['id'] ? 'selected' : ''; ?>>
                            <?php echo e($role['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All</option>
                    <?php foreach (['active', 'pending', 'inactive'] as $s) : ?>
                        <option value="<?php echo e($s); ?>" <?php echo $status_filter === $s ? 'selected' : ''; ?>><?php echo e(ucfirst($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
                <a href="<?php echo e(url('modules/users/index.php')); ?>" class="btn btn-outline-secondary">Reset</a>
                <a href="<?php echo e(url('modules/users/create.php')); ?>" class="btn btn-success ms-auto">
                    <i class="bi bi-plus-lg me-1"></i>Add staff
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Last login</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><?php echo e($row['full_name']); ?></td>
                        <td><?php echo e($row['username']); ?></td>
                        <td><?php echo e($row['email']); ?></td>
                        <td><?php echo e($row['role_label']); ?></td>
                        <td><?php echo status_badge($row['status']); ?></td>
                        <td><?php echo e(format_datetime($row['last_login_at'])); ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('modules/users/edit.php?id=' . (int) $row['id'])); ?>">
                                <i class="bi bi-pencil-square me-1"></i>Edit
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows) : ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No users found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="small text-muted"><?php echo e($total); ?> user(s) found</span>
        <?php render_pagination($total, $per_page, $page, ['q' => $q, 'role' => $role_filter, 'status' => $status_filter]); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
