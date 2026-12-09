<?php
/**
 * Jhang Elite Club — Membership application form.
 *
 * Validates every field on the server (never trusts JavaScript),
 * uploads the member photo and the payment screenshot, and stores
 * the application as pending. The membership ID is issued only
 * when an admin approves the application — never here.
 *
 * Spam protection: a honeypot field plus a session-based rate
 * limit (max 3 submissions per 10 minutes per session).
 */

declare(strict_types=1);

// Load the foundation before any output, so a failed CSRF check can
// stop the request cleanly instead of dying mid-page.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

// -----------------------------------------------------------------
// Setup
// -----------------------------------------------------------------
$threeFee    = plan_price('three');
$sixFee      = plan_price('six');
$yearlyFee   = plan_price('yearly');
$sixSaving   = plan_saving('six');
$saving      = plan_saving('yearly');
$physicalFee = physical_card_fee();
$paymentQr  = (string) settings_get('payment_qr_path', '');
$paymentMethods = payment_methods_list();
$paymentDetails = (string) settings_get('payment_account_details', '');

// Applicants must be at least 18 years old.
$maxDob = (new DateTimeImmutable('today'))->modify('-18 years')->format('Y-m-d');

$errors  = [];
$old     = [
    'full_name'     => '',
    'guardian_name' => '',
    'mobile'        => '',
    'cnic_last4'    => '',
    'dob'           => '',
    'gender'        => '',
    'address'       => '',
    'email'         => '',
    'plan'          => 'three',
    'physical_card' => false,
    'payment_txn_id' => '',
];
$submitted = false;

// Pre-select the plan when a Home / About "Choose" button links here.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['plan'])
    && in_array($_GET['plan'], ['three', 'six', 'yearly'], true)) {
    $old['plan'] = $_GET['plan'];
}

// -----------------------------------------------------------------
// Form handling
// -----------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // --- Rate limit: max 3 submissions per 10 minutes per session. ---
    $now = time();
    $attempts = $_SESSION['register_attempts'] ?? [];
    $attempts = array_values(array_filter(
        (array) $attempts,
        static fn($t) => ($now - (int) $t) < 600
    ));

    if (count($attempts) >= 3) {
        $errors[] = 'Too many applications in a short time. Please wait 10 minutes and try again.';
    } else {
        $attempts[] = $now;
        $_SESSION['register_attempts'] = $attempts;
    }

    // --- Honeypot: a field real visitors never see. If it is filled,
    //     this is a bot — show the thank-you page without saving. ---
    $honeypot = trim((string) ($_POST['website'] ?? ''));
    if ($honeypot !== '') {
        $submitted = true;
    }

    if (empty($errors) && !$submitted) {
        // --- Collect and normalise inputs. ---
        $old['full_name']      = trim((string) ($_POST['full_name'] ?? ''));
        $old['guardian_name']  = trim((string) ($_POST['guardian_name'] ?? ''));
        $old['mobile']         = preg_replace('/[\s\-]/', '', (string) ($_POST['mobile'] ?? ''));
        $old['cnic_last4']     = trim((string) ($_POST['cnic_last4'] ?? ''));
        $old['dob']            = trim((string) ($_POST['dob'] ?? ''));
        $old['gender']         = trim((string) ($_POST['gender'] ?? ''));
        $old['address']        = trim((string) ($_POST['address'] ?? ''));
        $old['email']          = trim((string) ($_POST['email'] ?? ''));
        $old['plan']           = trim((string) ($_POST['plan'] ?? 'three'));
        $old['physical_card'] = isset($_POST['physical_card']) && $_POST['physical_card'] === '1';
        $old['payment_txn_id'] = trim((string) ($_POST['payment_txn_id'] ?? ''));
        $consent               = isset($_POST['consent']) && $_POST['consent'] === '1';

        // --- Full name: required, 3–100 chars, letters and spaces only. ---
        if ($old['full_name'] === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($old['full_name']) < 3 || mb_strlen($old['full_name']) > 100) {
            $errors[] = 'Full name must be between 3 and 100 characters.';
        } elseif (!preg_match('/^[A-Za-z ]+$/', $old['full_name'])) {
            $errors[] = 'Full name may contain letters and spaces only.';
        }

        // --- Father's / husband's name: optional, same character rules. ---
        if ($old['guardian_name'] !== '') {
            if (mb_strlen($old['guardian_name']) > 100) {
                $errors[] = 'Father\'s / husband\'s name must be 100 characters or less.';
            } elseif (!preg_match('/^[A-Za-z ]+$/', $old['guardian_name'])) {
                $errors[] = 'Father\'s / husband\'s name may contain letters and spaces only.';
            }
        }

        // --- Mobile: required, Pakistani 03XXXXXXXXX (11 digits). ---
        if ($old['mobile'] === '') {
            $errors[] = 'Mobile number is required.';
        } elseif (!preg_match('/^03\d{9}$/', $old['mobile'])) {
            $errors[] = 'Mobile number must be a valid Pakistani number in the format 03XXXXXXXXX (11 digits).';
        }

        // --- CNIC last 4 digits: required, exactly 4 digits. ---
        if ($old['cnic_last4'] === '') {
            $errors[] = 'The last 4 digits of your CNIC are required.';
        } elseif (!preg_match('/^\d{4}$/', $old['cnic_last4'])) {
            $errors[] = 'CNIC last 4 digits must be exactly 4 digits.';
        }

        // --- Date of birth: required, must be 18 or older. ---
        $dobDate = null;
        if ($old['dob'] === '') {
            $errors[] = 'Date of birth is required.';
        } else {
            $dobDate = DateTimeImmutable::createFromFormat('Y-m-d', $old['dob']);
            $dobErrors = DateTimeImmutable::getLastErrors();
            if ($dobDate === false || ($dobErrors['warning_count'] ?? 0) > 0 || ($dobErrors['error_count'] ?? 0) > 0) {
                $errors[] = 'Date of birth is not a valid date.';
            } elseif ($dobDate->format('Y-m-d') > $maxDob) {
                $errors[] = 'You must be at least 18 years old to join the club.';
            }
        }

        // --- Gender: optional, one of the allowed values. ---
        if ($old['gender'] !== '' && !in_array($old['gender'], ['Male', 'Female', 'Other'], true)) {
            $errors[] = 'Please choose a valid gender.';
        }

        // --- City / address: optional, 255 characters max. ---
        if (mb_strlen($old['address']) > 255) {
            $errors[] = 'City / address must be 255 characters or less.';
        }

        // --- Email: optional, validated when given. ---
        if ($old['email'] !== '' && filter_var($old['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Please enter a valid email address.';
        }

        // --- Plan: 3 months, 6 months or yearly only. ---
        if (!in_array($old['plan'], ['three', 'six', 'yearly'], true)) {
            $errors[] = 'Please choose a valid membership plan.';
        }

        // --- Transaction ID: required. ---
        if ($old['payment_txn_id'] === '') {
            $errors[] = 'Transaction ID is required.';
        } elseif (mb_strlen($old['payment_txn_id']) < 3 || mb_strlen($old['payment_txn_id']) > 100) {
            $errors[] = 'Transaction ID must be between 3 and 100 characters.';
        } elseif (!preg_match('/^[A-Za-z0-9 \-_]+$/', $old['payment_txn_id'])) {
            $errors[] = 'Transaction ID may contain letters, numbers, spaces, dashes and underscores only.';
        }

        // --- Photo: required, JPG / PNG / WebP, 2 MB max. ---
        $photoFile = $_FILES['photo'] ?? null;
        if ($photoFile === null || ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'A recent photo is required for your membership card.';
        } elseif (($photoFile['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = 'Your photo could not be uploaded. Please try again.';
        } elseif (isset($photoFile['size']) && $photoFile['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Your photo must be 2 MB or smaller.';
        }

        // --- Payment screenshot: required, 2 MB max (checked again
        //     inside upload_screenshot()). ---
        $screenshotFile = $_FILES['payment_screenshot'] ?? null;
        if ($screenshotFile === null || ($screenshotFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'A payment screenshot is required.';
        } elseif (($screenshotFile['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $errors[] = 'Your payment screenshot could not be uploaded. Please try again.';
        } elseif (isset($screenshotFile['size']) && $screenshotFile['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Payment screenshot must be 2 MB or smaller.';
        }

        // --- Consent: required. ---
        if (!$consent) {
            $errors[] = 'Please confirm that you agree to the club rules and to your photo being used on your ID card.';
        }

        // --- Mobile uniqueness (non-deleted members only). ---
        if (empty($errors)) {
            try {
                $stmt = db()->prepare(
                    'SELECT id FROM members WHERE mobile = ? AND deleted_at IS NULL LIMIT 1'
                );
                $stmt->execute([$old['mobile']]);
                if ($stmt->fetch() !== false) {
                    $errors[] = 'This mobile number is already registered. If this is your number, please contact the club for help.';
                }
            } catch (Throwable $e) {
                $errors[] = 'We could not process your application right now. Please try again later.';
            }
        }

        // --- Uploads and insert. ---
        if (empty($errors)) {
            $photoPath = null;
            try {
                $photoPath = upload_image($photoFile, UPLOAD_DIR . '/members');

                try {
                    $screenshotPath = upload_screenshot($screenshotFile, UPLOAD_DIR . '/payments');
                } catch (Throwable $e) {
                    // Remove the photo again so a failed application
                    // leaves no orphaned file behind.
                    if ($photoPath !== null) {
                        @unlink(PUBLIC_PATH . '/' . $photoPath);
                    }
                    throw $e;
                }

                $stmt = db()->prepare(
                    'INSERT INTO members
                        (full_name, guardian_name, mobile, cnic_last4, dob, gender,
                         email, address, photo_path, plan, physical_card, payment_screenshot_path,
                         payment_txn_id, payment_status, status, verify_token)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $old['full_name'],
                    $old['guardian_name'] !== '' ? $old['guardian_name'] : null,
                    $old['mobile'],
                    $old['cnic_last4'],
                    $old['dob'],
                    $old['gender'] !== '' ? $old['gender'] : null,
                    $old['email'] !== '' ? $old['email'] : null,
                    $old['address'] !== '' ? $old['address'] : null,
                    $photoPath,
                    $old['plan'],
                    $old['physical_card'] ? 1 : 0,
                    $screenshotPath,
                    $old['payment_txn_id'],
                    'pending',
                    'pending',
                    generate_verify_token(),
                ]);

                $submitted = true;
            } catch (Throwable $e) {
                $errors[] = 'We could not save your application: ' . $e->getMessage() . ' Please check your photo and payment screenshot and try again.';
            }
        }
    }
}
$page_title       = 'Become a Member';
$page_description = 'Apply for Jhang Elite Club membership in Jhang, Punjab. Fill in the form, pay by QR code or bank transfer, and get your membership card with discounts across the city.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'Become a Member', 'url' => '/register.php'],
];
require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">

                <?php if ($submitted): ?>
                    <div class="form-card text-center py-5">
                        <h1 class="section-title">Thank You</h1>
                        <p class="lead mt-3">Your application has been received. The club will contact you on your mobile number.</p>
                        <p class="text-muted">Your application is now waiting for approval. Once approved, you will receive your membership card.</p>
                        <a href="/index.php" class="btn btn-gold mt-3">Back to Home</a>
                    </div>
                <?php else: ?>
                    <h1 class="section-title text-center">Become a <span class="gold">Member</span></h1>
                    <p class="text-center text-muted mt-2 mb-4">
                        Fill in the form below to apply for membership. Fields marked * are required.
                    </p>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger" role="alert">
                            <strong>Please correct the following:</strong>
                            <ul class="mb-0 mt-2">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="/register.php" enctype="multipart/form-data" class="form-card" novalidate>
                        <?= csrf_field() ?>

                        <!-- Honeypot field: hidden from real visitors. -->
                        <div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                            <label for="website">Website</label>
                            <input type="text" name="website" id="website" value="" tabindex="-1" autocomplete="off">
                        </div>

                        <h2 class="h4 mb-3">Your Details</h2>

                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" required
                                   minlength="3" maxlength="100" pattern="[A-Za-z ]+"
                                   value="<?= e($old['full_name']) ?>" placeholder="e.g. Ahmed Raza">
                        </div>

                        <div class="mb-3">
                            <label for="guardian_name" class="form-label">Father&rsquo;s / Husband&rsquo;s Name</label>
                            <input type="text" class="form-control" id="guardian_name" name="guardian_name"
                                   maxlength="100" pattern="[A-Za-z ]*"
                                   value="<?= e($old['guardian_name']) ?>" placeholder="e.g. Muhammad Raza">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="mobile" class="form-label">Mobile Number *</label>
                                <input type="tel" class="form-control" id="mobile" name="mobile" required
                                       pattern="03[0-9]{9}" maxlength="11" inputmode="numeric"
                                       value="<?= e($old['mobile']) ?>" placeholder="03XXXXXXXXX">
                                <div class="form-text">Pakistani mobile number, 11 digits, starting with 03.</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="cnic_last4" class="form-label">CNIC Last 4 Digits *</label>
                                <input type="text" class="form-control" id="cnic_last4" name="cnic_last4" required
                                       pattern="[0-9]{4}" maxlength="4" inputmode="numeric"
                                       value="<?= e($old['cnic_last4']) ?>" placeholder="e.g. 1234">
                                <div class="form-text">Only the last 4 digits. Your full CNIC number is never asked for.</div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="dob" class="form-label">Date of Birth *</label>
                                <input type="date" class="form-control" id="dob" name="dob" required
                                       max="<?= e($maxDob) ?>" value="<?= e($old['dob']) ?>">
                                <div class="form-text">You must be at least 18 years old to join.</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="gender" class="form-label">Gender</label>
                                <select class="form-select" id="gender" name="gender">
                                    <option value=""<?= $old['gender'] === '' ? ' selected' : '' ?>>Prefer not to say</option>
                                    <option value="Male"<?= $old['gender'] === 'Male' ? ' selected' : '' ?>>Male</option>
                                    <option value="Female"<?= $old['gender'] === 'Female' ? ' selected' : '' ?>>Female</option>
                                    <option value="Other"<?= $old['gender'] === 'Other' ? ' selected' : '' ?>>Other</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="address" class="form-label">City / Address</label>
                            <input type="text" class="form-control" id="address" name="address" maxlength="255"
                                   value="<?= e($old['address']) ?>" placeholder="e.g. Satellite Town, Jhang">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" maxlength="150"
                                   value="<?= e($old['email']) ?>" placeholder="you@example.com">
                        </div>

                        <div class="mb-4">
                            <label for="photo" class="form-label">Your Photo *</label>
                            <input type="file" class="form-control" id="photo" name="photo" required
                                   accept="image/jpeg,image/png,image/webp" data-preview="#photoPreview">
                            <div class="form-text">JPG, PNG or WebP, 2 MB or smaller. This photo will appear on your membership card.</div>
                            <img id="photoPreview" class="img-preview mt-2" style="display:none;" alt="Photo preview">
                        </div>

                        <h2 class="h4 mb-3">Choose Your Plan</h2>
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="form-card h-100 p-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="plan" id="plan_three"
                                               value="three"<?= $old['plan'] === 'three' ? ' checked' : '' ?>>
                                        <label class="form-check-label w-100" for="plan_three">
                                            <strong>3 Months</strong><br>
                                            <span class="plan-price" style="font-size:1.6rem;"><?= e(money($threeFee)) ?></span> per 3 months<br>
                                            <span class="text-muted">Membership for 3 months</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-card h-100 p-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="plan" id="plan_six"
                                               value="six"<?= $old['plan'] === 'six' ? ' checked' : '' ?>>
                                        <label class="form-check-label w-100" for="plan_six">
                                            <strong>6 Months</strong><br>
                                            <span class="plan-price" style="font-size:1.6rem;"><?= e(money($sixFee)) ?></span> per 6 months<br>
                                            <?php if ($sixSaving['save'] > 0): ?>
                                                <span class="plan-save">Save <?= e(money($sixSaving['save'])) ?> &mdash; <?= e((string) $sixSaving['percent']) ?>% OFF</span><br>
                                            <?php endif; ?>
                                            <span class="text-muted">Membership for 6 months</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-card h-100 p-3" style="border-color: var(--jec-gold);">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="plan" id="plan_yearly"
                                               value="yearly"<?= $old['plan'] === 'yearly' ? ' checked' : '' ?>>
                                        <label class="form-check-label w-100" for="plan_yearly">
                                            <strong>Yearly</strong><br>
                                            <span class="plan-price" style="font-size:1.6rem;"><?= e(money($yearlyFee)) ?></span> per year<br>
                                            <?php if ($saving['save'] > 0): ?>
                                                <span class="plan-save">Save <?= e(money($saving['save'])) ?> &mdash; <?= e((string) $saving['percent']) ?>% OFF</span><br>
                                            <?php endif; ?>
                                            <span class="text-muted">Membership for 12 months</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="physical_card" name="physical_card" value="1"<?= !empty($old['physical_card']) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="physical_card">
                                <strong>I want my card physically printed and delivered</strong> — add
                                <strong><?= e(money($physicalFee)) ?></strong> (one-time).
                                We will print your membership card and deliver it to your address.
                                Leave unticked if the digital card is enough.
                            </label>
                        </div>
                        <p id="planSummary" class="alert alert-light border">Amount to pay: <strong><?= e(money(plan_total($old['plan'], !empty($old['physical_card'])))) ?></strong> (<?= e(plan_label($old['plan'])) ?> plan)</p>

                        <h2 class="h4 mb-3">Payment</h2>
                        <p>Please pay your membership fee using one of the methods below, then upload your payment screenshot and enter the transaction ID.</p>

                        <?php if ($paymentQr !== ''): ?>
                            <div class="mb-3 text-center">
                                <img src="/<?= e(ltrim($paymentQr, '/')) ?>" alt="Payment QR code" class="img-preview" style="max-width: 240px; max-height: 240px;">
                                <p class="form-text">Scan this QR code to pay.</p>
                            </div>
                        <?php endif; ?>

                        <?php if ($paymentMethods !== []): ?>
                            <div class="mb-3">
                                <div class="alert alert-light border">
                                    <strong>Pay using one of these accounts:</strong>
                                    <ul class="mb-0 mt-2">
                                        <?php foreach ($paymentMethods as $pm): ?>
                                            <li><strong><?= e($pm['name']) ?></strong><?php if ($pm['title'] !== ''): ?>, <?= e($pm['title']) ?><?php endif; ?>: <?= e($pm['number']) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        <?php elseif ($paymentDetails !== ''): ?>
                            <div class="mb-3">
                                <div class="alert alert-light border">
                                    <strong>Payment account details:</strong><br>
                                    <?= nl2br(e($paymentDetails)) ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="payment_screenshot" class="form-label">Payment Screenshot *</label>
                            <input type="file" class="form-control" id="payment_screenshot" name="payment_screenshot" required
                                   accept="image/jpeg,image/png,image/webp" data-preview="#screenshotPreview">
                            <div class="form-text">JPG, PNG or WebP, 2 MB or smaller.</div>
                            <img id="screenshotPreview" class="img-preview mt-2" style="display:none;" alt="Payment screenshot preview">
                        </div>

                        <div class="mb-4">
                            <label for="payment_txn_id" class="form-label">Transaction ID *</label>
                            <input type="text" class="form-control" id="payment_txn_id" name="payment_txn_id" required
                                   minlength="3" maxlength="100"
                                   value="<?= e($old['payment_txn_id']) ?>" placeholder="e.g. TXN123456789">
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required>
                            <label class="form-check-label" for="consent">
                                I agree to the club rules and to my photo being used on my membership ID card. *
                            </label>
                        </div>

                        <button type="submit" class="btn btn-gold btn-lg w-100">Submit Application</button>
                        <p class="text-muted text-center mt-3 mb-0">
                            Your application will be reviewed by the club. You will be contacted on your mobile number.
                        </p>
                    </form>
                <?php endif; ?>

            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var fees = {
        three: <?= (int) $threeFee ?>,
        six: <?= (int) $sixFee ?>,
        yearly: <?= (int) $yearlyFee ?>
    };
    var labels = {three: '3 Months', six: '6 Months', yearly: 'Yearly'};
    var physicalFee = <?= (int) $physicalFee ?>;
    var summary = document.getElementById('planSummary');
    var physical = document.getElementById('physical_card');
    if (!summary) { return; }
    function fmt(n) { return 'Rs. ' + n.toLocaleString('en-US'); }
    function update() {
        var checked = document.querySelector('input[name="plan"]:checked');
        if (!checked) { return; }
        var plan = checked.value;
        var total = fees[plan] + (physical && physical.checked ? physicalFee : 0);
        var note = physical && physical.checked ? ' + physical printed card ' + fmt(physicalFee) : '';
        summary.innerHTML = 'Amount to pay: <strong>' + fmt(total) + '</strong> (' + labels[plan] + ' plan ' + fmt(fees[plan]) + note + ')';
    }
    document.querySelectorAll('input[name="plan"]').forEach(function (r) { r.addEventListener('change', update); });
    if (physical) { physical.addEventListener('change', update); }
    update();
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
