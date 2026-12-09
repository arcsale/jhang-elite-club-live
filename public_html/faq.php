<?php
/**
 * Jhang Elite Club — Frequently asked questions.
 *
 * One dedicated page (not a section on Home). The questions and
 * answers use only the club's real facts: plans and fees from
 * settings, payment by screenshot and transaction ID, vendor
 * discounts for active members, verification by ID plus CNIC
 * last 4 or QR scan, and the club contact details.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$page_title       = 'FAQs';
$page_description = 'Frequently asked questions about Jhang Elite Club: membership plans and fees, how to pay, vendor discounts, card verification, validity and renewal.';
$page_breadcrumbs = [
    ['name' => 'Home', 'url' => '/index.php'],
    ['name' => 'FAQs', 'url' => '/faq.php'],
];

$threeFee    = plan_price('three');
$sixFee      = plan_price('six');
$yearlyFee   = plan_price('yearly');
$sixSaving   = plan_saving('six');
$saving      = plan_saving('yearly');
$physicalFee = physical_card_fee();

$faqs = [
    [
        'q' => 'How do I get a Jhang Elite Club card?',
        'a' => 'Fill in the Register form with your name, mobile number, photo and the last 4 digits of your CNIC, then pay and send your payment screenshot and transaction ID. The club admin checks your application and payment. Once it is approved, your membership ID is issued and your card is ready.',
    ],
    [
        'q' => 'How much does membership cost?',
        'a' => '3 Months costs ' . money($threeFee) . '. 6 Months costs ' . money($sixFee) . ' and saves you ' . money($sixSaving['save']) . '. Yearly costs ' . money($yearlyFee) . ' and saves you ' . money($saving['save']) . '. A physical printed card delivered to you costs ' . money($physicalFee) . ' extra.',
    ],
    [
        'q' => 'How do I pay for my membership?',
        'a' => 'Pay with the QR code or the account details shown on the Register page. Then upload your payment screenshot and your transaction ID with your application. The admin confirms the payment before approving your membership.',
    ],
    [
        'q' => 'How do the vendor discounts work?',
        'a' => 'Show your membership card at any alliance vendor listed on the Vendors page. The discount shown on the vendor card applies to active members. Each vendor sets its own discount, so check the vendor card before you visit.',
    ],
    [
        'q' => 'How can I check if a membership card is real?',
        'a' => 'Open the Verify page and enter the membership ID and the last 4 digits of the CNIC, or scan the QR code on the back of the card. The page shows ACTIVE, INACTIVE/EXPIRED, or INVALID CARD.',
    ],
    [
        'q' => 'How long does my membership last?',
        'a' => 'Your plan decides. 3 Months lasts 3 months, 6 Months lasts 6 months, and Yearly lasts 1 year. The time starts on the day the admin approves your membership, and you can check your valid until date any time on the Verify page.',
    ],
    [
        'q' => 'How do I renew my membership?',
        'a' => 'Contact the club with your membership ID on WhatsApp 03188697700 or by email at admin@jhangeliteclub.com, pay for your new plan, and the admin extends your membership.',
    ],
    [
        'q' => 'What happens if my membership expires?',
        'a' => 'Your card shows INACTIVE/EXPIRED on the Verify page and vendors will not give you the discount until you renew. You have a 7 day grace period after the expiry date to renew your membership.',
    ],
    [
        'q' => 'How do I get the physical printed card?',
        'a' => 'Tick the physical printed card option when you register. It costs ' . money($physicalFee) . ' extra and the printed card is delivered to the address you give on the form.',
    ],
    [
        'q' => 'Who do I contact if I need help?',
        'a' => 'Email the club at admin@jhangeliteclub.com or message on WhatsApp at 03188697700. You can also visit the club in Jhang, Punjab, Pakistan.',
    ],
];

$faqEntities = [];
foreach ($faqs as $faq) {
    $faqEntities[] = [
        '@type'          => 'Question',
        'name'           => $faq['q'],
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text'  => $faq['a'],
        ],
    ];
}
$page_schema_extra = [
    '@type'      => 'FAQPage',
    'mainEntity' => $faqEntities,
];

require __DIR__ . '/../includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <h1 class="section-title text-center mb-2">Frequently Asked Questions</h1>
                <p class="text-center text-muted mb-4">
                    Answers to the questions members ask most. If your question is not here, contact the club.
                </p>
                <div class="accordion faq-accordion" id="faqAccordion">
                    <?php foreach ($faqs as $i => $faq): ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="faq-heading-<?= $i ?>">
                                <button class="accordion-button<?= $i === 0 ? '' : ' collapsed' ?>" type="button"
                                        data-bs-toggle="collapse" data-bs-target="#faq-collapse-<?= $i ?>"
                                        aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="faq-collapse-<?= $i ?>">
                                    <?= e($faq['q']) ?>
                                </button>
                            </h2>
                            <div id="faq-collapse-<?= $i ?>" class="accordion-collapse collapse<?= $i === 0 ? ' show' : '' ?>"
                                 aria-labelledby="faq-heading-<?= $i ?>" data-bs-parent="#faqAccordion">
                                <div class="accordion-body"><?= e($faq['a']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="text-center mt-4 mb-0">
                    Still have a question? <a href="/contact.php">Contact the club</a> or message us on
                    <a href="https://wa.me/923188697700" target="_blank" rel="noopener">WhatsApp</a>.
                </p>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
