<?php
/**
 * Jhang Elite Club — Public membership verification.
 *
 * Two ways to verify, no login required:
 *   1. QR scan:  /verify.php?id=JEC-0001&t=<32-char token>
 *      Valid only when the token matches the stored verify_token
 *      exactly (a regenerated token invalidates old QR codes).
 *   2. Manual form (for vendors): membership ID + CNIC last 4 digits.
 *      Valid only when the CNIC last 4 match AND the member is
 *      approved.
 *
 * Outcomes:
 *   - Valid + Active    -> green ACTIVE banner.
 *   - Valid + not Active -> red INACTIVE / EXPIRED banner.
 *   - Not found / token or CNIC mismatch -> grey INVALID CARD banner.
 *
 * Only the photo, name, membership ID and "Valid until" date are
 * shown, and only once the card has been validly identified. The
 * mobile number, CNIC digits and date of birth are never displayed
 * publicly. Every lookup attempt is written to verification_logs.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/qr_helper.php';

/** Membership ID format: JEC-0001 (4 digits). */
define('JEC_MEMBER_ID_PATTERN', '/^JEC-\d{4}$/');

$page_title = 'Verify Membership';

// -----------------------------------------------------------------
// Lookup state. $outcome is null until a lookup is attempted.
// -----------------------------------------------------------------
$outcome  = null; // 'active' | 'inactive' | 'invalid'
$member   = null; // member row, only when validly identified
$checked  = null; // DateTimeImmutable of the check (Asia/Karachi)
$idInput  = '';
$error    = '';

/**
 * Look up a non-deleted member by membership ID.
 *
 * @param string $membershipId e.g. "JEC-0001".
 * @return array|null
 */
function find_member_by_id(string $membershipId): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM members WHERE membership_id = ? AND deleted_at IS NULL LIMIT 1'
    );
    $stmt->execute([$membershipId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

// -----------------------------------------------------------------
// 1. QR scan: GET ?id=JEC-0001&t=<token>
// -----------------------------------------------------------------
if (isset($_GET['id']) || isset($_GET['t'])) {
    $idInput = strtoupper(trim((string) ($_GET['id'] ?? '')));
    $token   = trim((string) ($_GET['t'] ?? ''));
    $checked = new DateTimeImmutable('now', new DateTimeZone(TIMEZONE));

    $found = preg_match(JEC_MEMBER_ID_PATTERN, $idInput) === 1
        ? find_member_by_id($idInput)
        : null;

    $tokenOk = $found !== null
        && !empty($found['verify_token'])
        && $token !== ''
        && hash_equals((string) $found['verify_token'], $token);

    if ($tokenOk) {
        $member  = $found;
        $outcome = member_status($member) === 'Active' ? 'active' : 'inactive';
    } else {
        $outcome = 'invalid';
    }

    // Audit trail: the member id when identified, null otherwise.
    log_verification($found !== null ? (int) $found['id'] : null);
}

// -----------------------------------------------------------------
// 2. Manual form: POST membership ID + CNIC last 4 digits.
// -----------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $idInput = strtoupper(trim((string) ($_POST['membership_id'] ?? '')));
    $last4   = trim((string) ($_POST['cnic_last4'] ?? ''));
    $checked = new DateTimeImmutable('now', new DateTimeZone(TIMEZONE));

    if (preg_match(JEC_MEMBER_ID_PATTERN, $idInput) !== 1) {
        $error = 'Please enter a membership ID in the format JEC-0001.';
    } elseif (preg_match('/^\d{4}$/', $last4) !== 1) {
        $error = 'Please enter the last 4 digits of the CNIC.';
    }

    if ($error === '') {
        $found = find_member_by_id($idInput);

        $cnicOk = $found !== null
            && hash_equals((string) $found['cnic_last4'], $last4)
            && ($found['status'] ?? '') === 'approved';

        if ($cnicOk) {
            $member  = $found;
            $outcome = member_status($member) === 'Active' ? 'active' : 'inactive';
        } else {
            $outcome = 'invalid';
        }

        log_verification($found !== null ? (int) $found['id'] : null);
    }
}

$page_title       = 'Verify Membership';
$page_description = 'Verify a Jhang Elite Club membership card: scan the QR code or enter the membership ID and the last 4 digits of the CNIC to check the status.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'Verify Membership', 'url' => '/verify.php'],
];
require __DIR__ . '/../includes/header.php';
?>
    <div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">

            <h1 class="section-title text-center mb-1">Verify Membership</h1>
            <p class="text-center text-muted mb-4">
                Scan a member card QR code, or enter the membership ID and the
                last 4 digits of the CNIC to check the membership status.
            </p>

            <?php if ($outcome === 'active'): ?>
                <div class="verify-banner active mb-4" role="status">
                    <div style="font-size: 3rem; line-height: 1;">&#10003;</div>
                    <h2 class="mt-2 mb-1">ACTIVE MEMBER</h2>
                    <p class="mb-0">This membership card is valid.</p>
                </div>
            <?php elseif ($outcome === 'inactive'): ?>
                <div class="verify-banner inactive mb-4" role="status">
                    <div style="font-size: 3rem; line-height: 1;">&#10007;</div>
                    <h2 class="mt-2 mb-1">INACTIVE / EXPIRED</h2>
                    <p class="mb-0">This membership is not currently active.</p>
                    <?php if (!empty($member['paid_until'])): ?>
                        <p class="mb-0">Valid until: <?= e(fmt_date($member['paid_until'])) ?></p>
                    <?php endif; ?>
                </div>
            <?php elseif ($outcome === 'invalid'): ?>
                <div class="verify-banner pending mb-4" role="status">
                    <div style="font-size: 3rem; line-height: 1;">&#10007;</div>
                    <h2 class="mt-2 mb-1">INVALID CARD</h2>
                    <p class="mb-0">No matching membership was found. Please check the membership ID and try again.</p>
                </div>
            <?php endif; ?>

            <?php if ($member !== null): ?>
                <div class="card form-card mb-4">
                    <div class="row g-3 align-items-center">
                        <div class="col-4 col-sm-3 text-center">
                            <img src="<?= e(member_photo_url($member)) ?>" alt="Photo of <?= e($member['full_name']) ?>"
                                 class="img-fluid rounded" style="max-height: 150px; object-fit: cover;">
                        </div>
                        <div class="col-8 col-sm-9">
                            <h3 class="section-title mb-2"><?= e($member['full_name']) ?></h3>
                            <p class="mb-1"><strong>Membership ID:</strong> <?= e($member['membership_id']) ?></p>
                            <p class="mb-1"><strong>Plan:</strong> <?= e(plan_label((string) $member['plan'])) ?></p>
                            <p class="mb-0"><strong>Valid until:</strong> <?= e(fmt_date($member['paid_until'])) ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($checked !== null): ?>
                <p class="text-center text-muted small mb-4">
                    Checked on <?= e($checked->format('d-M-Y h:i A')) ?> (Pakistan Standard Time)
                </p>
            <?php endif; ?>

            <div class="form-card">
                <h2 class="section-title h4 mb-3">Verify Manually</h2>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="/verify.php" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="membership_id">Membership ID</label>
                        <input type="text" class="form-control" id="membership_id" name="membership_id"
                               placeholder="JEC-0001" value="<?= e($idInput) ?>" maxlength="8"
                               pattern="JEC-[0-9]{4}" autocomplete="off" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cnic_last4">CNIC Last 4 Digits</label>
                        <input type="text" class="form-control" id="cnic_last4" name="cnic_last4"
                               placeholder="1234" maxlength="4" inputmode="numeric"
                               pattern="[0-9]{4}" autocomplete="off" required>
                        <div class="form-text">Enter only the last 4 digits of the member's CNIC.</div>
                    </div>
                    <button type="submit" class="btn btn-gold w-100">Verify Membership</button>
                </form>
            </div>

        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
