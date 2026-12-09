# Jhang Elite Club — Admin Guide

Short guide for the club admin. Log in at
`https://jhangeliteclub.com/admin/login.php`.

> First login: username `arcignite`. The account must set a new
> password on first login — the system asks you to as soon as you
> sign in. The password itself is never written in this repo.

## Dashboard

The Dashboard shows at a glance: total members, active members,
pending approvals, payments collected this month, and members whose
membership is expiring soon.

## Approving a member (issues the ID + approves payment)

1. Open **Pending Approvals** (or **Members**, filter by Pending).
2. Click a member to open their details. Check the photo, CNIC last 4,
   mobile number and the uploaded payment screenshot / transaction ID.
3. Click **Approve**.
   - The system issues the next Membership ID automatically
     (JEC-0001, JEC-0002, …). IDs are never reused.
   - The payment is marked approved and the membership becomes
     active from today until the end of the paid period
     (3 months for 3 Months, 6 months for 6 Months, 12 months for Yearly).
     If the member asked for a physical printed card, the receipt
     amount includes the extra Rs. 500 print & delivery fee.
   - A verification token is created so the member's card QR code works.
4. If the payment is not genuine, click **Reject** and write a short
   reason. The member can be told the reason and can re-apply.

A member stays **Pending** until approved. An approved member whose
paid period has ended stays **Active** for the grace period
(default 7 days, see Settings), then becomes **Inactive**.
A member can be **Suspended** from the member details page, with a
reason; suspending blocks discounts until the suspension is removed.

## Collecting a fee

1. Open **Payments**, then **Collect Payment**.
2. Search the member by Membership ID (e.g. JEC-0001) or mobile number.
3. Choose the plan (3 Months Rs. 1,000 / 6 Months Rs. 1,600 / Yearly Rs. 2,800), the payment
   method (Cash, JazzCash, Easypaisa, Bank Transfer) and enter the
   reference / transaction ID if there is one.
4. Save. The system:
   - creates a receipt (RCPT-2026-00001, and so on),
   - extends the member's `paid_until` by the plan length,
   - records who collected the payment.
5. Open the receipt from the payment list to print it or show it to
   the member.

Renewals work the same way — collect the fee and the membership is
extended from the current `paid_until` (or from today if it expired).

## Printing cards (single + bulk)

- **Single card:** open a member's details and click **Print Card**.
  This opens the CR80 card (85.6 mm × 54 mm, front and back) ready
  to print. The front shows the photo, name, Membership ID and
  validity; the back shows the QR code, terms and signature line.
- **Bulk print:** open **Print Cards** and tick the members you want,
  then **Print Selected**. All chosen cards print one after another,
  each on its own page.
- Re-printing a card is safe: the system counts how many times a
  card was printed and updates the card version.

## Adding vendors

1. Open **Vendors**, then **Add Vendor**.
2. Fill in the business name, category (Restaurant, Gym, Clinic,
   Pharmacy, Clothing, Salon, Hotel, Other), the discount
   (e.g. "15% off on all food items" and 15 in the percent field),
   address, city, phone / WhatsApp and the validity dates.
3. Upload a logo or banner image if you have one.
4. Tick **Featured** to show the vendor on the home page, and set
   **Sort order** to control the order on the Vendors page.
5. Save. The vendor appears on the public Vendors page immediately.
   Use **Active / Inactive** to hide a vendor without deleting it.

**Vendor Requests:** businesses that ask to join fill in the form on
the public site. They appear under **Vendor Requests** — review the
request, then approve it (creates the vendor) or reject it.

## Managing settings

Open **Settings** to change:

- **Fees** — 3 Months fee (Rs. 1,000), 6 Months fee (Rs. 1,600),
  Yearly fee (Rs. 2,800) and the Physical printed card fee (Rs. 500).
  The 6 Months / Yearly savings shown on the site are computed from
  the 3-month fee, so change them here and every page updates.
- **Grace period** — days after `paid_until` during which a member
  still counts as Active (default 7).
- **Payment QR / account details** — upload the payment QR code
  image and write the JazzCash / Easypaisa / bank account details
  shown on the registration page.
- **Club contact details** — address, phone, WhatsApp and email,
  shown in the site footer and on the Contact page.
- **Email (SMTP)** — the SMTP host, port, username, password,
  encryption, from email and from name of the club email account.
  These are used to send the welcome email when a member is
  approved. Use the **Send Test Email** button to check the
  details; it sends a test email to the admin notification email
  without saving. If the welcome email cannot be sent, the approval
  still goes through and the failure is noted on the member page
  and in the Activity Log.
- **Card terms** — the short terms printed on the back of the card.

Only a Super Admin can change settings and manage other admin accounts
(**Admins** page: add staff admins, deactivate accounts, reset
passwords). Staff admins can manage members, payments, vendors and
cards, but not settings or admins.

## Activity log

**Activity Log** records who did what and when — approvals,
payments, card prints, vendor changes and setting changes. Check it
whenever something looks wrong.
