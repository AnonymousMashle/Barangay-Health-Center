<?php
// ============================================================
// File: includes/sidebar.php
// The left menu. It shows only the links the current user is allowed
// to use, and only for pages that already exist.
// IMPORTANT: hiding a link is NOT security. Every protected page must
// also check the permission itself on the server (Phase 4).
// ============================================================

$current_script = $_SERVER['SCRIPT_NAME'] ?? '';
?>
<aside class="sidebar-col">
    <div class="offcanvas-lg offcanvas-start" tabindex="-1" id="sidebarMenu" aria-labelledby="sidebarTitle">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="sidebarTitle"><?php echo e(APP_SHORT_NAME); ?></h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu" aria-label="Close"></button>
        </div>

        <div class="offcanvas-body flex-column p-0">
            <?php if (is_logged_in()) : ?>
                <div class="sidebar-user px-3 py-3">
                    <div class="fw-semibold"><?php echo e($_SESSION['full_name'] ?? 'User'); ?></div>
                    <div class="small text-muted"><?php echo e($_SESSION['role_label'] ?? ''); ?></div>
                </div>
            <?php endif; ?>

            <nav class="nav flex-column sidebar-nav px-2 pb-3">
                <?php
                foreach (get_menu_items() as $item) {
                    // 1) Does the user have the permission?
                    if ($item['perm'] !== null && !has_permission($item['perm'])) {
                        continue;
                    }
                    // 2) Does the page exist yet? (no broken links)
                    if (!file_exists(__DIR__ . '/../' . $item['path'])) {
                        continue;
                    }
                    // 3) Is this the page we are on? (module menu items stay active on their sub-pages)
                    if (str_starts_with($item['path'], 'modules/')) {
                        $is_active = str_contains($current_script, '/' . dirname($item['path']) . '/');
                    } else {
                        $is_active = str_ends_with($current_script, '/' . $item['path']);
                    }
                    ?>
                    <a class="nav-link sidebar-link <?php echo $is_active ? 'active' : ''; ?>"
                       href="<?php echo e(url($item['path'])); ?>"
                       <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
                        <i class="bi <?php echo e($item['icon']); ?> me-2"></i><?php echo e($item['label']); ?>
                    </a>
                    <?php
                }
                ?>
            </nav>
        </div>
    </div>
</aside>
