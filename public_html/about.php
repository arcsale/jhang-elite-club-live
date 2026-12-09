<?php
/**
 * Jhang Elite Club — About page.
 *
 * What the club is, what members get, who can join, and the
 * membership fee plans (computed from settings, never hard-coded).
 */

declare(strict_types=1);

$page_title       = 'About';
$page_description = 'About Jhang Elite Club: a private membership club in Jhang, Punjab. Member discounts, a personal membership card and simple honest pricing.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'About', 'url' => '/about.php'],
];
require __DIR__ . '/../includes/header.php';

$threeFee   = plan_price('three');
$sixFee     = plan_price('six');
$yearlyFee  = plan_price('yearly');
$sixSaving  = plan_saving('six');
$saving     = plan_saving('yearly');
$physicalFee = physical_card_fee();
?>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <h1 class="section-title text-center">About <span class="gold">Jhang Elite Club</span></h1>
                <p class="lead mt-4">
                    Jhang Elite Club is a private membership club based in Jhang,
                    Punjab, Pakistan. It was created to bring the people of Jhang
                    together under one card — a card that opens the door to
                    exclusive discounts at trusted businesses across the city.
                </p>
                <p>
                    Our members carry a personal membership card with a unique
                    membership number and a QR code. At any alliance vendor, the
                    card is scanned to verify the membership in seconds, and the
                    member discount is applied straight away.
                </p>
            </div>
        </div>
    </div>
</section>

<section class="py-5 section-light">
    <div class="container">
        <h2 class="section-title text-center mb-5">What Members <span class="gold">Get</span></h2>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h5">Discounts at Alliance Vendors</h3>
                    <p>Exclusive member discounts at restaurants, pharmacies, gyms, clothing stores, clinics, salons and hotels across Jhang.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h5">Personal Membership Card</h3>
                    <p>A printed membership card with your name, membership number and a QR code that vendors scan to verify your membership.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-card h-100">
                    <h3 class="h5">Simple, Honest Pricing</h3>
                    <p>One clear fee — 3, 6 or 12 months. No hidden charges. Longer plans cost less: 6 months saves 20%, yearly saves 30% compared with 3-month plans. A printed card can be delivered for an extra Rs. 500.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <h2 class="section-title text-center mb-4">Who Can <span class="gold">Join</span></h2>
                <p>
                    Membership is open to anyone aged 18 years or older. To apply,
                    you need a valid Pakistani mobile number, the last 4 digits of
                    your CNIC, a recent photo for your membership card, and the
                    membership fee. Your full CNIC number is never asked for.
                </p>
                <p>
                    Every application is reviewed by the club. Once approved, your
                    membership card is issued and you can start using your member
                    discounts right away.
                </p>
            </div>
        </div>
    </div>
</section>

<section class="py-5 section-light">
    <div class="container">
        <h2 class="section-title text-center mb-4">Membership <span class="gold">Fees</span></h2>
        <div class="row g-4 justify-content-center">
            <div class="col-md-4">
                <div class="plan-card">
                    <div class="plan-head">
                        <h3 class="h4 mb-0">3 Months</h3>
                    </div>
                    <div class="p-4 text-center">
                        <p class="plan-price mb-1"><?= e(money($threeFee)) ?></p>
                        <p class="text-muted">per 3 months — membership for 3 months</p>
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
                        <p class="text-muted">per 6 months — membership for 6 months</p>
                        <?php if ($sixSaving['save'] > 0): ?>
                            <p class="plan-save">Save <?= e(money($sixSaving['save'])) ?> &mdash; <?= e((string) $sixSaving['percent']) ?>% OFF</p>
                        <?php endif; ?>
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
                        <p class="text-muted">per year — membership for 12 months</p>
                        <?php if ($saving['save'] > 0): ?>
                            <p class="plan-save">Save <?= e(money($saving['save'])) ?> &mdash; <?= e((string) $saving['percent']) ?>% OFF compared with 3-month plans</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="alert alert-warning border text-center mt-4 mb-0" role="alert">
            <strong>Want your card printed and delivered?</strong>
            Add <strong><?= e(money($physicalFee)) ?></strong> when you register and we will print
            your membership card and deliver it to your address.
        </div>
        <div class="text-center mt-5">
            <a href="/register.php" class="btn btn-gold btn-lg">Become a Member</a>
            <a href="/vendors.php" class="btn btn-navy btn-lg ms-2">See Alliance Vendors</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
