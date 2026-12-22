<?php
/**
 * Mail settings for form-handler.php / mailer.php.
 *
 * 1. Copy this file to mail-config.php (same folder).
 * 2. Fill in SMTP_PASS (and change anything else that differs).
 * 3. Upload mail-config.php to the server manually via FTP.
 *
 * mail-config.php holds a real mailbox password: it is gitignored and
 * blocked from web access by .htaccess. Never commit it.
 */

// ── SMTP account that sends the mail ─────────────────────────────────
define('SMTP_HOST', 'mail.greenmedltduk.com');
define('SMTP_PORT', 465);                         // 465 = SSL (ssl://), 587 = STARTTLS
define('SMTP_USER', 'no-reply@greenmedltduk.com');
define('SMTP_PASS', '');                          // ← fill in on the server only

define('MAIL_FROM_EMAIL', 'no-reply@greenmedltduk.com');
define('MAIL_FROM_NAME',  'Green Med Ltd.');

// ── Where team notifications go ──────────────────────────────────────
define('MAIL_TEAM_TO',      'support@greenmedltduk.com');
define('MAIL_TEAM_TO_NAME', 'Green Med Support');

// ── Site / branding used in the email templates ──────────────────────
define('SITE_URL',       'https://www.greenmedltduk.com');
define('MAIL_LOGO_URL',  'https://www.greenmedltduk.com/logo_email.png');

// ── Cloudflare Turnstile (optional bot check) ───────────────────────
// Leave empty to disable. To enable, create a widget in the Cloudflare
// dashboard, put its SECRET key here and its SITE key in form-submit.js
// (TURNSTILE_SITE_KEY). Both must be set, or neither.
define('TURNSTILE_SECRET_KEY', '');

// Origins allowed to POST to form-handler.php (CORS).
define('ALLOWED_ORIGINS', [
    'https://www.greenmedltduk.com',
    'https://greenmedltduk.com',
]);
