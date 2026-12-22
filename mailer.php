<?php
/**
 * Dependency-free SMTP sender (no Composer on this hosting, PHP mail() disabled).
 *
 *   smtp_send($to, $to_name, $subject, $html, $reply_to = '', $ekler = [])
 *
 * - Port 465 → implicit TLS (ssl://), 587 → STARTTLS. Certificates verified.
 * - AUTH LOGIN. UTF-8 B-encoded subject/names, base64 HTML body with a
 *   plain-text alternative, Message-ID on our own domain.
 * - CR/LF stripped from every header value (header injection guard).
 * - One retry after 1.5 s (hosting SMTP sometimes rejects transiently).
 * - Every failure is appended to mail-errors.log in the private data folder:
 *   date, recipient, stage (connect/auth/rcpt/data/...) and server reply.
 *
 * $ekler (attachments): list of
 *   ['path' => '/abs/file.pdf', 'name' => 'file.pdf', 'type' => 'application/pdf']
 *   or ['content' => $bytes, 'name' => 'file.pdf', 'type' => 'application/pdf']
 *   ('name' and 'type' optional).
 *
 * Requires mail-config.php to be loaded first (SMTP_* / MAIL_* constants).
 */

/**
 * Folder for data that must never be web-reachable (rate-limit counter,
 * error log). Prefers a folder above the web root; if that is not writable,
 * falls back to ./private, which .htaccess denies.
 */
function gm_private_dir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;

    $candidates = [dirname(__DIR__) . '/greenmed-private', __DIR__ . '/private'];
    foreach ($candidates as $c) {
        if (!is_dir($c)) @mkdir($c, 0750, true);
        if (is_dir($c) && is_writable($c)) {
            if ($c === __DIR__ . '/private' && !file_exists($c . '/.htaccess')) {
                @file_put_contents($c . '/.htaccess', "Require all denied\nDeny from all\n");
            }
            return $dir = $c;
        }
    }
    return $dir = sys_get_temp_dir();
}

function mail_log_error(string $to, string $stage, string $reply): void {
    $line = sprintf(
        "[%s] to=%s stage=%s reply=%s\n",
        date('Y-m-d H:i:s'),
        $to,
        $stage,
        trim(preg_replace('/\s+/', ' ', $reply))
    );
    @file_put_contents(gm_private_dir() . '/mail-errors.log', $line, FILE_APPEND | LOCK_EX);
}

/** Remove CR/LF and other control chars from a value that goes into a header. */
function mail_header_clean(string $v): string {
    return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v));
}

function mail_encode_header(string $v): string {
    $v = mail_header_clean($v);
    if ($v === '') return '';
    return preg_match('/[^\x20-\x7E]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
}

function mail_address(string $email, string $name = ''): string {
    $email = mail_header_clean($email);
    $name  = mail_header_clean($name);
    if ($name === '') return '<' . $email . '>';
    $enc = preg_match('/[^\x20-\x7E]/', $name)
        ? '=?UTF-8?B?' . base64_encode($name) . '?='
        : '"' . addcslashes($name, '"\\') . '"';
    return $enc . ' <' . $email . '>';
}

function mail_html_to_text(string $html): string {
    $t = preg_replace('#<(style|head)\b.*?</\1>#is', '', $html);
    $t = preg_replace('#<div[^>]*display:\s*none[^>]*>.*?</div>#is', '', $t);   // preheader
    $t = preg_replace('#</td>\s*<td[^>]*>#i', ': ', $t);                        // label: value
    $t = preg_replace('#<br\s*/?>\r?\n?#i', "\n", $t);
    $t = preg_replace('#<(/p|/tr|/h[1-6]|/div)\b[^>]*>#i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t]+/", ' ', $t);
    $t = preg_replace("/\n\s*\n\s*\n+/", "\n\n", $t);
    return trim(implode("\n", array_map('trim', explode("\n", $t))));
}

function mail_build_message(string $to, string $to_name, string $subject, string $html, string $reply_to, array $ekler): string {
    $domain = substr(strrchr(MAIL_FROM_EMAIL, '@'), 1) ?: 'localhost';
    $b = fn() => '=_gm_' . bin2hex(random_bytes(12));

    $headers = [
        'Date: ' . date('r'),
        'From: ' . mail_address(MAIL_FROM_EMAIL, MAIL_FROM_NAME),
        'To: ' . mail_address($to, $to_name),
        'Subject: ' . mail_encode_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'X-Mailer: GreenMed-Mailer',
    ];
    $reply_to = mail_header_clean($reply_to);
    if ($reply_to !== '' && filter_var($reply_to, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: <' . $reply_to . '>';
    }

    $altB = $b();
    $alt  = "--$altB\r\n"
          . "Content-Type: text/plain; charset=UTF-8\r\n"
          . "Content-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode(mail_html_to_text($html)), 76, "\r\n")
          . "--$altB\r\n"
          . "Content-Type: text/html; charset=UTF-8\r\n"
          . "Content-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($html), 76, "\r\n")
          . "--$altB--\r\n";

    if (!$ekler) {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $altB . '"';
        return implode("\r\n", $headers) . "\r\n\r\n" . $alt;
    }

    $mixB = $b();
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixB . '"';
    $body = "--$mixB\r\nContent-Type: multipart/alternative; boundary=\"$altB\"\r\n\r\n" . $alt;
    foreach ($ekler as $ek) {
        $content = $ek['content'] ?? (isset($ek['path']) && is_readable($ek['path']) ? file_get_contents($ek['path']) : null);
        if ($content === null || $content === false) continue;
        $name = mail_header_clean($ek['name'] ?? (isset($ek['path']) ? basename($ek['path']) : 'attachment'));
        $type = mail_header_clean($ek['type'] ?? 'application/octet-stream');
        $encName = '=?UTF-8?B?' . base64_encode($name) . '?=';
        $body .= "--$mixB\r\n"
               . "Content-Type: $type; name=\"$encName\"\r\n"
               . "Content-Transfer-Encoding: base64\r\n"
               . "Content-Disposition: attachment; filename=\"$encName\"\r\n\r\n"
               . chunk_split(base64_encode($content), 76, "\r\n");
    }
    $body .= "--$mixB--\r\n";
    return implode("\r\n", $headers) . "\r\n\r\n" . $body;
}

/** fwrite() on TLS sockets may write only part of a large buffer (attachments). */
function smtp_write_all($sock, string $data): bool {
    $len = strlen($data);
    for ($done = 0; $done < $len; ) {
        $n = @fwrite($sock, $done === 0 ? $data : substr($data, $done, 1048576));
        if ($n === false || $n === 0) return false;
        $done += $n;
    }
    return true;
}

/**
 * One SMTP session. Returns [true, ''] or [false, stage, reply].
 */
function smtp_attempt(string $to, string $message): array {
    $host = SMTP_HOST;
    $port = (int) SMTP_PORT;
    $implicitTls = ($port === 465);
    $ehloHost = substr(strrchr(MAIL_FROM_EMAIL, '@'), 1) ?: 'localhost';

    $ctx = stream_context_create(['ssl' => [
        'verify_peer'       => true,
        'verify_peer_name'  => true,
        'allow_self_signed' => false,
        'peer_name'         => $host,
        'SNI_enabled'       => true,
    ]]);

    $errno = 0; $errstr = '';
    $sock = @stream_socket_client(
        ($implicitTls ? 'ssl://' : 'tcp://') . $host . ':' . $port,
        $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx
    );
    if (!$sock) return [false, 'connect', "$errstr ($errno)"];
    stream_set_timeout($sock, 20);

    $read = function () use ($sock): string {
        $data = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $data .= $line;
            if (!isset($line[3]) || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (?string $line, string $code) use ($sock, $read): array {
        if ($line !== null && !smtp_write_all($sock, $line . "\r\n")) return [false, 'write failed / connection closed'];
        $resp = $read();
        return [strncmp($resp, $code, 3) === 0, $resp];
    };
    $fail = function (string $stage, string $resp) use ($sock): array {
        @fwrite($sock, "QUIT\r\n");
        fclose($sock);
        return [false, $stage, $resp === '' ? 'no response / timeout' : $resp];
    };

    [$ok, $r] = $cmd(null, '220');                       if (!$ok) return $fail('connect', $r);
    [$ok, $r] = $cmd('EHLO ' . $ehloHost, '250');        if (!$ok) return $fail('ehlo', $r);

    if (!$implicitTls) {
        [$ok, $r] = $cmd('STARTTLS', '220');             if (!$ok) return $fail('starttls', $r);
        if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail('starttls', 'TLS negotiation / certificate verification failed');
        }
        [$ok, $r] = $cmd('EHLO ' . $ehloHost, '250');    if (!$ok) return $fail('ehlo', $r);
    }

    [$ok, $r] = $cmd('AUTH LOGIN', '334');               if (!$ok) return $fail('auth', $r);
    [$ok, $r] = $cmd(base64_encode(SMTP_USER), '334');   if (!$ok) return $fail('auth', $r);
    [$ok, $r] = $cmd(base64_encode(SMTP_PASS), '235');   if (!$ok) return $fail('auth', $r);

    [$ok, $r] = $cmd('MAIL FROM:<' . mail_header_clean(MAIL_FROM_EMAIL) . '>', '250'); if (!$ok) return $fail('mail', $r);
    [$ok, $r] = $cmd('RCPT TO:<' . mail_header_clean($to) . '>', '250');               if (!$ok) return $fail('rcpt', $r);
    [$ok, $r] = $cmd('DATA', '354');                     if (!$ok) return $fail('data', $r);

    // Normalise line endings, dot-stuff, terminate.
    $data = preg_replace("/\r\n|\r|\n/", "\r\n", $message);
    $data = preg_replace('/^\./m', '..', $data);
    [$ok, $r] = $cmd(rtrim($data, "\r\n") . "\r\n.", '250'); if (!$ok) return $fail('data', $r);

    @fwrite($sock, "QUIT\r\n");
    fclose($sock);
    return [true, ''];
}

function smtp_send(string $to, string $to_name, string $subject, string $html, string $reply_to = '', array $ekler = []): bool {
    $to = mail_header_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        mail_log_error($to, 'rcpt', 'invalid recipient address');
        return false;
    }
    if (!defined('SMTP_HOST') || !defined('SMTP_PASS') || SMTP_PASS === '') {
        mail_log_error($to, 'config', 'mail-config.php missing or SMTP_PASS empty');
        return false;
    }

    $message = mail_build_message($to, $to_name, $subject, $html, $reply_to, $ekler);

    for ($try = 1; $try <= 2; $try++) {
        $res = smtp_attempt($to, $message);
        if ($res[0]) return true;
        mail_log_error($to, $res[1] . ($try === 1 ? '' : ' (retry)'), $res[2]);
        if ($try === 1) usleep(1500000);
    }
    return false;
}
