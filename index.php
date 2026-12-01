<?php
// Rental manager – tenants, contracts, payments, payment overview and bank import.
// Requires PHP 7.4+ with PDO SQLite. Keep bank.php, config.php (and, for the bank connection, fints.php and the folder lib) in the same folder as this file.
// The bank connection through FinTS (fints.php) needs PHP 8.0+ with curl and mbstring; without them the rest of the app works as before.

const ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#1d5c73"/><path d="M32 10 6 31h8v22h36V31h8z" fill="#fff"/><path d="M26 53V39a6 6 0 0 1 12 0v14z" fill="#f2b84b"/></svg>';
const ICON_PNG = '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';
if (isset($_GET['icon'])) {   // favicon: needs no login and no session
    header('Cache-Control: public, max-age=604800');
    if ($_GET['icon'] === 'png') { header('Content-Type: image/png'); echo base64_decode(ICON_PNG); }
    else { header('Content-Type: image/svg+xml'); echo ICON_SVG; }
    exit;
}

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
$cfg = require __DIR__ . '/config.php';

const APP_NAME = 'Tenantry';

/* ---------- language: the English texts in the code are the source; lang_de.php translates them (a missing entry simply stays English) ---------- */
$I18N = ['lang' => 'en', 'dict' => []];
function langAvailable(): bool { return is_file(__DIR__ . '/lang_de.php'); }
function langDict(string $l): array {
    static $c = [];
    if ($l !== 'de' || !langAvailable()) return [];
    if (!isset($c[$l])) { $d = @include __DIR__ . '/lang_de.php'; $c[$l] = is_array($d) ? $d : []; }
    return $c[$l];
}
function setLang(string $l): void {
    global $I18N;
    $d = $l === 'de' ? langDict('de') : [];
    $I18N['lang'] = $d ? 'de' : 'en'; $I18N['dict'] = $d;
}
function lang(): string { global $I18N; return $I18N['lang'] ?? 'en'; }
function setLangCookie(string $l): void {
    if (!headers_sent()) setcookie('lang', $l, ['expires' => time() + 31536000, 'samesite' => 'Lax', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS'])]);
}
/** Translates an English text. With arguments it is passed through sprintf (write "%%" for a literal percent sign then; "%1$s" lets a translation reorder). */
function t(string $s, ...$a): string {
    global $I18N;
    $r = $s;
    if (($I18N['lang'] ?? 'en') === 'de') {
        if (isset($I18N['dict'][$s])) $r = $I18N['dict'][$s];
        elseif (($f = getenv('RENTALS_I18N_LOG')) !== false && $f !== '') @file_put_contents($f, $s . "\n", FILE_APPEND);
    }
    if (($p = strpos($r, "\x04")) !== false) $r = substr($r, $p + 1);   // "context\x04text": the context only keeps equal English words apart that need different translations
    return $a ? vsprintf($r, $a) : $r;
}
/** Singular/plural: picks the text by the number and passes the arguments on to t(). */
function tn(int $n, string $one, string $many, ...$a): string { return t($n === 1 ? $one : $many, ...$a); }
/** A text in a given language, whatever the current one is (used to accept German and English column headers in imports). */
function tl(string $s, string $l): string { $d = langDict($l); return $d[$s] ?? $s; }
/** A text as JavaScript string inside an HTML attribute (onsubmit="return confirm(…)"). */
function jsq(string $s): string { return h(json_encode($s, JSON_UNESCAPED_UNICODE)); }
function entOne(array $ent): string { return t($ent['one']); }
function entPlural(array $ent): string { return t(strtolower($ent['label'])); }
{
    $l = (string)($_COOKIE['lang'] ?? $cfg['language'] ?? '');
    setLang($l === 'de' ? 'de' : 'en');
}

/* Show what went wrong instead of a blank page (details only after login). */
function crashPage(string $what, string $where): void {
    error_log(APP_NAME . ': ' . $what . ' at ' . $where);
    if (!headers_sent()) http_response_code(500);
    echo '<div style="font:16px/1.5 system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:1rem 1.25rem;border-left:4px solid #b3322a;background:#fff;color:#1d2a2e"><b>Something went wrong.</b>';
    if (!empty($_SESSION['ok'])) echo '<p style="margin:.5rem 0 0">' . htmlspecialchars($what, ENT_QUOTES, 'UTF-8') . '</p><p style="margin:.5rem 0 0;color:#667579;font-size:.9rem">'
        . htmlspecialchars($where . ' · PHP ' . PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '</div>';
}
set_exception_handler(function (Throwable $e) { crashPage(get_class($e) . ': ' . $e->getMessage(), basename($e->getFile()) . ' line ' . $e->getLine()); });
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) crashPage($e['message'], basename($e['file']) . ' line ' . $e['line']);
});

/* ---------- helpers ---------- */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($v): string { global $cfg; return number_format((float)$v, 2, ',', '.') . ' ' . $cfg['currency']; }
function dmy($d): string { return $d ? date('d.m.Y', strtotime($d)) : ''; }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
function csrf(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function go(string $p, string $msg = '', string $q = '', bool $err = false) {
    $_SESSION['flash'] = $msg; $_SESSION['flash_err'] = $err;
    header('Location: index.php?p=' . $p . $q); exit;
}
const LISTPAGE = 50;   // rows per batch when a list is scrolled
const NAV = ['overview' => 'Overview', 'tenants' => 'Tenants', 'objects' => 'Objects', 'contracts' => 'Contracts', 'payments' => 'Payments', 'bank' => 'Bank import', 'ignore_rules' => 'Settings'];

const CSS = <<<'CSS'
:root{--bg:#f2f4f3;--panel:#fff;--ink:#1d2a2e;--mute:#667579;--line:#d9dfdd;--accent:#1d5c73;--bad:#b3322a;--badbg:#f8e4e2;--good:#2b7a4b;--goodbg:#e0f0e6;--warnbg:#fbeea6}
@media(prefers-color-scheme:dark){:root{--bg:#141b1d;--panel:#1c2528;--ink:#e6ecea;--mute:#93a3a7;--line:#2f3c40;--accent:#6bb5d0;--bad:#f08a80;--badbg:#3a2220;--good:#7fd1a0;--goodbg:#1d3427;--warnbg:#51451a}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 "Avenir Next","Segoe UI",system-ui,sans-serif}
nav{display:flex;gap:.25rem;align-items:center;flex-wrap:wrap;padding:.5rem 1.25rem;background:var(--panel);border-bottom:1px solid var(--line)}
nav b{margin-right:1rem}nav a{padding:.4rem .7rem;color:var(--ink);text-decoration:none;border-bottom:2px solid transparent}
nav a.on{border-color:var(--accent);font-weight:600}nav .out{margin-left:auto;color:var(--mute)}
main{max-width:1100px;margin:0 auto;padding:1.5rem 1.25rem}
h1{font-size:1.6rem;margin:0 0 1rem;letter-spacing:-.01em}
.bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem 1rem;margin-bottom:1rem}.bar h1,.bar h2{margin:0}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;background:var(--panel);border:1px solid var(--line)}
th,td{padding:.6rem .75rem;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}
th{font-weight:600;color:var(--mute);font-size:.9rem}
.num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.act{white-space:nowrap;text-align:right}.act form{display:inline}.act a{margin-right:.75rem}
a{color:var(--accent)}
.btn,button{font:inherit;cursor:pointer;border:1px solid var(--line);background:var(--panel);color:var(--ink);padding:.45rem .9rem;border-radius:4px;text-decoration:none}
.btn.primary,button.primary{background:var(--accent);border-color:var(--accent);color:#fff}
@media(prefers-color-scheme:dark){.btn.primary,button.primary{color:#0d1618}}
button.link{border:0;background:none;padding:0;color:var(--accent)}button.danger{color:var(--bad)}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.flash{background:var(--goodbg);border-left:4px solid var(--good);padding:.6rem .9rem;margin-bottom:1rem}
.empty{color:var(--mute);padding:2rem 0}
.errs{background:var(--badbg);border-left:4px solid var(--bad);padding:.6rem .9rem;margin-bottom:1rem}.errs ul{margin:.4rem 0 0;padding-left:1.25rem}
h2{font-size:1.2rem;margin:2rem 0 .75rem}
.card{background:var(--panel);border:1px solid var(--line);padding:1rem 1.25rem;margin-bottom:1rem}.card h3{margin:0 0 .5rem;font-size:1rem}
.card table{border:0}.card .form{border:0;padding:1rem 0 0;max-width:none}
.form label.inline{flex-direction:row;align-items:center;gap:.5rem}.form input[type=checkbox]{width:auto}
.chk{display:flex;flex-wrap:wrap;gap:.25rem 1.25rem}
details{margin:1rem 0}summary{cursor:pointer;font-weight:600;padding:.4rem 0}.live{margin:0;font-size:.9rem}
.chip{font-size:.85rem;padding:.1rem .65rem;border-radius:99px;margin:0 .35rem .35rem 0;background:var(--bg)}
.wrap{white-space:normal;word-break:break-word;max-width:420px}.flag{color:var(--bad);font-size:.85rem}.mute{color:var(--mute)}
.grp .form{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}.grp .form .wide{grid-column:1/-1}
.card form.inline{display:inline}.card .scroll{margin-bottom:.75rem}
@media(max-width:640px){.grp .form{grid-template-columns:1fr}}
.form{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1rem;background:var(--panel);border:1px solid var(--line);padding:1.25rem;max-width:760px}
.form label{display:flex;flex-direction:column;gap:.25rem}.form .wide,.form .btns{grid-column:1/-1}.form span{font-size:.9rem;color:var(--mute)}
.form input,.form select,.form textarea{font:inherit;padding:.5rem;border:1px solid var(--line);border-radius:4px;background:var(--bg);color:var(--ink)}
.err{color:var(--bad);font-style:normal;font-size:.9rem}.btns{display:flex;flex-wrap:wrap;gap:.5rem}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem;margin-bottom:1.25rem}
.stat{padding:1rem 1.25rem;background:var(--panel);border:1px solid var(--line);border-left-width:6px}
.stat b{display:block;font-size:2rem;line-height:1.2;font-variant-numeric:tabular-nums}
.stat.bad{border-left-color:var(--bad)}.stat.bad b{color:var(--bad)}.stat.good{border-left-color:var(--good)}.stat.good b{color:var(--good)}
tr.behind td:first-child{box-shadow:inset 4px 0 var(--bad)}tr.ok td:first-child{box-shadow:inset 4px 0 var(--good)}tr.old td:first-child{box-shadow:inset 4px 0 var(--line)}
.badge{padding:.1rem .6rem;border-radius:99px;font-size:.875rem;font-weight:600}
.badge.bad{background:var(--badbg);color:var(--bad)}.badge.good{background:var(--goodbg);color:var(--good)}
.bal{font-size:1.1rem;font-weight:600}.bal.bad{color:var(--bad)}.bal.good{color:var(--good)}
small,.note{color:var(--mute)}.note{margin-top:1rem;font-size:.9rem;max-width:70ch}
.login{max-width:340px;margin:12vh auto;padding:0 1rem}.login .form{display:flex;flex-direction:column}
.find{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem}
.find input[type=search],.find select{font:inherit;padding:.45rem .6rem;border:1px solid var(--line);border-radius:4px;background:var(--panel);color:var(--ink)}
.find input[type=search]{flex:1 1 16rem;min-width:0}.find select{flex:0 1 16rem;min-width:0}
.more{text-align:center;padding:1rem 0}
td.empty{text-align:center;padding:2rem .75rem}
button.name{font-weight:600;text-align:left}
button.name::before{content:"\25B8";display:inline-block;width:1.1em;color:var(--mute)}
button.name[aria-expanded=true]::before{content:"\25BE"}
tr.detail>td{background:var(--bg);padding:.75rem 1rem 1rem}
.ledger p{margin:0 0 .5rem;font-size:.9rem}.ledger .scroll{margin:0}
.ledger table{font-size:.92rem}.ledger th,.ledger td{padding:.4rem .6rem}
.ledger .neg{color:var(--bad)}.ledger tfoot td{font-weight:600}
.ledger tr.open td{color:var(--mute);font-style:italic}
.badge.off{background:var(--bg);color:var(--mute);border:1px solid var(--line)}
details.former{margin:1.25rem 0}details.former table{margin-top:.5rem}
.hint{background:var(--panel);border:1px solid var(--line);border-left:4px solid var(--accent);padding:.6rem .9rem;margin-bottom:1rem}
a.stat{color:inherit;text-decoration:none}.stat.off{border-left-color:var(--line)}.stat.off b{color:var(--mute)}
table.mig input:not([type]),table.mig input[type=text]{font:inherit;padding:.35rem .5rem;border:1px solid var(--line);border-radius:4px;background:var(--bg);color:var(--ink);width:100%;min-width:9rem}
table.mig td:first-child{width:1%}table.mig small{display:block;max-width:46ch}
.feechg{max-width:760px;margin-top:1.5rem}.feechg table{margin-bottom:1rem}
.feeadd{display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end}.feeadd label{display:flex;flex-direction:column;gap:.25rem}
.feeadd span{font-size:.9rem;color:var(--mute)}
.feeadd input{font:inherit;padding:.5rem;border:1px solid var(--line);border-radius:4px;background:var(--bg);color:var(--ink)}
.cb{position:relative;display:inline-block;vertical-align:middle;max-width:100%}
.form .cb,.grp .cb{display:block}
.find .cb{flex:0 1 16rem;min-width:0}
.cb>.cb-in{width:100%;min-width:9rem;font:inherit;padding:.5rem 1.9rem .5rem .5rem;border:1px solid var(--line);border-radius:4px;background:var(--bg);color:var(--ink);text-overflow:ellipsis}
.find .cb>.cb-in{min-width:0;padding:.45rem 1.9rem .45rem .6rem;background:var(--panel)}
.cb>.cb-in::placeholder{color:var(--mute);opacity:1}.cb>.cb-in:disabled{opacity:.6}
.cb::after{content:"";position:absolute;right:.75rem;top:50%;width:.4rem;height:.4rem;margin-top:-.3rem;border:solid var(--mute);border-width:0 2px 2px 0;transform:rotate(45deg);pointer-events:none}
.cb>select.cb-nat{position:absolute;left:0;bottom:0;width:100%;height:1px;opacity:0;pointer-events:none;border:0;padding:0;margin:0}
.cb-pop{position:fixed;z-index:60;overflow:auto;overscroll-behavior:contain;background:var(--panel);color:var(--ink);border:1px solid var(--line);border-radius:4px;box-shadow:0 6px 20px rgba(0,0,0,.2);padding:.25rem 0}
.cb-pop[hidden]{display:none}
.cb-grp{padding:.4rem .75rem .15rem;font-size:.8rem;font-weight:600;color:var(--mute)}
.cb-opt{padding:.4rem .75rem;cursor:pointer;overflow-wrap:anywhere}.cb-opt.in{padding-left:1.25rem}.cb-opt.sel{font-weight:600}
.cb-opt.hot{background:var(--accent);color:var(--panel)}
.cb-msg{padding:.4rem .75rem;color:var(--mute);font-size:.9rem}
.ttl{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem 1.25rem}.ttl h1,.ttl h2{margin:0}
.seg{display:inline-flex;border:1px solid var(--line);border-radius:4px;overflow:hidden}
.seg a{padding:.3rem .9rem;color:var(--ink);text-decoration:none;background:var(--panel)}.seg a+a{border-left:1px solid var(--line)}
.seg a.on{background:var(--accent);border-color:var(--accent);color:#fff;font-weight:600}
@media(prefers-color-scheme:dark){.seg a.on{color:#0d1618}}
.ynav{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:.25rem 0 .5rem}
.ynav b{font-size:1.3rem;min-width:4.5rem;text-align:center;font-variant-numeric:tabular-nums}
main:has(.ytab){max-width:1600px}
.inp{font:inherit;padding:.4rem;border:1px solid var(--line);border-radius:4px;background:var(--bg);color:var(--ink)}
.tanimg{image-rendering:pixelated;width:300px;max-width:100%;background:#fff;padding:.5rem;border:1px solid var(--line)}
.log{white-space:pre-wrap;word-break:break-all;font:12px/1.4 ui-monospace,Consolas,monospace;max-height:24rem;overflow:auto;background:var(--panel);border:1px solid var(--line);padding:.6rem}
.ytab{font-size:.92rem}.ytab th,.ytab td{padding:.45rem .5rem}.ytab th.num{text-align:right}
.ytab th:first-child,.ytab td:first-child{position:sticky;left:0;z-index:1;background:var(--panel);box-shadow:1px 0 var(--line);min-width:7.5rem;max-width:15rem;padding-left:.75rem}
.ytab tfoot td{font-weight:600;border-top:2px solid var(--line)}.ytab td.tot,.ytab th.tot{font-weight:600;border-left:1px solid var(--line)}
.ytab .neg{color:var(--bad)}.ytab td.late{background:var(--warnbg)}
.sw{display:inline-block;width:.9em;height:.9em;background:var(--warnbg);border:1px solid var(--mute);vertical-align:-.1em;margin-right:.35em}
.ytab .dnote{margin:0 0 .4rem;font-size:.9rem}
.ytab button.cell{font:inherit;font-variant-numeric:tabular-nums;padding:.1rem .3rem;border-radius:3px;border-color:transparent;background:none;color:var(--ink);text-decoration:underline dotted var(--mute);text-underline-offset:.2em}
.ytab button.cell.nil{text-decoration:none}.ytab button.cell:hover{background:var(--bg)}.ytab button.cell[aria-expanded=true]{background:var(--bg);box-shadow:inset 0 0 0 2px var(--accent)}
.ytab tr.detail>td{position:static;box-shadow:none;max-width:none;background:var(--bg);padding:.6rem .75rem .9rem}
.ytab .dd{position:sticky;left:.75rem;width:calc(100vw - 4.5rem);max-width:62rem}
.ytab .dd h4{margin:.5rem 0 .25rem;font-size:.95rem}.ytab .dd h4:first-child{margin-top:0}
.ytab .dd table{font-size:.9rem;min-width:36rem}.ytab .dd th,.ytab .dd td{position:static;box-shadow:none;max-width:none;padding:.35rem .6rem}
.ytab .dd td.num{text-align:right}
CSS;

/** Searchable drop-downs (a text field with a pop-up list instead of every <select>) and the tenant/contract link in forms. Runs at the end of every page. */
const COMBO_JS = <<<'JS'
(function () {
  'use strict';
  var T = @@TEXTS@@, MAXSHOW = 200, pop = null, cur = null, uid = 0;   // one shared pop-up list; "cur" is the combobox that owns it right now

  /** Lower case without accents, so that "muller" finds "Müller". */
  function fold(s) {
    s = String(s).toLowerCase().replace(/ß/g, 'ss');
    return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s;
  }
  function el(cls, text) { var d = document.createElement('div'); d.className = cls; if (text !== undefined) d.textContent = text; return d; }
  function popup() {
    if (pop) return pop;
    pop = el('cb-pop'); pop.setAttribute('role', 'listbox'); pop.hidden = true;
    pop.addEventListener('mousedown', function (e) {   // a click in the list must not take the focus away from the field
      e.preventDefault();
      var d = e.target.closest ? e.target.closest('.cb-opt') : null;
      if (d && cur) cur.pick(+d.getAttribute('data-i'));
    });
    pop.addEventListener('mousemove', function (e) {
      var d = e.target.closest ? e.target.closest('.cb-opt') : null;
      if (d && cur) cur.hot(+d.getAttribute('data-i'), false);
    });
    document.body.appendChild(pop);
    return pop;
  }

  function enhance(sel) {
    var wrap = document.createElement('span'), inp = document.createElement('input'),
        id = 'cb' + (++uid), req = sel.required, typed = false, fresh = false, items = [], act = -1, api = { note: '' };
    wrap.className = 'cb';
    inp.type = 'text'; inp.className = 'cb-in'; inp.autocomplete = 'off'; inp.spellcheck = false;
    inp.setAttribute('autocapitalize', 'off'); inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-autocomplete', 'list');
    inp.setAttribute('aria-expanded', 'false'); inp.setAttribute('aria-controls', id);
    if (sel.getAttribute('aria-label')) inp.setAttribute('aria-label', sel.getAttribute('aria-label'));
    inp.required = req; sel.required = false;   // the visible field carries the "required" check, because a hidden field cannot show the message
    sel.className += ' cb-nat'; sel.tabIndex = -1; sel.setAttribute('aria-hidden', 'true');
    sel.parentNode.insertBefore(wrap, sel); wrap.appendChild(inp); wrap.appendChild(sel);
    sel._cb = api;

    function optList() {   // the current choices of the real select; hidden or disabled ones are left out
      var out = [];
      function add(o, g) {
        if (o.hidden || o.disabled) return;
        out.push({ el: o, v: o.value, t: o.textContent, g: g ? g.label : null, pre: !!(g && g.hasAttribute('data-pre')) });
      }
      [].forEach.call(sel.children, function (c) {
        if (c.tagName === 'OPTGROUP') { if (!c.hidden) [].forEach.call(c.children, function (o) { add(o, c); }); } else add(c, null);
      });
      return out;
    }
    function emptyOpt() { for (var i = 0; i < sel.options.length; i++) if (sel.options[i].value === '') return sel.options[i]; return null; }
    function labelOf(o) { return o.pre && o.g ? o.g + ' · ' + o.t : o.t; }
    function matches() {
      var q = typed ? fold(inp.value).split(/\s+/).filter(Boolean) : [];
      return optList().filter(function (o) {
        if (o.v === '') return !q.length && !req;
        var h = fold((o.g ? o.g + ' ' : '') + o.t);
        return q.every(function (w) { return h.indexOf(w) >= 0; });
      });
    }
    function sync() {   // show what the real select holds
      var o = sel.options[sel.selectedIndex], e = emptyOpt(), g = o && o.parentNode.tagName === 'OPTGROUP' ? o.parentNode : null;
      inp.value = !o || o.value === '' ? '' : (g && g.hasAttribute('data-pre') ? g.label + ' · ' : '') + o.textContent;
      inp.placeholder = e ? e.textContent : '';
      inp.disabled = sel.disabled; typed = false;
    }
    function choose(o) {
      var before = sel.selectedIndex; o.el.selected = true;
      if (sel.selectedIndex !== before) sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    function setAct(i, scroll) {
      var p = popup(), old = p.querySelector('.cb-opt.hot'), n = p.querySelector('.cb-opt[data-i="' + i + '"]');
      if (old) old.classList.remove('hot');
      act = i;
      if (n) { n.classList.add('hot'); inp.setAttribute('aria-activedescendant', n.id); if (scroll) n.scrollIntoView({ block: 'nearest' }); }
      else inp.removeAttribute('aria-activedescendant');
    }
    function draw() {
      var p = popup(), last = null;
      p.id = id; p.textContent = '';
      items.forEach(function (o, i) {
        if (i >= MAXSHOW) return;
        if (o.g && o.g !== last) p.appendChild(el('cb-grp', o.g));
        last = o.g;
        var d = el('cb-opt' + (o.g ? ' in' : '') + (o.el.selected ? ' sel' : ''), o.t);
        d.id = id + '-' + i; d.setAttribute('role', 'option'); d.setAttribute('aria-selected', o.el.selected ? 'true' : 'false'); d.setAttribute('data-i', i);
        p.appendChild(d);
      });
      if (!items.length) p.appendChild(el('cb-msg', T.nomatch));
      if (items.length > MAXSHOW) p.appendChild(el('cb-msg', T.more));
      if (api.note) p.appendChild(el('cb-msg', api.note));
    }
    function place() {
      var p = popup(), r = inp.getBoundingClientRect(), vv = window.visualViewport,
          vw = document.documentElement.clientWidth, top = vv ? vv.offsetTop : 0, bottom = vv ? vv.offsetTop + vv.height : window.innerHeight,
          w = Math.min(Math.max(r.width, 220), vw - 16), below = bottom - r.bottom - 8, above = r.top - top - 8;
      p.style.width = w + 'px'; p.style.left = Math.max(8, Math.min(r.left, vw - w - 8)) + 'px';
      if (below < 180 && above > below) { p.style.top = 'auto'; p.style.bottom = (window.innerHeight - r.top + 2) + 'px'; p.style.maxHeight = Math.min(300, above) + 'px'; }
      else { p.style.bottom = 'auto'; p.style.top = (r.bottom + 2) + 'px'; p.style.maxHeight = Math.min(300, Math.max(120, below)) + 'px'; }
    }
    function open() {
      var i;
      if (cur && cur !== api) cur.close();
      if (!typed) inp.select();   // opened by click or arrow key: what is typed next replaces the shown text
      cur = api; items = matches(); draw(); place(); popup().hidden = false; inp.setAttribute('aria-expanded', 'true');
      if (typed) { for (i = 0; i < items.length && items[i].v === ''; i++); act = i < items.length ? i : -1; }
      else { act = -1; items.forEach(function (o, k) { if (o.el.selected && act < 0) act = k; }); if (act < 0 && items.length) act = 0; }
      setAct(act, true);
    }
    function close() {
      if (cur === api) { popup().hidden = true; cur = null; }
      inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant');
    }
    function move(d) {
      if (!items.length) return;
      var i = Math.max(0, Math.min(items.length - 1, (act < 0 ? 0 : act) + d));
      setAct(Math.min(i, MAXSHOW - 1), true);
    }
    sel.addEventListener('change', sync);   // somebody else (an extension, a script) changed the real select: show it
    api.sync = sync; api.close = close; api.place = place;
    api.hot = function (i) { if (i !== act) setAct(i, false); };
    api.pick = function (i) { var o = items[i]; if (!o) return; choose(o); sync(); close(); };

    inp.addEventListener('focus', function () { inp.select(); fresh = true; });   // typing replaces the old text; the mouse-up that ends the first click must not undo the selection
    inp.addEventListener('mouseup', function (e) { if (fresh) { e.preventDefault(); fresh = false; } });
    inp.addEventListener('click', function () { if (cur !== api) open(); });
    inp.addEventListener('input', function () { typed = true; open(); });
    inp.addEventListener('keydown', function (e) {
      var k = e.key, isOpen = cur === api;
      if (k === 'ArrowDown' || k === 'ArrowUp') { e.preventDefault(); if (!isOpen) open(); else move(k === 'ArrowDown' ? 1 : -1); }
      else if ((k === 'PageDown' || k === 'PageUp') && isOpen) { e.preventDefault(); move(k === 'PageDown' ? 8 : -8); }
      else if (k === 'Enter' && isOpen) { e.preventDefault(); if (act >= 0) api.pick(act); }
      else if (k === 'Escape' && isOpen) { e.preventDefault(); e.stopPropagation(); sync(); close(); }
    });
    inp.addEventListener('blur', function () {   // leaving the field: take over what was typed if it is unambiguous, otherwise go back to the chosen value
      if (typed) {
        var v = inp.value.trim(), e = emptyOpt();
        if (v === '') { if (!req && e) choose({ el: e }); }
        else {
          var m = matches().filter(function (o) { return o.v !== ''; }), x = m.filter(function (o) { return fold(labelOf(o)) === fold(v); });
          if (x.length === 1) choose(x[0]); else if (m.length === 1) choose(m[0]);
        }
      }
      sync(); close();
    });
    sync();
  }

  [].forEach.call(document.querySelectorAll('select:not([multiple]):not([data-native])'), enhance);
  window.addEventListener('resize', function () { if (cur) cur.place(); });
  window.addEventListener('scroll', function (e) { if (cur && e.target !== pop) cur.place(); }, true);
  window.addEventListener('pageshow', function () { [].forEach.call(document.querySelectorAll('select.cb-nat'), function (s) { s._cb.sync(); }); });

  /** Forms with a tenant and a contract field (data-tc="tenant_field contract_field"): a tenant limits the contracts, a contract sets the tenant. */
  [].forEach.call(document.querySelectorAll('form[data-tc]'), function (f) {
    var n = f.getAttribute('data-tc').split(' '), ts = f.elements[n[0]], cs = f.elements[n[1]], only = null;
    if (!ts || !cs) return;
    function show(s) { if (s._cb) s._cb.sync(); }
    function limit() {   // only the contracts of the chosen tenant (a contract that is already chosen always stays in the list)
      [].forEach.call(cs.options, function (o) { o.hidden = !!only && o.value !== '' && o.getAttribute('data-tenant') !== only && !o.selected; });
      [].forEach.call(cs.querySelectorAll('optgroup'), function (g) { g.hidden = ![].some.call(g.children, function (o) { return !o.hidden; }); });
      if (cs._cb) cs._cb.note = only ? T.limit : '';
    }
    ts.addEventListener('change', function () {
      only = ts.value || null;
      var o = cs.options[cs.selectedIndex];
      if (only && cs.value !== '' && o.getAttribute('data-tenant') !== only) { cs.value = ''; show(cs); }   // that contract belongs to somebody else
      limit();
    });
    cs.addEventListener('change', function () {
      var o = cs.options[cs.selectedIndex], t = o ? o.getAttribute('data-tenant') : null;
      if (cs.value !== '' && t && ts.value !== t) { ts.value = t; show(ts); }
    });
    only = ts.value || null; limit();
  });
})();
JS;

function head(string $title, string $active = '', bool $nav = true): void {
    echo '<!doctype html><html lang="' . lang() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . h($title) . ' – ' . APP_NAME . '</title><link rel="icon" type="image/svg+xml" href="index.php?icon=svg"><link rel="icon" type="image/png" sizes="192x192" href="index.php?icon=png">'
        . '<link rel="apple-touch-icon" href="index.php?icon=png"><style>' . CSS . '</style></head><body>';
    if ($nav) {
        echo '<nav><b>' . APP_NAME . '</b>';
        foreach (NAV as $k => $label) echo '<a href="?p=' . $k . '"' . ($active === $k ? ' class="on"' : '') . '>' . h(t($label)) . '</a>';
        echo '<a class="out" href="?logout=1">' . t('Log out') . '</a></nav>';
    }
    echo '<main>';
}
function foot(): void {
    echo '</main><script>' . strtr(COMBO_JS, ['@@TEXTS@@' => json_encode(['nomatch' => t('No matches.'), 'more' => t('More results: keep typing to narrow down.'),
        'limit' => t('Only the contracts of the chosen tenant are shown.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)]) . '</script></body></html>';
}

/** Settings page, top: language of the user interface (saved in the database; a cookie remembers it for the login page). */
function languageCard(): void {
    echo '<h1>' . h(t('Settings')) . '</h1><div class="card"><h3>' . h(t('Language')) . '</h3>'
       . '<form method="post" class="inline" action="?p=ignore_rules&amp;a=lang">' . csrf()
       . '<label>' . h(t('Language of the user interface')) . ' <select name="language" style="font:inherit;padding:.4rem">'
       . '<option value="en"' . (lang() === 'en' ? ' selected' : '') . '>English</option>'
       . '<option value="de"' . (lang() === 'de' ? ' selected' : '') . '>Deutsch</option></select></label> '
       . '<button class="primary">' . h(t('Save')) . '</button></form>';
    if (!langAvailable()) echo '<p class="note" style="margin-bottom:0">' . h(t('The German texts (lang_de.php) are missing next to index.php, so the pages stay in English.')) . '</p>';
    echo '</div>';
}

/** Settings page, second card: how many days at the end of a month count for the next month in the year table. */
function yearSettingsCard(PDO $pdo): void {
    echo '<div class="card"><h3>' . h(t('Year table')) . '</h3>'
       . '<form method="post" class="inline" action="?p=ignore_rules&amp;a=cutoff">' . csrf()
       . '<label>' . h(t('Days at the end of a month that count for the next month')) . ' <input type="number" name="days" min="0" max="15" step="1" required value="' . cutoffDays($pdo) . '" style="font:inherit;padding:.4rem;width:5rem"></label> '
       . '<button class="primary">' . h(t('Save')) . '</button></form>'
       . '<p class="note" style="margin-bottom:0">' . h(t('Rent is usually paid at the end of the month for the month to come. A payment made in the last days of a month is therefore shown in the next month of the year table (Payments → Year). 0 switches this off.')) . '</p></div>';
}

/* ---------- entity definitions: field => [label, type, mandatory, extra] ---------- */
$tn = "COALESCE(t.last_name||COALESCE(', '||t.first_name,''), t2.last_name||COALESCE(', '||t2.first_name,''), '')";   // tenant of a payment: direct, else via its contract
$curFee = "COALESCE((SELECT f.fee FROM contract_fees f WHERE f.contract_id=c.id AND f.valid_from<='" . date('Y-m-d') . "' ORDER BY f.valid_from DESC LIMIT 1), c.fee)";   // rent in force today
$today = date('Y-m-d');
$dm = fn(string $c): string => "substr($c,9,2)||'.'||substr($c,6,2)||'.'||substr($c,1,4)";   // dd.mm.yyyy inside SQL
$cur = "c.object_id=o.id AND c.start_date<='$today' AND (c.end_date IS NULL OR c.end_date>='$today')";   // contract running today (ends today = still running)
$E = [
  'tenants' => [
    'label' => 'Tenants', 'one' => 'tenant',
    'fields' => [
      'title'      => ['Title', 'select', false, ['Mr' => 'Mr', 'Mrs' => 'Mrs']],
      'first_name' => ['First name', 'text', false],
      'last_name'  => ['Last name', 'text', true],
      'street'     => ['Street', 'text', true],
      'street_nr'  => ['Street nr', 'text', true],
      'zipcode'    => ['Zip code', 'text', true],
      'city'       => ['City', 'text', true],
      'phone'      => ['Phone', 'text', false],
      'mobile'     => ['Mobile', 'text', false],
      'email'      => ['Email', 'email', false],
      'remarks'    => ['Remarks', 'textarea', false],
      'patterns'   => ['Match patterns (regex, one per line)', 'regex', false],
    ],
    // Lists: "_s" is the text the search looks in, "_t" the tenant for the tenant filter; 'order' is applied after filtering.
    'sql'  => "SELECT id, COALESCE(CASE title WHEN 'Mr' THEN {T:Mr} WHEN 'Mrs' THEN {T:Mrs} ELSE title END||' ','')||COALESCE(first_name||' ','')||last_name AS name, street||' '||street_nr||', '||zipcode||' '||city AS address,
               COALESCE(mobile,'') AS mobile, COALESCE(email,'') AS email,
               COALESCE(CASE title WHEN 'Mr' THEN {T:Mr} WHEN 'Mrs' THEN {T:Mrs} ELSE title END||' ','')||COALESCE(first_name||' ','')||last_name||' '||street||' '||street_nr||' '||zipcode||' '||city||' '||COALESCE(mobile,'')||' '||COALESCE(email,'') AS _s,
               last_name||char(1)||COALESCE(first_name,'') AS _o, CASE WHEN id IN ({FORMER}) THEN 1 ELSE 0 END AS _f
               FROM tenants",
    'order' => 'ukey(_o), id', 'flagBadge' => 'Former',
    'statusFilter' => ['all' => 'All tenants', 'opts' => ['current' => ['Current tenants', '_f = 0'], 'former' => ['Former tenants', '_f = 1']]],
    'cols' => ['name' => ['Name', 'text'], 'address' => ['Address', 'text'], 'mobile' => ['Mobile', 'text'], 'email' => ['Email', 'text']],
  ],
  'objects' => [
    'label' => 'Objects', 'one' => 'object', 'unique' => ['objects', 'title'],
    'fields' => [
      'title'       => ['Title (e.g. Garage 3)', 'text', true],
      'type'        => ['Type (e.g. Garage, Apartment)', 'suggest', false, 'type', ['Garage', 'Apartment', 'Land', 'Garden']],
      'description' => ['Description', 'textarea', false],
    ],
    // status: rented to … / vacant … (today); _f = 1 means vacant today
    'sql'  => "SELECT id, title, COALESCE(type,'') AS type,
               replace(replace(CASE WHEN length(COALESCE(description,''))>90 THEN substr(description,1,90)||'…' ELSE COALESCE(description,'') END,char(13),' '),char(10),' ') AS description,
               CASE WHEN _cur IS NOT NULL THEN {T:Rented to}||' '||_cur||COALESCE(' '||{T:until}||' '||{$dm('_cend')},'')||CASE WHEN _ncur>1 THEN ' (+'||(_ncur-1)||' '||{T:overlapping}||')' ELSE '' END
                    WHEN _next IS NOT NULL THEN {T:Vacant, rented to}||' '||_nextn||' '||{T:from}||' '||{$dm('_next')}
                    WHEN _last IS NOT NULL THEN {T:Vacant since}||' '||{$dm("date(_last,'+1 day')")}
                    ELSE {T:Never rented} END AS status,
               CASE WHEN _cur IS NULL THEN 1 ELSE 0 END AS _f,
               title||' '||COALESCE(type,'')||' '||COALESCE(description,'')||' '||COALESCE(_cur,'')||' '||COALESCE(_nextn,'') AS _s
               FROM (SELECT o.id, o.title, o.type, o.description,
                 (SELECT t.last_name||COALESCE(', '||t.first_name,'') FROM contracts c JOIN tenants t ON t.id=c.tenant_id WHERE $cur ORDER BY c.start_date DESC, c.id DESC LIMIT 1) AS _cur,
                 (SELECT c.end_date FROM contracts c WHERE $cur ORDER BY c.start_date DESC, c.id DESC LIMIT 1) AS _cend,
                 (SELECT COUNT(*) FROM contracts c WHERE $cur) AS _ncur,
                 (SELECT c.start_date FROM contracts c WHERE c.object_id=o.id AND c.start_date>'$today' ORDER BY c.start_date LIMIT 1) AS _next,
                 (SELECT t.last_name FROM contracts c JOIN tenants t ON t.id=c.tenant_id WHERE c.object_id=o.id AND c.start_date>'$today' ORDER BY c.start_date LIMIT 1) AS _nextn,
                 (SELECT MAX(c.end_date) FROM contracts c WHERE c.object_id=o.id AND c.end_date<'$today') AS _last
                 FROM objects o)",
    'order' => 'natkey(title), id',
    'statusFilter' => ['all' => 'All objects', 'opts' => ['rented' => ['Rented today', '_f = 0'], 'vacant' => ['Vacant today', '_f = 1']]],
    'cols' => ['title' => ["objects\x04Title", 'text'], 'type' => ['Type', 'text'], 'description' => ['Description', 'text'], 'status' => ['Status', 'text']],
  ],
  'contracts' => [
    'label' => 'Contracts', 'one' => 'contract', 'check' => 'checkContract',
    'fields' => [
      'tenant_id'   => ['Tenant', 'fk', true, 'tenants'],
      'object_id'   => ['Object (e.g. Garage 3)', 'fk', false, 'objects'],
      'title'       => ['Title (optional if an object is chosen)', 'text', false],
      'start_date'  => ['Start date', 'date', true],
      'end_date'    => ['End date', 'date', false],
      'frequency'   => ['Payment frequency', 'select', true, ['monthly' => 'Monthly', 'annually' => 'Annually']],
      'fee'         => ['Rental fee (at the start of the contract)', 'number', true],
      'description' => ['Description', 'textarea', false],
      'patterns'    => ['Match patterns (regex, one per line)', 'regex', false],
    ],
    'sql'  => "SELECT c.id, t.last_name||COALESCE(', '||t.first_name,'') AS tenant, COALESCE(NULLIF(o.title,''), c.title, '') AS title, c.start_date, c.end_date, c.frequency, $curFee AS fee, c.tenant_id AS _t,
               t.last_name||' '||COALESCE(t.first_name,'')||' '||COALESCE(c.title,'')||' '||COALESCE(o.title,'')||' '||COALESCE(o.type,'')||' '||c.start_date||' '||COALESCE(strftime('%d.%m.%Y',c.start_date),'')||' '||COALESCE(c.end_date,'')||' '||COALESCE(strftime('%d.%m.%Y',c.end_date),'')
               ||' '||c.frequency||' '||printf('%.2f',$curFee)||' '||replace(printf('%.2f',$curFee),'.',',') AS _s
               FROM contracts c JOIN tenants t ON t.id=c.tenant_id LEFT JOIN objects o ON o.id=c.object_id",
    'order' => 'start_date DESC, id DESC', 'tenantFilter' => true,
    'cols' => ['tenant' => ['Tenant', 'text'], 'title' => ['Object', 'text'], 'start_date' => ['Start', 'date'], 'end_date' => ['End', 'date'], 'frequency' => ['Frequency', 'text', 'tr'], 'fee' => ['Current fee', 'money']],
  ],
  'payments' => [
    'label' => 'Payments', 'one' => 'payment',
    'fields' => [
      'pay_date'    => ['Date', 'date', true],
      'amount'      => ['Amount', 'number', true],
      'description' => ['Description', 'text', true],
      'tenant_id'   => ['Tenant', 'fk', false, 'tenants'],
      'contract_id' => ['Contract', 'fk', false, 'contracts'],
      'source'      => ['Source (e.g. bank account)', 'text', false],
    ],
    'sql'  => "SELECT p.id, p.pay_date, $tn AS tenant, p.description, p.amount, COALESCE(p.source,'') AS source, COALESCE(p.tenant_id, c.tenant_id) AS _t,
               COALESCE(strftime('%d.%m.%Y',p.pay_date),'')||' '||p.pay_date||' '||$tn||' '||p.description||' '||COALESCE(p.source,'')||' '||printf('%.2f',p.amount)||' '||replace(printf('%.2f',p.amount),'.',',') AS _s
               FROM payments p LEFT JOIN tenants t ON t.id=p.tenant_id LEFT JOIN contracts c ON c.id=p.contract_id LEFT JOIN tenants t2 ON t2.id=c.tenant_id",
    'order' => 'pay_date DESC, id DESC', 'sum' => 'amount', 'tenantFilter' => true, 'unassigned' => true,
    'cols' => ['pay_date' => ['Date', 'date'], 'tenant' => ['Tenant', 'text'], 'description' => ['Description', 'text'], 'amount' => ['Amount', 'money'], 'source' => ['Source', 'text']],
  ],
  // Settings page: rules for bank entries that are skipped automatically (see bank.php)
  'ignore_rules' => [
    'label' => 'Auto-ignore rules', 'one' => 'rule', 'noimport' => true, 'check' => 'checkRule',
    'note' => 'Bank entries that match a rule are skipped during the bank import (they are listed in the import summary, so you can check them). All conditions of a rule must hold. Example: “Amount is less than 0” skips every outgoing payment; a text pattern such as “Kontoführung|Zinsen” skips bank fees and interest.',
    'fields' => [
      'name'    => ['Name', 'text', true],
      'op'      => ['Amount condition', 'select', false, ['eq' => 'is equal to', 'lt' => 'is less than', 'gt' => 'is greater than', 'between' => 'is between (inclusive)']],
      'v1'      => ['Amount', 'number', false],
      'v2'      => ['Upper amount (only for “between”)', 'number', false],
      'pattern' => ['Text patterns (regex, one per line)', 'regex', false],
      'active'  => ['Active', 'select', true, ['1' => 'Yes', '0' => 'No']],
    ],
    'sql'  => "SELECT id, name, CASE op WHEN 'eq' THEN {T:Amount}||' = '||printf('%.2f',v1) WHEN 'lt' THEN {T:Amount}||' < '||printf('%.2f',v1) WHEN 'gt' THEN {T:Amount}||' > '||printf('%.2f',v1)
               WHEN 'between' THEN {T:Amount}||' '||printf('%.2f',v1)||' '||{T:to}||' '||printf('%.2f',v2) ELSE '' END AS cond, COALESCE(pattern,'') AS pattern, CASE active WHEN 1 THEN {T:Yes} ELSE {T:No} END AS active
               FROM ignore_rules",
    'order' => 'ukey(name), id', 'nosearch' => true,
    'cols' => ['name' => ['Name', 'text'], 'cond' => ['Amount condition', 'text'], 'pattern' => ['Text patterns', 'text'], 'active' => ['Active', 'text']],
  ],
];

/* ---------- login ---------- */
if (isset($_GET['logout'])) { session_destroy(); header('Location: index.php'); exit; }
if (empty($_SESSION['ok'])) {
    $msg = ''; $hash = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $pw = (string)($_POST['pw'] ?? '');
        if ($cfg['password_hash'] === '') {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
        } elseif (hash_equals($cfg['username'], (string)($_POST['u'] ?? '')) && password_verify($pw, $cfg['password_hash'])) {
            session_regenerate_id(true); $_SESSION['ok'] = true; $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: index.php'); exit;
        } else { sleep(1); $msg = t('Wrong username or password.'); }
    }
    head(t('Log in'), '', false);
    echo '<div class="login"><h1>' . APP_NAME . '</h1><form method="post" class="form">';
    if ($cfg['password_hash'] === '') {
        echo '<p class="wide">' . t('First run: choose a password. Copy the hash that appears into <code>config.php</code> as <code>password_hash</code>.') . '</p>'
           . '<label><span>' . t('New password') . '</span><input type="password" name="pw" required autofocus></label>';
        if ($hash) echo '<label><span>' . t('Your hash') . '</span><textarea rows="3" readonly onclick="this.select()">' . h($hash) . '</textarea></label>';
        echo '<button class="primary">' . t('Create hash') . '</button>';
    } else {
        if ($msg) echo '<em class="err">' . h($msg) . '</em>';
        echo '<label><span>' . t('Username') . '</span><input name="u" required autofocus></label><label><span>' . t('Password') . '</span><input type="password" name="pw" required></label><button class="primary">' . t('Log in') . '</button>';
    }
    echo '</form></div>'; foot(); exit;
}

/* ---------- database ---------- */
$dir = dirname($cfg['db']);
if (!is_dir($dir)) mkdir($dir, 0750, true);
if (!file_exists($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
$pdo = new PDO('sqlite:' . $cfg['db']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys=ON');
// SQLite's own lower() only handles A–Z; this one also folds umlauts, so a search for "müller" finds "MÜLLER".
// "ukey" gives sort keys for ORDER BY (umlauts sort as their base letter).
$ulower = fn($s) => lc((string)$s); $ukey = fn($s) => sortKey((string)$s); $natkey = fn($s) => natKey((string)$s);   // natkey: "Garage 2" before "Garage 10"
try {
    foreach (['ulower' => $ulower, 'ukey' => $ukey, 'natkey' => $natkey] as $name => $fn)
        if (method_exists($pdo, 'createFunction')) $pdo->createFunction($name, $fn, 1); else @$pdo->sqliteCreateFunction($name, $fn, 1);
    $pdo->query("SELECT ulower('Ä'), ukey('Ä'), natkey('A1')")->fetchColumn();
    define('LOWER_FN', 'ulower'); define('KEY_FN', 'ukey'); define('NAT_FN', 'natkey');
} catch (Throwable $e) { define('LOWER_FN', 'lower'); define('KEY_FN', 'lower'); define('NAT_FN', 'lower'); }   // fallback: search and sorting then only treat A–Z properly
$pdo->exec("
CREATE TABLE IF NOT EXISTS tenants(id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, first_name TEXT, last_name TEXT NOT NULL,
  street TEXT NOT NULL, street_nr TEXT NOT NULL, zipcode TEXT NOT NULL, city TEXT NOT NULL, phone TEXT, mobile TEXT, email TEXT, remarks TEXT, patterns TEXT);
CREATE TABLE IF NOT EXISTS contracts(id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER NOT NULL REFERENCES tenants(id), start_date TEXT NOT NULL,
  end_date TEXT, title TEXT, description TEXT, frequency TEXT NOT NULL DEFAULT 'monthly', fee REAL NOT NULL DEFAULT 0, patterns TEXT);
CREATE TABLE IF NOT EXISTS contract_fees(id INTEGER PRIMARY KEY AUTOINCREMENT, contract_id INTEGER NOT NULL REFERENCES contracts(id) ON DELETE CASCADE,
  valid_from TEXT NOT NULL, fee REAL NOT NULL, UNIQUE(contract_id, valid_from));
CREATE TABLE IF NOT EXISTS payments(id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER REFERENCES tenants(id), contract_id INTEGER REFERENCES contracts(id),
  pay_date TEXT NOT NULL, description TEXT NOT NULL, amount REAL NOT NULL, source TEXT, import_id INTEGER REFERENCES bank_imports(id));
CREATE TABLE IF NOT EXISTS ignore_rules(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, op TEXT, v1 REAL, v2 REAL, pattern TEXT, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS bank_profiles(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, signature TEXT NOT NULL UNIQUE, headers TEXT NOT NULL, roles TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS bank_imports(id INTEGER PRIMARY KEY AUTOINCREMENT, created TEXT NOT NULL, filename TEXT, source TEXT, status TEXT NOT NULL DEFAULT 'open',
  n_booked INTEGER NOT NULL DEFAULT 0, n_ignored INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS bank_rows(id INTEGER PRIMARY KEY AUTOINCREMENT, import_id INTEGER NOT NULL REFERENCES bank_imports(id), pay_date TEXT NOT NULL, amount REAL NOT NULL,
  cols TEXT NOT NULL, descr TEXT NOT NULL, fp TEXT NOT NULL, decision TEXT, d_tenant INTEGER, d_contract INTEGER);
CREATE TABLE IF NOT EXISTS bank_seen(fp TEXT PRIMARY KEY, status TEXT NOT NULL, import_id INTEGER);");
// Rental objects: an additive upgrade (a new table and one new column), safe to run on every request; existing data and the old scripts are not affected.
$pdo->exec("CREATE TABLE IF NOT EXISTS objects(id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, type TEXT, description TEXT)");
if (!in_array('object_id', array_column($pdo->query('PRAGMA table_info(contracts)')->fetchAll(), 'name'), true))
    $pdo->exec('ALTER TABLE contracts ADD COLUMN object_id INTEGER REFERENCES objects(id)');
$pdo->exec('CREATE INDEX IF NOT EXISTS contracts_object ON contracts(object_id)');
// Settings (key/value), e.g. the language: an additive table that the older scripts simply ignore.
$pdo->exec('CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)');
// Bank connections through FinTS (no PIN is ever stored here).
$pdo->exec('CREATE TABLE IF NOT EXISTS fints_conn(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, bank_code TEXT NOT NULL, url TEXT NOT NULL, user_id TEXT NOT NULL, tan_mode INTEGER, tan_medium TEXT, tan_name TEXT)');
// The bank list for the address lookup of the FinTS connections (loaded from a file, see fints.php).
$pdo->exec('CREATE TABLE IF NOT EXISTS fints_banks(blz TEXT NOT NULL, bic TEXT, name TEXT NOT NULL, city TEXT, url TEXT NOT NULL)');
$pdo->exec('CREATE INDEX IF NOT EXISTS fints_banks_blz ON fints_banks(blz)');
// Fetching from the bank (additive, nullable columns): which accounts of a connection are imported, and a note on bank entries that need a look before booking.
foreach ([['fints_conn', 'accounts'], ['bank_rows', 'note']] as [$tb, $col])
    if (!in_array($col, array_column($pdo->query("PRAGMA table_info($tb)")->fetchAll(), 'name'), true)) $pdo->exec("ALTER TABLE $tb ADD COLUMN $col TEXT");
$dbLang = (string)$pdo->query("SELECT v FROM settings WHERE k='language'")->fetchColumn();
if ($dbLang === 'de' || $dbLang === 'en') { setLang($dbLang); if (($_COOKIE['lang'] ?? '') !== $dbLang) setLangCookie($dbLang); }   // the saved language wins; the cookie only serves the login page
require __DIR__ . '/bank.php';
if (PHP_VERSION_ID >= 80000 && is_file(__DIR__ . '/fints.php')) require __DIR__ . '/fints.php';
function fintsOn(string $a): bool { return function_exists('fintsPage') && strncmp($a, 'fints', 5) === 0; }   // is this a page of the FinTS connection?

/**
 * Choices of a select/fk field as groups [label|null, [value => text]]. Tenants: current ones by last name, then "Former tenants";
 * contracts: running ones by title, then "Ended contracts". Nothing is hidden, so old records can still be selected.
 */
function optGroups(PDO $pdo, array $f): array {
    if ($f[1] === 'select') return [[null, array_map('t', $f[3])]];
    $cur = []; $old = []; $curLabel = null;
    if ($f[3] === 'tenants') {
        $st = tenantStatus($pdo);
        $rows = $pdo->query("SELECT id, last_name, first_name FROM tenants")->fetchAll();
        foreach ($rows as &$r) $r['k'] = sortKey($r['last_name']) . "\x01" . sortKey((string)$r['first_name']);
        unset($r);
        usort($rows, fn($a, $b) => strcmp($a['k'], $b['k']) ?: $a['id'] <=> $b['id']);
        foreach ($rows as $r) {
            $label = $r['last_name'] . ($r['first_name'] !== null && $r['first_name'] !== '' ? ', ' . $r['first_name'] : '');
            if (!empty($st[(int)$r['id']]['former'])) $old[$r['id']] = $label; else $cur[$r['id']] = $label;
        }
        $oldLabel = t('Former tenants');
    } elseif ($f[3] === 'objects') {   // vacant objects first (the usual choice for a new contract), then the rented ones with the tenant
        $rows = objectRows($pdo);
        foreach ($rows as &$r) $r['k'] = sortKey($r['title']);
        unset($r);
        usort($rows, fn($a, $b) => strnatcmp($a['k'], $b['k']) ?: $a['id'] <=> $b['id']);
        foreach ($rows as $r) { if ($r['cur'] === null) $cur[$r['id']] = $r['title']; else $old[$r['id']] = $r['title'] . ' – ' . $r['cur']; }
        $curLabel = t('Vacant today'); $oldLabel = t('Rented today');
    } else {
        $today = date('Y-m-d');
        $rows = $pdo->query("SELECT c.id, COALESCE(NULLIF(o.title,''), c.title, '') AS title, c.end_date, t.last_name FROM contracts c JOIN tenants t ON t.id=c.tenant_id LEFT JOIN objects o ON o.id=c.object_id")->fetchAll();
        foreach ($rows as &$r) $r['k'] = sortKey($r['title']);
        unset($r);
        usort($rows, fn($a, $b) => strnatcmp($a['k'], $b['k']) ?: strcmp(sortKey($a['last_name']), sortKey($b['last_name'])) ?: $a['id'] <=> $b['id']);   // "Garage 2" before "Garage 10"
        foreach ($rows as $r) {
            $label = ($r['title'] !== '' ? $r['title'] : t('Contract')) . ' (' . $r['last_name'] . ', #' . $r['id'] . ')';
            if ($r['end_date'] && $r['end_date'] < $today) $old[$r['id']] = $label; else $cur[$r['id']] = $label;
        }
        $oldLabel = t('Ended contracts');
    }
    return array_values(array_filter([[$curLabel, $cur], [$oldLabel, $old]], fn($g) => $g[1]));
}

function opts(PDO $pdo, array $f): array {   // flat id => label, in the same order
    $o = [];
    foreach (optGroups($pdo, $f) as [$label, $group]) foreach ($group as $k => $v) $o[$k] = $v;
    return $o;
}

/* ---------- validation, saving, import ---------- */
/** Sort key: lower case, umlauts and accents folded to their base letter (Äpfel sorts under A, not after Z). */
function sortKey(string $s): string {
    static $map = ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'č' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ı' => 'i', 'ğ' => 'g', 'ł' => 'l', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'š' => 's', 'ş' => 's',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ž' => 'z'];
    return strtr(lc($s), $map);
}
/** Sort key with numbers padded, so that "Garage 2" sorts before "Garage 10". */
function natKey(string $s): string { return preg_replace_callback('/\d+/', fn($m) => str_pad($m[0], 12, '0', STR_PAD_LEFT), sortKey($s)); }
/** A contract needs an object or a title of its own. */
function checkContract(array $v): array {
    return ($v['object_id'] ?? null) === null && ($v['title'] ?? null) === null ? ['object_id' => t('Choose an object, or enter a title for the contract.')] : [];
}
function lc(string $s): string { return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s); }
function nkey(string $s): string { return preg_replace('/\s+/', ' ', preg_replace('/\s*,\s*/', ', ', lc(trim($s)))); }
function norm(string $s): string { return strtolower(preg_replace('/[^a-z0-9]/i', '', $s)); }
/** Column title without the "(e.g. …)" hint, in the given language (default: the current one). */
function plainLabel(array $f, ?string $l = null): string {
    $l = $l ?? lang();
    return trim(preg_replace('/\s*\(.*\)/', '', $l === lang() ? t($f[0]) : tl($f[0], $l)));
}

/** Validates one record. With $import, values from Excel are first converted (dates, numbers, names → ids). */
function cleanRow(array $ent, array $in, PDO $pdo, bool $import = false, int $id = 0): array {
    $vals = []; $errs = [];
    foreach ($ent['fields'] as $k => $f) {
        $v = trim((string)($in[$k] ?? ''));
        if ($f[1] === 'regex') $v = implode("\n", patternLines($v));
        if ($v === '') { if ($f[2]) $errs[$k] = t('Required.'); $vals[$k] = null; continue; }
        if ($import) $v = importValue($f, $v, $pdo);
        if ($f[1] === 'regex') foreach (patternLines($v) as $line) if (!patternValid($line)) { $errs[$k] = (t('Not a valid regular expression:') . ' ') . $line . ' ' . patternProblem($line); break; }
        if ($f[1] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $errs[$k] = t('Enter a valid email address.');
        if ($f[1] === 'date') { $d = DateTime::createFromFormat('Y-m-d', $v); if (!$d || $d->format('Y-m-d') !== $v) $errs[$k] = t('Enter a valid date.'); }
        if ($f[1] === 'number') { $v = str_replace(',', '.', $v); if (!is_numeric($v)) $errs[$k] = t('Enter a number.'); }
        if (($f[1] === 'select' || $f[1] === 'fk') && !array_key_exists($v, opts($pdo, $f)))
            $errs[$k] = $import ? t('Value not recognised or not unique.') : t('Choose one of the options.');
        $vals[$k] = $v;
    }
    if (isset($vals['start_date'], $vals['end_date']) && $vals['end_date'] < $vals['start_date']) $errs['end_date'] = t('End date is before the start date.');
    if (isset($ent['check'])) foreach (($ent['check'])($vals) as $k => $m) $errs[$k] = $m;
    if (!empty($ent['unique'])) {   // e.g. two objects must not have the same title
        [$tbl, $col] = $ent['unique'];
        if (!isset($errs[$col]) && ($vals[$col] ?? null) !== null)
            foreach ($pdo->query("SELECT id, $col AS v FROM $tbl") as $r)
                if ((int)$r['id'] !== $id && nkey((string)$r['v']) === nkey((string)$vals[$col])) { $errs[$col] = t('Another %1$s with this %2$s exists already.', entOne($ent), t($col)); break; }
    }
    return [$vals, $errs];
}

function saveRow(PDO $pdo, string $p, array $vals, int $id = 0): void {
    $keys = array_keys($vals);
    if ($id) { $st = $pdo->prepare("UPDATE $p SET " . implode(',', array_map(fn($k) => "$k=:$k", $keys)) . " WHERE id=:id"); $vals['id'] = $id; }
    else $st = $pdo->prepare("INSERT INTO $p (" . implode(',', $keys) . ") VALUES (" . implode(',', array_map(fn($k) => ":$k", $keys)) . ")");
    $st->execute($vals);
}

/** Name/title → list of ids, used to resolve tenant and contract columns in an import. */
function fkMap(PDO $pdo, string $src): array {
    static $cache = [];
    if (isset($cache[$src])) return $cache[$src];
    $m = [];
    if ($src === 'tenants') {
        foreach ($pdo->query("SELECT id, first_name, last_name FROM tenants") as $r) {
            $fn = (string)$r['first_name'];
            $m[nkey($fn === '' ? $r['last_name'] : $r['last_name'] . ', ' . $fn)][] = $r['id'];
            if ($fn !== '') $m[nkey($fn . ' ' . $r['last_name'])][] = $r['id'];
        }
    } elseif ($src === 'objects') {
        foreach ($pdo->query("SELECT id, title FROM objects") as $r) $m[nkey($r['title'])][] = $r['id'];
    } else {   // contracts: by the title of the object, or by the contract's own title
        foreach ($pdo->query("SELECT c.id, c.title, o.title AS object_title FROM contracts c LEFT JOIN objects o ON o.id=c.object_id") as $r)
            foreach ([$r['object_title'], $r['title']] as $t) if ($t !== null && $t !== '') $m[nkey($t)][] = $r['id'];
    }
    return $cache[$src] = $m;
}

function importValue(array $f, string $v, PDO $pdo): string {
    switch ($f[1]) {
        case 'date':
            if (is_numeric($v) && $v >= 20000 && $v < 80000) return gmdate('Y-m-d', (int)((floor((float)$v) - 25569) * 86400)); // Excel serial date
            if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            if (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            return $v;
        case 'number':
            if (is_numeric($v)) return (string)round((float)$v, 2);
            $s = preg_replace('/[^\d,.\-+]/', '', $v);
            $c = strrpos($s, ','); $d = strrpos($s, '.');
            if ($c !== false && $d !== false) $s = $c > $d ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
            else $s = str_replace(',', '.', $s);
            return is_numeric($s) ? (string)round((float)$s, 2) : $v;
        case 'select':
            $alias = ['herr' => 'Mr', 'frau' => 'Mrs', 'monatlich' => 'monthly', 'jährlich' => 'annually', 'jaehrlich' => 'annually'];
            $l = rtrim(lc($v), '.');
            if (isset($alias[$l])) $l = lc($alias[$l]);
            foreach ($f[3] as $k => $label) if ($l === lc((string)$k) || $l === lc($label) || $l === lc(tl($label, 'de'))) return (string)$k;
            return $v;
        case 'fk':
            if ($f[3] === 'objects') { $ids = array_unique(fkMap($pdo, 'objects')[nkey($v)] ?? []); if (count($ids) === 1) return (string)reset($ids); }   // a title like "12" is a title, not a number
            if (preg_match('/^#?(\d+)$/', $v, $m) && array_key_exists($m[1], opts($pdo, $f))) return $m[1];
            $ids = array_unique(fkMap($pdo, $f[3])[nkey($v)] ?? []);
            return count($ids) === 1 ? (string)reset($ids) : $v;
    }
    return $v;
}

/** Reads the first sheet of an .xlsx file (a zip of XML files) into [excelRowNumber => [colIndex => text]]. */
function readXlsx(string $path): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException(t('This server has no PHP zip extension, so .xlsx files cannot be read. Save the sheet as CSV in Excel and upload that instead.'));
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException(t('This is not a valid .xlsx file.'));
    libxml_use_internal_errors(true);
    if (PHP_VERSION_ID < 80000) libxml_disable_entity_loader(true);
    $xml = function (string $name) use ($zip) { $s = $zip->getFromName($name); return $s === false ? null : (simplexml_load_string($s) ?: null); };

    $shared = [];
    $ss = $xml('xl/sharedStrings.xml');
    if ($ss !== null) foreach ($ss->si as $si) {
        $t = (string)$si->t;
        foreach ($si->r as $run) $t .= (string)$run->t;
        $shared[] = $t;
    }
    $sheet = 'xl/worksheets/sheet1.xml';
    $wb = $xml('xl/workbook.xml'); $rels = $xml('xl/_rels/workbook.xml.rels');
    if ($wb !== null && $rels !== null && isset($wb->sheets->sheet[0])) {
        $rid = (string)$wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach ($rels->Relationship as $r) if ((string)$r['Id'] === $rid) $sheet = 'xl/' . preg_replace('#^/?(xl/)?#', '', (string)$r['Target']);
    }
    $ws = $xml($sheet);
    if ($ws === null) throw new RuntimeException(t('Could not read the first sheet of this file.'));
    $rows = [];
    foreach ($ws->sheetData->row as $r) {
        $line = [];
        foreach ($r->c as $c) {
            $ci = 0;
            foreach (str_split(strtoupper(preg_replace('/\d+/', '', (string)$c['r']))) as $ch) $ci = $ci * 26 + ord($ch) - 64;
            $t = (string)$c['t'];
            if ($t === 's') $v = $shared[(int)$c->v] ?? '';
            elseif ($t === 'inlineStr') { $v = (string)$c->is->t; foreach ($c->is->r as $run) $v .= (string)$run->t; }
            else $v = (string)$c->v;
            $line[$ci - 1] = trim($v);
        }
        if (array_filter($line, fn($x) => $x !== '')) $rows[(int)$r['r']] = $line;
    }
    return $rows;
}

/** Reads a CSV file (semicolon or comma separated, UTF-8 or Windows-1252) into the same structure as readXlsx(). */
function readCsv(string $path): array {
    $s = preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents($path));
    if (!preg_match('//u', $s)) { $c = @iconv('Windows-1252', 'UTF-8//TRANSLIT', $s); if ($c !== false) $s = $c; }
    $first = (string)strtok($s, "\n");
    $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $s); rewind($fh);
    $rows = []; $n = 0;
    while (($r = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        $n++;
        if (array_filter($r, fn($x) => trim((string)$x) !== '')) $rows[$n] = array_map(fn($x) => trim((string)$x), $r);
    }
    return $rows;
}

/** Checks every row first; imports all rows or none. Returns [rows imported, error messages]. */
function importRows(array $ent, string $p, array $table, PDO $pdo): array {
    if (!$table) return [0, [t('The file is empty.')]];
    $map = [];
    foreach (reset($table) as $i => $cell) {
        $n = norm($cell);
        if ($n === '') continue;
        foreach ($ent['fields'] as $k => $f) if ($n === norm($k) || $n === norm(plainLabel($f, 'en')) || $n === norm(plainLabel($f, 'de'))) $map[$i] = $k;
    }
    $missing = [];
    foreach ($ent['fields'] as $k => $f) if ($f[2] && !in_array($k, $map, true)) $missing[] = plainLabel($f);
    if ($missing) return [0, [t('Missing column(s): %s. The first row of the sheet must contain the column headers.', implode(', ', $missing))]];
    if (count($table) < 2) return [0, [t('The file has a header row but no data rows.')]];

    $ok = []; $errs = []; $seenU = [];
    foreach (array_slice($table, 1, null, true) as $rn => $cells) {
        $in = [];
        foreach ($map as $i => $k) $in[$k] = $cells[$i] ?? '';
        [$vals, $e] = cleanRow($ent, $in, $pdo, true);
        if (!$e && !empty($ent['unique'])) {
            $uk = nkey((string)$vals[$ent['unique'][1]]);
            if (isset($seenU[$uk])) $e[$ent['unique'][1]] = t('The same %s appears twice in the file.', t($ent['unique'][1]));
            $seenU[$uk] = true;
        }
        if ($e) foreach ($e as $k => $m) $errs[] = t('Row %1$d, %2$s: %3$s', $rn, plainLabel($ent['fields'][$k]), $m);
        else $ok[] = $vals;
    }
    if ($errs) return [0, $errs];
    $pdo->beginTransaction();
    try { foreach ($ok as $v) saveRow($pdo, $p, $v); $pdo->commit(); }
    catch (PDOException $e) { $pdo->rollBack(); return [0, [t('Database error: %s', $e->getMessage())]]; }
    return [count($ok), []];
}

function importView(array $ent, string $p, array $errs): void {
    echo '<h1>' . h(t('Import %s from Excel', entPlural($ent))) . '</h1>';
    if ($errs) {
        echo '<div class="errs"><b>' . t('Nothing was imported.') . '</b> ' . t('Fix these problems and upload the file again:') . '<ul>';
        foreach (array_slice($errs, 0, 50) as $e) echo '<li>' . h($e) . '</li>';
        if (count($errs) > 50) echo '<li>' . h(t('… and %d more.', count($errs) - 50)) . '</li>';
        echo '</ul></div>';
    }
    echo '<form method="post" class="form" enctype="multipart/form-data" action="?p=' . $p . '&a=import">' . csrf()
       . '<label class="wide"><span>' . t('Excel file (.xlsx) or CSV file') . '</span><input type="file" name="file" accept=".xlsx,.csv" required></label>'
       . '<div class="btns"><button class="primary">' . h(t('Import %s', entPlural($ent))) . '</button><a class="btn" href="?p=' . $p . '">' . t('Cancel') . '</a></div></form>';
    $cols = []; $src = [];
    foreach ($ent['fields'] as $f) { $cols[] = h(plainLabel($f)) . ($f[2] ? ' *' : ''); if ($f[1] === 'fk') $src[$f[3]] = true; }
    echo '<p class="note">' . t('Put these column headers in the first row of the first sheet (mandatory columns are marked *):') . ' <b>' . implode(', ', $cols)
       . '</b>. ' . t('The order does not matter.') . ' <a href="?p=' . $p . '&a=template">' . t('Download a CSV template') . '</a>.</p>'
       . '<p class="note">' . t('Every row is checked before anything is saved: if one row has a problem, nothing is imported.') . ' '
       . t('Dates can be real Excel dates, dd.mm.yyyy or yyyy-mm-dd; amounts like 1.234,56 work. Format zip codes and phone numbers as text so leading zeros are kept.') . '</p>';
    $hints = [];
    if (isset($src['tenants'])) $hints[] = t('Tenant: write the name as “Last name, First name” or “First name Last name”, so import your tenants first.');
    if (isset($src['objects'])) $hints[] = t('Object: write its title exactly as in the objects list, so import your objects first. Without an object, give the contract a title.');
    if (isset($src['contracts'])) $hints[] = t('Contract: write its title (if it is unique) or its number such as #3, as shown in the contract dropdown.');
    if ($hints) echo '<p class="note">' . h(implode(' ', $hints)) . '</p>';
}

/* ---------- views ---------- */
/** Search text and tenant filter of a list, read from the URL. */
function listParams(array $ent): array {
    $q = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 200) : '';
    if (!preg_match('//u', $q)) $q = '';
    $t = isset($_GET['t']) && is_string($_GET['t']) ? $_GET['t'] : '';
    if (empty($ent['tenantFilter']) || !($t === '' || ctype_digit($t) || ($t === 'none' && !empty($ent['unassigned'])))) $t = '';
    $s = isset($_GET['s']) && is_string($_GET['s']) && !empty($ent['statusFilter']['opts'][$_GET['s']]) ? $_GET['s'] : '';
    return [$q, $t, $s];
}

/** "&q=…&t=…" for links that lead away from a list and back to it (edit, save, delete). */
function listCtx(array $ent): string {
    [$q, $t, $s] = listParams($ent);
    return ($q !== '' ? '&q=' . rawurlencode($q) : '') . ($t !== '' ? '&t=' . rawurlencode($t) : '') . ($s !== '' ? '&s=' . $s : '');
}

/** Reads one batch of a list. Every search word (or "quoted phrase") must occur somewhere in the row (case and umlaut insensitive). Returns [rows, number of matching rows, sum]. */
function listFetch(array $ent, PDO $pdo, string $q, string $t, int $offset, int $limit, string $s = ''): array {
    $where = []; $args = []; $sql = entSql($ent, $pdo);
    if ($s !== '' && isset($ent['statusFilter']['opts'][$s])) $where[] = $ent['statusFilter']['opts'][$s][1];   // fixed conditions from the entity definition
    foreach (searchWords($q) as $w) {                                                    // words, or "exact phrases" in quotes
        $where[] = LOWER_FN . "(_s) LIKE ? ESCAPE '\\'";
        $args[] = '%' . addcslashes($w, '\\%_') . '%';
    }
    if ($t === 'none') $where[] = '_t IS NULL';
    elseif ($t !== '') { $where[] = '_t = ?'; $args[] = (int)$t; }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $exec = function (string $sql) use ($pdo, $args) {
        $st = $pdo->prepare($sql);
        foreach ($args as $i => $v) $st->bindValue($i + 1, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $st->execute();
        return $st;
    };
    $sumSql = !empty($ent['sum']) ? 'COALESCE(SUM(' . $ent['sum'] . '),0)' : '0';
    $agg = $exec("SELECT COUNT(*) AS n, $sumSql AS s FROM ($sql)$w")->fetch();
    $rows = $exec("SELECT * FROM ($sql)$w ORDER BY " . str_replace(['ukey(', 'natkey('], [KEY_FN . '(', NAT_FN . '('], $ent['order']) . " LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset)->fetchAll();
    return [$rows, (int)$agg['n'], (float)$agg['s']];
}

/** The entity's SQL; {FORMER} becomes the ids of former tenants. */
function entSql(array $ent, PDO $pdo): string {
    $sql = $ent['sql'];
    if (strpos($sql, '{T:') !== false)   // {T:text} becomes the translated text as an SQL string
        $sql = preg_replace_callback('/\{T:([^}]*)\}/', fn($m) => "'" . str_replace("'", "''", t($m[1])) . "'", $sql);
    if (strpos($sql, '{FORMER}') === false) return $sql;
    $ids = array_keys(array_filter(tenantStatus($pdo), fn($x) => $x['former']));
    return str_replace('{FORMER}', $ids ? implode(',', array_map('intval', $ids)) : '0', $sql);
}

function listInfo(array $ent, int $shown, int $n, float $sum): string {
    if ($n === 0) return '';
    $noun = $n === 1 ? entOne($ent) : entPlural($ent);
    $s = $shown < $n ? t('Showing %1$d of %2$d %3$s', $shown, $n, $noun) : t('%1$d %2$s', $n, $noun);
    if (!empty($ent['sum'])) $s .= ' · ' . ($shown < $n ? t('total of all %d:', $n) : t('total')) . ' ' . money($sum);
    return $s;
}

function listRow(array $ent, string $p, array $r): string {
    $ctx = listCtx($ent); $id = (int)$r['id'];
    $o = '<tr>';
    $badge = !empty($r['_f']) && !empty($ent['flagBadge']) ? ' <span class="badge off">' . h(t($ent['flagBadge'])) . '</span>' : '';   // tenants list: "Former" = no running contract, nothing owed
    foreach ($ent['cols'] as $k => $c) {
        $o .= $c[1] === 'money' ? '<td class="num">' . money($r[$k]) . '</td>' : '<td>' . h($c[1] === 'date' ? dmy($r[$k]) : (!empty($c[2]) ? t((string)$r[$k]) : $r[$k])) . $badge . '</td>';
        $badge = '';
    }
    return $o . '<td class="act"><a href="' . h('?p=' . $p . '&a=edit&id=' . $id . $ctx) . '">' . t('Edit') . '</a>'
         . '<form method="post" action="' . h('?p=' . $p . '&a=delete&id=' . $id . $ctx) . '" onsubmit="return confirm(' . jsq(t('Delete this record?')) . ')">'
         . csrf() . '<button class="link danger">' . t('Delete') . '</button></form></td></tr>';
}

/** Table rows of one batch; an empty first batch becomes a "Nothing found" row. */
function listRows(array $ent, string $p, array $rows, int $offset): string {
    if (!$rows && $offset === 0) return '<tr class="none"><td class="empty" colspan="' . (count($ent['cols']) + 1) . '">' . t('Nothing found.') . '</td></tr>';
    $o = '';
    foreach ($rows as $r) $o .= listRow($ent, $p, $r);
    return $o;
}

function listView(array $ent, string $p, PDO $pdo): void {
    [$q, $t, $s] = listParams($ent);
    $paged = empty($ent['nosearch']);                       // small settings lists are shown in full
    $all = !$paged || isset($_GET['all']);
    $total = (int)$pdo->query('SELECT COUNT(*) FROM (' . entSql($ent, $pdo) . ')')->fetchColumn();
    [$rows, $n, $sum] = listFetch($ent, $pdo, $q, $t, 0, $all ? -1 : LISTPAGE, $s);
    $next = count($rows) < $n ? count($rows) : -1;
    $add = '?p=' . $p . '&a=edit';
    $hd = $p === 'ignore_rules' ? 'h2' : 'h1';   // on the Settings page the rules are a section below the language
    $title = '<' . $hd . '>' . h(t($ent['label'])) . '</' . $hd . '>';
    if ($p === 'payments') $title = '<div class="ttl">' . $title . paySeg(false) . '</div>';
    echo '<div class="bar">' . $title . '<div class="btns">'
       . (empty($ent['noimport']) ? '<a class="btn" href="?p=' . $p . ('&a=import">' . t('Import from Excel') . '</a>') : '')
       . '<a class="btn primary" id="ladd" href="' . h($add . listCtx($ent)) . '">' . h(t('Add %s', entOne($ent))) . '</a></div></div>';
    if (!empty($ent['note'])) echo '<p class="note" style="margin:0 0 1rem">' . h(t($ent['note'])) . '</p>';
    if ($p === 'objects' || $p === 'contracts') unlinkedBanner($pdo);
    if (!$total) { echo '<p class="empty">' . h(t('No %1$s yet. Add your first %2$s.', entPlural($ent), entOne($ent))) . '</p>'; return; }

    echo '<div id="lv" data-p="' . h($p) . '" data-add="' . h($add) . '" data-next="' . $next . '">';
    if ($paged) {
        echo '<form class="find" method="get" action="index.php"><input type="hidden" name="p" value="' . h($p) . '">'
           . '<input type="search" id="lq" name="q" value="' . h($q) . '" placeholder="' . h(t('Search %s…', entPlural($ent))) . '" aria-label="' . h(t('Search')) . '" title="' . h(t('All words must occur somewhere in the row. Put several words in "quotes" to find them exactly in this order.')) . '" autocomplete="off">';
        if (!empty($ent['tenantFilter'])) {
            echo '<select id="lt" name="t" aria-label="' . h(t('Tenant')) . '"><option value="">' . h(t('All tenants')) . '</option>'
               . (!empty($ent['unassigned']) ? '<option value="none"' . ($t === 'none' ? ' selected' : '') . ('>' . t('No tenant assigned') . '</option>') : '');
            foreach (optGroups($pdo, ['', 'fk', false, 'tenants']) as [$gl, $group]) {
                if ($gl !== null) echo '<optgroup label="' . h($gl) . '">';
                foreach ($group as $tid => $tn) echo '<option value="' . (int)$tid . '"' . ((string)$tid === $t ? ' selected' : '') . '>' . h($tn) . '</option>';
                if ($gl !== null) echo '</optgroup>';
            }
            echo '</select>';
        }
        if (!empty($ent['statusFilter'])) {
            echo '<select id="ls" name="s" aria-label="' . h(t('Status')) . '"><option value="">' . h(t($ent['statusFilter']['all'])) . '</option>';
            foreach ($ent['statusFilter']['opts'] as $sk => $so) echo '<option value="' . h($sk) . '"' . ($s === (string)$sk ? ' selected' : '') . '>' . h(t($so[0])) . '</option>';
            echo '</select>';
        }
        echo '<button class="btn">' . t('Search') . '</button></form><p class="note" id="linfo" style="margin:.25rem 0 .75rem">' . h(listInfo($ent, count($rows), $n, $sum)) . '</p>';
    }
    echo '<div class="scroll"><table><thead><tr>';
    foreach ($ent['cols'] as $c) echo '<th' . ($c[1] === 'money' ? ' class="num"' : '') . '>' . h(t($c[0])) . '</th>';
    echo '<th></th></tr></thead><tbody>' . listRows($ent, $p, $rows, 0) . '</tbody></table></div>';
    if ($paged) {
        echo '<div id="lmore" class="more"' . ($next < 0 ? ' hidden' : '') . '><button type="button" class="btn">' . t('Load more') . '</button></div>';
        if ($next >= 0) echo '<noscript><p class="more"><a href="' . h('?p=' . $p . listCtx($ent) . '&all=1') . '">' . h(t('Show all %d', $n)) . '</a></p></noscript>';
    }
    echo '</div>';
    if (!$paged) return;
    echo strtr(<<<'JS'
<script>
(function () {
  var lv = document.getElementById('lv'), p = lv.dataset.p, next = parseInt(lv.dataset.next, 10), busy = false, gen = 0, timer = null;
  var f = lv.querySelector('form.find'), q = document.getElementById('lq'), t = document.getElementById('lt'),
      body = lv.querySelector('tbody'), info = document.getElementById('linfo'), more = document.getElementById('lmore'),
      st = document.getElementById('ls'), add = document.getElementById('ladd');
  function qs() {
    var s = '';
    if (q.value.trim()) s += '&q=' + encodeURIComponent(q.value.trim());
    if (t && t.value) s += '&t=' + encodeURIComponent(t.value);
    if (st && st.value) s += '&s=' + encodeURIComponent(st.value);
    return s;
  }
  function sync() {
    more.hidden = next < 0;
    var s = qs();
    add.setAttribute('href', lv.dataset.add + s);
    try { history.replaceState(null, '', '?p=' + p + s); } catch (e) {}
  }
  function check() {                       // is the end of the list (almost) on screen? then fetch the next batch
    if (next < 0 || busy) return;
    if (more.getBoundingClientRect().top < window.innerHeight + 300) load(false);
  }
  function load(reset) {
    if (busy && !reset) return;
    if (!reset && next < 0) return;
    var g = ++gen, off = reset ? 0 : next;
    busy = true;
    fetch('?p=' + p + '&a=rows&offset=' + off + qs(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) {
        if (g !== gen) return;             // a newer search has been started meanwhile
        if (reset) body.innerHTML = d.html; else body.insertAdjacentHTML('beforeend', d.html);
        next = d.next; info.textContent = d.info; busy = false; sync(); check();
      })
      .catch(function () {
        if (g !== gen) return;
        busy = false; info.textContent = @@LOADERR@@; more.hidden = false;
      });
  }
  function soon() { clearTimeout(timer); timer = setTimeout(function () { load(true); }, 250); }
  q.addEventListener('input', soon);
  if (t) t.addEventListener('change', function () { clearTimeout(timer); load(true); });
  if (st) st.addEventListener('change', function () { clearTimeout(timer); load(true); });
  f.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(timer); load(true); });
  more.querySelector('button').addEventListener('click', function () { load(false); });
  window.addEventListener('scroll', check, { passive: true });
  window.addEventListener('resize', check);
  check();
})();
</script>
JS, ['@@LOADERR@@' => json_encode(t('Could not load the list. Check your connection and try again.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)]);
}

function formView(array $ent, string $p, PDO $pdo, array $row, array $errs, int $id): void {
    $tc = ($ent['fields']['tenant_id'][3] ?? '') === 'tenants' && ($ent['fields']['contract_id'][3] ?? '') === 'contracts';   // a form with both: a tenant limits the contracts, a contract sets the tenant
    $ctn = $tc ? $pdo->query('SELECT id, tenant_id FROM contracts')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    echo '<h1>' . h($id ? t('Edit %s', entOne($ent)) : t('Add %s', entOne($ent))) . '</h1><form method="post" class="form"' . ($tc ? ' data-tc="tenant_id contract_id"' : '') . ' action="' . h('?p=' . $p . '&a=save&id=' . $id . listCtx($ent)) . '">' . csrf();
    foreach ($ent['fields'] as $k => $f) {
        $v = (string)($row[$k] ?? '');
        if ($f[1] === 'number' && is_numeric($v)) $v = number_format((float)$v, 2, '.', '');
        $req = $f[2] ? ' required' : '';
        echo '<label class="' . ($f[1] === 'textarea' || $f[1] === 'regex' ? 'wide' : '') . '"><span>' . h(t($f[0])) . ($f[2] ? ' *' : '') . '</span>';
        if ($f[1] === 'textarea' || $f[1] === 'regex') {
            echo '<textarea name="' . $k . '" rows="3"' . ($f[1] === 'regex' ? ' spellcheck="false" placeholder="' . h(t('e.g. DE89370400440532013000 or Müller.*Garage')) . '"' : '') . '>' . h($v) . '</textarea>';
            if ($f[1] === 'regex') echo '<small>' . t('Not case-sensitive. A bank entry matches if any one line matches. Leave empty if not needed.') . '</small>';
        } elseif ($f[1] === 'select' || $f[1] === 'fk') {
            echo '<select name="' . $k . '"' . $req . '><option value="">' . ($f[2] ? t('Choose…') : '—') . '</option>';
            foreach (optGroups($pdo, $f) as [$gl, $group]) {
                if ($gl !== null) echo '<optgroup label="' . h($gl) . '">';
                foreach ($group as $ov => $ol) echo '<option value="' . h($ov) . '"' . ($tc && $f[3] === 'contracts' && isset($ctn[$ov]) ? ' data-tenant="' . (int)$ctn[$ov] . '"' : '') . ((string)$ov === $v ? ' selected' : '') . '>' . h($ol) . '</option>';
                if ($gl !== null) echo '</optgroup>';
            }
            echo '</select>';
        } else {
            $type = $f[1] === 'date' ? 'date' : ($f[1] === 'email' ? 'email' : 'text');
            echo '<input name="' . $k . '" type="' . $type . '" value="' . h($v) . '"' . $req . ($f[1] === 'number' ? ' inputmode="decimal"' : '') . ($f[1] === 'suggest' ? ' list="dl-' . $k . '" autocomplete="off"' : '') . '>';
            if ($f[1] === 'suggest') {   // free text, with the values used so far as suggestions
                $sg = array_map('t', $f[4] ?? []);
                foreach ($pdo->query("SELECT DISTINCT TRIM($f[3]) AS v FROM $p WHERE TRIM(COALESCE($f[3],''))<>'' ORDER BY 1") as $r) $sg[] = $r['v'];
                echo '<datalist id="dl-' . $k . '">'; foreach (array_unique($sg) as $o) echo '<option value="' . h($o) . '">'; echo '</datalist>';
            }
        }
        if (isset($errs[$k])) echo '<em class="err">' . h($errs[$k]) . '</em>';
        echo '</label>';
    }
    echo '<div class="btns"><button class="primary">' . h(t('Save %s', entOne($ent))) . '</button><a class="btn" href="' . h('?p=' . $p . listCtx($ent)) . '">' . t('Cancel') . '</a></div></form>';
    if ($p === 'contracts') feeChanges($pdo, $ent, $id);
    if ($p === 'objects') objectHistory($pdo, $id);
}

/** "Rent changes" box on the contract form: raise or lower the rent from a date on, without touching past months. */
function feeChanges(PDO $pdo, array $ent, int $id): void {
    echo '<div class="card feechg"><h3>' . t('Rent changes') . '</h3>';
    $c = null;
    if ($id) { $st = $pdo->prepare('SELECT * FROM contracts WHERE id=?'); $st->execute([$id]); $c = $st->fetch(); }
    if (!$c) { echo '<p class="mute" style="margin:0">' . t('Save the contract first. After that you can enter rent raises or reductions here.') . '</p></div>'; return; }
    $an = $c['frequency'] === 'annually'; $ctx = listCtx($ent);
    $st = $pdo->prepare('SELECT id, valid_from, fee FROM contract_fees WHERE contract_id=? ORDER BY valid_from'); $st->execute([$id]);
    echo '<p class="mute" style="margin:0 0 .75rem">' . t('The rental fee above is the rent at the start of the contract. To raise or lower it later, add a change here:') . ' '
       . t('it applies to every rent due on or after its date, and past months stay as they were.') . '</p>'
       . '<table><thead><tr><th>' . t('Valid from') . '</th><th class="num">' . h($an ? t('Rent per year') : t('Rent per month')) . '</th><th></th></tr></thead><tbody>'
       . '<tr><td>' . h(dmy($c['start_date'])) . ' ' . t('(start)') . '</td><td class="num">' . money($c['fee']) . '</td><td></td></tr>';
    foreach ($st as $f)
        echo '<tr><td>' . h(dmy($f['valid_from'])) . '</td><td class="num">' . money($f['fee']) . '</td><td class="act">'
           . '<form method="post" action="' . h('?p=contracts&a=fee_delete&id=' . $id . '&fid=' . (int)$f['id'] . $ctx) . '" onsubmit="return confirm(' . jsq(t('Remove this rent change?')) . ')">'
           . csrf() . '<button class="link danger">' . t('Delete') . '</button></form></td></tr>';
    echo '</tbody></table><form method="post" class="feeadd" action="' . h('?p=contracts&a=fee_add&id=' . $id . $ctx) . '">' . csrf()
       . '<label><span>' . t('New rent from') . '</span><input type="date" name="valid_from" required></label>'
       . '<label><span>' . h($an ? t('New rent per year') : t('New rent per month')) . '</span><input name="fee" inputmode="decimal" required placeholder="' . h(t('e.g. 55,00')) . '"></label>'
       . '<button class="primary">' . t('Add rent change') . '</button></form></div>';
}

/**
 * Due dates (Y-m-d) of a contract's rent up to today or the contract end. Rent is due in advance: on the start date,
 * then every month or year on the same day; in shorter months (start on the 29th–31st) on the last day of the month.
 */
function dueDates(array $c, DateTimeImmutable $today): array {
    $s = new DateTimeImmutable($c['start_date']);
    $last = $today;
    if ($c['end_date'] && new DateTimeImmutable($c['end_date']) < $last) $last = new DateTimeImmutable($c['end_date']);
    $stop = $last->format('Y-m-d');
    $step = $c['frequency'] === 'annually' ? 12 : 1;
    $y = (int)$s->format('Y'); $m0 = (int)$s->format('n') - 1; $d = (int)$s->format('j');
    $out = [];
    for ($k = 0; $k < 3000; $k++) {
        $mm = $m0 + $k * $step; $yy = $y + intdiv($mm, 12); $mo = $mm % 12 + 1;
        $dim = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $yy, $mo)))->format('t');
        $date = sprintf('%04d-%02d-%02d', $yy, $mo, min($d, $dim));
        if ($date > $stop) break;
        $out[] = $date;
    }
    return $out;
}

/** Number of billing periods that have started (rent due in advance) up to today or the contract end. */
function periods(array $c, DateTimeImmutable $today): int { return count(dueDates($c, $today)); }

/** Title of a contract as shown: the object's title if it has one, else the contract's own title. */
function cTitle(array $c): string {
    $o = trim((string)($c['object_title'] ?? ''));
    return $o !== '' ? $o : trim((string)($c['title'] ?? ''));
}

/** Rent of a contract that applies to a due date: the latest change valid on or before it, else the starting rent. $c['changes'] must be sorted by date. */
function feeAt(array $c, string $date): float {
    $fee = (float)$c['fee'];
    foreach ($c['changes'] ?? [] as $ch) { if ($ch['valid_from'] <= $date) $fee = (float)$ch['fee']; else break; }
    return $fee;
}

/**
 * Receivables (rent due) and payments of one tenant in date order, with a running balance (paid − due).
 * An account counts as balanced at the end of a day on which the balance is zero or positive. A tenant who is behind gets
 * the entries since the last such day; a tenant who is up to date gets the last 12 months.
 */
function tenantLedger(array $contracts, array $payments, DateTimeImmutable $today): array {
    $ev = []; $due = 0.0; $paid = 0.0; $n = []; $seg = [];
    foreach ($contracts as $c) {
        $label = (cTitle($c) ?: t('Contract #%d', $c['id'])) . ' – ' . ($c['frequency'] === 'annually' ? t('annual rent') : t('rent'));
        $dates = dueDates($c, $today); $n[$c['id']] = count($dates); $seg[$c['id']] = [];
        foreach ($dates as $d) {
            $fee = feeAt($c, $d);
            $ev[] = ['date' => $d, 'ord' => 0, 'sub' => (int)$c['id'], 'due' => $fee, 'pay' => null, 'text' => $label, 'pid' => 0]; $due += $fee;
            $k = count($seg[$c['id']]) - 1;
            if ($k >= 0 && abs($seg[$c['id']][$k][0] - $fee) < 0.005) $seg[$c['id']][$k][1]++; else $seg[$c['id']][] = [$fee, 1];   // periods per rate
        }
    }
    foreach ($payments as $p) {
        $ev[] = ['date' => $p['pay_date'], 'ord' => 1, 'sub' => (int)$p['id'], 'due' => null, 'pay' => (float)$p['amount'], 'text' => (string)$p['description'], 'pid' => (int)$p['id']];
        $paid += (float)$p['amount'];
    }
    usort($ev, fn($a, $b) => [$a['date'], $a['ord'], $a['sub']] <=> [$b['date'], $b['ord'], $b['sub']]);
    $bal = 0.0; $lastOk = -1; $cnt = count($ev);
    foreach ($ev as $i => &$e) {
        $bal += ($e['pay'] ?? 0.0) - ($e['due'] ?? 0.0);
        $e['bal'] = round($bal, 2);
        if (($i === $cnt - 1 || $ev[$i + 1]['date'] !== $e['date']) && $e['bal'] >= -0.004) $lastOk = $i;   // end of a day with a balanced account
    }
    unset($e);
    $final = round($paid - $due, 2);
    $cut = $today->modify('-12 months')->format('Y-m-d'); $win = $cnt;          // first entry within the last 12 months
    foreach ($ev as $i => $e) if ($e['date'] >= $cut) { $win = $i; break; }
    $last = $lastOk >= 0 ? ['date' => $ev[$lastOk]['date'], 'bal' => $ev[$lastOk]['bal']] : null;
    if ($final < -0.004) {                                                       // behind: since last balanced, but at least 12 months
        $mode = 'behind'; $from = min($lastOk + 1, $win);
        if ($from === $lastOk + 1) $open = $last;                                // "Last balanced on …" (null if never balanced)
        else $open = $from > 0 ? ['date' => null, 'bal' => $ev[$from - 1]['bal']] : null;
        if ($lastOk >= $from) $ev[$lastOk]['ok'] = true;                         // the balanced day lies inside the shown period: mark it
    } else {
        $mode = 'recent'; $from = $win;
        $open = $from > 0 ? ['date' => null, 'bal' => $ev[$from - 1]['bal']] : null;
    }
    return ['mode' => $mode, 'open' => $open, 'last' => $last, 'cut' => $cut, 'rows' => array_slice($ev, $from), 'due' => $due, 'paid' => $paid, 'bal' => $final, 'n' => $n, 'seg' => $seg];
}

function signedMoney(float $v): string { $v = abs($v) < 0.005 ? 0.0 : $v; return ($v > 0 ? '+' : '') . money($v); }

function ledgerHtml(array $L): string {
    if ($L['mode'] === 'recent') $intro = t('This account is up to date. Receivables and payments of the last 12 months are shown.');
    elseif (!$L['last']) $intro = t('This account has not been balanced so far. All receivables and payments since the first rent are shown.');
    elseif ($L['open'] && $L['open']['date']) $intro = t('Receivables and payments since the account was last balanced.');
    else $intro = t('Receivables and payments of the last 12 months (the account was last balanced on %s).', dmy($L['last']['date']));
    $o = '<div class="ledger"><p class="mute">' . h($intro) . '</p><div class="scroll"><table><thead><tr><th>' . t('Date') . '</th><th>' . t('Entry') . '</th><th class="num">' . t('Receivable') . '</th><th class="num">' . t('Payment') . '</th><th class="num">' . t('Balance') . '</th></tr></thead><tbody>';
    $cell = fn(float $b) => '<td class="num' . ($b < -0.004 ? ' neg' : '') . '">' . signedMoney($b) . '</td>';
    if ($L['open']) $o .= '<tr class="open"><td colspan="4">' . ($L['open']['date'] ? h(t('Last balanced on %s', dmy($L['open']['date']))) : t('Balance carried forward')) . '</td>' . $cell($L['open']['bal']) . '</tr>';
    $sd = 0.0; $sp = 0.0;
    foreach ($L['rows'] as $e) {
        $text = $e['pid'] ? '<a href="?p=payments&amp;a=edit&amp;id=' . $e['pid'] . '">' . h($e['text']) . '</a>' : h($e['text']);
        $o .= '<tr><td>' . h(dmy($e['date'])) . '</td><td class="wrap">' . $text . '</td>'
            . '<td class="num">' . ($e['due'] !== null ? money($e['due']) : '') . '</td><td class="num">' . ($e['pay'] !== null ? money($e['pay']) : '') . '</td>' . $cell($e['bal']) . '</tr>';
        if (!empty($e['ok'])) $o .= '<tr class="open"><td colspan="5">' . h(t('Account last balanced on %s. The entries below are since then.', dmy($e['date']))) . '</td></tr>';
        $sd += (float)$e['due']; $sp += (float)$e['pay'];
    }
    if (!$L['rows']) $o .= ('<tr><td colspan="5" class="mute">' . t('No entries yet.') . '</td></tr>');
    return $o . '</tbody><tfoot><tr><td colspan="2">' . t('Total of the entries shown') . '</td><td class="num">' . money($sd) . '</td><td class="num">' . money($sp) . '</td>' . $cell($L['bal']) . '</tr></tfoot></table></div></div>';
}

/** A tenant is "former" when they have contracts, all of them ended before today, and the account is settled (balance zero). */
function isFormer(array $contracts, float $bal, DateTimeImmutable $today): bool {
    if (!$contracts || abs($bal) >= 0.005) return false;
    $t = $today->format('Y-m-d');
    foreach ($contracts as $c) if (!$c['end_date'] || $c['end_date'] >= $t) return false;
    return true;
}

/** Balance and "former" flag of every tenant (tenant id => ['bal' => float, 'former' => bool]), calculated once per request. */
function tenantStatus(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $today = new DateTimeImmutable('today');
    $chg = [];
    foreach ($pdo->query("SELECT contract_id, valid_from, fee FROM contract_fees ORDER BY valid_from") as $r) $chg[$r['contract_id']][] = $r;
    $paid = $pdo->query("SELECT COALESCE(p.tenant_id, c.tenant_id) AS tid, SUM(p.amount) AS s FROM payments p LEFT JOIN contracts c ON c.id=p.contract_id GROUP BY tid")->fetchAll(PDO::FETCH_KEY_PAIR);
    $due = []; $cs = [];
    foreach ($pdo->query("SELECT * FROM contracts")->fetchAll() as $c) {
        $c['changes'] = $chg[$c['id']] ?? []; $cs[$c['tenant_id']][] = $c;
        foreach (dueDates($c, $today) as $d) $due[$c['tenant_id']] = ($due[$c['tenant_id']] ?? 0.0) + feeAt($c, $d);
    }
    $cache = [];
    foreach ($pdo->query("SELECT id FROM tenants")->fetchAll(PDO::FETCH_COLUMN) as $tid) {
        $bal = round((float)($paid[$tid] ?? 0) - (float)($due[$tid] ?? 0), 2);
        $cache[(int)$tid] = ['bal' => $bal, 'former' => isFormer($cs[$tid] ?? [], $bal, $today)];
    }
    return $cache;
}

function overview(PDO $pdo): void {
    $today = new DateTimeImmutable('today');
    $pays = [];
    foreach ($pdo->query("SELECT p.id, p.pay_date, p.description, p.amount, COALESCE(p.tenant_id, c.tenant_id) AS tid FROM payments p LEFT JOIN contracts c ON c.id=p.contract_id") as $r)
        if ($r['tid'] !== null) $pays[$r['tid']][] = $r;
    $byTenant = [];
    $chg = [];
    foreach ($pdo->query("SELECT contract_id, valid_from, fee FROM contract_fees ORDER BY valid_from") as $r) $chg[$r['contract_id']][] = $r;
    foreach ($pdo->query("SELECT c.*, o.title AS object_title FROM contracts c LEFT JOIN objects o ON o.id=c.object_id")->fetchAll() as $c) { $c['changes'] = $chg[$c['id']] ?? []; $byTenant[$c['tenant_id']][] = $c; }
    $rows = [];
    foreach ($pdo->query("SELECT * FROM tenants")->fetchAll() as $t) {
        $cs = $byTenant[$t['id']] ?? []; $ps = $pays[$t['id']] ?? [];
        if (!$cs && !$ps) continue;
        $L = tenantLedger($cs, $ps, $today); $det = [];
        foreach ($cs as $c) {
            $parts = array_map(fn($g) => $g[1] . ' × ' . money($g[0]), $L['seg'][$c['id']]);
            $det[] = h(cTitle($c) ?: t('Contract #%d', $c['id'])) . ': ' . ($parts ? implode(' ' . t('then') . ' ', $parts) : '0 × ' . money($c['fee'])) . ' ' . ($c['frequency'] === 'annually' ? t('/ year') : t('/ month'));
        }
        $rows[] = ['t' => $t, 'L' => $L, 'due' => $L['due'], 'paid' => $L['paid'], 'bal' => $L['bal'], 'det' => $det, 'former' => isFormer($cs, $L['bal'], $today),
                   'key' => sortKey($t['last_name']) . "\x01" . sortKey((string)$t['first_name'])];
    }
    usort($rows, fn($a, $b) => $a['bal'] <=> $b['bal'] ?: strcmp($a['key'], $b['key']));
    $current = array_values(array_filter($rows, fn($r) => !$r['former']));
    $former = array_values(array_filter($rows, fn($r) => $r['former']));
    $behind = array_filter($current, fn($r) => $r['bal'] < -0.004);
    $owed = -array_sum(array_column($behind, 'bal'));
    $good = count($current) - count($behind);

    $nb = count($behind);
    echo '<h1>' . h(t('Payment overview')) . '</h1><div class="stats"><div class="stat bad"><b>' . money($owed) . '</b>'
       . h(tn($nb, 'outstanding from %d tenant behind with payments', 'outstanding from %d tenants behind with payments', $nb)) . '</div>'
       . '<div class="stat good"><b>' . $good . '</b>' . h(tn($good, 'tenant up to date', 'tenants up to date')) . '</div>' . vacantStat($pdo) . '</div>';
    if (!$rows) { echo '<p class="empty">' . t('Nothing to show yet. Add a tenant and a contract first.') . '</p>'; return; }

    $table = function (array $list): string {
        $o = ('<div class="scroll"><table><thead><tr><th>' . t('Tenant') . '</th><th>' . t('Contracts') . '</th><th class="num">' . t('Due so far') . '</th><th class="num">' . t('Paid') . '</th><th class="num">' . t('Balance') . '</th><th>' . t('Status') . '</th></tr></thead><tbody>');
        foreach ($list as $r) {
            $bad = $r['bal'] < -0.004; $t = $r['t']; $tid = (int)$t['id'];
            $o .= '<tr class="' . ($r['former'] ? 'old' : ($bad ? 'behind' : 'ok')) . '"><td><button type="button" class="link name" aria-expanded="false" aria-controls="d-' . $tid . '">' . h($t['last_name'] . ($t['first_name'] ? ', ' . $t['first_name'] : '')) . '</button></td>'
               . '<td><small>' . ($r['det'] ? implode('<br>', $r['det']) : t('No contract')) . '</small></td>'
               . '<td class="num">' . money($r['due']) . '</td><td class="num">' . money($r['paid']) . '</td>'
               . '<td class="num bal ' . ($bad ? 'bad' : 'good') . '">' . signedMoney($r['bal']) . '</td>'
               . '<td><span class="badge ' . ($r['former'] ? 'off' : ($bad ? 'bad' : 'good')) . '">' . ($r['former'] ? t('Former tenant') : ($bad ? t('Behind') : t('Up to date'))) . '</span></td></tr>'
               . '<tr class="detail" id="d-' . $tid . '" hidden><td colspan="6">' . ledgerHtml($r['L']) . '</td></tr>';
        }
        return $o . '</tbody></table></div>';
    };
    echo $current ? $table($current) : ('<p class="empty" style="padding:1rem 0">' . t('No current tenants.') . '</p>');
    if ($former) echo '<details class="former"><summary>' . h(t('Former tenants (%d)', count($former))) . '</summary>' . $table($former)
                    . '<p class="note" style="margin-top:.5rem">' . t('Former tenants have no running contract any more and nothing is owed or prepaid. A former tenant who owes money, or has paid too much, stays in the main list.') . '</p></details>';
    echo '<p class="note">' . t('Click a tenant’s name to see the receivables and payments since the account was last balanced (at least the last 12 months).') . ' '
       . t('Rent is counted as due in advance: on the start date and then at the start of every month or year, until the contract ends.') . ' '
       . t('A payment counts for a tenant when it is assigned to the tenant directly or through one of their contracts. A positive balance means the tenant has paid ahead.') . '</p>'
       . '<noscript><style>tr.detail[hidden]{display:table-row}</style></noscript>'
       . '<script>document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("button.name");if(!b)return;'
       . 'var d=document.getElementById(b.getAttribute("aria-controls")),o=b.getAttribute("aria-expanded")==="true";'
       . 'b.setAttribute("aria-expanded",o?"false":"true");d.hidden=o;});</script>';
}

/* ---------- rental objects ---------- */
function tidy(string $s): string { return trim(preg_replace('/\s+/u', ' ', $s)); }
function gkey(string $s): string { return lc(tidy($s)); }   // title as a grouping key: case and extra spaces ignored

/** Do two rental periods overlap? A hand-over on the same day (one ends when the next starts) is not an overlap. */
function overlaps(?string $s1, ?string $e1, ?string $s2, ?string $e2): bool {
    return (string)$s1 < ($e2 ?: '9999-12-31') && (string)$s2 < ($e1 ?: '9999-12-31');
}

/** Other contracts of the same object that overlap the given period. */
function contractOverlaps(PDO $pdo, int $objectId, string $start, ?string $end, int $exceptId): array {
    $st = $pdo->prepare("SELECT c.id, c.start_date, c.end_date, t.last_name||COALESCE(', '||t.first_name,'') AS tenant FROM contracts c JOIN tenants t ON t.id=c.tenant_id
                         WHERE c.object_id=? AND c.id<>? AND c.start_date < ? AND COALESCE(c.end_date,'9999-12-31') > ? ORDER BY c.start_date");
    $st->execute([$objectId, $exceptId, $end ?: '9999-12-31', $start]);
    return $st->fetchAll();
}

/** All objects with the last name of the tenant who rents them today (null = vacant). */
function objectRows(PDO $pdo): array {
    $t = date('Y-m-d');
    return $pdo->query("SELECT o.id, o.title, (SELECT t.last_name FROM contracts c JOIN tenants t ON t.id=c.tenant_id WHERE c.object_id=o.id AND c.start_date<='$t'
                        AND (c.end_date IS NULL OR c.end_date>='$t') ORDER BY c.start_date DESC, c.id DESC LIMIT 1) AS cur FROM objects o")->fetchAll();
}

/** Overview card: how many objects are vacant today (only when objects exist). */
function vacantStat(PDO $pdo): string {
    $all = objectRows($pdo);
    if (!$all) return '';
    $n = count(array_filter($all, fn($o) => $o['cur'] === null));
    $na = count($all);
    return '<a class="stat off" href="?p=objects&amp;s=vacant"><b>' . $n . '</b>' . h(tn($na, 'of %d object vacant today', 'of %d objects vacant today', $na)) . '</a>';
}

/** "Contracts for this object" box on the object form: the rental history, newest first. */
function objectHistory(PDO $pdo, int $id): void {
    global $curFee;
    echo '<div class="card feechg"><h3>' . t('Contracts for this object') . '</h3>';
    if (!$id) { echo '<p class="mute" style="margin:0">' . t('Save the object first. Its contracts are listed here afterwards.') . '</p></div>'; return; }
    $st = $pdo->prepare("SELECT c.id, c.start_date, c.end_date, c.frequency, $curFee AS fee, t.last_name||COALESCE(', '||t.first_name,'') AS tenant
                         FROM contracts c JOIN tenants t ON t.id=c.tenant_id WHERE c.object_id=? ORDER BY c.start_date DESC, c.id DESC");
    $st->execute([$id]); $rows = $st->fetchAll(); $today = date('Y-m-d');
    if ($rows) {
        echo '<div class="scroll"><table><thead><tr><th>' . t('Tenant') . '</th><th>' . t('From') . '</th><th>' . t('Until') . '</th><th class="num">' . t('Current rent') . '</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $now = $r['start_date'] <= $today && (!$r['end_date'] || $r['end_date'] >= $today);
            echo '<tr><td>' . h($r['tenant']) . ($now ? (' <span class="badge good">' . t('now') . '</span>') : '') . '</td><td>' . h(dmy($r['start_date'])) . '</td><td>' . ($r['end_date'] ? h(dmy($r['end_date'])) : ('<span class="mute">' . t('open end') . '</span>')) . '</td>'
               . '<td class="num">' . money($r['fee']) . ' ' . ($r['frequency'] === 'annually' ? t('/ year') : t('/ month')) . '</td><td class="act"><a href="?p=contracts&amp;a=edit&amp;id=' . (int)$r['id'] . '">' . t('Open') . '</a></td></tr>';
        }
        echo '</tbody></table></div>';
    } else echo '<p class="mute" style="margin:0 0 .75rem">' . t('This object has not been rented so far.') . '</p>';
    echo '<a class="btn" href="?p=contracts&amp;a=edit&amp;object_id=' . $id . '">' . t('Add a contract for this object') . '</a></div>';
}

/** Hint above the contract and object lists while contracts with a title are not linked to an object yet. */
function unlinkedBanner(PDO $pdo): void {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM contracts WHERE object_id IS NULL AND TRIM(COALESCE(title,''))<>''")->fetchColumn();
    if (!$n) return;
    echo '<div class="hint"><b>' . h(tn($n, '%d contract is not linked to an object yet.', '%d contracts are not linked to an object yet.', $n)) . '</b> <a href="?p=objects&amp;a=migrate">' . h(t('Create objects from the contract titles')) . '</a></div>';
}

/**
 * Contracts without an object, grouped by title (case and extra spaces ignored). Returns [groups, contracts without any title].
 * A group: title (most frequent spelling), rows, spellings, existing object with that title (or null), overlap (several contracts at the same time), type (guess).
 */
function migrationGroups(PDO $pdo): array {
    $existing = [];
    foreach ($pdo->query('SELECT id, title FROM objects ORDER BY id') as $o) if (!isset($existing[gkey($o['title'])])) $existing[gkey($o['title'])] = $o;
    $g = []; $none = [];
    $q = $pdo->query("SELECT c.id, c.title, c.start_date, c.end_date, t.last_name, t.first_name FROM contracts c JOIN tenants t ON t.id=c.tenant_id
                      WHERE c.object_id IS NULL ORDER BY c.start_date, c.id");
    foreach ($q as $r) {
        $title = tidy((string)$r['title']);
        if ($title === '') { $none[] = $r; continue; }
        $k = gkey($title);
        $g[$k]['rows'][] = $r;
        $g[$k]['spell'][$title] = ($g[$k]['spell'][$title] ?? 0) + 1;
    }
    foreach ($g as $k => &$x) {
        $best = ''; $max = 0;
        foreach ($x['spell'] as $title => $cnt) if ($cnt > $max) { $best = (string)$title; $max = $cnt; }
        $x['title'] = $best; $x['existing'] = $existing[$k] ?? null; $x['overlap'] = false;
        $n = count($x['rows']);
        for ($i = 0; $i < $n && !$x['overlap']; $i++)
            for ($j = $i + 1; $j < $n; $j++)
                if (overlaps($x['rows'][$i]['start_date'], $x['rows'][$i]['end_date'], $x['rows'][$j]['start_date'], $x['rows'][$j]['end_date'])) { $x['overlap'] = true; break; }
        $x['type'] = preg_match('/^(\p{L}{3,})\s*[#\d]/u', $best, $m) ? $m[1] : '';   // "Garage 12" → "Garage"
    }
    unset($x);
    $words = [];   // a type is only suggested when the same word starts the title of at least two objects ("Garage 1", "Garage 2" …), so single odd words are not suggested
    foreach ($g as $x) if ($x['type'] !== '') $words[lc($x['type'])] = ($words[lc($x['type'])] ?? 0) + 1;
    foreach ($g as &$x) if ($x['type'] !== '' && $words[lc($x['type'])] < 2) $x['type'] = '';
    unset($x);
    uasort($g, fn($a, $b) => strnatcmp(sortKey($a['title']), sortKey($b['title'])));
    return [$g, $none];
}

function migrateView(PDO $pdo): void {
    [$groups, $none] = migrationGroups($pdo);
    $per = function (array $r): string { return $r['last_name'] . ' (' . dmy($r['start_date']) . ' – ' . ($r['end_date'] ? dmy($r['end_date']) : t('open end')) . ')'; };
    echo '<div class="bar"><h1>' . t('Create objects from contract titles') . '</h1><div class="btns"><a class="btn" href="?p=objects">' . t('Back to the objects') . '</a></div></div>';
    if (!$groups) echo '<p class="empty" style="padding:.5rem 0 1rem">' . t('Every contract with a title is linked to an object already.') . '</p>';
    else {
        $n = array_sum(array_map(fn($x) => count($x['rows']), $groups));
        echo '<p class="note" style="margin-top:0">' . h(tn($n, '%d contract has a title but no object.', '%d contracts have a title but no object.', $n)) . ' ' . h(t('They are grouped by title here (upper/lower case and extra spaces are ignored).')) . ' '
           . t('Each ticked line becomes <b>one object</b>, and all contracts of that line are linked to it. So a garage that was rented one after the other by several tenants becomes one object with its history.') . ' '
           . t('Check the titles and types, untick lines you do not want to convert yet, then click “Create objects”. <b>Nothing is changed before you click.</b> The contracts keep their old titles.') . '</p>'
           . '<form method="post" action="?p=objects&amp;a=migrate">' . csrf()
           . '<p style="margin:.5rem 0"><button type="button" class="btn" onclick="document.querySelectorAll(\'.mig .on\').forEach(function(c){c.checked=true})">' . t('Tick all') . '</button> '
           . '<button type="button" class="btn" onclick="document.querySelectorAll(\'.mig .on\').forEach(function(c){c.checked=false})">' . t('Untick all') . '</button></p>'
           . '<div class="scroll"><table class="mig"><thead><tr><th></th><th>' . t('Object title') . '</th><th>' . t('Type (optional)') . '</th><th>' . t('Contracts') . '</th><th>' . t('Note') . '</th></tr></thead><tbody>';
        $i = 0;
        foreach ($groups as $k => $x) {
            $i++; $names = array_map($per, array_slice($x['rows'], 0, 6)); $more = count($x['rows']) - 6;
            $notes = [];
            if ($x['existing']) $notes[] = t('An object “%s” exists already. The contracts are linked to it.', $x['existing']['title']);
            if ($x['overlap']) $notes[] = '⚠ ' . t('Some of these contracts overlap in time. Maybe several different objects share this title. Not ticked: decide yourself.');
            if (count($x['spell']) > 1) $notes[] = (t('Spellings merged:') . ' ') . implode(', ', array_keys($x['spell']));
            echo '<tr><td><input type="checkbox" class="on" name="g[' . $i . '][on]" value="1" aria-label="' . h(t('Convert')) . '"' . ($x['overlap'] ? '' : ' checked') . '><input type="hidden" name="g[' . $i . '][key]" value="' . h($k) . '"></td>';
            if ($x['existing']) echo '<td>' . h($x['existing']['title']) . '</td><td></td>';
            else echo '<td><input name="g[' . $i . '][title]" value="' . h($x['title']) . '" aria-label="' . h(t('Object title')) . '"></td><td><input name="g[' . $i . '][type]" value="' . h($x['type']) . '" list="objtypes" autocomplete="off" aria-label="' . h(t('Type')) . '"></td>';
            echo '<td><small>' . count($x['rows']) . ': ' . h(implode('; ', $names)) . ($more > 0 ? h(' … ' . t('and %d more', $more)) : '') . '</small></td><td><small>' . h(implode(' ', $notes)) . '</small></td></tr>';
        }
        echo '</tbody></table></div><datalist id="objtypes">' . implode('', array_map(fn($ty) => '<option value="' . h(t($ty)) . '">', ['Garage', 'Apartment', 'Land', 'Garden'])) . '</datalist>'
           . '<div class="btns" style="margin-top:1rem"><button class="primary">' . t('Create objects') . '</button><a class="btn" href="?p=objects">' . t('Cancel') . '</a></div></form>';
    }
    if ($none) {
        echo '<h2>' . t('Contracts without a title') . '</h2><p class="note" style="margin-top:0">' . t('These cannot be converted automatically. Open each one and choose an object (create the object first if needed).') . '</p><ul>';
        foreach (array_slice($none, 0, 30) as $r) echo '<li><a href="?p=contracts&amp;a=edit&amp;id=' . (int)$r['id'] . '">' . h($per($r)) . '</a></li>';
        if (count($none) > 30) echo '<li>' . h(t('… and %d more.', count($none) - 30)) . '</li>';
        echo '</ul>';
    }
}

function migratePost(PDO $pdo): void {
    [$groups] = migrationGroups($pdo);   // recalculated now, so the result is right even if the page was open for a while
    $in = $_POST['g'] ?? []; $todo = [];
    if (!is_array($in)) $in = [];
    foreach ($in as $g) {
        if (!is_array($g) || empty($g['on']) || !isset($groups[(string)($g['key'] ?? '')])) continue;
        $x = $groups[(string)$g['key']];
        $title = $x['existing'] ? $x['existing']['title'] : tidy((string)($g['title'] ?? ''));
        if ($title === '') go('objects', t('An object needs a title (line “%s”). Nothing was changed.', $x['title']), '&a=migrate', true);
        $todo[] = [$x, $title, tidy((string)($g['type'] ?? ''))];
    }
    if (!$todo) go('objects', t('Nothing was ticked, so nothing was changed.'), '&a=migrate', true);
    $made = 0; $linked = 0;
    $pdo->beginTransaction();
    try {
        $byTitle = [];
        foreach ($pdo->query('SELECT id, title FROM objects ORDER BY id') as $o) if (!isset($byTitle[gkey($o['title'])])) $byTitle[gkey($o['title'])] = (int)$o['id'];
        $ins = $pdo->prepare('INSERT INTO objects (title, type) VALUES (?, ?)'); $upd = $pdo->prepare('UPDATE contracts SET object_id=? WHERE id=? AND object_id IS NULL');
        foreach ($todo as [$x, $title, $type]) {
            $k = gkey($title);
            if (!isset($byTitle[$k])) { $ins->execute([$title, $type !== '' ? $type : null]); $byTitle[$k] = (int)$pdo->lastInsertId(); $made++; }   // two lines with the same title end up in one object
            foreach ($x['rows'] as $r) { $upd->execute([$byTitle[$k], (int)$r['id']]); $linked += $upd->rowCount(); }
        }
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    go('objects', t('Created %1$s and linked %2$s.', tn($made, '%d object', '%d objects', $made), tn($linked, '%d contract', '%d contracts', $linked)));
}

/* ---------- year table: payments per object and month (Payments → Year) ---------- */
/** Days at the end of a month whose payments count for the next month (Settings; default 3, 0 = off). */
function cutoffDays(PDO $pdo): int {
    $v = (string)$pdo->query("SELECT v FROM settings WHERE k='cutoff_days'")->fetchColumn();
    return ctype_digit($v) && (int)$v <= 15 ? (int)$v : 3;
}

/** Month ('YYYY-MM') a payment counts for: its own month, or the next one when it was made in the last $n days of its month. */
function payMonth(string $date, int $n): string {
    $y = (int)substr($date, 0, 4); $m = (int)substr($date, 5, 2); $d = (int)substr($date, 8, 2);
    if ($n > 0 && $d > (int)date('t', mktime(0, 0, 0, $m, 1, $y)) - $n) { if (++$m > 12) { $m = 1; $y++; } }
    return sprintf('%04d-%02d', $y, $m);
}

/** Divides $amount (in cents) among the keys of $w in proportion to their weights; the parts add up exactly. */
function propSplit(int $amount, array $w): array {
    $sum = array_sum($w);
    if ($sum <= 0) { $w = array_fill_keys(array_keys($w), 1); $sum = count($w); }
    $out = []; $rem = []; $given = 0;
    foreach ($w as $k => $x) {
        $exact = $amount * $x / $sum; $f = (int)floor($exact);
        $out[$k] = $f; $rem[$k] = $exact - $f; $given += $f;
    }
    $keys = array_keys($rem);
    usort($keys, fn($a, $b) => $rem[$b] <=> $rem[$a] ?: $a <=> $b);
    for ($i = 0, $left = $amount - $given; $i < $left; $i++) $out[$keys[$i]]++;
    return $out;
}

/**
 * A payment of a tenant that belongs to no contract is divided among the tenant's contracts so that every contract gets its rent
 * as closely as possible. Enough for all rents (or more): every contract gets its rent, a surplus is spread in proportion to the rents.
 * Less than all rents: whole rents first (the combination that uses as much of the payment as possible), the rest as a partial payment
 * on the other contracts, in proportion to their rents. $w: contract id => rent due that month (cents). Returns id => cents.
 */
function splitPayment(int $amount, array $w): array {
    $ids = array_keys($w); $k = count($ids);
    if ($k === 1) return [$ids[0] => $amount];
    if ($amount <= 0 || $amount >= array_sum($w) || $k > 12) return propSplit($amount, $w);
    $best = 0; $bestSum = 0;
    for ($mask = 1; $mask < (1 << $k); $mask++) {
        $s = 0;
        for ($i = 0; $i < $k; $i++) if ($mask >> $i & 1) $s += $w[$ids[$i]];
        if ($s <= $amount && $s > $bestSum) { $best = $mask; $bestSum = $s; }
    }
    $out = []; $rest = [];
    foreach ($ids as $i => $id) { if ($best >> $i & 1) $out[$id] = $w[$id]; else $rest[$id] = $w[$id]; }
    foreach (propSplit($amount - $bestSum, $rest) as $id => $v) $out[$id] = $v;
    return $out;
}

/** The words (or "exact phrases") of a search text, lower case; 1.234,56 is turned into 1234,56 like in the payments list. */
function searchWords(string $q): array {
    $out = [];
    preg_match_all('/"([^"]+)"|(\S+)/u', lc($q), $m, PREG_SET_ORDER);
    foreach ($m as $tok) {
        $w = preg_replace('/\s+/u', ' ', trim($tok[1] !== '' ? $tok[1] : ($tok[2] ?? ''), '"'));
        if ($w === '') continue;
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $w)) $w = str_replace('.', '', $w);
        $out[] = $w;
    }
    return $out;
}

/** The "List | Year" switch on the payments page. */
function paySeg(bool $year): string {
    return '<div class="seg" role="group" aria-label="' . h(t('View')) . '">'
         . '<a href="?p=payments"' . ($year ? '' : ' class="on" aria-current="page"') . '>' . h(t('List')) . '</a>'
         . '<a href="?p=payments&amp;a=year"' . ($year ? ' class="on" aria-current="page"' : '') . '>' . h(t('Year')) . '</a></div>';
}

function cents(int $c): string { return number_format($c / 100, 2, ',', '.'); }

/** The month after 'YYYY-MM'. */
function nextYm(string $ym): string {
    $y = (int)substr($ym, 0, 4); $m = (int)substr($ym, 5, 2);
    return $m >= 12 ? sprintf('%04d-01', $y + 1) : sprintf('%04d-%02d', $y, $m + 1);
}

/**
 * Which rents of a contract are still open? Month by month: a payment first covers the rent due in its month; what is left makes up for
 * the oldest rents that are still open; what is left after that is credit for the following months. $due and $paid: month => cents.
 * Returns month => cents still open (only months with something open).
 */
function openRent(array $due, array $paid): array {
    $months = array_merge(array_keys($due), array_keys($paid));
    if (!$months) return [];
    $open = []; $credit = 0;
    for ($ym = min($months), $last = max($months); $ym <= $last; $ym = nextYm($ym)) {
        $avail = ($paid[$ym] ?? 0) + $credit; $d = $due[$ym] ?? 0;
        $use = max(0, min($avail, $d));
        if ($d > $use) $open[$ym] = $d - $use;
        $avail -= $use;
        if ($avail > 0) foreach ($open as $k => $v) {
            $x = min($v, $avail); $avail -= $x;
            if ($x === $v) unset($open[$k]); else $open[$k] = $v - $x;
            if ($avail <= 0) break;
        }
        $credit = $avail;
    }
    return $open;
}

/** Payments of one calendar year: objects as rows, months as columns, the amount paid in each cell; months with rent still open are marked. */
function yearView(PDO $pdo): void {
    global $tn;
    $curY = (int)date('Y');
    $Y = isset($_GET['y']) && is_string($_GET['y']) && ctype_digit($_GET['y']) && (int)$_GET['y'] >= 1900 && (int)$_GET['y'] <= 2200 ? (int)$_GET['y'] : $curY;
    $q = isset($_GET['q']) && is_string($_GET['q']) ? substr(trim($_GET['q']), 0, 200) : '';
    if (!preg_match('//u', $q)) $q = '';
    $words = searchWords($q);
    $nDays = cutoffDays($pdo);

    $sources = []; $hasNone = false;
    foreach ($pdo->query("SELECT DISTINCT COALESCE(source,'') FROM payments")->fetchAll(PDO::FETCH_COLUMN) as $sv) {
        $sv = trim((string)$sv);
        if ($sv === '') $hasNone = true; else $sources[$sv] = true;
    }
    $sources = array_map('strval', array_keys($sources));
    usort($sources, fn($a, $b) => strcmp(sortKey($a), sortKey($b)) ?: strcmp($a, $b));
    $src = isset($_GET['src']) && is_string($_GET['src']) ? trim($_GET['src']) : '';
    if ($src !== '__none' && !in_array($src, $sources, true)) $src = '';

    $short = [t('Jan'), t('Feb'), t('Mar'), t('Apr'), t('May'), t('Jun'), t('Jul'), t('Aug'), t('Sep'), t('Oct'), t('Nov'), t('Dec')];
    $full = [t('January'), t('February'), t('March'), t('April'), t('May'), t('June'), t('July'), t('August'), t('September'), t('October'), t('November'), t('December')];

    // rows: all objects; contracts without an object by their title; payments that belong to no object
    $labels = []; $objs = $pdo->query('SELECT id, title FROM objects')->fetchAll();
    foreach ($objs as &$ob) $ob['k'] = sortKey((string)$ob['title']);
    unset($ob);
    usort($objs, fn($a, $b) => strnatcmp($a['k'], $b['k']) ?: $a['id'] <=> $b['id']);
    foreach ($objs as $ob) $labels['o' . $ob['id']] = (string)$ob['title'];
    $labels['none'] = t('Not assigned to an object');

    $chg = [];
    foreach ($pdo->query('SELECT contract_id, valid_from, fee FROM contract_fees ORDER BY valid_from') as $r) $chg[$r['contract_id']][] = $r;
    $cons = []; $byTenant = [];
    foreach ($pdo->query('SELECT * FROM contracts ORDER BY id')->fetchAll() as $c) { $c['changes'] = $chg[$c['id']] ?? []; $cons[$c['id']] = $c; $byTenant[$c['tenant_id']][] = $c; }
    $rowOf = function (array $c) use (&$labels): string {
        if ($c['object_id'] !== null && $c['object_id'] !== '') return 'o' . $c['object_id'];
        $ti = trim((string)$c['title']);
        if ($ti !== '') { $k = 't' . lc($ti); $labels[$k] = $labels[$k] ?? $ti; return $k; }
        $k = 'c' . $c['id']; $labels[$k] = t('Contract #%d', $c['id']); return $k;
    };
    foreach ($cons as $c) $rowOf($c);                                  // every contract gets its row label
    $names = [];                                                       // tenant id => "Last, First"
    foreach ($pdo->query('SELECT id, last_name, first_name FROM tenants') as $r) $names[$r['id']] = $r['last_name'] . ($r['first_name'] !== null && $r['first_name'] !== '' ? ', ' . $r['first_name'] : '');
    $who = [];                                                         // row => tenants who rent it in the shown year, in the order of their contracts
    $yc = $cons;
    uasort($yc, fn($a, $b) => strcmp($a['start_date'], $b['start_date']) ?: $a['id'] <=> $b['id']);
    foreach ($yc as $c) {
        if ($c['start_date'] > $Y . '-12-31' || ($c['end_date'] && $c['end_date'] < $Y . '-01-01') || !isset($names[$c['tenant_id']])) continue;
        $k = $rowOf($c);
        if (!in_array($names[$c['tenant_id']], $who[$k] ?? [], true)) $who[$k][] = $names[$c['tenant_id']];
    }

    // rent due per contract and month: all of it (to place payments), and only what is due by today (to find what is open)
    $todayStr = date('Y-m-d');
    $lastPay = substr((string)$pdo->query('SELECT MAX(pay_date) FROM payments')->fetchColumn(), 0, 10);
    $cap = (new DateTimeImmutable(max($Y . '-12-31', $todayStr, $lastPay)))->modify('+2 months');
    $dueM = []; $dueT = [];                                            // contract id => month => cents
    $sched = function (array $c) use (&$dueM, &$dueT, $cap, $todayStr): void {
        if (isset($dueM[$c['id']])) return;
        $dueM[$c['id']] = []; $dueT[$c['id']] = [];
        foreach (dueDates($c, $cap) as $d) {
            $k = substr($d, 0, 7); $f = (int)round(feeAt($c, $d) * 100);
            $dueM[$c['id']][$k] = ($dueM[$c['id']][$k] ?? 0) + $f;
            if ($d <= $todayStr) $dueT[$c['id']][$k] = ($dueT[$c['id']][$k] ?? 0) + $f;
        }
    };

    // every payment of all years, placed on contracts (needed to see what later payments make up for)
    $paidC = []; $disp = [];                                           // contract id => month => cents; payments of the shown year
    foreach ($pdo->query("SELECT p.id, p.pay_date, p.description, p.amount, COALESCE(p.source,'') AS source, p.tenant_id, p.contract_id, $tn AS tenant
                          FROM payments p LEFT JOIN tenants t ON t.id=p.tenant_id LEFT JOIN contracts c ON c.id=p.contract_id LEFT JOIN tenants t2 ON t2.id=c.tenant_id
                          ORDER BY p.pay_date, p.id") as $p) {
        $ym = payMonth($p['pay_date'], $nDays);
        $amt = (int)round((float)$p['amount'] * 100);
        $parts = []; $alloc = false;                                   // contract id (or 'none') => cents
        if ($p['contract_id'] !== null && isset($cons[$p['contract_id']])) $parts[(int)$p['contract_id']] = $amt;
        elseif (!($cs = $p['tenant_id'] !== null ? ($byTenant[$p['tenant_id']] ?? []) : [])) $parts['none'] = $amt;
        else {                                                        // the tenant's payment, but no contract: divide it among the tenant's objects
            $first = $ym . '-01'; $last = $ym . '-31'; $w = [];
            $run = array_values(array_filter($cs, fn($c) => $c['start_date'] <= $last && (!$c['end_date'] || $c['end_date'] >= $first)));
            if ($run) {
                foreach ($run as $c) { $sched($c); $e = $dueM[$c['id']][$ym] ?? 0; if ($e > 0) $w[$c['id']] = $e; }
                if (!$w) foreach ($run as $c) $w[$c['id']] = (int)round(feeAt($c, $last) * 100);
            } else {                                                  // no contract runs that month: the one(s) closest in time
                $near = null;
                foreach ($cs as $c) {
                    $dist = $c['start_date'] > $last ? strtotime($c['start_date']) - strtotime($last) : strtotime($first) - strtotime($c['end_date']);
                    if ($near === null || $dist < $near) { $near = $dist; $w = []; }
                    if ($dist === $near) $w[$c['id']] = (int)round(feeAt($c, $c['end_date'] ?: $c['start_date']) * 100);
                }
            }
            $parts = splitPayment($amt, $w);
            $alloc = true;
            if ($amt !== 0) $parts = array_filter($parts, fn($v) => $v !== 0);
        }
        foreach ($parts as $cid => $part) if ($cid !== 'none') $paidC[$cid][$ym] = ($paidC[$cid][$ym] ?? 0) + $part;
        if ((int)substr($ym, 0, 4) === $Y) $disp[] = [$p, $ym, $amt, $parts, $alloc];
    }

    // rent still open per row and month (not influenced by the filters): what is due, minus what was paid before, in or after that month
    $late = []; $openSum = 0; $openN = 0;                              // row => month of the shown year => [due, open] in cents
    foreach ($cons as $cid => $c) {
        $sched($c);
        if (!$dueT[$cid]) continue;
        $open = openRent($dueM[$cid], $paidC[$cid] ?? []); $k = $rowOf($c);   // the rents to come are part of the calculation: a payment first covers its own month
        foreach ($dueT[$cid] as $ym => $d) if ((int)substr($ym, 0, 4) === $Y) { $late[$k][$ym]['due'] = ($late[$k][$ym]['due'] ?? 0) + $d; $late[$k][$ym]['open'] = $late[$k][$ym]['open'] ?? 0; }
        foreach ($open as $ym => $v) if ((int)substr($ym, 0, 4) === $Y && isset($dueT[$cid][$ym])) { $late[$k][$ym]['open'] += $v; $openSum += $v; $openN++; }   // only rents that are due by today
    }

    // the cells: payments of the shown year, after the filters
    $cell = []; $rsum = []; $msum = []; $total = 0; $ids = [];         // row => month => items; sums in cents
    foreach ($disp as [$p, $ym, $amt, $parts, $alloc]) {
        $source = trim($p['source']);
        if ($src === '__none' ? $source !== '' : ($src !== '' && $source !== $src)) continue;
        $byRow = [];
        foreach ($parts as $cid => $part) { $k = $cid === 'none' ? 'none' : $rowOf($cons[$cid]); $byRow[$k] = ($byRow[$k] ?? 0) + $part; }
        $base = lc(dmy($p['pay_date']) . ' ' . $p['pay_date'] . ' ' . $p['tenant'] . ' ' . $p['description'] . ' ' . $source . ' ' . sprintf('%.2f', $p['amount']) . ' ' . str_replace('.', ',', sprintf('%.2f', $p['amount'])));
        foreach ($byRow as $k => $part) {
            $hay = $base . ' ' . lc($labels[$k]);
            foreach ($words as $wd) if (strpos($hay, $wd) === false) continue 2;
            $cell[$k][$ym][] = ['id' => (int)$p['id'], 'date' => $p['pay_date'], 'tenant' => $p['tenant'], 'desc' => $p['description'], 'src' => $source, 'share' => $part, 'full' => $amt,
                                'alloc' => $alloc, 'shift' => substr($p['pay_date'], 0, 7) !== $ym];
            $rsum[$k][$ym] = ($rsum[$k][$ym] ?? 0) + $part; $msum[$ym] = ($msum[$ym] ?? 0) + $part; $total += $part; $ids[$p['id']] = true;
        }
    }

    $isLate = fn(string $k, string $ym): bool => ($late[$k][$ym]['open'] ?? 0) > 0;
    $rows = [];
    foreach ($objs as $ob) $rows[] = 'o' . $ob['id'];
    $extra = [];
    foreach ([array_keys($cell), array_keys($late)] as $ks) foreach ($ks as $k) if ($k[0] !== 'o' && $k !== 'none' && !in_array($k, $extra, true)) {
        if (isset($cell[$k]) || array_filter(array_keys($late[$k] ?? []), fn($ym) => $isLate($k, $ym))) $extra[] = $k;
    }
    usort($extra, fn($a, $b) => strnatcmp(sortKey($labels[$a]), sortKey($labels[$b])) ?: strcmp($a, $b));
    $rows = array_merge($rows, $extra);
    if (isset($cell['none'])) $rows[] = 'none';

    $nPay = count($ids);
    $u = fn(int $y, bool $filters = true) => '?p=payments&amp;a=year&amp;y=' . $y . ($filters && $q !== '' ? '&amp;q=' . rawurlencode($q) : '') . ($filters && $src !== '' ? '&amp;src=' . rawurlencode($src) : '');
    echo '<div class="bar"><div class="ttl"><h1>' . h(t('Payments')) . '</h1>' . paySeg(true) . '</div><div class="btns">'
       . '<a class="btn" href="?p=payments&amp;a=import">' . h(t('Import from Excel')) . '</a>'
       . '<a class="btn primary" href="?p=payments&amp;a=edit">' . h(t('Add %s', t('payment'))) . '</a></div></div>';
    echo '<form class="find" method="get" action="index.php"><input type="hidden" name="p" value="payments"><input type="hidden" name="a" value="year"><input type="hidden" name="y" value="' . $Y . '">'
       . '<input type="search" name="q" value="' . h($q) . '" placeholder="' . h(t('Search %s…', t('payments'))) . '" aria-label="' . h(t('Search')) . '" title="' . h(t('All words must occur somewhere in the row. Put several words in "quotes" to find them exactly in this order.')) . '" autocomplete="off">'
       . '<select name="src" aria-label="' . h(t('Source')) . '" onchange="this.form.submit()"><option value="">' . h(t('All sources')) . '</option>'
       . ($hasNone ? '<option value="__none"' . ($src === '__none' ? ' selected' : '') . '>' . h(t('No source')) . '</option>' : '');
    foreach ($sources as $sv) echo '<option value="' . h($sv) . '"' . ($sv === $src ? ' selected' : '') . '>' . h($sv) . '</option>';
    echo '</select><button class="btn">' . h(t('Search')) . '</button>' . ($q !== '' || $src !== '' ? ' <a class="btn" href="' . $u($Y, false) . '">' . h(t('Clear filters')) . '</a>' : '') . '</form>';
    echo '<div class="ynav"><a class="btn" href="' . $u($Y - 1) . '" aria-label="' . h(t('Previous year')) . '">‹ ' . ($Y - 1) . '</a><b>' . $Y . '</b>'
       . '<a class="btn" href="' . $u($Y + 1) . '" aria-label="' . h(t('Next year')) . '">' . ($Y + 1) . ' ›</a>'
       . ($Y !== $curY ? ' <a class="btn" href="' . $u($curY) . '">' . h(t('This year')) . '</a>' : '') . '</div>';
    echo '<p class="note" style="margin:.25rem 0 .75rem">' . h(tn($nPay, '%d payment', '%d payments', $nPay)) . ' · ' . h(t('total')) . ' ' . h(money($total / 100))
       . ($openN ? ' · <span class="sw"></span>' . h(tn($openN, 'rent still open for %1$d month: %2$s', 'rent still open for %1$d months: %2$s', $openN, money($openSum / 100))) : '') . '</p>';
    if (!$rows) { echo '<p class="empty">' . h(t('No payments in %d.', $Y)) . '</p>'; return; }

    $o = '<div class="scroll"><table class="ytab"><thead><tr><th scope="col">' . h(t('Object')) . '</th>';
    for ($m = 1; $m <= 12; $m++) $o .= '<th scope="col" class="num" title="' . h($full[$m - 1] . ' ' . $Y) . '">' . h($short[$m - 1]) . '</th>';
    $o .= '<th scope="col" class="num tot">' . h(t('Total')) . '</th></tr></thead><tbody>';
    $btn = fn(string $id, string $m, string $text, string $title = '') => '<button type="button" class="cell' . ($text === '–' ? ' nil' : '') . '" data-m="' . $m . '" aria-expanded="false" aria-controls="' . $id . '"' . ($title !== '' ? ' title="' . h($title) . '"' : '') . '>' . h($text) . '</button>';
    $dueTxt = function (string $k, string $ym) use ($late): string {       // "Rent due …, still open …" for a month of a row
        $d = $late[$k][$ym]['due'] ?? 0; $op = $late[$k][$ym]['open'] ?? 0;
        return $op > 0 ? t('Rent due: %1$s. Still open: %2$s.', money($d / 100), money($op / 100)) : '';
    };
    foreach ($rows as $n => $k) {
        $id = 'yd-' . $n; $items = isset($cell[$k]);
        $lm = array_values(array_filter(array_keys($late[$k] ?? []), fn($ym) => $isLate($k, $ym)));
        $has = $items || $lm;
        $o .= '<tr><td>' . h($labels[$k]) . (!empty($who[$k]) ? '<br><small class="who">' . h(implode(' → ', $who[$k])) . '</small>' : '') . '</td>';
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $Y, $m); $v = $rsum[$k][$ym] ?? null; $lt = $isLate($k, $ym);
            $tip = $lt ? $dueTxt($k, $ym) : '';
            if (isset($cell[$k][$ym])) $o .= '<td class="num' . ($v < 0 ? ' neg' : '') . ($lt ? ' late' : '') . '">' . $btn($id, $ym, cents($v), $tip) . '</td>';
            elseif ($lt) $o .= '<td class="num late">' . $btn($id, $ym, '–', t('No payment received.') . ' ' . $tip) . '</td>';
            else $o .= '<td class="num mute">–</td>';
        }
        $rt = array_sum($rsum[$k] ?? []);
        $o .= $items ? '<td class="num tot' . ($rt < 0 ? ' neg' : '') . '">' . $btn($id, 'all', cents($rt)) . '</td></tr>' : '<td class="num tot mute">–</td></tr>';
        if (!$has) continue;
        $o .= '<tr class="detail" id="' . $id . '" hidden><td colspan="14"><div class="dd">';
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $Y, $m);
            if (empty($cell[$k][$ym]) && !$isLate($k, $ym)) continue;
            $o .= '<div class="dm" data-m="' . $ym . '"><h4>' . h($full[$m - 1] . ' ' . $Y) . ' – ' . h($labels[$k]) . '</h4>';
            if ($isLate($k, $ym)) $o .= '<p class="dnote">' . h(empty($cell[$k][$ym]) ? t('No payment received.') . ' ' . $dueTxt($k, $ym) : $dueTxt($k, $ym)) . '</p>';
            if (!empty($cell[$k][$ym])) {
                $o .= '<div class="scroll"><table><thead><tr><th>' . h(t('Date')) . '</th><th>' . h(t('Tenant')) . '</th><th>' . h(t('Description')) . '</th><th>' . h(t('Source')) . '</th><th class="num">' . h(t('Amount')) . '</th><th></th></tr></thead><tbody>';
                foreach ($cell[$k][$ym] as $it) {
                    $note = ($it['alloc'] ? '<br><small>' . h(t('Part of a payment of %s that is divided among the tenant’s objects.', money($it['full'] / 100))) . '</small>' : '')
                          . ($it['shift'] ? '<br><small>' . h(t('Paid at the end of the previous month, counts for this month.')) . '</small>' : '');
                    $o .= '<tr><td>' . h(dmy($it['date'])) . '</td><td>' . h($it['tenant']) . '</td><td class="wrap">' . h($it['desc']) . $note . '</td><td>' . h($it['src']) . '</td>'
                        . '<td class="num' . ($it['share'] < 0 ? ' neg' : '') . '">' . h(money($it['share'] / 100)) . '</td><td class="act"><a href="?p=payments&amp;a=edit&amp;id=' . $it['id'] . '">' . h(t('Edit')) . '</a></td></tr>';
                }
                $o .= '</tbody></table></div>';
            }
            $o .= '</div>';
        }
        $o .= '</div></td></tr>';
    }
    $o .= '</tbody><tfoot><tr><td>' . h(t('Total')) . '</td>';
    for ($m = 1; $m <= 12; $m++) { $v = $msum[sprintf('%04d-%02d', $Y, $m)] ?? null; $o .= $v === null ? '<td class="num mute">–</td>' : '<td class="num' . ($v < 0 ? ' neg' : '') . '">' . cents($v) . '</td>'; }
    $o .= '<td class="num tot' . ($total < 0 ? ' neg' : '') . '">' . cents($total) . '</td></tr></tfoot></table></div>';
    echo $o;
    echo '<p class="note"><span class="sw"></span>' . h(t('Yellow: the rent of that month is not (fully) paid yet. A later payment that makes up for it turns the month back to normal. Rent is due in advance, on the start date and then every month or year, as in the overview; the colouring does not depend on the filters.')) . '</p>'
       . '<p class="note" style="margin-top:.5rem">' . h(t('All amounts in %s. Click an amount to see the payments behind it.', $GLOBALS['cfg']['currency'])) . ' '
       . h($nDays > 0 ? tn($nDays, 'A payment made on the last day of a month counts for the next month, so payments from the end of December appear in January of the following year.', 'A payment made in the last %d days of a month counts for the next month, so payments from the end of December appear in January of the following year.', $nDays)
                       : t('A payment counts for the month of its date.')) . ' <a href="?p=ignore_rules">' . h(t('Change this under Settings.')) . '</a> '
       . h(t('A payment that belongs to a tenant but to no contract is divided among the tenant’s objects so that each gets its rent as closely as possible: whole rents first, a remainder as a partial payment, a surplus in proportion to the rents. Payments without a tenant or contract are shown in the last row.')) . '</p>'
       . '<noscript><style>.ytab tr.detail[hidden]{display:table-row}</style></noscript>'
       . '<script>(function(){var t=document.querySelector(".ytab");if(!t)return;t.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("button.cell");if(!b)return;'
       . 'var d=document.getElementById(b.getAttribute("aria-controls")),m=b.getAttribute("data-m"),same=!d.hidden&&d.getAttribute("data-open")===m;'
       . 'Array.prototype.forEach.call(t.querySelectorAll("button.cell[aria-controls="+d.id+"]"),function(x){x.setAttribute("aria-expanded","false")});'
       . 'if(same){d.hidden=true;d.removeAttribute("data-open");return}'
       . 'd.hidden=false;d.setAttribute("data-open",m);b.setAttribute("aria-expanded","true");'
       . 'Array.prototype.forEach.call(d.querySelectorAll(".dm"),function(x){x.hidden=!(m==="all"||x.getAttribute("data-m")===m)})});})();</script>';
}

/* ---------- actions ---------- */
$p = $_GET['p'] ?? 'overview';
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$row = []; $errs = []; $importErrs = [];

if ($a === 'template' && isset($E[$p])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $p . '-template.csv"');
    echo "\xEF\xBB\xBF" . implode(';', array_map('plainLabel', $E[$p]['fields'])) . "\r\n";
    exit;
}

if ($p === 'bank' && $a === 'fints_find' && function_exists('fintsFind')) fintsFind($pdo);   // suggestions while typing the bank (JSON, exits)
if ($p === 'bank' && $a === 'pat_check' && function_exists('bankPatCheck')) bankPatCheck($pdo);       // live check of patterns in the import review (JSON, exits)

if ($a === 'rows' && isset($E[$p]) && empty($E[$p]['nosearch'])) {          // next batch of a list, for scrolling and searching
    session_write_close();
    $ent = $E[$p]; $off = max(0, (int)($_GET['offset'] ?? 0));
    [$q, $t, $s] = listParams($ent);
    [$rows, $n, $sum] = listFetch($ent, $pdo, $q, $t, $off, LISTPAGE, $s);
    $shown = $off + count($rows);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode(['html' => listRows($ent, $p, $rows, $off), 'next' => $shown < $n ? $shown : -1, 'count' => $n, 'info' => listInfo($ent, $shown, $n, $sum)],
                     JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) { http_response_code(413); exit(t('The upload is larger than this server allows (post_max_size = %s). Go back and try a smaller file.', ini_get('post_max_size'))); }
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit(t('Invalid security token. Go back, reload the page and try again.')); }
    if ($p === 'ignore_rules' && $a === 'lang') {
        $l = (string)($_POST['language'] ?? '') === 'de' ? 'de' : 'en';
        $pdo->prepare("INSERT OR REPLACE INTO settings(k, v) VALUES ('language', ?)")->execute([$l]);
        setLang($l); setLangCookie($l);
        go('ignore_rules', t('Language saved.'));
    }
    if ($p === 'ignore_rules' && $a === 'cutoff') {
        $d = trim((string)($_POST['days'] ?? ''));
        if (!ctype_digit($d) || (int)$d > 15) go('ignore_rules', t('Enter a whole number from 0 to 15.'), '', true);
        $pdo->prepare("INSERT OR REPLACE INTO settings(k, v) VALUES ('cutoff_days', ?)")->execute([(string)(int)$d]);
        go('ignore_rules', t('Setting saved.'));
    }
    if ($p === 'bank' && fintsOn($a)) fintsPost($pdo, $a);
    elseif ($p === 'bank') bankPost($pdo, $a);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($E[$p])) {
    $ent = $E[$p];
    if ($p === 'objects' && $a === 'migrate') migratePost($pdo);
    if ($p === 'contracts' && ($a === 'fee_add' || $a === 'fee_delete')) {
        $st = $pdo->prepare('SELECT * FROM contracts WHERE id=?'); $st->execute([$id]); $c = $st->fetch();
        if (!$c) go($p, t('Record not found.'), '', true);
        $back = '&a=edit&id=' . $id . listCtx($ent);
        if ($a === 'fee_delete') {
            $pdo->prepare('DELETE FROM contract_fees WHERE id=? AND contract_id=?')->execute([(int)($_GET['fid'] ?? 0), $id]);
            go($p, t('Rent change removed.'), $back);
        }
        $from = trim((string)($_POST['valid_from'] ?? '')); $fee = str_replace(',', '.', trim((string)($_POST['fee'] ?? '')));
        $d = DateTime::createFromFormat('Y-m-d', $from); $why = '';
        if (!$d || $d->format('Y-m-d') !== $from) $why = t('Enter a valid date for the rent change.');
        elseif (!is_numeric($fee) || (float)$fee < 0) $why = t('Enter the new rent as a number.');
        elseif ($from <= $c['start_date']) $why = t('A rent change must be after the start of the contract (%s). To change the starting rent, edit the rental fee above.', dmy($c['start_date']));
        elseif ($c['end_date'] && $from > $c['end_date']) $why = t('The contract ends before that date.');
        if ($why) go($p, $why, $back, true);
        $pdo->prepare('INSERT OR REPLACE INTO contract_fees (contract_id, valid_from, fee) VALUES (?,?,?)')->execute([$id, $from, round((float)$fee, 2)]);   // same date again = replaces the earlier entry
        go($p, t('Rent change saved.'), $back);
    }
    if ($a === 'delete') {
        if ($p === 'objects') {
            $st = $pdo->prepare('SELECT COUNT(*) FROM contracts WHERE object_id=?'); $st->execute([$id]); $n = (int)$st->fetchColumn();
            if ($n) go($p, tn($n, 'This object has %d contract, so it cannot be deleted. Open the object to see it. Delete or re-assign that contract first.', 'This object has %d contracts, so it cannot be deleted. Open the object to see them. Delete or re-assign those contracts first.', $n), listCtx($ent), true);
        }
        try { $pdo->prepare("DELETE FROM $p WHERE id=?")->execute([$id]); go($p, t('Deleted.'), listCtx($ent)); }
        catch (PDOException $e) { go($p, t('Cannot delete: other records (contracts, payments) still refer to it. Remove those first.'), listCtx($ent), true); }
    }
    if ($a === 'import' && empty($ent['noimport'])) {
        try {
            $up = $_FILES['file'] ?? null;
            if (!$up || $up['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(t('Choose a file to upload (server limit: %s).', ini_get('upload_max_filesize')));
            $ext = strtolower(pathinfo($up['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'csv'], true)) throw new RuntimeException(t('Upload an .xlsx or .csv file.'));
            [$n, $importErrs] = importRows($ent, $p, $ext === 'xlsx' ? readXlsx($up['tmp_name']) : readCsv($up['tmp_name']), $pdo);
            if (!$importErrs) go($p, t('Imported %1$d %2$s.', $n, $n === 1 ? entOne($ent) : entPlural($ent)));
        } catch (RuntimeException $e) { $importErrs = [$e->getMessage()]; }
        $a = 'import';
    }
    if ($a === 'save') {
        [$vals, $errs] = cleanRow($ent, $_POST, $pdo, false, $id);
        if (!$errs) {
            saveRow($pdo, $p, $vals, $id);
            $msg = t('Saved.'); $warn = false;
            if ($p === 'contracts' && !empty($vals['object_id']) && ($ov = contractOverlaps($pdo, (int)$vals['object_id'], $vals['start_date'], $vals['end_date'], $id ?: (int)$pdo->lastInsertId()))) {
                $msg = t('Saved, but please check: this object is already rented in that period by') . "\n" . implode("\n", array_map(fn($o) => '• ' . $o['tenant'] . ' (' . dmy($o['start_date']) . ' – ' . ($o['end_date'] ? dmy($o['end_date']) : t('open end')) . ')', $ov)); $warn = true;
            }
            go($p, $msg, listCtx($ent), $warn);
        }
        $row = $_POST; $a = 'edit';
    }
}

$flash = $_SESSION['flash'] ?? ''; $flashErr = !empty($_SESSION['flash_err']); unset($_SESSION['flash'], $_SESSION['flash_err']);
if (!isset($E[$p]) && $p !== 'bank') $p = 'overview';
head($p === 'overview' ? t('Overview') : ($p === 'bank' ? t('Bank import') : ($p === 'ignore_rules' ? t('Settings') : t($E[$p]['label']))), $p);
if ($flash) echo '<div class="' . ($flashErr ? 'errs' : 'flash') . '">' . nl2br(h($flash)) . '</div>';

if ($p === 'overview') {
    overview($pdo);
} elseif ($p === 'bank') {
    if (fintsOn($a)) fintsPage($pdo, $a); else bankPage($pdo, $a);
} elseif ($p === 'objects' && $a === 'migrate') {
    migrateView($pdo);
} elseif ($p === 'payments' && $a === 'year') {
    yearView($pdo);
} elseif ($a === 'edit') {
    if (!$row) {
        if ($id) {
            $st = $pdo->prepare("SELECT * FROM $p WHERE id=?"); $st->execute([$id]);
            $row = $st->fetch() ?: go($p, t('Record not found.'), '', true);
        } else $row = ['start_date' => date('Y-m-d'), 'pay_date' => date('Y-m-d'), 'frequency' => 'monthly', 'active' => '1', 'object_id' => ctype_digit((string)($_GET['object_id'] ?? '')) ? (string)$_GET['object_id'] : ''];
    }
    formView($E[$p], $p, $pdo, $row, $errs, $id);
} elseif ($a === 'import' && empty($E[$p]['noimport'])) {
    importView($E[$p], $p, $importErrs);
} else {
    if ($p === 'ignore_rules') { languageCard(); yearSettingsCard($pdo); }
    listView($E[$p], $p, $pdo);
}
foot();
