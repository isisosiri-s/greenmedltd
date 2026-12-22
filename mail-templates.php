<?php
/**
 * HTML email templates (table-based, inline CSS, 600px, mobile-friendly).
 * Every user-supplied value is escaped with e(); free-text bodies use nl2br.
 *
 * One pair per form:
 *   build_<form>_team_email(array $d): string
 *   build_<form>_confirmation_email(array $d): string
 */

const GM_GREEN      = '#619A18';
const GM_GREEN_DARK = '#487A10';
const GM_GREEN_DEEP = '#193C04';
const GM_TINT       = '#F4FBDF';
const GM_BG         = '#F7F8F2';
const GM_INK        = '#1C1C1C';
const GM_TEXT       = '#4A4A4A';
const GM_MUTED      = '#8A8A8A';
const GM_RULE       = '#E8E8E8';
const GM_FOOTER     = '#111111';

const GM_FONT_BODY    = "'IBM Plex Sans', 'Segoe UI', Helvetica, Arial, sans-serif";
const GM_FONT_DISPLAY = "'Barlow Condensed', 'Arial Narrow', Helvetica, Arial, sans-serif";
const GM_FONT_MONO    = "'IBM Plex Mono', Consolas, 'Courier New', monospace";

const GM_COMPANY_NAME    = 'Green Med Ltd.';
const GM_COMPANY_ADDRESS = '39 Charing Cross Road, London WC2H 0AR, United Kingdom';

function e($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Locale-independent uppercase. CSS text-transform follows the mail client's
 * language, so Turkish clients turned "i" into "İ" (WEBSİTE). Uppercasing
 * here always maps i → I.
 */
function up(string $v): string {
    return mb_strtoupper($v, 'UTF-8');
}

function e_multiline(string $v): string {
    return nl2br(e($v), false);
}

/* ── Shared layout ─────────────────────────────────────────────────── */

function gm_email_layout(string $preheader, string $inner, string $lang = 'en'): string {
    $logo = e(MAIL_LOGO_URL);
    $site = e(SITE_URL);
    $siteLabel = e(preg_replace('#^https?://#', '', SITE_URL));
    $year = date('Y');
    $lang = $lang === 'ru' ? 'ru' : 'en';
    $rights = e(GM_CONFIRM_TEXT[$lang]['rights']);
    $fb = GM_FONT_BODY; $fm = GM_FONT_MONO;
    $company = e(GM_COMPANY_NAME); $companyUp = e(up(GM_COMPANY_NAME)); $address = e(GM_COMPANY_ADDRESS);

    return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>Green Med Ltd.</title>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700&family=IBM+Plex+Mono:wght@400&family=IBM+Plex+Sans:wght@400;600&display=swap" rel="stylesheet">
<style>
  body { margin:0; padding:0; width:100% !important; -webkit-text-size-adjust:100%; }
  table { border-collapse:collapse; }
  img { border:0; outline:none; text-decoration:none; display:block; }
  a { color:#619A18; }
  @media only screen and (max-width:620px) {
    .gm-container { width:100% !important; }
    .gm-pad { padding-left:24px !important; padding-right:24px !important; }
    .gm-h1 { font-size:28px !important; line-height:32px !important; }
    .gm-row td { display:block !important; width:100% !important; }
    .gm-row .gm-label { padding-bottom:2px !important; border-bottom:0 !important; }
  }
</style>
</head>
<body lang="{$lang}" dir="ltr" style="margin:0; padding:0; background-color:#F7F8F2;">
<div style="display:none; max-height:0; overflow:hidden; opacity:0; mso-hide:all;">{$preheader}&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;&#8202;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F7F8F2;">
  <tr>
    <td align="center" style="padding:32px 12px;">
      <table role="presentation" lang="{$lang}" dir="ltr" class="gm-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background-color:#FFFFFF; border:1px solid #E8E8E8; border-top:4px solid #619A18;">
        <!-- Header / logo -->
        <tr>
          <td class="gm-pad" style="padding:32px 40px 24px 40px; border-bottom:1px solid #E8E8E8;">
            <a href="{$site}" target="_blank" style="text-decoration:none;">
              <img src="{$logo}" width="180" alt="Green Med Ltd." style="width:180px; max-width:180px; height:auto; font-family:{$fb}; font-size:20px; font-weight:600; color:#619A18;">
            </a>
          </td>
        </tr>
        <!-- Content -->
        <tr>
          <td class="gm-pad" style="padding:36px 40px 40px 40px; font-family:{$fb}; font-size:15px; line-height:25px; color:#4A4A4A;">
{$inner}
          </td>
        </tr>
        <!-- Footer -->
        <tr>
          <td class="gm-pad" style="padding:28px 40px; background-color:#111111; font-family:{$fb}; font-size:12px; line-height:20px; color:#8A8A8A;">
            <p style="margin:0 0 4px 0; font-family:{$fm}; font-size:11px; letter-spacing:1.5px; color:#A5CC48;">{$companyUp}</p>
            <p style="margin:0 0 4px 0; color:#BDBDBD;">{$address}</p>
            <p style="margin:0;"><a href="{$site}" target="_blank" style="color:#FFFFFF; text-decoration:none;">{$siteLabel}</a></p>
            <p style="margin:16px 0 0 0; font-size:11px; color:#6B6B6B;">&copy; {$year} {$company} {$rights}</p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
}

/** Small uppercase kicker + big condensed heading. */
function gm_email_heading(string $kicker, string $title): string {
    $fm = GM_FONT_MONO; $fd = GM_FONT_DISPLAY;
    return '<p style="margin:0 0 10px 0; font-family:' . $fm . '; font-size:11px; letter-spacing:2px; color:' . GM_GREEN_DARK . ';">' . e(up($kicker)) . '</p>'
         . '<h1 class="gm-h1" style="margin:0 0 20px 0; font-family:' . $fd . '; font-size:34px; line-height:38px; font-weight:700; font-style:normal; letter-spacing:-0.5px; color:' . GM_INK . ';">' . e(up($title)) . '</h1>';
}

/** Light status card. $rows = [label => value] (plain text, escaped here). */
function gm_email_status_card(string $status, string $text, array $rows = []): string {
    $fm = GM_FONT_MONO;
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px 0; background-color:' . GM_TINT . '; border-left:4px solid ' . GM_GREEN . '; border-radius:6px;">'
          . '<tr><td style="padding:20px 24px;">'
          . '<p style="margin:0 0 6px 0; font-family:' . $fm . '; font-size:11px; letter-spacing:1.5px; color:' . GM_GREEN_DARK . ';">&#9679;&nbsp; ' . e(up($status)) . '</p>'
          . '<p style="margin:0; font-size:15px; line-height:24px; color:' . GM_GREEN_DEEP . ';">' . e($text) . '</p>';
    foreach ($rows as $label => $value) {
        if ($value === '' || $value === null) continue;
        $html .= '<p style="margin:12px 0 0 0; font-size:13px; line-height:20px; color:' . GM_TEXT . ';"><span style="font-family:' . $fm . '; font-size:11px; letter-spacing:1px; color:' . GM_MUTED . ';">' . e(up($label)) . '</span><br><strong style="color:' . GM_INK . '; font-weight:600;">' . e($value) . '</strong></p>';
    }
    return $html . '</td></tr></table>';
}

/** Two-column field table for team emails. $fields = [label => value]; value may be string or list. */
function gm_email_field_table(array $fields): string {
    $fm = GM_FONT_MONO;
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px 0; border-top:1px solid ' . GM_RULE . ';">';
    foreach ($fields as $label => $value) {
        if (is_array($value)) $value = implode(', ', $value);
        if ($value === '' || $value === null) continue;
        $html .= '<tr class="gm-row">'
               . '<td class="gm-label" width="170" valign="top" style="width:170px; padding:12px 16px 12px 0; border-bottom:1px solid ' . GM_RULE . '; font-family:' . $fm . '; font-size:11px; line-height:20px; letter-spacing:1px; color:' . GM_MUTED . ';">' . e(up($label)) . '</td>'
               . '<td valign="top" style="padding:12px 0; border-bottom:1px solid ' . GM_RULE . '; font-size:15px; line-height:22px; color:' . GM_INK . ';">' . e($value) . '</td>'
               . '</tr>';
    }
    return $html . '</table>';
}

function gm_email_message_block(string $label, string $text): string {
    if ($text === '') return '';
    $fm = GM_FONT_MONO;
    return '<p style="margin:0 0 8px 0; font-family:' . $fm . '; font-size:11px; letter-spacing:1px; color:' . GM_MUTED . ';">' . e(up($label)) . '</p>'
         . '<div style="margin:0 0 28px 0; padding:18px 20px; background-color:' . GM_BG . '; border:1px solid ' . GM_RULE . '; border-radius:6px; font-size:15px; line-height:25px; color:' . GM_INK . ';">' . e_multiline($text) . '</div>';
}

function gm_email_button(string $href, string $label): string {
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px 0;"><tr>'
         . '<td style="background-color:' . GM_GREEN . '; border-radius:4px;">'
         . '<a href="' . e($href) . '" style="display:inline-block; padding:13px 26px; font-family:' . GM_FONT_DISPLAY . '; font-size:15px; font-weight:700; letter-spacing:1.5px; color:#FFFFFF; text-decoration:none;">' . e(up($label)) . '</a>'
         . '</td></tr></table>';
}

function gm_email_small(string $text): string {
    return '<p style="margin:0; font-size:12px; line-height:19px; color:' . GM_MUTED . ';">' . $text . '</p>';
}

/* ── Generic builders shared by all forms ──────────────────────────── */

/**
 * $d keys: form_label, subject_label, name, email, fields (label=>value),
 *          message_label, message, submitted_at
 */
function gm_build_team_email(array $d): string {
    $inner = gm_email_heading('New website submission', $d['subject_label'])
        . '<p style="margin:0 0 24px 0;">A new <strong style="color:' . GM_INK . ';">' . e($d['form_label']) . '</strong> was submitted on '
        . e($d['submitted_at']) . ' by <strong style="color:' . GM_INK . ';">' . e($d['name']) . '</strong>.</p>'
        . gm_email_field_table($d['fields'])
        . gm_email_message_block($d['message_label'] ?? 'Message', $d['message'] ?? '')
        . gm_email_button('mailto:' . $d['email'], 'Reply to ' . $d['name'])
        . gm_email_small('Replying to this email goes straight to ' . e($d['email']) . ' (Reply-To is set to the sender).');

    return gm_email_layout(e($d['form_label'] . ' from ' . $d['name']), $inner);
}

/* ── Confirmation texts (en / ru) ──────────────────────────────────── */

const GM_CONFIRM_TEXT = [
    'en' => [
        'kicker'   => 'Thank you',
        'greeting' => 'Dear {name},',
        'status'   => 'Received',
        'regards'  => 'Kind regards,',
        'team'     => 'The Green Med Team',
        'auto'     => 'This message was generated automatically. Please do not reply to this email &mdash; if you need to add anything, contact us at {email}.',
        'rights'   => 'All rights reserved.',
        'row_topic' => 'Topic', 'row_request' => 'Request', 'row_product' => 'Product', 'row_submitted' => 'Submitted',
        'forms' => [
            'contact' => [
                'subject' => 'We have received your message — Green Med Ltd.',
                'pre'     => 'We have received your message.',
                'title'   => 'We have received your message',
                'intro'   => 'Thank you for contacting Green Med Ltd. This is a quick note to confirm that your message has reached our team.',
                'status'  => 'A member of our team will review your message and get back to you as soon as possible.',
            ],
            'proposal' => [
                'subject' => 'We have received your proposal — Green Med Ltd.',
                'pre'     => 'We have received your project proposal.',
                'title'   => 'Your project proposal is with us',
                'intro'   => 'Thank you for sharing your laboratory project with Green Med Ltd. Your proposal request has reached our team.',
                'status'  => 'Our specialists will review your requirements and get back to you as soon as possible.',
            ],
            'quote' => [
                'subject' => 'We have received your quote request — Green Med Ltd.',
                'pre'     => 'We have received your quote request.',
                'title'   => 'Your quote request is with us',
                'intro'   => 'Thank you for your interest in our products. Your quote request has reached our team.',
                'status'  => 'We will prepare a personalised quote and get back to you as soon as possible.',
            ],
            'enquiry' => [
                'subject' => 'We have received your message — Green Med Ltd.',
                'pre'     => 'We have received your enquiry.',
                'title'   => 'We have received your enquiry',
                'intro'   => 'Thank you for contacting Green Med Ltd. This is a quick note to confirm that your enquiry has reached our team.',
                'status'  => 'A member of our team will review your project brief and get back to you as soon as possible.',
            ],
        ],
    ],
    'ru' => [
        'kicker'   => 'Спасибо',
        'greeting' => 'Здравствуйте, {name}!',
        'status'   => 'Получено',
        'regards'  => 'С уважением,',
        'team'     => 'Команда Green Med',
        'auto'     => 'Это сообщение создано автоматически. Пожалуйста, не отвечайте на него &mdash; если вы хотите что-то добавить, напишите нам на {email}.',
        'rights'   => 'Все права защищены.',
        'row_topic' => 'Тема', 'row_request' => 'Запрос', 'row_product' => 'Продукт', 'row_submitted' => 'Отправлено',
        'forms' => [
            'contact' => [
                'subject' => 'Мы получили ваше сообщение — Green Med Ltd.',
                'pre'     => 'Мы получили ваше сообщение.',
                'title'   => 'Мы получили ваше сообщение',
                'intro'   => 'Благодарим вас за обращение в Green Med Ltd. Подтверждаем, что ваше сообщение получено нашей командой.',
                'status'  => 'Наш специалист рассмотрит ваше сообщение и свяжется с вами в ближайшее время.',
            ],
            'proposal' => [
                'subject' => 'Мы получили вашу заявку — Green Med Ltd.',
                'pre'     => 'Мы получили вашу заявку на проект.',
                'title'   => 'Ваша заявка на проект получена',
                'intro'   => 'Благодарим вас за информацию о вашем лабораторном проекте. Ваша заявка передана нашей команде.',
                'status'  => 'Наши специалисты изучат ваши требования и свяжутся с вами в ближайшее время.',
            ],
            'quote' => [
                'subject' => 'Мы получили ваш запрос — Green Med Ltd.',
                'pre'     => 'Мы получили ваш запрос коммерческого предложения.',
                'title'   => 'Ваш запрос цены получен',
                'intro'   => 'Благодарим за интерес к нашей продукции. Ваш запрос передан нашей команде.',
                'status'  => 'Мы подготовим индивидуальное коммерческое предложение и свяжемся с вами в ближайшее время.',
            ],
            'enquiry' => [
                'subject' => 'Мы получили ваше сообщение — Green Med Ltd.',
                'pre'     => 'Мы получили ваш запрос.',
                'title'   => 'Мы получили ваш запрос',
                'intro'   => 'Благодарим вас за обращение в Green Med Ltd. Подтверждаем, что ваш запрос получен нашей командой.',
                'status'  => 'Наш специалист изучит описание вашего проекта и свяжется с вами в ближайшее время.',
            ],
        ],
    ],
];

/** Contact-form topic and form names shown to the visitor in their language. */
const GM_TOPIC_RU = [
    'general'     => 'Общий запрос',
    'product'     => 'Информация о продукте',
    'technical'   => 'Техническая поддержка',
    'partnership' => 'Партнёрство / Дистрибуция',
    'other'       => 'Другое',
];
const GM_FORM_LABEL_RU = [
    'proposal' => 'Проектное предложение',
    'quote'    => 'Запрос коммерческого предложения',
    'enquiry'  => 'Запрос с сайта',
];

function gm_lang(array $d): string {
    return ($d['lang'] ?? 'en') === 'ru' ? 'ru' : 'en';
}

function gm_confirmation_subject(string $formKey, string $lang): string {
    $L = GM_CONFIRM_TEXT[$lang === 'ru' ? 'ru' : 'en'];
    return $L['forms'][$formKey]['subject'];
}

/** "22 December 2026, 07:52 (UK time)" / "22 декабря 2026, 07:52 (время Великобритании)" */
function gm_format_date(string $lang, ?int $ts = null): string {
    $ts = $ts ?? time();
    if ($lang !== 'ru') return date('j F Y, H:i', $ts) . ' (UK time)';
    $m = ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    return date('j', $ts) . ' ' . $m[(int) date('n', $ts) - 1] . ' ' . date('Y, H:i', $ts) . ' (время Великобритании)';
}

/** Topic (contact) or form name, in the visitor's language. */
function gm_visitor_topic(string $formKey, array $d): string {
    if (gm_lang($d) !== 'ru') return $d['subject_label'];
    if ($formKey === 'contact') return GM_TOPIC_RU[$d['subject_key'] ?? ''] ?? $d['subject_label'];
    return GM_FORM_LABEL_RU[$formKey] ?? $d['subject_label'];
}

/**
 * Never echo the sender's free-text message here: this mail goes to an
 * address typed into the form, so it must not carry attacker-chosen content.
 */
function gm_build_confirmation_email(string $formKey, array $d, array $rows): string {
    $lang = gm_lang($d);
    $L = GM_CONFIRM_TEXT[$lang];
    $F = $L['forms'][$formKey];
    $mail = '<a href="mailto:' . e(MAIL_TEAM_TO) . '" style="color:' . GM_GREEN . ';">' . e(MAIL_TEAM_TO) . '</a>';

    $inner = gm_email_heading($L['kicker'], $F['title'])
        . '<p style="margin:0 0 16px 0;">' . e(strtr($L['greeting'], ['{name}' => $d['name']])) . '</p>'
        . '<p style="margin:0 0 16px 0;">' . e($F['intro']) . '</p>'
        . gm_email_status_card($L['status'], $F['status'], $rows)
        . '<p style="margin:0 0 28px 0;">' . e($L['regards']) . '<br><strong style="color:' . GM_INK . ';">' . e($L['team']) . '</strong></p>'
        . '<div style="border-top:1px solid ' . GM_RULE . '; padding-top:16px;">'
        . gm_email_small(strtr($L['auto'], ['{email}' => $mail]))
        . '</div>';

    return gm_email_layout(e($F['pre']), $inner, $lang);
}

function gm_confirmation_rows(string $formKey, array $d, string $rowKey, string $value): array {
    $L = GM_CONFIRM_TEXT[gm_lang($d)];
    return [$L[$rowKey] => $value, $L['row_submitted'] => $d['submitted_local'] ?? $d['submitted_at']];
}

/* ── Contact form ──────────────────────────────────────────────────── */

function build_contact_team_email(array $d): string {
    return gm_build_team_email($d);
}

function build_contact_confirmation_email(array $d): string {
    return gm_build_confirmation_email('contact', $d,
        gm_confirmation_rows('contact', $d, 'row_topic', gm_visitor_topic('contact', $d)));
}

/* ── Project proposal form ─────────────────────────────────────────── */

function build_proposal_team_email(array $d): string {
    return gm_build_team_email($d);
}

function build_proposal_confirmation_email(array $d): string {
    return gm_build_confirmation_email('proposal', $d,
        gm_confirmation_rows('proposal', $d, 'row_request', gm_visitor_topic('proposal', $d)));
}

/* ── Product quote request ─────────────────────────────────────────── */

function build_quote_team_email(array $d): string {
    return gm_build_team_email($d);
}

function build_quote_confirmation_email(array $d): string {
    return gm_build_confirmation_email('quote', $d,
        gm_confirmation_rows('quote', $d, 'row_product', $d['product'] ?? ''));
}

/* ── Homepage enquiry form ─────────────────────────────────────────── */

function build_enquiry_team_email(array $d): string {
    return gm_build_team_email($d);
}

function build_enquiry_confirmation_email(array $d): string {
    return gm_build_confirmation_email('enquiry', $d,
        gm_confirmation_rows('enquiry', $d, 'row_topic', gm_visitor_topic('enquiry', $d)));
}
