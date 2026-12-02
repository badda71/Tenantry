<?php
// Bank import ("extended import") for the rental manager.
// Reads a CSV from online banking, matches entries to tenants/contracts with regular expressions,
// lets you review everything that is not clear, and books the payments. Included by index.php (functions only).

const BANK_ROLES = [
    'ignore' => 'Not used',
    'date'   => 'Date of the payment',
    'amount' => 'Amount',
    'debit'  => 'Debit amount (only if debit and credit are separate columns)',
    'desc'   => 'Text: for matching and for the description',
    'match'  => 'Text: for matching only',
];

/* ====================================================================== small helpers */

function squash(string $s): string {
    $t = preg_replace('/\s+/u', ' ', $s);
    if ($t === null) $t = preg_replace('/\s+/', ' ', $s);
    return trim((string)$t);
}
function slen(string $s): int { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s); }
function scut(string $s, int $n): string {
    if (slen($s) <= $n) return $s;
    return (function_exists('mb_substr') ? mb_substr($s, 0, $n - 1, 'UTF-8') : substr($s, 0, $n - 1)) . '…';
}
function plural(int $n, string $one, string $many): string { return $n . ' ' . t($n === 1 ? $one : $many); }

/** "03.01.2026", "3.1.26", "2026-01-03", "03/01/2026" (+ optional time) → "2026-01-03", otherwise null. */
function bankDate(string $s): ?string {
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s].*)?$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4}|\d{2})(?:\s.*)?$/', $s, $m)) { $d = (int)$m[1]; $mo = (int)$m[2]; $y = (int)$m[3]; if ($y < 100) $y += 2000; }
    else return null;
    if ($y < 1990 || $y > 2100 || !checkdate($mo, $d, $y)) return null;
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}

/** "1.234,56", "-12,50", "1,234.56", "12,50-", "12,50 S", "EUR 50" → float. $strict demands a decimal part (used to recognise amount columns). */
function bankAmount(string $s, bool $strict = false): ?float {
    $s = trim(str_replace(["\xC2\xA0", ' ', "'"], '', $s));
    if ($s === '' || bankDate($s) !== null) return null;
    $s = (string)preg_replace('/EUR|€|USD|CHF/i', '', $s);
    $neg = false;
    if (preg_match('/^(.+?)([SH])$/', $s, $m)) { $neg = $m[2] === 'S'; $s = $m[1]; }   // Soll / Haben
    if (preg_match('/^(.+)-$/', $s, $m)) { $neg = true; $s = $m[1]; }
    if ($s !== '' && $s[0] === '-') { $neg = true; $s = substr($s, 1); }
    $s = ltrim($s, '+');
    if (!preg_match('/^\d[\d.,]*$/', $s)) return null;
    $c = strrpos($s, ','); $d = strrpos($s, '.');
    $dec = null;
    if ($c !== false && $d !== false) $dec = $c > $d ? ',' : '.';
    elseif ($c !== false) $dec = substr_count($s, ',') === 1 ? ',' : null;
    elseif ($d !== false) $dec = (substr_count($s, '.') === 1 && !preg_match('/^\d{1,3}\.\d{3}$/', $s)) ? '.' : null;
    if ($dec === null) {
        if ($strict) return null;
        $num = str_replace(['.', ','], '', $s);
    } else {
        $pos = strrpos($s, $dec);
        $int = str_replace(['.', ','], '', substr($s, 0, $pos)); $frac = substr($s, $pos + 1);
        if ($int === '' || !preg_match($strict ? '/^\d{1,2}$/' : '/^\d+$/', $frac)) return null;
        $num = $int . '.' . $frac;
    }
    return round(($neg ? -1 : 1) * (float)$num, 2);
}

function bankRowAmount(array $cells, int $amtCol, ?int $debCol): ?float {
    $a = bankAmount($cells[$amtCol] ?? '');
    if ($debCol === null) return $a;
    $b = bankAmount($cells[$debCol] ?? '');
    if ($a === null && $b === null) return null;
    return round(($a ?? 0.0) - abs($b ?? 0.0), 2);
}

/* ====================================================================== IBANs and regular expressions */

function ibanValid(string $c): bool {
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $c)) return false;
    $r = substr($c, 4) . substr($c, 0, 4); $n = '';
    foreach (str_split($r) as $ch) $n .= ctype_alpha($ch) ? (string)(ord($ch) - 55) : $ch;
    $rem = 0;
    foreach (str_split($n, 7) as $chunk) $rem = (int)($rem . $chunk) % 97;
    return $rem === 1;
}

/** Valid IBANs found in a text (written with or without spaces), as compact strings. */
function ibansIn(string $text): array {
    $out = [];
    if (!preg_match_all('/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,3})?\b/', $text, $m)) return $out;
    foreach ($m[0] as $cand) {
        $c = preg_replace('/\s+/', '', $cand);
        for ($l = min(34, strlen($c)); $l >= 15; $l--) if (ibanValid(substr($c, 0, $l))) { $out[] = substr($c, 0, $l); break; }
    }
    return array_values(array_unique($out));
}

function patternLines(?string $s): array {
    $out = [];
    foreach (preg_split('/\R/', (string)$s) ?: [] as $l) { $l = trim($l); if ($l !== '') $out[] = $l; }
    return $out;
}
function patternRegex(string $p): string { return '~' . preg_replace('/(?<!\\\\)~/', '\\\\~', $p) . '~iu'; }
function patternValid(string $p): bool { return @preg_match(patternRegex($p), '') !== false; }
/**
 * Why a pattern cannot be used, for the user ('' = it can). The reason is PHP's own wording (English); a lookbehind of unlimited length,
 * which JavaScript accepts but PHP does not, gets a hint how to write it instead.
 */
function patternProblem(string $p): string {
    $why = '';
    set_error_handler(function ($no, $str) use (&$why) { $why = $str; return true; });
    try { $r = preg_match(patternRegex($p), ''); } finally { restore_error_handler(); }
    if ($r !== false) return '';
    $why = trim((string)preg_replace('/^preg_match\(\):\s*(Compilation failed:\s*)?/', '', $why));
    $why = trim((string)preg_replace('/\s+at offset \d+$/', '', $why));          // the offset counts bytes, which is confusing for umlauts
    if ($why === '') $why = function_exists('preg_last_error_msg') ? preg_last_error_msg() : 'error ' . preg_last_error();   // the function is PHP 8
    $out = '(' . $why . ')';
    if (stripos($why, 'lookbehind') !== false) {
        $re = '';   // (?<!X.*)Y = Y with no X anywhere before it, (?<=X.*)Y = Y with an X anywhere before it
        if (preg_match('/^\(\?<([!=])([^()|]+)\.\*\)([^|]+)$/u', $p, $m)) $re = $m[1] === '!' ? '^(?:(?!' . $m[2] . ').)*' . $m[3] : $m[2] . '.*' . $m[3];
        $out .= ' ' . ($re !== '' && patternValid($re) ? t('A lookbehind of unlimited length is not allowed. Write %s instead.', $re)
                                                        : t('A lookbehind of unlimited length such as (?<!A.*)B is not allowed. Write ^(?:(?!A).)*B instead (B with no A anywhere before it).'));
    }
    return $out;
}
function bankPatterns(?string $s): array { return array_values(array_filter(patternLines($s), 'patternValid')); }
/** The pattern lines among $patterns that match the text. */
function matchingPatterns(array $patterns, string $text): array {
    return array_values(array_filter($patterns, fn($p) => @preg_match(patternRegex($p), $text) === 1));
}
function anyMatch(array $patterns, string $text): bool {
    foreach ($patterns as $p) if (@preg_match(patternRegex($p), $text) === 1) return true;
    return false;
}

/** Validation of the auto-ignore rule form (see $E['ignore_rules'] in index.php). */
function checkRule(array $v): array {
    $e = []; $op = $v['op'] ?? null;
    if ($op !== null) {
        if ($v['v1'] === null) $e['v1'] = t('Enter the amount.');
        if ($op === 'between' && $v['v2'] === null) $e['v2'] = t('Enter the upper amount.');
    } elseif ($v['v1'] !== null || $v['v2'] !== null) $e['op'] = t('Choose an amount condition (or clear the amounts).');
    if ($op === null && $v['pattern'] === null) $e['pattern'] = t('A rule needs an amount condition or a text pattern.');
    return $e;
}

/* ====================================================================== reading bank files */

function bankTmp(): string { global $cfg; return dirname($cfg['db']); }
function bankCleanup(): void { foreach (glob(bankTmp() . '/upload_*.csv') ?: [] as $f) if (@filemtime($f) < time() - 86400) @unlink($f); }
function bankDropUpload(): void {
    if (!empty($_SESSION['bank_up']['token'])) @unlink(bankTmp() . '/upload_' . preg_replace('/\W/', '', $_SESSION['bank_up']['token']) . '.csv');
    unset($_SESSION['bank_up'], $_SESSION['bank_form']);
}

/** File contents as UTF-8 text with "\n" line endings. Understands UTF-8 (with/without BOM), UTF-16 (Windows "Unicode text") and Windows-1252. */
function bankText(string $path): string {
    $s = (string)file_get_contents($path);
    $enc = null;
    if (strncmp($s, "\xFF\xFE", 2) === 0) { $enc = 'UTF-16LE'; $s = substr($s, 2); }
    elseif (strncmp($s, "\xFE\xFF", 2) === 0) { $enc = 'UTF-16BE'; $s = substr($s, 2); }
    elseif (strlen($s) >= 4 && substr_count(substr($s, 0, 2000), "\0") > 0.2 * min(strlen($s), 2000)) $enc = $s[0] === "\0" ? 'UTF-16BE' : 'UTF-16LE';
    if ($enc !== null) {
        $c = function_exists('iconv') ? @iconv($enc, 'UTF-8//IGNORE', $s) : false;
        if ($c === false && function_exists('mb_convert_encoding')) $c = mb_convert_encoding($s, 'UTF-8', $enc);
        if ($c !== false) $s = $c;
    }
    $s = (string)preg_replace('/^\xEF\xBB\xBF/', '', $s);
    if (!preg_match('//u', $s)) {
        $c = function_exists('iconv') ? @iconv('Windows-1252', 'UTF-8//IGNORE', $s) : false;
        if ($c === false && function_exists('mb_convert_encoding')) $c = mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        if ($c !== false) $s = $c;
    }
    return str_replace(["\r\n", "\r"], "\n", $s);     // PHP's CSV reader does not know CR-only line endings
}

/** Splits CSV text into [recordNumber => [cells]]; blank records are dropped, whitespace inside cells is squashed. */
function bankParse(string $text, string $delim, string $enclosure = '"'): array {
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $text); rewind($fh);
    $rows = []; $n = 0;
    while (($r = fgetcsv($fh, 0, $delim, $enclosure, '\\')) !== false) {
        $n++;
        if ($r === [null]) continue;
        $r = array_map(fn($x) => squash((string)$x), $r);
        if (array_filter($r, fn($x) => $x !== '')) $rows[$n] = $r;
    }
    fclose($fh);
    return $rows;
}

/** The delimiter that splits most lines into the same, larger number of columns. */
function bankDelimiter(string $text): string {
    $best = ';'; $bestScore = -1;
    foreach ([';', ',', "\t", '|'] as $d) {
        if (strpos($text, $d) === false) continue;
        $cnt = [];
        foreach (bankParse($text, $d) as $r) { $c = count($r); if ($c >= 2) $cnt[$c] = ($cnt[$c] ?? 0) + 1; }
        $score = 0;
        foreach ($cnt as $c => $f) $score = max($score, $c * $f);
        if ($score > $bestScore) { $bestScore = $score; $best = $d; }
    }
    return $best;
}

function bankLoad(string $path): array {
    $text = bankText($path);
    if (trim($text) === '') return [[], t('The file is empty.')];
    $d = bankDelimiter($text);
    $table = bankParse($text, $d);
    // An odd number of quote characters means a stray quote that would swallow following lines: read without quote handling instead.
    if (substr_count($text, '"') % 2 === 1 || bankDetect($table) === null) {
        $alt = bankParse($text, $d, "\x01");
        if (bankDetect($alt) !== null) return [$alt, ''];
    }
    return [$table, ''];
}

/** Says what was read from a file in which no transactions were found, so the cause can be seen. */
function bankExplain(array $table): string {
    $dates = $amts = $cols = 0;
    foreach ($table as $cells) {
        $cols = max($cols, count($cells)); $d = $a = false;
        foreach ($cells as $c) { if ($c === '') continue; if (bankDate($c) !== null) $d = true; elseif (bankAmount($c, true) !== null) $a = true; }
        $dates += $d ? 1 : 0; $amts += $a ? 1 : 0;
    }
    $first = $table ? implode(' ; ', array_slice(reset($table), 0, 8)) : '';
    return t('What was read: %1$s with up to %2$s; %3$s with a date and %4$s with an amount. First line: “%5$s”.', plural(count($table), 'line', 'lines'), plural($cols, 'column', 'columns'),
             plural($dates, 'line', 'lines'), plural($amts, 'line', 'lines'), scut($first, 160)) . ' '
        . t('Dates must look like 31.12.2026, 31.12.26, 2026-12-31 or 31/12/2026 and amounts like -1.234,56 or 1234.56.');
}

/**
 * Finds header row and data rows and guesses what each column is.
 * Returns null if no rows with a date and an amount exist.
 */
function bankDetect(array $table): ?array {
    $cand = [];
    foreach ($table as $n => $cells) {
        $hasDate = $hasAmt = false;
        foreach ($cells as $c) {
            if ($c === '') continue;
            if (bankDate($c) !== null) $hasDate = true; elseif (bankAmount($c, true) !== null) $hasAmt = true;
        }
        if ($hasDate && $hasAmt) $cand[$n] = count($cells);
    }
    if (!$cand) return null;
    $cnt = array_count_values($cand); arsort($cnt);
    $ncols = (int)array_key_first($cnt);
    $data = [];
    foreach ($cand as $n => $c) if ($c === $ncols) $data[$n] = $table[$n];
    $first = min(array_keys($data));

    $headerN = null;
    foreach (array_reverse($table, true) as $n => $cells) {
        if ($n >= $first) continue;
        if (count(array_filter($cells, fn($x) => $x !== '')) < 3 || abs(count($cells) - $ncols) > 2) continue;
        $odd = false;
        foreach ($cells as $c) if ($c !== '' && (bankDate($c) !== null || bankAmount($c, true) !== null)) { $odd = true; break; }
        if (!$odd) { $headerN = $n; break; }
    }
    $headers = [];
    for ($j = 0; $j < $ncols; $j++) $headers[$j] = $headerN !== null ? ($table[$headerN][$j] ?? '') : '';
    $sig = $headerN !== null ? sha1(implode('|', array_map('lc', $headers))) : 'noheader|' . $ncols;

    $nd = count($data); $stat = [];
    for ($j = 0; $j < $ncols; $j++) {
        $vals = array_map(fn($r) => $r[$j] ?? '', $data);
        $stat[$j] = [
            'filled' => count(array_filter($vals, fn($v) => $v !== '')),
            'dates'  => count(array_filter($vals, fn($v) => $v !== '' && bankDate($v) !== null)) / $nd,
            'amts'   => count(array_filter($vals, fn($v) => $v !== '' && bankAmount($v, true) !== null)) / $nd,
            'const'  => $nd >= 3 && count(array_unique($vals)) === 1,
        ];
    }

    // date column: prefer the booking date over the value date
    $dc = []; foreach ($stat as $j => $s) if ($s['dates'] >= 0.8) $dc[] = $j;
    $dateCol = null;
    foreach ($dc as $j) if (preg_match('/buchung|booking|transaction|^datum$|^date$/i', $headers[$j])) { $dateCol = $j; break; }
    if ($dateCol === null) foreach ($dc as $j) if (!preg_match('/wert|valuta|value/i', $headers[$j])) { $dateCol = $j; break; }
    if ($dateCol === null && $dc) $dateCol = $dc[0];

    // amount column (or separate debit / credit columns)
    $ac = [];
    foreach ($stat as $j => $s) if ($j !== $dateCol && $s['amts'] >= 0.8 && !preg_match('/saldo|balance|kontostand/i', $headers[$j])) $ac[] = $j;
    $amtCol = $debCol = null;
    foreach ($ac as $j) if (preg_match('/betrag|amount|umsatz|summe/i', $headers[$j])) { $amtCol = $j; break; }
    if ($amtCol === null && $ac) $amtCol = $ac[0];
    if ($amtCol === null) {
        $de = $cr = null;
        foreach ($headers as $j => $hd) {
            if ($de === null && preg_match('/soll|debit|belastung|ausgabe|withdraw|paid out/i', $hd)) $de = $j;
            if ($cr === null && preg_match('/haben|credit|gutschrift|einnahme|deposit|paid in/i', $hd)) $cr = $j;
        }
        if ($de !== null && $cr !== null) { $amtCol = $cr; $debCol = $de; }
    }

    $roles = [];
    for ($j = 0; $j < $ncols; $j++) {
        $hd = $headers[$j];
        if ($j === $dateCol) $roles[$j] = 'date';
        elseif ($j === $amtCol) $roles[$j] = 'amount';
        elseif ($j === $debCol) $roles[$j] = 'debit';
        elseif ($stat[$j]['filled'] === 0 || $stat[$j]['const'] || $stat[$j]['dates'] >= 0.8 || $stat[$j]['amts'] >= 0.5
            || preg_match('/saldo|balance|kontostand|betrag|amount|w[aä]hrung|waehrung|currency|valuta|wertstellung|value date|status|^info$|datum|date|buchungstag/i', $hd)) $roles[$j] = 'ignore';
        elseif ($headerN === null || preg_match('/verwendungszweck|zahlungspflichtige|beg[uü]nstigte|beguenstigte|auftraggeber|empf[aä]nger|^name|name$|reference$|purpose|payee|payer|description|beschreibung|mitteilung|remittance|details|sender/i', $hd)) $roles[$j] = 'desc';
        else $roles[$j] = 'match';
    }
    return ['ncols' => $ncols, 'headers' => $headers, 'headerRow' => $headerN, 'sig' => $sig, 'roles' => $roles, 'sample' => array_slice($data, 0, 4, true), 'nData' => $nd];
}

/** Turns table rows into entries using the column roles. Returns [entries, unreadable lines]. */
function bankRowsFromTable(array $table, array $roles): array {
    $dateCol = array_search('date', $roles, true); $amtCol = array_search('amount', $roles, true);
    $debCol = array_search('debit', $roles, true);
    if ($dateCol === false || $amtCol === false) return [[], []];
    if ($debCol === false) $debCol = null;
    $textCols = []; $descCols = [];
    foreach ($roles as $j => $r) { if ($r === 'desc') { $textCols[] = $j; $descCols[] = $j; } elseif ($r === 'match') $textCols[] = $j; }

    $out = []; $bad = []; $seen = []; $started = false;
    foreach ($table as $n => $cells) {
        $d = bankDate($cells[$dateCol] ?? '');
        $a = bankRowAmount($cells, (int)$amtCol, $debCol === null ? null : (int)$debCol);
        if ($d === null || $a === null) {
            $filled = array_filter($cells, fn($x) => $x !== '');
            if ($started && count($filled) >= 3) $bad[] = t('line %d:', $n) . ' ' . scut(implode(' ; ', $filled), 100);
            continue;
        }
        $started = true;
        $cols = []; foreach ($textCols as $j) $cols[] = $cells[$j] ?? '';
        $dv = []; foreach ($descCols as $j) if (($cells[$j] ?? '') !== '') $dv[] = $cells[$j];
        if (!$dv) foreach ($cols as $v) if ($v !== '') $dv[] = $v;
        $base = $d . '|' . number_format($a, 2, '.', '') . '|' . lc(implode('|', $cols));
        $seen[$base] = ($seen[$base] ?? 0) + 1;      // two identical rows on one day stay two entries
        $out[] = ['date' => $d, 'amount' => $a, 'cols' => $cols, 'descr' => scut(implode(' | ', $dv), 300) ?: 'Bank entry', 'fp' => sha1($base . '#' . $seen[$base])];
    }
    return [$out, $bad];
}

/** Stores the new entries of a file as an open import. Entries seen before (booked, ignored or still pending) are skipped. */
function bankCreateImport(PDO $pdo, array $table, array $profile, string $filename, string $source): array {
    [$entries, $bad] = bankRowsFromTable($table, json_decode($profile['roles'], true) ?: []);
    return bankStage($pdo, $entries, $bad, $filename, $source);
}

/**
 * Stores entries [date, amount, cols, descr, fp, optional note] as an open import, without the ones seen before.
 * Used for CSV files and for bookings fetched from the bank. A note keeps an entry in the review list and is shown as the reason.
 * Returns ['id' => import id or 0, 'read', 'new', 'known', 'bad'].
 */
function bankStage(PDO $pdo, array $entries, array $bad, string $filename, string $source): array {
    $known = array_flip(array_merge($pdo->query("SELECT fp FROM bank_seen")->fetchAll(PDO::FETCH_COLUMN), $pdo->query("SELECT fp FROM bank_rows")->fetchAll(PDO::FETCH_COLUMN)));
    $new = array_values(array_filter($entries, fn($e) => !isset($known[$e['fp']])));
    $res = ['id' => 0, 'read' => count($entries), 'new' => count($new), 'known' => count($entries) - count($new), 'bad' => $bad];
    if (!$new) return $res;
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO bank_imports(created, filename, source) VALUES (?,?,?)")->execute([date('Y-m-d H:i:s'), $filename, $source]);
        $id = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("INSERT INTO bank_rows(import_id, pay_date, amount, cols, descr, fp, note) VALUES (?,?,?,?,?,?,?)");
        foreach ($new as $e) $st->execute([$id, $e['date'], $e['amount'], json_encode($e['cols'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $e['descr'], $e['fp'], ($e['note'] ?? '') !== '' ? $e['note'] : null]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    $res['id'] = $id;
    return $res;
}

function bankFinish(PDO $pdo, array $table, array $prof, string $file, string $source): void {
    $r = bankCreateImport($pdo, $table, $prof, $file, $source !== '' ? $source : $prof['name']);
    if ($r['id'] === 0) {
        if ($r['read'] === 0) go('bank', t('No entries with a valid date and amount could be read with the bank profile “%s”.', $prof['name']) . "\n" . t('If the columns are wrong, delete the profile below and upload the file again.'), '', true);
        go('bank', tn($r['read'], 'The only entry in this file is already known (imported before, or waiting in an unfinished import). Nothing new.', 'All %d entries in this file are already known (imported before, or waiting in an unfinished import). Nothing new.', $r['read']), '', false);
    }
    $msg = t('File read: %1$s, %2$d new', plural($r['read'], 'entry', 'entries'), $r['new']) . ($r['known'] ? ', ' . t('%d already known (skipped)', $r['known']) : '') . '.';
    if ($r['bad']) $msg .= "\n" . t('Lines that could not be read and were skipped (%d):', count($r['bad'])) . ' ' . implode(' / ', array_slice($r['bad'], 0, 5)) . (count($r['bad']) > 5 ? ' …' : '');
    go('bank', $msg, '&a=review&imp=' . $r['id'], (bool)$r['bad']);
}

/* ====================================================================== matching */

function bankRows(PDO $pdo, int $imp): array {
    $st = $pdo->prepare("SELECT * FROM bank_rows WHERE import_id=? ORDER BY pay_date, id"); $st->execute([$imp]);
    return $st->fetchAll();
}
function bankCols(array $r): array { return json_decode((string)$r['cols'], true) ?: []; }
/** Text that the patterns are tested against: all text columns, plus IBANs written without spaces. */
function bankMatchText(array $r): string {
    $t = squash(implode(' ', bankCols($r)));
    $i = ibansIn($t);
    return $i ? $t . ' ' . implode(' ', $i) : $t;
}

function bankContext(PDO $pdo): array {
    $ctx = ['tenants' => [], 'contracts' => [], 'cByTenant' => [], 'rules' => []];
    $key = function_exists('sortKey') ? 'sortKey' : 'lc';   // dropdowns: current tenants by last name first, then former tenants; a tenant's contracts by title
    $status = function_exists('tenantStatus') ? tenantStatus($pdo) : [];
    foreach ($pdo->query("SELECT id, first_name, last_name, patterns FROM tenants") as $t) {
        $former = !empty($status[(int)$t['id']]['former']);
        $ctx['tenants'][(int)$t['id']] = ['name' => $t['last_name'] . ($t['first_name'] ? ', ' . $t['first_name'] : ''), 'pat' => bankPatterns($t['patterns']), 'former' => $former,
                                          'key' => ($former ? '1' : '0') . $key((string)$t['last_name']) . "\x01" . $key((string)$t['first_name'])];
    }
    uasort($ctx['tenants'], fn($a, $c) => strcmp($a['key'], $c['key']));
    foreach ($pdo->query("SELECT c.id, c.tenant_id, COALESCE(NULLIF(o.title,''), c.title, '') AS title, c.fee, c.end_date, c.patterns FROM contracts c LEFT JOIN objects o ON o.id=c.object_id ORDER BY c.id") as $c) {
        $ctx['contracts'][(int)$c['id']] = ['tenant_id' => (int)$c['tenant_id'], 'title' => (string)$c['title'], 'fee' => (float)$c['fee'], 'end' => (string)$c['end_date'], 'pat' => bankPatterns($c['patterns'])];
        $ctx['cByTenant'][(int)$c['tenant_id']][] = (int)$c['id'];
    }
    foreach ($ctx['cByTenant'] as &$ids) usort($ids, fn($a, $c) => strnatcmp($key($ctx['contracts'][$a]['title']), $key($ctx['contracts'][$c]['title'])) ?: $a <=> $c);
    unset($ids);
    try {   // rent changes (table is created by index.php; without it every contract simply keeps its starting rent)
        foreach ($pdo->query("SELECT contract_id, valid_from, fee FROM contract_fees ORDER BY valid_from") as $f)
            if (isset($ctx['contracts'][(int)$f['contract_id']])) $ctx['contracts'][(int)$f['contract_id']]['changes'][] = [$f['valid_from'], (float)$f['fee']];
    } catch (PDOException $e) {}
    foreach ($pdo->query("SELECT * FROM ignore_rules WHERE active=1 ORDER BY id") as $r) $ctx['rules'][] = $r;
    return $ctx;
}

/** Rent of a contract on a given date (starting rent, or the latest rent change valid by then). */
function bankFee(array $ctx, int $cid, string $date): float {
    $fee = $ctx['contracts'][$cid]['fee'];
    foreach ($ctx['contracts'][$cid]['changes'] ?? [] as [$from, $f]) { if ($from <= $date) $fee = $f; else break; }
    return $fee;
}

function ruleMatches(array $rule, float $amount, string $mt): bool {
    $has = false;
    if (!empty($rule['op'])) {
        $has = true; $v1 = (float)$rule['v1']; $v2 = (float)$rule['v2'];
        switch ($rule['op']) {
            case 'eq':      if (abs($amount - $v1) > 0.004) return false; break;
            case 'lt':      if (!($amount < $v1)) return false; break;
            case 'gt':      if (!($amount > $v1)) return false; break;
            case 'between': if ($amount < min($v1, $v2) - 0.004 || $amount > max($v1, $v2) + 0.004) return false; break;
            default:        return false;
        }
    }
    if (patternLines($rule['pattern'] ?? '')) {
        $pats = bankPatterns($rule['pattern']);
        if (!$pats || !anyMatch($pats, $mt)) return false;   // a rule whose patterns are all broken never matches
        $has = true;
    }
    return $has;
}

/**
 * Decides what happens with one entry.
 * kind: matched (tenant/contract known), ignored, or review. Priority: your own decision, auto-ignore rules, patterns.
 */
function bankClassify(array $r, array $ctx): array {
    $mt = bankMatchText($r); $amount = (float)$r['amount'];
    $res = ['kind' => 'review', 'tenant' => null, 'contract' => null, 'cands' => [], 'hits' => [], 'why' => '', 'how' => ''];

    $tHit = []; $cHit = []; $hits = [];     // hits: every pattern line that matched, as [table, id, line], so a wrong one can be fixed in the review
    foreach ($ctx['contracts'] as $cid => $c) if ($c['pat'] && ($m = matchingPatterns($c['pat'], $mt))) { $cHit[] = $cid; $tHit[$c['tenant_id']] = true; foreach ($m as $l) $hits[] = ['contracts', $cid, $l]; }
    foreach ($ctx['tenants'] as $tid => $t) if ($t['pat'] && ($m = matchingPatterns($t['pat'], $mt))) { $tHit[$tid] = true; foreach ($m as $l) $hits[] = ['tenants', $tid, $l]; }
    $res['cands'] = array_keys($tHit); $res['hits'] = $hits;

    $dec = $r['decision'] ?? null;
    if ($dec === 'assign') {
        $tid = (int)$r['d_tenant']; $cid = (int)$r['d_contract'] ?: null;
        if ($cid !== null && isset($ctx['contracts'][$cid])) $tid = $ctx['contracts'][$cid]['tenant_id']; else $cid = null;
        if (isset($ctx['tenants'][$tid])) return ['kind' => 'matched', 'tenant' => $tid, 'contract' => $cid, 'how' => t('assigned by you')] + $res;
        $res['why'] = t('The tenant you assigned no longer exists.'); return $res;
    }
    if ($dec === 'ignore') return ['kind' => 'ignored', 'why' => t('ignored by you')] + $res;
    if ($dec === 'review') { $res['why'] = t('Sent back to review by you.'); return $res; }

    foreach ($ctx['rules'] as $rule) if (ruleMatches($rule, $amount, $mt)) return ['kind' => 'ignored', 'why' => t('rule “%s”', $rule['name'])] + $res;
    if (($r['note'] ?? '') !== '') { $res['why'] = (string)$r['note']; return $res; }   // e.g. looks like a payment that is already booked: needs a decision

    if (count($tHit) === 0) { $res['why'] = t('No tenant or contract pattern matched.'); return $res; }
    if (count($tHit) > 1) {
        $res['why'] = (t('Several tenants match:') . ' ') . implode('; ', array_map(fn($t) => $ctx['tenants'][$t]['name'], array_keys($tHit)));
        return $res;
    }
    $tid = (int)array_key_first($tHit); $cid = null; $how = t('tenant pattern');
    $own = array_values(array_filter($cHit, fn($c) => $ctx['contracts'][$c]['tenant_id'] === $tid));
    if (count($own) === 1) { $cid = $own[0]; $how = t('contract pattern'); }
    else {
        $pool = $own ?: ($ctx['cByTenant'][$tid] ?? []);
        $byFee = array_values(array_filter($pool, fn($c) => abs(bankFee($ctx, $c, (string)($r['pay_date'] ?? date('Y-m-d'))) - $amount) < 0.005));
        if (count($byFee) === 1) { $cid = $byFee[0]; $how .= ' + ' . t('fee'); }
    }
    return ['kind' => 'matched', 'tenant' => $tid, 'contract' => $cid, 'how' => $how] + $res;
}

function bankClassifyAll(array $rows, array $ctx): array {
    $out = [];
    foreach ($rows as $r) $out[(int)$r['id']] = bankClassify($r, $ctx);
    return $out;
}

/** Warns if the amount is not what the tenant's contract(s) ask for. */
function bankFeeFlag(array $c, float $amount, array $ctx, string $date): string {
    if ($c['contract']) {
        $fee = bankFee($ctx, (int)$c['contract'], $date);
        return abs($fee - $amount) < 0.005 ? '' : t('Differs from the fee of %s', money($fee));
    }
    $cs = $ctx['cByTenant'][$c['tenant']] ?? [];
    if (!$cs) return '';
    $sum = 0.0;
    foreach ($cs as $id) { $f = bankFee($ctx, (int)$id, $date); $sum += $f; if (abs($f - $amount) < 0.005) return ''; }
    return abs($sum - $amount) < 0.005 ? '' : t('Differs from the expected fee');
}

function bankLabel(array $c, array $ctx): string {
    $l = $ctx['tenants'][$c['tenant']]['name'] ?? '?';
    if ($c['contract']) $l .= ' → #' . $c['contract'] . ' ' . $ctx['contracts'][$c['contract']]['title'];
    return $l;
}

/** Rows that need a decision, grouped by sender (the IBAN that is not on every row) so one decision can cover several rows. */
function bankGroups(array $items, array $allRows): array {
    $freq = [];
    foreach ($allRows as $r) foreach (ibansIn(squash(implode(' ', bankCols($r)))) as $i) $freq[$i] = ($freq[$i] ?? 0) + 1;
    $groups = [];
    foreach ($items as [$r, $c]) {
        $key = null; $best = PHP_INT_MAX;
        foreach (ibansIn(squash(implode(' ', bankCols($r)))) as $i) if ($freq[$i] <= $best) { $best = $freq[$i]; $key = $i; }
        $gk = $key !== null ? 'iban:' . $key : 'row:' . $r['id'];
        if (!isset($groups[$gk])) $groups[$gk] = ['iban' => $key, 'items' => [], 'cands' => []];
        $groups[$gk]['items'][] = [$r, $c];
        foreach ($c['cands'] as $t) $groups[$gk]['cands'][$t] = true;
    }
    return array_values($groups);
}

/** Pattern suggestions for a group: [label, regex]. IBAN first, then text shared by all rows of the group. */
function bankSuggestions(array $g, array $allRows): array {
    $out = [];
    if ($g['iban']) $out[] = ['IBAN ' . trim(chunk_split($g['iban'], 4, ' ')), $g['iban']];
    $first = bankCols($g['items'][0][0]);
    foreach ($first as $j => $v) {
        $v = squash((string)$v);
        if (slen($v) < 4 || slen($v) > 40 || !preg_match('/\p{L}/u', $v) || ibansIn($v)) continue;
        if (preg_match('/^[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/', $v)) continue;    // a BIC identifies the sender's bank, not the sender
        $shared = true;
        foreach ($g['items'] as [$r]) { $c = bankCols($r); if (squash((string)($c[$j] ?? '')) !== $v) { $shared = false; break; } }
        if (!$shared) continue;
        $elsewhere = 0;                            // rows outside this group with the same text (e.g. "GUTSCHRIFT") cannot tell senders apart
        foreach ($allRows as $r) { $c = bankCols($r); if (squash((string)($c[$j] ?? '')) === $v) $elsewhere++; }
        if ($elsewhere > count($g['items'])) continue;
        $out[] = [$v, preg_quote($v, '~')];
    }
    return array_slice($out, 0, 6);
}

/** The pattern lines that matched the entries of a group, each with how many of the group's entries it matched. */
function bankGroupHits(array $g): array {
    $out = [];
    foreach ($g['items'] as [$r, $c]) foreach ($c['hits'] ?? [] as [$tb, $id, $line]) {
        $k = $tb . ':' . $id . ':' . $line;
        $out[$k] ??= ['t' => $tb, 'id' => (int)$id, 'line' => $line, 'n' => 0];
        $out[$k]['n']++;
    }
    return array_values($out);
}

/** Replaces one pattern line of a tenant or contract by $new, or removes it when $new is empty. Other lines stay as they are.
 *  Returns 'ok', or 'gone' when that line (or the tenant/contract) is not there any more. */
function bankFixPattern(PDO $pdo, string $table, int $id, string $old, string $new): string {
    if (!in_array($table, ['tenants', 'contracts'], true)) return 'gone';
    $st = $pdo->prepare("SELECT patterns FROM $table WHERE id=?"); $st->execute([$id]);
    $raw = $st->fetchColumn();
    if ($raw === false) return 'gone';
    $lines = patternLines((string)$raw);
    $k = array_search($old, $lines, true);
    if ($k === false) return 'gone';
    if ($new === '' || ($new !== $old && in_array($new, $lines, true))) unset($lines[$k]);    // removed, or the edited line already exists
    else $lines[$k] = $new;
    $pdo->prepare("UPDATE $table SET patterns=? WHERE id=?")->execute([implode("\n", $lines), $id]);
    return 'ok';
}

function bankAddPattern(PDO $pdo, string $table, int $id, string $pat): bool {
    $st = $pdo->prepare("SELECT patterns FROM $table WHERE id=?"); $st->execute([$id]);
    $lines = patternLines((string)$st->fetchColumn());
    if (in_array($pat, $lines, true)) return false;
    $lines[] = $pat;
    $pdo->prepare("UPDATE $table SET patterns=? WHERE id=?")->execute([implode("\n", $lines), $id]);
    return true;
}

/* ====================================================================== actions (POST) */

function bankImportRow(PDO $pdo, int $imp): ?array {
    $st = $pdo->prepare("SELECT * FROM bank_imports WHERE id=?"); $st->execute([$imp]);
    return $st->fetch() ?: null;
}

function bankPost(PDO $pdo, string $a): void {
    $imp = (int)($_GET['imp'] ?? 0);
    $back = '&a=review&imp=' . $imp;
    switch ($a) {
    case 'upload':
        $up = $_FILES['file'] ?? null;
        if (!$up || $up['error'] !== UPLOAD_ERR_OK) go('bank', t('Choose a file to upload (server limit: %s).', ini_get('upload_max_filesize')), '', true);
        if (!in_array(strtolower(pathinfo($up['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) go('bank', t('Upload the .csv file from your online banking.'), '', true);
        bankCleanup(); bankDropUpload();
        $token = bin2hex(random_bytes(8)); $dest = bankTmp() . "/upload_$token.csv";
        if (!move_uploaded_file($up['tmp_name'], $dest)) go('bank', t('The file could not be stored on the server.'), '', true);
        $source = trim((string)($_POST['source'] ?? ''));
        [$table, $err] = bankLoad($dest);
        $det = $err === '' ? bankDetect($table) : null;
        if ($det === null) {
            @unlink($dest);
            go('bank', $err ?: t('No rows with a date and an amount were found. Is this the transaction list (CSV) from your online banking?') . "\n" . bankExplain($table), '', true);
        }
        $st = $pdo->prepare("SELECT * FROM bank_profiles WHERE signature=?"); $st->execute([$det['sig']]);
        if ($prof = $st->fetch()) { @unlink($dest); bankFinish($pdo, $table, $prof, $up['name'], $source); }
        $_SESSION['bank_up'] = ['token' => $token, 'name' => $up['name'], 'source' => $source];
        go('bank', '', '&a=profile');

    case 'cancel_upload':
        bankDropUpload(); go('bank');

    case 'profile_save':
        $up = $_SESSION['bank_up'] ?? null;
        $path = $up ? bankTmp() . '/upload_' . preg_replace('/\W/', '', $up['token']) . '.csv' : '';
        if (!$up || !is_file($path)) go('bank', t('The upload has expired. Please upload the file again.'), '', true);
        [$table] = bankLoad($path); $det = bankDetect($table);
        if ($det === null) go('bank', t('The file could not be read again. Please upload it again.'), '', true);
        $roles = [];
        for ($j = 0; $j < $det['ncols']; $j++) { $r = (string)($_POST['role'][$j] ?? 'ignore'); $roles[$j] = isset(BANK_ROLES[$r]) ? $r : 'ignore'; }
        $cnt = array_count_values($roles); $name = trim((string)($_POST['name'] ?? '')); $errs = [];
        if (($cnt['date'] ?? 0) !== 1) $errs[] = t('Choose exactly one column as “Date of the payment”.');
        if (($cnt['amount'] ?? 0) !== 1) $errs[] = t('Choose exactly one column as “Amount”.');
        if (($cnt['debit'] ?? 0) > 1) $errs[] = t('Choose at most one column as “Debit amount”.');
        if (!(($cnt['desc'] ?? 0) + ($cnt['match'] ?? 0))) $errs[] = t('Choose at least one text column, otherwise nothing can be matched.');
        if ($name === '') $errs[] = t('Enter a name for this bank profile.');
        if (!$errs && !bankRowsFromTable($table, $roles)[0]) $errs[] = t('With these columns no entry could be read (date or amount not recognised).');
        if ($errs) { $_SESSION['bank_form'] = ['roles' => $roles, 'name' => $name]; go('bank', implode("\n", $errs), '&a=profile', true); }
        $pdo->prepare("INSERT OR IGNORE INTO bank_profiles(name, signature, headers, roles) VALUES (?,?,?,?)")
            ->execute([$name, $det['sig'], json_encode($det['headers'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), json_encode($roles)]);
        $st = $pdo->prepare("SELECT * FROM bank_profiles WHERE signature=?"); $st->execute([$det['sig']]);
        $prof = $st->fetch();
        $src = (string)$up['source']; $fn = (string)$up['name'];
        bankDropUpload();
        bankFinish($pdo, $table, $prof, $fn, $src);

    case 'profile_rename':
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') go('bank', t('The name cannot be empty.'), '', true);
        $pdo->prepare("UPDATE bank_profiles SET name=? WHERE id=?")->execute([$name, (int)($_POST['id'] ?? 0)]);
        go('bank', t('Profile renamed. It applies to future imports.'));

    case 'profile_delete':
        $pdo->prepare("DELETE FROM bank_profiles WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
        go('bank', t('Profile deleted. The next file with this layout will ask for the columns again.'));

    case 'resolve':   bankResolve($pdo, $imp);
    case 'rowdec':
        $d = (string)($_POST['d'] ?? '');
        if (in_array($d, ['ignore', 'review'], true))
            $pdo->prepare("UPDATE bank_rows SET decision=?, d_tenant=NULL, d_contract=NULL WHERE id=? AND import_id=?")->execute([$d, (int)($_POST['row'] ?? 0), $imp]);
        go('bank', $d === 'ignore' ? t('Entry will be ignored.') : t('Entry moved to the review list below.'), $back . '&open=' . ($_POST['from'] ?? ''));

    case 'book':
        [$nb, $ni, $left] = bankBook($pdo, $imp);
        $msg = t('Booked %s', plural($nb, 'payment', 'payments')) . ($ni ? ' ' . t('and remembered %s', tn($ni, '%d ignored entry', '%d ignored entries', $ni)) : '') . '.';
        if ($left) go('bank', $msg . ' ' . tn($left, '%d entry still needs your decision.', '%d entries still need your decision.', $left), $back);
        go('bank', $msg . ' ' . t('This import is complete.'));

    case 'discard':
        $im = bankImportRow($pdo, $imp);
        if ($im && $im['status'] === 'open') {
            $pdo->prepare("DELETE FROM bank_rows WHERE import_id=?")->execute([$imp]);
            if ((int)$im['n_booked'] + (int)$im['n_ignored'] === 0) $pdo->prepare("DELETE FROM bank_imports WHERE id=?")->execute([$imp]);
            else $pdo->prepare("UPDATE bank_imports SET status='done' WHERE id=?")->execute([$imp]);
        }
        go('bank', t('Import discarded. Entries that were not booked can be imported again by uploading the file again.'));

    case 'undo':
        $im = bankImportRow($pdo, $imp);
        if (!$im || $im['status'] === 'undone') go('bank', t('Nothing to undo.'), '', true);
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("DELETE FROM payments WHERE import_id=?"); $st->execute([$imp]); $n = $st->rowCount();
            $pdo->prepare("DELETE FROM bank_seen WHERE import_id=?")->execute([$imp]);
            $pdo->prepare("DELETE FROM bank_rows WHERE import_id=?")->execute([$imp]);
            $pdo->prepare("UPDATE bank_imports SET status='undone', n_booked=0, n_ignored=0 WHERE id=?")->execute([$imp]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        go('bank', t('Import undone: %s removed. Upload the file again to re-import it.', plural($n, 'payment', 'payments')));
    }
    go('bank');
}

/** Applies the decisions made in the review form. */
function bankResolve(PDO $pdo, int $imp): void {
    $ctx = bankContext($pdo);
    $before = bankClassifyAll(bankRows($pdo, $imp), $ctx);
    $msgs = []; $warn = false; $decided = []; $nPat = 0; $nRule = 0;
    $upd = $pdo->prepare("UPDATE bank_rows SET decision=?, d_tenant=?, d_contract=? WHERE id=? AND import_id=?");

    // First the pattern fixes (edit or remove), so that the decisions below and the new matching see the corrected patterns.
    $fm = []; $nFix = 0; $fixed = [];
    foreach ((array)($_POST['g'] ?? []) as $g) foreach ((array)($g['fix'] ?? []) as $f) {
        $tb = (string)($f['t'] ?? ''); $fid = (int)($f['id'] ?? 0); $old = (string)($f['old'] ?? ''); $new = trim((string)($f['new'] ?? ''));
        if (!in_array($tb, ['tenants', 'contracts'], true) || !$fid || $old === '') continue;
        $del = !empty($f['del']) || $new === '';
        if (!$del && $new === $old) continue;                                                // untouched
        $key = $tb . ':' . $fid . ':' . $old; if (isset($fixed[$key])) continue; $fixed[$key] = true;   // the same pattern can be shown in several groups
        $own = $tb === 'contracts' ? bankLabel(['tenant' => $ctx['contracts'][$fid]['tenant_id'] ?? 0, 'contract' => isset($ctx['contracts'][$fid]) ? $fid : null], $ctx) : ($ctx['tenants'][$fid]['name'] ?? '?');
        if (!$del && !patternValid($new)) { $fm[] = t('“%s” is not a valid regular expression, so that pattern was not changed.', $new) . ' ' . patternProblem($new); $warn = true; continue; }
        if (bankFixPattern($pdo, $tb, $fid, $old, $del ? '' : $new) !== 'ok') { $fm[] = t('The pattern “%1$s” of %2$s was not found any more, so it was left alone.', $old, $own); $warn = true; continue; }
        $nFix++;
        $fm[] = $del ? t('Removed the pattern “%1$s” from %2$s.', $old, $own) : t('Changed the pattern “%1$s” of %2$s to “%3$s”.', $old, $own, $new);
    }
    if ($nFix) $ctx = bankContext($pdo);

    foreach ((array)($_POST['g'] ?? []) as $g) {
        $act = (string)($g['act'] ?? '');
        $ids = array_values(array_filter(array_map('intval', (array)($g['rows'] ?? []))));
        if (($act !== 'ignore' && $act !== 'assign') || !$ids) continue;
        $pat = trim((string)($g['pat'] ?? '')); $remember = !empty($g['remember']);
        if ($remember && $pat !== '' && !patternValid($pat)) { $msgs[] = t('“%s” is not a valid regular expression, so that group was not changed.', $pat) . ' ' . patternProblem($pat); $warn = true; continue; }
        $tid = $cid = null;
        if ($act === 'assign') {
            $t = (string)($g['target'] ?? '');
            if (preg_match('/^t:(\d+)$/', $t, $m) && isset($ctx['tenants'][(int)$m[1]])) $tid = (int)$m[1];
            elseif (preg_match('/^c:(\d+)$/', $t, $m) && isset($ctx['contracts'][(int)$m[1]])) { $cid = (int)$m[1]; $tid = $ctx['contracts'][$cid]['tenant_id']; }
            else { $msgs[] = t('A group was set to “Assign” without choosing a tenant or contract, so it was not changed.'); $warn = true; continue; }
        }
        $own = $pdo->query("SELECT * FROM bank_rows WHERE import_id=$imp AND id IN (" . implode(',', $ids) . ")")->fetchAll();
        foreach ($own as $r) { $upd->execute([$act, $tid, $cid, $r['id'], $imp]); $decided[(int)$r['id']] = true; }

        if ($remember && $pat !== '') {
            $hit = false; foreach ($own as $r) if (anyMatch([$pat], bankMatchText($r))) { $hit = true; break; }
            if (!$hit) { $msgs[] = t('Warning: the pattern “%s” does not match the entries it was created for.', $pat); $warn = true; }
            if ($act === 'assign') { if (bankAddPattern($pdo, $cid ? 'contracts' : 'tenants', $cid ?: $tid, $pat)) $nPat++; }
            else {
                $ex = $pdo->prepare("SELECT 1 FROM ignore_rules WHERE pattern=? AND op IS NULL"); $ex->execute([$pat]);
                if (!$ex->fetchColumn()) { $pdo->prepare("INSERT INTO ignore_rules(name, pattern) VALUES (?,?)")->execute([t('Ignore: %s', scut($pat, 40)), $pat]); $nRule++; }
            }
            $ctx = bankContext($pdo);
        }
    }

    $after = bankClassifyAll(bankRows($pdo, $imp), bankContext($pdo));
    $resolved = $disturbed = 0;
    foreach ($after as $rid => $c) {
        if (isset($decided[$rid]) || !isset($before[$rid])) continue;
        $b = $before[$rid];
        if ($b['kind'] === 'review' && $c['kind'] !== 'review') $resolved++;
        elseif ($b['kind'] === 'matched' && ($c['kind'] !== 'matched' || $c['tenant'] !== $b['tenant'])) $disturbed++;
    }
    $head = ($decided || !$nFix) ? [t('Saved your decisions for %s.', plural(count($decided), 'entry', 'entries'))
        . ($nPat ? ' ' . t('%s added to tenants/contracts.', plural($nPat, 'pattern', 'patterns')) : '')
        . ($nRule ? ' ' . t('%s created (see Settings).', plural($nRule, 'ignore rule', 'ignore rules')) : '')] : [];
    $msgs = array_merge($head, $fm, $msgs);
    if ($resolved) $msgs[] = $nFix ? t('The pattern changes also resolved %s automatically.', plural($resolved, 'other entry', 'other entries')) : t('The new patterns also resolved %s automatically.', plural($resolved, 'other entry', 'other entries'));
    if ($disturbed) { $msgs[] = $nFix ? t('Warning: the pattern changes also affect %s that were matched before. Check the lists below.', plural($disturbed, 'entry', 'entries')) : t('Warning: the new patterns also match %s that were assigned to another tenant. Check the lists below.', plural($disturbed, 'entry', 'entries')); $warn = true; }
    go('bank', implode("\n", $msgs), '&a=review&imp=' . $imp, $warn);
}

/** Books all matched entries as payments and remembers the ignored ones. Entries needing review stay in the import. */
function bankBook(PDO $pdo, int $imp): array {
    $im = bankImportRow($pdo, $imp);
    if (!$im) go('bank', t('Import not found.'), '', true);
    $rows = bankRows($pdo, $imp); $cls = bankClassifyAll($rows, bankContext($pdo));
    $nb = $ni = 0;
    $pdo->beginTransaction();
    try {
        $insP = $pdo->prepare("INSERT INTO payments(tenant_id, contract_id, pay_date, description, amount, source, import_id) VALUES (?,?,?,?,?,?,?)");
        $insS = $pdo->prepare("INSERT OR IGNORE INTO bank_seen(fp, status, import_id) VALUES (?,?,?)");
        $del = $pdo->prepare("DELETE FROM bank_rows WHERE id=?");
        foreach ($rows as $r) {
            $c = $cls[(int)$r['id']];
            if ($c['kind'] === 'matched') {
                $insP->execute([$c['tenant'], $c['contract'], $r['pay_date'], $r['descr'], round((float)$r['amount'], 2), (string)$im['source'], $imp]);
                $insS->execute([$r['fp'], 'booked', $imp]); $nb++;
            } elseif ($c['kind'] === 'ignored') { $insS->execute([$r['fp'], 'ignored', $imp]); $ni++; }
            else continue;
            $del->execute([$r['id']]);
        }
        $left = (int)$pdo->query("SELECT COUNT(*) FROM bank_rows WHERE import_id=$imp")->fetchColumn();
        $pdo->prepare("UPDATE bank_imports SET n_booked=n_booked+?, n_ignored=n_ignored+?, status=? WHERE id=?")->execute([$nb, $ni, $left ? 'open' : 'done', $imp]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return [$nb, $ni, $left];
}

/* ====================================================================== pages (GET) */

function bankPage(PDO $pdo, string $a): void {
    if ($a === 'profile') bankProfileForm();
    elseif ($a === 'review') bankReview($pdo, (int)($_GET['imp'] ?? 0));
    elseif ($a === 'history') bankHistory($pdo);
    else bankList($pdo);
}

function bankProfileSummary(array $p): string {
    $roles = json_decode($p['roles'], true) ?: []; $hd = json_decode($p['headers'], true) ?: []; $g = [];
    foreach ($roles as $j => $r) if ($r !== 'ignore') $g[$r][] = ($hd[$j] ?? '') !== '' ? $hd[$j] : t('column %d', $j + 1);
    $labels = ['date' => t('Date'), 'amount' => t('Amount'), 'debit' => t('Debit'), 'desc' => t('Description'), 'match' => t('Matching only')]; $out = [];
    foreach ($labels as $k => $l) if (!empty($g[$k])) $out[] = $l . ': ' . implode(', ', $g[$k]);
    return implode(' · ', $out);
}

const BANK_PAST = "(status<>'open' OR n_booked+n_ignored>0)";   // imports that belong in the history: finished, undone, or partly decided
const BANK_HIST_SHORT = 5;    // past imports shown on the Bank import page
const BANK_HIST_STEP = 25;    // past imports per step on the history page

/** The table of past imports. */
function bankHistoryTable(array $hist): void {
    echo '<div class="scroll"><table><thead><tr><th>' . t('Uploaded') . '</th><th>' . t('File') . '</th><th>' . t('Source') . '</th><th class="num">' . t('Booked') . '</th><th class="num">' . t('Ignored') . '</th><th>' . t('Status') . '</th><th></th></tr></thead><tbody>';
    foreach ($hist as $i) {
        echo '<tr><td>' . h(dmy($i['created'])) . '</td><td>' . h($i['filename']) . '</td><td>' . h($i['source']) . '</td><td class="num">' . (int)$i['n_booked'] . '</td><td class="num">' . (int)$i['n_ignored'] . '</td>'
           . '<td>' . h(t(['open' => 'unfinished', 'done' => 'complete', 'undone' => 'undone'][$i['status']] ?? $i['status'])) . '</td><td class="act">';
        if ($i['status'] !== 'undone')
            echo '<form method="post" action="?p=bank&a=undo&imp=' . (int)$i['id'] . '" onsubmit="return confirm(' . jsq(t('Delete the %d payments booked by this import? Payments you edited since will be deleted too.', (int)$i['n_booked'])) . ')">'
               . csrf() . '<button class="link danger">' . t('Undo import') . '</button></form>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}

/** All past imports, newest first, with a search, a source and a status filter and "Show more". */
function bankHistory(PDO $pdo): void {
    $q = trim((string)($_GET['q'] ?? '')); $src = (string)($_GET['src'] ?? ''); $st = (string)($_GET['st'] ?? '');
    if (!in_array($st, ['done', 'undone', 'open'], true)) $st = '';
    $n = max(BANK_HIST_STEP, min(5000, (int)($_GET['n'] ?? BANK_HIST_STEP)));
    $where = [BANK_PAST]; $args = [];
    if ($q !== '') foreach (preg_split('/\s+/u', mb_strtolower($q)) as $w) { $where[] = LOWER_FN . "(filename || ' ' || source) LIKE ? ESCAPE '\\'"; $args[] = '%' . addcslashes($w, '\\%_') . '%'; }
    if ($src !== '') { $where[] = 'source = ?'; $args[] = $src; }
    if ($st !== '') { $where[] = 'status = ?'; $args[] = $st; }
    $w = implode(' AND ', $where);
    $c = $pdo->prepare("SELECT COUNT(*) FROM bank_imports WHERE $w"); $c->execute($args); $total = (int)$c->fetchColumn();
    $r = $pdo->prepare("SELECT * FROM bank_imports WHERE $w ORDER BY id DESC LIMIT " . $n); $r->execute($args); $rows = $r->fetchAll();
    $sources = $pdo->query("SELECT DISTINCT source FROM bank_imports WHERE source<>'' AND " . BANK_PAST . " ORDER BY source")->fetchAll(PDO::FETCH_COLUMN);

    echo '<div class="bar"><h1>' . h(t('Past imports')) . '</h1><a class="btn" href="?p=bank">' . h(t('Back to Bank import')) . '</a></div>'
       . '<form class="find" method="get" action="index.php"><input type="hidden" name="p" value="bank"><input type="hidden" name="a" value="history">'
       . '<input type="search" name="q" value="' . h($q) . '" placeholder="' . h(t('Search file or source…')) . '" aria-label="' . h(t('Search')) . '">'
       . '<select name="src" aria-label="' . h(t('Source')) . '" onchange="this.form.submit()"><option value="">' . h(t('All sources')) . '</option>';
    foreach ($sources as $sv) echo '<option value="' . h($sv) . '"' . ($sv === $src ? ' selected' : '') . '>' . h($sv) . '</option>';
    echo '</select><select name="st" aria-label="' . h(t('Status')) . '" onchange="this.form.submit()"><option value="">' . h(t('All statuses')) . '</option>';
    foreach (['done' => 'complete', 'undone' => 'undone', 'open' => 'unfinished'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $st ? ' selected' : '') . '>' . h(t($l)) . '</option>';
    echo '</select><button class="btn">' . h(t('Search')) . '</button>'
       . ($q !== '' || $src !== '' || $st !== '' ? ' <a class="btn" href="?p=bank&amp;a=history">' . h(t('Clear filters')) . '</a>' : '') . '</form>';
    if (!$rows) { echo '<p class="empty">' . h(t('Nothing found.')) . '</p>'; return; }
    echo '<p class="note" style="margin:.25rem 0 .75rem">' . h(count($rows) < $total ? t('Showing %1$d of %2$d past imports.', count($rows), $total) : tn($total, '%d past import', '%d past imports', $total)) . '</p>';
    bankHistoryTable($rows);
    if (count($rows) < $total)
        echo '<p><a class="btn" href="' . h('?p=bank&a=history' . ($q !== '' ? '&q=' . rawurlencode($q) : '') . ($src !== '' ? '&src=' . rawurlencode($src) : '') . ($st !== '' ? '&st=' . $st : '') . '&n=' . ($n + BANK_HIST_STEP)) . '">' . h(t('Show more')) . '</a></p>';
}

function bankList(PDO $pdo): void {
    bankCleanup();
    $sources = $pdo->query("SELECT source FROM bank_imports WHERE source<>'' UNION SELECT name FROM bank_profiles ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    echo '<div class="bar"><h1>' . t('Bank import') . '</h1>' . (function_exists('fintsPage') ? '<a class="btn" href="?p=bank&a=fints">' . t('Bank connection (FinTS)') . '</a>' : '') . '</div>';
    $fetch = function_exists('fintsFetchCard') && fintsFetchCard($pdo);   // the card with the "Fetch" buttons (fints.php); false when there is no bank connection yet
    echo ($fetch ? '<h2>' . t('Or upload a CSV file') . '</h2>' : '')
       . '<form method="post" class="form" enctype="multipart/form-data" action="?p=bank&a=upload">' . csrf()
       . '<label class="wide"><span>' . t('CSV file from your online banking') . '</span><input type="file" name="file" accept=".csv,.txt" required></label>'
       . '<label class="wide"><span>' . t('Account label (optional). It is stored as the “Source” of the payments; default is the name of the bank profile.') . '</span>'
       . '<input name="source" list="srcs" autocomplete="off" placeholder="' . h(t('e.g. Sparkasse Hof')) . '">';
    echo '<datalist id="srcs">'; foreach ($sources as $s) echo '<option value="' . h($s) . '">'; echo '</datalist></label>'
       . '<div class="btns"><button class="primary">' . t('Upload and check') . '</button></div></form>'
       . '<p class="note">' . t('The first time a file with a new layout is uploaded, you confirm which columns hold the date, the amount and the text (this is saved as a bank profile).') . ' '
       . t('After the upload you see what was matched; nothing is booked until you click “Book”. Entries that were imported before are skipped automatically, so overlapping downloads are no problem.') . ' '
       . t('Tenants and contracts are matched with the regular expressions in their “Match patterns” field.') . '</p>';

    $open = $pdo->query("SELECT i.id, i.created, i.filename, i.source, (SELECT COUNT(*) FROM bank_rows r WHERE r.import_id=i.id) AS pending FROM bank_imports i WHERE i.status='open' ORDER BY i.id DESC")->fetchAll();
    if ($open) {
        echo '<h2>' . t('Unfinished imports') . '</h2><div class="scroll"><table><thead><tr><th>' . t('Uploaded') . '</th><th>' . t('File') . '</th><th>' . t('Source') . '</th><th class="num">' . t('Entries left') . '</th><th></th></tr></thead><tbody>';
        foreach ($open as $i)
            echo '<tr><td>' . h(dmy($i['created'])) . '</td><td>' . h($i['filename']) . '</td><td>' . h($i['source']) . '</td><td class="num">' . (int)$i['pending'] . '</td>'
               . '<td class="act"><a href="?p=bank&a=review&imp=' . (int)$i['id'] . '">' . t('Continue') . '</a>'
               . '<form method="post" action="?p=bank&a=discard&imp=' . (int)$i['id'] . '" onsubmit="return confirm(' . jsq(t('Discard the entries of this import that are not booked yet?')) . ')">' . csrf() . '<button class="link danger">' . t('Discard') . '</button></form></td></tr>';
        echo '</tbody></table></div>';
    }
    $hist = $pdo->query("SELECT * FROM bank_imports WHERE " . BANK_PAST . " ORDER BY id DESC LIMIT " . BANK_HIST_SHORT)->fetchAll();
    if ($hist) {
        $nAll = (int)$pdo->query("SELECT COUNT(*) FROM bank_imports WHERE " . BANK_PAST)->fetchColumn();
        echo '<h2>' . t('Past imports') . '</h2>';
        bankHistoryTable($hist);
        if ($nAll > count($hist)) echo '<p class="note">' . h(t('Showing the latest %1$d of %2$d.', count($hist), $nAll)) . ' <a href="?p=bank&amp;a=history">' . h(t('Show all past imports')) . '</a></p>';
    }
    $profs = $pdo->query("SELECT * FROM bank_profiles ORDER BY name")->fetchAll();
    if ($profs) {
        echo '<h2>' . t('Bank profiles') . '</h2><p class="note" style="margin:0 0 .75rem">' . t('A profile remembers which columns of a bank’s CSV layout mean what. If one is wrong, delete it and upload the file again. Do not re-import old files after changing a profile, as duplicates might not be recognised.') . '</p>';
        foreach ($profs as $p)
            echo '<div class="card"><form method="post" action="?p=bank&a=profile_rename" class="inline">' . csrf() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
               . '<input name="name" value="' . h($p['name']) . '" required style="font:inherit;padding:.3rem"> <button>' . t('Rename') . '</button></form> '
               . '<form method="post" action="?p=bank&a=profile_delete" class="inline" onsubmit="return confirm(' . jsq(t('Delete this bank profile?')) . ')">' . csrf() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="link danger">' . t('Delete') . '</button></form>'
               . '<p class="mute" style="margin:.5rem 0 0;font-size:.9rem">' . h(bankProfileSummary($p)) . '</p></div>';
    }
}

function bankProfileForm(): void {
    $up = $_SESSION['bank_up'] ?? null;
    $path = $up ? bankTmp() . '/upload_' . preg_replace('/\W/', '', $up['token']) . '.csv' : '';
    if (!$up || !is_file($path)) { echo '<h1>' . t('Bank import') . '</h1><p class="empty">' . t('Nothing to set up.') . ' <a href="?p=bank">' . t('Upload a file') . '</a>.</p>'; return; }
    [$table] = bankLoad($path); $det = bankDetect($table);
    if ($det === null) { echo '<p class="empty">' . t('The file could not be read.') . ' <a href="?p=bank">' . t('Upload it again') . '</a>.</p>'; return; }
    $form = $_SESSION['bank_form'] ?? null; unset($_SESSION['bank_form']);
    $roles = $form['roles'] ?? $det['roles'];
    $name = $form['name'] ?? (trim(ucfirst(preg_replace('/[\d_\-.]+/', ' ', pathinfo($up['name'], PATHINFO_FILENAME)))) ?: t('Bank account'));

    echo '<h1>' . h(t('New bank layout')) . '</h1><p class="note" style="margin:0 0 1rem">'
       . h(t('This file (%s) has a layout that has not been seen before. The columns were guessed; please check them and correct them where needed. This is only asked once per layout. Text columns are what the patterns of tenants and contracts are matched against.', $up['name'])) . '</p>'
       . '<form method="post" action="?p=bank&a=profile_save">' . csrf() . '<div class="scroll"><table><thead><tr><th>#</th><th>' . t('Column header') . '</th><th>' . t('Examples') . '</th><th>' . t('Use as') . '</th></tr></thead><tbody>';
    for ($j = 0; $j < $det['ncols']; $j++) {
        $ex = [];
        foreach ($det['sample'] as $row) { $v = $row[$j] ?? ''; if ($v !== '' && !in_array($v, $ex, true)) $ex[] = scut($v, 40); if (count($ex) >= 2) break; }
        echo '<tr><td>' . ($j + 1) . '</td><td>' . h($det['headers'][$j] ?: '—') . '</td><td class="wrap"><small>' . h(implode(' · ', $ex)) . '</small></td><td><select name="role[' . $j . ']" style="font:inherit;padding:.3rem">';
        foreach (BANK_ROLES as $k => $l) echo '<option value="' . $k . '"' . (($roles[$j] ?? 'ignore') === $k ? ' selected' : '') . '>' . h(t($l)) . '</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div>';
    [$prev] = bankRowsFromTable($det['sample'], $roles);
    if ($prev) {
        echo '<p class="note">' . t('With the guessed columns, the first entries read as:') . '</p><ul class="note" style="margin-top:0">';
        foreach (array_slice($prev, 0, 3) as $e) echo '<li>' . h(dmy($e['date'])) . ' · ' . h(money($e['amount'])) . ' · ' . h(scut($e['descr'], 90)) . '</li>';
        echo '</ul>';
    }
    echo '<div class="form" style="margin-top:1rem"><label class="wide"><span>' . t('Name of this bank profile') . '</span><input name="name" value="' . h($name) . '" required></label>'
       . '<div class="btns"><button class="primary">' . t('Save profile and read the file') . '</button></div></div></form>'
       . '<form method="post" action="?p=bank&a=cancel_upload" style="margin-top:.75rem">' . csrf() . '<button class="link">' . t('Cancel') . '</button></form>';
}

function bankTargetOptions(array $ctx, array $cands): string {
    $html = ('<option value="">' . t('— choose —') . '</option>');
    if ($cands) {
        $html .= '<optgroup label="' . h(t('Suggested by patterns')) . '">';
        foreach ($cands as $t) $html .= '<option value="t:' . $t . '"' . ($t === $cands[0] ? ' selected' : '') . '>' . h($ctx['tenants'][$t]['name']) . ' ' . t('(tenant)') . '</option>';
        $html .= '</optgroup>';
    }
    $ts = $ctx['tenants'];   // already sorted in bankContext(): current tenants by last name, then former tenants
    foreach ($ts as $tid => $t) {
        $html .= '<optgroup data-pre label="' . h($t['name'] . (!empty($t['former']) ? ' – ' . t('former tenant') : '')) . '"><option value="t:' . $tid . '">' . h($t['name']) . ' ' . t('(tenant only)') . '</option>';
        foreach ($ctx['cByTenant'][$tid] ?? [] as $cid) {
            $ended = $ctx['contracts'][$cid]['end'] !== '' && $ctx['contracts'][$cid]['end'] < date('Y-m-d');
            $html .= '<option value="c:' . $cid . '">' . h($ctx['contracts'][$cid]['title']) . ' (#' . $cid . ($ended ? ', ' . t('ended') : '') . ')</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

/** The block of a decision card that lists the patterns that matched its entries, to edit or remove them. */
function bankFixBlock(int $i, array $fix, array $ctx, bool $conflict): string {
    if (!$fix) return '';
    $label = function (array $f) use ($ctx): string {
        if ($f['t'] === 'contracts') { $c = $ctx['contracts'][$f['id']] ?? null; return ($c ? ($ctx['tenants'][$c['tenant_id']]['name'] ?? '?') . ' → #' . $f['id'] . ' ' . $c['title'] : '?') . ' · ' . t('contract pattern'); }
        return ($ctx['tenants'][$f['id']]['name'] ?? '?') . ' · ' . t('tenant pattern');
    };
    usort($fix, fn($a, $b) => strcmp($label($a), $label($b)) ?: strcmp($a['line'], $b['line']));
    $o = '<div class="wide pfix"><p style="margin:0 0 .25rem"><b>' . h(t('Patterns that matched these entries')) . '</b></p>'
       . '<p class="note" style="margin:0 0 .5rem">' . h(($conflict ? t('Several tenants match, so one of these patterns is probably too broad.') . ' ' : '') . t('Edit a pattern, or tick “Remove” if it matched wrongly. When you click “Apply decisions”, the entries are matched again.')) . '</p>';
    foreach ($fix as $k => $f) {
        $n = 'g[' . $i . '][fix][' . $k . ']';
        $o .= '<div class="pf"><div class="own">' . h($label($f)) . '</div>'
           . '<input class="fixpat" name="' . $n . '[new]" value="' . h($f['line']) . '" spellcheck="false" autocomplete="off" aria-label="' . h(t('Pattern (regular expression, not case-sensitive)')) . '">'
           . '<label class="inline"><input type="checkbox" class="fixdel" name="' . $n . '[del]" value="1"><span>' . h(t('Remove')) . '</span></label>'
           . '<input type="hidden" name="' . $n . '[t]" value="' . $f['t'] . '"><input type="hidden" name="' . $n . '[id]" value="' . (int)$f['id'] . '"><input type="hidden" name="' . $n . '[old]" value="' . h($f['line']) . '">'
           . '<small class="fixlive mute"></small></div>';
    }
    return $o . '</div>';
}

/**
 * Live check of patterns for the review page (JSON, exits): for each pattern whether PHP accepts it and which entries of the import it matches,
 * as positions in the list of entries the page sends along (BANK_TEXTS). It uses the same engine as the real matching, not the one of the browser.
 */
function bankPatCheck(PDO $pdo): void {
    session_write_close();
    $texts = array_map('bankMatchText', bankRows($pdo, (int)($_GET['imp'] ?? 0)));
    $out = []; $seen = [];
    foreach (array_slice((array)($_GET['pat'] ?? []), 0, 40) as $p) {
        $p = trim((string)$p);
        if ($p === '' || strlen($p) > 500 || isset($seen[$p])) continue;
        $seen[$p] = true; $why = patternProblem($p); $hits = [];
        if ($why === '') { $re = patternRegex($p); foreach ($texts as $n => $x) if (@preg_match($re, $x) === 1) $hits[] = $n; }
        $out[] = ['p' => $p, 'err' => $why, 'hits' => $hits];
    }
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function bankReview(PDO $pdo, int $imp): void {
    $im = bankImportRow($pdo, $imp);
    if (!$im) { echo '<h1>' . t('Bank import') . '</h1><p class="empty">' . t('Import not found.') . ' <a href="?p=bank">' . t('Back to Bank import') . '</a>.</p>'; return; }
    $rows = bankRows($pdo, $imp); $ctx = bankContext($pdo); $cls = bankClassifyAll($rows, $ctx);
    $matched = $ign = $rev = [];
    foreach ($rows as $r) { $c = $cls[(int)$r['id']]; if ($c['kind'] === 'matched') $matched[] = [$r, $c]; elseif ($c['kind'] === 'ignored') $ign[] = [$r, $c]; else $rev[] = [$r, $c]; }
    $open = (string)($_GET['open'] ?? '');

    echo '<div class="bar"><h1>' . t('Check import') . '</h1><a class="btn" href="?p=bank">' . t('Back to Bank import') . '</a></div>'
       . '<p class="note" style="margin:0 0 1rem">' . h($im['filename']) . ' · ' . h($im['source']) . ' · ' . h(t('uploaded %s', dmy($im['created']))) . '</p>';
    if (!$rows) { echo '<p class="empty">' . t('All entries of this import have been processed.') . '</p>'; return; }

    echo '<div class="stats"><div class="stat good"><b>' . count($matched) . '</b>' . t('matched to a tenant or contract') . '</div>'
       . '<div class="stat"><b>' . count($ign) . '</b>' . t('ignored automatically or by you') . '</div>'
       . '<div class="stat ' . ($rev ? 'bad' : 'good') . '"><b>' . count($rev) . '</b>' . t('need your decision') . '</div></div>';

    if ($matched || $ign) {
        echo '<form method="post" action="?p=bank&a=book&imp=' . $imp . '" class="card">' . csrf()
           . '<button class="primary">' . h(t('Book %s', plural(count($matched), 'payment', 'payments'))) . '</button> '
           . '<span class="mute">' . ($ign ? h(tn(count($ign), '%d ignored entry is remembered, so it will not come up again.', '%d ignored entries are remembered, so they will not come up again.', count($ign))) . ' ' : '')
           . ($rev ? t('Entries that need a decision stay here for later.') : '') . '</span></form>';
    }

    $small = fn(string $name, int $rid, string $val, string $label, string $from) =>
        '<form method="post" action="?p=bank&a=rowdec&imp=' . $imp . '" class="inline">' . csrf() . '<input type="hidden" name="row" value="' . $rid . '"><input type="hidden" name="d" value="' . $val . '"><input type="hidden" name="from" value="' . $from . '"><button class="link' . ($val === 'ignore' ? ' danger' : '') . '">' . $label . '</button></form>';

    if ($matched) {
        echo '<details' . ($open === 'matched' ? ' open' : '') . '><summary>' . h(t('Matched entries (%d) – click to check them', count($matched))) . '</summary><div class="scroll"><table><thead><tr><th>' . t('Date') . '</th><th class="num">' . t('Amount') . '</th><th>' . t('Entry') . '</th><th>' . t('Assigned to') . '</th><th></th></tr></thead><tbody>';
        foreach ($matched as [$r, $c]) {
            $flag = bankFeeFlag($c, (float)$r['amount'], $ctx, (string)$r['pay_date']);
            echo '<tr><td>' . h(dmy($r['pay_date'])) . '</td><td class="num">' . h(money($r['amount'])) . '</td><td class="wrap" title="' . h(squash(implode(' ', bankCols($r)))) . '">' . h(scut($r['descr'], 120)) . '</td>'
               . '<td class="wrap">' . h(bankLabel($c, $ctx)) . '<br><small>' . h($c['how']) . '</small>' . ($flag ? '<br><span class="flag">⚠ ' . h($flag) . '</span>' : '') . '</td>'
               . '<td class="act">' . $small('r', (int)$r['id'], 'review', t('Wrong? Review'), 'matched') . ' ' . $small('i', (int)$r['id'], 'ignore', t('Ignore'), 'matched') . '</td></tr>';
        }
        echo '</tbody></table></div></details>';
    }
    if ($ign) {
        echo '<details' . ($open === 'ignored' ? ' open' : '') . '><summary>' . h(t('Ignored entries (%d) – click to check them', count($ign))) . '</summary><div class="scroll"><table><thead><tr><th>' . t('Date') . '</th><th class="num">' . t('Amount') . '</th><th>' . t('Entry') . '</th><th>' . t('Ignored because') . '</th><th></th></tr></thead><tbody>';
        foreach ($ign as [$r, $c])
            echo '<tr><td>' . h(dmy($r['pay_date'])) . '</td><td class="num">' . h(money($r['amount'])) . '</td><td class="wrap" title="' . h(squash(implode(' ', bankCols($r)))) . '">' . h(scut($r['descr'], 120)) . '</td>'
               . '<td class="wrap">' . h($c['why']) . '</td><td class="act">' . $small('r', (int)$r['id'], 'review', t('Review'), 'ignored') . '</td></tr>';
        echo '</tbody></table></div></details>';
    }

    if (!$rev) { echo '<p class="empty">' . h($matched || $ign ? t('Nothing needs your decision. Check the lists above and click “Book”.') : t('Nothing needs your decision.')) . '</p>'; }
    else {
        $groups = bankGroups($rev, $rows);
        $pos = []; foreach ($rows as $n => $r) $pos[(int)$r['id']] = $n;      // position of an entry in BANK_TEXTS, for the live counts of the pattern block
        echo '<style>.pfix{border:1px solid var(--line);border-radius:6px;padding:.6rem .75rem;background:var(--bg)}.pf{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.3rem .75rem;align-items:center;padding:.4rem 0;border-top:1px solid var(--line)}'
           . '.pf .own{grid-column:1/-1;font-weight:600;word-break:break-word}.pf .fixpat{min-width:0}.pf .fixlive{grid-column:1/-1;margin:0;font-size:.9rem}.fixpat.off{opacity:.5;text-decoration:line-through}'
           . '@media(min-width:700px){.pf{grid-template-columns:minmax(10rem,1fr) minmax(12rem,1.5fr) auto}.pf .own{grid-column:auto;font-weight:400}}</style>';
        echo '<h2>' . t('Entries that need your decision') . '</h2><p class="note" style="margin:0 0 1rem">' . t('For each group, choose to ignore it or assign it to a tenant or contract. Tick “Remember” to store the pattern, so such entries are matched automatically next time.') . ' '
           . t('Entries from the same sender (same IBAN) are grouped; untick an entry to leave it out of the decision. Groups left on “Decide later” stay in the list.') . '</p>'
           . '<form method="post" action="?p=bank&a=resolve&imp=' . $imp . '">' . csrf();
        foreach ($groups as $i => $g) {
            $cands = array_keys($g['cands']); $sugg = bankSuggestions($g, $rows); $first = $g['items'][0][0]; $conflict = count($cands) > 1;
            echo '<div class="card grp" data-rows="' . h(implode(',', array_map(fn($it) => $pos[(int)$it[0]['id']], $g['items']))) . '"><h3>' . ($g['iban'] ? 'IBAN ' . h(trim(chunk_split($g['iban'], 4, ' '))) : h(scut($first['descr'], 90))) . ' <span class="mute">· ' . plural(count($g['items']), 'entry', 'entries') . '</span></h3>'
               . '<div class="scroll"><table><thead><tr><th></th><th>' . t('Date') . '</th><th class="num">' . t('Amount') . '</th><th>' . t('Entry') . '</th></tr></thead><tbody>';
            foreach ($g['items'] as [$r, $c])
                echo '<tr><td><input type="checkbox" name="g[' . $i . '][rows][]" value="' . (int)$r['id'] . '" checked></td><td>' . h(dmy($r['pay_date'])) . '</td><td class="num">' . h(money($r['amount']))
                   . '</td><td class="wrap" title="' . h(squash(implode(' ', bankCols($r)))) . '">' . h(scut($r['descr'], 160)) . ($c['why'] ? '<br><small>' . h($c['why']) . '</small>' : '') . '</td></tr>';
            echo '</tbody></table></div><div class="form">' . bankFixBlock($i, bankGroupHits($g), $ctx, $conflict)
               . '<label><span>' . t('Decision') . '</span><select name="g[' . $i . '][act]"><option value="">' . t('Decide later') . '</option><option value="assign">' . t('Assign to tenant / contract') . '</option><option value="ignore">' . t('Ignore') . '</option></select></label>'
               . '<label><span>' . t('Assign to') . '</span><select name="g[' . $i . '][target]">' . bankTargetOptions($ctx, $cands) . '</select></label>'
               . '<label class="wide inline"><input type="checkbox" name="g[' . $i . '][remember]" value="1"' . ($sugg && !$conflict ? ' checked' : '') . '><span>' . t('Remember for future imports (assign: add the pattern to the tenant/contract; ignore: create an auto-ignore rule)') . '</span></label>'
               . ($conflict ? '<p class="note wide" style="margin:0">' . h(t('Adding a pattern would not stop the other tenant’s pattern from matching. Fix the patterns above first.')) . '</p>' : '')
               . '<label class="wide"><span>' . t('Pattern (regular expression, not case-sensitive)') . '</span><input class="pat" name="g[' . $i . '][pat]" value="' . h($sugg[0][1] ?? '') . '" spellcheck="false" autocomplete="off"></label>';
            if ($sugg) { echo '<div class="wide"><small class="mute">' . t('Suggestions:') . '</small> '; foreach ($sugg as [$l, $p]) echo '<button type="button" class="chip" data-pat="' . h($p) . '">' . h($l) . '</button>'; echo '</div>'; }
            echo '<p class="live wide mute"></p></div></div>';
        }
        echo '<div class="btns"><button class="primary">' . t('Apply decisions') . '</button></div></form>';
        $texts = array_map('bankMatchText', $rows);
        echo '<script>window.BANK_TEXTS=' . json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP) . ';' . strtr(<<<'JS'
(function(){var N=(window.BANK_TEXTS||[]).length,U=@@URL@@,C=Object.create(null),Q=[],tm=0;
function ask(o,p,cb){for(var k=0;k<Q.length;k++)if(Q[k].o===o){Q.splice(k,1);break;}
if(C[p]){cb(C[p]);return;}Q.push({o:o,p:p,cb:cb});clearTimeout(tm);tm=setTimeout(flush,200);}
function flush(){var q=Q,ps=[],k;Q=[];for(k=0;k<q.length;k++)if(ps.indexOf(q[k].p)<0)ps.push(q[k].p);
for(var s=0;s<ps.length;s+=20)(function(ch){fetch(U+ch.map(function(p){return '&pat%5B%5D='+encodeURIComponent(p);}).join(''),{credentials:'same-origin',headers:{Accept:'application/json'}})
.then(function(r){return r.json();}).then(function(d){d.forEach(function(x){C[x.p]=x;});q.forEach(function(e){if(ch.indexOf(e.p)>=0)e.cb(C[e.p]||null);});})
.catch(function(){q.forEach(function(e){if(ch.indexOf(e.p)>=0)e.cb(null);});});})(ps.slice(s,s+20));}
function upd(c){var i=c.querySelector('.pat'),o=c.querySelector('.live');if(!i||!o)return;var p=i.value.trim();if(!p){o.textContent='';return;}
o.textContent='…';ask(i,p,function(r){if(i.value.trim()!==p)return;o.textContent=!r?'':r.err?@@BADRE@@+' '+r.err:@@MATCHES@@.replace('%1$d',r.hits.length).replace('%2$d',N);});}
document.addEventListener('input',function(e){var c=e.target.closest&&e.target.closest('.grp');if(c&&e.target.classList.contains('pat'))upd(c);});
document.addEventListener('click',function(e){var b=e.target.closest?e.target.closest('.chip'):null;if(!b)return;var c=b.closest('.grp');c.querySelector('.pat').value=b.getAttribute('data-pat');upd(c);});
function fixLive(r){var i=r.querySelector('.fixpat'),d=r.querySelector('.fixdel'),o=r.querySelector('.fixlive'),g=r.closest('.grp');if(!i||!d||!o||!g)return;
var p=i.value.trim();if(d.checked||!p){o.textContent=@@REMOVED@@;i.classList.add('off');return;}i.classList.remove('off');
var ix=(g.getAttribute('data-rows')||'').split(',').filter(Boolean).map(Number);o.textContent='…';
ask(i,p,function(x){if(i.value.trim()!==p||d.checked)return;if(!x){o.textContent='';return;}if(x.err){o.textContent=@@BADRE@@+' '+x.err;return;}
var ng=x.hits.filter(function(h){return ix.indexOf(h)>=0;}).length;
o.textContent=@@GROUPMATCH@@.replace('%1$d',ng).replace('%2$d',ix.length).replace('%3$d',x.hits.length).replace('%4$d',N);});}
document.addEventListener('input',function(e){var r=e.target.closest&&e.target.closest('.pf');if(r&&e.target.classList.contains('fixpat'))fixLive(r);});
document.addEventListener('change',function(e){var r=e.target.closest&&e.target.closest('.pf');if(r&&e.target.classList.contains('fixdel'))fixLive(r);});
document.querySelectorAll('.pf').forEach(fixLive);
document.querySelectorAll('.grp').forEach(upd);})();
JS, ['@@URL@@' => json_encode('?p=bank&a=pat_check&imp=' . $imp), '@@BADRE@@' => json_encode(t('This is not a valid regular expression.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
             '@@MATCHES@@' => json_encode(t('This pattern matches %1$d of %2$d entries in this file.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
             '@@REMOVED@@' => json_encode(t('This pattern will be removed.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
             '@@GROUPMATCH@@' => json_encode(t('Matches %1$d of %2$d entries in this group and %3$d of %4$d in this file.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)]) . '</script>';
    }
}
