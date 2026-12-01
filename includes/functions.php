<?php
// ============================================================
// File: includes/functions.php
// Small reusable helper functions used all over the system.
// ============================================================

// ---------- Sessions ----------

// Starts the session with safe settings. Every page uses this one function,
// so the session cookie is always protected:
//  - HttpOnly: JavaScript cannot read the cookie (helps against XSS theft)
//  - SameSite: the browser does not send it with most cross-site requests (helps against CSRF)
//  - Secure: sent only over HTTPS when the site uses HTTPS
//  - Strict mode: PHP refuses session IDs it did not create (helps against session fixation)
function start_session_if_needed(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $is_https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('BHSESSID');
    session_set_cookie_params([
        'lifetime' => 0,                    // cookie disappears when the browser closes
        'path'     => BASE_URL . '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---------- Safe output ----------

// Use e() every time you print something that came from the database or a form.
// It stops XSS attacks. Example in a page:  echo e($row['first_name']);
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// ---------- Reading form and URL values ----------

// Gets a text value from a form (POST) and removes spaces at both ends.
// Always returns a string, even if someone sends something strange.
function post_value(string $key): string
{
    return (isset($_POST[$key]) && is_string($_POST[$key])) ? trim($_POST[$key]) : '';
}

// Same, but for values in the address bar (GET)
function get_value(string $key): string
{
    return (isset($_GET[$key]) && is_string($_GET[$key])) ? trim($_GET[$key]) : '';
}

// ---------- Validation helpers ----------

// Philippine mobile number: 09171234567 or +639171234567
function is_valid_phone(string $number): bool
{
    return preg_match('/^(09\d{9}|\+639\d{9})$/', $number) === 1;
}

// Real calendar date in the form YYYY-MM-DD
function is_valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

// Returns a list of problems with a password (empty list = password is OK).
// Note: bcrypt only uses the first 72 bytes, so we set 72 as the maximum.
function password_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if (strlen($password) > 72) {
        $errors[] = 'Password must not be longer than 72 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        $errors[] = 'Password must contain at least one letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }
    return $errors;
}

// Makes a random temporary password (used when an admin creates or resets an account)
function generate_temp_password(): string
{
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower   = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $symbols = '!@#$%&*';
    $all     = $upper . $lower . $digits;

    // at least one of each kind
    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)],
    ];
    while (count($chars) < 10) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    // shuffle the characters using a secure random generator
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        $temp = $chars[$i];
        $chars[$i] = $chars[$j];
        $chars[$j] = $temp;
    }
    return implode('', $chars);
}

// In a LIKE search, the characters % and _ are special. This makes them ordinary text.
function escape_like(string $text): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
}

// ---------- Links and redirects ----------

// Builds a link from the project root. Example: url('modules/residents/index.php')
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

// Sends the user to another page and stops the script.
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

// ---------- Flash messages (success / error messages shown once) ----------

// $type can be: success, danger, warning, info
function set_flash(string $type, string $message): void
{
    start_session_if_needed();
    if (!in_array($type, ['success', 'danger', 'warning', 'info'], true)) {
        $type = 'info';
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

// Prints the waiting messages as Bootstrap alerts, then clears them.
function display_flash(): void
{
    start_session_if_needed();
    if (empty($_SESSION['flash'])) {
        return;
    }
    foreach ($_SESSION['flash'] as $flash) {
        // success and info messages fade away by themselves; errors and warnings stay until closed
        $auto = in_array($flash['type'], ['success', 'info'], true) ? ' alert-auto-dismiss' : '';
        echo '<div class="alert alert-' . e($flash['type']) . ' alert-dismissible fade show' . $auto . '" role="alert">';
        echo e($flash['message']);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
    }
    unset($_SESSION['flash']);
}

// ---------- Who is logged in? Permissions ----------

function is_logged_in(): bool
{
    start_session_if_needed();
    return !empty($_SESSION['user_id']);
}

function current_user_id(): ?int
{
    start_session_if_needed();
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

// Does the current user have this permission? Example: has_permission('consultation.create')
// (The list of permissions is reloaded from the database on every request in includes/auth.php)
function has_permission(string $code): bool
{
    start_session_if_needed();
    return in_array($code, $_SESSION['permissions'] ?? [], true);
}

// Which folder holds the dashboard of each role
function dashboard_path(string $role): string
{
    $folders = [
        'admin'    => 'admin',
        'bhw'      => 'bhw',
        'nurse'    => 'nurse',
        'mho'      => 'municipal',
        'resident' => 'resident',
    ];
    return isset($folders[$role]) ? $folders[$role] . '/dashboard.php' : '';
}

// ---------- Sidebar menu ----------

// Every possible menu item and the permission needed to see it.
// The sidebar only shows an item when (1) the user has the permission AND
// (2) the page file really exists, so there are never broken links.
function get_menu_items(): array
{
    start_session_if_needed();
    $items = [];

    $dashboard = dashboard_path($_SESSION['role'] ?? '');
    if ($dashboard !== '') {
        $items[] = ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'path' => $dashboard, 'perm' => null];
    }

    $items = array_merge($items, [
        ['label' => 'Residents',            'icon' => 'bi-people',           'path' => 'modules/residents/index.php',      'perm' => 'resident.view'],
        ['label' => 'Households',           'icon' => 'bi-house',            'path' => 'modules/households/index.php',     'perm' => 'resident.view'],
        ['label' => 'Consultations',        'icon' => 'bi-clipboard2-pulse', 'path' => 'modules/consultations/index.php',  'perm' => 'consultation.view'],
        ['label' => 'Vaccinations',         'icon' => 'bi-shield-plus',      'path' => 'modules/vaccinations/index.php',   'perm' => 'vaccination.view'],
        ['label' => 'Maternal & Child',     'icon' => 'bi-heart-pulse',      'path' => 'modules/maternal_child/index.php', 'perm' => 'maternal.view'],
        ['label' => 'Medicines',            'icon' => 'bi-capsule',          'path' => 'modules/medicines/index.php',      'perm' => 'medicine.view'],
        ['label' => 'Appointments',         'icon' => 'bi-calendar-check',   'path' => 'modules/appointments/index.php',   'perm' => 'appointment.view'],
        ['label' => 'Account Verification', 'icon' => 'bi-person-check',     'path' => 'modules/accounts/pending.php',     'perm' => 'account.verify'],
        ['label' => 'Reports',              'icon' => 'bi-bar-chart-line',   'path' => 'modules/reports/index.php',        'perm' => 'report.view'],
        ['label' => 'Users',                'icon' => 'bi-person-gear',      'path' => 'modules/users/index.php',          'perm' => 'user.manage'],
        ['label' => 'Audit Logs',           'icon' => 'bi-journal-text',     'path' => 'modules/audit/index.php',          'perm' => 'audit.view'],
        ['label' => 'Settings',             'icon' => 'bi-gear',             'path' => 'modules/settings/index.php',       'perm' => 'settings.manage'],
        // Pages for the Resident role
        ['label' => 'My Profile',           'icon' => 'bi-person-circle',    'path' => 'resident/profile.php',             'perm' => 'own.profile.view'],
        ['label' => 'My Vaccinations',      'icon' => 'bi-shield-check',     'path' => 'resident/vaccinations.php',        'perm' => 'own.vaccination.view'],
        ['label' => 'My Consultations',     'icon' => 'bi-clipboard2-heart', 'path' => 'resident/consultations.php',       'perm' => 'own.consultation.view'],
        ['label' => 'My Appointments',      'icon' => 'bi-calendar2-heart',  'path' => 'resident/appointments.php',        'perm' => 'appointment.view_own'],
    ]);

    return $items;
}

// ---------- Dates and ages ----------

function format_date(?string $date, string $format = 'M d, Y'): string
{
    if (empty($date) || $date === '0000-00-00') {
        return '—';
    }
    return date($format, strtotime($date));
}

function format_time(?string $time): string
{
    return empty($time) ? '—' : date('g:i A', strtotime($time));
}

function format_datetime(?string $datetime): string
{
    return empty($datetime) ? '—' : date('M d, Y g:i A', strtotime($datetime));
}

// Babies show months/days, everyone else shows years. Example: "21 months", "36 years"
function calculate_age(string $birth_date): string
{
    $diff = (new DateTime($birth_date))->diff(new DateTime('today'));

    if ($diff->y >= 2) {
        return $diff->y . ' years';
    }
    $months = $diff->y * 12 + $diff->m;
    if ($months >= 1) {
        return $months . ($months === 1 ? ' month' : ' months');
    }
    return $diff->d . ($diff->d === 1 ? ' day' : ' days');
}

// ---------- System settings table ----------

function get_setting(PDO $pdo, string $key, ?string $default = null): ?string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :key');
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : $value;
}

// ---------- Pagination (page numbers under a table) ----------

// Reads ?page=2 from the address bar. Always 1 or more.
function get_page_number(): int
{
    return max(1, (int) get_value('page'));
}

// Prints page buttons and keeps the search/filter values in the links.
// Example: render_pagination($total, 10, $page, ['q' => $q, 'status' => $status]);
function render_pagination(int $total_rows, int $per_page, int $current_page, array $params = []): void
{
    $total_pages = (int) ceil($total_rows / $per_page);
    if ($total_pages <= 1) {
        return;
    }
    unset($params['page']);
    $link = function (int $page) use ($params): string {
        return '?' . http_build_query(array_merge($params, ['page' => $page]));
    };

    $start = max(1, $current_page - 2);
    $end   = min($total_pages, $current_page + 2);

    echo '<nav aria-label="Page navigation"><ul class="pagination pagination-sm justify-content-center mb-0">';

    $disabled = $current_page <= 1 ? ' disabled' : '';
    echo '<li class="page-item' . $disabled . '"><a class="page-link" href="' . e($link($current_page - 1)) . '">Previous</a></li>';

    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current_page ? ' active' : '';
        echo '<li class="page-item' . $active . '"><a class="page-link" href="' . e($link($i)) . '">' . $i . '</a></li>';
    }

    $disabled = $current_page >= $total_pages ? ' disabled' : '';
    echo '<li class="page-item' . $disabled . '"><a class="page-link" href="' . e($link($current_page + 1)) . '">Next</a></li>';

    echo '</ul></nav>';
}

// ---------- Small pieces of HTML used on many pages ----------

// A statistic card for dashboards. Returns HTML, so use: echo stat_card(...)
// $color can be: '' (blue), 'green', 'orange', 'red'
function stat_card(string $label, $value, string $color = '', string $icon = 'bi-bar-chart-line'): string
{
    return '<div class="col-6 col-xl-3"><div class="card stat-card ' . e($color) . ' h-100"><div class="card-body d-flex justify-content-between align-items-center">'
         . '<div><div class="stat-number">' . e($value) . '</div><div class="stat-label">' . e($label) . '</div></div>'
         . '<i class="bi ' . e($icon) . ' fs-1 text-muted opacity-50"></i></div></div></div>';
}

// A coloured label for account status
function status_badge(string $status): string
{
    $colors = ['active' => 'success', 'pending' => 'warning text-dark', 'inactive' => 'secondary'];
    $color  = $colors[$status] ?? 'secondary';
    return '<span class="badge bg-' . $color . '">' . e(ucfirst($status)) . '</span>';
}

// Shows an error page (like 403 Access Denied or 404 Not Found) and stops the script.
// Call it BEFORE any other output on the page.
function render_error_page(int $code, string $title, string $message): void
{
    http_response_code($code);
    $page_title  = $title;
    $show_layout = is_logged_in();
    require __DIR__ . '/header.php';
    ?>
    <div class="card border-danger">
        <div class="card-body text-center py-5">
            <i class="bi bi-shield-exclamation display-4 text-danger"></i>
            <h2 class="h4 mt-3"><?php echo e($title); ?></h2>
            <p class="text-muted"><?php echo e($message); ?></p>
            <a class="btn btn-primary" href="<?php echo e(url('index.php')); ?>"><i class="bi bi-house me-1"></i>Back to home</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}

// ---------- Report date range ----------

// Turns the "from" and "to" values from the address bar into a safe date range.
// Default: the last 6 months. At most 5 years. Returns [from, to] as YYYY-MM-DD.
function report_date_range(string $from, string $to): array
{
    $today = date('Y-m-d');
    if (!is_valid_date($to) || $to > $today) {
        $to = $today;
    }
    if (!is_valid_date($from)) {
        $from = date('Y-m-01', strtotime($to . ' -5 months'));
    }
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $earliest = date('Y-m-d', strtotime($to . ' -5 years'));
    if ($from < $earliest) {
        $from = $earliest;
    }
    return [$from, $to];
}

// ---------- Security headers ----------

// Called by includes/header.php before any HTML is sent.
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');            // stops clickjacking
    header('X-Content-Type-Options: nosniff');        // browser must respect file types
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; "
         . "script-src 'self' https://cdn.jsdelivr.net; "
         . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
         . "font-src 'self' https://cdn.jsdelivr.net; "
         . "img-src 'self' data:; frame-ancestors 'self'");
    // Pages with private information must not be saved by the browser
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
}
