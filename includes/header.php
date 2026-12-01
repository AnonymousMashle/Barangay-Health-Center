<?php
// ============================================================
// File: includes/header.php
// Top of every page: <head>, top navbar and (optionally) the sidebar.
//
// How to use it in a page:
//     $page_title = 'Residents';
//     require_once __DIR__ . '/../../includes/header.php';
//     ... your page content ...
//     require_once __DIR__ . '/../../includes/footer.php';
//
// For pages without a sidebar (login, register) set this BEFORE the header:
//     $show_layout = false;
// ============================================================

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/csrf.php';
send_security_headers();

$page_title  = $page_title ?? 'Dashboard';
$show_layout = $show_layout ?? true;
start_session_if_needed();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($page_title); ?> | <?php echo e(APP_SHORT_NAME); ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo e(url('assets/css/style.css')); ?>" rel="stylesheet">
</head>
<body>

<?php if ($show_layout) : ?>

    <!-- Top navigation bar -->
    <nav class="navbar navbar-dark bg-bh-blue sticky-top app-navbar">
        <div class="container-fluid">
            <div class="d-flex align-items-center">
                <!-- Menu button: only visible on phones and tablets -->
                <button class="btn btn-outline-light d-lg-none me-2" type="button"
                        data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu"
                        aria-controls="sidebarMenu" aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <span class="navbar-brand mb-0 h1">
                    <i class="bi bi-heart-pulse-fill me-1"></i><?php echo e(APP_SHORT_NAME); ?>
                </span>
            </div>

            <?php if (is_logged_in()) : ?>
                <div class="d-flex align-items-center text-white">
                    <span class="me-3 d-none d-sm-inline">
                        <i class="bi bi-person-circle me-1"></i><?php echo e($_SESSION['full_name'] ?? 'User'); ?>
                        <span class="badge bg-light text-primary ms-1"><?php echo e($_SESSION['role_label'] ?? ''); ?></span>
                    </span>
                    <?php if (file_exists(__DIR__ . '/../logout.php')) : ?>
                        <!-- Logout is a POST form with a CSRF token, so another website cannot log you out -->
                        <form method="post" action="<?php echo e(url('logout.php')); ?>" class="d-inline">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="btn btn-sm btn-light" data-no-loading>
                                <i class="bi bi-box-arrow-right me-1"></i>Logout
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </nav>

    <div class="app-wrapper d-flex">
        <?php require_once __DIR__ . '/sidebar.php'; ?>

        <main class="main-content flex-grow-1 p-3 p-md-4">
            <?php display_flash(); ?>
            <h1 class="h3 mb-4 page-title"><?php echo e($page_title); ?></h1>

<?php else : ?>

    <main class="container py-4">
        <?php display_flash(); ?>

<?php endif; ?>
