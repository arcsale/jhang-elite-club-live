<?php
/**
 * Jhang Elite Club — Shared membership card markup (CR80, 85.6mm x 54mm).
 *
 * Included by admin/print_card.php (single card), admin/print_bulk.php
 * (bulk sheets) and index.php (home page flip card) so the card
 * design can never drift between the two. This file outputs no page
 * of its own; it only defines the render functions and the shared
 * print CSS.
 *
 * Card template v2: simple. Times New Roman throughout. Dark navy
 * #0B1F3A + gold #C9A227 + light cream #F7F2E7.
 * Front: navy header band with the logo and "Jhang Elite Club" in
 * gold, centred as one group, gold divider under it; cream body;
 * passport photo on the left with the JEC ID badge directly below
 * it; only Member Name, masked CNIC and Contact on the right.
 * Back: all cream, navy double border frame, framed QR in the
 * centre with "Scan to Verify Membership", Contact Us email and
 * www.jhangeliteclub.com.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/qr_helper.php';

/**
 * Print the shared <style> block for the card faces.
 * Call once per print page, inside <head>.
 *
 * @return void
 */
function card_print_styles(): void
{
    ?>
    <style>
        /* ---- CR80 card faces, template v2 (shared by single + bulk print) ---- */
        .card-cr80 {
            width: 85.6mm;
            height: 54mm;
            border-radius: 3mm;
            overflow: hidden;
            position: relative;
            background: #f7f2e7;
            color: #0b1f3a;
            font-family: 'Times New Roman', Times, serif;
            flex-shrink: 0;
        }
        .card-front {
            border: 0.6mm solid #c9a227;
            box-shadow: 0 0 0 0.25mm #c9a227;
        }
        .card-front::after,
        .card-back::after {
            content: '';
            position: absolute;
            inset: 1.2mm;
            border: 0.25mm solid rgba(201, 162, 39, .6);
            border-radius: 2mm;
            pointer-events: none;
        }
        /* ---- Front: centred navy header ---- */
        .card-head-v2 {
            background: linear-gradient(180deg, #0b1f3a 0%, #10294a 100%);
            text-align: center;
            padding: 1.8mm 3mm 1.4mm;
            border-bottom: 0.4mm solid #c9a227;
        }
        .card-head-v2 img {
            width: 7mm;
            height: 7mm;
            object-fit: contain;
            border: 0.3mm solid #c9a227;
            border-radius: 50%;
            background: #0b1f3a;
            padding: 0.4mm;
        }
        .card-head-v2 .card-club {
            font-size: 5mm;
            font-weight: 700;
            letter-spacing: .5mm;
            line-height: 1.15;
            color: #c9a227;
            margin-top: 0.4mm;
        }
        .card-head-v2 .card-sub {
            font-size: 2.2mm;
            letter-spacing: 1.6mm;
            color: rgba(255, 255, 255, .8);
            text-transform: uppercase;
        }
        /* ---- Front: cream body, photo left + ID badge, 3 fields right ---- */
        .card-body-v2 {
            display: flex;
            gap: 3.5mm;
            padding: 2mm 3.5mm;
        }
        .card-photo-col {
            width: 15mm;
            flex-shrink: 0;
            text-align: center;
        }
        .card-photo {
            width: 15mm;
            height: 19mm;
            object-fit: cover;
            border: 0.5mm solid #0b1f3a;
            outline: 0.25mm solid #c9a227;
            outline-offset: 0.4mm;
            border-radius: 1mm;
            background: #ffffff;
            display: block;
        }
        .card-id-badge {
            margin-top: 1.4mm;
            background: linear-gradient(180deg, #d9b64a 0%, #c9a227 100%);
            color: #0b1f3a;
            font-size: 2.7mm;
            font-weight: 700;
            letter-spacing: .15mm;
            padding: 0.6mm 0.4mm;
            border: 0.3mm solid #c9a227;
            border-radius: 1mm;
            white-space: nowrap;
        }
        .card-fields { min-width: 0; flex: 1; padding-top: 0.4mm; }
        .card-field { margin-bottom: 1.6mm; }
        .card-field:last-child { margin-bottom: 0; }
        .card-field .card-label {
            display: block;
            font-size: 2.4mm;
            letter-spacing: .8mm;
            text-transform: uppercase;
            color: #7a6a2f;
        }
        .card-field .card-value {
            display: block;
            font-size: 3.9mm;
            font-weight: 700;
            line-height: 1.2;
            color: #0b1f3a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        /* ---- Back: all cream, navy double border, centred QR ---- */
        .card-back {
            border: 0.6mm solid #0b1f3a;
            box-shadow: 0 0 0 0.25mm #c9a227;
            text-align: center;
        }
        .card-back-inner-v2 {
            padding: 3mm 3mm 0;
        }
        .card-back-inner-v2 .scan-label {
            font-size: 3mm;
            font-weight: 700;
            letter-spacing: 1.2mm;
            color: #c9a227;
            text-transform: uppercase;
        }
        .card-qr-box-v2 {
            background: #ffffff;
            border: 0.5mm solid #0b1f3a;
            outline: 0.25mm solid #c9a227;
            outline-offset: 0.4mm;
            border-radius: 1.5mm;
            padding: 1.2mm;
            width: 22mm;
            height: 22mm;
            margin: 1.6mm auto 1.4mm;
        }
        .card-qr-box-v2 img { width: 100%; height: 100%; display: block; }
        .card-back-inner-v2 .scan-line {
            font-size: 3mm;
            font-weight: 700;
            color: #0b1f3a;
        }
        .card-back-inner-v2 .contact {
            font-size: 2.7mm;
            line-height: 1.5;
            color: #0b1f3a;
            margin-top: 1mm;
        }
        .card-back-foot {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            background: #0b1f3a;
            color: #c9a227;
            font-size: 2.6mm;
            letter-spacing: .8mm;
            padding: 1.1mm 3mm;
        }
    </style>
    <?php
}

/**
 * Render the FRONT of a member's CR80 card (template v2).
 *
 * Shows the member photo with the JEC ID badge below it, and only
 * Member Name, masked CNIC and Contact on the right.
 *
 * @param array $member Member row.
 * @return void
 */
function render_card_front(array $member): void
{
    ?>
    <div class="card-cr80 card-front">
        <div class="card-head-v2">
            <img src="/assets/img/logo.png" alt="Jhang Elite Club logo">
            <div class="card-club">Jhang Elite Club</div>
            <div class="card-sub">Membership Card</div>
        </div>
        <div class="card-body-v2">
            <div class="card-photo-col">
                <img class="card-photo" src="<?= e(member_photo_url($member)) ?>" alt="Photo of <?= e($member['full_name']) ?>">
                <div class="card-id-badge"><?= e($member['membership_id']) ?></div>
            </div>
            <div class="card-fields">
                <div class="card-field">
                    <span class="card-label">Member Name</span>
                    <span class="card-value"><?= e($member['full_name']) ?></span>
                </div>
                <div class="card-field">
                    <span class="card-label">CNIC</span>
                    <span class="card-value"><?= e(mask_cnic((string) $member['cnic_last4'])) ?></span>
                </div>
                <div class="card-field">
                    <span class="card-label">Contact</span>
                    <span class="card-value"><?= e($member['mobile']) ?></span>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Render the BACK of a member's CR80 card (template v2).
 *
 * Cream back with a navy double border, framed QR in the centre,
 * "Scan to Verify Membership" and the club contact details.
 *
 * @param array $member Member row.
 * @return void
 */
function render_card_back(array $member): void
{
    $qrUri     = qr_data_uri(verify_url($member));
    $clubEmail = settings_get('club_email', 'admin@jhangeliteclub.com');
    ?>
    <div class="card-cr80 card-back">
        <div class="card-back-inner-v2">
            <div class="scan-label">Scan to Verify</div>
            <div class="card-qr-box-v2">
                <img src="<?= e($qrUri) ?>" alt="QR code to verify membership <?= e($member['membership_id']) ?>">
            </div>
            <div class="scan-line">Scan to Verify Membership</div>
            <div class="contact">
                Contact Us: <?= e($clubEmail) ?><br>
                www.jhangeliteclub.com
            </div>
        </div>
        <div class="card-back-foot">www.jhangeliteclub.com</div>
    </div>
    <?php
}

/**
 * Render a member's card as an on-screen 3D flip card (front and
 * back on one element, with a Flip Card button). Used on the home
 * page. Clicking the card or the button turns it over.
 *
 * @param array $member Member row.
 * @return void
 */
function render_flip_card(array $member): void
{
    ?>
    <div class="jec-flip-wrap">
        <div class="jec-flip-card" id="homeFlipCard" tabindex="0" role="button" aria-label="Flip membership card to see the other side">
            <div class="jec-flip-face jec-flip-front"><?php render_card_front($member); ?></div>
            <div class="jec-flip-face jec-flip-back"><?php render_card_back($member); ?></div>
        </div>
        <button type="button" class="btn btn-navy mt-3" data-flip-target="homeFlipCard">Flip Card</button>
    </div>
    <?php
}
