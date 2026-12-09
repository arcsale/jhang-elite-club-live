<?php
/**
 * Jhang Elite Club — Admin layout header.
 *
 * Expects $page_title (optional) to be set before including.
 * Each admin page calls require_admin() itself before including
 * this header; the header does not enforce login.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$admin     = current_admin();
$clubName  = settings_get('club_name', 'Jhang Elite Club');
$pageTitle = ($page_title ?? '') !== '' ? $page_title . ' | Admin | ' . $clubName : 'Admin | ' . $clubName;
$current   = basename($_SERVER['SCRIPT_NAME'] ?? '');

$navItems = [
    'dashboard.php'      => 'Dashboard',
    'members.php'        => 'Members',
    'members.php?filter=pending' => 'Pending Approvals',
    'payments.php'       => 'Payments',
    'print_card.php'     => 'Print Cards',
    'vendors.php'        => 'Vendors',
    'vendor_requests.php'=> 'Vendor Requests',
    'reports.php'        => 'Reports',
    'settings.php'       => 'Settings',
    'admins.php'         => 'Admins',
    'activity_log.php'   => 'Activity Log',
];

// Live count badges for the sidebar tabs (pending turns red when > 0).
$navBadges = [];
try {
    $badgePdo = db();
    $navBadges['members.php']         = (int) $badgePdo->query("SELECT COUNT(*) FROM members WHERE deleted_at IS NULL")->fetchColumn();
    $navBadges['pending']             = (int) $badgePdo->query("SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND status = 'pending'")->fetchColumn();
    $navBadges['payments.php']        = (int) $badgePdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
    $navBadges['vendors.php']         = (int) $badgePdo->query('SELECT COUNT(*) FROM vendors')->fetchColumn();
    $navBadges['vendor_requests.php'] = (int) $badgePdo->query("SELECT COUNT(*) FROM vendor_requests WHERE status = 'new'")->fetchColumn();
} catch (Throwable $e) {
    $navBadges = [];
}

$navBadgeKeys = [
    'members.php'               => 'members.php',
    'members.php?filter=pending' => 'pending',
    'payments.php'              => 'payments.php',
    'vendors.php'               => 'vendors.php',
    'vendor_requests.php'       => 'vendor_requests.php',
];

/**
 * Render a sidebar count badge (empty when the count is zero).
 *
 * @param array  $badges Badge counts.
 * @param string $key    Badge key.
 * @param bool   $alert  True for a red alert badge (pending items).
 * @return string
 */
function admin_nav_badge(array $badges, string $key, bool $alert = false): string
{
    if (!isset($badges[$key]) || (int) $badges[$key] <= 0) {
        return '';
    }

    $class = $alert ? 'admin-nav-badge badge-alert' : 'admin-nav-badge';

    return '<span class="' . $class . '">' . (int) $badges[$key] . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="admin-body">
<header class="admin-topbar">
    <div class="container-fluid d-flex align-items-center justify-content-between py-2 px-3">
        <button class="btn btn-sm btn-outline-light d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu">&#9776; Menu</button>
        <a class="d-flex align-items-center text-decoration-none" href="/admin/dashboard.php">
            <span class="logo-circle logo-circle-sm"><img src="/assets/img/logo.png" alt="Jhang Elite Club logo" width="34" height="34"></span>
            <span class="brand-text ms-2"><?= e($clubName) ?> <span class="brand-gold">Admin</span></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <?php if ($admin !== null): ?>
                <span class="admin-user"><?= e($admin['name']) ?> <small>(<?= e($admin['role'] === 'super_admin' ? 'Super Admin' : 'Staff') ?>)</small></span>
            <?php endif; ?>
            <a href="/admin/logout.php" class="btn btn-sm btn-gold">Logout</a>
        </div>
    </div>
</header>

<div class="offcanvas offcanvas-start admin-sidebar" tabindex="-1" id="adminSidebar" aria-labelledby="adminSidebarLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="adminSidebarLabel">Admin Menu</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0">
        <nav class="nav flex-column admin-nav">
            <?php foreach ($navItems as $file => $label): ?>
                <a class="nav-link<?= $current === $file ? ' active' : '' ?>" href="/admin/<?= e($file) ?>"><span><?= e($label) ?></span><?= admin_nav_badge($navBadges, $navBadgeKeys[$file] ?? '', in_array($file, ['members.php?filter=pending', 'vendor_requests.php'], true)) ?></a>
            <?php endforeach; ?>
            <a class="nav-link" href="/admin/logout.php"><span>Logout</span></a>
        </nav>
    </div>
</div>

<div class="admin-layout">
    <aside class="admin-sidebar d-none d-lg-block">
        <nav class="nav flex-column admin-nav">
            <a class="nav-link<?= $current === 'dashboard.php' ? ' active' : '' ?>" href="/admin/dashboard.php"><span>Dashboard</span></a>
            <a class="nav-link<?= $current === 'members.php' ? ' active' : '' ?>" href="/admin/members.php"><span>Members</span><?= admin_nav_badge($navBadges, 'members.php') ?></a>
            <a class="nav-link<?= in_array($current, ['member_view.php', 'member_edit.php'], true) ? ' active' : '' ?>" href="/admin/members.php?filter=pending"><span>Pending Approvals</span><?= admin_nav_badge($navBadges, 'pending', true) ?></a>
            <a class="nav-link<?= in_array($current, ['payments.php', 'collect_payment.php', 'receipt.php'], true) ? ' active' : '' ?>" href="/admin/payments.php"><span>Payments</span><?= admin_nav_badge($navBadges, 'payments.php') ?></a>
            <a class="nav-link<?= in_array($current, ['print_card.php', 'print_bulk.php'], true) ? ' active' : '' ?>" href="/admin/print_card.php"><span>Print Cards</span></a>
            <a class="nav-link<?= in_array($current, ['vendors.php', 'vendor_edit.php'], true) ? ' active' : '' ?>" href="/admin/vendors.php"><span>Vendors</span><?= admin_nav_badge($navBadges, 'vendors.php') ?></a>
            <a class="nav-link<?= $current === 'vendor_requests.php' ? ' active' : '' ?>" href="/admin/vendor_requests.php"><span>Vendor Requests</span><?= admin_nav_badge($navBadges, 'vendor_requests.php', true) ?></a>
            <a class="nav-link<?= $current === 'reports.php' ? ' active' : '' ?>" href="/admin/reports.php"><span>Reports</span></a>
            <a class="nav-link<?= $current === 'settings.php' ? ' active' : '' ?>" href="/admin/settings.php"><span>Settings</span></a>
            <a class="nav-link<?= $current === 'admins.php' ? ' active' : '' ?>" href="/admin/admins.php"><span>Admins</span></a>
            <a class="nav-link<?= $current === 'activity_log.php' ? ' active' : '' ?>" href="/admin/activity_log.php"><span>Activity Log</span></a>
            <a class="nav-link" href="/admin/logout.php"><span>Logout</span></a>
        </nav>
    </aside>
    <main class="admin-content">
        <div class="container-fluid py-4">
            <?php if (($page_title ?? '') !== ''): ?>
                <h1 class="admin-page-title"><?= e($page_title) ?></h1>
            <?php endif; ?>
