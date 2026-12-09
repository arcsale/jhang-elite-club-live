<?php
/**
 * Jhang Elite Club — Admin: settings.php (Super Admin only)
 *
 * Fees, grace period, club contact details, payment QR / account
 * details, card terms, club logo and the authorised signature.
 * Fees are always read through plan_price() / plan_saving(), so
 * changing them here updates every page automatically.
 *
 * Also holds the SMTP settings used to send the welcome email when
 * a member is approved, plus a "Send Test Email" button that tries
 * the typed values without saving them first.
 *
 * Note: the club logo must keep the fixed filename assets/img/logo.png
 * (the headers reference that exact path), so it is saved with GD as
 * a PNG instead of using upload_image(), which generates a random
 * filename.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/mailer.php';

require_super_admin();

$admin  = current_admin();
$errors = [];
$flash  = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$keys = [
    'fee_3months', 'fee_6months', 'fee_12months', 'physical_card_fee',
    'admission_fee', 'grace_period_days',
    'club_name', 'club_address', 'club_phone', 'club_whatsapp', 'club_email',
    'admin_email', 'card_terms',
    'smtp_host', 'smtp_port', 'smtp_user', 'smtp_encryption',
    'smtp_from_email', 'smtp_from_name',
];
// The SMTP password is kept out of $keys on purpose: the form never
// shows it, and an empty password field must keep the saved value
// instead of wiping it.
$smtpPassSaved = settings_get('smtp_pass', '') !== '';

$values = [];

foreach ($keys as $key) {
    $values[$key] = settings_get($key, '');
}

$values['payment_qr_path'] = settings_get('payment_qr_path', '');
$values['signature_path']  = settings_get('signature_path', '');
$values['payment_methods'] = payment_methods_list();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // --- Test email (action=test_email): tries the typed SMTP values
    //     (or the saved password when the field is left blank) and
    //     reports the result. Nothing is saved by this action. ---
    if (($_POST['action'] ?? '') === 'test_email') {
        $smtpTest = [
            'smtp_host'       => trim($_POST['smtp_host'] ?? ''),
            'smtp_port'       => trim($_POST['smtp_port'] ?? ''),
            'smtp_user'       => trim($_POST['smtp_user'] ?? ''),
            'smtp_pass'       => trim($_POST['smtp_pass'] ?? '') !== '' ? trim($_POST['smtp_pass'] ?? '') : (string) settings_get('smtp_pass', ''),
            'smtp_encryption' => trim($_POST['smtp_encryption'] ?? 'tls'),
            'smtp_from_email' => trim($_POST['smtp_from_email'] ?? ''),
            'smtp_from_name'  => trim($_POST['smtp_from_name'] ?? ''),
        ];
        // Keep the typed values visible in the form after the test.
        foreach ($smtpTest as $smtpKey => $smtpValue) {
            if ($smtpKey !== 'smtp_pass') {
                $values[$smtpKey] = $smtpValue;
            }
        }
        foreach (['fee_3months', 'fee_6months', 'fee_12months', 'physical_card_fee', 'admission_fee', 'grace_period_days', 'club_name', 'club_address', 'club_phone', 'club_whatsapp', 'club_email', 'admin_email', 'card_terms'] as $keepKey) {
            $values[$keepKey] = trim($_POST[$keepKey] ?? '');
        }

        $testTo = $values['admin_email'] !== '' ? $values['admin_email'] : (string) settings_get('club_email', '');

        if ($testTo === '' || filter_var($testTo, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Enter an admin notification email first, so the test email has somewhere to go.';
        } elseif ($smtpTest['smtp_port'] !== '' && (preg_match('/^[0-9]+$/', $smtpTest['smtp_port']) !== 1 || (int) $smtpTest['smtp_port'] < 1 || (int) $smtpTest['smtp_port'] > 65535)) {
            $errors[] = 'SMTP port must be a number between 1 and 65535.';
        } elseif (!in_array(strtolower($smtpTest['smtp_encryption']), ['tls', 'ssl', 'none'], true)) {
            $errors[] = 'SMTP encryption must be tls, ssl or none.';
        } else {
            $test = send_email(
                $testTo,
                'Jhang Elite Club test email',
                "Hello,\n\nThis is a test email from Jhang Elite Club. Your email settings are working.\n\nJhang Elite Club\nhttps://jhangeliteclub.com",
                '<p>Hello,</p><p>This is a test email from Jhang Elite Club. Your email settings are working.</p><p>Jhang Elite Club<br>https://jhangeliteclub.com</p>',
                $smtpTest
            );

            if ($test['ok']) {
                $flash = 'Test email sent to ' . $testTo . ' using ' . $test['transport'] . '.';
            } else {
                $errors[] = 'The test email could not be sent: ' . $test['error'];
            }
        }
    } else {
    $values['fee_3months']             = trim($_POST['fee_3months'] ?? '');
    $values['fee_6months']             = trim($_POST['fee_6months'] ?? '');
    $values['fee_12months']            = trim($_POST['fee_12months'] ?? '');
    $values['physical_card_fee']       = trim($_POST['physical_card_fee'] ?? '');
    $values['admission_fee']           = trim($_POST['admission_fee'] ?? '');
    $values['grace_period_days']       = trim($_POST['grace_period_days'] ?? '');
    $values['club_name']               = trim($_POST['club_name'] ?? '');
    $values['club_address']            = trim($_POST['club_address'] ?? '');
    $values['club_phone']              = trim($_POST['club_phone'] ?? '');
    $values['club_whatsapp']           = trim($_POST['club_whatsapp'] ?? '');
    $values['club_email']              = trim($_POST['club_email'] ?? '');
    $values['admin_email']             = trim($_POST['admin_email'] ?? '');
    $values['card_terms']              = trim($_POST['card_terms'] ?? '');
    $values['smtp_host']               = trim($_POST['smtp_host'] ?? '');
    $values['smtp_port']               = trim($_POST['smtp_port'] ?? '');
    $values['smtp_user']               = trim($_POST['smtp_user'] ?? '');
    $values['smtp_encryption']         = trim($_POST['smtp_encryption'] ?? 'tls');
    $values['smtp_from_email']         = trim($_POST['smtp_from_email'] ?? '');
    $values['smtp_from_name']          = trim($_POST['smtp_from_name'] ?? '');
    $smtpPassPosted = trim($_POST['smtp_pass'] ?? '');

    foreach (['fee_3months', 'fee_6months', 'fee_12months', 'physical_card_fee', 'admission_fee'] as $feeKey) {
        if (preg_match('/^[0-9]+$/', $values[$feeKey]) !== 1 || (int) $values[$feeKey] < 0) {
            $errors[] = ucfirst(str_replace('_', ' ', $feeKey)) . ' must be a whole number of rupees (0 or more).';
        }
    }

    if (preg_match('/^[0-9]+$/', $values['grace_period_days']) !== 1 || (int) $values['grace_period_days'] < 0 || (int) $values['grace_period_days'] > 90) {
        $errors[] = 'Grace period must be between 0 and 90 days.';
    }

    if ($values['club_name'] === '') {
        $errors[] = 'Club name is required.';
    }

    if ($values['club_email'] !== '' && !filter_var($values['club_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid club email address.';
    }

    if ($values['admin_email'] !== '' && !filter_var($values['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid admin notification email address.';
    }

    if ($values['smtp_port'] !== '' && (preg_match('/^[0-9]+$/', $values['smtp_port']) !== 1 || (int) $values['smtp_port'] < 1 || (int) $values['smtp_port'] > 65535)) {
        $errors[] = 'SMTP port must be a number between 1 and 65535.';
    }

    if (!in_array(strtolower($values['smtp_encryption']), ['tls', 'ssl', 'none'], true)) {
        $errors[] = 'SMTP encryption must be tls, ssl or none.';
    }

    if ($values['smtp_from_email'] !== '' && !filter_var($values['smtp_from_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid from email address.';
    }

    // Payment methods: rows of method name / account title / number.
    $pmRows = [];
    foreach ((array) ($_POST['pm'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $pmName   = trim((string) ($row['name'] ?? ''));
        $pmTitle  = trim((string) ($row['title'] ?? ''));
        $pmNumber = trim((string) ($row['number'] ?? ''));

        if ($pmName === '' && $pmTitle === '' && $pmNumber === '') {
            continue;
        }
        if ($pmName === '' || $pmNumber === '') {
            $errors[] = 'Each payment method needs a method name and an account number.';
            continue;
        }
        if (mb_strlen($pmName) > 100 || mb_strlen($pmTitle) > 100 || mb_strlen($pmNumber) > 100) {
            $errors[] = 'Payment method fields must be 100 characters or less.';
            continue;
        }
        $pmRows[] = ['name' => $pmName, 'title' => $pmTitle, 'number' => $pmNumber];
    }
    $values['payment_methods'] = $pmRows;

    // Payment QR image.
    if ($errors === [] && !empty($_POST['remove_payment_qr']) && $values['payment_qr_path'] !== '') {
        if (str_starts_with($values['payment_qr_path'], 'uploads/')) {
            @unlink(PUBLIC_PATH . '/' . $values['payment_qr_path']);
        }
        $values['payment_qr_path'] = '';
    }

    if ($errors === [] && !empty($_FILES['payment_qr']) && $_FILES['payment_qr']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $values['payment_qr_path'] = upload_screenshot($_FILES['payment_qr'], UPLOAD_DIR . '/settings');
        } catch (Exception $e) {
            $errors[] = 'Payment QR: ' . $e->getMessage();
        }
    }

    // Authorised signature image.
    if ($errors === [] && !empty($_FILES['signature']) && $_FILES['signature']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $values['signature_path'] = upload_screenshot($_FILES['signature'], UPLOAD_DIR . '/settings');
        } catch (Exception $e) {
            $errors[] = 'Signature: ' . $e->getMessage();
        }
    }

    // Club logo: fixed filename assets/img/logo.png, saved as PNG via GD.
    if ($errors === [] && !empty($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $loaded = upload_image_load($_FILES['logo']);
            $target = PUBLIC_PATH . '/assets/img/logo.png';

            if (!imagepng($loaded['image'], $target)) {
                throw new Exception('Could not save the logo file.');
            }

            imagedestroy($loaded['image']);
        } catch (Exception $e) {
            $errors[] = 'Logo: ' . $e->getMessage();
        }
    }

    if ($errors === []) {
        foreach ($keys as $key) {
            settings_set($key, $values[$key]);
        }

        // Save a new SMTP password only when one was typed; an empty
        // field keeps the saved password.
        if ($smtpPassPosted !== '') {
            settings_set('smtp_pass', $smtpPassPosted);
        }

        settings_set('payment_qr_path', $values['payment_qr_path']);
        settings_set('signature_path', $values['signature_path']);
        settings_set('payment_methods', json_encode($values['payment_methods']));
        log_activity((int) $admin['id'], 'settings.updated', 'settings', null, [
            'fee_3months' => $values['fee_3months'],
            'fee_6months' => $values['fee_6months'],
            'fee_12months' => $values['fee_12months'],
            'physical_card_fee' => $values['physical_card_fee'],
        ]);
        $_SESSION['flash'] = 'Settings saved.';
        redirect('/admin/settings.php');
    }
    }
}

$saving6 = plan_saving('six');
$saving = plan_saving('yearly');

$page_title = 'Settings';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($flash !== ''): ?><div class="alert alert-success" role="alert"><?= e($flash) ?></div><?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="/admin/settings.php" enctype="multipart/form-data" novalidate id="settingsForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" id="settingsAction" value="save">

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Fees</h2></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="fee_3months" class="form-label">3 Months Fee (Rs.)</label>
                    <input type="number" class="form-control" id="fee_3months" name="fee_3months" min="0" step="1" required value="<?= e($values['fee_3months']) ?>">
                </div>
                <div class="col-md-3">
                    <label for="fee_6months" class="form-label">6 Months Fee (Rs.)</label>
                    <input type="number" class="form-control" id="fee_6months" name="fee_6months" min="0" step="1" required value="<?= e($values['fee_6months']) ?>">
                </div>
                <div class="col-md-3">
                    <label for="fee_12months" class="form-label">Yearly Fee (Rs.)</label>
                    <input type="number" class="form-control" id="fee_12months" name="fee_12months" min="0" step="1" required value="<?= e($values['fee_12months']) ?>">
                </div>
                <div class="col-md-3">
                    <label for="physical_card_fee" class="form-label">Physical Printed Card Fee (Rs.)</label>
                    <input type="number" class="form-control" id="physical_card_fee" name="physical_card_fee" min="0" step="1" required value="<?= e($values['physical_card_fee']) ?>">
                    <div class="form-text">One-time fee for printing and delivering the physical card.</div>
                </div>
                <div class="col-md-4">
                    <label for="admission_fee" class="form-label">Admission Fee (Rs.)</label>
                    <input type="number" class="form-control" id="admission_fee" name="admission_fee" min="0" step="1" value="<?= e($values['admission_fee']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="grace_period_days" class="form-label">Grace Period (days)</label>
                    <input type="number" class="form-control" id="grace_period_days" name="grace_period_days" min="0" max="90" required value="<?= e($values['grace_period_days']) ?>">
                    <div class="form-text">Days after paid_until during which a member still counts as Active.</div>
                </div>
            </div>
            <p class="mt-3 mb-0" id="saving_note">
                6 Months saving: <strong><?= e(money($saving6['save'])) ?> (<?= e($saving6['percent']) ?>% OFF)</strong>
                &nbsp;·&nbsp; Yearly saving: <strong><?= e(money($saving['save'])) ?> (<?= e($saving['percent']) ?>% OFF)</strong>
                — computed from the 3-month fee above (6 months vs two 3-month plans, yearly vs four).
            </p>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Club Information</h2></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="club_name" class="form-label">Club Name</label>
                    <input type="text" class="form-control" id="club_name" name="club_name" required maxlength="100" value="<?= e($values['club_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="club_address" class="form-label">Address</label>
                    <input type="text" class="form-control" id="club_address" name="club_address" maxlength="255" value="<?= e($values['club_address']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="club_phone" class="form-label">Phone</label>
                    <input type="tel" class="form-control" id="club_phone" name="club_phone" maxlength="20" value="<?= e($values['club_phone']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="club_whatsapp" class="form-label">WhatsApp</label>
                    <input type="tel" class="form-control" id="club_whatsapp" name="club_whatsapp" maxlength="20" value="<?= e($values['club_whatsapp']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="club_email" class="form-label">Club Email</label>
                    <input type="email" class="form-control" id="club_email" name="club_email" maxlength="150" value="<?= e($values['club_email']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="admin_email" class="form-label">Admin Notification Email</label>
                    <input type="email" class="form-control" id="admin_email" name="admin_email" maxlength="150" value="<?= e($values['admin_email']) ?>">
                    <div class="form-text">Receives admin notifications (e.g. new applications).</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Email (SMTP) — Welcome Emails</h2></div>
        <div class="card-body">
            <p class="text-muted">Used to send the welcome email when a member is approved. Fill in the SMTP details of the club email account. The password is never shown; leave it blank to keep the saved password. Leave the host empty to use the server mail transport instead.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="smtp_host" class="form-label">SMTP Host</label>
                    <input type="text" class="form-control" id="smtp_host" name="smtp_host" maxlength="255" value="<?= e($values['smtp_host']) ?>" placeholder="e.g. mail.jhangeliteclub.com">
                </div>
                <div class="col-md-3">
                    <label for="smtp_port" class="form-label">SMTP Port</label>
                    <input type="number" class="form-control" id="smtp_port" name="smtp_port" min="1" max="65535" value="<?= e($values['smtp_port']) ?>">
                </div>
                <div class="col-md-3">
                    <label for="smtp_encryption" class="form-label">Encryption</label>
                    <select class="form-select" id="smtp_encryption" name="smtp_encryption">
                        <option value="tls"<?= $values['smtp_encryption'] === 'tls' ? ' selected' : '' ?>>TLS</option>
                        <option value="ssl"<?= $values['smtp_encryption'] === 'ssl' ? ' selected' : '' ?>>SSL</option>
                        <option value="none"<?= $values['smtp_encryption'] === 'none' ? ' selected' : '' ?>>None</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="smtp_user" class="form-label">SMTP Username</label>
                    <input type="text" class="form-control" id="smtp_user" name="smtp_user" maxlength="150" value="<?= e($values['smtp_user']) ?>" placeholder="e.g. admin@jhangeliteclub.com">
                </div>
                <div class="col-md-6">
                    <label for="smtp_pass" class="form-label">SMTP Password</label>
                    <input type="password" class="form-control" id="smtp_pass" name="smtp_pass" maxlength="255" value="" autocomplete="new-password" placeholder="<?= $smtpPassSaved ? 'Saved. Leave blank to keep it.' : 'Enter the SMTP password' ?>">
                </div>
                <div class="col-md-6">
                    <label for="smtp_from_email" class="form-label">From Email</label>
                    <input type="email" class="form-control" id="smtp_from_email" name="smtp_from_email" maxlength="150" value="<?= e($values['smtp_from_email']) ?>" placeholder="e.g. admin@jhangeliteclub.com">
                    <div class="form-text">Leave empty to use the club email above.</div>
                </div>
                <div class="col-md-6">
                    <label for="smtp_from_name" class="form-label">From Name</label>
                    <input type="text" class="form-control" id="smtp_from_name" name="smtp_from_name" maxlength="100" value="<?= e($values['smtp_from_name']) ?>">
                </div>
            </div>
            <button type="button" id="testEmailBtn" class="btn btn-outline-secondary mt-3">Send Test Email</button>
            <span class="form-text ms-2">Sends a test email to the admin notification email using the values above, without saving.</span>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Payment Methods</h2></div>
        <div class="card-body">
            <p class="text-muted">These payment methods are shown on the Register page where members send their payment. Upload the payment QR code and add one or more accounts, such as JazzCash, Easypaisa or a bank account.</p>
            <?php if ($values['payment_qr_path'] !== ''): ?>
                <p>Current payment QR:<br><img src="/<?= e($values['payment_qr_path']) ?>" alt="Payment QR code" style="max-height: 160px;" class="rounded border"></p>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="remove_payment_qr" name="remove_payment_qr" value="1">
                    <label class="form-check-label" for="remove_payment_qr">Remove QR code</label>
                </div>
            <?php endif; ?>
            <div class="mb-3">
                <label for="payment_qr" class="form-label">Payment QR Image</label>
                <input type="file" class="form-control" id="payment_qr" name="payment_qr" accept="image/jpeg,image/png,image/webp" data-preview="#qrPreview">
                <div class="form-text">JPG, PNG or WebP, up to 2 MB. Uploading replaces the current QR.</div>
                <img id="qrPreview" class="img-preview mt-2" style="display:none;" alt="Payment QR preview">
            </div>
            <div id="paymentMethods">
                <?php foreach ($values['payment_methods'] as $i => $pm): ?>
                    <div class="row g-2 align-items-end mb-2 pm-row">
                        <div class="col-md-3">
                            <label class="form-label">Method Name</label>
                            <input type="text" class="form-control" name="pm[<?= (int) $i ?>][name]" maxlength="100" placeholder="e.g. JazzCash" value="<?= e($pm['name']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Account Title</label>
                            <input type="text" class="form-control" name="pm[<?= (int) $i ?>][title]" maxlength="100" placeholder="e.g. Jhang Elite Club" value="<?= e($pm['title']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Account Number</label>
                            <input type="text" class="form-control" name="pm[<?= (int) $i ?>][number]" maxlength="100" placeholder="e.g. 03188697700" value="<?= e($pm['number']) ?>">
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-outline-danger pm-remove">Remove</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-outline-secondary" id="pmAdd">Add Payment Method</button>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Card &amp; Branding</h2></div>
        <div class="card-body">
            <div class="mb-3">
                <label for="card_terms" class="form-label">Card Back Terms</label>
                <textarea class="form-control" id="card_terms" name="card_terms" rows="3"><?= e($values['card_terms']) ?></textarea>
                <div class="form-text">Printed on the back of the membership card.</div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="logo" class="form-label">Club Logo</label>
                    <input type="file" class="form-control" id="logo" name="logo" accept="image/jpeg,image/png,image/webp">
                    <div class="form-text">Saved as assets/img/logo.png. Current logo shown in the header.</div>
                </div>
                <div class="col-md-6">
                    <label for="signature" class="form-label">Authorised Signature Image</label>
                    <input type="file" class="form-control" id="signature" name="signature" accept="image/jpeg,image/png,image/webp">
                    <?php if ($values['signature_path'] !== ''): ?>
                        <div class="form-text">Current signature:<br><img src="/<?= e($values['signature_path']) ?>" alt="Authorised signature" style="max-height: 60px;"></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-gold">Save Settings</button>
    <a href="/admin/dashboard.php" class="btn btn-outline-secondary">Cancel</a>
</form>

<script>
(function () {
    var three = document.getElementById('fee_3months');
    var six = document.getElementById('fee_6months');
    var yearly = document.getElementById('fee_12months');
    var note = document.getElementById('saving_note');
    function savingText(price, base) {
        if (base > 0 && price < base) {
            var save = base - price;
            var pct = Math.round(100 * (1 - price / base));
            return '<strong>Rs. ' + save.toLocaleString() + ' (' + pct + '% OFF)</strong>';
        }
        return '<strong>Rs. 0 (0% OFF)</strong>';
    }
    function update() {
        var t = parseInt(three.value, 10) || 0;
        var s = parseInt(six.value, 10) || 0;
        var y = parseInt(yearly.value, 10) || 0;
        note.innerHTML = '6 Months saving: ' + savingText(s, t * 2)
            + ' &nbsp;·&nbsp; Yearly saving: ' + savingText(y, t * 4)
            + ' — computed from the 3-month fee above (6 months vs two 3-month plans, yearly vs four).';
    }
    [three, six, yearly].forEach(function (el) { el.addEventListener('input', update); });

    var testBtn = document.getElementById('testEmailBtn');
    if (testBtn) {
        testBtn.addEventListener('click', function () {
            document.getElementById('settingsAction').value = 'test_email';
            document.getElementById('settingsForm').submit();
        });
    }

    // Payment methods: add / remove rows.
    var pmWrap = document.getElementById('paymentMethods');
    var pmAdd = document.getElementById('pmAdd');
    var pmIndex = pmWrap ? pmWrap.querySelectorAll('.pm-row').length : 0;
    function pmRowHtml(i) {
        return '<div class="row g-2 align-items-end mb-2 pm-row">'
            + '<div class="col-md-3"><label class="form-label">Method Name</label>'
            + '<input type="text" class="form-control" name="pm[' + i + '][name]" maxlength="100" placeholder="e.g. JazzCash"></div>'
            + '<div class="col-md-4"><label class="form-label">Account Title</label>'
            + '<input type="text" class="form-control" name="pm[' + i + '][title]" maxlength="100" placeholder="e.g. Jhang Elite Club"></div>'
            + '<div class="col-md-3"><label class="form-label">Account Number</label>'
            + '<input type="text" class="form-control" name="pm[' + i + '][number]" maxlength="100" placeholder="e.g. 03188697700"></div>'
            + '<div class="col-md-2"><button type="button" class="btn btn-outline-danger pm-remove">Remove</button></div>'
            + '</div>';
    }
    if (pmAdd && pmWrap) {
        pmAdd.addEventListener('click', function () {
            pmWrap.insertAdjacentHTML('beforeend', pmRowHtml(pmIndex));
            pmIndex += 1;
        });
        pmWrap.addEventListener('click', function (e) {
            if (e.target && e.target.classList.contains('pm-remove')) {
                var row = e.target.closest('.pm-row');
                if (row) row.remove();
            }
        });
    }
})();
</script>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
