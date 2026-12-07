<?php
/**
 * MM Monting d.o.o. – obrada obrasca za upit s prilozima (cPanel / PHP 7.2+ i 8.x)
 * Prima multipart/form-data i šalje UTF-8 e-mail s prilozima izravno na info@mm-monting.hr.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

define('TO_EMAIL',        'info@mm-monting.hr');
define('FROM_EMAIL',      'info@mm-monting.hr');
define('FROM_NAME',       'MM Monting Web Upit');
define('MAX_FILES',       8);
define('MAX_FILE_BYTES',  20 * 1024 * 1024); // 20 MB po datoteci
define('MAX_TOTAL_BYTES', 24 * 1024 * 1024); // ukupno do 24 MB
define('RATE_LIMIT_MAX',  6);
define('RATE_LIMIT_WIN',  900); // 15 minuta

function respond($status, $payload) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, array('ok' => false, 'error' => 'Metoda nije dopuštena.'));
}

// Honeypot zamka za botove
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(200, array('ok' => true));
}

// Minimalno vrijeme ispunjavanja obrasca (2 s)
$opened = (int)($_POST['t'] ?? 0);
if ($opened > 0 && (round(microtime(true) * 1000) - $opened) < 2000) {
    respond(200, array('ok' => true));
}

// Jednostavno ograničenje učestalosti po IP adresi
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
$rlFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'mm_upit_' . hash('sha256', $ip) . '.json';
$now = time();
$hits = array();
if (is_file($rlFile)) {
    $raw = @file_get_contents($rlFile);
    $decoded = $raw ? json_decode($raw, true) : null;
    if (is_array($decoded)) {
        foreach ($decoded as $ts) {
            if (is_int($ts) && ($now - $ts) < RATE_LIMIT_WIN) {
                $hits[] = $ts;
            }
        }
    }
}
if (count($hits) >= RATE_LIMIT_MAX) {
    respond(429, array('ok' => false, 'error' => 'Previše upita u kratkom vremenu. Pokušajte ponovno za nekoliko minuta ili nas nazovite na 097 656 4980.'));
}

function clean_str($val, $maxLen = 1000) {
    $s = preg_replace('/\s+/u', ' ', (string)$val);
    $s = trim($s === null ? '' : $s);
    return function_exists('mb_substr') ? mb_substr($s, 0, $maxLen, 'UTF-8') : substr($s, 0, $maxLen);
}

function clean_header($val) {
    return trim(str_replace(array("\r", "\n"), '', (string)$val));
}

// Čitanje odabranih radova
$radoviRaw = isset($_POST['radovi_json']) ? $_POST['radovi_json'] : '';
$radovi = array();
if (is_string($radoviRaw) && $radoviRaw !== '') {
    $parsed = json_decode($radoviRaw, true);
    if (is_array($parsed)) {
        foreach ($parsed as $item) {
            if (!is_array($item)) continue;
            $naziv = clean_str(isset($item['t']) ? $item['t'] : '', 160);
            $opis  = clean_str(isset($item['o']) ? $item['o'] : '', 1200);
            if ($naziv !== '') {
                $radovi[] = array('t' => $naziv, 'o' => $opis);
            }
        }
    }
}
if (!$radovi) {
    respond(422, array('ok' => false, 'error' => 'Označite barem jednu vrstu radova.'));
}

$mjesto  = clean_str(isset($_POST['mjesto']) ? $_POST['mjesto'] : '', 200);
$termin  = clean_str(isset($_POST['termin']) ? $_POST['termin'] : '', 200);
$objekt  = clean_str(isset($_POST['objekt']) ? $_POST['objekt'] : '', 200);
$ime     = clean_str(isset($_POST['ime']) ? $_POST['ime'] : '', 200);
$kontakt = clean_str(isset($_POST['kontakt']) ? $_POST['kontakt'] : '', 200);

$isEmail = (bool)filter_var($kontakt, FILTER_VALIDATE_EMAIL);
$digits  = preg_replace('/\D+/', '', $kontakt);
if (!$isEmail && strlen((string)$digits) < 6) {
    respond(422, array('ok' => false, 'error' => 'Upišite ispravan broj telefona ili e-mail adresu.'));
}

// Obrada i validacija priloga
$allowedExt = array('jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'gif', 'avif', 'bmp', 'pdf', 'dwg', 'dxf', 'xls', 'xlsx', 'doc', 'docx');
$attachments = array();
$totalSize = 0;

if (!empty($_FILES['prilozi']) && is_array($_FILES['prilozi']['name'])) {
    $count = count($_FILES['prilozi']['name']);
    if ($count > MAX_FILES) {
        respond(422, array('ok' => false, 'error' => 'Može se priložiti najviše ' . MAX_FILES . ' datoteka.'));
    }
    for ($i = 0; $i < $count; $i++) {
        $errCode = isset($_FILES['prilozi']['error'][$i]) ? (int)$_FILES['prilozi']['error'][$i] : UPLOAD_ERR_NO_FILE;
        if ($errCode === UPLOAD_ERR_NO_FILE) continue;
        if ($errCode !== UPLOAD_ERR_OK) {
            respond(422, array('ok' => false, 'error' => 'Greška pri prijenosu datoteke. Provjerite veličinu priloga i pokušajte ponovno.'));
        }
        $tmpName  = (string)$_FILES['prilozi']['tmp_name'][$i];
        $origName = basename((string)$_FILES['prilozi']['name'][$i]);
        $safeName = preg_replace('/[^a-zA-Z0-9._\-\p{L} ]/u', '_', $origName);
        if (!$safeName) $safeName = 'prilog';
        $safeName = function_exists('mb_substr') ? mb_substr($safeName, 0, 140, 'UTF-8') : substr($safeName, 0, 140);
        $size     = (int)$_FILES['prilozi']['size'][$i];
        $ext      = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExt, true)) {
            respond(422, array('ok' => false, 'error' => "Format datoteke „{$safeName}“ nije podržan."));
        }
        if ($size <= 0 || $size > MAX_FILE_BYTES) {
            respond(422, array('ok' => false, 'error' => "Datoteka „{$safeName}“ prelazi dopuštenu veličinu od 20 MB."));
        }
        $totalSize += $size;
        if ($totalSize > MAX_TOTAL_BYTES) {
            respond(422, array('ok' => false, 'error' => 'Ukupna veličina svih priloga prelazi 24 MB. Smanjite broj ili veličinu datoteka.'));
        }
        if (!is_uploaded_file($tmpName)) {
            respond(400, array('ok' => false, 'error' => 'Neispravan prijenos datoteke.'));
        }
        $data = file_get_contents($tmpName);
        if ($data === false) {
            respond(500, array('ok' => false, 'error' => 'Nije moguće pročitati priloženu datoteku.'));
        }
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $detected = finfo_buffer($fi, $data);
                if (is_string($detected) && $detected !== '') $mime = $detected;
                finfo_close($fi);
            }
        }
        $attachments[] = array(
            'name' => $safeName,
            'mime' => $mime,
            'data' => $data,
        );
    }
}

// Sastavljanje teksta e-mail poruke
$lines = array(
    'Novi upit za ponudu s web stranice mm-monting.hr',
    str_repeat('=', 52),
    '',
    'VRSTA RADOVA:',
);
foreach ($radovi as $r) {
    $lines[] = ' - ' . $r['t'] . ($r['o'] !== '' ? ' (' . $r['o'] . ')' : '');
}
$lines[] = '';
$lines[] = 'PODACI O PROJEKTU I KONTAKTU:';
if ($mjesto !== '')  $lines[] = 'Lokacija radova: ' . $mjesto;
if ($termin !== '')  $lines[] = 'Okvirni termin:  ' . $termin;
if ($objekt !== '')  $lines[] = 'Vrsta objekta:   ' . $objekt;
if ($ime !== '')     $lines[] = 'Ime / tvrtka:    ' . $ime;
$lines[] = 'Kontakt:         ' . $kontakt;
if ($attachments) {
    $attNames = array();
    foreach ($attachments as $a) { $attNames[] = $a['name']; }
    $lines[] = 'Prilozi (' . count($attachments) . '):     ' . implode(', ', $attNames);
}
$lines[] = '';
$lines[] = 'Datum slanja: ' . date('d.m.Y. H:i');

$textBody = implode("\r\n", $lines);
$subjectText = 'Upit za ponudu – ' . ($mjesto !== '' ? $mjesto . ' – ' : '') . ($ime !== '' ? $ime : $kontakt);
$subjectEncoded = '=?UTF-8?B?' . base64_encode(clean_header($subjectText)) . '?=';
$fromEncoded    = '=?UTF-8?B?' . base64_encode(FROM_NAME) . '?= <' . FROM_EMAIL . '>';

$headers = array(
    'MIME-Version: 1.0',
    'From: ' . $fromEncoded,
);
if ($isEmail) {
    $headers[] = 'Reply-To: ' . clean_header($kontakt);
}

if (!$attachments) {
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: base64';
    $body = chunk_split(base64_encode($textBody));
} else {
    $boundary = '==MM_MONTING_' . md5(uniqid((string)mt_rand(), true));
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $parts = array();
    $parts[] = "--{$boundary}\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n"
             . "Content-Transfer-Encoding: base64\r\n\r\n"
             . chunk_split(base64_encode($textBody));

    foreach ($attachments as $att) {
        $fnameEncoded = '=?UTF-8?B?' . base64_encode($att['name']) . '?=';
        $parts[] = "--{$boundary}\r\n"
                 . "Content-Type: {$att['mime']}; name=\"{$fnameEncoded}\"\r\n"
                 . "Content-Transfer-Encoding: base64\r\n"
                 . "Content-Disposition: attachment; filename=\"{$fnameEncoded}\"\r\n\r\n"
                 . chunk_split(base64_encode($att['data']));
    }
    $body = implode("\r\n", $parts) . "\r\n--{$boundary}--\r\n";
}

$sent = @mail(TO_EMAIL, $subjectEncoded, $body, implode("\r\n", $headers), '-f ' . FROM_EMAIL);
if (!$sent) {
    $sent = @mail(TO_EMAIL, $subjectEncoded, $body, implode("\r\n", $headers));
}

if (!$sent) {
    respond(500, array('ok' => false, 'error' => 'Slanje putem poslužitelja trenutno nije uspjelo. Molimo javite nam se izravno na info@mm-monting.hr ili 097 656 4980.'));
}

$hits[] = $now;
@file_put_contents($rlFile, json_encode($hits));

respond(200, array('ok' => true, 'attachments' => count($attachments)));
