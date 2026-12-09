<?php
/**
 * Jhang Elite Club — Email sending.
 *
 * Sends through PHPMailer. When SMTP is configured in Admin Settings
 * (host, port, user, password, encryption) the mail goes through
 * that SMTP server. When no SMTP host is set, PHPMailer falls back
 * to the server mail transport (PHP mail()). When PHPMailer is not
 * installed at all, plain PHP mail() is used instead.
 *
 * Every function returns an array with ok (bool), error (string)
 * and transport (string), so the caller can report honestly what
 * happened instead of guessing.
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Load the PHPMailer classes when they are available.
 *
 * Tries the Composer autoloader first, then the manual vendor copy.
 *
 * @return bool True when PHPMailer is available.
 */
function mailer_load_phpmailer(): bool
{
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return true;
    }

    $autoload = BASE_PATH . '/vendor/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    }

    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return true;
    }

    $base = BASE_PATH . '/vendor/phpmailer/phpmailer/src/';

    foreach (['Exception.php', 'SMTP.php', 'PHPMailer.php'] as $file) {
        if (is_file($base . $file)) {
            require_once $base . $file;
        }
    }

    return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
}

/**
 * Read an SMTP setting, with optional per-call overrides.
 *
 * Overrides let the Admin Settings test-email button try the values
 * just typed into the form without saving them first.
 *
 * @param string $key      Setting key.
 * @param mixed  $default  Value when neither override nor setting exists.
 * @param array  $overrides Values that win over the stored settings.
 * @return mixed
 */
function mailer_setting(string $key, $default, array $overrides = [])
{
    if (array_key_exists($key, $overrides)) {
        return $overrides[$key];
    }

    return settings_get($key, $default);
}

/**
 * Send one email.
 *
 * @param string      $to            Recipient email address.
 * @param string      $subject       Email subject.
 * @param string      $textBody      Plain text body.
 * @param string|null $htmlBody      HTML body (plain text is used when null).
 * @param array       $smtpOverrides SMTP setting values that win over the
 *                                   stored settings (test email only).
 * @return array{ok: bool, error: string, transport: string}
 */
function send_email(string $to, string $subject, string $textBody, ?string $htmlBody = null, array $smtpOverrides = []): array
{
    $to = trim($to);

    if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        return ['ok' => false, 'error' => 'The recipient email address is not valid.', 'transport' => 'none'];
    }

    $fromEmail = trim((string) mailer_setting('smtp_from_email', '', $smtpOverrides));
    if ($fromEmail === '') {
        $fromEmail = trim((string) settings_get('club_email', ''));
    }
    $fromName = trim((string) mailer_setting('smtp_from_name', '', $smtpOverrides));
    if ($fromName === '') {
        $fromName = (string) settings_get('club_name', 'Jhang Elite Club');
    }

    $smtpHost = trim((string) mailer_setting('smtp_host', '', $smtpOverrides));

    // --- PHPMailer is available: SMTP when configured, mail transport otherwise. ---
    if (mailer_load_phpmailer()) {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->CharSet = 'UTF-8';

            if ($smtpHost !== '') {
                $port = (int) mailer_setting('smtp_port', 587, $smtpOverrides);
                $mail->isSMTP();
                $mail->Host = $smtpHost;
                $mail->Port = $port > 0 ? $port : 587;

                $encryption = strtolower(trim((string) mailer_setting('smtp_encryption', 'tls', $smtpOverrides)));
                if ($encryption === 'ssl') {
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($encryption === 'none') {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                } else {
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                }

                $smtpUser = trim((string) mailer_setting('smtp_user', '', $smtpOverrides));
                if ($smtpUser !== '') {
                    $mail->SMTPAuth = true;
                    $mail->Username = $smtpUser;
                    $mail->Password = (string) mailer_setting('smtp_pass', '', $smtpOverrides);
                } else {
                    $mail->SMTPAuth = false;
                }

                $transport = 'SMTP (' . $smtpHost . ':' . $mail->Port . ')';
            } else {
                $mail->isMail();
                $transport = 'server mail transport';
            }

            if ($fromEmail !== '') {
                $mail->setFrom($fromEmail, $fromName);
            }
            $mail->addAddress($to);
            $mail->Subject = $subject;

            if ($htmlBody !== null) {
                $mail->isHTML(true);
                $mail->Body = $htmlBody;
                $mail->AltBody = $textBody;
            } else {
                $mail->isHTML(false);
                $mail->Body = $textBody;
            }

            $mail->send();

            return ['ok' => true, 'error' => '', 'transport' => $transport];
        } catch (Throwable $e) {
            $detail = $e->getMessage();
            if (isset($mail) && $mail instanceof PHPMailer\PHPMailer\PHPMailer && $mail->ErrorInfo !== '') {
                $detail = $mail->ErrorInfo;
            }

            return ['ok' => false, 'error' => $detail, 'transport' => $smtpHost !== '' ? 'SMTP' : 'server mail transport'];
        }
    }

    // --- No PHPMailer: plain PHP mail(). ---
    $headers = [];
    if ($fromEmail !== '') {
        $headers[] = 'From: ' . $fromName . ' <' . $fromEmail . '>';
        $headers[] = 'Reply-To: ' . $fromEmail;
    }
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';

    $sent = mail($to, $subject, $textBody, implode("\r\n", $headers));

    if ($sent) {
        return ['ok' => true, 'error' => '', 'transport' => 'PHP mail()'];
    }

    return ['ok' => false, 'error' => 'PHP mail() could not send the email. Check that the server can send mail, or set up SMTP in Admin Settings.', 'transport' => 'PHP mail()'];
}

/**
 * Send the welcome email to a member whose application was approved.
 *
 * Sent from the club business email (SMTP from address, or the club
 * email when no from address is set). Members without an email
 * address never reach this function; the caller checks first.
 *
 * @param string      $email        Member email address.
 * @param string      $name         Member full name.
 * @param string      $membershipId Issued membership ID, e.g. JEC-0004.
 * @param string      $plan         Plan key: three, six or yearly.
 * @param string|null $paidUntil    Paid until date (Y-m-d) or null when empty.
 * @return array{ok: bool, error: string, transport: string}
 */
function send_greeting_email(string $email, string $name, string $membershipId, string $plan, ?string $paidUntil): array
{
    $subject = 'Welcome to Jhang Elite Club';

    $validity = ($paidUntil !== null && $paidUntil !== '')
        ? 'Your membership is valid until ' . fmt_date($paidUntil) . '.'
        : 'Your membership is now active.';

    $textBody = 'Dear ' . $name . ",\n\n"
        . "Welcome to Jhang Elite Club. Your membership has been approved and your membership card is ready.\n\n"
        . 'Your membership ID is ' . $membershipId . ".\n"
        . 'Your plan is ' . plan_label($plan) . ".\n"
        . $validity . "\n\n"
        . "Please show your card at our alliance vendors to enjoy your member discounts.\n\n"
        . "Thank you for joining us.\n\n"
        . "Jhang Elite Club\n"
        . "https://jhangeliteclub.com\n"
        . 'Contact: ' . (string) settings_get('club_email', 'admin@jhangeliteclub.com');

    $htmlBody = '<p>Dear ' . e($name) . ',</p>'
        . '<p>Welcome to Jhang Elite Club. Your membership has been approved and your membership card is ready.</p>'
        . '<p>Your membership ID is <strong>' . e($membershipId) . '</strong>.<br>'
        . 'Your plan is <strong>' . e(plan_label($plan)) . '</strong>.<br>'
        . e($validity) . '</p>'
        . '<p>Please show your card at our alliance vendors to enjoy your member discounts.</p>'
        . '<p>Thank you for joining us.</p>'
        . '<p>Jhang Elite Club<br>https://jhangeliteclub.com<br>Contact: ' . e((string) settings_get('club_email', 'admin@jhangeliteclub.com')) . '</p>';

    return send_email($email, $subject, $textBody, $htmlBody);
}

/**
 * Send the welcome email to a vendor whose account was activated.
 *
 * Sent from the club business email. Vendors without an email
 * address never reach this function; the caller checks first.
 *
 * @param string $email       Vendor email address.
 * @param string $vendorName  Vendor business name.
 * @param string $discountText Discount shown on the card, e.g. "15% off".
 * @return array{ok: bool, error: string, transport: string}
 */
function send_vendor_greeting_email(string $email, string $vendorName, string $discountText): array
{
    $subject = 'Welcome to Jhang Elite Club — Alliance Vendor';

    $textBody = 'Dear ' . $vendorName . ",\n\n"
        . "Welcome to Jhang Elite Club. Your business is now an active alliance vendor, and our members can enjoy your discount.\n\n"
        . 'Your discount: ' . $discountText . ".\n\n"
        . "Members will show their membership card at your business, and your discount will be applied.\n\n"
        . "Thank you for joining us.\n\n"
        . "Jhang Elite Club\n"
        . "https://jhangeliteclub.com\n"
        . 'Contact: ' . (string) settings_get('club_email', 'admin@jhangeliteclub.com');

    $htmlBody = '<p>Dear ' . e($vendorName) . ',</p>'
        . '<p>Welcome to Jhang Elite Club. Your business is now an active alliance vendor, and our members can enjoy your discount.</p>'
        . '<p>Your discount: <strong>' . e($discountText) . '</strong>.</p>'
        . '<p>Members will show their membership card at your business, and your discount will be applied.</p>'
        . '<p>Thank you for joining us.</p>'
        . '<p>Jhang Elite Club<br>https://jhangeliteclub.com<br>Contact: ' . e((string) settings_get('club_email', 'admin@jhangeliteclub.com')) . '</p>';

    return send_email($email, $subject, $textBody, $htmlBody);
}
