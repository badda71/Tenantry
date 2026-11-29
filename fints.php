<?php
// Bank connection through FinTS/HBCI – step 1: connection settings and a test page. Included by index.php (functions only).
// Needs PHP 8.0+ with curl and mbstring. The FinTS library (nemiah/phpFinTS) is bundled in lib/, so no Composer is needed.
// Nothing here books or imports anything: the test only logs in, lists the accounts and shows the last 30 days of bookings.
// The bank PIN is never stored. It is typed for every test (and again with the TAN, because the library does not keep it).

const FINTS_PRESETS = [
    'hvb' => ['HypoVereinsbank', '70020270', 'https://hbci-01.hypovereinsbank.de/bank/hbci'],
    'cb'  => ['Commerzbank', '', 'https://fints.commerzbank.de/fints'],
];
const FINTS_DAYS = 30;        // how far back the test asks for bookings
const FINTS_MAXACC = 6;       // accounts tested per run
const FINTS_ROWS = 15;        // bookings shown per account
const FINTS_WAIT = 900;       // seconds a pending TAN stays valid in the session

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
function fintsProduct(PDO $pdo): string {
    $st = $pdo->prepare("SELECT v FROM settings WHERE k='fints_product'"); $st->execute();
    return trim((string)$st->fetchColumn());
}
function fintsConn(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT * FROM fints_conn WHERE id=?'); $st->execute([$id]);
    return $st->fetch() ?: null;
}
function fintsConns(PDO $pdo): array { return $pdo->query('SELECT * FROM fints_conn ORDER BY name')->fetchAll(); }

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
    if ($S['stage'] === 'accounts') {
        $acc = array_slice(array_values($a->getAccounts()), 0, FINTS_MAXACC);
        $S['acc'] = serialize($acc); $S['idx'] = 0; $S['stage'] = $acc ? 'stmt' : 'done';
        foreach ($acc as $x) $S['res'][] = ['iban' => (string)$x->getIban(), 'bic' => (string)$x->getBic(), 'name' => (string)($x->getProductName() ?: $x->getName()), 'number' => (string)$x->getAccountNumber(),
                                            'err' => '', 'n' => 0, 'in' => 0.0, 'out' => 0.0, 'rows' => []];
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

/** Runs the test as far as it goes. Returns the action that needs a TAN, or null when the whole test is finished. */
function fintsContinue(\Fhp\FinTs $f, array &$S, ?\Fhp\BaseAction $done): ?\Fhp\BaseAction {
    if ($done !== null) fintsAfter($S, $done);
    $to = new DateTimeImmutable('today'); $from = $to->modify('-' . FINTS_DAYS . ' days');
    while ($S['stage'] !== 'done') {
        if ($S['stage'] === 'login') { $a = $f->login(); $what = t('Login'); }
        elseif ($S['stage'] === 'accounts') { $a = \Fhp\Action\GetSEPAAccounts::create(); $f->execute($a); $what = t('Account list'); }
        else {
            $x = fintsAccounts($S)[$S['idx']]; $what = t('Bookings of %s', $S['res'][$S['idx']]['iban']);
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
    if ($S !== null) { fintsKeepLog($S); $view['log'] = $S['log']; }
    $_SESSION['fints_view'] = $view;
    go('bank', '', '&a=fints_result');
}
/** After an action ran: either the TAN page (state kept for the next request) or the result page. */
function fintsFinish(PDO $pdo, \Fhp\FinTs $f, array $S, ?\Fhp\BaseAction $need, array $conn): void {
    if ($need === null) {
        unset($_SESSION['fints_run']);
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
    case 'fints_product':
        $v = trim((string)($_POST['product'] ?? ''));
        $pdo->prepare("INSERT OR REPLACE INTO settings(k, v) VALUES ('fints_product', ?)")->execute([$v]);
        go('bank', $v === '' ? t('Registration number removed.') : t('Registration number saved.'), $back);
    case 'fints_save':
        $v = ['name' => trim((string)($_POST['name'] ?? '')), 'bank_code' => preg_replace('/\s+/', '', (string)($_POST['bank_code'] ?? '')),
              'url' => trim((string)($_POST['url'] ?? '')), 'user_id' => trim((string)($_POST['user_id'] ?? ''))];
        $why = '';
        if ($v['name'] === '') $why = t('Enter a name for this connection.');
        elseif (!preg_match('/^\d{8}$/', $v['bank_code'])) $why = t('The bank code has 8 digits.');
        elseif (!preg_match('~^https://\S+$~i', $v['url'])) $why = t('The FinTS address must start with https://');
        elseif ($v['user_id'] === '') $why = t('Enter the user ID of your online banking.');
        if ($why) go('bank', $why, '&a=fints_edit&id=' . $id, true);
        if ($id && fintsConn($pdo, $id)) $pdo->prepare('UPDATE fints_conn SET name=?, bank_code=?, url=?, user_id=? WHERE id=?')->execute([...array_values($v), $id]);
        else $pdo->prepare('INSERT INTO fints_conn(name, bank_code, url, user_id) VALUES (?,?,?,?)')->execute(array_values($v));
        go('bank', t('Connection saved.'), $back);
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
        unset($_SESSION['fints_run'], $_SESSION['fints_view']);
        go('bank', t('Test cancelled.'), $back);
    case 'fints_run': fintsRun($pdo, $id);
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

function fintsRun(PDO $pdo, int $id): void {
    $back = '&a=fints';
    $conn = fintsConn($pdo, $id) ?: go('bank', t('Record not found.'), $back, true);
    if ($why = fintsReady()) go('bank', $why, $back, true);
    if (fintsProduct($pdo) === '') go('bank', t('Enter the FinTS product registration number first.'), $back, true);
    $pin = (string)($_POST['pin'] ?? '');
    if ($pin === '') go('bank', t('Enter your bank PIN.'), $back, true);
    unset($_SESSION['fints_run'], $_SESSION['fints_view']);
    set_time_limit(240);
    $S = ['conn' => $id, 'stage' => 'login', 'idx' => 0, 'acc' => '', 'res' => [], 'tan' => [], 'log' => []];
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
    if (!$run || time() - $run['time'] > FINTS_WAIT) { unset($_SESSION['fints_run']); go('bank', t('The test is no longer waiting for a TAN. Start it again.'), '&a=fints', true); }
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
    $why = fintsReady(); $prod = fintsProduct($pdo); $mark = fn(bool $ok) => $ok ? '<span style="color:var(--good)">✓</span>' : '<span class="flag">✗</span>';
    echo '<div class="bar"><h1>' . h(t('Bank connection (FinTS)')) . '</h1><a class="btn" href="?p=bank">' . h(t('Back to the bank import')) . '</a></div>'
       . '<p class="note">' . h(t('First step towards fetching payments straight from the bank: set up the connection here and test it. The test only logs in, lists the accounts and shows the last %d days of bookings. Nothing is imported or booked. Your bank PIN is never stored: you type it for every test.', FINTS_DAYS)) . '</p>';
    echo '<div class="card"><h3>' . h(t('Requirements')) . '</h3><table><tbody>'
       . '<tr><td>' . $mark(PHP_VERSION_ID >= 80000) . '</td><td>' . h(t('PHP 8.0 or newer')) . '</td><td class="mute">PHP ' . h(PHP_VERSION) . '</td></tr>'
       . '<tr><td>' . $mark(extension_loaded('curl')) . '</td><td>' . h(t('PHP extension curl')) . '</td><td></td></tr>'
       . '<tr><td>' . $mark(extension_loaded('mbstring')) . '</td><td>' . h(t('PHP extension mbstring')) . '</td><td></td></tr>'
       . '<tr><td>' . $mark(is_file(__DIR__ . '/lib/autoload.php')) . '</td><td>' . h(t('Bundled FinTS library (folder “lib”)')) . '</td><td></td></tr>'
       . '<tr><td>' . $mark($prod !== '') . '</td><td>' . h(t('Product registration number')) . '</td><td></td></tr></tbody></table>'
       . ($why !== '' ? '<p class="flag" style="margin-bottom:0">' . h($why) . '</p>' : '') . '</div>';
    echo '<div class="card"><h3>' . h(t('Product registration number')) . '</h3>'
       . '<form method="post" class="inline" action="?p=bank&amp;a=fints_product">' . csrf()
       . '<input class="inp" name="product" value="' . h($prod) . '" maxlength="40" autocomplete="off" style="width:20rem;max-width:100%" placeholder="' . h(t('Number from Die Deutsche Kreditwirtschaft')) . '"> <button class="primary">' . h(t('Save')) . '</button></form>'
       . '<p class="note" style="margin-bottom:0">' . h(t('The FinTS registration number identifies Tenantry towards your bank. It is not your PIN and not secret.')) . '</p></div>';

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
           . '<form method="post" class="inline" action="?p=bank&amp;a=fints_run&amp;id=' . $i . '">' . csrf()
           . '<input class="inp" type="password" name="pin" required autocomplete="current-password" placeholder="' . h(t('Bank PIN')) . '" style="width:9rem"> '
           . '<button class="primary">' . h(t('Test')) . '</button></form>'
           . '<div style="margin:.75rem 0 0"><form method="post" class="inline" action="?p=bank&amp;a=fints_ping&amp;id=' . $i . '">' . csrf() . '<button class="link">' . h(t('Check address')) . '</button></form> '
           . '<a href="?p=bank&amp;a=fints_edit&amp;id=' . $i . '" style="margin-left:.75rem">' . h(t('Edit')) . '</a>'
           . '<form method="post" class="inline" style="margin-left:.75rem" action="?p=bank&amp;a=fints_delete&amp;id=' . $i . '" onsubmit="return confirm(' . jsq(t('Delete this connection?')) . ')">' . csrf() . '<button class="link danger">' . h(t('Delete')) . '</button></form></div></div>';
    }
    echo '<p class="note">' . h(t('“Check address” only tests whether this computer can reach the bank server and trusts its certificate. No PIN is needed for that.')) . '</p>';
}

function fintsForm(PDO $pdo, int $id): void {
    $c = $id ? fintsConn($pdo, $id) : null;
    if ($id && !$c) { echo '<p class="empty">' . h(t('Record not found.')) . ' <a href="?p=bank&amp;a=fints">' . h(t('Back')) . '</a></p>'; return; }
    $c ??= ['name' => '', 'bank_code' => '', 'url' => '', 'user_id' => ''];
    echo '<div class="bar"><h1>' . h($id ? t('Edit connection') : t('Add connection')) . '</h1></div>'
       . '<form method="post" class="form" action="?p=bank&amp;a=fints_save&amp;id=' . $id . '">' . csrf()
       . '<label class="wide"><span>' . h(t('Bank (fills in the fields below)')) . '</span><select id="fpre"><option value="">' . h(t('Other bank')) . '</option>';
    foreach (FINTS_PRESETS as $k => $p) echo '<option value="' . h($k) . '">' . h($p[0]) . '</option>';
    echo '</select></label>'
       . '<label class="wide"><span>' . h(t('Name of this connection (later used as the “Source” of the payments)')) . '</span><input name="name" id="fname" value="' . h($c['name']) . '" required maxlength="60"></label>'
       . '<label><span>' . h(t('Bank code (BLZ)')) . '</span><input name="bank_code" id="fblz" value="' . h($c['bank_code']) . '" required inputmode="numeric" maxlength="8" pattern="\d{8}"></label>'
       . '<label><span>' . h(t('User ID')) . '</span><input name="user_id" value="' . h($c['user_id']) . '" required autocomplete="off"></label>'
       . '<label class="wide"><span>' . h(t('FinTS address (URL)')) . '</span><input name="url" id="furl" value="' . h($c['url']) . '" required type="url" placeholder="https://"></label>'
       . '<p class="note wide" style="margin:0">' . h(t('User ID: the login name of your online banking (HypoVereinsbank: the direct banking number; Commerzbank: the participant number). Bank code: for HypoVereinsbank 70020270; for Commerzbank the bank code inside your IBAN (digits 5 to 12). For other banks see the list of FinTS addresses at hbci-zka.de.')) . ' ' . h(t('Many banks only allow FinTS after you have requested it in your online banking, and need a day or two to activate it. Commerzbank: request HBCI/FinTS for your authentication method (photoTAN) before the first test.')) . '</p>'
       . '<div class="btns"><button class="primary">' . h(t('Save')) . '</button><a class="btn" href="?p=bank&amp;a=fints">' . h(t('Cancel')) . '</a></div></form>'
       . '<script>(function(){var P=' . json_encode(FINTS_PRESETS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ',s=document.getElementById("fpre");'
       . 's.addEventListener("change",function(){var p=P[s.value];if(!p)return;var n=document.getElementById("fname");if(!n.value)n.value=p[0];'
       . 'if(p[1])document.getElementById("fblz").value=p[1];document.getElementById("furl").value=p[2];});})();</script>';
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
    $cancel = '<form method="post" class="inline" action="?p=bank&amp;a=fints_cancel">' . csrf() . '<button>' . h(t('Cancel')) . '</button></form>';
    echo '<div class="bar"><h1>' . h(t('Test: %s', (string)($v['name'] ?? ''))) . '</h1><a class="btn" href="?p=bank&amp;a=fints">' . h(t('Back to the connections')) . '</a></div>';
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
        echo '<p class="note">' . h(t('This was only a test: nothing was imported. If the bookings above look right, the next step is to feed them into the bank import.')) . '</p>';
    }
    echo fintsLogBox($v['log'] ?? []);
}
