<?php
/**
 * Jhang Elite Club — Public layout header.
 *
 * Expects $page_title (optional) to be set before including.
 * Optional per-page SEO overrides:
 *   $page_description — meta description (defaults to the club line)
 *   $page_canonical   — canonical URL (defaults to SITE_URL + path)
 *   $page_breadcrumbs — [['name' => ..., 'url' => ...], ...] for JSON-LD
 *   $page_robots      — robots meta (default "index, follow")
 *   $page_schema_extra — one extra schema object added to the JSON-LD graph
 *                         (e.g. FAQPage on the FAQ page)
 *
 * Loads settings for the club name shown in the navbar.
 * Mobile navigation is a right-side slide-in drawer (see
 * assets/css/style.css and assets/js/main.js); the desktop
 * navbar is unchanged.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

$clubName  = settings_get('club_name', 'Jhang Elite Club');
$pageTitle = ($page_title ?? '') !== '' ? $page_title . ' | ' . $clubName : $clubName;
$current   = basename($_SERVER['SCRIPT_NAME'] ?? '');

$defaultDescription = 'Jhang Elite Club is a private membership club in Jhang, Punjab. Members get a personal card and discounts at alliance vendors across the city.';
$pageDescription = trim((string) ($page_description ?? ''));
if ($pageDescription === '') {
    $pageDescription = $defaultDescription;
}

// Canonical: SITE_URL + clean path (no query string).
$canonicalPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($canonicalPath) || $canonicalPath === '') {
    $canonicalPath = '/index.php';
}
if ($canonicalPath === '/') {
    $canonicalPath = '/index.php';
}
$pageCanonical = trim((string) ($page_canonical ?? ''));
if ($pageCanonical === '') {
    $pageCanonical = SITE_URL . $canonicalPath;
}

$pageRobots = trim((string) ($page_robots ?? 'index, follow'));
$ogImage    = SITE_URL . '/assets/img/logo.png';
$clubEmail  = settings_get('club_email', 'admin@jhangeliteclub.com');
$clubPhone  = settings_get('club_phone', '03188697700');

// JSON-LD: Organization + LocalBusiness + WebSite on every page.
$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'       => 'Organization',
            '@id'         => SITE_URL . '/#organization',
            'name'        => 'Jhang Elite Club',
            'url'         => SITE_URL,
            'logo'        => $ogImage,
            'email'       => $clubEmail,
            'telephone'   => $clubPhone,
            'address'     => [
                '@type'           => 'PostalAddress',
                'addressLocality' => 'Jhang',
                'addressRegion'   => 'Punjab',
                'addressCountry'  => 'PK',
            ],
            'sameAs' => [
                'https://facebook.com/jhangeliteclub',
                'https://tiktok.com/@jhangeliteclub',
                'https://linkedin.com/company/jhang-elite-club',
                'https://twitter.com/jhangeliteclub',
            ],
        ],
        [
            '@type'       => 'LocalBusiness',
            '@id'         => SITE_URL . '/#localbusiness',
            'name'        => 'Jhang Elite Club',
            'url'         => SITE_URL,
            'image'       => $ogImage,
            'email'       => $clubEmail,
            'telephone'   => $clubPhone,
            'priceRange'  => 'Rs. 1000 - Rs. 2800',
            'address'     => [
                '@type'           => 'PostalAddress',
                'addressLocality' => 'Jhang',
                'addressRegion'   => 'Punjab',
                'addressCountry'  => 'PK',
            ],
        ],
        [
            '@type' => 'WebSite',
            '@id'   => SITE_URL . '/#website',
            'url'   => SITE_URL,
            'name'  => 'Jhang Elite Club',
        ],
    ],
];

if (!empty($page_breadcrumbs) && is_array($page_breadcrumbs)) {
    $items = [];
    $pos   = 1;
    foreach ($page_breadcrumbs as $crumb) {
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => (string) ($crumb['name'] ?? ''),
            'item'     => SITE_URL . (string) ($crumb['url'] ?? '/'),
        ];
    }
    $jsonLd['@graph'][] = [
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $items,
    ];
}

if (!empty($page_schema_extra) && is_array($page_schema_extra)) {
    $jsonLd['@graph'][] = $page_schema_extra;
}

$jsonLdText = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($jsonLdText === false) {
    $jsonLdText = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="robots" content="<?= e($pageRobots) ?>">
    <link rel="canonical" href="<?= e($pageCanonical) ?>">
    <meta name="theme-color" content="#0B1F3A">
    <link rel="icon" type="image/png" href="/assets/img/logo.png">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Jhang Elite Club">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <meta property="og:url" content="<?= e($pageCanonical) ?>">
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($pageDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImage) ?>">
    <?php if ($jsonLdText !== ''): ?>
    <script type="application/ld+json"><?= $jsonLdText ?></script>
    <?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header>
    <nav class="navbar navbar-expand-lg navbar-dark jec-navbar fixed-top" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="/index.php">
                <span class="logo-circle"><img src="/assets/img/logo.png" alt="Jhang Elite Club logo" width="44" height="44"></span>
                <span class="brand-text">Jhang <span class="brand-gold">Elite Club</span></span>
            </a>
            <button class="navbar-toggler" type="button" id="drawerOpenBtn" aria-controls="mobileDrawer" aria-expanded="false" aria-label="Open navigation menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link<?= $current === 'index.php' ? ' active' : '' ?>" href="/index.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'about.php' ? ' active' : '' ?>" href="/about.php">About</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'register.php' ? ' active' : '' ?>" href="/register.php">Become a Member</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'vendors.php' ? ' active' : '' ?>" href="/vendors.php">Alliance Vendors</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'verify.php' ? ' active' : '' ?>" href="/verify.php">Verify Membership</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'contact.php' ? ' active' : '' ?>" href="/contact.php">Contact</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'faq.php' ? ' active' : '' ?>" href="/faq.php">FAQs</a></li>
                    <li class="nav-item"><a class="nav-link<?= $current === 'login.php' ? ' active' : '' ?>" href="/admin/login.php">Admin Login</a></li>
                </ul>
                <a href="/register.php" class="btn btn-gold ms-lg-3">Register Now</a>
            </div>
        </div>
    </nav>
</header>

<!-- Mobile drawer: right-side slide-in menu (phone only). -->
<div class="jec-drawer-backdrop" id="drawerBackdrop" hidden></div>
<aside class="jec-drawer" id="mobileDrawer" aria-label="Navigation menu" aria-hidden="true">
    <div class="jec-drawer-head">
        <span class="jec-drawer-title">Jhang Elite Club</span>
        <button type="button" class="jec-drawer-close" id="drawerCloseBtn" aria-label="Close navigation menu">&times;</button>
    </div>
    <nav class="jec-drawer-nav">
        <a href="/index.php"<?= $current === 'index.php' ? ' class="active"' : '' ?>>Home</a>
        <a href="/about.php"<?= $current === 'about.php' ? ' class="active"' : '' ?>>About</a>
        <a href="/register.php"<?= $current === 'register.php' ? ' class="active"' : '' ?>>Become a Member</a>
        <a href="/vendors.php"<?= $current === 'vendors.php' ? ' class="active"' : '' ?>>Alliance Vendors</a>
        <a href="/verify.php"<?= $current === 'verify.php' ? ' class="active"' : '' ?>>Verify Membership</a>
        <a href="/contact.php"<?= $current === 'contact.php' ? ' class="active"' : '' ?>>Contact</a>
        <a href="/faq.php"<?= $current === 'faq.php' ? ' class="active"' : '' ?>>FAQs</a>
        <a href="/admin/login.php">Admin Login</a>
        <a href="/register.php" class="btn btn-gold mt-3">Register Now</a>
    </nav>
</aside>

<main class="jec-main">
