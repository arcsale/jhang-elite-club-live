<?php
/**
 * Jhang Elite Club — Contact page.
 *
 * Club contact details from settings, with Call, WhatsApp and
 * Email buttons, social links, and a Google Maps embed shown only
 * when a map URL is configured in settings.
 */

declare(strict_types=1);

$page_title       = 'Contact';
$page_description = 'Contact Jhang Elite Club in Jhang, Punjab: call, WhatsApp or email the club about membership, your card or becoming an alliance vendor.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'Contact', 'url' => '/contact.php'],
];
require __DIR__ . '/../includes/header.php';

$clubName     = settings_get('club_name', 'Jhang Elite Club');
$clubAddress  = settings_get('club_address', 'Jhang, Punjab, Pakistan');
$clubPhone    = (string) settings_get('club_phone', '');
$clubWhatsapp = (string) settings_get('club_whatsapp', '');
$clubEmail    = (string) settings_get('club_email', '');
$clubMapUrl   = (string) settings_get('club_map_url', '');
$clubFacebook = (string) settings_get('club_facebook', '');
$clubInstagram = (string) settings_get('club_instagram', '');

// Normalise a Pakistani number for a wa.me link.
$waNumber = '';
if ($clubWhatsapp !== '') {
    $digits = preg_replace('/[^0-9]/', '', $clubWhatsapp);
    $waNumber = str_starts_with($digits, '0') ? '92' . substr($digits, 1) : $digits;
}
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title text-center">Contact <span class="gold">Us</span></h1>
        <p class="text-center text-muted mt-2 mb-5">
            Questions about membership, your card, or becoming an alliance vendor? Get in touch with the club.
        </p>

        <div class="row g-4 justify-content-center">
            <div class="col-lg-6">
                <div class="form-card h-100">
                    <h2 class="h4 mb-3"><?= e($clubName) ?></h2>
                    <ul class="list-unstyled">
                        <li class="mb-2"><strong>Address:</strong> <?= e($clubAddress) ?></li>
                        <?php if ($clubPhone !== ''): ?>
                            <li class="mb-2"><strong>Phone:</strong> <?= e($clubPhone) ?></li>
                        <?php endif; ?>
                        <?php if ($clubWhatsapp !== ''): ?>
                            <li class="mb-2"><strong>WhatsApp:</strong> <?= e($clubWhatsapp) ?></li>
                        <?php endif; ?>
                        <?php if ($clubEmail !== ''): ?>
                            <li class="mb-2"><strong>Email:</strong> <?= e($clubEmail) ?></li>
                        <?php endif; ?>
                    </ul>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <?php if ($clubPhone !== ''): ?>
                            <a class="btn btn-navy" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $clubPhone)) ?>">Call Us</a>
                        <?php endif; ?>
                        <?php if ($waNumber !== ''): ?>
                            <a class="btn btn-gold" target="_blank" rel="noopener" href="https://wa.me/<?= e($waNumber) ?>">WhatsApp</a>
                        <?php endif; ?>
                        <?php if ($clubEmail !== ''): ?>
                            <a class="btn btn-outline-gold" href="mailto:<?= e($clubEmail) ?>">Email Us</a>
                        <?php endif; ?>
                    </div>

                    <hr class="my-4">
                    <h3 class="h5">Follow the Club</h3>
                    <div class="d-flex gap-3">
                        <a href="<?= $clubFacebook !== '' ? e($clubFacebook) : '#' ?>"<?= $clubFacebook !== '' ? ' target="_blank" rel="noopener"' : '' ?>>Facebook</a>
                        <a href="<?= $clubInstagram !== '' ? e($clubInstagram) : '#' ?>"<?= $clubInstagram !== '' ? ' target="_blank" rel="noopener"' : '' ?>>Instagram</a>
                        <?php if ($waNumber !== ''): ?>
                            <a href="https://wa.me/<?= e($waNumber) ?>" target="_blank" rel="noopener">WhatsApp</a>
                        <?php else: ?>
                            <a href="#">WhatsApp</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <?php if ($clubMapUrl !== ''): ?>
                    <div class="form-card h-100 p-0 overflow-hidden">
                        <iframe src="<?= e($clubMapUrl) ?>" width="100%" height="100%" style="min-height: 380px; border: 0;"
                                loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                                title="Map — <?= e($clubName) ?>" allowfullscreen></iframe>
                    </div>
                <?php else: ?>
                    <div class="form-card h-100">
                        <h2 class="h4 mb-3">Visit the Club</h2>
                        <p><?= e($clubAddress) ?></p>
                        <p class="text-muted">
                            Membership applications are made online through the
                            <a href="/register.php">registration form</a>. For anything
                            else, call or message the club using the details on this page.
                        </p>
                        <a href="/register.php" class="btn btn-gold">Become a Member</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
