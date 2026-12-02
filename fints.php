<?php
// Bank connection through FinTS/HBCI: connection settings, a test page, and "Fetch from bank". Included by index.php (functions only).
// Tenantry does not talk to banks itself: it uses the FinTS service, a small separate web service that holds the FinTS library and is
// shared with other applications (see its README). Tenantry needs its address and an API key (config.php, 'fints_service'), PHP 7.4+ and curl.
// The test only logs in, lists the accounts and shows the last 30 days of bookings. The fetch stores the new bookings of the chosen
// accounts as an open import of the bank import (bank.php), where they are checked before anything is booked.
// The address of a bank's FinTS server is looked up in the bank list of the service (it is loaded there once, from the official FinTS bank list
// of Die Deutsche Kreditwirtschaft, which is only handed out to registered products). Without the list, an address is typed in.
// The bank PIN is never stored, here or in the service. It is typed for every test or fetch (and again with the TAN).
// What stays here: the connections (name, bank, user ID), the choice of accounts and their labels, the history of the fetches, the import itself.
// The connections are created at the service when they are first needed ('remote_id'), so connections from before the service existed carry over.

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

/* ====================================================================== the service */

/** Address and API key of the service from config.php ('fints_service' => ['url' => ..., 'key' => ...]), or null when not set. */
function fintsServiceCfg(): ?array {
    global $cfg;
    $s = $cfg['fints_service'] ?? null;
    if (!is_array($s)) return null;
    $url = rtrim(trim((string)($s['url'] ?? '')), '/'); $key = trim((string)($s['key'] ?? ''));
    return $url === '' || $key === '' ? null : ['url' => $url, 'key' => $key];
}
/** Empty string when the service is set up, else what is missing. The PIN travels to the service, so it must be an https address (or this computer). */
function fintsReady(): string {
    $s = fintsServiceCfg();
    if (!$s) return t('The FinTS service is not set up. Add “fints_service” (its address and your API key) to config.php.');
    if (!preg_match('~^https://[^\s/]+~i', $s['url']) && !preg_match('~^http://(127\.0\.0\.1|localhost|\[::1\])(:\d+)?(/|$)~i', $s['url']))
        return t('The address of the FinTS service must start with https:// (http:// is only allowed for the same computer), because your bank PIN is sent to it.');
    return '';
}

/**
 * Calls the service. $body is sent as JSON, $raw (a file) as it is. Returns ['status' => HTTP status (0 = no answer), 'json' => the answer or null, 'error' => what went wrong when there was no answer].
 * Nothing of a request is ever logged: it can hold the PIN.
 */
function fintsApi(string $method, string $path, ?array $body = null, int $timeout = 25, ?string $raw = null, array $headers = []): array {
    $s = fintsServiceCfg();
    if (!$s || fintsReady() !== '') return ['status' => 0, 'json' => null, 'error' => 'not set up'];
    $h = array_merge(['Authorization: Bearer ' . $s['key'], 'Accept: application/json'], $headers); $data = null;
    if ($raw !== null) { $data = $raw; $h[] = 'Content-Type: application/octet-stream'; }
    elseif ($body !== null) { $data = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); $h[] = 'Content-Type: application/json'; }
    $out = false; $status = 0; $err = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($s['url'] . $path);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => APP_NAME]);
        if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        $out = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    } else {                                              // no curl: PHP's own streams do as well
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $h), 'content' => $data ?? '', 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0]]);
        $out = @file_get_contents($s['url'] . $path, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $m)) $status = (int)$m[1];
        if ($out === false) $err = 'no answer';
    }
    if ($out === false || $status === 0) return ['status' => 0, 'json' => null, 'error' => $err !== '' ? $err : 'no answer'];
    $j = json_decode((string)$out, true);
    return ['status' => $status, 'json' => is_array($j) ? $j : null, 'error' => ''];
}

/** [headline, details, hint] for an answer of the service that is not a normal result (no connection, wrong key, blocked, ...). */
function fintsApiError(array $r): array {
    $e = is_array($r['json']['error'] ?? null) ? $r['json']['error'] : [];
    $code = (string)($e['code'] ?? ''); $msg = (string)($e['message'] ?? '');
    if ($r['status'] === 0) return [t('The FinTS service could not be reached.'), (string)$r['error'], t('Check “fints_service” in config.php and that the service is running.')];
    switch ($code) {
    case 'unauthorized':
        return [t('The FinTS service does not accept the API key.'), '', t('Check the key in “fints_service” in config.php. Keys are handed out by whoever runs the service.')];
    case 'https_required':
        return [t('The FinTS service refused the request.'), '', t('Use the https:// address of the service in config.php.')];
    case 'not_ready':
        return [t('The FinTS service is not ready yet.'), implode("\n", array_map('strval', (array)($e['problems'] ?? []))), t('This has to be fixed on the service (php admin.php check shows what is missing).')];
    case 'blocked':
        $until = (int)($e['retry_after'] ?? 0) > 0 ? date('H:i', time() + (int)$e['retry_after']) : '';
        return [t('This connection is blocked.'), '', ($e['reason'] ?? '') === 'locked'
            ? t('The bank has locked this online banking access. Have the bank unlock it, then lift the block on the connection page.')
            : t('This connection is blocked after wrong PINs, so that the bank does not lock your online banking. Check the PIN, then lift the block on the connection page.')
              . ($until !== '' ? ' ' . t('Otherwise it unblocks itself at %s.', $until) : '')];
    case 'invalid':
        return [t('The FinTS service does not accept this connection.'), fintsInvalidText($e, (string)($e['bank_code'] ?? '')), ''];
    case 'rate_limited':
        $mins = max(1, (int)ceil((int)($e['retry_after'] ?? 60) / 60));
        return [t('Too many fetches in a short time.'), '', tn($mins, 'Try again in %d minute.', 'Try again in %d minutes.', $mins)];
    case 'busy':
        return [t('Another fetch is using this connection.'), '', t('Wait a minute and try again.')];
    }
    return [t('The FinTS service answered with an error.'), trim(($code !== '' ? $code . ': ' : '') . $msg) ?: 'HTTP ' . $r['status'], ''];
}
/** The same as one text, for a message at the top of a page. */
function fintsApiText(array $r): string {
    [$h, $m, $hi] = fintsApiError($r);
    return trim($h . ($hi !== '' ? ' ' . $hi : '') . ($m !== '' ? "\n" . $m : ''));
}

/** What the service says about itself: readiness, its bank list, and whether this key may load that list. Asked once per request. */
function fintsStatus(): array {
    static $c = null;
    if ($c !== null) return $c;
    $c = ['ok' => false, 'error' => '', 'problems' => [], 'n' => 0, 'date' => '', 'file' => '', 'admin' => false, 'version' => '', 'client' => ''];
    if (($why = fintsReady()) !== '') { $c['error'] = $why; return $c; }
    $r = fintsApi('GET', '/v1/status', null, 8);
    if ($r['status'] !== 200 || !is_array($r['json'])) { $c['error'] = fintsApiText($r); return $c; }
    $j = $r['json'];
    $c['ok'] = true; $c['problems'] = array_map('strval', (array)($j['problems'] ?? [])); $c['version'] = (string)($j['version'] ?? '');
    $c['n'] = (int)($j['banks']['count'] ?? 0); $c['date'] = (string)($j['banks']['date'] ?? ''); $c['file'] = (string)($j['banks']['file'] ?? '');
    $c['admin'] = !empty($j['client']['admin']); $c['client'] = (string)($j['client']['name'] ?? '');
    return $c;
}
/** Connections of the service that are blocked (after wrong PINs): [remote id => ['until' => timestamp, 'reason' => ...]]. */
function fintsBlocks(): array {
    $r = fintsApi('GET', '/v1/connections', null, 8); $o = [];
    if ($r['status'] === 200) foreach ((array)($r['json']['connections'] ?? []) as $c)
        if (!empty($c['blocked_until'])) $o[(int)$c['id']] = ['until' => (int)$c['blocked_until'], 'reason' => (string)($c['blocked_reason'] ?? '')];
    return $o;
}

/* ====================================================================== bank list (address lookup, kept by the service) */

/** The 8-digit bank code that an input stands for: itself, or digits 5 to 12 of a German IBAN. Empty when it is neither. */
function fintsBlzOf(string $q): string {
    $q = strtoupper(preg_replace('/\s+/', '', $q));
    if (preg_match('/^\d{8}$/', $q)) return $q;
    if (preg_match('/^DE\d{20}$/', $q)) return substr($q, 4, 8);
    return '';
}
/** The FinTS address for a bank code when the list knows exactly one, else ''. */
function fintsUrlForBlz(string $blz): string {
    $r = fintsApi('GET', '/v1/banks?limit=50&q=' . rawurlencode($blz), null, 8);
    if ($r['status'] !== 200 || !is_array($r['json']['banks'] ?? null)) return '';
    $u = array_values(array_unique(array_map('strval', array_column($r['json']['banks'], 'url'))));
    return count($u) === 1 ? $u[0] : '';
}
/** JSON for the suggestions while typing (GET ?p=bank&a=fints_find&q=...): the answer of the service. */
function fintsFind(PDO $pdo): void {
    session_write_close();
    $q = (string)($_GET['q'] ?? '');
    $r = fintsApi('GET', '/v1/banks?q=' . rawurlencode(mb_substr($q, 0, 100)), null, 8);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    if ($r['status'] !== 200 || !is_array($r['json'])) { http_response_code(502); echo '{"error":"service"}'; exit; }
    echo json_encode(['q' => $q, 'exact' => !empty($r['json']['exact']),
                      'rows' => array_map(function ($b) { return ['blz' => (string)$b['blz'], 'name' => (string)$b['name'], 'city' => (string)($b['city'] ?? ''), 'url' => (string)$b['url']]; }, (array)($r['json']['banks'] ?? []))],
                     JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
/** The text for a refusal of the bank list upload (the service's error code → our own words). */
function fintsBankListError(array $r): string {
    $code = (string)($r['json']['error']['code'] ?? '');
    switch ($code) {
    case 'forbidden': return t('This API key may not load the bank list. Load it on the service (php admin.php banks:load FILE) or use an admin key.');
    case 'too_large': return t('The file is too large for a bank list.');
    case 'unreadable': return t('The file could not be read.');
    case 'columns_not_found': return t('The columns for bank code, name and address were not found in this file.');
    case 'no_banks': return t('No bank with a FinTS (PIN/TAN) address was found in this file.');
    case 'save_failed': return t('The bank list could not be saved.');
    }
    return fintsApiText($r);
}

/* ====================================================================== connections */

function fintsConn(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT * FROM fints_conn WHERE id=?'); $st->execute([$id]);
    return $st->fetch() ?: null;
}
function fintsConns(PDO $pdo): array { return $pdo->query('SELECT * FROM fints_conn ORDER BY name')->fetchAll(); }

/** The fields of a connection as the service takes them (with the TAN method when it is known here, so earlier connections carry over). */
function fintsConnFields(array $c): array {
    $o = ['name' => $c['name'], 'bank_code' => $c['bank_code'], 'url' => $c['url'], 'user_id' => $c['user_id']];
    if ($c['tan_mode'] !== null) $o += ['tan_mode' => (int)$c['tan_mode'], 'tan_medium' => (string)($c['tan_medium'] ?? ''), 'tan_name' => (string)($c['tan_name'] ?? '')];
    return $o;
}
/** Text for a refusal of the fields of a connection by the service (422 "invalid"). */
function fintsInvalidText(array $e, string $blz): string {
    switch ((string)($e['reason'] ?? '')) {
    case 'name_required': return t('Enter a name for this connection.');
    case 'bank_code_invalid': return t('The bank code has 8 digits.');
    case 'url_required': return t('Enter the FinTS address of your bank.');
    case 'url_not_found': return t('The bank list has no FinTS address for bank code %s. Enter the address yourself.', $blz);
    case 'url_invalid': return t('The FinTS service does not accept this FinTS address. It must be a public https:// address.');
    case 'user_id_required': return t('Enter the user ID of your online banking.');
    }
    return (string)($e['message'] ?? '');
}
/**
 * Makes sure the connection exists at the service (created there the first time it is used). Sets $conn['remote_id'].
 * Returns null when all is well, else the failed answer of the service.
 */
function fintsRemote(PDO $pdo, array &$conn): ?array {
    if (!empty($conn['remote_id'])) return null;
    $r = fintsApi('POST', '/v1/connections', fintsConnFields($conn), 15);
    if ($r['status'] !== 201 || !isset($r['json']['id'])) return $r;
    $conn['remote_id'] = (int)$r['json']['id'];
    $pdo->prepare('UPDATE fints_conn SET remote_id=? WHERE id=?')->execute([$conn['remote_id'], $conn['id']]);
    return null;
}
/** The service forgot this connection (its database was reset, say): create it again next time. */
function fintsForget(PDO $pdo, array &$conn): void {
    $conn['remote_id'] = null;
    $pdo->prepare('UPDATE fints_conn SET remote_id=NULL WHERE id=?')->execute([$conn['id']]);
}
/** After a first successful use: takes over the TAN method that the service has stored for the connection. */
function fintsSyncTan(PDO $pdo, array &$conn): void {
    if ($conn['tan_mode'] !== null || empty($conn['remote_id'])) return;
    $r = fintsApi('GET', '/v1/connections/' . (int)$conn['remote_id'], null, 8);
    if ($r['status'] !== 200 || !isset($r['json']['tan_mode']) || $r['json']['tan_mode'] === null) return;
    $j = $r['json'];
    $pdo->prepare('UPDATE fints_conn SET tan_mode=?, tan_medium=?, tan_name=? WHERE id=?')->execute([(int)$j['tan_mode'], $j['tan_medium'] ?? null, $j['tan_name'] ?? null, $conn['id']]);
    $conn['tan_mode'] = (int)$j['tan_mode']; $conn['tan_medium'] = $j['tan_medium'] ?? null; $conn['tan_name'] = $j['tan_name'] ?? null;
}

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
    $ok = function ($d) { return is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/', $d) && strtotime($d) !== false; };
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
    usort($cov, function ($x, $y) { return $x[0] <=> $y[0]; });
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

/* ====================================================================== what the bank said */

/** [headline, details, hint] for a problem the bank reported (the error object of the service). $conn (the connection in use) lets the hint name the bank. */
function fintsErrorText(array $e, array $conn = []): array {
    $code = (string)($e['code'] ?? 'error'); $hc = (string)($e['hint_code'] ?? ''); $msg = (string)($e['detail'] ?? ''); $hint = ''; $head = t('The connection did not work.');
    switch ($code) {
    case 'unreachable': $head = t('The bank server could not be reached.'); break;
    case 'bad_response':
        $head = t('The bank server answered with an error.');
        if (preg_match('/^HTTP status (\d+)$/', $msg, $m)) $msg = t('HTTP status %d', (int)$m[1]);
        break;
    case 'locked': $head = t('The bank has locked your online banking access.'); break;
    case 'not_activated': $head = t('The bank did not accept the login.'); break;
    case 'bad_login': $head = t('The bank does not accept the user ID or the PIN.'); break;
    case 'bad_tan': $head = t('The bank did not accept the TAN.'); break;
    case 'rejected': $head = t('The bank refused the request.'); break;
    case 'unexpected_response': $head = t('The bank answered in a way the library does not understand.'); break;
    case 'account_not_found': $head = t('The bank does not list this account.'); $msg = ''; break;
    case 'unsupported':
        if (($e['class'] ?? '') !== 'FsUnsupported') { $head = t('The bank uses something the library does not support yet.'); break; }
        if (strpos($msg, 'any TAN method') !== false) $msg = t('The bank did not offer any TAN method.');
        elseif (strpos($msg, 'any device') !== false) $msg = t('The bank did not offer any device for this TAN method.');
        elseif (strpos($msg, 'payee verification') !== false) $msg = t('The bank asked for a confirmation this test does not handle (payee verification).');
        break;
    }
    switch ($hc) {
    case 'url': $hint = t('The FinTS address (URL) is probably wrong. Compare it with the list of your bank.'); break;
    case 'certificate': $hint = t('The server that runs the FinTS service cannot verify the bank’s HTTPS certificate. There, set curl.cainfo in php.ini to a certificate bundle and restart the web server.'); break;
    case 'dns': $hint = t('The address could not be resolved. Check the URL and the internet connection of the server that runs the FinTS service.'); break;
    case 'connect': $hint = t('No connection to the bank server. Check the URL, the internet connection and any firewall of the server that runs the FinTS service.'); break;
    case 'locked': $hint = t('This usually happens after too many wrong PIN entries. Have the bank unlock it (in online banking, in the bank’s app or by phone). Trying again does not help until it is unlocked.'); break;
    case 'not_activated':
        $hint = t('Most likely FinTS access is not switched on for your online banking yet. Many banks make you request it first, in online banking or by phone, and need a day or two to activate it. Also check that the user ID is the one your bank uses for FinTS; it can differ from your website login. Trying again does not help until the bank has activated it.');
        if (stripos((string)($conn['url'] ?? ''), 'commerzbank') !== false)
            $hint .= "\n\n" . t('Commerzbank: in online banking, send the request to activate HBCI/FinTS for your authentication method (photoTAN) and wait until it is confirmed. The user ID is your participant number (Teilnehmernummer).');
        break;
    case 'bad_login': $hint = t('Check the user ID and the PIN. Every wrong attempt counts towards the lock-out of your online banking, so look carefully before trying again.'); break;
    case 'bad_tan': $hint = t('The TAN may be wrong, already used or too old. Start the test again and enter the new TAN right away.'); break;
    case 'product': $hint = t('If the bank complains about an unknown product or institute: the product registration number may not be active at this bank yet (this can take weeks), or the bank code does not match the URL.'); break;
    }
    return [$head, $msg, $hint];
}
/** The same as one text, for a problem with a single account. */
function fintsErrText(array $e, array $conn = []): string {
    [$h, $m, $hi] = fintsErrorText($e, $conn);
    return trim(($m !== '' ? $m : $h) . ($hi !== '' ? "\n" . $hi : ''));
}

/** What to show for a TAN request: text of the bank, device name, and the picture (photoTAN image or flicker code) if there is one. */
function fintsChallenge(array $c): array {
    $img = (string)($c['image'] ?? '');
    if (!preg_match('~^data:image/(png|jpeg|gif);base64,[A-Za-z0-9+/=]+$~', $img)) $img = '';
    $svg = (string)($c['svg'] ?? '');                    // shown as a picture (an <img> cannot run scripts, whatever the SVG holds)
    $svg = preg_match('~^\s*<svg\b~i', $svg) ? 'data:image/svg+xml;base64,' . base64_encode($svg) : '';
    return ['text' => (string)($c['text'] ?? ''), 'medium' => (string)($c['medium'] ?? ''), 'img' => $img, 'svg' => $svg,
            'len' => (int)($c['max_length'] ?? 0), 'numeric' => !empty($c['numeric']), 'label' => (string)($c['label'] ?? ''), 'decoupled' => !empty($c['decoupled'])];
}
/** The step a TAN is asked for, in words. */
function fintsWhat(array $w): string {
    $step = (string)($w['step'] ?? '');
    if ($step === 'login') return t('Login');
    if ($step === 'accounts') return t('Account list');
    return t('Bookings of %s', (string)($w['account'] ?? ''));
}

/* ====================================================================== the run: login → accounts → bookings (the service does it, we ask and show) */

/** The bookings of a statement as entries for the bank import: [date, amount, cols (name, IBAN, purpose, booking type), descr, fp]. */
function fintsEntries(array $bookings, string $own): array {
    $out = []; $seen = [];
    foreach ($bookings as $b) {
        $date = $b['booking_date'] ?? $b['value_date'] ?? null;
        if ($date === null || $date === '') continue;
        $amt = round((float)$b['amount'], 2);               // signed by the service: money in positive, out negative, a reversal already turned around
        $name = squash((string)$b['name']); $iban = squash((string)$b['iban']);
        $purpose = squash((string)(($b['purpose'] ?? '') ?: (($b['description1'] ?? '') . ' ' . ($b['description2'] ?? ''))));
        $type = squash((string)($b['booking_text'] ?? ''));
        $cols = [$name, $iban, $purpose, $type];   // fixed positions: the pattern suggestions of the review compare columns
        // The fingerprint recognises a booking that is fetched again. Two identical bookings on one day stay two entries. (It must stay as it was
        // before the service existed, or bookings fetched earlier would be fetched as new.)
        $base = 'fints|' . $own . '|' . $date . '|' . number_format($amt, 2, '.', '') . '|' . lc(implode('|', $cols));
        $seen[$base] = ($seen[$base] ?? 0) + 1;
        $dv = array_values(array_filter([$name, $purpose], function ($v) { return $v !== ''; }));
        $out[] = ['date' => $date, 'amount' => $amt, 'cols' => $cols, 'descr' => scut(implode(' | ', $dv), 300) ?: ($type ?: 'Bank entry'), 'fp' => sha1($base . '#' . $seen[$base])];
    }
    return $out;
}

/** Marks entries that look like a payment which is already booked (typically from an earlier CSV import of the same account), so they are not booked twice unseen. */
function fintsFlagDuplicates(PDO $pdo, array $entries): array {
    $tok = function (string $s): array {
        $w = preg_split('/[^\p{L}\p{N}]+/u', lc($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($w, function ($x) { return mb_strlen($x) >= 3; })));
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

/** What the service is asked to do: a test lists the accounts and the last bookings, a fetch asks for the chosen accounts since their last fetch. */
function fintsBody(array $S, string $pin): array {
    $b = ['pin' => $pin, 'log' => true, 'to' => date('Y-m-d')];
    if (($S['mode'] ?? 'test') === 'fetch') {
        if (!$S['sel']) return $b + ['operation' => 'accounts'];                      // first fetch: only the accounts are looked up
        return $b + ['operation' => 'statements', 'accounts' => array_map(function ($k) use ($S) { return ['key' => $k, 'from' => fintsFrom($S, (string)$k)]; }, $S['sel'])];
    }
    return $b + ['operation' => 'statements', 'accounts' => 'all', 'limit' => FINTS_MAXACC, 'from' => date('Y-m-d', strtotime('-' . FINTS_DAYS . ' days'))];
}

/** Stores what the next page should show and goes there. */
function fintsShow(array $view, array $log = [], string $mode = 'test'): void {
    $view['log'] = $log; $view['mode'] = $view['mode'] ?? $mode;
    $_SESSION['fints_view'] = $view;
    go('bank', '', '&a=fints_result');
}
/** The service could not do what was asked (no answer, wrong key, blocked, busy, ...). */
function fintsFailApi(array $conn, array $S, array $r): void {
    unset($_SESSION['fints_run']);
    [$head, $msg, $hint] = fintsApiError($r);
    fintsShow(['kind' => 'error', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'head' => $head, 'msg' => $msg, 'hint' => $hint, 'cls' => ''], [], $S['mode'] ?? 'test');
}
/** The bank refused something. */
function fintsFailBank(array $conn, array $S, array $j, array $log): void {
    unset($_SESSION['fints_run']);
    $e = is_array($j['error'] ?? null) ? $j['error'] : [];
    [$head, $msg, $hint] = fintsErrorText($e, $conn);
    $v = ['kind' => 'error', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'head' => $head, 'msg' => $msg, 'hint' => $hint, 'cls' => (string)($e['class'] ?? '')];
    if (!empty($j['blocked_until'])) $v['blocked'] = (int)$j['blocked_until'];
    fintsShow($v, $log, $S['mode'] ?? 'test');
}

/** Starts a session at the service for this connection (creating the connection there first when needed). Never returns. */
function fintsStart(PDO $pdo, array $conn, array $S, array $body): void {
    set_time_limit(280);
    $tries = 0;
    do {
        if ($bad = fintsRemote($pdo, $conn)) {
            fintsFailApi($conn, $S, $bad);
        }
        $r = fintsApi('POST', '/v1/connections/' . (int)$conn['remote_id'] . '/sessions', $body, 270);
        if ($r['status'] === 404 && ($r['json']['error']['code'] ?? '') === 'not_found' && $tries === 0) { fintsForget($pdo, $conn); $tries++; continue; }   // the service lost it: create it again
        break;
    } while (true);
    fintsHandle($pdo, $conn, $S, $r);
}

/** What to do with an answer of the service about a session (a start, a TAN or a confirmation). Never returns. */
function fintsHandle(PDO $pdo, array $conn, array $S, array $r): void {
    $j = $r['json'];
    if ($r['status'] !== 200 || !is_array($j) || !isset($j['status'])) fintsFailApi($conn, $S, $r);
    $log = []; foreach ((array)($j['log'] ?? []) as $l) $log[] = (string)$l;
    $st = (string)$j['status']; $mode = $S['mode'] ?? 'test';
    if ($st === 'choose_tan_mode') {
        unset($_SESSION['fints_run']);
        fintsShow(['kind' => 'modes', 'conn' => (int)$conn['id'], 'name' => $conn['name'],
                   'modes' => array_values(array_map(function ($m) { return ['id' => (int)$m['id'], 'name' => (string)$m['name'], 'dec' => !empty($m['decoupled'])]; }, (array)($j['tan_modes'] ?? [])))], $log, $mode);
    }
    if ($st === 'choose_tan_medium') {
        unset($_SESSION['fints_run']);
        fintsShow(['kind' => 'media', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'tmode' => (int)($j['tan_mode']['id'] ?? 0), 'mname' => (string)($j['tan_mode']['name'] ?? ''),
                   'media' => array_values(array_map('strval', (array)($j['tan_media'] ?? [])))], $log, $mode);
    }
    fintsSyncTan($pdo, $conn);                           // the bank has been asked, so the TAN method is settled: take it over
    if ($st === 'error') fintsFailBank($conn, $S, $j, $log);
    if ($st === 'tan' || $st === 'decoupled') {
        $ch = fintsChallenge((array)($j['challenge'] ?? []));
        $_SESSION['fints_run'] = ['sid' => (string)$j['session'], 'S' => $S, 'expires' => (int)($j['expires'] ?? time() + FINTS_WAIT), 'decoupled' => $ch['decoupled']];
        fintsShow(['kind' => $ch['decoupled'] ? 'decoupled' : 'tan', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'what' => fintsWhat((array)($j['what'] ?? [])), 'ch' => $ch,
                   'wait' => ($j['confirmed'] ?? null) === false], $log, $mode);
    }
    if ($st === 'done') { unset($_SESSION['fints_run']); fintsDone($pdo, $conn, $S, $j, $log); }
    fintsFailApi($conn, $S, ['status' => 502, 'json' => null, 'error' => '']);
}

/** The run is finished. A fetch hands the bookings to the bank import (and redirects), a test shows what it found. Never returns. */
function fintsDone(PDO $pdo, array $conn, array $S, array $j, array $log): void {
    $acc = []; $found = [];
    foreach ((array)($j['accounts'] ?? []) as $x) {
        $acc[(string)$x['key']] = $x;
        $found[] = ['key' => (string)$x['key'], 'iban' => (string)($x['iban'] ?? ''), 'name' => (string)($x['name'] ?? '')];
    }
    $S['found'] = $found; $fetch = ($S['mode'] ?? 'test') === 'fetch'; $res = [];
    foreach ((array)($j['statements'] ?? []) as $s) {
        $key = (string)$s['key']; $a = $acc[$key] ?? ['iban' => (string)($s['iban'] ?? ''), 'bic' => '', 'name' => '', 'number' => ''];
        $err = !empty($s['error']) && is_array($s['error']) ? fintsErrText($s['error'], $conn) : '';
        if ($fetch) { $res[] = ['key' => $key, 'from' => (string)($s['from'] ?? ''), 'err' => $err, 'ent' => $err === '' ? fintsEntries((array)$s['bookings'], $key) : []]; continue; }
        $r = ['iban' => (string)($a['iban'] ?? ''), 'bic' => (string)($a['bic'] ?? ''), 'name' => (string)($a['name'] ?? ''), 'number' => (string)($a['number'] ?? ''), 'err' => $err, 'n' => 0, 'in' => 0.0, 'out' => 0.0, 'rows' => []];
        if ($err === '') {
            $rows = [];
            foreach ((array)$s['bookings'] as $b) {
                $txt = trim((string)(($b['purpose'] ?? '') ?: trim(($b['description1'] ?? '') . ' ' . ($b['description2'] ?? ''))));
                $rows[] = ['d' => (string)($b['booking_date'] ?? $b['value_date'] ?? ''), 'a' => round((float)$b['amount'], 2), 'n' => (string)($b['name'] ?? ''), 'p' => mb_substr($txt, 0, 200), 's' => !empty($b['storno'])];
            }
            usort($rows, function ($x, $y) { return strcmp($y['d'], $x['d']); });
            $r['n'] = count($rows);
            foreach ($rows as $x) { if ($x['a'] >= 0) $r['in'] += $x['a']; else $r['out'] += $x['a']; }
            $r['rows'] = array_slice($rows, 0, FINTS_ROWS);
        }
        $res[] = $r;
    }
    $S['res'] = $res;
    if ($fetch) fintsStage($pdo, $conn, $S);             // redirects
    if ($S['found']) fintsRemember($pdo, $conn, $S['found']);   // a test also teaches the accounts of the bank
    $tans = []; foreach ((array)($j['tans'] ?? []) as $w) $tans[] = fintsWhat((array)$w);
    fintsShow(['kind' => 'done', 'conn' => (int)$conn['id'], 'name' => $conn['name'], 'bank' => (string)($j['bank'] ?? ''), 'tan_name' => (string)($j['tan_mode']['name'] ?? ''), 'tan' => $tans, 'res' => $res, 'days' => FINTS_DAYS], $log, 'test');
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

/* ====================================================================== POST */

function fintsPost(PDO $pdo, string $a): void {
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
            $v['url'] = fintsUrlForBlz($v['bank_code']);
            if ($v['url'] === '') $why = fintsStatus()['n'] > 0 ? t('The bank list has no FinTS address for bank code %s. Enter the address yourself.', $v['bank_code']) : t('Enter the FinTS address of your bank.');
        }
        if ($why === '' && !preg_match('~^https://\S+$~i', $v['url'])) $why = t('The FinTS address must start with https://');
        if ($why === '' && $v['user_id'] === '') $why = t('Enter the user ID of your online banking.');
        if ($why) go('bank', $why, '&a=fints_edit&id=' . $id, true);
        $old = $id ? fintsConn($pdo, $id) : null;
        $rid = $old && $old['remote_id'] ? (int)$old['remote_id'] : 0;
        if (fintsReady() === '') {                                                  // the service checks the details as well, and keeps its own copy
            if ($rid) {
                $r = fintsApi('PATCH', '/v1/connections/' . $rid, $v, 15);
                if ($r['status'] === 404) $rid = 0;
                elseif ($r['status'] !== 200) go('bank', $r['status'] === 422 ? fintsInvalidText((array)$r['json']['error'], $v['bank_code']) : fintsApiText($r), '&a=fints_edit&id=' . $id, true);   // never leave the two copies different
            }
            if (!$rid) {
                $r = fintsApi('POST', '/v1/connections', $v + ($old ? array_diff_key(fintsConnFields($old), $v) : []), 15);
                if ($r['status'] === 201) $rid = (int)$r['json']['id'];
                elseif ($r['status'] === 422) go('bank', fintsInvalidText((array)$r['json']['error'], $v['bank_code']), '&a=fints_edit&id=' . $id, true);
                // any other trouble: it is saved here anyway and created at the service when it is first used
            }
        }
        if ($old) $pdo->prepare('UPDATE fints_conn SET name=?, bank_code=?, url=?, user_id=?, remote_id=? WHERE id=?')->execute([$v['name'], $v['bank_code'], $v['url'], $v['user_id'], $rid ?: null, $id]);
        else $pdo->prepare('INSERT INTO fints_conn(name, bank_code, url, user_id, remote_id) VALUES (?,?,?,?,?)')->execute([$v['name'], $v['bank_code'], $v['url'], $v['user_id'], $rid ?: null]);
        go('bank', t('Connection saved.'), $back);
    case 'fints_banks':       // load the bank list into the service
        $f = $_FILES['file'] ?? null;
        if (!$f || (int)$f['error'] === UPLOAD_ERR_NO_FILE) go('bank', t('Choose the bank list file first.'), $back, true);
        if (in_array((int)$f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int)$f['size'] > FINTS_BANKFILE) go('bank', t('The file is too large for a bank list.'), $back, true);
        if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) go('bank', t('The file could not be uploaded.'), $back, true);
        if ($why = fintsReady()) go('bank', $why, $back, true);
        $r = fintsApi('PUT', '/v1/banks', null, 120, (string)file_get_contents($f['tmp_name']), ['X-Filename: ' . preg_replace('/[^A-Za-z0-9._ -]/', '_', basename((string)$f['name']))]);
        if ($r['status'] !== 200) go('bank', fintsBankListError($r), $back, true);
        go('bank', t('Bank list loaded: %d banks.', (int)($r['json']['count'] ?? 0)), $back);
    case 'fints_delete':
        $c = fintsConn($pdo, $id);
        if ($c && $c['remote_id'] && fintsReady() === '') fintsApi('DELETE', '/v1/connections/' . (int)$c['remote_id'], null, 10);   // best effort: a copy left behind is harmless
        $pdo->prepare('DELETE FROM fints_conn WHERE id=?')->execute([$id]);
        go('bank', t('Connection deleted.'), $back);
    case 'fints_reset':
        $c = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
        if ($c['remote_id'] && fintsReady() === '') {
            $r = fintsApi('PATCH', '/v1/connections/' . (int)$c['remote_id'], ['tan_mode' => null], 10);
            if ($r['status'] !== 200 && $r['status'] !== 404) go('bank', fintsApiText($r), $back, true);
        }
        $pdo->prepare('UPDATE fints_conn SET tan_mode=NULL, tan_medium=NULL, tan_name=NULL WHERE id=?')->execute([$id]);
        go('bank', t('The TAN method is chosen again at the next test.'), $back);
    case 'fints_unblock':
        $c = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
        if ($why = fintsReady()) go('bank', $why, $back, true);
        if ($c['remote_id']) {
            $r = fintsApi('DELETE', '/v1/connections/' . (int)$c['remote_id'] . '/block', null, 10);
            if ($r['status'] !== 200 && $r['status'] !== 404) go('bank', fintsApiText($r), $back, true);
        }
        go('bank', t('The block was lifted. Check the PIN carefully before the next try.'), $back);
    case 'fints_ping':
        $c = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
        if ($why = fintsReady()) go('bank', $why, $back, true);
        if ($bad = fintsRemote($pdo, $c)) go('bank', fintsApiText($bad), $back, true);
        $r = fintsApi('POST', '/v1/connections/' . (int)$c['remote_id'] . '/ping', null, 40);
        if ($r['status'] !== 200 || !isset($r['json']['reachable'])) go('bank', fintsApiText($r), $back, true);
        if ($r['json']['reachable']) go('bank', t('The server answered (HTTP status %d) and its certificate is trusted. The address is reachable.', (int)$r['json']['http_status']), $back);
        [$head, $msg, $hint] = fintsErrorText((array)($r['json']['error'] ?? []), $c);
        go('bank', $head . ($hint !== '' ? "\n" . $hint : '') . "\n" . $msg, $back, true);
    case 'fints_cancel':
        $run = $_SESSION['fints_run'] ?? null;
        $fm = ($run['S']['mode'] ?? $_SESSION['fints_view']['mode'] ?? 'test') === 'fetch';
        if ($run && !empty($run['sid']) && fintsReady() === '') fintsApi('DELETE', '/v1/sessions/' . rawurlencode((string)$run['sid']), null, 10);   // frees the connection at the service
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

/** $mode 'test': log in, list the accounts, show the last bookings. 'fetch': store the new bookings of the chosen accounts as an import. */
function fintsRun(PDO $pdo, int $id, string $mode = 'test'): void {
    $fetch = $mode === 'fetch';
    $back = $fetch ? '' : '&a=fints';   // a fetch starts on the bank import page, so its problems are shown there
    $conn = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
    if ($why = fintsReady()) go('bank', $why, $back, true);
    $pin = (string)($_POST['pin'] ?? '');
    if ($pin === '') go('bank', t('Enter your bank PIN.'), $back, true);
    $S = ['conn' => $id, 'mode' => $mode, 'sel' => [], 'meta' => [], 'from' => ''];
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
    $body = fintsBody($S, $pin);
    if ($conn['tan_mode'] === null) {                    // first time: the user chooses the TAN method (and device); the service asks for it and remembers it
        $tm = trim((string)($_POST['tan_mode'] ?? '')); $md = trim((string)($_POST['tan_medium'] ?? ''));
        if ($tm !== '' && ctype_digit($tm)) $body['tan_mode'] = (int)$tm;
        if ($md !== '') $body['tan_medium'] = $md;
    }
    fintsStart($pdo, $conn, $S, $body);
}

function fintsTan(PDO $pdo, bool $decoupled): void {
    $run = $_SESSION['fints_run'] ?? null;
    if (!$run || time() > (int)$run['expires']) { unset($_SESSION['fints_run']); go('bank', t('Nothing is waiting for a TAN any more. Start again.'), '&a=fints', true); }
    $S = $run['S'];
    $conn = fintsConn($pdo, (int)$S['conn']) ?: go('bank', t('Record not found.'), '&a=fints', true);
    if ($why = fintsReady()) go('bank', $why, '&a=fints', true);
    $pin = (string)($_POST['pin'] ?? ''); $tan = trim((string)($_POST['tan'] ?? ''));
    if ($pin === '' || (!$decoupled && $tan === '')) go('bank', $decoupled ? t('Enter your bank PIN.') : t('Enter your bank PIN and the TAN.'), '&a=fints_result', true);
    set_time_limit(280);
    $r = $decoupled ? fintsApi('POST', '/v1/sessions/' . rawurlencode((string)$run['sid']) . '/poll', ['pin' => $pin], 270)
                    : fintsApi('POST', '/v1/sessions/' . rawurlencode((string)$run['sid']) . '/tan', ['pin' => $pin, 'tan' => $tan], 270);
    if ($r['status'] === 404 && ($r['json']['error']['code'] ?? '') === 'session_not_found') { unset($_SESSION['fints_run']); go('bank', t('Nothing is waiting for a TAN any more. Start again.'), '&a=fints', true); }
    if ($r['status'] === 409 && ($r['json']['error']['code'] ?? '') === 'wrong_step') { unset($_SESSION['fints_run']); go('bank', t('Nothing is waiting for a TAN any more. Start again.'), '&a=fints', true); }
    fintsHandle($pdo, $conn, $S, $r);
}

/* ====================================================================== pages (GET) */

function fintsPage(PDO $pdo, string $a): void {
    error_reporting(error_reporting() & ~E_DEPRECATED);
    if ($a === 'fints_edit') fintsForm($pdo, (int)($_GET['id'] ?? 0));
    elseif ($a === 'fints_result') fintsResult($pdo);
    else fintsOverview($pdo);
}

function fintsOverview(PDO $pdo): void {
    $st = fintsStatus(); $why = $st['ok'] ? '' : $st['error'];
    if ($st['ok'] && $st['problems']) $why = t('The FinTS service is not ready yet: %s', implode(' ', $st['problems']));
    echo '<div class="bar"><h1>' . h(t('Bank connection (FinTS)')) . '</h1><a class="btn" href="?p=bank">' . h(t('Back to the bank import')) . '</a></div>'
       . '<p class="note">' . h(t('Set up the connection to your bank here and test it. The test only logs in, lists the accounts and shows the last %d days of bookings; nothing is imported. The bookings are fetched on the Bank import page. Your bank PIN is never stored: you type it for every test or fetch.', FINTS_DAYS)) . '</p>';
    if ($why !== '') echo '<div class="errs">' . nl2br(h($why)) . '</div>';
    elseif ($st['ok']) echo '<p class="mute" style="font-size:.85rem;margin:-.25rem 0 .75rem">' . h(t('FinTS service: %1$s (version %2$s)', (string)fintsServiceCfg()['url'], $st['version'])) . '</p>';

    if ($st['ok'] && $st['n'] === 0) echo fintsBankListCard($st);     // without the list the address must be typed in: say so first
    $conns = fintsConns($pdo); $blocks = $st['ok'] ? fintsBlocks() : [];
    echo '<div class="bar"><h2 style="margin:0">' . h(t('Connections')) . '</h2><a class="btn primary" href="?p=bank&amp;a=fints_edit">' . h(t('Add connection')) . '</a></div>';
    if (!$conns) { echo '<p class="empty">' . h(t('No connection yet. Add one for each bank.')) . '</p>'; if ($st['ok'] && $st['n'] > 0) echo fintsBankListCard($st); return; }
    foreach ($conns as $c) {
        $i = (int)$c['id'];
        $tan = $c['tan_mode'] === null ? '<span class="mute">' . h(t('not chosen yet')) . '</span>'
             : h((($c['tan_name'] ?? '') !== '' ? $c['tan_name'] : t('Method %s', $c['tan_mode'])) . (($c['tan_medium'] ?? '') !== '' ? ' · ' . $c['tan_medium'] : ''))
               . ' <form method="post" class="inline" action="?p=bank&amp;a=fints_reset&amp;id=' . $i . '">' . csrf() . '<button class="link">' . h(t('change')) . '</button></form>';
        $blk = !empty($c['remote_id']) ? ($blocks[(int)$c['remote_id']] ?? null) : null;
        echo '<div class="card"><h3 style="margin:0">' . h($c['name']) . '</h3><p class="mute wrap" style="margin:.1rem 0 .5rem;font-size:.85rem">' . h($c['url']) . '</p>'
           . '<div style="margin:0 0 .75rem">' . h(t('Bank code')) . ' <b>' . h($c['bank_code']) . '</b> · ' . h(t('User ID')) . ' <b>' . h($c['user_id']) . '</b> · ' . h(t('TAN method')) . ': ' . $tan . '</div>'
           . ($blk ? '<div class="errs" style="margin:0 0 .75rem">' . h($blk['reason'] === 'locked'
                    ? t('Blocked: the bank has locked this access. Have the bank unlock it, then lift the block here.')
                    : t('Blocked until %s after wrong PINs, so that the bank does not lock your online banking.', date('H:i', $blk['until'])))
               . ' <form method="post" class="inline" action="?p=bank&amp;a=fints_unblock&amp;id=' . $i . '">' . csrf() . '<button>' . h(t('Lift block')) . '</button></form></div>' : '')
           . fintsAccountsForm($c)
           . '<form method="post" class="inline" action="?p=bank&amp;a=fints_run&amp;id=' . $i . '">' . csrf()
           . '<input class="inp" type="password" name="pin" required autocomplete="current-password" placeholder="' . h(t('Bank PIN')) . '" style="width:9rem"> '
           . '<button class="primary">' . h(t('Test')) . '</button></form>'
           . '<div style="margin:.75rem 0 0"><form method="post" class="inline" action="?p=bank&amp;a=fints_ping&amp;id=' . $i . '">' . csrf() . '<button class="link">' . h(t('Check address')) . '</button></form> '
           . '<a href="?p=bank&amp;a=fints_edit&amp;id=' . $i . '" style="margin-left:.75rem">' . h(t('Edit')) . '</a>'
           . '<form method="post" class="inline" style="margin-left:.75rem" action="?p=bank&amp;a=fints_delete&amp;id=' . $i . '" onsubmit="return confirm(' . jsq(t('Delete this connection?')) . ')">' . csrf() . '<button class="link danger">' . h(t('Delete')) . '</button></form></div></div>';
    }
    echo '<p class="note">' . h(t('“Check address” only tests whether the FinTS service can reach the bank server and trusts its certificate. No PIN is needed for that.')) . '</p>';
    if ($st['ok'] && $st['n'] > 0) echo fintsBankListCard($st);
}

/** The card for the bank list: what it is for, how many banks it holds, and (with an admin key) the upload. The list itself is kept by the service. */
function fintsBankListCard(array $st): string {
    $o = '<div class="card"><h3>' . h(t('Bank list')) . '</h3>';
    $o .= $st['n'] > 0
        ? '<p style="margin:0 0 .5rem">' . h(t('%1$d banks with a FinTS address, loaded on %2$s.', $st['n'], $st['date'] !== '' ? dmy($st['date']) : '–')) . ($st['file'] !== '' ? ' <span class="mute">(' . h($st['file']) . ')</span>' : '') . '</p>'
        : '<p style="margin:0 0 .5rem">' . h(t('No bank list loaded yet. Without it you have to enter the FinTS address of your bank yourself.')) . '</p>';
    if (!$st['admin']) return $o . '<p class="note" style="margin:0">' . h(t('The bank list is kept by the FinTS service. Whoever runs the service loads it there (php admin.php banks:load FILE), or gives this application an admin key to load it from here.')) . '</p></div>';
    return $o . '<p class="note" style="margin:0 0 .75rem">' . h(t('With a bank list, Tenantry finds the FinTS address of your bank from its name, bank code or your IBAN. The official FinTS bank list of Die Deutsche Kreditwirtschaft is only handed out to registered FinTS products (like yours), so it is not part of Tenantry: download it once and load it here. A CSV or JSON file with bank code, name and PIN/TAN address is read.')) . '</p>'
        . '<form method="post" class="inline" enctype="multipart/form-data" action="?p=bank&amp;a=fints_banks">' . csrf()
        . '<input type="file" name="file" accept=".csv,.txt,.json" required aria-label="' . h(t('Bank list file')) . '"> '
        . '<button class="' . ($st['n'] > 0 ? '' : 'primary') . '">' . h($st['n'] > 0 ? t('Replace bank list') : t('Load bank list')) . '</button></form></div>';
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
    $list = fintsStatus()['n'] > 0;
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
           . ($v['msg'] !== '' ? '<p style="margin:.75rem 0 0;font-size:.9rem"><b>' . h(t('Details')) . '</b><br>' . nl2br(h($v['msg'])) . '</p>' : '')
           . (!empty($v['blocked']) ? '<p style="margin:.75rem 0 0">' . h(t('This connection is now blocked until %s, so that the bank does not lock your online banking. Check the PIN first.', date('H:i', (int)$v['blocked']))) . ' <a href="?p=bank&amp;a=fints">' . h(t('Back to the connections')) . '</a></p>' : '') . '</div>'
           . ($v['cls'] !== '' ? '<p class="mute" style="font-size:.9rem">' . h($v['cls']) . '</p>' : '');
    } elseif ($k === 'modes' || $k === 'media') {
        echo '<form method="post" class="form" action="' . $act . '">' . csrf();
        if ($k === 'modes') {
            echo '<p class="wide" style="margin:0">' . h(t('Choose how you confirm logins at this bank (the method you use in your bank’s app or with your reader).')) . '</p>';
            foreach ($v['modes'] as $m)
                echo '<label class="inline wide"><input type="radio" name="tan_mode" value="' . (int)$m['id'] . '" required> ' . h($m['name']) . ($m['dec'] ? ' <span class="mute">' . h(t('(confirm in an app)')) . '</span>' : '') . '</label>';
        } else {
            echo '<input type="hidden" name="tan_mode" value="' . (int)$v['tmode'] . '"><p class="wide" style="margin:0">' . h(t('Method “%s”: choose the device that receives the TAN.', $v['mname'])) . '</p>'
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
           . ($ch['svg'] !== '' ? '<p><img class="tanimg" alt="' . h(t('TAN picture')) . '" src="' . h($ch['svg']) . '"></p>' : '') . '</div>';
        if (!empty($v['wait'])) echo '<div class="errs">' . h(t('Not confirmed yet. Confirm in your app, then try again.')) . '</div>';
        echo '<form method="post" class="form" action="?p=bank&amp;a=' . ($k === 'tan' ? 'fints_tan' : 'fints_confirm') . '">' . csrf() . fintsPinField();
        if ($k === 'tan') echo '<label class="wide"><span>' . h($ch['label'] !== '' ? $ch['label'] : t('TAN')) . '</span><input name="tan" required autocomplete="one-time-code" autofocus'
            . ($ch['len'] > 0 ? ' maxlength="' . (int)$ch['len'] . '"' : '') . ($ch['numeric'] ? ' inputmode="numeric"' : '') . '></label>';
        echo '<div class="btns"><button class="primary">' . h($k === 'tan' ? t('Send TAN') : t('I have confirmed')) . '</button></div></form><div style="margin-top:.75rem">' . $cancel . '</div>';
    } elseif ($k === 'done') {
        echo '<div class="flash"><b>' . h(t('The connection works.')) . '</b> ' . h($v['bank'] !== '' ? $v['bank'] . ' · ' : '') . h($v['tan_name'] !== '' ? t('TAN method: %s', $v['tan_name']) : '') . '</div>'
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
