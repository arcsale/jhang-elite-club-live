<?php
/**
 * Jhang Elite Club — Home page.
 *
 * Order: Hero, Welcome, Featured Alliance Vendors, How It Works,
 * Membership Plans + physical-card banner, Your Membership Card,
 * Ready to Join.
 *
 * Hero: one fixed static welcome headline and paragraph with a
 * working Get a Card button. Only the background images rotate
 * (2-second auto crossfade, gold Next/Back arrows and dots, the
 * timer resets on click). First background is the discount banner.
 * Featured vendors show 4 at a time with Next/Back arrows.
 */

declare(strict_types=1);

$page_title       = 'Home';
$page_description = 'Jhang Elite Club is a private membership club in Jhang, Punjab. One card gives you discounts at restaurants, pharmacies, gyms and more across the city.';
require __DIR__ . '/../includes/header.php';

// Plan fees and the yearly saving are computed from settings,
// never hard-coded.
$threeFee    = plan_price('three');
$sixFee      = plan_price('six');
$yearlyFee   = plan_price('yearly');
$sixSaving   = plan_saving('six');
$saving      = plan_saving('yearly');
$physicalFee = physical_card_fee();

// All active, currently valid alliance vendors, featured first.
// Rendered 4 at a time with Next/Back arrows.
$allVendors = [];
try {
    $stmt = db()->prepare(
        'SELECT id, name, logo_path, category, discount_text, discount_percent,
                description, address, city, phone, whatsapp, map_url
         FROM vendors
         WHERE is_active = 1
           AND (valid_from IS NULL OR valid_from <= ?)
           AND (valid_to IS NULL OR valid_to >= ?)
         ORDER BY is_featured DESC, sort_order ASC, name ASC'
    );
    $stmt->execute([today(), today()]);
    $allVendors = $stmt->fetchAll();
} catch (Throwable $e) {
    $allVendors = [];
}

$featuredPages = array_chunk($allVendors, 4);
$pageCount     = max(1, count($featuredPages));

// Sample card on the home page: the first approved member.
$sampleMember = null;
try {
    $stmt = db()->prepare(
        'SELECT * FROM members
         WHERE deleted_at IS NULL AND status = ? AND membership_id IS NOT NULL
         ORDER BY membership_id ASC LIMIT 1'
    );
    $stmt->execute(['approved']);
    $sampleMember = $stmt->fetch();
} catch (Throwable $e) {
    $sampleMember = null;
}

/** Normalise a Pakistani number for a wa.me link. */
$waNumber = static function (string $phone): string {
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($digits, '0')) {
        $digits = '92' . substr($digits, 1);
    }
    return $digits;
};
?>

<!-- Hero: one fixed text overlay; only the backgrounds rotate. -->
<section class="hero-slider" aria-label="Welcome">
    <div class="hero-slide active" style="background-image: url('/assets/img/discount-banner.webp');" role="img" aria-label="Membership discounts, save up to 30 percent"></div>
    <div class="hero-slide" style="background-image: url('/assets/img/hero-city.webp');" role="img" aria-label="Jhang city street at dusk"></div>
    <div class="hero-slide" style="background-image: url('/assets/img/building.jpg');" role="img" aria-label="Jhang Elite Club building"></div>
    <div class="hero-content container">
        <h1>Welcome to <span class="gold">Jhang Elite Club</span></h1>
        <p>A private membership club in Jhang. One card, discounts across the city.</p>
        <a href="/register.php" class="btn btn-gold btn-lg mt-3">Get a Card</a>
    </div>
    <button type="button" class="hero-arrow hero-prev" aria-label="Previous background">&#8249;</button>
    <button type="button" class="hero-arrow hero-next" aria-label="Next background">&#8250;</button>
    <div class="hero-dots"></div>
</section>

<!-- Welcome / intro -->
<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 text-center">
                <h2 class="section-title">Welcome to <span class="gold">Jhang Elite Club</span></h2>
                <p class="lead mt-3">
                    Jhang Elite Club is a private membership club for the people of
                    Jhang, Punjab. Members receive a personal membership card and
                    enjoy exclusive discounts at our alliance vendors across the
                    city, from restaurants and pharmacies to gyms and clothing
                    stores.
                </p>
                <p>
                    Membership is simple: apply online, pay the membership fee,
                    and receive your card once your application is approved. Your
                    card is verified by a QR code, so vendors can confirm your
                    membership in seconds.
                </p>
                <a href="/about.php" class="btn btn-navy mt-2">Learn More About the Club</a>
            </div>
        </div>
    </div>
</section>

<!-- Featured vendors: 4 at a time, Next/Back arrows. -->
<?php if (!empty($allVendors)): ?>
<section class="py-5 section-light">
    <div class="container">
        <h2 class="section-title text-center mb-4">Featured <span class="gold">Alliance Vendors</span></h2>
        <p class="text-center text-muted mb-5">A few of the places where members save. Discounts are available to active members only.</p>
        <div class="featured-wrap">
            <?php foreach ($featuredPages as $pageIndex => $pageVendors): ?>
                <div class="featured-page<?= $pageIndex === 0 ? ' active' : '' ?>" data-page="<?= (int) ($pageIndex + 1) ?>">
                    <div class="row g-4">
                        <?php foreach ($pageVendors as $vendor): ?>
                            <div class="col-md-6 col-lg-3">
                                <div class="vendor-card">
                                    <?php if (!empty($vendor['discount_percent'])): ?>
                                        <div class="discount-ribbon"><?= e((string) $vendor['discount_percent']) ?>%<br>off</div>
                                    <?php elseif (!empty($vendor['discount_text'])): ?>
                                        <div class="discount-ribbon"><?= e($vendor['discount_text']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($vendor['logo_path'])): ?>
                                        <img src="/<?= e(ltrim($vendor['logo_path'], '/')) ?>" alt="Banner of <?= e($vendor['name']) ?>">
                                    <?php else: ?>
                                        <div class="vendor-letter" aria-hidden="true"><?= e(vendor_initial((string) $vendor['name'])) ?></div>
                                    <?php endif; ?>
                                    <div class="p-3">
                                        <h3 class="h5"><?= e($vendor['name']) ?></h3>
                                        <p class="mb-1"><span class="badge bg-secondary"><?= e($vendor['category']) ?></span></p>
                                        <?php if (!empty($vendor['description'])): ?>
                                            <p class="mt-2 mb-0"><?= e($vendor['description']) ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($vendor['address']) || !empty($vendor['city'])): ?>
                                            <p class="text-muted mb-2 mt-2"><?= e(trim(($vendor['address'] ?? '') . (!empty($vendor['address']) && !empty($vendor['city']) ? ', ' : '') . ($vendor['city'] ?? ''))) ?></p>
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
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($pageCount > 1): ?>
            <div class="featured-pager d-flex justify-content-center align-items-center gap-3 mt-4">
                <button type="button" class="btn btn-gold featured-prev" aria-label="Previous vendors">&#8249; Back</button>
                <span class="featured-page-label">Page <span id="featuredPageNow">1</span> of <?= e((string) $pageCount) ?></span>
                <button type="button" class="btn btn-gold featured-next" aria-label="Next vendors">Next &#8250;</button>
            </div>
        <?php endif; ?>
        <div class="text-center mt-4">
            <a href="/vendors.php" class="btn btn-navy">View All Alliance Vendors</a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- How it works -->
<section class="py-5">
    <div class="container">
        <h2 class="section-title text-center mb-5">How It <span class="gold">Works</span></h2>
        <div class="row g-4 text-center">
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h4">1. Apply</h3>
                    <p>Fill in the online membership application with your details and a recent photo. It takes only a few minutes.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h4">2. Pay</h3>
                    <p>Pay the membership fee by QR code or bank transfer, then upload your payment screenshot and transaction ID.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h4">3. Get Your Card</h3>
                    <p>Once the club approves your application, you receive your membership card with its own QR code, ready to use at alliance vendors.</p>
                </div>
            </div>
        </div>
        <div class="text-center mt-4">
            <a href="/register.php" class="btn btn-gold btn-lg">Start Your Application</a>
        </div>
    </div>
</section>

<!-- Membership plans -->
<section class="py-5 section-light" id="plans">
    <div class="container">
        <h2 class="section-title text-center mb-4">Membership <span class="gold">Plans</span></h2>
        <p class="text-center text-muted mb-5">Choose the plan that suits you. All plans include your membership card and full access to member discounts.</p>
        <div class="row g-4 justify-content-center">
            <div class="col-md-4">
                <div class="plan-card">
                    <div class="plan-head">
                        <h3 class="h4 mb-0">3 Months</h3>
                    </div>
                    <div class="p-4 text-center">
                        <p class="plan-price mb-1"><?= e(money($threeFee)) ?></p>
                        <p class="text-muted">per 3 months</p>
                        <ul class="list-unstyled text-start">
                            <li>&#10003; Membership for 3 months</li>
                            <li>&#10003; Personal membership card</li>
                            <li>&#10003; Discounts at all alliance vendors</li>
                            <li>&#10003; QR code verification</li>
                        </ul>
                        <a href="/register.php?plan=three" class="btn btn-navy w-100 mt-3">Choose 3 Months</a>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="plan-card">
                    <div class="plan-head">
                        <h3 class="h4 mb-0">6 Months</h3>
                    </div>
                    <div class="p-4 text-center">
                        <p class="plan-price mb-1"><?= e(money($sixFee)) ?></p>
                        <p class="text-muted">per 6 months</p>
                        <?php if ($sixSaving['save'] > 0): ?>
                            <p class="plan-save">Save <?= e(money($sixSaving['save'])) ?> &mdash; <?= e((string) $sixSaving['percent']) ?>% OFF</p>
                        <?php endif; ?>
                        <ul class="list-unstyled text-start">
                            <li>&#10003; Membership for 6 months</li>
                            <li>&#10003; Personal membership card</li>
                            <li>&#10003; Discounts at all alliance vendors</li>
                            <li>&#10003; QR code verification</li>
                        </ul>
                        <a href="/register.php?plan=six" class="btn btn-navy w-100 mt-3">Choose 6 Months</a>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="plan-card featured">
                    <div class="plan-head">
                        <h3 class="h4 mb-0">Yearly</h3>
                    </div>
                    <div class="p-4 text-center">
                        <p class="plan-price mb-1"><?= e(money($yearlyFee)) ?></p>
                        <p class="text-muted">per year</p>
                        <?php if ($saving['save'] > 0): ?>
                            <p class="plan-save">Save <?= e(money($saving['save'])) ?> &mdash; <?= e((string) $saving['percent']) ?>% OFF</p>
                        <?php endif; ?>
                        <ul class="list-unstyled text-start">
                            <li>&#10003; Membership for 12 months</li>
                            <li>&#10003; Personal membership card</li>
                            <li>&#10003; Discounts at all alliance vendors</li>
                            <li>&#10003; QR code verification</li>
                            <li>&#10003; Best value, a full year of savings</li>
                        </ul>
                        <a href="/register.php?plan=yearly" class="btn btn-gold w-100 mt-3">Choose Yearly</a>
                    </div>
                </div>
            </div>
        </div>
        <!-- Physical printed card banner: +Rs. 500, printed and delivered. -->
        <div class="alert alert-warning border mt-4 mb-0" role="alert">
            <strong>Want your card printed and delivered?</strong>
            Add <strong><?= e(money($physicalFee)) ?></strong> when you register and we will print
            your membership card and deliver it to your address.
            <a href="/register.php" class="alert-link">Register now</a>
        </div>
    </div>
</section>

<!-- Your Membership Card -->
<?php if ($sampleMember !== false && $sampleMember !== null): ?>
    <?php require_once __DIR__ . '/admin/_card_partial.php'; ?>
    <?php card_print_styles(); ?>
    <section class="py-5">
        <div class="container text-center">
            <h2 class="section-title mb-4">Your <span class="gold">Membership Card</span></h2>
            <p class="text-muted mb-4">Every member receives a personal card like this one. Tap the card or the button below to see the back.</p>
            <?php render_flip_card($sampleMember); ?>
            <div class="mt-4">
                <a href="/verify.php?id=<?= e($sampleMember['membership_id']) ?>&amp;t=<?= e($sampleMember['verify_token']) ?>" class="btn btn-navy">Verify This Card</a>
                <a href="/register.php" class="btn btn-gold ms-2">Get Your Card</a>
            </div>
        </div>
    </section>
<?php endif; ?>

<!-- Contact CTA -->
<section class="py-5">
    <div class="container">
        <div class="form-card text-center">
            <h2 class="section-title">Ready to Join?</h2>
            <p class="mt-3">Become a member of Jhang Elite Club today and start saving across Jhang.</p>
            <a href="/register.php" class="btn btn-gold btn-lg">Register Now</a>
            <a href="/contact.php" class="btn btn-navy btn-lg ms-2">Contact Us</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
