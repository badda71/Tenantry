<?php
// Bank connection through FinTS/HBCI: connection settings, a test page, and "Fetch from bank". Included by index.php (functions only).
// Needs PHP 8.0+ with curl and mbstring. The FinTS library (nemiah/phpFinTS) is bundled in lib/, so no Composer is needed.
// The test only logs in, lists the accounts and shows the last 30 days of bookings. The fetch stores the new bookings of the chosen
// accounts as an open import of the bank import (bank.php), where they are checked before anything is booked.
// The address of a bank's FinTS server is looked up in a bank list (table fints_banks) that the operator loads from the official FinTS bank list
// of Die Deutsche Kreditwirtschaft, which is only handed out to registered products and therefore not bundled. Without the list, an address is typed in.
// The bank PIN is never stored. It is typed for every test or fetch (and again with the TAN, because the library does not keep it).

const FINTS_PRESETS = [
    'hvb' => ['HypoVereinsbank', '70020270', 'https://hbci-01.hypovereinsbank.de/bank/hbci'],
    'cb'  => ['Commerzbank', '', 'https://fints.commerzbank.de/fints'],
];
const FINTS_DAYS = 30;        // how far back the test asks for bookings
const FINTS_MAXACC = 6;       // accounts tested per run
const FINTS_ROWS = 15;        // bookings shown per account
const FINTS_WAIT = 900;       // seconds a pending TAN stays valid in the session
const FINTS_FIRST_DAYS = 30;  // first fetch of an account: this many days back
const FINTS_OVERLAP = 7;      // later fetches start this many days before the previous one (bookings that are already known are skipped)
const FINTS_MAXKNOWN = 30;    // accounts remembered per connection
const FINTS_HIST = 20;        // fetches remembered per account (to find the last one that still counts)
const FINTS_RETRY = 90;       // an undone fetch is fetched again only while it is not older than this many days
const FINTS_BANKFILE = 6291456;    // largest bank list file accepted (bytes)
const FINTS_FIND = 12;        // bank suggestions shown while typing

/* ====================================================================== helpers */

/** Empty string when everything needed is there (the bundled library is then loaded), else the reason. */
function fintsReady(): string {
    if (PHP_VERSION_ID < 80000) return t('The bank connection needs PHP 8.0 or newer (this server runs PHP %s).', PHP_VERSION);
    foreach (['curl', 'mbstring'] as $x)
        if (!extension_loaded($x)) return t('The PHP extension “%s” is missing. Enable it in php.ini (extension=%s) and restart Apache.', $x, $x);
    if (!is_file(__DIR__ . '/lib/autoload.php')) return t('The folder “lib” with the bundled libraries is missing next to index.php.');
    require_once __DIR__ . '/lib/autoload.php';
    return '';
}
/** The FinTS product registration number (from Die Deutsche Kreditwirtschaft). It belongs to the installation, not to a user: it is set in config.php
 *  ('fints_product') and never shown in the interface. A value an earlier version stored in the database is still used when config.php has none. */
function fintsProduct(PDO $pdo): string {
    global $cfg;
    $v = trim((string)($cfg['fints_product'] ?? ''));
    if ($v !== '') return $v;
    $st = $pdo->prepare("SELECT v FROM settings WHERE k='fints_product'"); $st->execute();
    return trim((string)$st->fetchColumn());
}
function fintsNoProduct(): string { return t('The FinTS product registration number is missing. Add it to config.php as “fints_product”.'); }
/* ====================================================================== bank list (address lookup) */

function fintsBanksInfo(PDO $pdo): array {
    $n = (int)$pdo->query('SELECT COUNT(*) FROM fints_banks')->fetchColumn();
    $st = $pdo->prepare("SELECT v FROM settings WHERE k='fints_banks_info'"); $st->execute();
    $i = json_decode((string)$st->fetchColumn(), true);
    return ['n' => $n, 'date' => is_array($i) ? (string)($i['date'] ?? '') : '', 'file' => is_array($i) ? (string)($i['file'] ?? '') : ''];
}
/** The 8-digit bank code that an input stands for: itself, or digits 5 to 12 of a German IBAN. Empty when it is neither. */
function fintsBlzOf(string $q): string {
    $q = strtoupper(preg_replace('/\s+/', '', $q));
    if (preg_match('/^\d{8}$/', $q)) return $q;
    if (preg_match('/^DE\d{20}$/', $q)) return substr($q, 4, 8);
    return '';
}
/** Banks of the list that match what was typed: a bank code or IBAN, the beginning of a bank code, or words of the name, place or BIC. */
function fintsBankFind(PDO $pdo, string $q, int $limit = FINTS_FIND): array {
    $q = trim($q); $limit = max(1, min(50, $limit));
    if ($q === '' || mb_strlen($q) > 80) return [];
    $blz = fintsBlzOf($q); $w = []; $a = [];
    if ($blz !== '') { $w[] = 'blz = ?'; $a[] = $blz; }
    elseif (preg_match('/^\d{3,7}$/', $q)) { $w[] = "blz LIKE ? ESCAPE '\\'"; $a[] = $q . '%'; }
    else {
        foreach (preg_split('/\s+/u', lc($q)) as $t) {
            if ($t === '') continue;
            $w[] = LOWER_FN . "(name || ' ' || COALESCE(city, '') || ' ' || COALESCE(bic, '')) LIKE ? ESCAPE '\\'"; $a[] = '%' . addcslashes($t, '\\%_') . '%';
        }
        if (!$w) return [];
    }
    $st = $pdo->prepare('SELECT blz, bic, name, city, url FROM fints_banks WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . LOWER_FN . '(name), blz LIMIT ' . $limit);
    $st->execute($a);
    return $st->fetchAll();
}
/** The FinTS address for a bank code when the list knows exactly one, else ''. */
function fintsUrlForBlz(PDO $pdo, string $blz): string {
    $st = $pdo->prepare('SELECT DISTINCT url FROM fints_banks WHERE blz = ?'); $st->execute([$blz]);
    $u = $st->fetchAll(PDO::FETCH_COLUMN);
    return count($u) === 1 ? (string)$u[0] : '';
}
/** JSON for the suggestions while typing (GET ?p=bank&a=fints_find&q=...). */
function fintsFind(PDO $pdo): void {
    session_write_close();
    $q = (string)($_GET['q'] ?? ''); $rows = fintsBankFind($pdo, $q);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode(['q' => $q, 'exact' => fintsBlzOf($q) !== '', 'rows' => array_map(fn($r) => ['blz' => $r['blz'], 'name' => $r['name'], 'city' => (string)$r['city'], 'url' => $r['url']], $rows)],
                     JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Normalised header name: lower case, letters and digits only ("PIN/TAN-Zugang URL" → "pintanzugangurl"). */
function fintsHead(string $h): string { return preg_replace('/[^a-z0-9]/', '', strtolower(strtr($h, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'Ä' => 'a', 'Ö' => 'o', 'Ü' => 'u', 'ß' => 'ss']))); }

/** Which column holds what. Returns ['blz'=>i, 'name'=>i, 'url'=>i, 'bic'=>i|null, 'city'=>i|null] or null when bank code, name and address columns are not found. */
function fintsBankColumns(array $head): ?array {
    $h = array_map('fintsHead', $head); $col = ['blz' => null, 'name' => null, 'url' => null, 'bic' => null, 'city' => null];
    foreach ($h as $i => $x) {
        if ($col['blz'] === null && ($x === 'blz' || $x === 'bankcode' || strpos($x, 'bankleitzahl') === 0)) $col['blz'] = $i;
        elseif ($col['bic'] === null && $x === 'bic') $col['bic'] = $i;
        elseif ($col['name'] === null && in_array($x, ['institut', 'name', 'kreditinstitut', 'bankname', 'institution', 'institutsname'], true)) $col['name'] = $i;
        elseif ($col['city'] === null && in_array($x, ['ort', 'location', 'city', 'sitz', 'stadt'], true)) $col['city'] = $i;
        elseif ($col['url'] === null && strpos($x, 'pintan') !== false && (strpos($x, 'url') !== false || strpos($x, 'adresse') !== false || strpos($x, 'address') !== false || $x === 'pintanzugang')) $col['url'] = $i;
    }
    return $col['blz'] !== null && $col['name'] !== null && $col['url'] !== null ? $col : null;
}

/** Text of a bank list file as UTF-8 (the official lists are often Windows-1252). */
function fintsUtf8(string $s): string {
    if (strncmp($s, "\xEF\xBB\xBF", 3) === 0) $s = substr($s, 3);
    return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

/**
 * Banks out of the text of a bank list: a CSV (any of ; , or tab, with a header row) or a JSON list of objects.
 * Only banks with a PIN/TAN address count, as that is what FinTS over the internet uses.
 * @return array{0: list<array{blz:string,bic:string,name:string,city:string,url:string}>, 1: string} the banks, and an error text ('' when fine)
 */
function fintsParseBanks(string $text): array {
    $text = fintsUtf8($text); $rows = [];
    if (preg_match('/^\s*[\[{]/', $text)) {                                  // JSON, e.g. the list of the npm package "fints-institute-db"
        $j = json_decode($text, true);
        if (!is_array($j)) return [[], t('The file could not be read.')];
        foreach ($j as $o) {
            if (!is_array($o)) continue;
            $k = []; foreach ($o as $key => $v) if (is_scalar($v)) $k[fintsHead((string)$key)] = (string)$v;
            $rows[] = ['blz' => $k['blz'] ?? ($k['bankleitzahl'] ?? ''), 'bic' => $k['bic'] ?? '', 'name' => $k['name'] ?? ($k['institut'] ?? ''), 'city' => $k['location'] ?? ($k['ort'] ?? ($k['city'] ?? '')),
                       'url' => $k['pintanurl'] ?? ($k['pintanzugangurl'] ?? ($k['pintanaddress'] ?? ''))];
        }
    } else {
        $head = implode("\n", array_slice(explode("\n", $text, 6), 0, 5));       // the delimiter that occurs most in the first lines
        $best = ';'; $n = -1;
        foreach ([';', ',', "\t"] as $d) { $c = substr_count($head, $d); if ($c > $n) { $n = $c; $best = $d; } }
        $f = fopen('php://temp', 'r+'); fwrite($f, $text); rewind($f);
        $all = [];
        while (($r = fgetcsv($f, 0, $best, '"', '\\')) !== false) if ($r !== [null]) $all[] = $r;
        fclose($f);
        $col = null; $from = 0;
        foreach (array_slice($all, 0, 12, true) as $k => $r) if (($col = fintsBankColumns($r)) !== null) { $from = $k + 1; break; }     // the first line that names the columns is the header
        if ($col === null) {                  // no usable header: the official list has the bank code in column 2, BIC 3, name 4 and the PIN/TAN address in column 25
            $d = array_filter($all, fn($r) => count($r) >= 25 && preg_match('/^\s*\d{8}\s*$/', (string)$r[1]));
            if (count($d) >= 10 && count(array_filter($d, fn($r) => preg_match('~^\s*https?://~i', (string)$r[24]))) >= 10) { $col = ['blz' => 1, 'bic' => 2, 'name' => 3, 'city' => null, 'url' => 24]; $from = 0; }
        }
        if ($col === null) return [[], t('The columns for bank code, name and address were not found in this file.')];
        foreach (array_slice($all, $from) as $r) {
            $g = fn($i) => $i === null ? '' : (string)($r[$i] ?? '');
            $rows[] = ['blz' => $g($col['blz']), 'bic' => $g($col['bic']), 'name' => $g($col['name']), 'city' => $g($col['city']), 'url' => $g($col['url'])];
        }
    }
    $out = []; $seen = [];
    foreach ($rows as $r) {
        $blz = preg_replace('/\s+/', '', trim($r['blz'])); $url = trim($r['url']); $name = trim(preg_replace('/\s+/u', ' ', $r['name']));
        if (!preg_match('/^\d{8}$/', $blz) || $name === '' || $url === '' || preg_match('/\s/', $url)) continue;
        if (!preg_match('~^https?://~i', $url)) { if (!preg_match('~^[a-z0-9.-]+\.[a-z]{2,}(:\d+)?(/\S*)?$~i', $url)) continue; $url = 'https://' . $url; }
        if (!preg_match('~^https://~i', $url)) continue;                      // the bank server must be reached over https
        $k = $blz . ' ' . strtolower($url); if (isset($seen[$k])) continue; $seen[$k] = 1;
        $out[] = ['blz' => $blz, 'bic' => strtoupper(preg_replace('/\s+/', '', $r['bic'])), 'name' => mb_substr($name, 0, 120), 'city' => mb_substr(trim($r['city']), 0, 80), 'url' => mb_substr($url, 0, 300)];
    }
    if (!$out) return [[], t('No bank with a FinTS (PIN/TAN) address was found in this file.')];
    return [$out, ''];
}
/** Replaces the bank list by the banks of the file. Returns the error text, or '' when done. */
function fintsBanksLoad(PDO $pdo, string $text, string $filename): string {
    [$banks, $err] = fintsParseBanks($text);
    if ($err !== '') return $err;
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM fints_banks');
        $st = $pdo->prepare('INSERT INTO fints_banks(blz, bic, name, city, url) VALUES (?,?,?,?,?)');
        foreach ($banks as $b) $st->execute([$b['blz'], $b['bic'], $b['name'], $b['city'], $b['url']]);
        $pdo->prepare("INSERT OR REPLACE INTO settings(k, v) VALUES ('fints_banks_info', ?)")->execute([json_encode(['date' => date('Y-m-d'), 'file' => mb_substr($filename, 0, 100)], JSON_UNESCAPED_UNICODE)]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return t('The bank list could not be saved.'); }
    return '';
}

function fintsConn(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT * FROM fints_conn WHERE id=?'); $st->execute([$id]);
    return $st->fetch() ?: null;
}
function fintsConns(PDO $pdo): array { return $pdo->query('SELECT * FROM fints_conn ORDER BY name')->fetchAll(); }

/** Identifies an account: its IBAN, or the account number when the bank gives no IBAN. */
function fintsKey(\Fhp\Model\SEPAAccount $x): string { return (string)($x->getIban() ?: $x->getAccountNumber()); }
/**
 * Accounts of a connection as remembered: [['key', 'iban', 'name', 'label', 'on' => selected for import, 'last' => day of the last fetch,
 * 'hist' => the fetches, see fintsHistory()]].
 */
function fintsStored(array $conn): array {
    $a = json_decode((string)($conn['accounts'] ?? ''), true);
    return is_array($a) ? $a : [];
}
function fintsSaveStored(PDO $pdo, int $id, array $accounts): void {
    $pdo->prepare('UPDATE fints_conn SET accounts=? WHERE id=?')->execute([json_encode(array_values($accounts), JSON_UNESCAPED_UNICODE), $id]);
}
/** Remembers the accounts the bank lists and keeps the choices made before (selected, label, last fetch). Returns the stored list. */
function fintsRemember(PDO $pdo, array $conn, array $found): array {
    $old = []; foreach (fintsStored($conn) as $a) $old[$a['key']] = $a;
    $found = array_slice($found, 0, FINTS_MAXKNOWN); $n = count($found); $out = [];
    foreach ($found as $f) {
        $o = $old[$f['key']] ?? null;
        $label = $n === 1 ? $conn['name'] : $conn['name'] . ' · ' . ($f['name'] !== '' ? $f['name'] : '…' . substr($f['key'], -4));
        $out[] = ['key' => $f['key'], 'iban' => $f['iban'], 'name' => $f['name'], 'label' => $o['label'] ?? $label, 'on' => !empty($o['on']), 'last' => $o['last'] ?? '', 'hist' => $o['hist'] ?? []];
    }
    fintsSaveStored($pdo, (int)$conn['id'], $out);
    return $out;
}

/**
 * The fetches of an account, oldest first: [['d' => day of the fetch, 'f' => first day asked for, 'imp' => the import it made, 0 when nothing was new]].
 * A plain 'last' from before this list existed counts as one fetch that covers everything up to that day.
 */
function fintsHistory(array $a): array {
    $ok = fn($d) => is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/', $d) && strtotime($d) !== false;
    $h = [];
    foreach ((array)($a['hist'] ?? []) as $e) if (is_array($e) && $ok($e['d'] ?? null)) $h[] = ['d' => $e['d'], 'f' => ($e['f'] ?? null) === '' ? '' : ($ok($e['f'] ?? null) ? $e['f'] : $e['d']), 'imp' => (int)($e['imp'] ?? 0)];
    if (!$h && $ok($a['last'] ?? null)) $h[] = ['d' => $a['last'], 'f' => '', 'imp' => 0];
    return $h;
}
function fintsDayNo(string $d): int { return $d === '' ? -1000000 : intdiv(strtotime($d . ' 00:00:00 UTC'), 86400); }

/**
 * What the fetches of an account add up to. A fetch counts when it succeeded and its import was not undone, discarded or deleted since.
 * 'last' is the day of the last such fetch ('' = none). 'from' is the first day the next fetch asks for ('' = first time): a few days before
 * 'last', or earlier when an undone fetch left days that no completed fetch covers, so that those bookings are fetched again.
 */
function fintsSince(PDO $pdo, array $a): array {
    $h = fintsHistory($a);
    $ids = array_values(array_unique(array_filter(array_column($h, 'imp'))));
    $alive = [];
    if ($ids) foreach ($pdo->query('SELECT id, status FROM bank_imports WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $r) $alive[(int)$r['id']] = $r['status'] !== 'undone';
    $good = $lost = [];
    foreach ($h as $e) { if ($e['imp'] === 0 || !empty($alive[$e['imp']])) $good[] = $e; else $lost[] = $e; }
    $last = $good ? max(array_column($good, 'd')) : '';
    $cov = [];                                           // days covered by the completed fetches, as sorted, merged ranges of day numbers
    foreach ($good as $e) $cov[] = [fintsDayNo($e['f']), fintsDayNo($e['d'])];
    usort($cov, fn($x, $y) => $x[0] <=> $y[0]);
    $m = [];
    foreach ($cov as [$s, $t]) {
        $k = count($m) - 1;
        if ($k >= 0 && $s <= $m[$k][1] + 1) $m[$k][1] = max($m[$k][1], $t); else $m[] = [$s, $t];
    }
    $from = $good ? fintsDayNo($last) - FINTS_OVERLAP : null;
    $limit = date('Y-m-d', strtotime('-' . FINTS_RETRY . ' days'));
    foreach ($lost as $e) {                              // the first day of an undone fetch that no completed fetch covers
        if ($e['d'] < $limit) continue;
        $x = fintsDayNo($e['f']);
        foreach ($m as [$s, $t]) if ($s <= $x && $x <= $t) $x = $t + 1;
        if ($x <= fintsDayNo($e['d'])) $from = $from === null ? $x : min($from, $x);
    }
    return ['last' => $last, 'from' => $from === null ? '' : gmdate('Y-m-d', $from * 86400)];
}

/** In-memory log of everything the library says (it masks user name and PIN itself). */
function fintsLogger(): object {
    static $l = null;
    return $l ??= new class extends \Psr\Log\AbstractLogger {
        public array $lines = [];
        public function log($level, string|\Stringable $message, array $context = []): void {
            $m = (string)$message;
            if (strlen($m) > 4000) $m = substr($m, 0, 4000) . '…';
            if (!mb_check_encoding($m, 'UTF-8')) $m = mb_convert_encoding($m, 'UTF-8', 'ISO-8859-1');   // the wire format is ISO-8859-1
            $this->lines[] = strtoupper((string)$level) . ' ' . preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '·', $m);
        }
    };
}
/** Moves the log lines of this request into the stored run state (capped, so the session stays small). */
function fintsKeepLog(array &$S): void {
    $lg = fintsLogger(); $S['log'] = array_merge($S['log'] ?? [], $lg->lines); $lg->lines = [];
    while (count($S['log']) > 1 && array_sum(array_map('strlen', $S['log'])) > 150000) array_shift($S['log']);
}

function fintsNew(PDO $pdo, array $conn, string $pin, ?string $persisted): \Fhp\FinTs {
    global $cfg;
    $o = new \Fhp\Options\FinTsOptions();
    $o->url = $conn['url']; $o->bankCode = $conn['bank_code']; $o->productName = fintsProduct($pdo); $o->productVersion = '1.0';
    $o->userAgent = APP_NAME; $o->timeoutConnect = 15; $o->timeoutResponse = 60;
    $cls = $cfg['fints_class'] ?? \Fhp\FinTs::class;   // a different class can be set in config.php for tests
    $f = $cls::new($o, \Fhp\Options\Credentials::create($conn['user_id'], $pin), $persisted);
    $f->setLogger(fintsLogger());
    if ($persisted === null && $conn['tan_mode'] !== null) $f->selectTanMode((int)$conn['tan_mode'], ($conn['tan_medium'] ?? '') !== '' ? $conn['tan_medium'] : null);
    return $f;
}

/** Codes that only say "something in this message failed" (the line after them is the real reason), so they are left out of the details. */
const FINTS_WRAPPER_CODES = [9010, 9050, 9800];

/** [headline, details, hint] for something that went wrong. $conn (the connection in use) lets the hint name the bank. */
function fintsError(Throwable $e, array $conn = []): array {
    $msg = $e->getMessage(); $hint = ''; $head = t('The connection did not work.');
    if ($e instanceof \Fhp\CurlException) {
        $head = t('The bank server could not be reached.');
        $c = $e->getCode(); $m = $e->getCurlMessage() ?? '';
        if (str_starts_with($msg, 'Bad response')) {
            $head = t('The bank server answered with an error.'); $msg = t('HTTP status %d', $c);
            $hint = t('The FinTS address (URL) is probably wrong. Compare it with the list of your bank.');
        } else {
            $msg = $m !== '' ? $m : $msg;
            if (in_array($c, [35, 51, 58, 60, 77, 83], true)) $hint = t('PHP cannot verify the bank’s HTTPS certificate. On XAMPP, set curl.cainfo in php.ini to a certificate bundle (for example C:\xampp\apache\bin\curl-ca-bundle.crt) and restart Apache.');
            elseif ($c === 6) $hint = t('The address could not be resolved. Check the URL and the internet connection of this computer.');
            elseif ($c === 7 || $c === 28) $hint = t('No connection to the bank server. Check the URL, the internet connection and any firewall.');
        }
    } elseif ($e instanceof \Fhp\Protocol\ServerException) {
        $head = t('The bank refused the request.');
        $all = array_merge($e->getErrors(), $e->getWarnings());
        $real = array_values(array_filter($all, fn($r) => !in_array($r->rueckmeldungscode, FINTS_WRAPPER_CODES, true)));
        $lines = array_map(fn($r) => $r->rueckmeldungscode . ': ' . $r->rueckmeldungstext . ($r->rueckmeldungsparameter ? ' [' . implode(', ', $r->rueckmeldungsparameter) . ']' : ''), $real ?: $all);
        $msg = $lines ? implode("\n", $lines) : $msg;
        $text = implode(' ', array_map(fn($r) => $r->rueckmeldungstext, $all));
        if ($e->indicatesLocked()) {
            $head = t('The bank has locked your online banking access.');
            $hint = t('This usually happens after too many wrong PIN entries. Have the bank unlock it (in online banking, in the bank’s app or by phone). Trying again does not help until it is unlocked.');
        } elseif ($e->hasError(9340) && preg_match('/signatur|signature/i', $text)) {
            // Seen at Commerzbank for a login whose FinTS access had not been activated yet; other banks use the same code for the same situation.
            $head = t('The bank did not accept the login.');
            $hint = t('Most likely FinTS access is not switched on for your online banking yet. Many banks make you request it first, in online banking or by phone, and need a day or two to activate it. Also check that the user ID is the one your bank uses for FinTS; it can differ from your website login. Trying again does not help until the bank has activated it.');
            if (stripos((string)($conn['url'] ?? ''), 'commerzbank') !== false)
                $hint .= "\n\n" . t('Commerzbank: in online banking, send the request to activate HBCI/FinTS for your authentication method (photoTAN) and wait until it is confirmed. The user ID is your participant number (Teilnehmernummer).');
        } elseif ($e->indicatesBadLoginData() || preg_match('/\bPIN\b|Anmeldename|Benutzerkennung/i', $text)) {
            $head = t('The bank does not accept the user ID or the PIN.');
            $hint = t('Check the user ID and the PIN. Every wrong attempt counts towards the lock-out of your online banking, so look carefully before trying again.');
        } elseif ($e->indicatesBadTan()) {
            $head = t('The bank did not accept the TAN.');
            $hint = t('The TAN may be wrong, already used or too old. Start the test again and enter the new TAN right away.');
        } elseif (preg_match('/produkt|registr|unbekannt/i', $text)) {
            $hint = t('If the bank complains about an unknown product or institute: the product registration number may not be active at this bank yet (this can take weeks), or the bank code does not match the URL.');
        }
    } elseif ($e instanceof \Fhp\Protocol\UnexpectedResponseException) {
        $head = t('The bank answered in a way the library does not understand.');
    } elseif ($e instanceof \Fhp\UnsupportedException) {
        $head = t('The bank uses something the library does not support yet.');
    }
    return [$head, $msg, $hint];
}

/** What to show for a TAN request: text of the bank, device name, and the picture (photoTAN image or flicker code) if there is one. */
function fintsChallenge(\Fhp\Model\TanRequest $req, ?\Fhp\Model\TanMode $mode): array {
    $img = ''; $svg = ''; $hhd = $req->getChallengeHhdUc();
    if ($hhd) {
        try { $svg = (new \Fhp\Model\FlickerTan\SvgRenderer((new \Fhp\Model\FlickerTan\TanRequestChallengeFlicker($hhd))->getFlickerPattern()))->getImage(); }
        catch (Throwable $e) {
            try {
                $ci = new \Fhp\Model\TanRequestChallengeImage($hhd);
                if (in_array($ci->getMimeType(), ['image/png', 'image/jpeg', 'image/gif'], true)) $img = 'data:' . $ci->getMimeType() . ';base64,' . base64_encode($ci->getData());
            } catch (Throwable $e2) { /* no picture: the text has to do */ }
        }
    }
    return ['text' => (string)$req->getChallenge(), 'medium' => (string)$req->getTanMediumName(), 'img' => $img, 'svg' => $svg,
            'len' => $mode ? $mode->getMaxTanLength() : 0, 'numeric' => $mode ? $mode->getTanFormat() === \Fhp\Model\TanMode::FORMAT_NUMERICAL : false,
            'label' => $mode ? $mode->getChallengeLabel() : '', 'decoupled' => $mode ? $mode->isDecoupled() : false];
}

/* ====================================================================== the test run: login → accounts → bookings of the last days */

function fintsAccounts(array $S): array { return $S['acc'] !== '' ? unserialize($S['acc']) : []; }

/** Handles the result of the action that just completed (after a TAN or right away) and moves to the next stage. */
function fintsAfter(array &$S, \Fhp\BaseAction $a): void {
    if ($S['stage'] === 'login') { $S['stage'] = 'accounts'; return; }
    $fetch = ($S['mode'] ?? 'test') === 'fetch';
    if ($S['stage'] === 'accounts') {
        $all = array_values($a->getAccounts());
        $S['found'] = array_map(fn($x) => ['key' => fintsKey($x), 'iban' => (string)$x->getIban(), 'name' => (string)($x->getProductName() ?: $x->getName())], $all);
        $acc = $fetch ? array_values(array_filter($all, fn($x) => in_array(fintsKey($x), $S['sel'], true))) : array_slice($all, 0, FINTS_MAXACC);
        $S['acc'] = serialize($acc); $S['idx'] = 0; $S['stage'] = $acc ? 'stmt' : 'done';
        foreach ($acc as $x) $S['res'][] = ['iban' => (string)$x->getIban(), 'bic' => (string)$x->getBic(), 'name' => (string)($x->getProductName() ?: $x->getName()), 'number' => (string)$x->getAccountNumber(),
                                            'err' => '', 'n' => 0, 'in' => 0.0, 'out' => 0.0, 'rows' => [], 'key' => fintsKey($x), 'ent' => [], 'from' => ''];
        return;
    }
    if ($fetch) {   // keep every booking, in the form the bank import stores it
        $S['res'][$S['idx']]['ent'] = fintsEntries($a->getStatement(), (string)$S['res'][$S['idx']]['key']);
        $S['res'][$S['idx']]['n'] = count($S['res'][$S['idx']]['ent']);
        if (++$S['idx'] >= count($S['res'])) $S['stage'] = 'done';
        return;
    }
    $r = &$S['res'][$S['idx']]; $rows = [];
    $safe = function (callable $g, $d = '') { try { return $g(); } catch (Error $e) { return $d; } };   // the library leaves fields unset when the bank sends nothing
    foreach ($a->getStatement()->getStatements() as $day) foreach ($day->getTransactions() as $t) {
        $storno = $safe(fn() => $t->isStorno(), false);
        $amt = abs($safe(fn() => $t->getAmount(), 0.0)) * ($safe(fn() => $t->getCreditDebit()) === \Fhp\Model\StatementOfAccount\Transaction::CD_DEBIT ? -1 : 1);
        if ($storno) $amt = -$amt;   // a reversal ("RC"/"RD") cancels the booking it refers to
        $txt = trim($safe(fn() => $t->getMainDescription()) ?: trim($safe(fn() => $t->getDescription1()) . ' ' . $safe(fn() => $t->getDescription2())));
        $rows[] = ['d' => ($safe(fn() => $t->getBookingDate(), null) ?? $safe(fn() => $t->getValutaDate(), null))?->format('Y-m-d') ?? '', 'a' => round($amt, 2),
                   'n' => $safe(fn() => $t->getName()), 'p' => mb_substr($txt, 0, 200), 's' => (bool)$storno];
    }
    usort($rows, fn($x, $y) => strcmp($y['d'], $x['d']));
    $r['n'] = count($rows);
    foreach ($rows as $x) { if ($x['a'] >= 0) $r['in'] += $x['a']; else $r['out'] += $x['a']; }
    $r['rows'] = array_slice($rows, 0, FINTS_ROWS);
    unset($r);
    if (++$S['idx'] >= count($S['res'])) $S['stage'] = 'done';
}

/** The bookings of a statement as entries for the bank import: [date, amount, cols (name, IBAN, purpose, booking type), descr, fp]. */
function fintsEntries(\Fhp\Model\StatementOfAccount\StatementOfAccount $st, string $own): array {
    $safe = function (callable $g, $d = '') { try { return $g(); } catch (Error $e) { return $d; } };   // the library leaves fields unset when the bank sends nothing
    $out = []; $seen = [];
    foreach ($st->getStatements() as $day) foreach ($day->getTransactions() as $t) {
        $date = ($safe(fn() => $t->getBookingDate(), null) ?? $safe(fn() => $t->getValutaDate(), null))?->format('Y-m-d');
        if ($date === null) continue;
        $amt = abs($safe(fn() => $t->getAmount(), 0.0)) * ($safe(fn() => $t->getCreditDebit()) === \Fhp\Model\StatementOfAccount\Transaction::CD_DEBIT ? -1 : 1);
        if ($safe(fn() => $t->isStorno(), false)) $amt = -$amt;   // a reversal ("RC"/"RD") cancels the booking it refers to
        $amt = round($amt, 2);
        $name = squash((string)$safe(fn() => $t->getName())); $iban = squash((string)$safe(fn() => $t->getAccountNumber()));
        $purpose = squash((string)($safe(fn() => $t->getMainDescription()) ?: ($safe(fn() => $t->getDescription1()) . ' ' . $safe(fn() => $t->getDescription2()))));
        $type = squash((string)$safe(fn() => $t->getBookingText()));
        $cols = [$name, $iban, $purpose, $type];   // fixed positions: the pattern suggestions of the review compare columns
        // The fingerprint recognises a booking that is fetched again. Two identical bookings on one day stay two entries.
        $base = 'fints|' . $own . '|' . $date . '|' . number_format($amt, 2, '.', '') . '|' . lc(implode('|', $cols));
        $seen[$base] = ($seen[$base] ?? 0) + 1;
        $dv = array_values(array_filter([$name, $purpose], fn($v) => $v !== ''));
        $out[] = ['date' => $date, 'amount' => $amt, 'cols' => $cols, 'descr' => scut(implode(' | ', $dv), 300) ?: ($type ?: 'Bank entry'), 'fp' => sha1($base . '#' . $seen[$base])];
    }
    return $out;
}

/** Marks entries that look like a payment which is already booked (typically from an earlier CSV import of the same account), so they are not booked twice unseen. */
function fintsFlagDuplicates(PDO $pdo, array $entries): array {
    $tok = function (string $s): array {
        $w = preg_split('/[^\p{L}\p{N}]+/u', lc($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($w, fn($x) => mb_strlen($x) >= 3)));
    };
    $st = $pdo->prepare('SELECT pay_date, description, amount FROM payments WHERE pay_date BETWEEN ? AND ? AND ABS(amount - ?) < 0.005');
    foreach ($entries as &$e) {
        $day = new DateTimeImmutable($e['date']);
        $st->execute([$day->modify('-3 days')->format('Y-m-d'), $day->modify('+3 days')->format('Y-m-d'), $e['amount']]);
        $mine = $tok(implode(' ', $e['cols']));
        foreach ($st->fetchAll() as $p) {
            $theirs = $tok((string)$p['description']);
            if ($theirs && count(array_intersect($theirs, $mine)) / count($theirs) >= 0.6) {   // same amount within 3 days and mostly the same words
                $e['note'] = t('Possible duplicate: a payment of %1$s on %2$s is already booked. If it is the same payment, choose “Ignore” and untick “Remember”.', money($p['amount']), dmy($p['pay_date']));
                break;
            }
        }
    }
    unset($e);
    return $entries;
}

/** First day to ask for: the one typed in, else the one worked out from the earlier fetches of this account (see fintsSince()), else the last 30 days. */
function fintsFrom(array $S, string $key): string {
    if (($S['from'] ?? '') !== '') return $S['from'];
    $from = (string)($S['meta'][$key]['from'] ?? '');
    return $from !== '' ? $from : date('Y-m-d', strtotime('-' . FINTS_FIRST_DAYS . ' days'));
}

/** Runs the test or the fetch as far as it goes. Returns the action that needs a TAN, or null when everything is finished. */
function fintsContinue(\Fhp\FinTs $f, array &$S, ?\Fhp\BaseAction $done): ?\Fhp\BaseAction {
    if ($done !== null) fintsAfter($S, $done);
    $fetch = ($S['mode'] ?? 'test') === 'fetch';
    $to = new DateTimeImmutable('today'); $from = $to->modify('-' . FINTS_DAYS . ' days');
    while ($S['stage'] !== 'done') {
        if ($S['stage'] === 'login') { $a = $f->login(); $what = t('Login'); }
        elseif ($S['stage'] === 'accounts') { $a = \Fhp\Action\GetSEPAAccounts::create(); $f->execute($a); $what = t('Account list'); }
        else {
            $x = fintsAccounts($S)[$S['idx']]; $what = t('Bookings of %s', $S['res'][$S['idx']]['iban'] ?: $S['res'][$S['idx']]['number']);
            if ($fetch) { $S['res'][$S['idx']]['from'] = fintsFrom($S, (string)$S['res'][$S['idx']]['key']); $from = new DateTimeImmutable($S['res'][$S['idx']]['from']); }
            $a = \Fhp\Action\GetStatementOfAccount::create($x, $from, $to);
            try { $f->execute($a); }
            catch (\Fhp\Protocol\ServerException $e) {   // one account failing should not stop the others
                [, $m, $hi] = fintsError($e);
                $S['res'][$S['idx']]['err'] = $m . ($hi !== '' ? "\n" . $hi : '');
                if (++$S['idx'] >= count($S['res'])) $S['stage'] = 'done';
                continue;
            }
        }
        if ($a->needsPollingWait() || $a->needsVopConfirmation()) throw new RuntimeException(t('The bank asked for a confirmation this test does not handle (payee verification).'));
        if ($a->needsTan()) { $S['tan'][] = $what; return $a; }
        fintsAfter($S, $a);
    }
    try { $f->close(); } catch (Throwable $e) { /* logging out is not important for a test */ }
    return null;
}

/** Stores what the next page should show and goes there. */
function fintsShow(array $view, ?array $S = null): void {
    if ($S !== null) { fintsKeepLog($S); $view['log'] = $S['log']; $view['mode'] ??= $S['mode'] ?? 'test'; }
    $_SESSION['fints_view'] = $view;
    go('bank', '', '&a=fints_result');
}
/** After an action ran: either the TAN page (state kept for the next request) or the result page. */
function fintsFinish(PDO $pdo, \Fhp\FinTs $f, array $S, ?\Fhp\BaseAction $need, array $conn): void {
    if ($need === null) {
        unset($_SESSION['fints_run']);
        if (($S['mode'] ?? 'test') === 'fetch') fintsStage($pdo, $conn, $S);   // hands the bookings to the bank import and redirects
        if ($S['found']) fintsRemember($pdo, $conn, $S['found']);               // a test also teaches the accounts of the bank
        $bank = ''; try { $bank = (string)$f->getBpd()->getBankName(); } catch (Throwable $e) {}
        $m = null; try { $m = $f->getSelectedTanMode(); } catch (Throwable $e) {}
        fintsShow(['kind' => 'done', 'conn' => $conn['id'], 'name' => $conn['name'], 'bank' => $bank, 'mode' => $m ? $m->getName() : '', 'tan' => $S['tan'], 'res' => $S['res'], 'days' => FINTS_DAYS], $S);
    }
    $m = $f->getSelectedTanMode();
    fintsKeepLog($S);
    $_SESSION['fints_run'] = ['S' => $S, 'persisted' => $f->persist(), 'action' => serialize($need), 'time' => time()];
    $ch = fintsChallenge($need->getTanRequest(), $m);
    fintsShow(['kind' => $ch['decoupled'] ? 'decoupled' : 'tan', 'conn' => $conn['id'], 'name' => $conn['name'], 'what' => end($S['tan']), 'ch' => $ch], $S);
}
/** After a fetch: stores the bookings of every chosen account as an open import and goes to its review (or to the bank import page). Never returns. */
function fintsStage(PDO $pdo, array $conn, array $S): void {
    $id = (int)$conn['id'];
    $stored = $S['found'] ? fintsRemember($pdo, $conn, $S['found']) : fintsStored($conn);
    if (!$S['sel']) {   // first fetch: only the accounts were looked up
        $n = count($S['found']);
        go('bank', $n ? tn($n, 'The bank lists %d account. Tick the ones to import below, then fetch again.', 'The bank lists %d accounts. Tick the ones to import below, then fetch again.', $n) : t('The bank listed no accounts for this user.'), '&a=fints', $n === 0);
    }
    $today = date('Y-m-d'); $msgs = []; $ids = []; $warn = false; $done = [];
    foreach ($S['res'] as $r) {
        $label = (string)($S['meta'][$r['key']]['label'] ?? $conn['name']);
        if ($r['err'] !== '') { $msgs[] = $label . ': ' . $r['err']; $warn = true; continue; }
        $ent = fintsFlagDuplicates($pdo, $r['ent']);
        $res = bankStage($pdo, $ent, [], t('Bank fetch %1$s – %2$s', dmy($r['from']), dmy($today)), $label);
        $done[$r['key']] = ['d' => $today, 'f' => $r['from'], 'imp' => (int)$res['id']];
        if ($res['read'] === 0) { $msgs[] = $label . ': ' . t('no bookings in this period.'); continue; }
        $flagged = 0;
        if ($res['id']) { $q = $pdo->prepare('SELECT COUNT(*) FROM bank_rows WHERE import_id=? AND note IS NOT NULL'); $q->execute([$res['id']]); $flagged = (int)$q->fetchColumn(); }
        $msgs[] = $label . ': ' . t('%1$s fetched, %2$d new', plural($res['read'], 'booking', 'bookings'), $res['new']) . ($res['known'] ? ', ' . t('%d already known (skipped)', $res['known']) : '') . '.'
                . ($flagged ? ' ' . tn($flagged, '%d looks like a payment that is already booked and waits for your decision.', '%d look like payments that are already booked and wait for your decision.', $flagged) : '');
        if ($res['id']) $ids[] = $res['id'];
    }
    foreach ($stored as &$a) if (isset($done[$a['key']])) {   // the next fetch continues from here (minus a few days of overlap), unless this one is undone
        $a['hist'] = array_slice(array_merge(fintsHistory($a), [$done[$a['key']]]), -FINTS_HIST);
        $a['last'] = $today;                                  // still kept for older versions of the script
    }
    unset($a);
    fintsSaveStored($pdo, $id, $stored);
    go('bank', implode("\n", $msgs), count($ids) === 1 ? '&a=review&imp=' . $ids[0] : '', $warn);
}

function fintsFail(Throwable $e, array $conn, array $S = []): void {
    unset($_SESSION['fints_run']);
    [$head, $msg, $hint] = fintsError($e, $conn);
    fintsShow(['kind' => 'error', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'head' => $head, 'msg' => $msg, 'hint' => $hint, 'cls' => get_class($e)], $S + ['log' => []]);
}

/* ====================================================================== POST */

function fintsPost(PDO $pdo, string $a): void {
    ob_start();                                          // stray library notices must not break the redirects below
    error_reporting(error_reporting() & ~E_DEPRECATED);
    $id = (int)($_GET['id'] ?? 0);
    $back = '&a=fints';
    switch ($a) {
    case 'fints_save':
        $code = (string)($_POST['bank_code'] ?? ''); $blz = fintsBlzOf($code);     // an IBAN is accepted instead of the bank code
        $v = ['name' => trim((string)($_POST['name'] ?? '')), 'bank_code' => $blz !== '' ? $blz : preg_replace('/\s+/', '', $code),
              'url' => trim((string)($_POST['url'] ?? '')), 'user_id' => trim((string)($_POST['user_id'] ?? ''))];
        $why = '';
        if ($v['name'] === '') $why = t('Enter a name for this connection.');
        elseif (!preg_match('/^\d{8}$/', $v['bank_code'])) $why = t('The bank code has 8 digits.');
        if ($why === '' && $v['url'] === '') {                                      // the address was left empty: look it up by the bank code
            $v['url'] = fintsUrlForBlz($pdo, $v['bank_code']);
            if ($v['url'] === '') $why = fintsBanksInfo($pdo)['n'] > 0 ? t('The bank list has no FinTS address for bank code %s. Enter the address yourself.', $v['bank_code']) : t('Enter the FinTS address of your bank.');
        }
        if ($why === '' && !preg_match('~^https://\S+$~i', $v['url'])) $why = t('The FinTS address must start with https://');
        if ($why === '' && $v['user_id'] === '') $why = t('Enter the user ID of your online banking.');
        if ($why) go('bank', $why, '&a=fints_edit&id=' . $id, true);
        if ($id && fintsConn($pdo, $id)) $pdo->prepare('UPDATE fints_conn SET name=?, bank_code=?, url=?, user_id=? WHERE id=?')->execute([...array_values($v), $id]);
        else $pdo->prepare('INSERT INTO fints_conn(name, bank_code, url, user_id) VALUES (?,?,?,?)')->execute(array_values($v));
        go('bank', t('Connection saved.'), $back);
    case 'fints_banks':       // load the bank list from a file
        $f = $_FILES['file'] ?? null;
        if (!$f || (int)$f['error'] === UPLOAD_ERR_NO_FILE) go('bank', t('Choose the bank list file first.'), $back, true);
        if (in_array((int)$f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int)$f['size'] > FINTS_BANKFILE) go('bank', t('The file is too large for a bank list.'), $back, true);
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) go('bank', t('The file could not be uploaded.'), $back, true);
        $err = fintsBanksLoad($pdo, (string)file_get_contents($f['tmp_name']), basename((string)$f['name']));
        if ($err !== '') go('bank', $err, $back, true);
        go('bank', t('Bank list loaded: %d banks.', fintsBanksInfo($pdo)['n']), $back);
    case 'fints_delete':
        $pdo->prepare('DELETE FROM fints_conn WHERE id=?')->execute([$id]);
        go('bank', t('Connection deleted.'), $back);
    case 'fints_reset':
        $pdo->prepare('UPDATE fints_conn SET tan_mode=NULL, tan_medium=NULL, tan_name=NULL WHERE id=?')->execute([$id]);
        go('bank', t('The TAN method is chosen again at the next test.'), $back);
    case 'fints_ping':
        $c = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
        if ($why = fintsReady()) go('bank', $why, $back, true);
        go('bank', ...fintsPing($c['url']));
    case 'fints_cancel':
        $fm = ($_SESSION['fints_run']['mode'] ?? $_SESSION['fints_view']['mode'] ?? 'test') === 'fetch';
        unset($_SESSION['fints_run'], $_SESSION['fints_view']);
        go('bank', $fm ? t('Fetch cancelled.') : t('Test cancelled.'), $fm ? '' : $back);
    case 'fints_accounts':   // which accounts of this bank are imported, and how they are labelled (the label becomes the "Source" of the payments)
        $c = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
        $on = array_map('strval', (array)($_POST['on'] ?? [])); $labels = (array)($_POST['label'] ?? []);
        $acc = fintsStored($c);
        foreach ($acc as &$x) {
            $x['on'] = in_array($x['key'], $on, true);
            $l = trim((string)($labels[$x['key']] ?? '')); if ($l !== '') $x['label'] = mb_substr($l, 0, 60);
        }
        unset($x);
        fintsSaveStored($pdo, $id, $acc);
        go('bank', t('Accounts saved.'), $back);
    case 'fints_run': fintsRun($pdo, $id);
    case 'fints_fetch': fintsRun($pdo, $id, 'fetch');
    case 'fints_tan': case 'fints_confirm': fintsTan($pdo, $a === 'fints_confirm');
    }
}

/** Is the server reachable, and does PHP trust its certificate? (No login, no PIN.) Returns the arguments for go(). */
function fintsPing(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => base64_encode('ping'), CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => ['Content-Type: text/plain'], CURLOPT_USERAGENT => APP_NAME]);
    curl_exec($ch); $no = curl_errno($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($no === 0) return [t('The server answered (HTTP status %d) and its certificate is trusted. The address is reachable.', $code), '&a=fints', false];
    $e = new \Fhp\CurlException('Failed sending to ' . $url . ': ' . $err, null, $no, ['errno' => $no], $err);
    [$head, $msg, $hint] = fintsError($e);
    return [$head . ($hint !== '' ? "\n" . $hint : '') . "\n" . $msg, '&a=fints', true];
}

/** $mode 'test': log in, list the accounts, show the last bookings. 'fetch': store the new bookings of the chosen accounts as an import. */
function fintsRun(PDO $pdo, int $id, string $mode = 'test'): void {
    $fetch = $mode === 'fetch';
    $back = $fetch ? '' : '&a=fints';   // a fetch starts on the bank import page, so its problems are shown there
    $conn = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
    if ($why = fintsReady()) go('bank', $why, $back, true);
    if (fintsProduct($pdo) === '') go('bank', fintsNoProduct(), $back, true);
    $pin = (string)($_POST['pin'] ?? '');
    if ($pin === '') go('bank', t('Enter your bank PIN.'), $back, true);
    $S = ['conn' => $id, 'stage' => 'login', 'idx' => 0, 'acc' => '', 'res' => [], 'tan' => [], 'log' => [], 'mode' => $mode, 'found' => [], 'sel' => [], 'meta' => [], 'from' => ''];
    if ($fetch) {
        if ($conn['tan_mode'] === null) go('bank', t('Run the test for this connection first. It also chooses the TAN method.'), '&a=fints', true);
        $from = trim((string)($_POST['from'] ?? ''));
        if ($from !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $from);
            if (!$d || $d->format('Y-m-d') !== $from || $from > date('Y-m-d')) go('bank', t('Enter a valid start date that is not in the future, or leave it empty.'), $back, true);
            $S['from'] = $from;
        }
        foreach (fintsStored($conn) as $a) if (!empty($a['on'])) { $S['sel'][] = $a['key']; $S['meta'][$a['key']] = ['label' => $a['label'], 'from' => fintsSince($pdo, $a)['from']]; }
    }
    unset($_SESSION['fints_run'], $_SESSION['fints_view']);
    set_time_limit(240);
    try {
        $f = fintsNew($pdo, $conn, $pin, null);
        if ($conn['tan_mode'] === null) {                // first time: the user chooses the TAN method (and device)
            $modes = $f->getTanModes();
            if (!$modes) throw new RuntimeException(t('The bank did not offer any TAN method.'));
            $mode = trim((string)($_POST['tan_mode'] ?? ''));
            if ($mode === '' || !isset($modes[(int)$mode])) {
                fintsShow(['kind' => 'modes', 'conn' => $id, 'name' => $conn['name'], 'modes' => array_values(array_map(fn($m) => ['id' => $m->getId(), 'name' => $m->getName(), 'dec' => $m->isDecoupled()], $modes))], $S);
            }
            $m = $modes[(int)$mode]; $medium = null;
            if ($m->needsTanMedium()) {
                $medium = trim((string)($_POST['tan_medium'] ?? ''));
                if ($medium === '') {
                    $media = $f->getTanMedia($m);
                    if (!$media) throw new RuntimeException(t('The bank did not offer any device for this TAN method.'));
                    fintsShow(['kind' => 'media', 'conn' => $id, 'name' => $conn['name'], 'mode' => $m->getId(), 'mname' => $m->getName(), 'media' => array_values(array_map(fn($x) => $x->getName(), $media))], $S);
                }
            }
            $pdo->prepare('UPDATE fints_conn SET tan_mode=?, tan_medium=?, tan_name=? WHERE id=?')->execute([$m->getId(), $medium, $m->getName(), $id]);
            $conn['tan_mode'] = $m->getId(); $conn['tan_medium'] = $medium;
            $f->selectTanMode($m->getId(), $medium);
        }
        $need = fintsContinue($f, $S, null);
        fintsFinish($pdo, $f, $S, $need, $conn);
    } catch (Throwable $e) { fintsFail($e, $conn, $S); }
}

function fintsTan(PDO $pdo, bool $decoupled): void {
    $run = $_SESSION['fints_run'] ?? null;
    if (!$run || time() - $run['time'] > FINTS_WAIT) { unset($_SESSION['fints_run']); go('bank', t('Nothing is waiting for a TAN any more. Start again.'), '&a=fints', true); }
    $conn = fintsConn($pdo, (int)$run['S']['conn']) ?: go('bank', t('Record not found.'), '&a=fints', true);
    if ($why = fintsReady()) go('bank', $why, '&a=fints', true);
    $pin = (string)($_POST['pin'] ?? ''); $tan = trim((string)($_POST['tan'] ?? ''));
    if ($pin === '' || (!$decoupled && $tan === '')) go('bank', $decoupled ? t('Enter your bank PIN.') : t('Enter your bank PIN and the TAN.'), '&a=fints_result', true);
    $S = $run['S']; unset($_SESSION['fints_run']);       // a stored state may be used only once
    set_time_limit(240);
    try {
        $f = fintsNew($pdo, $conn, $pin, $run['persisted']);
        $act = unserialize($run['action']);
        if ($decoupled) {
            if (!$f->checkDecoupledSubmission($act)) {   // not confirmed yet: keep waiting
                $_SESSION['fints_run'] = ['S' => $S, 'persisted' => $f->persist(), 'action' => serialize($act), 'time' => $run['time']];
                $v = $_SESSION['fints_view'] ?? []; $v['wait'] = true; fintsShow($v, $S);
            }
        } else $f->submitTan($act, $tan);
        $need = fintsContinue($f, $S, $act);
        fintsFinish($pdo, $f, $S, $need, $conn);
    } catch (Throwable $e) { fintsFail($e, $conn, $S); }
}

/* ====================================================================== pages (GET) */

function fintsPage(PDO $pdo, string $a): void {
    error_reporting(error_reporting() & ~E_DEPRECATED);
    if ($a === 'fints_edit') fintsForm($pdo, (int)($_GET['id'] ?? 0));
    elseif ($a === 'fints_result') fintsResult($pdo);
    else fintsOverview($pdo);
}

function fintsOverview(PDO $pdo): void {
    $why = fintsReady();
    if ($why === '' && fintsProduct($pdo) === '') $why = fintsNoProduct();
    echo '<div class="bar"><h1>' . h(t('Bank connection (FinTS)')) . '</h1><a class="btn" href="?p=bank">' . h(t('Back to the bank import')) . '</a></div>'
       . '<p class="note">' . h(t('Set up the connection to your bank here and test it. The test only logs in, lists the accounts and shows the last %d days of bookings; nothing is imported. The bookings are fetched on the Bank import page. Your bank PIN is never stored: you type it for every test or fetch.', FINTS_DAYS)) . '</p>';
    if ($why !== '') echo '<div class="errs">' . h($why) . '</div>';

    $bi = fintsBanksInfo($pdo);
    if ($bi['n'] === 0) echo fintsBankListCard($bi);     // without the list the address must be typed in: say so first
    $conns = fintsConns($pdo);
    echo '<div class="bar"><h2 style="margin:0">' . h(t('Connections')) . '</h2><a class="btn primary" href="?p=bank&amp;a=fints_edit">' . h(t('Add connection')) . '</a></div>';
    if (!$conns) { echo '<p class="empty">' . h(t('No connection yet. Add one for each bank.')) . '</p>'; return; }
    foreach ($conns as $c) {
        $i = (int)$c['id'];
        $tan = $c['tan_mode'] === null ? '<span class="mute">' . h(t('not chosen yet')) . '</span>'
             : h((($c['tan_name'] ?? '') !== '' ? $c['tan_name'] : t('Method %s', $c['tan_mode'])) . (($c['tan_medium'] ?? '') !== '' ? ' · ' . $c['tan_medium'] : ''))
               . ' <form method="post" class="inline" action="?p=bank&amp;a=fints_reset&amp;id=' . $i . '">' . csrf() . '<button class="link">' . h(t('change')) . '</button></form>';
        echo '<div class="card"><h3 style="margin:0">' . h($c['name']) . '</h3><p class="mute wrap" style="margin:.1rem 0 .5rem;font-size:.85rem">' . h($c['url']) . '</p>'
           . '<div style="margin:0 0 .75rem">' . h(t('Bank code')) . ' <b>' . h($c['bank_code']) . '</b> · ' . h(t('User ID')) . ' <b>' . h($c['user_id']) . '</b> · ' . h(t('TAN method')) . ': ' . $tan . '</div>'
           . fintsAccountsForm($c)
           . '<form method="post" class="inline" action="?p=bank&amp;a=fints_run&amp;id=' . $i . '">' . csrf()
           . '<input class="inp" type="password" name="pin" required autocomplete="current-password" placeholder="' . h(t('Bank PIN')) . '" style="width:9rem"> '
           . '<button class="primary">' . h(t('Test')) . '</button></form>'
           . '<div style="margin:.75rem 0 0"><form method="post" class="inline" action="?p=bank&amp;a=fints_ping&amp;id=' . $i . '">' . csrf() . '<button class="link">' . h(t('Check address')) . '</button></form> '
           . '<a href="?p=bank&amp;a=fints_edit&amp;id=' . $i . '" style="margin-left:.75rem">' . h(t('Edit')) . '</a>'
           . '<form method="post" class="inline" style="margin-left:.75rem" action="?p=bank&amp;a=fints_delete&amp;id=' . $i . '" onsubmit="return confirm(' . jsq(t('Delete this connection?')) . ')">' . csrf() . '<button class="link danger">' . h(t('Delete')) . '</button></form></div></div>';
    }
    echo '<p class="note">' . h(t('“Check address” only tests whether this computer can reach the bank server and trusts its certificate. No PIN is needed for that.')) . '</p>';
    if ($bi['n'] > 0) echo fintsBankListCard($bi);
}

/** The card for the bank list: what it is for, how many banks it holds, and the upload. */
function fintsBankListCard(array $bi): string {
    $o = '<div class="card"><h3>' . h(t('Bank list')) . '</h3>';
    $o .= $bi['n'] > 0
        ? '<p style="margin:0 0 .5rem">' . h(t('%1$d banks with a FinTS address, loaded on %2$s.', $bi['n'], $bi['date'] !== '' ? dmy($bi['date']) : '–')) . ($bi['file'] !== '' ? ' <span class="mute">(' . h($bi['file']) . ')</span>' : '') . '</p>'
        : '<p style="margin:0 0 .5rem">' . h(t('No bank list loaded yet. Without it you have to enter the FinTS address of your bank yourself.')) . '</p>';
    return $o . '<p class="note" style="margin:0 0 .75rem">' . h(t('With a bank list, Tenantry finds the FinTS address of your bank from its name, bank code or your IBAN. The official FinTS bank list of Die Deutsche Kreditwirtschaft is only handed out to registered FinTS products (like yours), so it is not part of Tenantry: download it once and load it here. A CSV or JSON file with bank code, name and PIN/TAN address is read.')) . '</p>'
        . '<form method="post" class="inline" enctype="multipart/form-data" action="?p=bank&amp;a=fints_banks">' . csrf()
        . '<input type="file" name="file" accept=".csv,.txt,.json" required aria-label="' . h(t('Bank list file')) . '"> '
        . '<button class="' . ($bi['n'] > 0 ? '' : 'primary') . '">' . h($bi['n'] > 0 ? t('Replace bank list') : t('Load bank list')) . '</button></form></div>';
}

/** Which accounts of this connection are imported, with the label that becomes the "Source" of their payments. */
function fintsAccountsForm(array $c): string {
    $acc = fintsStored($c);
    if (!$acc) return '<p class="note" style="margin:0 0 .75rem">' . h(t('After a test or a fetch, the accounts of this bank are listed here. Tick the ones whose bookings should be imported.')) . '</p>';
    $o = '<form method="post" action="?p=bank&amp;a=fints_accounts&amp;id=' . (int)$c['id'] . '" style="margin:0 0 .9rem">' . csrf()
       . '<div style="font-weight:600;margin:0 0 .25rem">' . h(t('Accounts to import')) . '</div>';
    foreach ($acc as $a) {
        $o .= '<div style="display:flex;flex-wrap:wrap;gap:.35rem 1rem;align-items:center;margin:.35rem 0">'
            . '<label style="flex:1 1 15rem;min-width:0;word-break:break-word"><input type="checkbox" name="on[]" value="' . h($a['key']) . '"' . (!empty($a['on']) ? ' checked' : '') . '> '
            . h(trim(chunk_split((string)$a['key'], 4, ' '))) . ($a['name'] !== '' ? ' <span class="mute">· ' . h($a['name']) . '</span>' : '') . '</label>'
            . '<input class="inp" name="label[' . h($a['key']) . ']" value="' . h($a['label']) . '" maxlength="60" aria-label="' . h(t('Source label')) . '" style="flex:1 1 11rem;min-width:0"></div>';
    }
    return $o . '<button>' . h(t('Save accounts')) . '</button> <span class="mute" style="font-size:.9rem">' . h(t('The label becomes the “Source” of the payments.')) . '</span></form>';
}

/**
 * The "Fetch from your bank" card of the bank import page. Returns false (and shows nothing) when there is no bank connection yet.
 * Each connection has its own button; the PIN is typed here and not stored.
 */
function fintsFetchCard(PDO $pdo): bool {
    $conns = fintsConns($pdo);
    if (!$conns) return false;
    echo '<div class="card"><h3>' . h(t('Fetch from your bank')) . '</h3>';
    if (($why = fintsReady()) !== '') { echo '<p class="flag" style="margin:0">' . h($why) . '</p></div>'; return true; }
    if (fintsProduct($pdo) === '') { echo '<p class="flag" style="margin:0">' . h(fintsNoProduct()) . '</p></div>'; return true; }
    $first = true;
    foreach ($conns as $c) {
        $i = (int)$c['id']; $acc = fintsStored($c); $on = array_values(array_filter($acc, fn($a) => !empty($a['on'])));
        $last = $on ? max(array_map(fn($a) => fintsSince($pdo, $a)['last'], $on)) : '';   // the last completed fetch: undone ones do not count
        echo '<div style="padding:.7rem 0 .2rem;' . ($first ? '' : 'border-top:1px solid var(--line);margin-top:.5rem') . '"><b>' . h($c['name']) . '</b>';
        $first = false;
        if ($c['tan_mode'] === null) {
            echo '<p class="mute" style="margin:.25rem 0 .5rem;font-size:.9rem">' . h(t('Run the test for this connection first. It also chooses the TAN method.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Bank connection (FinTS)')) . '</a></p></div>';
            continue;
        }
        if ($acc && !$on) {
            echo '<p class="mute" style="margin:.25rem 0 .5rem;font-size:.9rem">' . h(t('No account chosen yet. Tick the accounts to import on the connection page.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Bank connection (FinTS)')) . '</a></p></div>';
            continue;
        }
        echo '<div class="mute" style="margin:.1rem 0 .5rem;font-size:.9rem">'
           . ($on ? h(implode(' · ', array_map(fn($a) => $a['label'], $on))) . ' — ' . h($last !== '' ? t('last fetch: %s', dmy($last)) : t('not fetched yet')) : h(t('The accounts of this bank are looked up first, then you choose which ones to import.'))) . '</div>'
           . '<form method="post" action="?p=bank&amp;a=fints_fetch&amp;id=' . $i . '">' . csrf()
           . '<input class="inp" type="password" name="pin" required autocomplete="current-password" placeholder="' . h(t('Bank PIN')) . '" style="width:9rem"> '
           . '<button class="primary">' . h($on ? t('Fetch new bookings') : t('Look up accounts')) . '</button>'
           . ($on ? '<details style="margin:.5rem 0 0"><summary style="font-weight:400">' . h(t('Options')) . '</summary>'
               . '<label style="display:block;margin:.4rem 0 .2rem"><span class="mute" style="font-size:.9rem">' . h(t('Start date (optional)')) . '</span><br><input class="inp" type="date" name="from" max="' . date('Y-m-d') . '"></label>'
               . '<span class="mute" style="font-size:.9rem">' . h(t('Left empty, it fetches everything since the last fetch (with %d days of overlap), the first time the last %d days. Bookings that are already known are skipped.', FINTS_OVERLAP, FINTS_FIRST_DAYS)) . '</span></details>' : '')
           . '</form></div>';
    }
    echo '<p class="note" style="margin:.5rem 0 0">' . h(t('Your bank PIN is not stored. The bookings are only fetched for checking: nothing is booked until you click “Book” in the next step.')) . '</p></div>';
    return true;
}

function fintsForm(PDO $pdo, int $id): void {
    $c = $id ? fintsConn($pdo, $id) : null;
    if ($id && !$c) { echo '<p class="empty">' . h(t('Record not found.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Back')) . '</a></p>'; return; }
    $c ??= ['name' => '', 'bank_code' => '', 'url' => '', 'user_id' => ''];
    $list = fintsBanksInfo($pdo)['n'] > 0;
    echo '<div class="bar"><h1>' . h($id ? t('Edit connection') : t('Add connection')) . '</h1></div>'
       . '<style>.fres{border:1px solid var(--line);border-radius:4px;background:var(--panel);max-height:19rem;overflow:auto;margin-top:-.5rem}'
       . '.fres button{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid var(--line);background:none;color:var(--ink);font:inherit;padding:.55rem .7rem;cursor:pointer}'
       . '.fres button:last-child{border-bottom:0}.fres button:hover,.fres button:focus,.fres button.on{background:var(--bg)}.fres small{display:block;color:var(--mute);word-break:break-all}</style>'
       . '<form method="post" class="form" action="?p=bank&amp;a=fints_save&amp;id=' . $id . '">' . csrf();
    if ($list) {
        echo '<label class="wide"><span>' . h(t('Find your bank')) . '</span><input id="fsearch" type="search" autocomplete="off" placeholder="' . h(t('Bank name, bank code or IBAN')) . '" aria-controls="fres" aria-describedby="fstat"></label>'
           . '<div class="wide"><div id="fres" class="fres" role="listbox" hidden></div><p id="fstat" class="note" style="margin:.25rem 0 0" role="status" aria-live="polite">' . h(t('Tip: your IBAN gives the right bank code and the address in one step.')) . '</p></div>';
    } else {
        echo '<label class="wide"><span>' . h(t('Bank (fills in the fields below)')) . '</span><select id="fpre"><option value="">' . h(t('Other bank')) . '</option>';
        foreach (FINTS_PRESETS as $k => $p) echo '<option value="' . h($k) . '">' . h($p[0]) . '</option>';
        echo '</select></label><p class="note wide" style="margin:0">' . h(t('No bank list is loaded, so the address has to be entered by hand.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Load a bank list')) . '</a></p>';
    }
    echo '<label class="wide"><span>' . h(t('Name of this connection (later used as the “Source” of the payments)')) . '</span><input name="name" id="fname" value="' . h($c['name']) . '" required maxlength="60"></label>'
       . '<label><span>' . h(t('Bank code (BLZ)')) . '</span><input name="bank_code" id="fblz" value="' . h($c['bank_code']) . '" required inputmode="numeric" maxlength="8" pattern="\d{8}"></label>'
       . '<label><span>' . h(t('User ID')) . '</span><input name="user_id" value="' . h($c['user_id']) . '" required autocomplete="off"></label>'
       . '<label class="wide"><span>' . h(t('FinTS address (URL)')) . '</span><input name="url" id="furl" value="' . h($c['url']) . '"' . ($list ? '' : ' required') . ' type="url" placeholder="' . h($list ? t('filled in from the bank list') : 'https://') . '"></label>'
       . '<p class="note wide" style="margin:0">' . h(t('User ID: the login name of your online banking. Depending on the bank it is called login name, VR-NetKey, participant number, direct banking number or similar. Bank code: the digits 5 to 12 of your IBAN.')) . ' ' . h(t('Many banks only allow FinTS after you have requested it in your online banking, and need a day or two to activate it.')) . '</p>'
       . '<div class="btns"><button class="primary">' . h(t('Save')) . '</button><a class="btn" href="?p=bank&amp;a=fints">' . h(t('Cancel')) . '</a></div></form>';
    if (!$list) {
        echo '<script>(function(){var P=' . json_encode(FINTS_PRESETS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ',s=document.getElementById("fpre");'
           . 's.addEventListener("change",function(){var p=P[s.value];if(!p)return;var n=document.getElementById("fname");if(!n.value)n.value=p[0];'
           . 'if(p[1])document.getElementById("fblz").value=p[1];document.getElementById("furl").value=p[2];});})();</script>';
        return;
    }
    $tx = json_encode(['none' => t('No bank found. Check the spelling, or enter the bank code and the address yourself.'), 'found' => t('Found: %1$s (bank code %2$s). The address was filled in.'),
                       'pick' => t('Choose your bank from the list. Your IBAN gives the exact bank code.'), 'noaddr' => t('The bank list has no FinTS address for this bank code. Enter the address yourself.'),
                       'tip' => t('Tip: your IBAN gives the right bank code and the address in one step.'), 'fail' => t('The search is not available right now. Enter the bank code and the address yourself.')],
                      JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    echo <<<JS
<script>(function(){
var T=$tx,q=document.getElementById("fsearch"),res=document.getElementById("fres"),st=document.getElementById("fstat"),
    nm=document.getElementById("fname"),blz=document.getElementById("fblz"),url=document.getElementById("furl"),timer=0,seq=0,auto="";
function say(t){st.textContent=t}
function esc(s){var d=document.createElement("div");d.textContent=s;return d.innerHTML}
function fill(r,msg){
  if(!nm.value||nm.value===auto){nm.value=r.name;auto=r.name}
  blz.value=r.blz;url.value=r.url;res.hidden=true;res.innerHTML="";
  say(msg||T.found.replace("%1\$s",r.name).replace("%2\$s",r.blz));
}
function show(rows,exact){
  res.innerHTML="";
  rows.forEach(function(r){var b=document.createElement("button");b.type="button";b.setAttribute("role","option");
    b.innerHTML=esc(r.name)+(r.city?" · "+esc(r.city):"")+" · "+esc(r.blz)+"<small>"+esc(r.url)+"</small>";
    b.addEventListener("click",function(){fill(r)});res.appendChild(b)});
  res.hidden=!rows.length;
}
function ask(term,done){
  var n=++seq;
  fetch("?p=bank&a=fints_find&q="+encodeURIComponent(term),{credentials:"same-origin",headers:{Accept:"application/json"}})
    .then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(j){if(n===seq)done(j)}).catch(function(){if(n===seq)say(T.fail)});
}
q.addEventListener("input",function(){
  clearTimeout(timer);var v=q.value.trim();
  if(v.length<2){res.hidden=true;res.innerHTML="";say(T.tip);return}
  timer=setTimeout(function(){ask(v,function(j){
    if(!j.rows.length){show([]);say(T.none);return}
    var urls={};j.rows.forEach(function(r){urls[r.blz+" "+r.url]=1});
    if(j.exact&&Object.keys(urls).length===1){fill(j.rows[0]);return}      // an IBAN or a full bank code names one bank
    show(j.rows);say(T.pick);
  })},220);
});
q.addEventListener("keydown",function(e){
  if(e.key==="Enter"){e.preventDefault();var b=res.querySelector("button");if(b&&!res.hidden)b.click()}
  if(e.key==="ArrowDown"){var b=res.querySelector("button");if(b){e.preventDefault();b.focus()}}
});
res.addEventListener("keydown",function(e){
  var b=document.activeElement;
  if(e.key==="ArrowDown"&&b.nextElementSibling){e.preventDefault();b.nextElementSibling.focus()}
  if(e.key==="ArrowUp"){e.preventDefault();(b.previousElementSibling||q).focus()}
  if(e.key==="Escape"){res.hidden=true;q.focus()}
});
blz.addEventListener("input",function(){                                    // a typed bank code fills the address when there is none
  var v=blz.value.replace(/\s+/g,"");if(!/^\d{8}$/.test(v)||url.value)return;
  ask(v,function(j){var u={};j.rows.forEach(function(r){u[r.url]=1});
    if(j.rows.length&&Object.keys(u).length===1){url.value=j.rows[0].url;if(!nm.value){nm.value=j.rows[0].name;auto=nm.value}say(T.found.replace("%1\$s",j.rows[0].name).replace("%2\$s",v))}
    else say(T.noaddr)});
});
})();</script>
JS;
}

function fintsPinField(): string {
    return '<label class="wide"><span>' . h(t('Bank PIN (not stored)')) . '</span><input type="password" name="pin" required autocomplete="current-password"></label>';
}
function fintsLogBox(array $log): string {
    if (!$log) return '';
    return '<details><summary>' . h(t('Technical log')) . '</summary><p class="note">' . h(t('This is what was exchanged with the bank. The PIN and the user ID are masked, but it can contain your name and account numbers. Check it before you share it.')) . '</p>'
         . '<pre class="log">' . h(implode("\n", $log)) . '</pre></details>';
}

function fintsResult(PDO $pdo): void {
    $v = $_SESSION['fints_view'] ?? null;
    if (!$v) { echo '<p class="empty">' . h(t('Nothing to show.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Back to the connections')) . '</a></p>'; return; }
    $i = (int)($v['conn'] ?? 0); $k = $v['kind']; $act = '?p=bank&amp;a=fints_run&amp;id=' . $i;
    $fm = ($v['mode'] ?? 'test') === 'fetch';
    $cancel = '<form method="post" class="inline" action="?p=bank&amp;a=fints_cancel">' . csrf() . '<button>' . h(t('Cancel')) . '</button></form>';
    echo '<div class="bar"><h1>' . h($fm ? t('Fetch: %s', (string)($v['name'] ?? '')) : t('Test: %s', (string)($v['name'] ?? ''))) . '</h1><a class="btn" href="' . ($fm ? '?p=bank' : '?p=bank&amp;a=fints') . '">' . h($fm ? t('Back to Bank import') : t('Back to the connections')) . '</a></div>';
    if ($k === 'error') {
        echo '<div class="errs"><b>' . h($v['head']) . '</b>'
           . ($v['hint'] !== '' ? '<p style="margin:.5rem 0 0">' . nl2br(h($v['hint'])) . '</p>' : '')
           . ($v['msg'] !== '' ? '<p style="margin:.75rem 0 0;font-size:.9rem"><b>' . h(t('Details')) . '</b><br>' . nl2br(h($v['msg'])) . '</p>' : '') . '</div>'
           . '<p class="mute" style="font-size:.9rem">' . h($v['cls']) . '</p>';
    } elseif ($k === 'modes' || $k === 'media') {
        echo '<form method="post" class="form" action="' . $act . '">' . csrf();
        if ($k === 'modes') {
            echo '<p class="wide" style="margin:0">' . h(t('Choose how you confirm logins at this bank (the method you use in your bank’s app or with your reader).')) . '</p>';
            foreach ($v['modes'] as $m)
                echo '<label class="inline wide"><input type="radio" name="tan_mode" value="' . (int)$m['id'] . '" required> ' . h($m['name']) . ($m['dec'] ? ' <span class="mute">' . h(t('(confirm in an app)')) . '</span>' : '') . '</label>';
        } else {
            echo '<input type="hidden" name="tan_mode" value="' . (int)$v['mode'] . '"><p class="wide" style="margin:0">' . h(t('Method “%s”: choose the device that receives the TAN.', $v['mname'])) . '</p>'
               . '<label class="wide"><span>' . h(t('Device')) . '</span><select name="tan_medium" required>';
            foreach ($v['media'] as $m) echo '<option>' . h($m) . '</option>';
            echo '</select></label>';
        }
        echo fintsPinField() . '<div class="btns"><button class="primary">' . h(t('Continue')) . '</button></div></form><div style="margin-top:.75rem">' . $cancel . '</div>';
    } elseif ($k === 'tan' || $k === 'decoupled') {
        $ch = $v['ch'];
        echo '<div class="card"><h3>' . h($k === 'tan' ? t('The bank asks for a TAN') : t('The bank asks you to confirm in your app')) . ' <span class="mute" style="font-weight:400">(' . h($v['what']) . ')</span></h3>'
           . ($ch['text'] !== '' ? '<p>' . nl2br(h($ch['text'])) . '</p>' : '')
           . ($ch['medium'] !== '' ? '<p class="mute">' . h(t('Device: %s', $ch['medium'])) . '</p>' : '')
           . ($ch['img'] !== '' ? '<p><img class="tanimg" alt="' . h(t('TAN picture')) . '" src="' . h($ch['img']) . '"></p>' : '')
           . ($ch['svg'] !== '' ? '<p>' . $ch['svg'] . '</p>' : '') . '</div>';
        if (!empty($v['wait'])) echo '<div class="errs">' . h(t('Not confirmed yet. Confirm in your app, then try again.')) . '</div>';
        echo '<form method="post" class="form" action="?p=bank&amp;a=' . ($k === 'tan' ? 'fints_tan' : 'fints_confirm') . '">' . csrf() . fintsPinField();
        if ($k === 'tan') echo '<label class="wide"><span>' . h($ch['label'] !== '' ? $ch['label'] : t('TAN')) . '</span><input name="tan" required autocomplete="one-time-code" autofocus'
            . ($ch['len'] > 0 ? ' maxlength="' . (int)$ch['len'] . '"' : '') . ($ch['numeric'] ? ' inputmode="numeric"' : '') . '></label>';
        echo '<div class="btns"><button class="primary">' . h($k === 'tan' ? t('Send TAN') : t('I have confirmed')) . '</button></div></form><div style="margin-top:.75rem">' . $cancel . '</div>';
    } elseif ($k === 'done') {
        echo '<div class="flash"><b>' . h(t('The connection works.')) . '</b> ' . h($v['bank'] !== '' ? $v['bank'] . ' · ' : '') . h($v['mode'] !== '' ? t('TAN method: %s', $v['mode']) : '') . '</div>'
           . '<p>' . ($v['tan'] ? h(t('A TAN or confirmation was asked for: %s.', implode(', ', $v['tan']))) : h(t('No TAN was asked for in this test.'))) . '</p>';
        if (!$v['res']) echo '<p class="empty">' . h(t('The bank listed no accounts for this user.')) . '</p>';
        foreach ($v['res'] as $r) {
            echo '<div class="card"><h3>' . h($r['iban'] !== '' ? $r['iban'] : $r['number']) . ' <span class="mute" style="font-weight:400">' . h(trim($r['name'] . ($r['bic'] !== '' ? ' · ' . $r['bic'] : ''))) . '</span></h3>';
            if ($r['err'] !== '') { echo '<p class="flag">' . nl2br(h($r['err'])) . '</p></div>'; continue; }
            echo '<p>' . h(tn($r['n'], '%d booking in the last %d days', '%d bookings in the last %d days', $r['n'], $v['days']))
               . ($r['n'] ? ' · ' . h(t('received %1$s, paid %2$s', money($r['in']), money(-$r['out']))) : '') . '</p>';
            if ($r['rows']) {
                echo '<div class="scroll"><table><thead><tr><th>' . h(t('Date')) . '</th><th class="num">' . h(t('Amount')) . '</th><th>' . h(t('Name')) . '</th><th>' . h(t('Description')) . '</th></tr></thead><tbody>';
                foreach ($r['rows'] as $x)
                    echo '<tr><td>' . h(dmy($x['d'])) . '</td><td class="num">' . h(money($x['a'])) . ($x['s'] ? ' <small class="flag">' . h(t('reversal')) . '</small>' : '') . '</td><td class="wrap">' . h($x['n']) . '</td><td class="wrap">' . h($x['p']) . '</td></tr>';
                echo '</tbody></table></div>';
                if ($r['n'] > count($r['rows'])) echo '<p class="note" style="margin-bottom:0">' . h(t('The newest %d are shown.', count($r['rows']))) . '</p>';
            }
            echo '</div>';
        }
        echo '<p class="note">' . h(t('This was only a test: nothing was imported. If the bookings above look right, choose the accounts to import above and fetch them on the Bank import page.')) . '</p>';
    }
    echo fintsLogBox($v['log'] ?? []);
}
