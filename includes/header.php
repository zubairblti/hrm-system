<?php
require_once __DIR__ . '/../config.php';
require_login();

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'HRM System';
$currentEmployee = current_employee();
$isAdmin = is_admin();
$isHrManager = is_hr_manager();
$unreadNotifications = unread_notification_count((int) ($currentEmployee['id'] ?? 0));
$employeeName = $currentEmployee['full_name'] ?? 'Employee';
$employeeInitials = '';
foreach (array_slice(preg_split('/\s+/', trim($employeeName)) ?: [], 0, 2) as $namePart) {
    $employeeInitials .= strtoupper(substr($namePart, 0, 1));
}
$employeeInitials = $employeeInitials ?: 'E';

$employeeSubItems = [
    'employee_profile.php' => 'Profile',
    'change_password.php' => 'Change Password',
];

if ($isHrManager) {
    $employeeSubItems['employees.php'] = 'Add Employee';
    $employeeSubItems['employee_records.php'] = 'All Employees';
    $employeeSubItems['employee_reports.php'] = 'Employee Management';
}

$salarySubItems = [];

if ($isAdmin) {
    $salarySubItems['salary.php'] = 'Generate Salary';
}

$salarySubItems['salary_slips.php'] = 'Salary Slips';

if ($isAdmin) {
    $salarySubItems['salary_team.php'] = 'Team Salaries';
}

$attendanceSubItems = [
    'attendance.php' => 'Attendance',
    'leaves.php' => 'Leave Calendar',
    'holidays.php' => 'Holidays',
];

$navSections = [
    ['type' => 'link', 'file' => 'index.php', 'label' => 'Dashboard'],
    ['type' => 'group', 'id' => 'employee', 'label' => 'Employee', 'items' => $employeeSubItems],
    ['type' => 'link', 'file' => 'notifications.php', 'label' => 'Notifications'],
    ['type' => 'link', 'file' => 'office_access.php', 'label' => 'Office Access', 'hr_only' => true],
    ['type' => 'group', 'id' => 'attendance', 'label' => 'Attendance', 'items' => $attendanceSubItems],
    ['type' => 'link', 'file' => 'requests.php', 'label' => 'Requests'],
    ['type' => 'link', 'file' => 'policy.php', 'label' => 'Policy & Terms'],
    ['type' => 'group', 'id' => 'salary', 'label' => 'Salaries', 'items' => $salarySubItems],
    ['type' => 'link', 'file' => 'reports.php', 'label' => 'Reports', 'admin_only' => true],
    ['type' => 'link', 'file' => 'hiring.php', 'label' => 'Hiring', 'hr_only' => true],
    ['type' => 'link', 'file' => 'expenses.php', 'label' => 'Expenses', 'hr_only' => true],
    ['type' => 'link', 'file' => 'apply.php', 'label' => 'Public Form', 'hr_only' => true],
];

function render_sidebar_nav(array $navSections, string $currentPage, bool $isAdmin, bool $isHrManager, string $prefix): void
{
    foreach ($navSections as $section) {
        if (!empty($section['admin_only']) && !$isAdmin) {
            continue;
        }

        if (!empty($section['hr_only']) && !$isHrManager) {
            continue;
        }

        if ($section['type'] === 'group') {
            $items = $section['items'] ?? [];
            $isActiveGroup = array_key_exists($currentPage, $items);
            $collapseId = $prefix . '-' . $section['id'] . '-submenu';
            ?>
            <div class="sidebar-group">
                <button class="sidebar-link sidebar-toggle <?= $isActiveGroup ? 'active' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($collapseId) ?>" aria-expanded="<?= $isActiveGroup ? 'true' : 'false' ?>">
                    <?= e($section['label']) ?>
                    <span class="sidebar-caret">v</span>
                </button>
                <div class="collapse <?= $isActiveGroup ? 'show' : '' ?>" id="<?= e($collapseId) ?>">
                    <div class="sidebar-subnav">
                        <?php foreach ($items as $file => $label): ?>
                            <a class="sidebar-sublink <?= $currentPage === $file ? 'active' : '' ?>" href="<?= e($file) ?>">
                                <?= e($label) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php
            continue;
        }
        ?>
        <a class="sidebar-link <?= $currentPage === $section['file'] ? 'active' : '' ?>" href="<?= e($section['file']) ?>">
            <?= e($section['label']) ?>
        </a>
        <?php
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | HRM System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/styles.css?v=20261116-6" rel="stylesheet">
</head>
<body class="app-body">
<div class="page-loader" id="pageLoader" aria-hidden="true">
    <div class="page-loader-card" role="status" aria-live="polite">
        <span class="page-loader-spinner" aria-hidden="true"></span>
        <span>Loading...</span>
    </div>
</div>
<div class="offcanvas offcanvas-start app-mobile-sidebar" tabindex="-1" id="mobileSidebar">
    <div class="offcanvas-header">
        <a class="sidebar-brand mb-0" href="index.php"><span class="brand-mark">H</span><span>HRM <small>Workspace</small></span></a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close navigation"></button>
    </div>
    <div class="offcanvas-body">
        <div class="sidebar-section-label">Workspace</div>
        <nav class="sidebar-nav">
            <?php render_sidebar_nav($navSections, $currentPage, $isAdmin, $isHrManager, 'mobile'); ?>
        </nav>
    </div>
</div>

<div class="app-layout">
    <aside class="app-sidebar">
        <a class="sidebar-brand" href="index.php"><span class="brand-mark">H</span><span>HRM <small>Workspace</small></span></a>
        <div class="sidebar-user">
            <span class="sidebar-avatar"><?= e($employeeInitials) ?></span>
            <div class="sidebar-user-copy">
                <div class="fw-semibold"><?= e($employeeName) ?></div>
                <div class="small"><?= e($currentEmployee['designation'] ?? '') ?></div>
                <span class="sidebar-role"><?= e(employee_role($currentEmployee)) ?></span>
            </div>
        </div>
        <div class="sidebar-section-label">Workspace</div>
        <nav class="sidebar-nav">
            <?php render_sidebar_nav($navSections, $currentPage, $isAdmin, $isHrManager, 'desktop'); ?>
        </nav>
    </aside>

    <div class="app-content">
        <header class="app-topbar">
            <button class="topbar-icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Open navigation">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <div class="topbar-context">
                <span class="topbar-eyebrow">HRM Workspace</span>
                <strong><?= e($pageTitle) ?></strong>
            </div>
            <a class="topbar-icon-btn position-relative ms-auto" href="notifications.php" aria-label="Notifications">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                <?php if ($unreadNotifications > 0): ?>
                    <span class="topbar-count position-absolute badge rounded-pill text-bg-danger">
                        <?= e((string) $unreadNotifications) ?>
                    </span>
                <?php endif; ?>
            </a>
            <div class="dropdown">
                <button class="topbar-profile dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="topbar-avatar"><?= e($employeeInitials) ?></span>
                    <span class="topbar-profile-copy"><strong><?= e($employeeName) ?></strong><small><?= e(employee_role($currentEmployee)) ?></small></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><span class="dropdown-item-text small text-secondary"><?= e($currentEmployee['email'] ?? '') ?></span></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="change_password.php">Change Password</a></li>
                    <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                </ul>
            </div>
        </header>
        <main class="container-fluid app-main py-4">
