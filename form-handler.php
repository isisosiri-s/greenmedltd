<?php
/**
 * Website form endpoint: contact, proposal, product quote and homepage enquiry.
 *
 * Request : POST, JSON body, e.g. {"_form":"contact","name":"…","email":"…",…}
 * Response: {"status":"success"} or {"status":"error","message":"…"}
 *
 * Flow: method/CORS → rate limit (5 per 10 min per REMOTE_ADDR) → parse →
 * honeypot → validate (incl. link check on values echoed to the sender) →
 * team email (Reply-To = sender) → confirmation email to sender.
 * Only a failed team email is an error; a failed confirmation is just logged.
 */

declare(strict_types=1);
date_default_timezone_set('Europe/London');

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/* ── Language of the messages returned to the page ─────────────────
 * The Russian pages call /form-handler.php?lang=ru. Read before anything
 * else so even early errors (rate limit, config) come back translated. */
$LANG = (($_GET['lang'] ?? '') === 'ru') ? 'ru' : 'en';

const MESSAGES = [
    'en' => [
        'unavailable'  => 'The form is temporarily unavailable. Please email us at support@greenmedltduk.com.',
        'origin'       => 'Requests from this origin are not allowed.',
        'method'       => 'Method not allowed.',
        'rate'         => 'Too many requests. Please wait a few minutes and try again.',
        'invalid'      => 'Invalid request.',
        'unknown_form' => 'Unknown form.',
        'required'     => 'This field is required.',
        'email_req'    => 'Please enter your email address.',
        'select'       => 'Please select an option.',
        'max_len'      => 'Please use at most {max} characters.',
        'email'        => 'Please enter a valid email address.',
        'phone'        => 'Please enter a valid phone number (10–15 digits).',
        'link'         => 'Links or web addresses are not allowed here.',
        'product'      => 'Invalid product reference.',
        'topic'        => 'Please select a valid topic.',
        'consent'      => 'Please accept the Privacy Policy to continue.',
        'check_fields' => 'Please check the highlighted fields.',
        'send_failed'  => 'Sorry — your message could not be sent right now. Please try again, or email us directly at support@greenmedltduk.com.',
        'verify'       => 'The security check failed. Please reload the page and try again.',
        'file_count'   => 'You can attach up to {max} files.',
        'file_size'    => 'Files must be {max} MB in total or less.',
        'file_type'    => '“{name}” is not an allowed file type. Please use PDF, DOCX, XLSX, JPG or PNG.',
        'file_unsafe'  => '“{name}” was rejected for security reasons (macros, scripts or embedded objects are not allowed).',
        'file_encrypted' => '“{name}” is password-protected and cannot be accepted. Please send an unprotected copy.',
        'file_upload'  => '“{name}” could not be uploaded. Please try again.',
    ],
    'ru' => [
        'unavailable'  => 'Форма временно недоступна. Пожалуйста, напишите нам на support@greenmedltduk.com.',
        'origin'       => 'Запросы с этого источника не разрешены.',
        'method'       => 'Метод не разрешён.',
        'rate'         => 'Слишком много запросов. Пожалуйста, подождите несколько минут и попробуйте снова.',
        'invalid'      => 'Некорректный запрос.',
        'unknown_form' => 'Неизвестная форма.',
        'required'     => 'Это поле обязательно для заполнения.',
        'email_req'    => 'Пожалуйста, введите адрес электронной почты.',
        'select'       => 'Пожалуйста, выберите вариант.',
        'max_len'      => 'Пожалуйста, используйте не более {max} символов.',
        'email'        => 'Пожалуйста, введите корректный адрес электронной почты.',
        'phone'        => 'Пожалуйста, введите корректный номер телефона (10–15 цифр).',
        'link'         => 'Ссылки и веб-адреса здесь не допускаются.',
        'product'      => 'Некорректная ссылка на продукт.',
        'topic'        => 'Пожалуйста, выберите корректную тему.',
        'consent'      => 'Пожалуйста, примите Политику конфиденциальности, чтобы продолжить.',
        'check_fields' => 'Пожалуйста, проверьте отмеченные поля.',
        'send_failed'  => 'Извините — сейчас не удалось отправить сообщение. Попробуйте ещё раз или напишите нам напрямую на support@greenmedltduk.com.',
        'verify'       => 'Проверка безопасности не пройдена. Пожалуйста, обновите страницу и попробуйте снова.',
        'file_count'   => 'Можно прикрепить не более {max} файлов.',
        'file_size'    => 'Общий размер файлов не должен превышать {max} МБ.',
        'file_type'    => 'Файл «{name}» имеет недопустимый формат. Используйте PDF, DOCX, XLSX, JPG или PNG.',
        'file_unsafe'  => 'Файл «{name}» отклонён по соображениям безопасности (макросы, скрипты и встроенные объекты не допускаются).',
        'file_encrypted' => 'Файл «{name}» защищён паролем и не может быть принят. Пожалуйста, отправьте незащищённую копию.',
        'file_upload'  => 'Не удалось загрузить файл «{name}». Пожалуйста, попробуйте снова.',
    ],
];

function t(string $key, array $vars = []): string {
    global $LANG;
    return strtr(MESSAGES[$LANG][$key] ?? MESSAGES['en'][$key], $vars);
}

function respond(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(int $code, string $message): void {
    respond($code, ['status' => 'error', 'message' => $message]);
}

$configFile = __DIR__ . '/mail-config.php';
if (!is_file($configFile)) {
    fail(500, t('unavailable'));
}
require $configFile;
require __DIR__ . '/mailer.php';
require __DIR__ . '/mail-templates.php';
require __DIR__ . '/upload-guard.php';

/* ── 1. Method + CORS ──────────────────────────────────────────────── */

$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = defined('ALLOWED_ORIGINS') ? ALLOWED_ORIGINS : [SITE_URL];
if ($origin !== '') {
    if (!in_array($origin, $allowed, true)) {
        fail(403, t('origin'));
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST');
    header('Access-Control-Allow-Headers: Content-Type');
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'POST') {
    header('Allow: POST');
    fail(405, t('method'));
}

/* ── 2. Rate limit: 5 requests / 10 minutes / IP ───────────────────── */

/**
 * Only REMOTE_ADDR is trusted (X-Forwarded-For is client-controlled).
 * Counter lives in the private data folder, guarded by flock. If the lock
 * (or the file) cannot be obtained the request is let through.
 */
function rate_limit_allows(string $ip, int $max = 5, int $window = 600): bool {
    $fh = @fopen(gm_private_dir() . '/rate-limit.json', 'c+');
    if (!$fh) return true;
    if (!flock($fh, LOCK_EX)) { fclose($fh); return true; }

    $data = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($data)) $data = [];

    $now = time();
    foreach ($data as $k => $hits) {
        $data[$k] = array_values(array_filter((array) $hits, fn($t) => is_int($t) && $t > $now - $window));
        if (!$data[$k]) unset($data[$k]);
    }

    $key = hash('sha256', $ip);          // don't store raw IPs
    $hits = $data[$key] ?? [];
    $allowed = count($hits) < $max;
    if ($allowed) {
        $hits[] = $now;
        $data[$key] = $hits;
    }

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($data));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $allowed;
}

if (!rate_limit_allows($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')) {
    header('Retry-After: 600');
    fail(429, t('rate'));
}

/* ── 3. Parse body: JSON, or multipart when the form carries files ─── */

$isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') === 0;
if ($isMultipart) {
    // Above post_max_size PHP silently drops the whole body.
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        respond(413, ['status' => 'error', 'message' => t('check_fields'),
                      'fields' => ['attachments' => t('file_size', ['{max}' => '10'])]]);
    }
    $in = $_POST;
} else {
    $raw = (string) file_get_contents('php://input', false, null, 0, 100000);
    $in  = json_decode($raw, true);
}
if (!is_array($in)) {
    fail(400, t('invalid'));
}

// Honeypot: invisible field, only bots fill it. Pretend success, send nothing.
if (!empty($in['website'])) {
    respond(200, ['status' => 'success']);
}

// Time trap: form-submit.js reports how long the page was open before
// sending. Under 3 s is a bot — pretend success, send nothing. (Missing
// value is allowed so a stale cached script never drops a real message.)
$elapsed = $in['_elapsed'] ?? null;
if (is_scalar($elapsed) && is_numeric($elapsed) && (int) $elapsed >= 0 && (int) $elapsed < 3000) {
    respond(200, ['status' => 'success']);
}

/**
 * Cloudflare Turnstile — active only when TURNSTILE_SECRET_KEY is set in
 * mail-config.php. If Cloudflare cannot be reached the request is let
 * through (and logged), so an outage there never blocks real visitors.
 */
function turnstile_passes(string $token, string $ip): bool {
    if (!defined('TURNSTILE_SECRET_KEY') || TURNSTILE_SECRET_KEY === '') return true;
    if ($token === '') return false;

    $url  = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    $body = http_build_query(['secret' => TURNSTILE_SECRET_KEY, 'response' => $token, 'remoteip' => $ip]);
    $res  = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
        $res = curl_exec($ch);
        curl_close($ch);
    } else {
        $res = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'timeout' => 8, 'content' => $body,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        ]]));
    }
    if ($res === false || $res === '') {
        mail_log_error('-', 'turnstile', 'siteverify unreachable — request allowed');
        return true;
    }
    $j = json_decode((string) $res, true);
    return !empty($j['success']);
}

$tsToken = is_string($in['cf-turnstile-response'] ?? null) ? $in['cf-turnstile-response'] : '';
if (!turnstile_passes($tsToken, $_SERVER['REMOTE_ADDR'] ?? '')) {
    fail(400, t('verify'));
}

/* ── 4. Form definitions ───────────────────────────────────────────── */

/*
 * Field spec: [label, type, required, max]
 * types: name (single line, link-checked), text (single line), email, phone,
 *        textarea (multi-line), list (array of short strings), consent,
 *        key (mapped through the form's 'subjects' list), product (link-checked)
 */
$FORMS = [
    'contact' => [
        'label'    => 'Contact Form',
        'message'  => ['message', 'Message'],
        'subjects' => [
            'general'     => 'General Enquiry',
            'product'     => 'Product Information',
            'technical'   => 'Technical Support',
            'partnership' => 'Partnership / Distribution',
            'other'       => 'Other',
        ],
        'fields' => [
            'name'         => ['Full Name',    'name',     true,  100],
            'title'        => ['Job Title',    'text',     false, 150],
            'organisation' => ['Organisation', 'text',     false, 150],
            'email'        => ['Email',        'email',    true,  254],
            'phone'        => ['Phone',        'phone',    false, 30],
            'subject'      => ['Topic',        'key',      true,  40],
            'message'      => ['Message',      'textarea', true,  5000],
            'gdpr_consent' => ['Consent',      'consent',  true,  10],
        ],
    ],
    'proposal' => [
        'label'   => 'Project Proposal',
        'message' => ['brief', 'Project Brief'],
        'fields'  => [
            'services'     => ['Services',          'list',     false, 120],
            'country'      => ['Country',           'text',     false, 100],
            'city'         => ['City / Region',     'text',     false, 100],
            'org_type'     => ['Organisation Type', 'text',     false, 120],
            'timeline'     => ['Timeline',          'text',     false, 100],
            'scale'        => ['Project Scale',     'text',     false, 100],
            'budget'       => ['Budget',            'text',     false, 100],
            'name'         => ['Full Name',         'name',     true,  100],
            'title'        => ['Job Title',         'text',     false, 150],
            'organisation' => ['Organisation',      'text',     true,  150],
            'email'        => ['Email',             'email',    true,  254],
            'phone'        => ['Phone',             'phone',    false, 30],
            'brief'        => ['Project Brief',     'textarea', true,  5000],
            'gdpr_consent' => ['Consent',           'consent',  true,  10],
        ],
    ],
    'quote' => [
        'label'   => 'Product Quote Request',
        'message' => ['message', 'Message'],
        'fields'  => [
            'product'      => ['Product',      'product',  true,  300],
            'name'         => ['Full Name',    'name',     true,  100],
            'email'        => ['Email',        'email',    true,  254],
            'company'      => ['Organisation', 'text',     false, 150],
            'phone'        => ['Phone',        'phone',    false, 30],
            'message'      => ['Message',      'textarea', false, 5000],
            'gdpr_consent' => ['Consent',      'consent',  true,  10],
        ],
    ],
    'enquiry' => [
        'label'   => 'Website Enquiry',
        'message' => ['brief', 'Project Brief'],
        'fields'  => [
            'first_name'   => ['First Name',     'name',     true,  100],
            'last_name'    => ['Last Name',      'name',     false, 100],
            'organisation' => ['Organisation',   'text',     false, 150],
            'email'        => ['Email',          'email',    true,  254],
            'country'      => ['Country/Region', 'text',     false, 100],
            'brief'        => ['Project Brief',  'textarea', true,  5000],
            'gdpr_consent' => ['Consent',        'consent',  true,  10],
        ],
    ],
];

$formKey = is_string($in['_form'] ?? null) ? $in['_form'] : '';
if (!isset($FORMS[$formKey])) {
    fail(400, t('unknown_form'));
}
$form = $FORMS[$formKey];

/* ── 5. Validation ─────────────────────────────────────────────────── */

/**
 * True if the value contains anything a mail client could turn into a link:
 * a scheme, "www.", "//", an @, or a bare domain like "example.com".
 * Values echoed into the confirmation email (which goes to an address typed
 * by the visitor) must pass this, otherwise our mailbox could be used to
 * send phishing links to arbitrary people.
 */
function contains_link(string $v): bool {
    return (bool) preg_match(
        '~(?:\b(?:https?|ftp|mailto|javascript|data|file|tel|sms):|www\.|//|@|\b[a-z0-9\-]+\.[a-z]{2,}\b)~iu',
        $v
    );
}

function clean_line(string $v): string {
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '');
}
function clean_multiline(string $v): string {
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    return trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', '', $v) ?? '');
}
function str_len(string $v): int {
    return mb_strlen($v, 'UTF-8');
}

$values = [];
$errors = [];

foreach ($form['fields'] as $key => [$label, $type, $required, $max]) {
    $rawVal = $in[$key] ?? '';

    if ($type === 'list') {
        $list = [];
        foreach ((array) $rawVal as $item) {
            if (!is_string($item)) continue;
            $item = clean_line($item);
            if ($item !== '' && str_len($item) <= $max) $list[] = $item;
        }
        $values[$key] = array_slice(array_unique($list), 0, 20);
        continue;
    }

    if ($type === 'consent') {
        $ok = $rawVal === true || in_array(strtolower((string) (is_scalar($rawVal) ? $rawVal : '')), ['on', '1', 'true', 'yes'], true);
        if ($required && !$ok) $errors[$key] = t('consent');
        $values[$key] = $ok;
        continue;
    }

    if (!is_string($rawVal)) $rawVal = is_scalar($rawVal) ? (string) $rawVal : '';
    if (!mb_check_encoding($rawVal, 'UTF-8')) $rawVal = '';
    $val = $type === 'textarea' ? clean_multiline($rawVal) : clean_line($rawVal);

    if ($val === '') {
        if ($required) $errors[$key] = t($type === 'email' ? 'email_req' : ($type === 'key' ? 'select' : 'required'));
        $values[$key] = '';
        continue;
    }
    if (str_len($val) > $max) {
        $errors[$key] = t('max_len', ['{max}' => (string) $max]);
        continue;
    }

    switch ($type) {
        case 'email':
            if (!filter_var($val, FILTER_VALIDATE_EMAIL)) $errors[$key] = t('email');
            break;
        case 'phone':
            $digits = preg_replace('/\D/', '', $val);
            if (!preg_match('~^[0-9+\s().\-/]+$~', $val) || strlen($digits) < 10 || strlen($digits) > 15) {
                $errors[$key] = t('phone');
            }
            break;
        case 'name':
            if (contains_link($val)) $errors[$key] = t('link');
            break;
        case 'product':
            if (contains_link($val)) $errors[$key] = t('product');
            break;
        case 'key':
            if (!isset($form['subjects'][$val])) $errors[$key] = t('topic');
            break;
    }
    $values[$key] = $val;
}

$attachments = [];
if ($formKey === 'proposal' && $isMultipart && isset($_FILES['attachments'])) {
    [$attachments, $fileError] = gm_check_uploads($_FILES['attachments']);
    if ($fileError !== '') $errors['attachments'] = $fileError;
}

if ($errors) {
    // Field-keyed so the page can show each message under its own field.
    respond(422, [
        'status'  => 'error',
        'message' => t('check_fields'),
        'fields'  => $errors,
    ]);
}

/* ── 6. Build the emails ───────────────────────────────────────────── */

$name = $formKey === 'enquiry'
    ? trim($values['first_name'] . ' ' . $values['last_name'])
    : $values['name'];
$email = $values['email'];

$subjectLabel = $formKey === 'contact'
    ? $form['subjects'][$values['subject']]
    : $form['label'];

// Team-email field table: everything except the long text and consent.
$fieldRows = [];
foreach ($form['fields'] as $key => [$label, $type]) {
    if ($type === 'consent' || $key === $form['message'][0]) continue;
    $v = $values[$key] ?? '';
    if ($type === 'key') $v = $form['subjects'][$v] ?? '';
    $fieldRows[$label] = $v;
}
$fieldRows['Privacy consent'] = 'Given';
if ($attachments) {
    $fieldRows['Attachments'] = implode(', ', array_map(fn($a) => $a['name'] . ' (' . gm_human_size($a['size']) . ')', $attachments));
}
if ($LANG === 'ru') $fieldRows['Site language'] = 'Russian (/ru)';

$data = [
    'form_label'    => $form['label'],
    'subject_label' => $subjectLabel,
    'name'          => $name,
    'email'         => $email,
    'product'       => $values['product'] ?? '',
    'fields'        => $fieldRows,
    'message_label' => $form['message'][1],
    'message'       => $values[$form['message'][0]] ?? '',
    'submitted_at'  => gm_format_date('en'),        // team email (English)
    'submitted_local' => gm_format_date($LANG),    // confirmation email
    'subject_key'   => $values['subject'] ?? '',
    'lang'          => $LANG,
];

$teamFn    = 'build_' . $formKey . '_team_email';
$confirmFn = 'build_' . $formKey . '_confirmation_email';

/* ── 7. Send ───────────────────────────────────────────────────────── */

$teamSent = smtp_send(
    MAIL_TEAM_TO,
    defined('MAIL_TEAM_TO_NAME') ? MAIL_TEAM_TO_NAME : '',
    $subjectLabel . ' — ' . $name,
    $teamFn($data),
    $email,                                 // Reply-To = the visitor
    $attachments                            // proposal files (checked by upload-guard.php)
);

if (!$teamSent) {
    fail(502, t('send_failed'));
}

// Confirmation to the visitor; failure here must not break the form.
smtp_send(
    $email,
    $name,
    gm_confirmation_subject($formKey, $LANG),
    $confirmFn($data)
);

respond(200, ['status' => 'success']);
