<?php
/**
 * Jhang Elite Club — Alliance vendors page.
 *
 * Lists active vendors whose discount is valid today, with a
 * category filter and a name search. Also carries the
 * "Become an alliance partner" enquiry form, saved to
 * vendor_requests with status 'new'.
 */

declare(strict_types=1);

// Load the foundation before any output, so a failed CSRF check can
// stop the request cleanly instead of dying mid-page.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

$categories = vendor_categories();

/**
 * Normalise a Pakistani phone number to international format
 * for a wa.me link (03XXXXXXXXX -> 92XXXXXXXXXXX).
 */
$waNumber = static function (string $phone): string {
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($digits, '0')) {
        $digits = '92' . substr($digits, 1);
    }
    return $digits;
};

// -----------------------------------------------------------------
// Filters (from GET, validated)
// -----------------------------------------------------------------
$filterCategory = trim((string) ($_GET['category'] ?? ''));
if ($filterCategory !== '' && !in_array($filterCategory, $categories, true)) {
    $filterCategory = '';
}
$search = trim((string) ($_GET['q'] ?? ''));

// -----------------------------------------------------------------
// Enquiry form handling
// -----------------------------------------------------------------
$enquiryErrors  = [];
$enquirySuccess = false;
$enquiryOld     = [
    'business_name'  => '',
    'contact_person' => '',
    'phone'          => '',
    'category'       => '',
    'message'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $enquiryOld['business_name']  = trim((string) ($_POST['business_name'] ?? ''));
    $enquiryOld['contact_person'] = trim((string) ($_POST['contact_person'] ?? ''));
    $enquiryOld['phone']          = trim((string) ($_POST['phone'] ?? ''));
    $enquiryOld['category']       = trim((string) ($_POST['category'] ?? ''));
    $enquiryOld['message']        = trim((string) ($_POST['message'] ?? ''));

    if ($enquiryOld['business_name'] === '') {
        $enquiryErrors[] = 'Business name is required.';
    } elseif (mb_strlen($enquiryOld['business_name']) > 150) {
        $enquiryErrors[] = 'Business name must be 150 characters or less.';
    }
    if (mb_strlen($enquiryOld['contact_person']) > 100) {
        $enquiryErrors[] = 'Contact person must be 100 characters or less.';
    }
    if ($enquiryOld['phone'] !== '' && mb_strlen($enquiryOld['phone']) > 20) {
        $enquiryErrors[] = 'Phone number must be 20 characters or less.';
    }
    if ($enquiryOld['category'] !== '' && !in_array($enquiryOld['category'], $categories, true)) {
        $enquiryErrors[] = 'Please choose a valid category.';
    }
    if (mb_strlen($enquiryOld['message']) > 2000) {
        $enquiryErrors[] = 'Message must be 2000 characters or less.';
    }

    if (empty($enquiryErrors)) {
        try {
            $stmt = db()->prepare(
                'INSERT INTO vendor_requests
                    (business_name, contact_person, phone, category, message, status)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $enquiryOld['business_name'],
                $enquiryOld['contact_person'] !== '' ? $enquiryOld['contact_person'] : null,
                $enquiryOld['phone'] !== '' ? $enquiryOld['phone'] : null,
                $enquiryOld['category'] !== '' ? $enquiryOld['category'] : null,
                $enquiryOld['message'] !== '' ? $enquiryOld['message'] : null,
                'new',
            ]);
            $enquirySuccess = true;
            $enquiryOld = [
                'business_name'  => '',
                'contact_person' => '',
                'phone'          => '',
                'category'       => '',
                'message'        => '',
            ];
        } catch (Throwable $e) {
            $enquiryErrors[] = 'We could not send your enquiry right now. Please try again later.';
        }
    }
}

// -----------------------------------------------------------------
// Vendor list: active and valid today, with optional filters.
// -----------------------------------------------------------------
$vendors = [];
try {
    $sql    = 'SELECT id, name, logo_path, category, discount_text, discount_percent,
                      description, address, city, phone, whatsapp, map_url
               FROM vendors
               WHERE is_active = 1
                 AND (valid_from IS NULL OR valid_from <= ?)
                 AND (valid_to IS NULL OR valid_to >= ?)';
    $params = [today(), today()];

    if ($filterCategory !== '') {
        $sql .= ' AND category = ?';
        $params[] = $filterCategory;
    }
    if ($search !== '') {
        $sql .= ' AND name LIKE ?';
        $params[] = '%' . $search . '%';
    }

    $sql .= ' ORDER BY sort_order ASC, name ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $vendors = $stmt->fetchAll();
} catch (Throwable $e) {
    $vendors = [];
}
$page_title       = 'Alliance Vendors';
$page_description = 'Alliance vendors of Jhang Elite Club: restaurants, pharmacies, gyms, clinics, clothing stores and more in Jhang offering discounts to club members.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'Alliance Vendors', 'url' => '/vendors.php'],
];
require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title text-center">Alliance <span class="gold">Vendors</span></h1>
        <p class="text-center text-muted mt-2 mb-4">
            Discounts are available to active members only. Vendors may scan your card&rsquo;s QR code to verify your membership.
        </p>

        <!-- Filters -->
        <form method="get" action="/vendors.php" class="row g-3 align-items-end mb-5">
            <div class="col-md-4">
                <label for="category" class="form-label">Category</label>
                <select class="form-select" id="category" name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category) ?>"<?= $filterCategory === $category ? ' selected' : '' ?>><?= e($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label for="q" class="form-label">Search by name</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= e($search) ?>" placeholder="e.g. Pharmacy">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-navy">Filter</button>
                <?php if ($filterCategory !== '' || $search !== ''): ?>
                    <a href="/vendors.php" class="btn btn-outline-gold">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($vendors)): ?>
            <div class="alert alert-light border text-center" role="alert">
                No vendors match your search right now. Please try a different category or search term.
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($vendors as $vendor): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="vendor-card">
                            <?php if (!empty($vendor['discount_percent'])): ?>
                                <div class="discount-ribbon"><?= e((string) $vendor['discount_percent']) ?>%<br>off</div>
                            <?php elseif (!empty($vendor['discount_text'])): ?>
                                <div class="discount-ribbon"><?= e($vendor['discount_text']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($vendor['logo_path'])): ?>
                                <img src="/<?= e(ltrim($vendor['logo_path'], '/')) ?>" alt="<?= e($vendor['name']) ?>">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center"
                                     style="height:180px;background:var(--jec-navy);color:var(--jec-gold);font-family:Georgia,serif;font-size:3rem;font-weight:700;">
                                    <?= e(mb_substr($vendor['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div class="p-3">
                                <h2 class="h5"><?= e($vendor['name']) ?></h2>
                                <p class="mb-2"><span class="badge bg-secondary"><?= e($vendor['category']) ?></span></p>
                                <?php if (!empty($vendor['description'])): ?>
                                    <p class="mt-2"><?= e($vendor['description']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($vendor['address']) || !empty($vendor['city'])): ?>
                                    <p class="text-muted mb-2">
                                        <?= e(trim(($vendor['address'] ?? '') . (!empty($vendor['address']) && !empty($vendor['city']) ? ', ' : '') . ($vendor['city'] ?? ''))) ?>
                                    </p>
                                <?php endif; ?>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <?php if (!empty($vendor['whatsapp'])): ?>
                                        <a class="btn btn-gold btn-sm" target="_blank" rel="noopener"
                                           href="https://wa.me/<?= e($waNumber($vendor['whatsapp'])) ?>">WhatsApp</a>
                                    <?php endif; ?>
                                    <?php if (!empty($vendor['map_url'])): ?>
                                        <a class="btn btn-outline-gold btn-sm" target="_blank" rel="noopener"
                                           href="<?= e($vendor['map_url']) ?>">Directions</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Become an alliance partner -->
<section class="py-5 section-light">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-7">
                <h2 class="section-title text-center">Become an <span class="gold">Alliance Partner</span></h2>
                <p class="text-center text-muted mt-2 mb-4">
                    Own a business in Jhang? Join the club as an alliance vendor and welcome our members with a discount.
                </p>

                <?php if ($enquirySuccess): ?>
                    <div class="alert alert-success" role="alert">
                        Thank you for your enquiry. The club will contact you soon to discuss becoming an alliance partner.
                    </div>
                <?php else: ?>
                    <?php if (!empty($enquiryErrors)): ?>
                        <div class="alert alert-danger" role="alert">
                            <ul class="mb-0">
                                <?php foreach ($enquiryErrors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="/vendors.php" class="form-card">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="business_name" class="form-label">Business Name *</label>
                            <input type="text" class="form-control" id="business_name" name="business_name" required
                                   maxlength="150" value="<?= e($enquiryOld['business_name']) ?>">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="contact_person" class="form-label">Contact Person</label>
                                <input type="text" class="form-control" id="contact_person" name="contact_person"
                                       maxlength="100" value="<?= e($enquiryOld['contact_person']) ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="phone" name="phone" maxlength="20"
                                       value="<?= e($enquiryOld['phone']) ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="enquiry_category" class="form-label">Category</label>
                            <select class="form-select" id="enquiry_category" name="category">
                                <option value="">Select a category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= e($category) ?>"<?= $enquiryOld['category'] === $category ? ' selected' : '' ?>><?= e($category) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message</label>
                            <textarea class="form-control" id="message" name="message" rows="4" maxlength="2000"><?= e($enquiryOld['message']) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-gold w-100">Send Enquiry</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
