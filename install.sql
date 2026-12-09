-- ============================================================
-- Jhang Elite Club — Database Installation Script
-- Site: https://jhangeliteclub.com
-- Shared hosting: cPanel, Apache, PHP 8.1+, MySQL 8 / MariaDB 10.6+
-- Charset: utf8mb4, Engine: InnoDB
--
-- HOW TO INSTALL (cPanel):
--   1. Create a MySQL database and user in cPanel > MySQL Databases.
--   2. Open phpMyAdmin, select the database, click Import, choose
--      this file, and click Go.
--   3. Edit includes/config.php with the database name, user and
--      password you just created.
--   4. Log in at /admin/login.php with the admin username seeded
--      below. The seeded account must change its password on first
--      login: the password itself is never written in this file,
--      only its bcrypt hash.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+05:00';

-- ------------------------------------------------------------
-- Table: admins
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin', 'staff') NOT NULL DEFAULT 'staff',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    last_login DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: counters
-- Sequential counters issued under transaction lock
-- (SELECT ... FOR UPDATE). membership_seq is never reused.
-- receipt_seq_YYYY resets every calendar year.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS counters (
    name VARCHAR(50) NOT NULL PRIMARY KEY,
    value INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: members
-- membership_id (JEC-0001) is issued ONLY on admin approval.
-- A member row is soft-deleted via deleted_at, never hard-deleted.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    membership_seq INT NULL UNIQUE,
    membership_id VARCHAR(12) NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    guardian_name VARCHAR(100) NULL,
    mobile VARCHAR(11) NOT NULL UNIQUE,
    cnic_last4 CHAR(4) NOT NULL,
    dob DATE NOT NULL,
    gender ENUM('Male', 'Female', 'Other') NULL,
    email VARCHAR(150) NULL,
    address VARCHAR(255) NULL,
    photo_path VARCHAR(255) NOT NULL,
    plan ENUM('three', 'six', 'yearly') NOT NULL DEFAULT 'three',
    physical_card TINYINT(1) NOT NULL DEFAULT 0,
    payment_screenshot_path VARCHAR(255) NULL,
    payment_txn_id VARCHAR(100) NULL,
    payment_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    payment_notes TEXT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    is_suspended TINYINT(1) NOT NULL DEFAULT 0,
    suspend_reason VARCHAR(255) NULL,
    joined_at DATE NULL,
    paid_until DATE NULL,
    verify_token CHAR(32) NULL UNIQUE,
    card_version INT NOT NULL DEFAULT 0,
    card_printed_at DATETIME NULL,
    card_print_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_members_mobile (mobile),
    INDEX idx_members_membership_id (membership_id),
    INDEX idx_members_paid_until (paid_until),
    INDEX idx_members_status (status),
    INDEX idx_members_dob (dob)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: payments
-- One row per fee collection. receipt_no is unique (RCPT-YYYY-00001).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    receipt_no VARCHAR(20) NOT NULL UNIQUE,
    member_id INT NOT NULL,
    plan ENUM('three', 'six', 'yearly') NOT NULL,
    physical_card TINYINT(1) NOT NULL DEFAULT 0,
    amount DECIMAL(10, 2) NOT NULL,
    months INT NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    method ENUM('Cash', 'JazzCash', 'Easypaisa', 'Bank Transfer') NOT NULL,
    reference_no VARCHAR(100) NULL,
    notes TEXT NULL,
    collected_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payments_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_collected_by FOREIGN KEY (collected_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: vendors (alliance / discount partners)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS vendors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    logo_path VARCHAR(255) NULL,
    category ENUM('Restaurant', 'Gym', 'Clinic', 'Pharmacy', 'Clothing', 'Salon', 'Hotel', 'Doctors', 'Sports', 'Legal', 'Kids', 'Events & Functions', 'Other') NOT NULL DEFAULT 'Other',
    discount_text VARCHAR(255) NULL,
    discount_percent INT NULL,
    description TEXT NULL,
    address VARCHAR(255) NULL,
    city VARCHAR(100) NULL,
    phone VARCHAR(20) NULL,
    whatsapp VARCHAR(20) NULL,
    email VARCHAR(150) NULL,
    map_url VARCHAR(255) NULL,
    terms TEXT NULL,
    valid_from DATE NULL,
    valid_to DATE NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: vendor_requests (businesses asking to join)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS vendor_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    business_name VARCHAR(150) NOT NULL,
    contact_person VARCHAR(100) NULL,
    phone VARCHAR(20) NULL,
    category VARCHAR(50) NULL,
    message TEXT NULL,
    status ENUM('new', 'reviewed', 'approved', 'rejected') NOT NULL DEFAULT 'new',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: settings (key/value site configuration)
-- Fees are read from here everywhere; never hard-code a fee.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(100) NOT NULL PRIMARY KEY,
    value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: verification_logs
-- One row per QR / ID verification lookup (audit trail).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS verification_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    member_id INT NULL,
    scanned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    CONSTRAINT fk_verification_logs_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: activity_logs (admin audit trail)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NULL,
    action VARCHAR(100) NOT NULL,
    entity VARCHAR(50) NULL,
    entity_id INT NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_admin (admin_id),
    INDEX idx_activity_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: login_attempts (brute-force lockout tracking)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NULL,
    ip VARCHAR(45) NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_user_ip (username, ip),
    INDEX idx_login_attempts_at (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Counters: membership_seq = 3 because three sample members
-- below already hold JEC-0001 .. JEC-0003.
INSERT INTO counters (name, value) VALUES
    ('membership_seq', 3),
    ('receipt_seq', 0)
ON DUPLICATE KEY UPDATE value = VALUES(value);

-- Settings
INSERT INTO settings (`key`, value) VALUES
    ('fee_3months', '1000'),
    ('fee_6months', '1600'),
    ('fee_12months', '2800'),
    ('physical_card_fee', '500'),
    ('admission_fee', '0'),
    ('grace_period_days', '7'),
    ('club_name', 'Jhang Elite Club'),
    ('club_address', 'Jhang, Punjab, Pakistan'),
    ('club_phone', '03188697700'),
    ('club_whatsapp', '03188697700'),
    ('club_email', 'admin@jhangeliteclub.com'),
    ('smtp_host', ''),
    ('smtp_port', '587'),
    ('smtp_user', ''),
    ('smtp_pass', ''),
    ('smtp_encryption', 'tls'),
    ('smtp_from_email', ''),
    ('smtp_from_name', 'Jhang Elite Club'),
    ('payment_qr_path', ''),
    ('payment_methods', '[]'),
    ('payment_account_details', ''),
    ('card_terms', 'This card is the property of Jhang Elite Club. Discounts are available to active members only.')
ON DUPLICATE KEY UPDATE value = VALUES(value);

-- Super Admin (username "arcignite"). Only the bcrypt hash is
-- stored here; the password itself is never written in this file.
-- The account must change its password on first login
-- (must_change_password = 1), so the owner sets a fresh password
-- the first time the deployed site is opened.
INSERT INTO admins (name, username, email, password_hash, role, is_active, must_change_password) VALUES
    ('Club Admin', 'arcignite', 'admin@jhangeliteclub.com', '$2y$10$GlIN0cPBRLas4DXk4UOW5ObIRomNLJNMJ9eyQlqmSgcWQQKi4cSmW', 'super_admin', 1, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email), role = VALUES(role);

-- Sample members (approved, paid until 2027-12-05)
INSERT INTO members
    (membership_seq, membership_id, full_name, guardian_name, mobile, cnic_last4, dob, gender, email, address, photo_path, plan, payment_status, status, joined_at, paid_until, verify_token)
VALUES
    (1, 'JEC-0001', 'Ahmed Raza', 'Muhammad Raza', '03001234567', '1234', '1995-03-14', 'Male', 'ahmed.raza@example.com', 'Satellite Town, Jhang', 'assets/img/member-placeholder.png', 'yearly', 'approved', 'approved', '2026-01-05', '2027-12-05', '9ed3bd1292d06547487a227968b26493'),
    (2, 'JEC-0002', 'Ayesha Khan', 'Imran Khan', '03017654321', '5678', '1998-07-22', 'Female', 'ayesha.khan@example.com', 'Civil Lines, Jhang', 'assets/img/member-placeholder.png', 'three', 'approved', 'approved', '2026-06-10', '2027-12-05', '5a5637ce06589b7669a6dc7bceb8a0ae'),
    (3, 'JEC-0003', 'Bilal Hussain', 'Ghulam Hussain', '03339876543', '9012', '1990-11-02', 'Male', 'bilal.hussain@example.com', 'Yousaf Shah Road, Jhang', 'assets/img/member-placeholder.png', 'yearly', 'approved', 'approved', '2026-03-18', '2027-12-05', '5bcff9512511a167fcabf2f2be427a2f')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

-- Sample vendors (valid through 2027; banners are the HD images
-- in assets/img/vendor-banner-*.webp). whatsapp is the vendor's
-- phone number and map_url is a Google Maps search link, so the
-- WhatsApp and Directions buttons render on the vendor cards.
INSERT INTO vendors
    (name, category, discount_text, discount_percent, description, address, city, phone, whatsapp, map_url, logo_path, valid_from, valid_to, is_featured, sort_order, is_active)
VALUES
    ('Shahi Dastarkhwan Restaurant', 'Restaurant', '15% off on all food items', 15, 'Traditional Pakistani cuisine — BBQ, karahi and desi dishes in the heart of Jhang.', 'Main Bazaar Road', 'Jhang', '03001230001', '03001230001', 'https://www.google.com/maps/search/?api=1&query=Shahi%20Dastarkhwan%20Restaurant%2C%20Main%20Bazaar%20Road%2C%20Jhang', 'assets/img/vendor-banner-shahi.webp', '2026-01-01', '2027-12-31', 1, 1, 1),
    ('Al-Shifa Pharmacy', 'Pharmacy', '10% off on all medicines', 10, 'Genuine medicines, surgical items and health care products at discounted rates.', 'Railway Road', 'Jhang', '03001230002', '03001230002', 'https://www.google.com/maps/search/?api=1&query=Al-Shifa%20Pharmacy%2C%20Railway%20Road%2C%20Jhang', 'assets/img/vendor-banner-alshifa.webp', '2026-01-01', '2027-12-31', 0, 2, 1),
    ('Powerhouse Fitness Gym', 'Gym', '20% off on monthly membership', 20, 'Modern gym with cardio, strength training and certified trainers.', 'Satellite Town', 'Jhang', '03001230003', '03001230003', 'https://www.google.com/maps/search/?api=1&query=Powerhouse%20Fitness%20Gym%2C%20Satellite%20Town%2C%20Jhang', 'assets/img/vendor-banner-powerhouse.webp', '2026-01-01', '2027-12-31', 1, 3, 1),
    ('Libaas Clothing House', 'Clothing', '10% off on ready-made garments', 10, 'Men and women ready-made garments, winter wear and seasonal collections.', 'Bazaar Chowk', 'Jhang', '03001230004', '03001230004', 'https://www.google.com/maps/search/?api=1&query=Libaas%20Clothing%20House%2C%20Bazaar%20Chowk%2C%20Jhang', 'assets/img/vendor-banner-libaas.webp', '2026-01-01', '2027-12-31', 0, 4, 1);

-- ============================================================
-- End of install.sql
-- ============================================================
