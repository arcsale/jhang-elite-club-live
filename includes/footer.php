<?php
/**
 * Jhang Elite Club — Public layout footer.
 * Closes <main> opened in includes/header.php.
 *
 * Contact Info has exactly three rows: Email Us, WhatsApp and
 * Visit Us. The Follow Us row uses the club-name social links
 * until the real page links are supplied.
 */
$clubName     = settings_get('club_name', 'Jhang Elite Club');
$clubAddress  = settings_get('club_address', 'Jhang, Punjab, Pakistan');
$clubWhatsapp = settings_get('club_whatsapp', '');
$clubEmail    = settings_get('club_email', '');

// Normalise a Pakistani number for a wa.me link (03XXXXXXXXX -> 92XXXXXXXXXXX).
$waNumber = '';
if ($clubWhatsapp !== '') {
    $digits = preg_replace('/[^0-9]/', '', $clubWhatsapp);
    $waNumber = str_starts_with($digits, '0') ? '92' . substr($digits, 1) : $digits;
}

$mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($clubAddress);
?>
</main>
<footer class="jec-footer">
    <div class="container py-5">
        <div class="row g-4">
            <div class="col-md-4">
                <div class="d-flex align-items-center mb-3">
                    <span class="logo-circle"><img src="/assets/img/logo.png" alt="Jhang Elite Club logo" width="40" height="40"></span>
                    <span class="brand-text ms-2">Jhang <span class="brand-gold">Elite Club</span></span>
                </div>
                <p class="footer-text">A private membership club in Jhang. Members enjoy exclusive discounts at alliance vendors across the city.</p>
            </div>
            <div class="col-md-4">
                <h5 class="footer-heading">Quick Links</h5>
                <ul class="list-unstyled footer-links">
                    <li><a href="/index.php">Home</a></li>
                    <li><a href="/about.php">About</a></li>
                    <li><a href="/register.php">Become a Member</a></li>
                    <li><a href="/vendors.php">Alliance Vendors</a></li>
                    <li><a href="/verify.php">Verify Membership</a></li>
                    <li><a href="/contact.php">Contact</a></li>
                </ul>
            </div>
            <div class="col-md-4">
                <h5 class="footer-heading">Contact Info</h5>
                <ul class="list-unstyled footer-contact">
                    <?php if ($clubEmail !== ''): ?>
                        <li><strong>Email Us:</strong> <a href="mailto:<?= e($clubEmail) ?>"><?= e($clubEmail) ?></a></li>
                    <?php endif; ?>
                    <?php if ($clubWhatsapp !== ''): ?>
                        <li><strong>WhatsApp:</strong> <a href="https://wa.me/<?= e($waNumber) ?>" target="_blank" rel="noopener"><?= e($clubWhatsapp) ?></a></li>
                    <?php endif; ?>
                    <li><strong>Visit Us:</strong> <a href="<?= e($mapsUrl) ?>" target="_blank" rel="noopener"><?= e($clubAddress) ?></a></li>
                </ul>
                <h5 class="footer-heading mt-4">Follow Us</h5>
                <div class="footer-social">
                    <a href="https://facebook.com/jhangeliteclub" target="_blank" rel="noopener" aria-label="Facebook">Facebook</a>
                    <a href="https://tiktok.com/@jhangeliteclub" target="_blank" rel="noopener" aria-label="TikTok">TikTok</a>
                    <a href="https://linkedin.com/company/jhang-elite-club" target="_blank" rel="noopener" aria-label="LinkedIn">LinkedIn</a>
                    <a href="https://twitter.com/jhangeliteclub" target="_blank" rel="noopener" aria-label="Twitter / X">Twitter / X</a>
                </div>
            </div>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center py-3">
            <span>&copy; 2026 <?= e($clubName) ?>. All rights reserved.</span>
            <span><a href="/verify.php">Verify Membership</a> &middot; <a href="/admin/login.php">Admin Login</a></span>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="/assets/js/main.js"></script>
</body>
</html>
