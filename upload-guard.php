<?php
/**
 * Attachment checks for form-handler.php (proposal form).
 *
 *   gm_check_uploads(array $filesEntry): array{0: array, 1: string}
 *     → [attachments for smtp_send(), error message ('' if all fine)]
 *
 * Layers (no ClamAV on this host, see notes in the repo history):
 *  1. Allow-list: PDF, DOCX, XLSX, JPG/JPEG, PNG — decided by the file's real
 *     content (magic bytes / fileinfo), and it must match the extension.
 *  2. Office (DOCX/XLSX): must be a genuine OOXML package; rejected if it
 *     holds macros (vbaProject), ActiveX, OLE objects (*.bin), macro-enabled
 *     embedded documents or external template/OLE links; zip-bomb limits.
 *  3. PDF: rejected if it contains JavaScript, launch actions, embedded
 *     files, RichMedia, XFA, form-submit/import actions — searched in the raw
 *     file and in every decompressed stream; encrypted PDFs are rejected
 *     because their streams cannot be inspected.
 *  4. Images are decoded and re-encoded with GD, which drops anything
 *     hidden inside them (and refuses files that are not real images).
 *  5. Nothing is stored: files are read from PHP's temp upload and only
 *     attached to the team email. 6. Max 3 files, 10 MB in total, safe names.
 */

const GM_UPLOAD_MAX_FILES = 3;
const GM_UPLOAD_MAX_TOTAL = 10 * 1024 * 1024;

/** Normalise $_FILES['x'] (multiple) into a list of single-file arrays. */
function gm_normalise_files(array $entry): array {
    $out = [];
    if (!isset($entry['name'])) return $out;
    if (!is_array($entry['name'])) {
        $entry = array_map(fn($v) => [$v], $entry);
    }
    foreach ($entry['name'] as $i => $name) {
        if (($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name'  => (string) $name,
            'tmp'   => (string) ($entry['tmp_name'][$i] ?? ''),
            'error' => (int) ($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size'  => (int) ($entry['size'][$i] ?? 0),
        ];
    }
    return $out;
}

function gm_safe_filename(string $name, string $ext): string {
    $base = pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME);
    $base = preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', $base) ?? 'file';
    $base = trim(preg_replace('/\s+/', ' ', $base), ' ._');
    if ($base === '') $base = 'attachment';
    if (mb_strlen($base) > 80) $base = mb_substr($base, 0, 80);
    return $base . '.' . $ext;
}

function gm_human_size(int $bytes): string {
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}

/* ── PDF ──────────────────────────────────────────────────────────── */

function gm_pdf_is_safe(string $data, string &$reason): bool {
    if (strncmp(ltrim(substr($data, 0, 1024)), '%PDF-', 5) !== 0) { $reason = 'type'; return false; }

    // Decode #xx escapes in PDF names (/J#61vaScript → /JavaScript) before searching.
    $norm = fn(string $s) => preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn($m) => chr(hexdec($m[1])), $s);
    $bad  = '~/(JavaScript|JS(?![A-Za-z])|Launch|EmbeddedFiles?|RichMedia|XFA|SubmitForm|ImportData|GoToE)~';

    /* Split the file into its object "skeleton" (dictionaries, outside any
       stream) and the stream bodies. Only the skeleton and object streams
       (/Type /ObjStm, which hold compressed dictionaries) can carry the keys
       above; image/font streams are binary and are skipped, which avoids
       false alarms from random bytes. */
    $skeleton = '';
    $pos = 0;
    $inflatedTotal = 0;
    while (true) {
        $s = strpos($data, 'stream', $pos);
        if ($s === false) { $skeleton .= substr($data, $pos); break; }
        if ($s >= 3 && substr($data, $s - 3, 3) === 'end') {            // the "endstream" keyword
            $skeleton .= substr($data, $pos, $s + 6 - $pos); $pos = $s + 6; continue;
        }
        $start = $s + 6;
        if (substr($data, $start, 2) === "\r\n") $start += 2;
        elseif (isset($data[$start]) && ($data[$start] === "\n" || $data[$start] === "\r")) $start += 1;
        else { $skeleton .= substr($data, $pos, $s + 6 - $pos); $pos = $s + 6; continue; }
        $end = strpos($data, 'endstream', $start);
        if ($end === false) { $skeleton .= substr($data, $pos); break; }

        $skeleton .= substr($data, $pos, $s - $pos) . "stream\nendstream";
        $from = max(0, $s - 4096);
        $pre  = substr($data, $from, $s - $from);
        $o    = strrpos($pre, ' obj');
        $dict = $norm($o === false ? $pre : substr($pre, $o));

        if (preg_match('~/Type\s*/ObjStm~', $dict)) {
            $chunk = substr($data, $start, $end - $start);
            $plain = @gzuncompress($chunk, 20 * 1024 * 1024);
            if ($plain === false) $plain = @gzinflate($chunk, 20 * 1024 * 1024);
            if ($plain === false) $plain = $chunk;                        // uncompressed object stream
            $inflatedTotal += strlen($plain);
            if ($inflatedTotal > 80 * 1024 * 1024) { $reason = 'unsafe'; return false; }   // decompression bomb
            if (preg_match('~/Encrypt(?![A-Za-z])~', $norm($plain))) { $reason = 'encrypted'; return false; }
            if (preg_match($bad, $norm($plain))) { $reason = 'unsafe'; return false; }
        }
        $pos = $end + 9;
    }

    $skeleton = $norm($skeleton);
    if (preg_match('~/Encrypt(?![A-Za-z])~', $skeleton)) { $reason = 'encrypted'; return false; }
    if (preg_match($bad, $skeleton)) { $reason = 'unsafe'; return false; }
    return true;
}

/* ── DOCX / XLSX ──────────────────────────────────────────────────── */

function gm_ooxml_is_safe(string $path, string $ext, string &$reason): bool {
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) { $reason = 'type'; return false; }

    $main = $ext === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
    if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName($main) === false) {
        $zip->close(); $reason = 'type'; return false;
    }
    if ($zip->numFiles > 3000) { $zip->close(); $reason = 'unsafe'; return false; }

    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        if (!$st) continue;
        $name = $st['name'];
        $total += (int) $st['size'];
        if ($total > 150 * 1024 * 1024) { $zip->close(); $reason = 'unsafe'; return false; }   // zip bomb

        if (preg_match('~(vbaProject|vbaData|activeX|\.bin$|\.(docm|xlsm|pptm|dotm|xltm|xlam|ppam|exe|dll|scr|com|bat|cmd|js|vbs|ps1|hta|jar|msi|lnk)$)~i', $name)) {
            $zip->close(); $reason = 'unsafe'; return false;
        }
        if (substr($name, -5) === '.rels') {
            $xml = (string) $zip->getFromIndex($i);
            if (preg_match('~Type="[^"]*/(attachedTemplate|oleObject|subDocument|frame)"[^>]*TargetMode="External"~i', $xml)
                || preg_match('~TargetMode="External"[^>]*Type="[^"]*/(attachedTemplate|oleObject|subDocument|frame)"~i', $xml)) {
                $zip->close(); $reason = 'unsafe'; return false;
            }
        }
    }
    $types = (string) $zip->getFromName('[Content_Types].xml');
    $zip->close();
    if (stripos($types, 'macroEnabled') !== false || stripos($types, 'vbaProject') !== false) { $reason = 'unsafe'; return false; }
    return true;
}

/* ── Images ───────────────────────────────────────────────────────── */

function gm_reencode_image(string $data, string $ext, string &$reason): ?string {
    $info = @getimagesizefromstring($data);
    if (!$info || $info[0] < 1 || $info[1] < 1) { $reason = 'type'; return null; }
    if ($info[0] * $info[1] > 40000000) { $reason = 'unsafe'; return null; }          // > 40 MP: memory bomb
    $img = @imagecreatefromstring($data);
    if (!$img) { $reason = 'type'; return null; }

    ob_start();
    if ($ext === 'png') {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagepng($img, null, 6);
    } else {
        imagejpeg($img, null, 88);
    }
    $out = (string) ob_get_clean();
    imagedestroy($img);
    if ($out === '') { $reason = 'type'; return null; }
    return $out;
}

/* ── Main entry ───────────────────────────────────────────────────── */

/**
 * @return array{0: array, 1: string} [attachments, error]
 *   attachments: list of ['name', 'type', 'content', 'size']
 */
function gm_check_uploads(array $filesEntry): array {
    $files = gm_normalise_files($filesEntry);
    if (!$files) return [[], ''];
    if (count($files) > GM_UPLOAD_MAX_FILES) return [[], t('file_count', ['{max}' => (string) GM_UPLOAD_MAX_FILES])];

    $allowed = [
        'pdf'  => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $total = 0;
    $out = [];

    foreach ($files as $f) {
        $display = mb_substr(basename(str_replace('\\', '/', $f['name'])), 0, 80);
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            return [[], t('file_size', ['{max}' => '10'])];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) {
            return [[], t('file_upload', ['{name}' => $display])];
        }
        $total += $f['size'];
        if ($total > GM_UPLOAD_MAX_TOTAL) return [[], t('file_size', ['{max}' => '10'])];

        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $mime = (string) $finfo->file($f['tmp']);
        if (!isset($allowed[$ext]) || !in_array($mime, $allowed[$ext], true)) {
            return [[], t('file_type', ['{name}' => $display])];
        }

        $data = (string) file_get_contents($f['tmp']);
        $reason = '';
        $content = $data;
        $type = $allowed[$ext][0];

        switch ($ext) {
            case 'pdf':
                $ok = gm_pdf_is_safe($data, $reason);
                break;
            case 'docx':
            case 'xlsx':
                $ok = strncmp($data, "PK\x03\x04", 4) === 0 && gm_ooxml_is_safe($f['tmp'], $ext, $reason);
                if (!$ok && $reason === '') $reason = 'type';
                break;
            default: // jpg, jpeg, png
                $ext = $ext === 'jpeg' ? 'jpg' : $ext;
                $content = gm_reencode_image($data, $ext, $reason);
                $ok = $content !== null;
                $type = $ext === 'png' ? 'image/png' : 'image/jpeg';
        }

        if (!$ok) {
            $key = $reason === 'encrypted' ? 'file_encrypted' : ($reason === 'unsafe' ? 'file_unsafe' : 'file_type');
            return [[], t($key, ['{name}' => $display])];
        }

        $out[] = [
            'name'    => gm_safe_filename($f['name'], $ext),
            'type'    => $type,
            'content' => $content,
            'size'    => strlen($content),
        ];
    }
    return [$out, ''];
}
