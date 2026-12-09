<?php
/**
 * Jhang Elite Club — Admin: collect_payment.php
 *
 * Collect a fee from an approved member. The amount is calculated
 * from the settings fees for the chosen plan length (3, 6 or 12
 * months) and can be edited for discounts.
 * paid_until extends from the current paid_until when the member
 * is still paid up, otherwise from today. The insert and the
 * paid_until update run inside one transaction.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$admin = current_admin();
$pdo   = db();

$threeFee  = plan_price('three');
$sixFee    = plan_price('six');
$yearlyFee = plan_price('yearly');
$physicalFee = physical_card_fee();

$members = $pdo->query(
    "SELECT id, full_name, membership_id, mobile, plan, paid_until FROM members
     WHERE deleted_at IS NULL AND status = 'approved'
     ORDER BY full_name ASC"
)->fetchAll();

$selectedId = (int) ($_GET['member_id'] ?? $_POST['member_id'] ?? 0);
$errors     = [];
$values     = [
    'member_id'    => $selectedId,
    'mode'         => $_POST['mode'] ?? 'three',
    'custom_months'=> (int) ($_POST['custom_months'] ?? 3),
    'physical_card'=> isset($_POST['physical_card']) && $_POST['physical_card'] === '1',
    'amount'       => $_POST['amount'] ?? '',
    'method'       => $_POST['method'] ?? 'Cash',
    'reference_no' => trim($_POST['reference_no'] ?? ''),
    'notes'        => trim($_POST['notes'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $values['member_id']     = (int) ($_POST['member_id'] ?? 0);
    $values['mode']          = $_POST['mode'] ?? 'three';
    $values['custom_months'] = (int) ($_POST['custom_months'] ?? 3);
    $values['physical_card'] = isset($_POST['physical_card']) && $_POST['physical_card'] === '1';
    $values['amount']        = trim($_POST['amount'] ?? '');
    $values['method']        = $_POST['method'] ?? 'Cash';
    $values['reference_no']  = trim($_POST['reference_no'] ?? '');
    $values['notes']         = trim($_POST['notes'] ?? '');

    $methods = ['Cash', 'JazzCash', 'Easypaisa', 'Bank Transfer'];

    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? AND deleted_at IS NULL AND status = ?');
    $stmt->execute([$values['member_id'], 'approved']);
    $member = $stmt->fetch();

    if ($member === false) {
        $errors[] = 'Please choose an approved member. Pending members must be approved first (their first payment is recorded on approval).';
    }

    if (!in_array($values['mode'], ['three', 'six', 'yearly', 'custom'], true)) {
        $errors[] = 'Please choose a valid payment type.';
    }

    if ($values['mode'] === 'custom' && !in_array($values['custom_months'], [3, 6, 12], true)) {
        $errors[] = 'Custom months must be 3, 6 or 12.';
    }

    $amount = (float) str_replace(',', '', $values['amount']);

    if ($values['amount'] === '' || !is_numeric(str_replace(',', '', $values['amount'])) || $amount <= 0) {
        $errors[] = 'Please enter a valid amount greater than zero.';
    }

    if (!in_array($values['method'], $methods, true)) {
        $errors[] = 'Please choose a valid payment method.';
    }

    if ($errors === []) {
        $months = $values['mode'] === 'custom' ? $values['custom_months'] : plan_months($values['mode']);
        $plan   = $values['mode'] === 'custom'
            ? ($months === 3 ? 'three' : ($months === 6 ? 'six' : 'yearly'))
            : $values['mode'];

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT paid_until FROM members WHERE id = ? FOR UPDATE');
            $lock->execute([$values['member_id']]);
            $locked = $lock->fetch();

            if (!empty($locked['paid_until']) && $locked['paid_until'] >= today()) {
                $periodFrom = (new DateTimeImmutable($locked['paid_until']))->modify('+1 day');
            } else {
                $periodFrom = new DateTimeImmutable(today());
            }

            $periodTo = $periodFrom->modify('+' . $months . ' months')->modify('-1 day');

            $receiptNo = next_receipt_no($pdo);
            $ins = $pdo->prepare(
                'INSERT INTO payments (receipt_no, member_id, plan, physical_card, amount, months, period_from, period_to, method, reference_no, notes, collected_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $receiptNo,
                $values['member_id'],
                $plan,
                $values['physical_card'] ? 1 : 0,
                $amount,
                $months,
                $periodFrom->format('Y-m-d'),
                $periodTo->format('Y-m-d'),
                $values['method'],
                $values['reference_no'] !== '' ? $values['reference_no'] : null,
                $values['notes'] !== '' ? $values['notes'] : null,
                (int) $admin['id'],
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            $upd = $pdo->prepare('UPDATE members SET paid_until = ? WHERE id = ?');
            $upd->execute([$periodTo->format('Y-m-d'), $values['member_id']]);

            $pdo->commit();

            log_activity((int) $admin['id'], 'payment.collected', 'payment', $paymentId, [
                'member_id'     => $values['member_id'],
                'receipt_no'    => $receiptNo,
                'amount'        => $amount,
                'months'        => $months,
                'method'        => $values['method'],
                'physical_card' => $values['physical_card'] ? 1 : 0,
            ]);

            redirect('/admin/receipt.php?id=' . $paymentId);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Payment could not be saved: ' . $e->getMessage();
        }
    }
}

$selectedMember = null;

foreach ($members as $m) {
    if ((int) $m['id'] === $selectedId) {
        $selectedMember = $m;
        break;
    }
}

$page_title = 'Collect Payment';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 720px;">
    <div class="card-body p-4">
        <form method="post" action="/admin/collect_payment.php" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="member_id" class="form-label">Member *</label>
                <select class="form-select" id="member_id" name="member_id" required>
                    <option value="">Choose a member…</option>
                    <?php foreach ($members as $m): ?>
                        <option value="<?= (int) $m['id'] ?>"<?= $selectedId === (int) $m['id'] ? ' selected' : '' ?>>
                            <?= e($m['full_name']) ?> — <?= e($m['membership_id'] ?? 'No ID') ?> (<?= e($m['mobile']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($selectedMember !== null): ?>
                    <div class="form-text">Current paid until: <?= e(fmt_date($selectedMember['paid_until'])) ?>.
                    Renewal extends from the current paid_until when still valid, otherwise from today.</div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <span class="form-label d-block">Payment Type *</span>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="mode" id="mode_three" value="three"<?= $values['mode'] === 'three' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="mode_three">3 Months — <?= e(money($threeFee)) ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="mode" id="mode_six" value="six"<?= $values['mode'] === 'six' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="mode_six">6 Months — <?= e(money($sixFee)) ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="mode" id="mode_yearly" value="yearly"<?= $values['mode'] === 'yearly' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="mode_yearly">Yearly — <?= e(money($yearlyFee)) ?> (12 months)</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="mode" id="mode_custom" value="custom"<?= $values['mode'] === 'custom' ? ' checked' : '' ?>>
                    <label class="form-check-label" for="mode_custom">Custom months</label>
                </div>
            </div>

            <div class="mb-3" id="custom_months_wrap" style="<?= $values['mode'] === 'custom' ? '' : 'display: none;' ?>">
                <label for="custom_months" class="form-label">Number of Months</label>
                <select class="form-select" id="custom_months" name="custom_months">
                    <?php foreach ([3, 6, 12] as $n): ?>
                        <option value="<?= e($n) ?>"<?= $values['custom_months'] === $n ? ' selected' : '' ?>><?= e($n) ?> month(s)</option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Custom amount = the fee for that plan length from Settings (3 months <?= e(money($threeFee)) ?>, 6 months <?= e(money($sixFee)) ?>, yearly <?= e(money($yearlyFee)) ?>).</div>
            </div>

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="physical_card" name="physical_card" value="1"<?= !empty($values['physical_card']) ? ' checked' : '' ?>>
                <label class="form-check-label" for="physical_card">
                    <strong>Include a physical printed card</strong> — add
                    <strong><?= e(money($physicalFee)) ?></strong> (one-time, printed and delivered to the member).
                </label>
            </div>

            <div class="mb-3">
                <label for="amount" class="form-label">Amount (Rs.) *</label>
                <input type="number" class="form-control" id="amount" name="amount" required min="1" step="1"
                       value="<?= e($values['amount']) ?>">
                <div class="form-text">Auto-calculated from the payment type; edit it for a discount if needed.</div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="method" class="form-label">Payment Method *</label>
                    <select class="form-select" id="method" name="method">
                        <?php foreach (['Cash', 'JazzCash', 'Easypaisa', 'Bank Transfer'] as $m): ?>
                            <option value="<?= e($m) ?>"<?= $values['method'] === $m ? ' selected' : '' ?>><?= e($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="reference_no" class="form-label">Reference / Transaction No.</label>
                    <input type="text" class="form-control" id="reference_no" name="reference_no" maxlength="100" value="<?= e($values['reference_no']) ?>">
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea class="form-control" id="notes" name="notes" rows="2"><?= e($values['notes']) ?></textarea>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-gold">Save Payment &amp; Show Receipt</button>
                <a href="/admin/payments.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var feesByMonths = {3: <?= (int) $threeFee ?>, 6: <?= (int) $sixFee ?>, 12: <?= (int) $yearlyFee ?>};
    var feeByMode = {three: <?= (int) $threeFee ?>, six: <?= (int) $sixFee ?>, yearly: <?= (int) $yearlyFee ?>};
    var physicalFee = <?= (int) $physicalFee ?>;
    var amount = document.getElementById('amount');
    var customWrap = document.getElementById('custom_months_wrap');
    var customMonths = document.getElementById('custom_months');
    var physical = document.getElementById('physical_card');
    var modes = document.querySelectorAll('input[name="mode"]');

    function recalc() {
        var mode = document.querySelector('input[name="mode"]:checked').value;
        customWrap.style.display = mode === 'custom' ? '' : 'none';
        var base = 0;
        if (mode === 'custom') { base = feesByMonths[parseInt(customMonths.value, 10)] || 0; }
        else { base = feeByMode[mode]; }
        if (physical && physical.checked) { base += physicalFee; }
        amount.value = base;
    }

    modes.forEach(function (r) { r.addEventListener('change', recalc); });
    customMonths.addEventListener('change', recalc);
    if (physical) { physical.addEventListener('change', recalc); }
    if (!amount.value) { recalc(); }
})();
</script>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
