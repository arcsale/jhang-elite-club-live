# Jhang Elite Club — Membership Website (Hosting Layout)

Private membership club in Jhang, Punjab, Pakistan.
Site: **https://jhangeliteclub.com**

Stack: plain PHP 8.1+ (no framework), PDO + MySQL 8 / MariaDB 10.6+,
Bootstrap 5.3 via CDN, Apache on cPanel shared hosting.
Theme: Deep Navy `#0B1F3A` + Gold `#C9A227`.

This repo is the **hosting layout** of the site. Only the files in
`public_html/` are served to visitors. Everything else
(`includes/`, `vendor/`, `install.sql`, `scripts/`, `migrations/`)
lives **outside the web root**, so the browser can never reach it.

## Layout

```
jhang-elite-club-live/
├── public_html/                 Web root — the domain points here
│   ├── index.php, about.php, register.php, vendors.php,
│   │   verify.php, contact.php, faq.php   Public pages
│   ├── admin/                   Admin panel (login protected)
│   ├── assets/css/style.css     Navy + Gold theme
│   ├── assets/js/main.js        Hero slider (2s), previews, confirms
│   ├── assets/img/              Logo, hero images, vendor banners
│   ├── uploads/                 Member photos, payment screenshots
│   │   └── members|vendors|settings|payments
│   ├── robots.txt, sitemap.xml
│   └── .htaccess                HTTPS, security headers
├── includes/                    Private — NEVER in the web root
│   ├── config.php               DB credentials, site constants
│   ├── db.php                   PDO singleton
│   ├── functions.php            Helpers (fees, status, uploads, IDs)
│   ├── mailer.php               Email sending (PHPMailer / mail())
│   ├── auth.php                 Admin login / lockout / guards
│   ├── csrf.php                 CSRF tokens
│   ├── header.php / footer.php  Public layout
│   └── admin_header.php / admin_footer.php
├── vendor/phpqrcode/            QR code library (QRcode::png)
├── vendor/phpmailer/            PHPMailer (welcome emails)
├── composer.json                PHPMailer dependency
├── install.sql                  Full schema + seed data
├── migrations/                  One-off DB updates
├── scripts/decode-assets.sh     Decode base64 images (see below)
├── README.md                    This file
└── ADMIN_GUIDE.md               Admin user guide
```

The code only assumes one thing about the layout: `public_html/`
and the private folders (`includes/`, `vendor/`) sit side by side
under the same parent folder. Keep that, and the site works.

## Membership plans

| Plan | Price | Covers |
|------|-------|--------|
| 3 Months | Rs. 1,000 | 3 months |
| 6 Months | Rs. 1,600 | 6 months |
| Yearly | Rs. 2,800 | 12 months |

The 6 Months plan saves **Rs. 400** versus two 3-month plans
(Rs. 1,000 × 2 = Rs. 2,000), i.e. **20% OFF**; the Yearly plan saves
**Rs. 1,200** versus four 3-month plans (Rs. 1,000 × 4 = Rs. 4,000),
i.e. **30% OFF**. Savings are computed from the stored fees
(`fee_3months`, `fee_6months`, `fee_12months` in Settings) wherever
they are shown — they are never hard-coded.

**Physical printed card:** a member who wants the card physically
printed and delivered pays an extra **Rs. 500** one-time
(`physical_card_fee` in Settings). Tick the option on the Register
page; the amount to pay updates to plan fee + Rs. 500.

Membership IDs look like **JEC-0001** (4-digit, zero-padded) and are
issued only when an admin approves a member.

## Welcome email on approval

When an admin approves a member for the first time (the moment the
JEC ID is issued), the member gets a welcome email from the club
business email, if they gave an email address when registering.
The email says welcome, and includes their name, their JEC
membership ID, their plan and how long the membership is valid for.
Members who gave no email address get no email, and nothing breaks.

The email is sent with PHPMailer (`phpmailer/phpmailer`, see
`composer.json`; run `composer install` after uploading if the
`vendor/phpmailer` folder is missing). The SMTP details are set in
**Admin > Settings > Email (SMTP)**: host, port, username, password,
encryption (tls / ssl / none), from email and from name. They ship
empty: enter the club email account details there. The **Send Test
Email** button on the same page sends a test message to the admin
notification email using the typed values, without saving, and
reports honestly whether it worked and how it was sent. When no
SMTP host is set, the site falls back to the server mail transport.

Sending never blocks the approval: if the welcome email cannot be
sent, the approval still completes, the failure is written to the
activity log (`member.greeting_email_failed`) and the admin sees a
note on the member page. A successful send is logged as
`member.greeting_email_sent`.

## cPanel deployment steps

1. **Upload the files**
   - Upload this whole repo to the hosting account (File Manager
     or FTP/SFTP), keeping the folder structure exactly as it is.
   - Point the domain at the `public_html/` folder:
     - **Addon domain or subdomain:** in hPanel/cPanel > Domains,
       set the domain's document root to the repo's `public_html`
       folder.
     - **Primary domain:** the document root is the account's
       `public_html`. In that case move the *contents* of the
       repo's `public_html/` into the account's `public_html/`,
       and move the private folders (`includes/`, `vendor/`,
       `install.sql`, `scripts/`, `migrations/`, `composer.json`,
       `README.md`, `ADMIN_GUIDE.md`) into a folder one level
       above it (for example `/home/username/jec-private/`).
       The layout must stay as shown above: `public_html/` and
       the private folders side by side under one parent.
   - Never put `includes/`, `vendor/` or `install.sql` inside a
     web-served folder.

2. **Create the database**
   - cPanel > MySQL Databases: create a database (e.g.
     `youruser_jhangeliteclub`) and a MySQL user with a strong
     password, then add the user to the database with ALL privileges.

3. **Import the schema**
   - cPanel > phpMyAdmin: select the new database, click **Import**,
     choose `install.sql`, click **Go**.
   - This creates all tables and seed data: settings, one Super Admin,
     3 sample members (JEC-0001 to JEC-0003) and 4 sample vendors.
   - After the import, `install.sql` can be deleted from the server
     (it is outside the web root, so it is not reachable from the
     browser either way).

4. **Edit the configuration**
   - Open `includes/config.php` and set `DB_NAME`, `DB_USER` and
     `DB_PASS` to the database, user and password from step 2.
     (Environment variables `MYSQLHOST`, `MYSQLPORT`,
     `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD` and
     `DATABASE_URL` take precedence when they are set.)
   - `SITE_URL` is already `https://jhangeliteclub.com`. If the
     site runs on a different domain, set the `SITE_URL`
     environment variable or change the fallback in `config.php`.
   - Do not change anything else unless you know what it does.

5. **Set folder permissions**
   - `public_html/uploads/` and its subfolders
     (`uploads/members`, `uploads/vendors`, `uploads/settings`,
     `uploads/payments`) must be writable by the web server
     (755, or 775 if your host needs it).
   - `vendor/phpqrcode/cache/` ships empty (with a `.gitkeep`) and
     must stay writable, so QR code mask files can be cached on
     first use.
   - All other files: 644, folders: 755.

6. **Enable SSL**
   - cPanel > SSL/TLS Status: enable AutoSSL / Let's Encrypt for
     `jhangeliteclub.com` (and `www`). The site forces HTTPS via
     `.htaccess`, so SSL must be active or pages will not load.

7. **First login**
   - Go to `https://jhangeliteclub.com/admin/login.php`.
   - Username: **`arcignite`**
   - The seeded account must change its password on first login
     (the system asks for a new password immediately). The password
     itself is never written in this repo; only its bcrypt hash is
     stored in `install.sql`. Then go to **Settings** and fill in the
     club phone, WhatsApp, email, payment QR code and payment
     methods. To send the welcome emails, also fill in the
     SMTP details in **Settings > Email (SMTP)** and use the
     **Send Test Email** button to check them.

## Images

Binary images are stored in the repo as base64 text
(`public_html/assets/img/*.b64`) because the GitHub connector
cannot push binary files. The real image files are also included
in this tree. If any image file is ever missing after upload,
regenerate it from the repo root with:

```
sh scripts/decode-assets.sh
```

## Key rules for future work

- Fees come from Settings (`fee_3months`, `fee_6months`, `fee_12months`,
  `physical_card_fee`) — never hard-code a price anywhere.
- Membership IDs are issued only inside a DB transaction via
  `issue_membership_id()` in `includes/functions.php`.
- Receipt numbers come from `next_receipt_no()` (RCPT-YYYY-00001,
  counter resets each year).
- All output goes through `e()`; all queries use PDO prepared
  statements; all admin POST forms use `csrf_field()`.
- Member status is computed by `member_status()` — Active includes
  the grace period (`grace_period_days`, default 7) after `paid_until`.
- The welcome email is sent only on a first approval, after the
  transaction commits, and only when the member gave an email
  address. It never blocks the approval; a failure is logged as
  `member.greeting_email_failed` and noted on the member page.
- Keep the layout: web files only in `public_html/`; `includes/`,
  `vendor/` and `install.sql` stay outside the web root.

## Not included (future additions)

- Complaints / Refund pages (public form + admin handling).
- Track-by-phone application status page (status is checked by
  Membership ID + CNIC last 4 on the Verify page instead).
