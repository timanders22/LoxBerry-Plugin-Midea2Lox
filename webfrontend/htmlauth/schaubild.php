<?php
/**
 * Gemeinsames Schaubild-Modul der LoxBerry-Plugins des Hauses.
 *
 * Stammfassung: Werkzeuge/gemeinsam/schaubild.php, in jeder Linie byte-gleich neben ihrer Bibliothek; schaubild.css und
 * schaubild.js liegen in webfrontend/htmlauth/. Die Linie liefert nur webfrontend/htmlauth/schaubild_linie.php
 * (Rueckgabe ein Feld, siehe schaubild_linie_mangel()). Beschreibung der Bauteile: Regeln/04, Abschnitt Schaubild.
 *
 * Kommandozeile: php schaubild.php --selbsttest
 *                php schaubild.php --beschreibung PFAD/schaubild_linie.php   (JSON fuer die Kacheln des Dashboards)
 */
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
        && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit;
}
if (!function_exists('schaubild_fassung')) {

if (!defined('SCHAUBILD_BAND_MAX')) { define('SCHAUBILD_BAND_MAX', 20); }
if (!defined('SCHAUBILD_BAND_JE')) { define('SCHAUBILD_BAND_JE', 5); }

function schaubild_fassung() { return '1.0.0'; }

/* ---- Texte und Zahlen ---- */

function schaubild_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function schaubild_t($id, array $L)
{
    return isset($L['t']) && is_callable($L['t']) ? (string) call_user_func($L['t'], 'SCHAUBILD.' . $id) : 'SCHAUBILD.' . $id;
}

function schaubild_deutsch(array $L) { return schaubild_t('SPRACHE', $L) !== 'en'; }

/** Zahl in der Sprache der Oberflaeche; null ist ein Gedankenstrich, nie 0. */
function schaubild_zahl($w, $stellen, array $L)
{
    if (!is_int($w) && !is_float($w)) { return '–'; }
    if (!is_finite((float) $w)) { return '–'; }
    $de = schaubild_deutsch($L);
    $s = number_format((float) $w, max(0, min(4, (int) $stellen)), $de ? ',' : '.', $de ? '.' : ',');
    return preg_replace('/^-(?=[0.,]*\z)/', '', $s);
}

function schaubild_mit($w, array $x, array $L)
{
    $e = isset($x['einheit']) ? (string) $x['einheit'] : '';
    return schaubild_zahl($w, isset($x['stellen']) ? $x['stellen'] : 0, $L) . ($e !== '' ? "\xC2\xA0" . $e : '');
}

function schaubild_dauer($s, array $L)
{
    $s = (int) max(0, $s);
    if ($s < 60) { return $s . ' s'; }
    if ($s < 3600) { return intdiv($s, 60) . ' min'; }
    if ($s < 172800) { return intdiv($s, 3600) . ' h' . ($s % 3600 >= 60 ? ' ' . intdiv($s % 3600, 60) . ' min' : ''); }
    return sprintf(schaubild_t('TAGE', $L), intdiv($s, 86400));
}

function schaubild_wochentag($ts, array $L)
{
    $t = explode(',', schaubild_t('WOCHENTAGE', $L));
    $i = (int) date('w', (int) $ts);
    return isset($t[$i]) ? $t[$i] : date('D', (int) $ts);
}

/** Zeitspanne als Text; ganze Tage als Datum statt „00:00–23:59“. */
function schaubild_spanne($a, $b, array $L)
{
    $ende = date('H:i', $b);
    if (date('H:i', $a) !== '00:00' || !in_array($ende, array('00:00', '23:59'), true) || $b - $a < 80000) { return date('H:i', $a) . '–' . $ende; }
    $d = schaubild_deutsch($L) ? 'd.m.' : 'j M';
    $von = date($d, $a);
    $bis = date($d, $ende === '00:00' ? $b - 60 : $b);
    return $von === $bis ? $von : $von . '–' . $bis;
}

function schaubild_wert_da($w) { return (is_int($w) || is_float($w)) && is_finite((float) $w); }

/* ---- Einstellungen: Block 'schaubild' der Konfiguration ---- */

function schaubild_vorgaben() { return array('takt' => 10, 'steuern' => 0); }

/** Beanstandungen zu einem Block: Liste von Kennungen (BLOCK_FORM, BLOCK_TAKT, BLOCK_STEUERN), nie ein Wert. */
function schaubild_block_pruefen($w)
{
    if (!is_array($w)) { return array('BLOCK_FORM'); }
    $f = array();
    $zahl = function ($x) { return is_int($x) ? $x : (is_string($x) && preg_match('/^[0-9]{1,3}\z/', $x) === 1 ? (int) $x : null); };
    if (array_key_exists('takt', $w)) { $t = $zahl($w['takt']); if ($t === null || $t < 5 || $t > 60) { $f[] = 'BLOCK_TAKT'; } }
    if (array_key_exists('steuern', $w) && !in_array($zahl($w['steuern']), array(0, 1), true)) { $f[] = 'BLOCK_STEUERN'; }
    if (array_diff(array_keys($w), array('takt', 'steuern'))) { $f[] = 'BLOCK_FORM'; }
    return $f;
}

/** Der geltende Block; ein ungueltiger gilt als Vorgabe, also ohne Steuern. Rueckgabe array(block, beanstandungen). */
function schaubild_block($w)
{
    if ($w === null) { return array(schaubild_vorgaben(), array()); }
    $f = schaubild_block_pruefen($w);
    if ($f) { return array(schaubild_vorgaben(), $f); }
    $w += schaubild_vorgaben();
    return array(array('takt' => (int) $w['takt'], 'steuern' => (int) $w['steuern']), array());
}

function schaubild_block_ok($w) { return !schaubild_block_pruefen($w); }

/** Knoten fuer das Sicherungsmodul; fehlt der Block in einer aelteren Sicherung, bleibt der geltende. */
function schaubild_sicherung_knoten(array $L = array())
{
    return array(
        'art' => 'block',
        'schluessel' => array('takt' => array('art' => 'wert'), 'steuern' => array('art' => 'wert')),
        'fehlt' => 'behalten',
        'pruefen' => function ($w) use ($L) {
            $aus = array();
            foreach (schaubild_block_pruefen($w) as $k) { $aus[] = 'schaubild: ' . schaubild_t($k, $L); }
            return $aus;
        },
    );
}

/* ---- Beschreibung ---- */

/** Was an schaubild_linie.php fehlt; array() = in Ordnung. */
function schaubild_linie_mangel($L)
{
    if (!is_array($L)) { return array('keine Liste'); }
    $f = array();
    foreach (array('t', 'bild', 'cfg', 'speichern') as $k) { if (!isset($L[$k]) || !is_callable($L[$k])) { $f[] = $k; } }
    foreach (array('sperre', 'befehle', 'einstellen') as $k) { if (isset($L[$k]) && !is_callable($L[$k])) { $f[] = $k; } }
    if (!isset($L['titel']) || !is_string($L['titel']) || $L['titel'] === '') { $f[] = 'titel'; }
    return $f;
}

/** Die Beschreibung der Linie; ein Abbruch in der Linie ergibt ein leeres Bild mit Satz statt einer weissen Seite. */
function schaubild_bild(array $L)
{
    try { $b = call_user_func($L['bild']); } catch (Throwable $e) {
        error_log('schaubild: ' . get_class($e) . ' ' . $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine());
        $b = array('hinweis' => schaubild_t('FEHLER', $L), 'fehler' => 1);
    }
    if (!is_array($b)) { $b = array('hinweis' => schaubild_t('FEHLER', $L), 'fehler' => 1); }
    return $b + array('stand' => null, 'alt_ab' => 900, 'hinweis' => '', 'teile' => array(), 'regler' => array());
}

/** Welche Felder eine Bildart kennt; ein unbekanntes ist ein Tippfehler, den sonst niemand sieht. */
function schaubild_felder()
{
    $linie = array('name', 'wert', 'art', 'regler', 'zaehlen');
    $band = array('name', 'von', 'bis', 'art');
    return array(
        'verlauf' => array('einheit,stellen,reihen,luecke,von,bis,min,max,linien,baender', array('reihen' => array('name', 'punkte'), 'linien' => $linie, 'baender' => $band)),
        'balken' => array('einheit,stellen,balken,legende,fenster,min,max,linien,baender', array('balken' => array('name', 'text', 'wert', 'teile', 'art', 'jetzt'), 'linien' => $linie, 'baender' => $band)),
        'ring' => array('ringe', array('ringe' => array('name', 'wert', 'einheit', 'stellen', 'unter', 'marken', 'art', 'min', 'max'))),
        'zeitleiste' => array('von,bis,jetzt,legende,spuren', array('spuren' => array('name', 'unter', 'strecken'))),
        'fluss' => array('knoten,kanten,schwelle', array('knoten' => array('id', 'name', 'unter', 'wert', 'einheit', 'stellen', 'art', 'platz', 'symbol'), 'kanten' => array('von', 'nach', 'wert', 'einheit', 'stellen', 'art'))),
        'karten' => array('karten', array('karten' => array('name', 'text', 'lage', 'bild', 'fahrzeug', 'anteil', 'anteil_text', 'werte', 'regler'))),
        'plan' => array('x,y,kompass,punkte,flaechen,linien', array('punkte' => array('name', 'x', 'y', 'art', 'text', 'spur', 'sonne'), 'flaechen' => array('name', 'art', 'ecken', 'ort'), 'linien' => array('name', 'art', 'punkte', 'ort'))),
    );
}

/** Unbekannte Felder eines Bildes. */
function schaubild_fremd(array $t)
{
    list($oben, $innen) = schaubild_felder()[$t['art']];
    $f = array_diff(array_keys($t), explode(',', 'art,id,titel,text,leer,' . $oben));
    foreach ($innen as $k => $erlaubt) {
        foreach (isset($t[$k]) && is_array($t[$k]) ? $t[$k] : array() as $x) {
            foreach (is_array($x) ? array_diff(array_keys($x), $erlaubt) : array() as $w) { $f[] = $k . '.' . $w; }
        }
    }
    return array_values(array_unique($f));
}

/** Formfehler einer Beschreibung, fuer den Reiter Test; array() = in Ordnung. */
function schaubild_mangel(array $b)
{
    $f = array();
    $pflicht = array('verlauf' => 'reihen', 'balken' => 'balken', 'ring' => 'ringe', 'zeitleiste' => 'spuren', 'fluss' => 'knoten',
                     'karten' => 'karten', 'plan' => 'punkte');
    if (!empty($b['fehler'])) { $f[] = 'Abbruch'; }
    foreach ($b['teile'] as $i => $t) {
        $a = is_array($t) && isset($t['art']) ? (string) $t['art'] : '';
        if (!isset($pflicht[$a]) || !isset($t[$pflicht[$a]]) || !is_array($t[$pflicht[$a]])) { $f[] = 'Teil ' . $i . ' ' . $a; continue; }
        if (!isset($t['titel']) || trim((string) $t['titel']) === '') { $f[] = 'Teil ' . $i . ' ohne Titel'; }
        foreach (schaubild_fremd($t) as $k) { $f[] = 'Teil ' . $i . ' ' . $a . ': ' . $k; }
    }
    $ids = array();
    foreach ($b['regler'] as $r) {
        $id = isset($r['id']) ? (string) $r['id'] : '';
        if (preg_match('/^[a-z0-9_]{1,60}\z/', $id) !== 1 || isset($ids[$id])) { $f[] = 'Regler ' . $id; }
        $ids[$id] = 1;
        if (!isset($r['name']) || trim((string) $r['name']) === '') { $f[] = 'Regler ' . $id . ' ohne Name'; }
    }
    return $f;
}

/* ---- Skalen ---- */

/** Runde Teilung: array(unten, oben, schritt). */
function schaubild_skala($min, $max, $n = 4)
{
    if ($max <= $min) { $max = $min + ($min == 0 ? 1 : abs($min) * 0.1); }
    $roh = ($max - $min) / $n;
    $p = pow(10, floor(log10($roh)));
    $s = 10 * $p;
    foreach (array(1, 2, 2.5, 5) as $f) { if ($f * $p >= $roh - 1e-12) { $s = $f * $p; break; } }
    return array(floor($min / $s + 1e-9) * $s, ceil($max / $s - 1e-9) * $s, $s);
}

function schaubild_prozent($w, $lo, $hi) { return $hi > $lo ? round(max(0, min(100, 100 * ($w - $lo) / ($hi - $lo))), 2) : 0; }

/** Marken einer Zeitachse: Liste von array(Prozent, Text). */
function schaubild_zeitmarken($von, $bis, array $L)
{
    $sp = $bis - $von;
    if ($sp <= 0) { return array(); }
    $aus = array();
    if ($sp <= 200000) {
        $h = $sp <= 8 * 3600 ? 1 : ($sp <= 16 * 3600 ? 2 : ($sp <= 100000 ? 4 : 12));
        $t = mktime((int) (ceil((int) date('G', $von) / $h) * $h), 0, 0, (int) date('n', $von), (int) date('j', $von), (int) date('Y', $von));
        for ($i = 0; $i < 60 && $t <= $bis; $i++) {
            if ($t >= $von) {
                $g = (int) date('G', $t);
                $aus[] = array(schaubild_prozent($t, $von, $bis), $g === 0 && $sp > 90000 ? schaubild_wochentag($t, $L) : sprintf(schaubild_t('UHR', $L), $g));
            }
            $t = mktime((int) date('G', $t) + $h, 0, 0, (int) date('n', $t), (int) date('j', $t), (int) date('Y', $t));
        }
        return $aus;
    }
    $tage = $sp <= 8 * 86400 ? 1 : ($sp <= 16 * 86400 ? 2 : ($sp <= 40 * 86400 ? 7 : ($sp <= 100 * 86400 ? 14 : 61)));
    $t = mktime(0, 0, 0, (int) date('n', $von), (int) date('j', $von) + 1, (int) date('Y', $von));
    for ($i = 0; $i < 60 && $t <= $bis; $i++) {
        $aus[] = array(schaubild_prozent($t, $von, $bis), $tage === 1 ? schaubild_wochentag($t, $L) : date(schaubild_deutsch($L) ? 'j.n.' : 'j M', $t));
        $t = mktime(0, 0, 0, (int) date('n', $t), (int) date('j', $t) + $tage, (int) date('Y', $t));
    }
    return $aus;
}

function schaubild_farbe($i) { return 'sb-f' . (1 + ((int) $i) % 8); }

function schaubild_art($a) { return in_array($a, array('gut', 'warn', 'ernst', 'schlecht', 'grau', 'plan'), true) ? ' sb-a-' . $a : ''; }

function schaubild_achse_x(array $m)
{
    $h = '';
    $letzte = -100;
    foreach ($m as $x) {
        if ($x[0] - $letzte < 5 || $x[0] > 99.5) { continue; }
        $h .= '<span' . ($x[0] > 93 ? ' class="sb-rechts"' : '') . ' style="left:' . $x[0] . '%">' . schaubild_e($x[1]) . '</span>';
        $letzte = $x[0];
    }
    return '<div class="sb-x" aria-hidden="true">' . $h . '</div>';
}

function schaubild_achse_y($lo, $hi, $s, array $t, array $L)
{
    $st = isset($t['stellen']) ? (int) $t['stellen'] : 0;
    $n = $s >= 1 && abs($s - round($s)) < 1e-9 ? 0 : max($st, $s < 0.1 ? 2 : 1);
    $h = '';
    $g = '';
    for ($i = 0, $w = $lo; $i < 12 && $w <= $hi + $s * 1e-6; $i++, $w = $lo + $i * $s) {
        $p = schaubild_prozent($w, $lo, $hi);
        $h .= '<span style="bottom:' . $p . '%">' . schaubild_e(schaubild_zahl($w, $n, $L)) . '</span>';
        $g .= '<i class="' . (abs($w) < $s * 1e-6 ? 'sb-null' : '') . '" style="bottom:' . $p . '%"></i>';
    }
    return array('<div class="sb-y" aria-hidden="true">' . $h . '</div>', $g);
}

/** Feste Linien und Baender eines Bildes mit senkrechter Skala. */
function schaubild_linien(array $t, $lo, $hi, array $L)
{
    $h = '';
    foreach (isset($t['baender']) ? $t['baender'] : array() as $b) {
        $u = schaubild_prozent($b['von'], $lo, $hi);
        $o = schaubild_prozent($b['bis'], $lo, $hi);
        $h .= '<b class="sb-band' . schaubild_art(isset($b['art']) ? $b['art'] : 'gut') . '" style="bottom:' . $u . '%;height:' . ($o - $u) . '%"><small>' . schaubild_e($b['name']) . '</small></b>';
    }
    foreach (isset($t['linien']) ? $t['linien'] : array() as $x) {
        if (!schaubild_wert_da($x['wert']) || $x['wert'] < $lo || $x['wert'] > $hi) { continue; }
        $r = isset($x['regler']) ? ' data-sb-zieh="' . schaubild_e($x['regler']) . '" data-lo="' . (float) $lo . '" data-hi="' . (float) $hi . '"' : '';
        $h .= '<b class="sb-grenze' . schaubild_art(isset($x['art']) ? $x['art'] : '') . '"' . $r . ' style="bottom:' . schaubild_prozent($x['wert'], $lo, $hi) . '%"><small>'
            . schaubild_e($x['name']) . ' <span>' . schaubild_e(schaubild_mit($x['wert'], $t, $L)) . '</span></small></b>';
    }
    return $h;
}

function schaubild_grenzen(array $t, array $w)
{
    foreach (isset($t['linien']) ? $t['linien'] : array() as $x) { if (schaubild_wert_da($x['wert'])) { $w[] = $x['wert']; } }
    foreach (isset($t['baender']) ? $t['baender'] : array() as $x) { $w[] = $x['von']; $w[] = $x['bis']; }
    $lo = isset($t['min']) ? $t['min'] : ($w ? min($w) : 0);
    $hi = isset($t['max']) ? $t['max'] : ($w ? max($w) : 1);
    return array($lo, $hi);
}

function schaubild_legende(array $namen)
{
    $h = '';
    foreach ($namen as $k => $n) { $h .= '<span class="' . (is_int($k) ? schaubild_farbe($k) : ltrim(schaubild_art($k))) . '"><i></i>' . schaubild_e($n) . '</span>'; }
    return $h === '' ? '' : '<p class="sb-legende">' . $h . '</p>';
}

function schaubild_tabelle(array $kopf, array $zeilen, $id, array $L)
{
    if (!$zeilen) { return ''; }
    $h = '<details class="sb-tabelle" data-sb-offen="' . schaubild_e($id) . '"><summary>' . schaubild_e(schaubild_t('TABELLE', $L)) . '</summary><div><table><thead><tr>';
    foreach ($kopf as $k) { $h .= '<th scope="col">' . schaubild_e($k) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($zeilen as $z) {
        $h .= '<tr>';
        foreach ($z as $i => $w) { $h .= $i === 0 ? '<th scope="row">' . schaubild_e($w) . '</th>' : '<td>' . schaubild_e($w) . '</td>'; }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div></details>';
}

/* ---- Bauteile ---- */

/** Punkte auf hoechstens $n je Reihe verdichten; Luecken (null) bleiben Luecken. */
function schaubild_duenn(array $p, $n = 288)
{
    $z = count($p);
    if ($z <= $n) { return $p; }
    $aus = array();
    $k = $z / $n;
    for ($i = 0; $i < $n; $i++) {
        $st = array_slice($p, (int) floor($i * $k), max(1, (int) floor(($i + 1) * $k) - (int) floor($i * $k)));
        $w = array();
        foreach ($st as $x) { if (schaubild_wert_da($x[1])) { $w[] = $x[1]; } }
        $aus[] = array($st[intdiv(count($st), 2)][0], $w ? array_sum($w) / count($w) : null);
    }
    return $aus;
}

function schaubild_verlauf(array $t, $id, array $L)
{
    $reihen = array();
    $alle = array();
    $zeiten = array();
    foreach ($t['reihen'] as $r) {
        $p = array_values(array_filter($r['punkte'], function ($x) { return is_array($x) && count($x) >= 2 && is_numeric($x[0]); }));
        usort($p, function ($a, $b) { return $a[0] <=> $b[0]; });
        $p = schaubild_duenn($p);
        foreach ($p as $x) { $zeiten[] = $x[0]; if (schaubild_wert_da($x[1])) { $alle[] = $x[1]; } }
        $reihen[] = array('name' => (string) $r['name'], 'p' => $p);
    }
    if (!$alle) { return schaubild_leer($t, $L); }
    $von = isset($t['von']) ? (int) $t['von'] : (int) min($zeiten);
    $bis = isset($t['bis']) ? (int) $t['bis'] : (int) max($zeiten);
    if ($bis <= $von) { $bis = $von + 60; }
    list($lo, $hi) = schaubild_grenzen($t, $alle);
    list($lo, $hi, $s) = schaubild_skala($lo, $hi);
    list($y, $gitter) = schaubild_achse_y($lo, $hi, $s, $t, $L);
    $svg = '';
    $daten = array();
    foreach ($reihen as $i => $r) {
        $d = '';
        $auf = false;
        $vor = null;
        $ab = array();
        foreach ($r['p'] as $x) { if ($vor !== null) { $ab[] = $x[0] - $vor; } $vor = $x[0]; }
        sort($ab);
        $luecke = isset($t['luecke']) ? (int) $t['luecke'] : ($ab ? max(60, 3 * $ab[intdiv(count($ab), 2)]) : 3600);
        $vor = null;
        $dt = array();
        $stuecke = array();
        foreach ($r['p'] as $x) {
            if ($x[0] < $von || $x[0] > $bis) { continue; }
            if (!schaubild_wert_da($x[1])) { $auf = false; $vor = null; $dt[] = array((int) $x[0] - $von, null); continue; }
            if ($vor !== null && $x[0] - $vor > $luecke) { $auf = false; $dt[] = array((int) $vor - $von + 1, null); }
            $px = round(1000 * ($x[0] - $von) / ($bis - $von), 1);
            $py = round(100 - 100 * ($x[1] - $lo) / ($hi - $lo), 2);
            if ($auf) { $stuecke[count($stuecke) - 1][] = $px . ' ' . $py; } else { $stuecke[] = array($px . ' ' . $py); }
            $auf = true;
            $vor = $x[0];
            $dt[] = array((int) $x[0] - $von, round((float) $x[1], 4));
        }
        $einzeln = '';
        foreach ($stuecke as $k) {
            if (count($k) > 1) { $d .= 'M' . implode('L', $k); } else { $einzeln .= 'M' . $k[0] . 'h.01'; }
        }
        if ($d !== '') { $svg .= '<path class="' . schaubild_farbe($i) . '" d="' . $d . '"/>'; }
        if ($einzeln !== '') { $svg .= '<path class="sb-einzeln ' . schaubild_farbe($i) . '" d="' . $einzeln . '"/>'; }
        $daten[] = array('n' => $r['name'], 'p' => $dt);
    }
    $kopf = array(schaubild_t('ZEIT', $L));
    foreach ($reihen as $r) { $kopf[] = $r['name']; }
    $zeilen = array();
    for ($k = 0; $k < 24; $k++) {
        $a = $von + ($bis - $von) * $k / 24;
        $b = $von + ($bis - $von) * ($k + 1) / 24;
        $z = array(($bis - $von > 90000 ? schaubild_wochentag($a, $L) . ' ' : '') . date('H:i', (int) $a));
        $da = false;
        foreach ($reihen as $r) {
            $w = array();
            foreach ($r['p'] as $x) { if ($x[0] >= $a && $x[0] < $b && schaubild_wert_da($x[1])) { $w[] = $x[1]; } }
            $da = $da || $w;
            $z[] = schaubild_mit($w ? array_sum($w) / count($w) : null, $t, $L);
        }
        if ($da) { $zeilen[] = $z; }
    }
    $js = json_encode(array('von' => $von, 'bis' => $bis, 'lo' => $lo, 'hi' => $hi, 'e' => isset($t['einheit']) ? (string) $t['einheit'] : '',
                            's' => isset($t['stellen']) ? (int) $t['stellen'] : 0, 'r' => $daten), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    return (count($reihen) > 1 ? schaubild_legende(array_column($reihen, 'name')) : '')
        . '<div class="sb-feld">' . $y . '<div class="sb-flaeche" data-sb-verlauf="' . schaubild_e($js) . '">' . $gitter . schaubild_linien($t, $lo, $hi, $L)
        . '<svg viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">' . $svg . '</svg></div>' . schaubild_achse_x(schaubild_zeitmarken($von, $bis, $L)) . '</div>'
        . schaubild_tabelle($kopf, $zeilen, $id, $L);
}

function schaubild_mahnt(array $g) { return isset($g['art']) && in_array($g['art'], array('warn', 'schlecht'), true); }

/** Liegt der Wert auf der erwuenschten Seite? Eine Warnschwelle gilt schon beim Erreichen. */
function schaubild_trifft($w, array $g)
{
    if (!schaubild_wert_da($g['wert'])) { return false; }
    if (schaubild_mahnt($g)) { return $g['zaehlen'] === 'ueber' ? $w > $g['wert'] : $w < $g['wert']; }
    return $g['zaehlen'] === 'ueber' ? $w >= $g['wert'] : $w <= $g['wert'];
}

/** Der zusammenhaengende Block aus $n Werten mit dem kleinsten Mittel ab $ab: array(Anfang, Mittel) oder null. */
function schaubild_fenster(array $w, $n, $ab = 0)
{
    $w = array_values($w);
    $best = null;
    for ($i = max(0, (int) $ab); $i + $n <= count($w); $i++) {
        $s = array_filter(array_slice($w, $i, $n), 'schaubild_wert_da');
        if (count($s) < $n) { continue; }
        $m = array_sum($s) / $n;
        if ($best === null || $m < $best[1] - 1e-9) { $best = array($i, $m); }
    }
    return $best;
}

function schaubild_balken(array $t, $id, array $L)
{
    $w = array(0);
    $da = false;
    foreach ($t['balken'] as $b) { if (schaubild_wert_da($b['wert'])) { $w[] = $b['wert']; $da = true; } }
    if (!$da) { return schaubild_leer($t, $L); }
    list($lo, $hi) = schaubild_grenzen($t, $w);
    list($lo, $hi, $s) = schaubild_skala($lo, $hi);
    list($y, $gitter) = schaubild_achse_y($lo, $hi, $s, $t, $L);
    $null = schaubild_prozent(0, $lo, $hi);
    $h = '';
    $x = array();
    $zeilen = array();
    $werte = array_column($t['balken'], 'wert');
    $n = count($t['balken']);
    $jeder = max(1, (int) ceil($n / 12));
    $ab = 0;
    foreach (array_values($t['balken']) as $i => $b) { if (!empty($b['jetzt'])) { $ab = $i; } }
    $fe = isset($t['fenster']) ? $t['fenster'] : null;
    $fl = $fe ? max(1, (int) round($fe['wert'] / $fe['je'])) : 0;
    $fa = $fe ? schaubild_fenster($werte, $fl, $ab) : null;
    $grenze = null;
    foreach (isset($t['linien']) ? $t['linien'] : array() as $g) { if (!empty($g['zaehlen'])) { $grenze = $g; } }
    foreach (array_values($t['balken']) as $i => $b) {
        $text = isset($b['text']) ? (string) $b['text'] : (string) $b['name'];
        $wert = schaubild_mit($b['wert'], $t, $L);
        $innen = '';
        if (schaubild_wert_da($b['wert'])) {
            $p = schaubild_prozent($b['wert'], $lo, $hi);
            $teile = !empty($b['teile']) && $b['wert'] > 0 ? $b['teile'] : array();
            $summe = 0;
            foreach ($teile as $q) { $summe += max(0, (float) $q[1]); }
            if ($summe > 0) {
                foreach (array_reverse(array_values($teile), true) as $k => $q) { $innen .= '<u class="' . schaubild_farbe($k) . '" style="flex-grow:' . round(max(0, (float) $q[1]) / $summe, 4) . '"></u>'; $text .= '; ' . $q[0] . ' ' . schaubild_mit((float) $q[1], $t, $L); }
            }
            $innen = '<i class="' . ($innen !== '' ? 'sb-stapel' : '') . ($b['wert'] < 0 ? ' sb-minus' : '') . '" style="bottom:' . min($p, $null) . '%;height:' . max(0.8, abs($p - $null)) . '%">' . $innen . '</i>';
        }
        $kl = schaubild_art(isset($b['art']) ? $b['art'] : '') . (!empty($b['jetzt']) ? ' sb-jetzt' : '') . ($fa !== null && $i >= $fa[0] && $i < $fa[0] + $fl ? ' sb-fenster' : '');
        if ($grenze !== null && schaubild_wert_da($b['wert'])) { $kl .= schaubild_trifft($b['wert'], $grenze) ? ' sb-treffer' : ' sb-kein'; }
        $h .= '<li class="' . trim($kl) . '" data-w="' . (schaubild_wert_da($b['wert']) ? (float) $b['wert'] : '') . '" data-n="' . schaubild_e(isset($b['text']) ? $b['text'] : $b['name']) . '" data-text="' . schaubild_e($text . ': ' . $wert) . '">' . $innen . '</li>';
        if ($i % $jeder === 0) { $x[] = array(round(100 * ($i + 0.5) / $n, 2), (string) $b['name']); }
        $zeilen[] = array(isset($b['text']) ? (string) $b['text'] : (string) $b['name'], $wert);
    }
    $rechnung = '';
    $satz = '';
    if ($grenze !== null) {
        $rechnung .= ' data-sb-zaehlen="' . ($grenze['zaehlen'] === 'ueber' ? 'ueber' : 'unter') . '"';
        $tr = array_filter($werte, function ($w) use ($grenze) { return schaubild_wert_da($w) && schaubild_trifft($w, $grenze) !== schaubild_mahnt($grenze); });
        $satz .= '<p class="sb-rechnung" role="status">' . schaubild_e(strtr(schaubild_t((schaubild_mahnt($grenze) ? 'MAHNT' : 'ZAEHLEN') . ($tr ? '' : '_KEINE'), $L), array('{n}' => count($tr), '{m}' => count(array_filter($werte, 'schaubild_wert_da')), '{d}' => schaubild_mit($tr ? array_sum($tr) / count($tr) : null, $t, $L)))) . '</p>';
    }
    if ($fe) {
        $rechnung .= ' data-sb-fenster="' . schaubild_e(isset($fe['regler']) ? $fe['regler'] : '') . '" data-je="' . (float) $fe['je'] . '" data-ab="' . $ab . '"';
        $alle = array_values($t['balken']);
        $satz .= '<p class="sb-fenstersatz" role="status">' . schaubild_e($fa === null ? schaubild_t('FENSTER_KEINS', $L) : strtr(schaubild_t('FENSTER', $L), array('{a}' => isset($alle[$fa[0]]['text']) ? $alle[$fa[0]]['text'] : $alle[$fa[0]]['name'], '{d}' => schaubild_mit($fa[1], $t, $L)))) . '</p>';
    }
    if ($rechnung !== '') { $rechnung .= ' data-e="' . schaubild_e(isset($t['einheit']) ? $t['einheit'] : '') . '" data-s="' . (isset($t['stellen']) ? (int) $t['stellen'] : 0) . '"'; }
    return schaubild_legende(isset($t['legende']) ? $t['legende'] : array())
        . '<div class="sb-feld sb-mitte">' . $y . '<div class="sb-flaeche' . ($grenze !== null && schaubild_mahnt($grenze) ? ' sb-mahnt' : '') . '"' . $rechnung . '>' . $gitter . '<ol style="--n:' . $n . '">' . $h . '</ol>' . schaubild_linien($t, $lo, $hi, $L) . '</div>' . schaubild_achse_x($x) . '</div>'
        . $satz
        . schaubild_tabelle(array(schaubild_t($zeilen && preg_match('/^(?:\d|(?:Mo|Di|Mi|Do|Fr|Sa|So|Mon|Tue|Wed|Thu|Fri|Sat|Sun)\b)/', $zeilen[0][0]) ? 'ZEIT' : 'SPUR', $L), isset($t['einheit']) ? (string) $t['einheit'] : ''), $zeilen, $id, $L);
}

function schaubild_bogen($a, $b, $r = 42)
{
    $w = function ($x) use ($r) { $g = deg2rad(135 + 270 * $x); return round(50 + $r * cos($g), 2) . ' ' . round(50 + $r * sin($g), 2); };
    return 'M' . $w($a) . 'A' . $r . ' ' . $r . ' 0 ' . (270 * ($b - $a) > 180 ? 1 : 0) . ' 1 ' . $w($b);
}

function schaubild_ring_svg(array $x)
{
    $lo = isset($x['min']) ? (float) $x['min'] : 0.0;
    $hi = isset($x['max']) ? (float) $x['max'] : 100.0;
    $h = '<path class="sb-bahn" d="' . schaubild_bogen(0, 1) . '"/>';
    if (schaubild_wert_da($x['wert']) && $hi > $lo) {
        $a = max(0.004, min(1, ($x['wert'] - $lo) / ($hi - $lo)));
        $h .= '<path class="sb-wert" d="' . schaubild_bogen(0, $a) . '"/>';
    }
    foreach (isset($x['marken']) ? $x['marken'] : array() as $m) {
        if (!schaubild_wert_da($m['wert']) || $hi <= $lo) { continue; }
        $g = deg2rad(135 + 270 * max(0, min(1, ($m['wert'] - $lo) / ($hi - $lo))));
        $h .= '<path class="sb-strich" d="M' . round(50 + 35 * cos($g), 2) . ' ' . round(50 + 35 * sin($g), 2) . 'L' . round(50 + 49 * cos($g), 2) . ' ' . round(50 + 49 * sin($g), 2) . '"/>';
    }
    return '<svg viewBox="0 0 100 100" aria-hidden="true">' . $h . '</svg>';
}

function schaubild_ring(array $t, $id, array $L)
{
    if (!$t['ringe']) { return schaubild_leer($t, $L); }
    $h = '';
    foreach ($t['ringe'] as $x) {
        $m = '';
        foreach (isset($x['marken']) ? $x['marken'] : array() as $k) { $m .= '<small>' . schaubild_e($k['name'] . ' ' . schaubild_mit($k['wert'], $x, $L)) . '</small>'; }
        $h .= '<li class="sb-ring' . schaubild_art(isset($x['art']) ? $x['art'] : '') . '"><div>' . schaubild_ring_svg($x) . '<b>' . schaubild_e(schaubild_zahl($x['wert'], isset($x['stellen']) ? $x['stellen'] : 0, $L))
            . '<small>' . schaubild_e(isset($x['einheit']) ? $x['einheit'] : '') . '</small></b></div><strong>' . schaubild_e($x['name']) . '</strong>'
            . (isset($x['unter']) && $x['unter'] !== '' ? '<span>' . schaubild_e($x['unter']) . '</span>' : '') . $m . '</li>';
    }
    return '<ul class="sb-ringe">' . $h . '</ul>';
}

function schaubild_zeitleiste(array $t, $id, array $L)
{
    $von = (int) $t['von'];
    $bis = (int) $t['bis'];
    if (!$t['spuren'] || $bis <= $von) { return schaubild_leer($t, $L); }
    $h = '';
    $zeilen = array();
    foreach ($t['spuren'] as $s) {
        $i = '';
        foreach ($s['strecken'] as $x) {
            $a = max($von, (int) $x['von']);
            $b = min($bis, (int) $x['bis']);
            if ($b < $a) { continue; }
            $art = isset($x['art']) ? $x['art'] : '';
            $text = schaubild_spanne((int) $x['von'], (int) $x['bis'], $L) . (isset($x['text']) && $x['text'] !== '' ? ' ' . $x['text'] : '');
            $i .= '<i class="' . trim(is_int($art) ? schaubild_farbe($art) : schaubild_art($art)) . '" style="left:' . schaubild_prozent($a, $von, $bis) . '%;width:' . round(100 * ($b - $a) / ($bis - $von), 2) . '%" data-text="' . schaubild_e($text) . '"></i>';
            if (count($zeilen) < 60) { $zeilen[] = array((string) $s['name'], ($bis - $von > 90000 && $x['bis'] - $x['von'] < 90000 ? schaubild_wochentag((int) $x['von'], $L) . ' ' : '') . $text); }
        }
        $h .= '<li><span>' . schaubild_e($s['name']) . (isset($s['unter']) && $s['unter'] !== '' ? ' <small>' . schaubild_e($s['unter']) . '</small>' : '') . '</span><div>' . $i . '</div></li>';
    }
    $jetzt = isset($t['jetzt']) && $t['jetzt'] > $von && $t['jetzt'] < $bis ? '<b class="sb-jetztlinie" style="--x:' . schaubild_prozent((int) $t['jetzt'], $von, $bis) . '"></b>' : '';
    return schaubild_legende(isset($t['legende']) ? $t['legende'] : array())
        . '<div class="sb-spuren"><ul>' . $h . '</ul>' . $jetzt . schaubild_achse_x(schaubild_zeitmarken($von, $bis, $L)) . '</div>'
        . schaubild_tabelle(array(schaubild_t('SPUR', $L), schaubild_t('ZEIT', $L)), $zeilen, $id, $L);
}

function schaubild_symbol($s)
{
    $p = array(
        'sonne' => '<circle cx="12" cy="12" r="4.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
        'haus' => '<path d="M3 11.5 12 4l9 7.5M5.5 10v10h13V10M10 20v-6h4v6"/>',
        'netz' => '<path d="M8 21 12 3l4 18M5 8h14M6.5 13h11M9 16l6 5M15 16l-6 5"/>',
        'speicher' => '<rect x="5" y="5" width="14" height="16" rx="2"/><path d="M10 5V3h4v2M8 17h8M8 13h8"/>',
        'auto' => '<path d="M3 16v-4l2.5-5h13L21 12v4zM3 12h18"/><circle cx="7.5" cy="17" r="2"/><circle cx="16.5" cy="17" r="2"/>',
        'waerme' => '<path d="M12 3c3 4 5 6.500 5 10a5 5 0 0 1-10 0c0-2 1-3 2-4 .5 1.500 1 2 1.500 2C10.500 8 11 5.500 12 3z"/>',
        'tropfen' => '<path d="M12 3c4 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2-6 6-11z"/>',
        'stecker' => '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4"/>',
        'station' => '<circle cx="12" cy="9" r="2"/><path d="M12 11v10M7.500 4.500a6 6 0 0 0 0 9M16.500 4.500a6 6 0 0 1 0 9"/>',
        'geraet' => '<rect x="4" y="5" width="16" height="12" rx="2"/><path d="M9 21h6M12 17v4"/>',
    );
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . (isset($p[$s]) ? $p[$s] : $p['geraet']) . '</svg>';
}

/** Flussbild: Knoten auf festen Plaetzen (x, y in Prozent oder ein Platzname), Kanten mit Vorzeichen. */
function schaubild_fluss(array $t, $id, array $L)
{
    $platz = array('oben' => array(50, 16), 'links' => array(14, 50), 'rechts' => array(86, 50), 'unten' => array(50, 84), 'mitte' => array(50, 50),
                   'obenlinks' => array(14, 16), 'obenrechts' => array(86, 16), 'untenlinks' => array(14, 84), 'untenrechts' => array(86, 84));
    $k = array();
    $h = '';
    $zeilen = array();
    foreach ($t['knoten'] as $x) {
        $o = is_array($x['platz']) ? $x['platz'] : (isset($platz[$x['platz']]) ? $platz[$x['platz']] : array(50, 50));
        $k[$x['id']] = $o + array('name' => $x['name']);
        $h .= '<li class="' . trim(schaubild_art(isset($x['art']) ? $x['art'] : '')) . '" style="left:' . (float) $o[0] . '%;top:' . (float) $o[1] . '%">' . schaubild_symbol(isset($x['symbol']) ? $x['symbol'] : '') . '<b>' . schaubild_e(array_key_exists('wert', $x) ? schaubild_mit($x['wert'], $x, $L) : '')
            . '</b><span>' . schaubild_e($x['name']) . '</span>' . (isset($x['unter']) && $x['unter'] !== '' ? '<small>' . schaubild_e($x['unter']) . '</small>' : '') . '</li>';
    }
    if ($h === '') { return schaubild_leer($t, $L); }
    $max = 1e-9;
    foreach ($t['kanten'] as $q) { if (schaubild_wert_da($q['wert'])) { $max = max($max, abs($q['wert'])); } }
    $s = '';
    foreach ($t['kanten'] as $q) {
        if (!isset($k[$q['von']], $k[$q['nach']])) { continue; }
        $a = $k[$q['von']];
        $b = $k[$q['nach']];
        $w = schaubild_wert_da($q['wert']) ? (float) $q['wert'] : null;
        if ($w !== null && $w < 0) { list($a, $b) = array($b, $a); }
        $da = $w !== null && abs($w) > (isset($t['schwelle']) ? (float) $t['schwelle'] : 0);
        $s .= '<path class="' . ($da ? 'sb-fliesst' : 'sb-ruht') . schaubild_art(isset($q['art']) ? $q['art'] : '') . '" style="stroke-width:' . ($da ? round(2 + 5 * sqrt(abs($w) / $max), 1) : 1.5) . 'px" d="M' . (float) $a[0] . ' ' . (float) $a[1] . 'L' . (float) $b[0] . ' ' . (float) $b[1] . '"/>';
        $zeilen[] = array($a['name'] . ' → ' . $b['name'], schaubild_mit($w === null ? null : abs($w), array('einheit' => isset($q['einheit']) ? $q['einheit'] : 'W', 'stellen' => isset($q['stellen']) ? $q['stellen'] : 0), $L));
    }
    return '<div class="sb-fluss' . (count($k) > 5 ? ' sb-hoch' : '') . '"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">' . $s . '</svg><ul>' . $h . '</ul></div>' . schaubild_tabelle(array(schaubild_t('WEG', $L), schaubild_t('WERT', $L)), $zeilen, $id, $L);
}

/** Fahrzeug von oben, vorn ist oben: tueren und fenster je vl vr hl hr, haube, klappe (0 zu, 1 offen), stecker (0 ab, 1 steckt, 2 laedt), verriegelt; null = unbekannt. */
function schaubild_fahrzeug(array $f, array $L)
{
    $n = array(null, null, null, null);
    $tuer = (isset($f['tueren']) && is_array($f['tueren']) ? array_values($f['tueren']) : array()) + $n;
    $fen = (isset($f['fenster']) && is_array($f['fenster']) ? array_values($f['fenster']) : array()) + $n;
    $w = function ($k) use ($f) { return isset($f[$k]) && is_int($f[$k]) ? $f[$k] : null; };
    $a = function ($x) { return $x === null ? 'sb-fz-u' : ($x === 1 ? 'sb-fz-o' : 'sb-fz-z'); };
    $ort = explode(',', schaubild_t('FZ_ORTE', $L)) + array('', '', '', '');
    $s = '<path class="sb-fz-k" d="M38 22Q60 6 82 22Q90 30 91 60V168Q91 194 82 201Q60 209 38 201Q29 194 29 168V60Q30 30 38 22Z"/>'
        . '<path class="sb-fz-h ' . $a($w('haube')) . '" d="M39 26Q60 12 81 26L84 58Q60 48 36 58Z"/><path class="sb-fz-g" d="M37 66Q60 55 83 66L77 88Q60 82 43 88Z"/>'
        . '<path class="sb-fz-g" d="M43 156Q60 161 77 156L82 174Q60 181 38 174Z"/><path class="sb-fz-h ' . $a($w('klappe')) . '" d="M38 181Q60 188 82 181L79 197Q60 203 41 197Z"/>';
    $offen = array();
    foreach (array(array(29, 74, -1), array(91, 74, 1), array(29, 116, -1), array(91, 116, 1)) as $i => $o) {
        $s .= '<path class="sb-fz-t ' . $a($tuer[$i]) . '" d="M' . $o[0] . ' ' . $o[1] . ($tuer[$i] === 1 ? 'l' . (22 * $o[2]) . ' 27' : 'v36') . '"/>'
            . '<path class="sb-fz-f ' . $a($fen[$i]) . '" d="M' . ($o[0] - 10 * $o[2]) . ' ' . ($o[1] + 16) . 'v18"/>';
        if ($tuer[$i] === 1) { $offen[] = schaubild_t('FZ_TUER', $L) . ' ' . $ort[$i]; }
        if ($fen[$i] === 1) { $offen[] = schaubild_t('FZ_FENSTER', $L) . ' ' . $ort[$i]; }
    }
    foreach (array('haube' => 'FZ_HAUBE', 'klappe' => 'FZ_KLAPPE') as $k => $x) { if ($w($k) === 1) { $offen[] = schaubild_t($x, $L); } }
    $zu = $w('verriegelt');
    if ($zu !== null) { $s .= '<path class="sb-fz-s' . ($zu === 1 ? '' : ' sb-fz-o') . '" d="M52 119h16v13h-16zM55 119v-5a5 5 0 0 1 10 0' . ($zu === 1 ? 'v5' : '') . '"/>'; }
    $st = $w('stecker');
    if ($st !== null && $st > 0) { $s .= '<path class="sb-fz-l' . ($st === 2 ? ' sb-fz-an' : '') . '" d="M92 184h10q8 0 8 8v24"/><circle class="sb-fz-p' . ($st === 2 ? ' sb-fz-an' : '') . '" cx="92" cy="184" r="4.5"/>'; }
    $bekannt = array_filter(array_merge($tuer, $fen, array($w('haube'), $w('klappe'))), function ($x) { return $x !== null; });
    $satz = array($offen ? sprintf(schaubild_t('FZ_OFFEN', $L), implode(', ', $offen)) : schaubild_t($bekannt ? 'FZ_ZU' : 'FZ_UNBEKANNT', $L));
    if ($zu !== null) { $satz[] = schaubild_t($zu === 1 ? 'FZ_VERRIEGELT' : 'FZ_ENTRIEGELT', $L); }
    if ($st !== null) { $satz[] = schaubild_t('FZ_STECKER' . max(0, min(2, $st)), $L); }
    return '<div class="sb-fahrzeug"><svg viewBox="0 0 120 220" aria-hidden="true">' . $s . '</svg><p>' . schaubild_e(implode(' · ', $satz)) . '</p></div>';
}

function schaubild_karten(array $t, $id, array $L, array $regler, $felder)
{
    if (!$t['karten']) { return schaubild_leer($t, $L); }
    $h = '';
    foreach ($t['karten'] as $x) {
        $lage = isset($x['lage']) && in_array($x['lage'], array('an', 'aus', 'warn', 'fehler', 'weg'), true) ? $x['lage'] : 'aus';
        $h .= '<li class="sb-karte sb-l-' . $lage . '"><header><strong>' . schaubild_e($x['name']) . '</strong>' . (isset($x['text']) && $x['text'] !== '' ? '<span>' . schaubild_e($x['text']) . '</span>' : '') . '</header>';
        if (isset($x['bild']) && preg_match('#^(https?://|index\.php\?|/)[^"<>\s]+\z#', (string) $x['bild']) === 1) { $h .= '<img src="' . schaubild_e($x['bild']) . '" alt="" loading="lazy">'; }
        if (isset($x['fahrzeug']) && is_array($x['fahrzeug'])) { $h .= schaubild_fahrzeug($x['fahrzeug'], $L); }
        if (isset($x['anteil']) && schaubild_wert_da($x['anteil'])) {
            $h .= '<div class="sb-anteil"><i style="width:' . round(max(0, min(100, $x['anteil'])), 1) . '%"></i></div>' . (isset($x['anteil_text']) ? '<p>' . schaubild_e($x['anteil_text']) . '</p>' : '');
        }
        if (!empty($x['werte'])) {
            $h .= '<dl>';
            foreach ($x['werte'] as $w) { $h .= '<div><dt>' . schaubild_e($w[0]) . '</dt><dd>' . schaubild_e($w[1]) . '</dd></div>'; }
            $h .= '</dl>';
        }
        $gesagt = null;
        foreach (isset($x['regler']) ? $x['regler'] : array() as $r) { if (isset($regler[$r])) { $h .= schaubild_regler_html($regler[$r], $felder, $L, $gesagt); } }
        $h .= '</li>';
    }
    return '<ul class="sb-karten">' . $h . '</ul>';
}

/** Plan: Punkte in einem Feld aus zwei Groessen, mit Flaechen, Linien und Spuren; mit 'kompass' x = Himmelsrichtung, y = 0 (Mitte) bis 1. */
function schaubild_plan(array $t, $id, array $L)
{
    if (!$t['punkte']) { return schaubild_leer($t, $L); }
    $ko = !empty($t['kompass']);
    $X = isset($t['x']) ? $t['x'] : array('name' => '', 'min' => 0, 'max' => 1);
    $Y = isset($t['y']) ? $t['y'] : array('name' => '', 'min' => 0, 'max' => 1);
    if (!$ko) {
        list($X['min'], $X['max'], $xs) = schaubild_skala($X['min'], $X['max']);
        list($Y['min'], $Y['max'], $ys) = schaubild_skala($Y['min'], $Y['max']);
    }
    $o = function ($x, $y) use ($ko, $X, $Y) {
        if ($ko) { $g = deg2rad($x - 90); return array(round(50 + 46 * $y * cos($g), 2), round(50 + 46 * $y * sin($g), 2)); }
        return array(schaubild_prozent($x, $X['min'], $X['max']), round(100 - schaubild_prozent($y, $Y['min'], $Y['max']), 2));
    };
    $weg = function (array $p) use ($o) { $d = ''; foreach ($p as $q) { $z = $o($q[0], $q[1]); $d .= ($d === '' ? 'M' : 'L') . $z[0] . ' ' . $z[1]; } return $d; };
    $s = '';
    $h = '';
    if ($ko) {
        foreach (array(46, 30.7, 15.3) as $r) { $s .= '<circle class="sb-gitter" cx="50" cy="50" r="' . $r . '"/>'; }
        $s .= '<path class="sb-gitter" d="M50 4V96M4 50H96"/>';
        foreach (explode(',', schaubild_t('RICHTUNGEN', $L)) as $i => $n) { $h .= '<b class="sb-richtung sb-r' . $i . '">' . schaubild_e($n) . '</b>'; }
        $y = $ax = '';
    } else {
        list($y, $gitter) = schaubild_achse_y($Y['min'], $Y['max'], $ys, $Y, $L);
        $h .= $gitter;
        $m = array();
        for ($i = 0, $w = $X['min']; $i < 12 && $w <= $X['max'] + $xs * 1e-6; $i++, $w = $X['min'] + $i * $xs) { $m[] = array(min(99.4, schaubild_prozent($w, $X['min'], $X['max'])), schaubild_zahl($w, $xs >= 1 && abs($xs - round($xs)) < 1e-9 ? 0 : 1, $L)); }
        $ax = schaubild_achse_x($m);
    }
    foreach (isset($t['flaechen']) ? $t['flaechen'] : array() as $f) {
        if (empty($f['ecken'])) { continue; }
        if (!isset($f['ort'])) { $f['ort'] = array(array_sum(array_column($f['ecken'], 0)) / count($f['ecken']), array_sum(array_column($f['ecken'], 1)) / count($f['ecken'])); }
        $s .= '<path class="sb-gebiet' . schaubild_art(isset($f['art']) ? $f['art'] : 'gut') . '" d="' . $weg($f['ecken']) . 'Z"/>';
        if (isset($f['name'], $f['ort'])) { $z = $o($f['ort'][0], $f['ort'][1]); $h .= '<small class="sb-gebietname' . ($z[0] > 72 ? ' sb-nachlinks' : '') . '" style="left:' . $z[0] . '%;top:' . $z[1] . '%">' . schaubild_e($f['name']) . '</small>'; }
    }
    foreach (isset($t['linien']) ? $t['linien'] : array() as $f) {
        if (empty($f['punkte'])) { continue; }
        $n = count($f['punkte']);
        $i = min($n - 1, intdiv(3 * $n, 4));
        if (!isset($f['ort'])) { $f['ort'] = $f['punkte'][$i]; }
        list(, $vor) = $o($f['punkte'][max(0, $i - 1)][0], $f['punkte'][max(0, $i - 1)][1]);
        list(, $nach) = $o($f['punkte'][min($n - 1, $i + 1)][0], $f['punkte'][min($n - 1, $i + 1)][1]);
        $steil = $nach - $vor > 1 ? ' sb-faellt' : ($vor - $nach > 1 ? ' sb-steigt' : '');
        $s .= '<path class="sb-linie' . schaubild_art(isset($f['art']) ? $f['art'] : '') . '" d="' . $weg($f['punkte']) . '"/>';
        if (isset($f['name'], $f['ort'])) { $z = $o($f['ort'][0], $f['ort'][1]); $h .= '<small class="sb-gebietname sb-linienname' . $steil . ($z[0] > 72 ? ' sb-nachlinks' : '') . '" style="left:' . $z[0] . '%;top:' . $z[1] . '%">' . schaubild_e($f['name']) . '</small>'; }
    }
    $zeilen = array();
    foreach ($t['punkte'] as $p) {
        $da = schaubild_wert_da($p['x']) && schaubild_wert_da($p['y']);
        $text = isset($p['text']) ? (string) $p['text'] : ($da ? schaubild_mit($p['x'], $X, $L) . ', ' . schaubild_mit($p['y'], $Y, $L) : '–');
        $zeilen[] = array((string) $p['name'], $text);
        if (!$da) { continue; }
        if (!empty($p['spur']) && count($p['spur']) > 1) { $s .= '<path class="sb-spur" d="' . $weg($p['spur']) . '"/>'; }
        $z = $o($p['x'], $p['y']);
        $h .= '<span class="sb-punkt' . schaubild_art(isset($p['art']) ? $p['art'] : '') . ($z[0] > 72 ? ' sb-nachlinks' : '') . (!empty($p['sonne']) ? ' sb-sonne' : '') . '" style="left:' . $z[0] . '%;top:' . $z[1] . '%" data-text="' . schaubild_e($p['name'] . ': ' . $text) . '"><i></i>' . schaubild_e($p['name']) . '</span>';
    }
    $rahmen = '<div class="sb-flaeche"><svg viewBox="0 0 100 100"' . ($ko ? '' : ' preserveAspectRatio="none"') . ' aria-hidden="true">' . $s . '</svg>' . $h . '</div>';
    return '<div class="sb-feld ' . ($ko ? 'sb-kompass' : 'sb-plan') . '">' . $y . $rahmen . $ax . '</div>'
        . ($ko ? '' : '<p class="sb-achsen">' . schaubild_e(sprintf(schaubild_t('ACHSEN', $L), $Y['name'] . (isset($Y['einheit']) ? ' (' . $Y['einheit'] . ')' : ''), $X['name'] . (isset($X['einheit']) ? ' (' . $X['einheit'] . ')' : ''))) . '</p>')
        . schaubild_tabelle(array(schaubild_t('SPUR', $L), schaubild_t('WERT', $L)), $zeilen, $id, $L);
}

function schaubild_leer(array $t, array $L)
{
    return '<p class="sb-leer">' . schaubild_e(isset($t['leer']) && $t['leer'] !== '' ? $t['leer'] : schaubild_t('LEER', $L)) . '</p>';
}

/** Ein Bauteil als HTML; $regler und $felder nur fuer Karten mit Bedienung. */
function schaubild_teil_html(array $t, $i, array $L, array $regler = array(), $felder = '')
{
    $a = isset($t['art']) ? (string) $t['art'] : '';
    $id = isset($t['id']) ? (string) $t['id'] : 't' . $i;
    if ($a === 'karten') { $h = schaubild_karten($t, $id, $L, $regler, $felder); }
    elseif (in_array($a, array('verlauf', 'balken', 'ring', 'zeitleiste', 'fluss', 'plan'), true)) { $h = call_user_func('schaubild_' . $a, $t, $id, $L); }
    else { return ''; }
    return '<section class="sb-teil sb-t-' . $a . '" data-sb-id="' . schaubild_e($id) . '"><h3>' . schaubild_e($t['titel']) . '</h3>'
        . (isset($t['text']) && $t['text'] !== '' ? '<p class="sb-text">' . schaubild_e($t['text']) . '</p>' : '') . $h . '</section>';
}

/* ---- Regler ---- */

function schaubild_zuordnung(array $L)
{
    static $merk = array();
    if (empty($L['befehle'])) { return array(); }
    $s = is_string($L['titel']) ? $L['titel'] : '';
    if (!isset($merk[$s])) { $z = call_user_func($L['befehle']); $merk[$s] = is_array($z) ? $z : array(); }
    return $merk[$s];
}

/** Regler der Beschreibung mit Art, Bereich, Thema und Adresse aus der Zuordnungstabelle der Linie. */
function schaubild_regler_voll(array $r, array $L)
{
    $r += array('befehl' => '', 'teile' => array(), 'wert' => null, 'einheit' => '', 'stellen' => 0, 'gefahr' => false, 'rueckmeldung' => true, 'einstellung' => false);
    $r['fehlt'] = false;
    $r['thema'] = '';
    if ($r['befehl'] !== '') {
        $z = schaubild_zuordnung($L);
        $e = isset($z['befehle'][$r['befehl']]) ? $z['befehle'][$r['befehl']] : null;
        if ($e === null) { $r['fehlt'] = true; }
        else {
            $r['art'] = $e['art'];
            foreach (array('min', 'max') as $k) { if (isset($e[$k])) { $r[$k] = isset($r[$k]) ? ($k === 'min' ? max($e[$k], $r[$k]) : min($e[$k], $r[$k])) : $e[$k]; } }
            if (isset($e['werte'])) { $w = array(); foreach ($e['werte'] as $v) { if (!isset($r['werte']) || isset($r['werte'][$v])) { $w[$v] = isset($r['werte'][$v]) ? $r['werte'][$v] : $v; } } $r['werte'] = $w; }
            if (!empty($e['eingreifend'])) { $r['gefahr'] = true; }
            $r['tun'] = $e['tun'];
            $r['max_byte'] = isset($e['max_byte']) ? (int) $e['max_byte'] : 200;
            $name = $r['befehl'];
            foreach ($r['teile'] as $k => $v) { $name = str_replace('{' . $k . '}', (string) $v, $name); }
            $r['voll'] = $name;
            $p = isset($z['einstellungen']) && is_callable($z['einstellungen']) ? call_user_func($z['einstellungen']) : array();
            $r['thema'] = isset($p['praefix']) && $p['praefix'] !== '' ? $p['praefix'] . '/befehl/' . $name : '';
        }
    }
    $r += array('art' => 'zahl', 'min' => 0, 'max' => 100);
    if (!isset($r['schritt'])) { $r['schritt'] = $r['art'] === 'ganz' || (int) $r['stellen'] === 0 ? 1 : 0.1; }
    return $r;
}

/** Wert eines Reglers pruefen: array(true, Text fuer den Befehl) oder array(false, Satz). */
function schaubild_wert_pruefen(array $r, $roh, array $L)
{
    if (!is_string($roh) || strlen($roh) > 2000) { return array(false, schaubild_t('W_FORM', $L)); }
    $w = trim($roh);
    $a = $r['art'];
    if ($a === 'puls') { return $w === '1' ? array(true, '1') : array(false, schaubild_t('W_FORM', $L)); }
    if ($a === 'schalter') { return $w === '0' || $w === '1' ? array(true, $w) : array(false, schaubild_t('W_FORM', $L)); }
    if ($a === 'auswahl') { return isset($r['werte'][$w]) ? array(true, $w) : array(false, schaubild_t('W_AUSWAHL', $L)); }
    if ($a === 'text') {
        $t = preg_match('//u', $roh) === 1 ? trim(preg_replace('/[\x00-\x1F\x7F]/', ' ', $roh)) : '';
        return $t !== '' && strlen($t) <= $r['max_byte'] ? array(true, $t) : array(false, sprintf(schaubild_t('W_TEXT', $L), $r['max_byte']));
    }
    if (preg_match($a === 'ganz' ? '/^-?[0-9]{1,9}\z/' : '/^-?[0-9]{1,9}(?:[.,][0-9]{1,4})?\z/', $w) !== 1) { return array(false, schaubild_t('W_FORM', $L)); }
    $f = (float) str_replace(',', '.', $w);
    if ($f < $r['min'] || $f > $r['max']) { return array(false, sprintf(schaubild_t('W_BEREICH', $L), schaubild_mit($r['min'], $r, $L), schaubild_mit($r['max'], $r, $L))); }
    $s = rtrim(rtrim(sprintf('%.4F', $f), '0'), '.');
    return array(true, $s === '-0' ? '0' : $s);
}

/** Warum der Wert jetzt nicht gesendet wuerde: Liste von Saetzen, leer = er ginge hinaus. */
function schaubild_gruende(array $r, $wert, array $L)
{
    $g = array();
    if ($r['fehlt']) { return array(schaubild_t('G_UNBEKANNT', $L)); }
    if ($r['befehl'] === '' && !$r['einstellung']) { return array(schaubild_t('G_RECHNEN', $L)); }
    if ($r['befehl'] !== '') {
        list($b) = schaubild_block(schaubild_cfg($L));
        if ($b['steuern'] !== 1) { $g[] = schaubild_t('G_AUS', $L); }
        if (isset($r['sperre']) && $r['sperre'] !== '') { $g[] = (string) $r['sperre']; }
        if (!empty($L['sperre'])) { $s = (string) call_user_func($L['sperre'], $r['befehl'], $wert, $r['teile']); if ($s !== '') { $g[] = $s; } }
    }
    return $g;
}

function schaubild_cfg(array $L)
{
    $c = call_user_func($L['cfg']);
    return is_array($c) && array_key_exists('schaubild', $c) ? $c['schaubild'] : null;
}

function schaubild_http(array $r, $wert)
{
    return isset($r['http']) && $r['http'] !== '' ? str_replace('{w}', rawurlencode((string) $wert), (string) $r['http']) : '';
}

function schaubild_regler_alle(array $b, array $L)
{
    $aus = array();
    foreach ($b['regler'] as $r) { $aus[(string) $r['id']] = schaubild_regler_voll($r, $L); }
    return $aus;
}

/** Ein Regler als gewoehnliches Formular; bedienbar ohne JavaScript. */
function schaubild_regler_html(array $r, $felder, array $L, &$gesagt = null)
{
    $id = (string) $r['id'];
    $feld = 'sb-r-' . $id;
    $a = $r['art'];
    $ist = $r['wert'];
    $da = $ist !== null && $ist !== '';
    $zu = schaubild_gruende($r, $da ? (string) $ist : '', $L);
    $aus = schaubild_t('G_AUS', $L);
    $rechnen = $r['befehl'] === '' && !$r['einstellung'];
    $wert = $da ? $ist : (isset($r['anfang']) ? $r['anfang'] : $r['min']);
    $h = '<form class="sb-regler sb-b-' . $a . ($zu && !$rechnen ? ' sb-zu' : '') . '" method="post" action="index.php" data-sb-regler="' . schaubild_e($id) . '" data-wert="' . schaubild_e($da ? $ist : '') . '" data-einheit="' . schaubild_e($r['einheit']) . '" data-stellen="' . (int) $r['stellen'] . '"'
        . ($r['rueckmeldung'] ? ' data-rueck="1"' : '') . ($rechnen ? ' data-rechnen="1"' : '') . ($r['gefahr'] ? ' data-frage="' . schaubild_e(isset($r['frage']) ? $r['frage'] : sprintf(schaubild_t('FRAGE', $L), $r['name'])) . '"' : '') . '>'
        . $felder . '<input data-role="none" type="hidden" name="action" value="schaubild"><input data-role="none" type="hidden" name="sb_regler" value="' . schaubild_e($id) . '">';
    $knopf = function ($tun, $text, $mehr = '') use ($zu) { return '<button data-role="none" class="sb-knopf' . ($tun === 'probe' ? ' sb-leise' : '') . '" type="submit" name="sb_tun" value="' . $tun . '"' . $mehr . '>' . schaubild_e($text) . '</button>'; };
    $sperr = $zu ? ' disabled aria-disabled="true"' : '';
    if ($a === 'puls') {
        $h .= '<strong>' . schaubild_e($r['name']) . '</strong><input data-role="none" type="hidden" name="sb_wert" value="1">';
    } elseif ($a === 'schalter') {
        if ($da) {
            $h .= '<strong>' . schaubild_e($r['name']) . '</strong><output>' . schaubild_e(schaubild_t((string) $ist === '1' ? 'AN' : 'AUS', $L)) . '</output><input data-role="none" type="hidden" name="sb_wert" value="' . ((string) $ist === '1' ? '0' : '1') . '">';
        } else {
            $h .= '<label for="' . $feld . '">' . schaubild_e($r['name']) . '</label><select data-role="none" id="' . $feld . '" name="sb_wert"><option value="1">' . schaubild_e(schaubild_t('AN', $L)) . '</option><option value="0">' . schaubild_e(schaubild_t('AUS', $L)) . '</option></select>';
        }
    } elseif ($a === 'auswahl') {
        $h .= '<label for="' . $feld . '">' . schaubild_e($r['name']) . '</label><select data-role="none" id="' . $feld . '" name="sb_wert">';
        foreach ($r['werte'] as $v => $n) { $h .= '<option value="' . schaubild_e($v) . '"' . ((string) $v === (string) $ist ? ' selected' : '') . '>' . schaubild_e($n) . '</option>'; }
        $h .= '</select>';
    } elseif ($a === 'text') {
        $h .= '<label for="' . $feld . '">' . schaubild_e($r['name']) . '</label><input data-role="none" type="text" id="' . $feld . '" name="sb_wert" maxlength="' . (int) $r['max_byte'] . '">';
    } else {
        $h .= '<label for="' . $feld . '">' . schaubild_e($r['name']) . '</label><output for="' . $feld . '">' . schaubild_e($da || $rechnen || $r['einstellung'] || !$r['rueckmeldung'] ? schaubild_mit((float) $wert, $r, $L) : sprintf(schaubild_t('VORSCHLAG', $L), schaubild_mit((float) $wert, $r, $L))) . '</output>'
            . '<input data-role="none" type="range" id="' . $feld . '" name="sb_wert" min="' . (float) $r['min'] . '" max="' . (float) $r['max'] . '" step="' . (float) $r['schritt'] . '" value="' . (float) $wert . '">';
    }
    if (!$rechnen) {
        $text = isset($r['knopf']) ? (string) $r['knopf'] : ($a === 'schalter' && $da ? schaubild_t((string) $ist === '1' ? 'AUSSCHALTEN' : 'EINSCHALTEN', $L) : schaubild_t($r['einstellung'] ? 'UEBERNEHMEN' : ($a === 'puls' ? 'AUSFUEHREN' : 'SENDEN'), $L));
        if ($r['gefahr']) { $h .= '<label class="sb-ja"><input data-role="none" type="checkbox" name="sb_ja" value="1"> ' . schaubild_e(schaubild_t('JA', $L)) . '</label>'; }
        $h .= '<span class="sb-knoepfe">' . $knopf('senden', $text, $sperr) . ($r['befehl'] !== '' ? $knopf('probe', schaubild_t('PROBE', $L)) : '') . '</span>';
    }
    if (isset($r['hilfe']) && $r['hilfe'] !== '') { $h .= '<p class="sb-hilfe">' . schaubild_e($r['hilfe']) . '</p>'; }
    $satz = $rechnen ? '' : implode(' ', array_diff($zu, array($aus)));
    $h .= '<p class="sb-status" role="status">' . schaubild_e($satz === $gesagt ? '' : $satz) . '</p>';
    $gesagt = $satz;
    $soll = $a === 'schalter' ? ((string) $ist === '1' ? '0' : '1') : ($a === 'puls' ? '1' : ($a === 'text' ? schaubild_t('EIN_TEXT', $L) : (string) $wert));
    if ($r['thema'] !== '' || (isset($r['http']) && $r['http'] !== '')) {
        $h .= '<details class="sb-loxone" data-sb-offen="l-' . schaubild_e($id) . '"><summary>' . schaubild_e(schaubild_t('LOXONE', $L)) . '</summary>';
        if ($r['thema'] !== '') { $h .= '<p>' . schaubild_e(schaubild_t('L_MQTT', $L)) . ' <code data-sb-muster="publish ' . schaubild_e($r['thema']) . ' {w}">publish ' . schaubild_e($r['thema'] . ' ' . $soll) . '</code></p>'; }
        if (isset($r['http']) && $r['http'] !== '') { $h .= '<p>' . schaubild_e(schaubild_t('L_HTTP', $L)) . ' <code data-sb-muster="' . schaubild_e($r['http']) . '">' . schaubild_e(schaubild_http($r, $soll)) . '</code></p>'; }
        $h .= '</details>';
    }
    return $h . '</form>';
}

/* ---- Befehlsband: die letzten Befehle, auf der RAM-Disk ---- */

/** array(LoxBerry-Wurzel, Plugin-Ordner) aus der eigenen Lage, sonst aus der Umgebung; null = nicht installiert. */
function schaubild_ort($hier = null)
{
    $d = str_replace('\\', '/', $hier === null ? __DIR__ : $hier);
    if (preg_match('#^(.*)/(?:webfrontend/(?:html|htmlauth)|bin)/plugins/([A-Za-z0-9_-]+)\z#', $d, $m) === 1) { $w = $m[1]; $o = $m[2]; }
    else { $w = rtrim((string) getenv('LBHOMEDIR'), '/'); $o = basename((string) getenv('LBPPLUGINDIR')); }
    return $w === '' || $o === '' || $o === '.' || $o === '..' || $o === 'plugins' ? null : array($w, $o);
}

/** Datei im Protokollordner der Linie oder null; der Ordner wird nie angelegt. */
function schaubild_band_datei($hier = null)
{
    $o = schaubild_ort($hier);
    $p = $o === null ? '' : $o[0] . '/log/plugins/' . $o[1];
    return $p !== '' && is_dir($p) ? $p . '/befehlsband.json' : null;
}

/** Einen Befehl festhalten. Quelle web, http oder mqtt; Texte und Tokens gehoeren nicht hinein, nur der kurze Wert. */
function schaubild_band_merken($quelle, $befehl, $wert, $ok, $grund = '', $datei = null)
{
    $datei = $datei === null ? schaubild_band_datei() : $datei;
    if ($datei === null) { return false; }
    $kurz = function ($s, $n) { $s = trim(preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $s)); if (preg_match('//u', $s) !== 1) { $s = preg_replace('/[^\x20-\x7E]/', '?', $s); } return preg_match('/^.{0,' . $n . '}/us', $s, $m) === 1 ? $m[0] : ''; };
    $f = @fopen($datei, 'c+');
    if (!$f) { return false; }
    for ($i = 0; $i < 20 && !($sperre = flock($f, LOCK_EX | LOCK_NB)); $i++) { usleep(10000); }
    if (!$sperre) { fclose($f); return false; }
    $j = json_decode((string) stream_get_contents($f), true);
    $j = is_array($j) ? array_values(array_filter($j, 'is_array')) : array();
    $neu = array('zeit' => time(), 'quelle' => in_array($quelle, array('web', 'http', 'mqtt'), true) ? $quelle : 'web', 'befehl' => $kurz($befehl, 60), 'wert' => $kurz($wert, 40), 'ok' => $ok ? 1 : 0, 'grund' => $kurz($grund, 120));
    $gleich = array_keys(array_filter($j, function ($x) use ($neu) { return isset($x['befehl'], $x['quelle']) && $x['befehl'] === $neu['befehl'] && $x['quelle'] === $neu['quelle']; }));
    if (count($gleich) >= SCHAUBILD_BAND_JE) { unset($j[$gleich[0]]); }
    $j = array_values($j);
    $j[] = $neu;
    $s = json_encode(array_slice($j, -SCHAUBILD_BAND_MAX), JSON_UNESCAPED_UNICODE);
    $gut = $s !== false && rewind($f) && ftruncate($f, 0) && fwrite($f, $s) === strlen($s);
    fflush($f);
    flock($f, LOCK_UN);
    fclose($f);
    @chmod($datei, 0640);
    return $gut;
}

function schaubild_band_lesen($datei = null)
{
    $datei = $datei === null ? schaubild_band_datei() : $datei;
    if ($datei === null || !is_file($datei)) { return array(); }
    $j = json_decode((string) @file_get_contents($datei), true);
    $aus = array();
    foreach (is_array($j) ? $j : array() as $x) { if (is_array($x) && isset($x['zeit'], $x['quelle'], $x['befehl']) && is_int($x['zeit'])) { $aus[] = $x + array('wert' => '', 'ok' => 0, 'grund' => ''); } }
    return array_reverse($aus);
}

/** Umschliesst die Tokenpruefung des offenen Endpunkts; erst nach einem gueltigen Token schreibt schaubild_band_http(). */
function schaubild_band_frei($gut = null)
{
    static $frei = false;
    if ($gut) { $frei = true; }
    return $gut === null ? $frei : $gut;
}

/**
 * Im unangemeldeten Endpunkt nach dem Laden der Bibliothek: haelt den Befehl dieses Aufrufs mit der Antwort fest.
 * $feld = Name des Befehlsfelds oder array(Feld => Befehlsname) bei einem eigenen Feld je Befehl, $werte = Namen der Zusatzfelder (nie das Token). Ohne bestandene Tokenpruefung (schaubild_band_frei()) bleibt der Aufruf ohne Eintrag.
 */
function schaubild_band_http($feld, array $werte = array(), array $ohne = array())
{
    $da = function ($k) { return isset($_GET[$k]) && is_string($_GET[$k]) && $_GET[$k] !== ''; };
    $w = array();
    if (is_array($feld)) {
        $name = null;
        foreach ($feld as $k => $n) { if ($da($k)) { $name = $n; $w[] = $_GET[$k]; break; } }
        if ($name === null) { return; }
    } else {
        if (!$da($feld) || in_array($_GET[$feld], $ohne, true)) { return; }
        $name = $_GET[$feld];
    }
    foreach ($werte as $k) { if ($k !== 'token' && $da($k)) { $w[] = (count($werte) > 1 ? $k . '=' : '') . $_GET[$k]; } }
    ob_start();
    register_shutdown_function(function () use ($name, $w) {
        if (!schaubild_band_frei()) { return; }
        $c = (int) http_response_code();
        $a = trim((string) ob_get_contents());
        $ok = ($c === 0 || $c < 400) && preg_match('/(?:^|[;\s{,"])"?OK"?\s*[=:]\s*"?(?:0|false)/i', $a) !== 1;
        schaubild_band_merken('http', $name, implode(' ', $w), $ok, $ok ? '' : schaubild_band_grund($a));
    });
}

function schaubild_band_grund($a)
{
    preg_match_all('/(?:^|[;\s{,"])"?(?:GRUND|FEHLER|ERROR|MELDUNG|TEXT)"?\s*[=:]\s*"?([^;"\r\n]+)/i', $a, $m);
    foreach ($m[1] as $x) { if (!is_numeric(trim($x))) { return trim($x); } }
    $z = (string) strtok($a, "\r\n");
    return substr_count($z, ';') > 2 || strncmp($z, '{', 1) === 0 || strncmp($z, '<', 1) === 0 ? '' : $z;
}

function schaubild_band_html(array $L)
{
    $b = schaubild_band_lesen();
    $h = '<details class="sb-band-liste" data-sb-offen="band"' . ($b ? '' : ' data-leer="1"') . '><summary>' . schaubild_e(sprintf(schaubild_t('BAND', $L), count($b))) . '</summary>';
    if (!$b) { return $h . '<p class="sb-leer">' . schaubild_e(schaubild_t('BAND_LEER', $L)) . '</p></details>'; }
    $h .= '<div><table><thead><tr>';
    foreach (array('BAND_ZEIT', 'BAND_QUELLE', 'BAND_BEFEHL', 'WERT', 'BAND_ERGEBNIS') as $k) { $h .= '<th scope="col">' . schaubild_e(schaubild_t($k, $L)) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($b as $x) {
        $h .= '<tr class="' . (empty($x['ok']) ? 'sb-nein' : 'sb-ja') . '"><td><time datetime="' . date('c', $x['zeit']) . '">' . schaubild_e(date('H:i:s', $x['zeit'])) . '</time> <small>' . schaubild_e(sprintf(schaubild_t('VOR', $L), schaubild_dauer(time() - $x['zeit'], $L))) . '</small></td><td>'
            . schaubild_e(schaubild_t('Q_' . strtoupper((string) $x['quelle']), $L)) . '</td><td><code>' . schaubild_e($x['befehl']) . '</code></td><td>' . schaubild_e($x['wert']) . '</td><td>'
            . schaubild_e(schaubild_t(empty($x['ok']) ? 'BAND_NEIN' : 'BAND_JA', $L) . ($x['grund'] !== '' ? ': ' . $x['grund'] : '')) . '</td></tr>';
    }
    return $h . '</tbody></table></div><p class="sb-hilfe">' . schaubild_e(schaubild_t('BAND_HILFE', $L)) . '</p></details>';
}

/* ---- Reiter ---- */

/** Der Inhalt, den die Seite und das Auffrischen gleich benutzen. */
function schaubild_inhalt_html(array $L, $felder)
{
    $b = schaubild_bild($L);
    $regler = schaubild_regler_alle($b, $L);
    $alter = $b['stand'] === null ? null : max(0, time() - (int) $b['stand']);
    $alt = $alter !== null && $alter > (int) $b['alt_ab'];
    $h = '<div class="sb-kopf" data-sb-id="kopf">';
    if ($b['hinweis'] !== '') { $h .= '<p class="sb-hinweis">' . schaubild_e($b['hinweis']) . '</p>'; }
    if ($alter !== null) { $h .= '<p class="sb-stand' . ($alt ? ' sb-ist-alt' : '') . '">' . schaubild_e(sprintf(schaubild_t($alt ? 'ALT' : 'STAND', $L), schaubild_dauer($alter, $L))) . '</p>'; }
    if (schaubild_block(schaubild_cfg($L))[0]['steuern'] !== 1 && array_filter($regler, function ($r) { return $r['befehl'] !== ''; })) { $h .= '<p class="sb-sperre">' . schaubild_e(schaubild_t('SPERRE', $L) . (array_filter($regler, function ($r) { return $r['einstellung']; }) ? ' ' . schaubild_t('SPERRE_EINST', $L) : '')) . '</p>'; }
    $h .= '</div><div class="sb-teile' . ($alt ? ' sb-alt' : '') . '">';
    $in = array();
    foreach (array_values($b['teile']) as $i => $t) {
        $h .= schaubild_teil_html($t, $i, $L, $regler, $felder);
        foreach (isset($t['karten']) && $t['art'] === 'karten' ? $t['karten'] : array() as $k) { foreach (isset($k['regler']) ? $k['regler'] : array() as $r) { $in[$r] = 1; } }
    }
    $h .= '</div>';
    $rest = array_diff_key($regler, $in);
    if ($rest) {
        $h .= '<section class="sb-teil sb-bedienung" data-sb-id="bedienung"><h3>' . schaubild_e(schaubild_t('BEDIENUNG', $L)) . '</h3><div class="sb-reglerliste">';
        $gesagt = null;
        foreach ($rest as $r) { $h .= schaubild_regler_html($r, $felder, $L, $gesagt); }
        $h .= '</div></section>';
    }
    if (!empty($L['befehle'])) { $h .= '<div data-sb-id="band">' . schaubild_band_html($L) . '</div>'; }
    return $h;
}

function schaubild_reiter_html(array $L, $felder)
{
    list($c, $f) = schaubild_block(schaubild_cfg($L));
    $v = function ($n) { $p = dirname(__DIR__) . '/htmlauth/' . $n; foreach (array(isset($_SERVER['SCRIPT_FILENAME']) ? dirname((string) $_SERVER['SCRIPT_FILENAME']) . '/' . $n : '', $p) as $x) { if ($x !== '' && is_file($x)) { return (int) filemtime($x); } } return 0; };
    $texte = array();
    foreach (array('GESENDET', 'BESTAETIGT', 'NICHT_BESTAETIGT', 'KEINE_ANTWORT', 'ZAEHLEN', 'ZAEHLEN_KEINE', 'MAHNT', 'MAHNT_KEINE', 'FENSTER', 'FENSTER_KEINS', 'ABBRECHEN', 'AUSFUEHREN') as $k) { $texte[$k] = schaubild_t($k, $L); }
    $h = '<link rel="stylesheet" href="schaubild.css?v=' . $v('schaubild.css') . '"><div class="sb" lang="' . (schaubild_deutsch($L) ? 'de' : 'en') . '" data-takt="' . (int) $c['takt'] . '" data-sprache="' . (schaubild_deutsch($L) ? 'de' : 'en') . '" data-texte="' . schaubild_e(json_encode($texte, JSON_UNESCAPED_UNICODE)) . '">';
    foreach ($f as $k) { $h .= '<p class="sb-hinweis">' . schaubild_e(schaubild_t($k, $L)) . '</p>'; }
    $h .= '<p class="sb-weg" hidden>' . schaubild_e(schaubild_t('WEG_FORT', $L)) . '</p><div class="sb-inhalt">' . schaubild_inhalt_html($L, $felder) . '</div>';
    $h .= '<details class="sb-einst" data-sb-offen="einst"><summary>' . schaubild_e(schaubild_t('EINST', $L)) . '</summary><form method="post" action="index.php">' . $felder . '<input data-role="none" type="hidden" name="action" value="schaubild">'
        . '<p><label for="sb-takt">' . schaubild_e(schaubild_t('L_TAKT', $L)) . '</label> <input data-role="none" type="number" id="sb-takt" name="sb_takt" min="5" max="60" step="1" value="' . (int) $c['takt'] . '"></p>';
    if (!empty($L['befehle'])) {
        $h .= '<p><label><input data-role="none" type="checkbox" name="sb_steuern" value="1"' . ($c['steuern'] === 1 ? ' checked' : '') . '> ' . schaubild_e(schaubild_t('L_STEUERN', $L)) . '</label></p><p class="sb-hilfe">' . schaubild_e(schaubild_t('H_STEUERN', $L)) . '</p>';
    }
    return $h . '<p><button data-role="none" class="sb-knopf" type="submit" name="sb_tun" value="einst">' . schaubild_e(schaubild_t('SPEICHERN', $L)) . '</button></p></form></details></div>'
        . '<script src="schaubild.js?v=' . $v('schaubild.js') . '" defer></script>';
}

/** Lesende Abfragen des Reiters (?schaubild=stand, ?schaubild=probe); vor lbheader() aufrufen. Beendet den Aufruf. */
function schaubild_abruf(array $L, $felder)
{
    if (!isset($_GET['schaubild']) || !is_string($_GET['schaubild'])) { return; }
    header('Cache-Control: no-store');
    if ($_GET['schaubild'] === 'stand') {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Schaubild: stand');
        echo schaubild_inhalt_html($L, $felder);
        exit;
    }
    if ($_GET['schaubild'] === 'probe') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(schaubild_probe($L, isset($_GET['sb_regler']) ? $_GET['sb_regler'] : '', isset($_GET['sb_wert']) ? $_GET['sb_wert'] : ''), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}

/** Probelauf: was hinausginge und was es aufhielte. Sendet nichts. */
function schaubild_probe(array $L, $id, $roh)
{
    $regler = schaubild_regler_alle(schaubild_bild($L), $L);
    if (!is_string($id) || !isset($regler[$id])) { return array('ok' => 0, 'text' => schaubild_t('G_UNBEKANNT', $L)); }
    $r = $regler[$id];
    list($ok, $w) = schaubild_wert_pruefen($r, $roh, $L);
    if (!$ok) { return array('ok' => 0, 'text' => $w); }
    $g = schaubild_gruende($r, $w, $L);
    $wt = $r['art'] === 'text' ? sprintf(schaubild_t('ZEICHEN', $L), strlen($w)) : $w;
    $was = $r['thema'] !== '' ? sprintf(schaubild_t('PROBE_WAS', $L), $r['thema'], $wt) : ($r['befehl'] !== '' ? sprintf(schaubild_t('PROBE_TUN', $L), $r['name'], $wt) : '');
    return array('ok' => $g ? 0 : 1, 'text' => trim($was . ' ' . ($g ? sprintf(schaubild_t('PROBE_NEIN', $L), implode(' ', $g)) : schaubild_t('PROBE_JA', $L))));
}

/**
 * Formular des Reiters auswerten (nach der Pruefung des Formulartokens durch die Linie).
 * Rueckgabe array(bool, Satz als Klartext); mit sb_js=1 antwortet die Funktion selbst als JSON und beendet den Aufruf.
 */
function schaubild_absenden(array $L, array $post)
{
    $s = function ($k) use ($post) { return isset($post[$k]) && is_string($post[$k]) ? $post[$k] : ''; };
    $tun = $s('sb_tun');
    if ($tun === 'einst') { $e = schaubild_einst_speichern($L, $post); }
    elseif ($tun === 'probe') { $p = schaubild_probe($L, $s('sb_regler'), $s('sb_wert')); $e = array(true, $p['text']); }
    elseif ($tun === 'senden') { $e = schaubild_senden($L, $s('sb_regler'), $s('sb_wert'), $s('sb_ja') === '1'); }
    else { $e = array(false, schaubild_t('G_UNBEKANNT', $L)); }
    if ($s('sb_js') === '1') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Schaubild: antwort');
        echo json_encode(array('ok' => $e[0] ? 1 : 0, 'text' => $e[1]), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
    return $e;
}

function schaubild_senden(array $L, $id, $roh, $ja)
{
    $regler = schaubild_regler_alle(schaubild_bild($L), $L);
    if (!isset($regler[$id])) { return array(false, schaubild_t('G_UNBEKANNT', $L)); }
    $r = $regler[$id];
    list($ok, $w) = schaubild_wert_pruefen($r, $roh, $L);
    if (!$ok) { return array(false, $r['name'] . ': ' . $w); }
    $g = schaubild_gruende($r, $w, $L);
    if ($g) { return array(false, $r['name'] . ': ' . implode(' ', $g)); }
    if ($r['gefahr'] && !$ja) { return array(false, $r['name'] . ': ' . schaubild_t('G_JA', $L)); }
    if ($r['einstellung']) {
        $e = empty($L['einstellen']) ? schaubild_t('G_UNBEKANNT', $L) : call_user_func($L['einstellen'], $id, $w);
        return $e === true ? array(true, sprintf(schaubild_t('EINGESTELLT', $L), $r['name'], $r['art'] === 'auswahl' ? $r['werte'][$w] : schaubild_mit((float) $w, $r, $L))) : array(false, $r['name'] . ': ' . (string) $e);
    }
    try { $e = call_user_func($r['tun'], $w, array_map('strval', $r['teile'])); } catch (Throwable $x) {
        error_log('schaubild: ' . get_class($x) . ' ' . $x->getMessage());
        $e = array(false, schaubild_t('FEHLER', $L));
    }
    $ok = is_array($e) && !empty($e[0]);
    $grund = is_array($e) && isset($e[1]) ? (string) $e[1] : '';
    schaubild_band_merken('web', $r['voll'], $r['art'] === 'text' ? sprintf(schaubild_t('ZEICHEN', $L), strlen($w)) : $w, $ok, $ok ? '' : $grund);
    return $ok ? array(true, sprintf(schaubild_t($r['rueckmeldung'] ? 'GESENDET_LANG' : 'GESENDET_OHNE', $L), $r['name'])) : array(false, sprintf(schaubild_t('ABGELEHNT', $L), $r['name'], $grund));
}

function schaubild_einst_speichern(array $L, array $post)
{
    $b = array('takt' => isset($post['sb_takt']) ? $post['sb_takt'] : null, 'steuern' => !empty($L['befehle']) && isset($post['sb_steuern']) ? $post['sb_steuern'] : 0);
    $f = schaubild_block_pruefen($b);
    if ($f) { $t = array(); foreach ($f as $k) { $t[] = schaubild_t($k, $L); } return array(false, implode(' ', $t)); }
    list($b) = schaubild_block($b);
    $e = call_user_func($L['speichern'], $b);
    return $e === true ? array(true, schaubild_t('GESPEICHERT', $L)) : array(false, is_string($e) && $e !== '' ? $e : schaubild_t('NICHT_GESPEICHERT', $L));
}

/* ---- Reiter Test ---- */

/** Eine Zeile: array(ok, Satz). $ini = array(deutsche, englische Sprachdatei); ohne Angabe sucht sie die der Linie. */
function schaubild_pruefzeile(array $L, $ini = null)
{
    if ($ini === null) {
        $o = schaubild_ort();
        $d = $o === null ? '' : $o[0] . '/templates/plugins/' . $o[1] . '/lang';
        if ($d === '' || !is_dir($d)) { $d = dirname(__DIR__, basename(__DIR__) === 'bin' ? 1 : 2) . '/templates/lang'; }
        $ini = array($d . '/language_de.ini', $d . '/language_en.ini');
    }
    $f = schaubild_linie_mangel($L);
    if ($f) { return array(false, sprintf(schaubild_t('P_LINIE', $L), implode(', ', $f))); }
    $b = schaubild_bild($L);
    $f = schaubild_mangel($b);
    if ($f) { return array(false, sprintf(schaubild_t('P_BILD', $L), implode(', ', $f))); }
    $regler = schaubild_regler_alle($b, $L);
    foreach ($regler as $id => $r) {
        if ($r['fehlt']) { $f[] = $id; continue; }
        $h = schaubild_regler_html($r, '<input name="fmt">', $L);
        foreach (array('method="post"', 'name="fmt"', 'name="sb_regler"') as $x) { if (strpos($h, $x) === false) { $f[] = $id; break; } }
        if ($r['befehl'] !== '' && (strpos($h, 'name="sb_wert"') === false || strpos($h, 'value="senden"') === false)) { $f[] = $id; }
    }
    if ($f) { return array(false, sprintf(schaubild_t('P_BEFEHL', $L), implode(', ', array_unique($f)))); }
    $s = array();
    foreach ($ini as $p) {
        $j = is_file($p) ? @parse_ini_file($p, true, INI_SCANNER_RAW) : false;
        if (!is_array($j) || empty($j['SCHAUBILD'])) { return array(false, sprintf(schaubild_t('P_TEXT', $L), basename($p))); }
        $k = array();
        foreach (array('SCHAUBILD', 'BILD') as $a) { foreach (isset($j[$a]) ? $j[$a] : array() as $n => $t) { if (trim((string) $t) !== '') { $k[] = $a . '.' . $n; } } }
        $s[] = $k;
    }
    if (count($s) === 2) {
        $d = array_merge(array_diff($s[0], $s[1]), array_diff($s[1], $s[0]));
        if ($d) { return array(false, sprintf(schaubild_t('P_TEXT', $L), implode(', ', array_slice($d, 0, 8)))); }
    }
    list($c, $bean) = schaubild_block(schaubild_cfg($L));
    if ($bean) { $t = array(); foreach ($bean as $k) { $t[] = schaubild_t($k, $L); } return array(false, implode(' ', $t)); }
    return array(true, sprintf(schaubild_t($c['steuern'] === 1 ? 'P_OK_STEUERN' : 'P_OK', $L), count($b['teile']), count($regler)));
}

/* ---- Selbsttest ---- */

function schaubild_selbsttest()
{
    $n = 0;
    $z = array();
    $p = function ($name, $gut) use (&$n, &$z) { $n++; if (!$gut) { $z[] = $name; } };
    $sp = 0;
    $L = array('t' => function ($k) { $f = array('SCHAUBILD.SPRACHE' => 'de', 'SCHAUBILD.WOCHENTAGE' => 'So,Mo,Di,Mi,Do,Fr,Sa', 'SCHAUBILD.UHR' => '%d Uhr', 'SCHAUBILD.RICHTUNGEN' => 'N,O,S,W', 'SCHAUBILD.TAGE' => '%d Tage'); return isset($f[$k]) ? $f[$k] : $k; },
               'titel' => 'Selbsttest', 'cfg' => function () use (&$sp) { return array('schaubild' => array('takt' => 10, 'steuern' => $sp)); }, 'speichern' => function ($b) { return true; },
               'befehle' => function () { return array('einstellungen' => function () { return array('praefix' => 'probe'); }, 'befehle' => array(
                   'ziel' => array('art' => 'ganz', 'min' => 50, 'max' => 100, 'tun' => function ($w) { return array($w !== '60', 'sechzig'); }),
                   '{nr}/auf' => array('art' => 'puls', 'eingreifend' => true, 'tun' => function ($w, $t) { return array($t['nr'] === '2', 'nr'); }))); },
               'bild' => function () { return array('stand' => time() - 5, 'teile' => array(
                   array('art' => 'verlauf', 'titel' => 'V <b>', 'einheit' => '°C', 'stellen' => 1, 'reihen' => array(array('name' => 'A', 'punkte' => array(array(1000, 1), array(1060, 2), array(1120, null), array(1180, 3), array(9000, 4))))),
                   array('art' => 'balken', 'titel' => 'B', 'balken' => array(array('name' => '1', 'wert' => -2), array('name' => '2', 'wert' => 5), array('name' => '3', 'wert' => null))),
                   array('art' => 'ring', 'titel' => 'R', 'ringe' => array(array('name' => 'x', 'wert' => null))),
                   array('art' => 'zeitleiste', 'titel' => 'Z', 'von' => 0, 'bis' => 7200, 'spuren' => array(array('name' => 's', 'strecken' => array(array('von' => 60, 'bis' => 120, 'art' => 'gut'))))),
                   array('art' => 'fluss', 'titel' => 'F', 'knoten' => array(array('id' => 'a', 'name' => 'A', 'platz' => 'links', 'wert' => 5), array('id' => 'b', 'name' => 'B', 'platz' => 'rechts', 'wert' => 5)), 'kanten' => array(array('von' => 'a', 'nach' => 'b', 'wert' => -5))),
                   array('art' => 'plan', 'titel' => 'P', 'kompass' => true, 'punkte' => array(array('name' => 'S', 'x' => 180, 'y' => 1)))),
                   'regler' => array(array('id' => 'ziel', 'name' => 'Ziel', 'befehl' => 'ziel', 'wert' => 80, 'http' => 'http://x/?a=ziel&w={w}'), array('id' => 'auf', 'name' => 'Auf', 'befehl' => '{nr}/auf', 'teile' => array('nr' => 2), 'rueckmeldung' => false))); });
    $h = schaubild_inhalt_html($L, '<input name="fmt" value="f">');
    $p('maskiert', strpos($h, 'V &lt;b&gt;') !== false && strpos($h, 'V <b>') === false);
    $v = function ($l) { return schaubild_verlauf(array('art' => 'verlauf', 'titel' => 'x', 'reihen' => array(array('name' => 'a', 'punkte' => $l))), 'v', array('t' => function ($k) { return $k; })); };
    $l = $v(array(array(0, 1), array(60, 2), array(120, null), array(180, 3), array(9000, 4), array(9060, 5)));
    $p('Luecke bei null und bei Abstand', preg_match_all('/<path class="sb-f1" d="M[^M"]+L[^M"]+M[^M"]+L[^M"]+"\/>/', $l) === 1 && preg_match_all('/<path class="sb-einzeln sb-f1" d="M[^M"]+"\/>/', $l) === 1);
    $p('fehlender Balken ist leer', preg_match('#data-text="3: –"></li>#', $h) === 1);
    $p('negativer Balken unter null', strpos($h, 'sb-minus') !== false);
    $p('Ring ohne Wert ohne Bogen', substr_count($h, 'class="sb-wert"') === 0);
    $p('Kante gedreht', strpos($h, 'd="M86 50L14 50"') !== false);
    $p('Kompass Sueden unten', strpos($h, 'left:50%;top:96%') !== false);
    $p('Thema mit Teil', strpos($h, 'publish probe/befehl/2/auf 1') !== false);
    $p('Adresse mit Wert', strpos($h, 'http://x/?a=ziel&amp;w=80') !== false);
    $p('ab Werk gesperrt', substr_count($h, 'aria-disabled="true"') === 2);
    $p('gesperrt sendet nicht', schaubild_senden($L, 'ziel', '70', false)[0] === false);
    $p('Probelauf nennt Thema', strpos(schaubild_probe($L, 'ziel', '70')['text'], 'SCHAUBILD.PROBE_WAS') === 0);
    $sp = 1;
    $p('frei sendet', schaubild_senden($L, 'ziel', '70', false)[0] === true);
    $p('Ablehnung der Linie', schaubild_senden($L, 'ziel', '60', false)[0] === false);
    foreach (array('49', '101', '', '70.5', "70\n70", '7e1', 'x') as $w) { $p('Wert abgewiesen ' . json_encode($w), schaubild_senden($L, 'ziel', $w, false)[0] === false); }
    $p('gefaehrlich ohne Ja', schaubild_senden($L, 'auf', '1', false)[0] === false);
    $p('gefaehrlich mit Ja', schaubild_senden($L, 'auf', '1', true)[0] === true);
    $p('unbekannter Regler', schaubild_senden($L, 'zu', '1', true)[0] === false);
    $w = schaubild_regler_voll(array('id' => 's', 'name' => 'S', 'befehl' => 's'), array('titel' => 'schalter', 'befehle' => function () { return array('befehle' => array('s' => array('art' => 'schalter', 'tun' => 'strlen'))); }) + $L);
    $p('Schalter ohne Rueckmeldung bietet beides', substr_count(schaubild_regler_html($w, '', $L), '<option value="') === 2 && strpos(schaubild_regler_html(array('wert' => 1) + $w, '', $L), 'name="sb_wert" value="0"') !== false);
    $f = schaubild_fahrzeug(array('tueren' => array(0, 1, 0, 0), 'fenster' => array(0, 0, null, 0), 'haube' => 0, 'klappe' => null, 'stecker' => 2, 'verriegelt' => 0), $L);
    $p('Fahrzeug', strpos($f, '<svg') !== false && strpos($f, 'SCHAUBILD.') !== false && schaubild_fahrzeug(array(), $L) !== null);
    $l = schaubild_plan(array('art' => 'plan', 'titel' => 'x', 'x' => array('name' => 'X', 'min' => 0, 'max' => 10), 'y' => array('name' => 'Y', 'min' => 0, 'max' => 10), 'punkte' => array(array('name' => 'p', 'x' => 1, 'y' => 2)),
        'linien' => array(array('name' => 'auf', 'punkte' => array(array(0, 0), array(5, 5), array(10, 10))), array('name' => 'ab', 'punkte' => array(array(0, 10), array(5, 5), array(10, 0))))), 'v', array('t' => function ($k) { return $k; }));
    $p('Linienname neben der Linie, Achse bleibt', strpos($l, 'sb-steigt') !== false && strpos($l, 'sb-faellt') !== false && strpos($l, 'Array') === false && strpos($l, '<div class="sb-feld sb-plan"><') !== false);
    $p('Band erst nach gueltigem Token', schaubild_band_frei() === false && schaubild_band_frei(false) === false && schaubild_band_frei() === false && schaubild_band_frei(true) === true && schaubild_band_frei() === true);
    $p('Grund im Befehlsband', schaubild_band_grund("X;OK=0;A=1;B=2;C=3\n") === '' && schaubild_band_grund('X;FEHLER=0;GRUND=kein Token;A=1') === 'kein Token' && schaubild_band_grund('X;FEHLER=0;A=1;B=2;C=3') === ''
        && schaubild_band_grund('{"ok":false,"fehler":"zu warm"}') === 'zu warm' && schaubild_band_grund("Unbekannte Aktion\nmehr") === 'Unbekannte Aktion');
    $p('Verlauf sortiert nach der Zeit', $v(array(array(7200, 3), array(0, 1), array(3600, 2))) === $v(array(array(0, 1), array(3600, 2), array(7200, 3))));
    $l = function ($art) { return schaubild_balken(array('art' => 'balken', 'titel' => 'x', 'balken' => array(array('name' => 'a', 'wert' => 1), array('name' => 'b', 'wert' => 9)), 'linien' => array(array('name' => 'g', 'wert' => 5, 'art' => $art, 'zaehlen' => 'unter'))), 'v', array('t' => function ($k) { return $k; })); };
    $p('Warnschwelle mahnt, gute Grenze nicht', strpos($l('warn'), 'sb-flaeche sb-mahnt') !== false && strpos($l('schlecht'), 'sb-mahnt') !== false && strpos($l('gut'), 'sb-mahnt') === false && preg_match('/class="sb-kein"[^>]*data-n="b"/', $l('warn')) === 1);
    $g = array('wert' => 5, 'zaehlen' => 'unter', 'art' => 'warn');
    $p('Warnschwelle gilt beim Erreichen, gute Grenze einschliesslich', !schaubild_trifft(5, $g) && schaubild_trifft(4.9, $g) && schaubild_trifft(5, array('art' => 'gut') + $g) && strpos($l('warn'), 'SCHAUBILD.MAHNT<') !== false && strpos($l('gut'), 'SCHAUBILD.ZAEHLEN<') !== false);
    $m = schaubild_mangel(array('regler' => array(), 'teile' => array(array('art' => 'karten', 'titel' => 'x', 'karten' => array(array('name' => 'a', 'status' => 'b'))))));
    $p('Fremdes Feld faellt auf', $m === array('Teil 0 karten: karten.status'));
    $p('Mangel leer', schaubild_mangel(schaubild_bild($L)) === array());
    $p('Mangel gefunden', schaubild_mangel(array('teile' => array(array('art' => 'kreis')), 'regler' => array())) !== array());
    $tg = strtotime('2026-12-24 00:00');
    $p('Ganze Tage als Datum', schaubild_spanne($tg, $tg + 86340, $L) === schaubild_spanne($tg, $tg + 86400, $L) && strpos(schaubild_spanne($tg, $tg + 86340, $L), ':') === false
        && strpos(schaubild_spanne($tg, $tg + 3 * 86400 - 60, $L), '26') !== false && schaubild_spanne($tg, $tg + 3600, $L) === '00:00–01:00' && schaubild_spanne($tg + 60, $tg + 86340, $L) === '00:01–23:59');
    $l = function ($n) { return schaubild_balken(array('art' => 'balken', 'titel' => 'x', 'balken' => array(array('name' => $n, 'wert' => 1))), 'v', array('t' => function ($k) { return $k; })); };
    $p('Spalte Zeit nur bei Zeiten', strpos($l('Bad'), '<th scope="col">SCHAUBILD.SPUR') !== false && strpos($l('14'), '<th scope="col">SCHAUBILD.ZEIT') !== false && strpos($l('Mo'), '<th scope="col">SCHAUBILD.ZEIT') !== false && strpos($l('Sofa'), '<th scope="col">SCHAUBILD.SPUR') !== false);
    $g = null;
    $w = array('sperre' => 'Dienst steht') + $w;
    $p('Gleicher Grund steht einmal', strpos(schaubild_regler_html($w, '', $L, $g), 'Dienst steht') !== false && strpos(schaubild_regler_html($w, '', $L, $g), 'Dienst steht') === false);
    $p('Ohne Rueckmeldung sagt es', strpos(schaubild_senden($L, 'auf', '1', true)[1], 'GESENDET_OHNE') !== false && strpos(schaubild_senden($L, 'ziel', '70', false)[1], 'GESENDET_LANG') !== false);
    $w = schaubild_regler_voll(array('id' => 'ziel', 'name' => 'Z', 'befehl' => 'ziel', 'anfang' => 80), $L);
    $p('Unbekannter Wert ist ein Vorschlag', strpos(schaubild_regler_html($w, '', $L), 'SCHAUBILD.VORSCHLAG') !== false && strpos(schaubild_regler_html(array('wert' => 70) + $w, '', $L), 'SCHAUBILD.VORSCHLAG') === false
        && strpos(schaubild_regler_html(array('rueckmeldung' => false) + $w, '', $L), 'SCHAUBILD.VORSCHLAG') === false);
    $p('Pruefzeile gruen', schaubild_pruefzeile($L, array())[0] === true);
    $K = $L; $K['befehle'] = function () { return array('befehle' => array()); }; $K['titel'] = 'ohne';
    $p('Pruefzeile rot ohne Befehl', schaubild_pruefzeile($K, array())[0] === false);
    $K = $L; $K['titel'] = 'bricht'; $K['bild'] = function () { throw new RuntimeException('Probe'); };
    $alt = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    $p('Abbruch der Linie wird gemeldet', schaubild_pruefzeile($K, array())[0] === false && strpos(schaubild_inhalt_html($K, ''), 'sb-hinweis') !== false);
    ini_set('error_log', (string) $alt);
    foreach (array(array(null, true), array(array(), true), array(array('takt' => 5, 'steuern' => 1), true), array(array('takt' => '60'), true), array(array('takt' => 4), false), array(array('takt' => "10\n"), false), array(array('steuern' => 2), false), array(array('steuern' => array()), false), array(array('fremd' => 1), false), array('x', false)) as $x) {
        $p('Block ' . json_encode($x[0]), (schaubild_block($x[0])[1] === array()) === $x[1]);
    }
    $p('ungueltiger Block steuert nicht', schaubild_block(array('takt' => 4, 'steuern' => 1))[0]['steuern'] === 0);
    list($lo, $hi, $s) = schaubild_skala(0.21, 0.38);
    $p('Skala', $lo <= 0.21 && $hi >= 0.38 && abs(($hi - $lo) / $s - round(($hi - $lo) / $s)) < 1e-6);
    $p('Fenster', schaubild_fenster(array(1, 9, 9, 3, 3, null, 2, 2), 2, 1) === array(6, 2) && schaubild_fenster(array(1, null), 2) === null);
    $p('Zahl', schaubild_zahl(1234.5, 1, $L) === '1.234,5' && schaubild_zahl(null, 1, $L) === '–' && schaubild_zahl(-0.01, 1, $L) === '0,0');
    $d = tempnam(sys_get_temp_dir(), 'sb');
    for ($i = 1; $i <= 25; $i++) { schaubild_band_merken($i % 2 ? 'mqtt' : 'http', 'b' . $i, "w\n" . $i, $i % 3 !== 0, 'g', $d); }
    $b = schaubild_band_lesen($d);
    $p('Band kurz und neueste zuerst', count($b) === SCHAUBILD_BAND_MAX && $b[0]['befehl'] === 'b25' && $b[0]['wert'] === 'w 25' && $b[0]['quelle'] === 'mqtt');
    file_put_contents($d, 'kaputt');
    for ($i = 1; $i <= 30; $i++) { schaubild_band_merken('mqtt', $i % 10 ? 'watt' : 'an', $i, true, '', $d); }
    $l = array_count_values(array_column(schaubild_band_lesen($d), 'befehl'));
    $p('Ein Dauerbefehl fuellt das Band nicht', $l['watt'] === SCHAUBILD_BAND_JE && $l['an'] === 3 && schaubild_band_lesen($d)[1]['wert'] === '29');
    file_put_contents($d, '{kaputt');
    $p('Band kaputt wird neu begonnen', schaubild_band_merken('web', 'neu', '1', true, '', $d) && count(schaubild_band_lesen($d)) === 1);
    @unlink($d);
    $p('Band ohne Ordner', schaubild_band_datei('/gibt/es/nicht/webfrontend/html/plugins/x') === null);
    return array($n, $z);
}

}

if (PHP_SAPI === 'cli' && isset($argv[0], $argv[1]) && realpath($argv[0]) === realpath(__FILE__)) {
    if ($argv[1] === '--selbsttest') {
        list($n, $z) = schaubild_selbsttest();
        foreach ($z as $x) { echo 'FEHL ', $x, "\n"; }
        echo $n, ' Faelle geprueft, ', count($z), " Fehlschlaege.\n";
        exit($z ? 1 : 0);
    }
    if ($argv[1] === '--beschreibung' && isset($argv[2]) && is_file($argv[2])) {
        $L = require $argv[2];
        if (schaubild_linie_mangel($L)) { fwrite(STDERR, "keine Beschreibung\n"); exit(1); }
        $b = schaubild_bild($L);
        foreach ($b['teile'] as $i => $t) { if (isset($t['karten'])) { foreach ($t['karten'] as $k => $x) { unset($b['teile'][$i]['karten'][$k]['regler'], $b['teile'][$i]['karten'][$k]['bild']); } } }
        unset($b['regler']);
        echo json_encode(array('fassung' => schaubild_fassung(), 'titel' => $L['titel'], 'bild' => $b), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), "\n";
        exit(0);
    }
    fwrite(STDERR, "Aufruf: schaubild.php --selbsttest | --beschreibung DATEI\n");
    exit(2);
}
