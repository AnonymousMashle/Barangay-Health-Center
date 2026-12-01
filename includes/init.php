<?php
// ============================================================
// File: includes/init.php
// One line to load the basics on any page:
//     require_once __DIR__ . '/../includes/init.php';
// (In Phase 4, includes/auth.php will load this for you.)
// ============================================================

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';   // gives you $pdo
require_once __DIR__ . '/functions.php';
