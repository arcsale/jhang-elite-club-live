<?php
/**
 * Jhang Elite Club — Admin: receipt.php
 *
 * Printable payment receipt. A5 / 80mm thermal friendly: narrow
 * layout, print CSS hides the admin chrome, print button calls
 * window.print().
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$pdo = db();
$id  = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT p.*, m.full_name, m.membership_id, m.mobile, a.name AS collected_by_name
     FROM payments p
     LEFT JOIN members m ON m.id = p.member_id
     LEFT JOIN admins a ON a.id = p.collected_by
     WHERE p.id = ?'
);
$stmt->execute([$id]);
$payment = $stmt->fetch();

if ($payment === false) {
    http_response_code(404);
    $page_title = 'Receipt Not Found';
    require __DIR__ . '/../../includes/admin_header.php';
    echo '<div class="alert alert-danger">Receipt not found. <a href="/admin/payments.php">Back to payments</a></div>';
    require __DIR__ . '/../../includes/admin_footer.php';
    exit;
}

$clubName    = settings_get('club_name', 'Jhang Elite Club');
$clubAddress = settings_get('club_address', 'Jhang, Punjab, Pakistan');
$clubPhone   = settings_get('club_phone', '');
$signature   = settings_get('signature_path', '');

// Fee breakdown for the receipt: the plan fee from Settings, plus
// the physical printed-card fee when this payment included one.
$planFee  = plan_price($payment['plan']);
$cardFee  = !empty($payment['physical_card']) ? physical_card_fee() : 0;

$page_title = 'Receipt ' . $payment['receipt_no'];
require __DIR__ . '/../../includes/admin_header.php';
?>

<style>
    .receipt { max-width: 420px; margin: 0 auto; background: #fff; border: 1px solid #d4dde8; padding: 1.5rem; }
    .receipt h2 { font-family: Georgia, 'Times New Roman', serif; color: #0B1F3A; }
    .receipt .gold-line { border-top: 2px solid #C9A227; margin: .75rem 0; }
    @media print {
        .receipt { border: none; padding: 0; max-width: 80mm; }
        @page { size: auto; margin: 10mm; }
    }
</style>

<div class="mb-3 no-print d-flex gap-2">
    <button type="button" class="btn btn-gold" onclick="window.print();">Print Receipt</button>
    <a href="/admin/payments.php" class="btn btn-outline-secondary">Back to Payments</a>
    <a href="/admin/member_view.php?id=<?= (int) $payment['member_id'] ?>" class="btn btn-outline-secondary">Member Profile</a>
</div>

<div class="receipt">
    <div class="text-center">
        <img src="/assets/img/logo.png" alt="Club logo" width="56" height="56">
        <h2 class="h4 mt-2 mb-0"><?= e($clubName) ?></h2>
        <p class="text-muted small mb-0"><?= e($clubAddress) ?></p>
        <?php if ($clubPhone !== ''): ?>
            <p class="text-muted small mb-0">Phone: <?= e($clubPhone) ?></p>
        <?php endif; ?>
        <p class="small mb-0"><strong>Payment Receipt</strong></p>
    </div>
    <div class="gold-line"></div>
    <dl class="row small mb-0">
        <dt class="col-5">Receipt No.</dt><dd class="col-7"><?= e($payment['receipt_no']) ?></dd>
        <dt class="col-5">Date</dt><dd class="col-7"><?= e(fmt_date($payment['created_at'])) ?></dd>
        <dt class="col-5">Member</dt><dd class="col-7"><?= e($payment['full_name'] ?? '—') ?></dd>
        <dt class="col-5">Membership ID</dt><dd class="col-7"><?= e($payment['membership_id'] ?? '—') ?></dd>
        <dt class="col-5">Mobile</dt><dd class="col-7"><?= e($payment['mobile'] ?? '—') ?></dd>
        <dt class="col-5">Plan</dt><dd class="col-7"><?= e(plan_label($payment['plan'])) ?> (<?= e($payment['months']) ?> month(s))</dd>
        <dt class="col-5">Period</dt><dd class="col-7"><?= e(fmt_date($payment['period_from'])) ?> – <?= e(fmt_date($payment['period_to'])) ?></dd>
        <dt class="col-5">Method</dt><dd class="col-7"><?= e($payment['method']) ?></dd>
        <dt class="col-5">Reference</dt><dd class="col-7"><?= e($payment['reference_no'] ?? '—') ?></dd>
        <?php if (!empty($payment['notes'])): ?>
            <dt class="col-5">Notes</dt><dd class="col-7"><?= e($payment['notes']) ?></dd>
        <?php endif; ?>
        <dt class="col-5">Collected By</dt><dd class="col-7"><?= e($payment['collected_by_name'] ?? '—') ?></dd>
    </dl>
    <div class="gold-line"></div>
    <dl class="row small mb-0">
        <dt class="col-7">Plan fee — <?= e(plan_label($payment['plan'])) ?> (<?= e($payment['months']) ?> month(s))</dt><dd class="col-5 text-end"><?= e(money($planFee)) ?></dd>
        <?php if ($cardFee > 0): ?>
            <dt class="col-7">Physical printed card (print &amp; deliver)</dt><dd class="col-5 text-end"><?= e(money($cardFee)) ?></dd>
        <?php endif; ?>
    </dl>
    <p class="text-center fs-5 mb-1"><strong>Total Paid: <?= e(money($payment['amount'])) ?></strong></p>
    <div class="gold-line"></div>
    <div class="d-flex justify-content-between align-items-end mt-4">
        <span class="small text-muted">Member Signature</span>
        <span class="text-center">
            <?php if ($signature !== ''): ?>
                <img src="/<?= e($signature) ?>" alt="Authorised signature" style="max-height: 48px;"><br>
            <?php endif; ?>
            <span class="small">Authorised Signature</span>
        </span>
    </div>
    <p class="text-center text-muted small mt-3 mb-0">Thank you for being a member of <?= e($clubName) ?>.</p>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
