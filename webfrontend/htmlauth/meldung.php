<?php
/**
 * Gemeinsame Statusmeldungen an SignalBot fuer die LoxBerry-Plugins des Hauses
 *
 * Grundlage: Auftrag des Hausherrn 23.11.2026 ("Diese Funktion sollte in alle Plugins eingebaut werden (aktivierbar /
 * deaktivierbar)"), Plan signal_meldungen_plan_2026-11-23.md, Entscheidungen des Hausherrn 23.11.2026: Weg
 * haus/meldung/<ordner> ("haus/meldung (Empfehlung)"), Ereignisse und Drosselung wie empfohlen ("Wie empfohlen").
 *
 * Stammfassung: Werkzeuge/gemeinsam/meldung.php. In jeder Linie BYTE-GLEICH neben der Bibliothek der Linie (dort, wo
 * auch sprachausgabe.php liegt); Werkzeuge/gemeinsam_pruefen.py haelt die Abschriften gleich und den Abschnitt
 * [SIGNALMELDUNG] der Sprachdateien gegen meldung_texte.json. Wer hier etwas aendert, hebt MELD_FASSUNG an, laesst
 * meld_selbsttest() laufen und verteilt. Neues kommt als neue Funktion oder als wahlfreier Parameter mit dem bisherigen
 * Verhalten als Vorgabe; keine Funktion wird entfernt oder umbenannt (zwei Abschriften koennen in einem Prozess laufen).
 *
 * Was die Datei tut:
 *   - Der Block 'meldung' der Konfiguration einer Linie: {ein: 0|1, haken: {Anlass: 0|1}, sperre_min: 0..1440}.
 *     Ab Werk ist 'ein' 0; die Haken stehen ab Werk wie die Ansage-Haken der Linie (die Linie nennt sie).
 *   - meld_regel_senden(): nimmt dieselben Eintraege wie ansage_regel_sprechen() (schluessel, text, dringend,
 *     sperre_min, nur_nach; wahlfrei 'anlass', 'weg' ('a' Ansage, 'm' Meldung, ohne: beide) und 'sperre_max' (hoechstens so
 *     viele Minuten Sperre, fuer Alarme, die nur beim Eintritt gelegt werden)) und schickt die zugelassenen als EINE Nachricht an
 *     haus/meldung/<ordner> - JSON {"text", "dringend", "anlass", "zeit"}, QoS 0, NIE retained (ein Ereignis, kein
 *     Zustand: retained kaeme jede Meldung bei jedem Neustart von SignalBot noch einmal). Danach wird bis
 *     MELD_QUITTUNG_FRIST Sekunden auf haus/meldung/<ordner>/quittung gewartet ("angenommen" oder
 *     "abgelehnt: <Grund>", vom Empfaenger nie retained).
 *   - Drosselung: je Schluessel (Anlass und Geraet) eine Sperre (Vorgabe 60 min, je Eintrag ueberschreibbar), "wieder
 *     da" nur nach einer gesendeten Stoerung (nur_nach), hoechstens MELD_JE_STUNDE Nachrichten je Stunde und Linie;
 *     was die Bremse zurueckhaelt, nennt die naechste Nachricht in einer Sammelzeile. Die Nachtruhe stellt SignalBot.
 *   - Formular (meld_formular_html/-lesen), Zeile im Reiter Test (meld_pruefzeile), Testmeldung (meld_testmeldung),
 *     Knoten fuer das Sicherungsmodul (meld_sicherung_knoten).
 *
 * Was NICHT hier: der Anlass selbst, der Text, das Protokoll der Linie, das Speichern der Konfiguration.
 *
 * Hausregeln, die hier eingebaut sind:
 *   - Kein Rueckgabewert traegt den Meldungstext (Ergebnisse nennen Anlass, Lage und Grund); im Stand steht er nur, solange
 *     eine Entwarnung auf den Broker wartet.
 *   - Ein Text, der wie ein Zugangsdatum aussieht (token=, passwort:, ein GitHub-Zugangsschluessel), wird nicht gesendet.
 *   - Die Broker-Anmeldung kommt aus config/system/general.json und erscheint nirgends.
 *   - Eine ungueltige gespeicherte Einstellung wird nicht still ersetzt: Sie gilt als "aus", der Reiter Test nennt
 *     sie (Regel "Lade-Beanstandungen", Regeln/05).
 *
 * Schreibt ausser in die Dateien, die die Linie nennt (Flanken, Merker), nur meldung_stand.json, meldung_letzte.json und glocke_warte.json in einen VORHANDENEN Ordner, den die Linie nennt ($k['ordner']).
 * Laeuft auf: PHP 7.4 bis 8.5. Schuetzt sich gegen doppeltes Laden; ein direkter Aufruf ueber den Webserver antwortet 403.
 * Kommandozeile: php meldung.php --selbsttest
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
        && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit;
}
// Doppeltes Laden: Funktionen auf oberster Ebene legt PHP schon beim Uebersetzen an, ein 'return' davor schuetzt
// nicht (gemessen 23.11.2026 an haus_bereiche.php). Deshalb steht alles im Bedingungsblock.
if (!function_exists('meld_flanke')) {

/**
 * Flanke einer Stoerung mit Frist. $e ist der gemerkte Stand array('z' => gestoert 0|1, 's' => Beginn, 'g' => 0 offen,
 * 1 gemeldet, 2 verschwiegen) oder null. Rueckgabe array(neuer Stand, Tat) mit Tat erster_lauf, stoerung, wieder, nichts.
 * Es zaehlt nur beobachtete Zeit: Lagen zwischen zwei Aufrufen mehr als $luecke Sekunden (LoxBerry, Dienst oder Update
 * stand), beginnt die Frist neu; eine zurueckgestellte Uhr nimmt sie mit. 't' (zuletzt beobachtet) steht nur, solange die Frist laeuft. $ab: frueher als zu dieser
 * Unix-Zeit (Start des Dienstes, Einschalten) beginnt die Frist nicht. $gestoert null: ausgeschaltet oder angehalten -
 * der Stand faellt still auf "in Ordnung" zurueck.
 */
function meld_flanke($e, $gestoert, $frist, $jetzt, $luecke = 600, $ab = 0)
{
    $frist = (int) $frist;
    $jetzt = (int) $jetzt;
    if ($gestoert === null) {
        return array(array('z' => 0, 's' => is_array($e) && isset($e['z'], $e['s'], $e['g']) && (int) $e['z'] === 0 ? $e['s'] : $jetzt, 'g' => 0), 'nichts');
    }
    if (!is_array($e) || !isset($e['z'], $e['s'], $e['g'])) {
        return array(array('z' => $gestoert ? 1 : 0, 's' => $jetzt, 'g' => $gestoert ? 2 : 0), 'erster_lauf');
    }
    if (!$gestoert) {
        if ((int) $e['z'] === 0) { return array($e, 'nichts'); }
        return array(array('z' => 0, 's' => $jetzt, 'g' => 0), (int) $e['g'] === 1 ? 'wieder' : 'nichts');
    }
    if ((int) $e['z'] === 0) { $e = array('z' => 1, 's' => $jetzt, 'g' => 0, 't' => $jetzt); }
    if ((int) $e['g'] !== 0) { return array($e, 'nichts'); }
    $t = isset($e['t']) ? (int) $e['t'] : 0;
    if ($jetzt < $t || $jetzt < (int) $e['s']) {
        $e['s'] = $jetzt - max(0, $t - (int) $e['s']);
        $e['t'] = $jetzt;
    } elseif ($jetzt - $t > (int) $luecke) {
        $e['s'] = $jetzt;
        $e['t'] = $jetzt;
    }
    if ((int) $ab > (int) $e['s'] && (int) $ab <= $jetzt) { $e['s'] = (int) $ab; }
    if ($jetzt - (int) $e['s'] >= $frist) { return array(array('z' => 1, 's' => (int) $e['s'], 'g' => 1), 'stoerung'); }
    if ($jetzt - (int) $e['t'] >= 60) { $e['t'] = $jetzt; }
    return array($e, 'nichts');
}

/**
 * Eine Warteliste bereinigen: Folgt auf eine Stoerung ihre Entwarnung ('nur_nach') oder umgekehrt, bleibt nur der spaetere
 * Eintrag; dieselbe Meldung mit demselben Text steht nur einmal darin. 'weg' (m Meldung, a Ansage) trennt die beiden Wege.
 */
function meld_ueberholt(array $l)
{
    $aus = array();
    $l = array_values(array_filter($l, function ($e) { return is_array($e) && isset($e['schluessel']) && is_string($e['schluessel']); }));
    foreach ($l as $i => $e) {
        foreach (array_slice($l, $i + 1) as $f) {
            if (isset($f['weg']) && $f['weg'] !== (isset($e['weg']) ? $e['weg'] : '')) { continue; }
            if (isset($f['nur_nach']) && $f['nur_nach'] === $e['schluessel']) { continue 2; }
            if (isset($e['nur_nach']) && $e['nur_nach'] === $f['schluessel']) { continue 2; }
            if ($e['schluessel'] === $f['schluessel'] && (isset($e['text']) ? $e['text'] : '') === (isset($f['text']) ? $f['text'] : '')) { continue 2; }
        }
        $aus[] = $e;
    }
    return $aus;
}

/** Laeuft der LoxBerry oder der Dienst ($start: Unix-Zeit seines Starts) erst seit weniger als $frist Sekunden? */
function meld_anlauf($start = 0, $frist = 300, $jetzt = null, $laufzeit = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    if ($laufzeit === null) {
        $u = @is_readable('/proc/uptime') ? (string) @file_get_contents('/proc/uptime') : '';
        $laufzeit = $u === '' ? $frist : (float) $u;
    }
    return $laufzeit < $frist || ((int) $start > 0 && $jetzt >= (int) $start && $jetzt - (int) $start < $frist);
}

/**
 * Merker einer Linie ("schon gemeldet"), $datei mit vollem Pfad im Datenordner. Laesst er sich dort nicht schreiben (Karte
 * voll oder nur lesbar), fuehrt ein Ersatz im Zwischenordner, bis es wieder geht; sonst kaeme dieselbe Meldung bei jedem Lauf.
 */
function meld_merker_ersatz($datei)
{
    $datei = (string) $datei;
    $o = realpath(dirname($datei, 2));     // /opt/loxberry kann ein Verweis sein; der Datenordner selbst darf fehlen
    if ($o !== false) { $datei = $o . '/' . basename(dirname($datei)) . '/' . basename($datei); }
    return rtrim(sys_get_temp_dir(), '/\\') . '/meld_merker_' . substr(md5($datei), 0, 10) . '_' . basename($datei);
}

/** $datei unter Sperre, zum Umziehen; null = es gibt sie nicht (mehr), false = ein anderer haelt sie laenger als eine Sekunde. */
function meld_halten($datei)
{
    for ($i = 0; $i < 50; $i++) {
        clearstatcache();
        $h = is_file($datei) ? @fopen($datei, 'r') : false;
        if ($h === false) { return null; }
        if (DIRECTORY_SEPARATOR !== '/' || (flock($h, LOCK_EX | LOCK_NB) && fstat($h)['nlink'] > 0)) { return $h; }     // Windows sperrt auch das eigene Lesen
        usleep(20000);
    }
    return false;
}

/**
 * Ort einer Arbeitsdatei, die ueber mehrere Laeufe lebt (Warteliste, Sendesperre, Stand): $datei selbst oder, solange sie
 * sich nicht schreiben laesst, der Ersatz im Zwischenordner mit dem letzten Inhalt. Vor jedem Oeffnen rufen.
 */
function meld_ort($datei)
{
    $ersatz = meld_merker_ersatz($datei);
    clearstatcache();
    $platz = is_dir(dirname($datei)) && function_exists('disk_free_space') ? @disk_free_space(dirname($datei)) : false;
    if (($platz === false || $platz >= 65536) && (is_file($datei) ? is_writable($datei) : is_writable(dirname($datei)))) {
        $h = meld_halten($ersatz);
        if ($h === null) { return $datei; }
        if ($h === false) { return $ersatz; }     // etwa der laufende Sender
        $text = trim((string) @file_get_contents($ersatz));     // leer: es ging nie etwas hinein, die Datei gilt
        return ($text === '' ? @unlink($ersatz) : meld_merker_schreiben($datei, $text, 0600, $h) === 'daten') ? $datei : $ersatz;
    }
    if (!is_file($ersatz)) {
        $neu = $ersatz . '.' . getmypid() . '.neu';
        $h = meld_halten($datei);     // keinen halb geschriebenen Stand mitnehmen
        $text = (string) @file_get_contents($datei);
        $ok = @file_put_contents($neu, $text) === strlen($text) && @chmod($neu, 0600);
        if ($ok) { @link($neu, $ersatz); }     // nur der erste legt ihn an
        @unlink($neu);
        if (!$ok) { return $datei; }
    }
    return $ersatz;
}

/** Die Arbeitsdatei $datei offen und gesperrt (Rechte 0600), null, wenn es nicht geht. Freigeben mit fclose(). */
function meld_auf($datei)
{
    for ($i = 0; $i < 9; $i++) {     // zieht sie gerade um, noch einmal
        $f = meld_ort($datei);
        $h = @fopen($f, $f === $datei ? 'c+' : 'r+');     // ein leer neu angelegter Ersatz gewaenne spaeter
        $s = $h !== false && flock($h, LOCK_EX) ? fstat($h) : array('nlink' => 0);
        clearstatcache();
        if ($s['nlink'] > 0 && ($f !== $datei || !is_file(meld_merker_ersatz($datei)))) {     // sonst zog sie waehrend des Wartens um
            if (($s['mode'] & 0777) !== 0600) { @chmod($f, 0600); }
            return $h;
        }
        if ($h !== false) { fclose($h); }
    }
    return null;
}

/** Neuer Inhalt einer Arbeitsdatei aus meld_auf(); was sich nicht als JSON schreiben laesst oder keinen Platz findet, aendert nichts. Rueckgabe: gelungen? */
function meld_fuellen($h, $inhalt)
{
    $text = json_encode($inhalt, JSON_INVALID_UTF8_SUBSTITUTE);
    if ($text === false || !rewind($h)) { return false; }
    $alt = (string) stream_get_contents($h);
    if (rewind($h) && ftruncate($h, 0) && @fwrite($h, $text) === strlen($text) && fflush($h)) { return true; }
    if (rewind($h) && ftruncate($h, 0)) { @fwrite($h, $alt); }
    return false;
}

/** Dienst angehalten: alle Flanken in $datei (Schluessel => Stand von meld_flanke()) still zuruecksetzen. Rueckgabe: wie viele. */
function meld_flanken_still($datei, $jetzt = null)
{
    $h = is_file(meld_ort($datei)) ? meld_auf($datei) : null;
    if ($h === null) { return 0; }
    $n = 0;
    $m = json_decode((string) stream_get_contents($h), true);
    $m = is_array($m) ? $m : array();
    foreach ($m as $s => $alt) {
        list($m[$s]) = meld_flanke($alt, null, 0, $jetzt === null ? time() : (int) $jetzt);
        $n += $m[$s] !== $alt ? 1 : 0;
    }
    if ($n > 0) { meld_fuellen($h, $m); }
    fclose($h);
    return $n;
}

/**
 * Nachholen: Die Sperre haelt eine neue Stoerung zurueck, wenn dieselbe kurz zuvor schon gemeldet war. Dauert sie laenger
 * als die Sperre, kommt die Meldung nach deren Ende. In jedem Takt rufen, je Schluessel $s: $stand 2 = die Stoerung wird
 * gerade gelegt, 1 = sie haelt an, 0 = keine. $ordner: Ordner von meldung_stand.json. $sperren(): array('m' => Minuten der
 * Meldung, 'a' => Minuten der Ansage, 'ordner' => Ordner von ansage_regeln.json, 'block' => wirksamer Block, 'ansage' => ist
 * dieser Anlass gerade zu hoeren?, 'anlass' => Haken, wenn er nicht am Anfang von $s steht); ohne Ansage nur 'm' und 'block'.
 * Ist SignalBot oder der Haken inzwischen aus, entfaellt eine wartende Entwarnung, und eine wartende Stoerung geht auf die
 * Ansage ueber; ist die Ansage aus, geht sie auf SignalBot ueber.
 * Rueckgabe: '' oder die Wege ('m', 'a', 'ma'), auf denen der Eintrag jetzt mit 'weg' => Rueckgabe noch einmal zu legen ist.
 * Im Stand steht je Schluessel unter 'o', was wartet: '<Wege>@<Zeit>' eine Stoerung (Sperre oder kein Broker), 'e@<Zeit>' eine
 * Entwarnung, die keinen Broker fand; die bringt jeder Ruf hinaus, gleich mit welchem $s. Ohne 'o' wartet nichts.
 */
function meld_nachholen($s, $stand, $jetzt, $ordner, $sperren)
{
    $s = (string) $s;
    $stand = (int) $stand;
    $roh = (string) @file_get_contents(meld_ort($ordner . '/meldung_stand.json'));
    if ($stand !== 2 && strpos($roh, '"o":') === false) { return ''; }
    $w = strpos($roh, '"w":') !== false;
    $min = $w || $stand > 0 ? (array) call_user_func($sperren) : array();
    $block = isset($min['block']) ? $min['block'] : null;
    if ($w) { meld_entwarnen($stand > 0 ? $s : '', $jetzt, array('ordner' => $ordner, 'block' => $block)); }
    $anlass = isset($min['anlass']) ? (string) $min['anlass'] : (string) strtok($s, '|:');
    $m_aus = $block !== null && (empty($block['ein']) || (isset($block['haken'][$anlass]) && !$block['haken'][$anlass]));
    $a_aus = isset($min['ansage']) && !$min['ansage'] && $block !== null && meld_anlass_an($block, $anlass);
    if ($stand === 0) { $min = array(); }
    $ansage = array();
    if (isset($min['a'], $min['ordner']) && ($h = @fopen(meld_ort($min['ordner'] . '/ansage_regeln.json'), 'r')) !== false) {
        $ansage = flock($h, LOCK_SH) ? json_decode((string) stream_get_contents($h), true) : null;
        fclose($h);
    }
    $erg = meld_stand_aendern(function ($st) use ($s, $stand, $jetzt, $min, $ansage, $m_aus, $a_aus) {
        $alt = isset($st['o'][$s]) && is_string($st['o'][$s]) ? $st['o'][$s] : '';
        if ($stand === 2 && preg_match('/^m?a?@(\d+)\z/', $alt, $t) && (int) $t[1] >= $jetzt) { return array(null, ''); }     // derselbe Auftrag noch einmal: was wartet, bleibt
        $seit = $stand === 2 ? (int) $jetzt : (int) substr((string) strrchr($alt, '@'), 1);
        $s0 = isset($st['s'][$s]) && is_int($st['s'][$s]) ? $st['s'][$s] : null;     // Beginn: jeder Versuch ohne Broker stellt die Zeit in 'o' neu
        $ab = $stand === 1 && $s0 !== null ? min($seit, $s0) : $seit;
        if ($m_aus && $stand === 1 && isset($min['a']) && strpos($alt, 'm') === 0) { $alt = 'a@' . $seit; }
        if ($a_aus && $stand === 1 && strpos($alt, 'a') === 0) { $alt = 'm@' . $seit; }
        $offen = '';
        $frei = '';
        foreach (array('m' => $st, 'a' => $ansage) as $w => $x) {
            if (!isset($min[$w]) || ($stand === 1 && strpos($alt, $w) === false)) { continue; }
            $z = isset($x['z'][$s]) && is_int($x['z'][$s]) ? $x['z'][$s] : $jetzt;     // eben erst gesendet ist diese Stoerung selbst
            if ($stand === 1 && $ab > 0 && isset($x['z'][$s]) && $z >= $ab && $z <= $jetzt) { continue; }     // sie ging am Ende der Sperre doch hinaus
            if ($stand === 1 && $w === 'm' && meld_broker_ruht($st, $jetzt)) { $offen .= $w; continue; }
            if ($z < $jetzt && $jetzt - $z < (int) $min[$w] * 60) { $offen .= $w; } elseif ($stand === 1) { $frei .= $w; }
        }
        $o = isset($st['o']) && is_array($st['o']) ? $st['o'] : array();
        $neu = array_filter(array($s => $offen !== '' ? $offen . '@' . $seit : (isset($st['w'][$s]) ? $alt : '')) + $o);
        $selbst = $jetzt - max(isset($st['z'][$s]) ? (int) $st['z'][$s] : 0, isset($ansage['z'][$s]) ? (int) $ansage['z'][$s] : 0);
        foreach ($selbst < 3600 || $selbst > 172800 ? array() : $neu as $x => $w) {     // Geraet entfernt; nach einer langen Auszeit sind alle alt
            $z = max(isset($st['z'][$x]) ? (int) $st['z'][$x] : 0, isset($ansage['z'][$x]) ? (int) $ansage['z'][$x] : 0, (int) substr((string) strrchr((string) $w, '@'), 1));
            if ($stand === 1 && (string) $x !== $s && $jetzt - $z > 172800) { unset($neu[$x]); }
        }
        unset($st['s'][$s]);
        if ($stand === 1 && strpos($offen . $frei, 'm') !== false) { $st['s'][$s] = $ab; }
        if (empty($st['s'])) { unset($st['s']); }
        if ($neu == $o && $s0 === (isset($st['s'][$s]) ? $st['s'][$s] : null)) { return array(null, $frei); }
        $st['o'] = $neu;
        if (!$neu) { unset($st['o']); }
        return array($st, $frei);
    }, array('ordner' => $ordner));
    return $erg === null ? '' : $erg[0];
}

/**
 * Blieb auf einen Auftrag an die Bruecke die Antwort aus, kommt er noch einmal mit $seit, der Zeit des ersten Versuchs. Rueckgabe:
 * die Wege ('', 'a', 'm', 'ma'), auf denen $s seither schon hinausging oder wartet; die bleiben beim neuen Versuch aus.
 */
function meld_seither($s, $seit, $ordner, $jetzt = null)
{
    $erg = '';
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    foreach ((int) $seit > 0 ? array('m' => '/meldung_stand.json', 'a' => '/ansage_regeln.json') : array() as $w => $f) {
        $st = json_decode((string) @file_get_contents(meld_ort($ordner . $f)), true);
        $z = array(isset($st['z'][$s]) ? $st['z'][$s] : 0);
        if ($w === 'm') {
            $o = isset($st['o'][$s]) ? explode('@', $st['o'][$s] . '@') : array('', 0);
            $z[] = isset($st['w'][$s][3]) ? $st['w'][$s][3] : 0;
        }
        if (strpos($o[0], $w) !== false) { $z[] = $o[1]; }
        foreach ($z as $t) { if ($t >= $seit && $t <= $jetzt && strpos($erg, $w) === false) { $erg .= $w; } }
    }
    return $erg;
}

/**
 * Nach einer Aenderung der Geraeteliste gehen Sperren und Wartendes mit dem Geraet an seine neue Nummer; was einem entfernten
 * gehoerte, faellt weg. $vorher und $nachher: Nummer => Adresse. $k wie meld_regel_senden(). In den Schluesseln steht die Nummer
 * an zweiter Stelle hinter $trenner.
 */
function meld_umziehen(array $vorher, array $nachher, array $k, $trenner = '|')
{
    if ($vorher === $nachher) { return; }
    $wo = array_flip($nachher);
    $karte = array_fill_keys(array_keys($vorher + $nachher), 0);
    foreach ($vorher as $n => $a) { $karte[$n] = isset($nachher[$n]) && $nachher[$n] === $a ? $n : (isset($wo[$a]) ? $wo[$a] : 0); }
    $um = function ($st) use ($karte, $trenner) {
        $neu = $st;
        foreach (array('z', 'g', 'o', 'w', 's') as $f) {
            unset($neu[$f]);
            foreach (isset($st[$f]) ? (array) $st[$f] : array() as $s => $x) {
                $t = explode($trenner, (string) $s);
                if (isset($t[1], $karte[$t[1]])) { $t[1] = $karte[$t[1]]; }
                if (!isset($t[1]) || $t[1] !== 0) { $neu[$f][implode($trenner, $t)] = $x; }
            }
        }
        return array($neu == $st ? null : $neu, null);
    };
    meld_stand_aendern($um, $k);
    if (function_exists('ansage_stand_aendern')) { ansage_stand_aendern($um, $k); }
}

/** Fand der letzte Versuch vor weniger als fuenf Minuten keinen Broker ('n' im Stand)? Dann noch keinen neuen. */
function meld_broker_ruht(array $st, $jetzt)
{
    return isset($st['n']) && is_int($st['n']) && $jetzt >= $st['n'] && $jetzt - $st['n'] < 300;
}

/**
 * Entwarnungen, die keinen Broker fanden, in einer Nachricht nachreichen: 'w' im Stand, Schluessel der Stoerung => array(Thema,
 * Text, Anlass, Zeit). Sie gelten einen Tag; die der Stoerung $neu, die eben wieder begonnen hat, entfaellt. $k wie
 * meld_mqtt_senden(), dazu 'block': der wirksame Block, nach dem sie sich richten.
 */
function meld_entwarnen($neu, $jetzt, array $k)
{
    $k += array('jetzt' => function () use ($jetzt) { return $jetzt; });
    $b = isset($k['block']) ? $k['block'] : null;
    $erg = meld_stand_aendern(function ($st) use ($neu, $jetzt, $b) {
        $alle = isset($st['w']) && is_array($st['w']) ? $st['w'] : array();
        $w = array_filter($alle, function ($e) use ($jetzt, $b) {
            return is_array($e) && count($e) === 4 && abs($jetzt - (int) $e[3]) < 86400 && ($b === null || meld_anlass_an($b, $e[2]));
        });
        if (isset($w[$neu])) { $st['g'][$neu] = 1; }     // gemeldet, die Entwarnung steht noch aus
        unset($w[$neu]);
        $ruht = meld_broker_ruht($st, $jetzt);
        if ($ruht && count($w) === count($alle)) { return array(null, array()); }
        foreach (array_keys($ruht ? array_diff_key($alle, $w) : $alle) as $x) {
            if (isset($st['o'][$x]) && strpos((string) $st['o'][$x], 'e@') === 0) { unset($st['o'][$x]); }
        }
        $st['w'] = $ruht ? $w : array();
        foreach (array('o', 'w') as $f) { if (empty($st[$f])) { unset($st[$f]); } }
        return array($st, $ruht ? array() : $w);
    }, $k);
    $w = $erg === null ? array() : $erg[0];
    if (!$w) { return; }
    $q = meld_mqtt_senden((string) reset($w)[0], (string) json_encode(array('text' => meld_kuerzen(implode("\n", array_column($w, 1)), MELD_TEXT_MAX),
        'dringend' => 0, 'anlass' => implode(',', array_unique(array_column($w, 2))), 'zeit' => $jetzt), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $k);
    meld_letzte_merken($q, count($w), $k);
    if ($q['lage'] === 'kein_broker') { meld_stand_aendern(function ($st) use ($w, $jetzt) { return array(meld_entwarnung_merken($st, $w, $jetzt), null); }, $k); }
}

function meld_entwarnung_merken(array $st, array $w, $jetzt)
{
    foreach ($w as $x => $e) {
        if (isset($st['o'][$x])) { $st['g'][$x] = 1; continue; }     // die Stoerung ist schon wieder da
        $st['w'][$x] = $e;
        $st['o'][$x] = 'e@' . $e[3];
    }
    $st['n'] = $jetzt;
    return $st;
}

/** Inhalt des Merkers, '' ohne Merker. */
function meld_merker_lesen($datei)
{
    $ersatz = meld_merker_ersatz($datei);
    clearstatcache();
    $h = meld_halten($ersatz);
    $text = $h === null ? false : @file_get_contents($ersatz);
    if ($text === false) { return is_file($datei) ? trim((string) @file_get_contents($datei)) : ''; }
    $text = trim($text);
    if ($h === false) { return $text; }
    $rechte = @fileperms($ersatz);
    meld_merker_schreiben($datei, $text, $rechte === false ? 0644 : $rechte & 0777, $h);
    return $text;
}

/** Schreibt den Merker, '' loescht ihn. Rueckgabe: wo er jetzt steht - 'daten', 'ersatz' oder '' (nirgends). */
function meld_merker_schreiben($datei, $text, $rechte = 0644, $h = null)
{
    $text = trim((string) $text);
    $ersatz = meld_merker_ersatz($datei);
    clearstatcache();
    if ($h === null) { $h = meld_halten($ersatz); }
    foreach (array('daten' => $datei, 'ersatz' => $ersatz) as $wo => $ziel) {
        if ($wo === 'daten' && $text === '') {
            $ok = !is_file($ziel) || @unlink($ziel);
        } else {
            $neu = $ziel . '.' . getmypid() . '.neu';
            $ok = is_dir(dirname($ziel)) && @file_put_contents($neu, $text) === strlen($text) && @chmod($neu, $rechte) && @rename($neu, $ziel);
            if (!$ok) { @unlink($neu); }
        }
        if ($ok) {
            if ($wo === 'daten' && is_file($ersatz)) { @unlink($ersatz); }
            return $wo;
        }
    }
    return '';
}

}

if (!function_exists('meld_fassung')) {

if (!defined('MELD_FASSUNG')) { define('MELD_FASSUNG', '1.1.0'); }
if (!defined('MELD_WURZEL')) { define('MELD_WURZEL', 'haus/meldung'); }
if (!defined('MELD_QUITTUNG_FRIST')) { define('MELD_QUITTUNG_FRIST', 5); }
if (!defined('MELD_JE_STUNDE')) { define('MELD_JE_STUNDE', 10); }
if (!defined('MELD_SPERRE_VORGABE')) { define('MELD_SPERRE_VORGABE', 60); }
if (!defined('MELD_TEXT_MAX')) { define('MELD_TEXT_MAX', 1800); }

function meld_fassung()
{
    return MELD_FASSUNG;
}

/* ------------------------------------------------------------------
 * Texte
 * ------------------------------------------------------------------ */

/** Text zu einer Kennung des Abschnitts [SIGNALMELDUNG]; ohne Uebersetzer der Schluessel selbst. */
function meld_t($id, array $k)
{
    $s = 'SIGNALMELDUNG.' . $id;
    if (isset($k['t']) && is_callable($k['t'])) { return (string) call_user_func($k['t'], $s); }
    return $s;
}

function meld_e($s, array $k = array())
{
    if (isset($k['e']) && is_callable($k['e'])) { return (string) call_user_func($k['e'], $s); }
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------
 * Der Block
 * ------------------------------------------------------------------ */

/** Ein gueltiger Anlassname (wie die Linien ihn fuer die Ansage fuehren). */
function meld_anlass_ok($a)
{
    return is_string($a) && preg_match('/^[a-z0-9_]{1,40}\z/', $a) === 1;
}

/**
 * Die Vorgabe: aus, Haken wie $vorgabe_haken (Anlass => 0|1; fehlt einer, gilt 1 wie bei ansage_regeln_html()),
 * Sperre MELD_SPERRE_VORGABE. $anlaesse: Anlass => Beschriftung (nur die Namen zaehlen).
 */
function meld_vorgaben(array $anlaesse, array $vorgabe_haken = array())
{
    $h = array();
    foreach (array_keys($anlaesse) as $a) {
        $h[(string) $a] = (!array_key_exists($a, $vorgabe_haken) || !empty($vorgabe_haken[$a])) ? 1 : 0;
    }
    return array('ein' => 0, 'haken' => $h, 'sperre_min' => MELD_SPERRE_VORGABE);
}

/** Eine ganze Zahl 0..1440 aus int oder Ziffernfolge, sonst null. */
function meld_sperre_wert($w)
{
    if (is_int($w)) { return ($w >= 0 && $w <= 1440) ? $w : null; }
    if (is_string($w) && preg_match('/^\d{1,4}\z/', $w)) { $i = (int) $w; return $i <= 1440 ? $i : null; }
    return null;
}

/**
 * Den gespeicherten Block pruefen. Rueckgabe: Liste der Beanstandungen (Kennung|wert), leer = gueltig. Fehlende Haken
 * bekannter Anlaesse sind keine Beanstandung (ein neuer Anlass einer spaeteren Fassung, siehe meld_block()).
 */
function meld_block_pruefen($b, array $anlaesse)
{
    if (!is_array($b)) { return array('B_FORM'); }
    $f = array();
    if (!array_key_exists('ein', $b) || !in_array($b['ein'], array(0, 1, '0', '1', true, false), true)) { $f[] = 'B_EIN'; }
    if (!array_key_exists('sperre_min', $b) || meld_sperre_wert($b['sperre_min']) === null) { $f[] = 'B_SPERRE'; }
    if (!array_key_exists('haken', $b) || !is_array($b['haken'])) {
        $f[] = 'B_HAKEN';
    } else {
        foreach ($b['haken'] as $a => $v) {
            if (!in_array($v, array(0, 1, '0', '1', true, false), true)) { $f[] = 'B_HAKEN'; break; }
        }
        foreach (array_keys($b['haken']) as $a) {
            if (!array_key_exists($a, $anlaesse)) { $f[] = 'B_ANLASS|' . $a; }
        }
    }
    foreach (array_keys($b) as $s) {
        if (!in_array($s, array('ein', 'haken', 'sperre_min'), true)) { $f[] = 'B_FORM'; break; }
    }
    return $f;
}

/** Eine Beanstandung (Kennung|wert) als Satz. */
function meld_beanstandung_text($kennung, array $k)
{
    $t = explode('|', (string) $kennung, 2);
    $s = meld_t($t[0], $k);
    return isset($t[1]) ? sprintf($s, $t[1]) : $s;
}

/**
 * Der wirksame Block fuer den Betrieb: array(Block, Beanstandungen).
 *   - nie gespeichert (null): die Vorgabe (aus).
 *   - gueltig: der gespeicherte, fehlende Haken neuer Anlaesse aus der Vorgabe ergaenzt.
 *   - ungueltig: der gespeicherte bleibt in der Datei; fuer den Betrieb gilt er als AUS ('ein' 0), die Beanstandungen
 *     nennt der Reiter Test. Nichts wird still zurechtgebogen.
 */
function meld_block($gespeichert, array $anlaesse, array $vorgabe_haken = array())
{
    $v = meld_vorgaben($anlaesse, $vorgabe_haken);
    if ($gespeichert === null) { return array($v, array()); }
    $f = meld_block_pruefen($gespeichert, $anlaesse);
    if ($f) {
        $v['ein'] = 0;
        return array($v, $f);
    }
    $b = array('ein' => in_array($gespeichert['ein'], array(1, '1', true), true) ? 1 : 0,
               'haken' => array(), 'sperre_min' => meld_sperre_wert($gespeichert['sperre_min']));
    foreach ($v['haken'] as $a => $vor) {
        $b['haken'][$a] = array_key_exists($a, $gespeichert['haken'])
            ? (in_array($gespeichert['haken'][$a], array(1, '1', true), true) ? 1 : 0) : $vor;
    }
    return array($b, array());
}

/** Ist der Anlass in einem wirksamen Block eingeschaltet (Hauptschalter und Haken)? */
function meld_anlass_an(array $b, $anlass)
{
    return !empty($b['ein']) && isset($b['haken'][$anlass]) && !empty($b['haken'][$anlass]);
}

/** Irgendein Anlass an? (fuer eine Linie, die vor dem Legen fragt, ob ueberhaupt jemand zuhoert) */
function meld_irgendein_an(array $b)
{
    if (empty($b['ein']) || empty($b['haken']) || !is_array($b['haken'])) { return false; }
    foreach ($b['haken'] as $v) { if (!empty($v)) { return true; } }
    return false;
}

/**
 * Der Anlass eines Eintrags: 'anlass', sonst das erste Stueck des Schluessels vor '|' oder ':'; beim Schluessel
 * 'wieder|...' das erste Stueck von 'nur_nach' (die Rueckkehr gehoert zum Anlass der Stoerung).
 */
function meld_anlass_von(array $e)
{
    if (isset($e['anlass']) && is_string($e['anlass']) && $e['anlass'] !== '') { return $e['anlass']; }
    $s = isset($e['schluessel']) && is_string($e['schluessel']) ? $e['schluessel'] : '';
    $erst = (string) preg_replace('/[|:].*\z/s', '', $s);
    if ($erst === 'wieder' && isset($e['nur_nach']) && is_string($e['nur_nach'])) {
        $erst = (string) preg_replace('/[|:].*\z/s', '', $e['nur_nach']);
    }
    return $erst;
}

/* ------------------------------------------------------------------
 * Formular
 * ------------------------------------------------------------------ */

/** Die Feldnamen des Blocks (fuer Einmalmeldung und X-2-Listen der Linie). */
function meld_feldnamen(array $anlaesse)
{
    $f = array('meld_da', 'meld_ein', 'meld_sperre_min');
    foreach (array_keys($anlaesse) as $a) { $f[] = 'meld_anlass_' . $a; }
    return $f;
}

/**
 * Den Block aus dem Formular lesen. Fehlt 'meld_da', trug das Formular den Block nicht: der alte bleibt. Eine
 * ungueltige Sperre wird beanstandet ($mangel: array('kennung', 'text'); $bean: Feldnamen) und behaelt den alten Wert.
 * $alt: der gespeicherte Block (oder null). Rueckgabe: der neue Block (immer gueltig).
 */
function meld_formular_lesen(array $post, $alt, array $anlaesse, array &$mangel, array &$bean, array $k = array(), array $vorgabe_haken = array())
{
    list($b) = meld_block($alt, $anlaesse, $vorgabe_haken);
    if (empty($post['meld_da'])) {
        return is_array($alt) ? $alt : $b;      // Dateiwert behalten (Regel "Lade-Beanstandungen")
    }
    $b['ein'] = !empty($post['meld_ein']) ? 1 : 0;
    foreach (array_keys($anlaesse) as $a) { $b['haken'][$a] = !empty($post['meld_anlass_' . $a]) ? 1 : 0; }
    if (isset($post['meld_sperre_min'])) {
        $w = is_string($post['meld_sperre_min']) ? trim($post['meld_sperre_min']) : null;
        $s = meld_sperre_wert($w);
        if ($s === null) {
            $mangel[] = array('kennung' => 'M_SPERRE', 'text' => meld_t('M_SPERRE', $k));
            $bean[] = 'meld_sperre_min';
        } else {
            $b['sperre_min'] = $s;
        }
    }
    return $b;
}

/**
 * Den Block zeichnen. $b: der wirksame Block (meld_block()). $anlaesse: Anlass => Beschriftung.
 * $h: wie bei ansage_regeln_html(): 'w' (Wert nach Beanstandung), 'm' (Markierung), 'c' (Haken nach Beanstandung).
 */
function meld_formular_html(array $b, array $anlaesse, array $h = array(), array $k = array())
{
    $w = isset($h['w']) && is_callable($h['w']) ? $h['w'] : function ($name, $wert) { return $wert; };
    $m = isset($h['m']) && is_callable($h['m']) ? $h['m'] : function ($name) { return ''; };
    $c = isset($h['c']) && is_callable($h['c']) ? $h['c'] : function ($name, $wert) { return (bool) $wert; };
    $ordner = meld_ordner($k);
    $haken = function ($name, $an, $text) use ($c, $m, $k) {
        return '    <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;"><input data-role="none" type="checkbox" name="'
             . meld_e($name, $k) . '" value="1"' . (call_user_func($c, $name, $an) ? ' checked' : '') . call_user_func($m, $name) . '> '
             . meld_e($text, $k) . '</label>';
    };
    $o = array();
    $o[] = '<div class="sm-feld" id="meldung_block">';
    $o[] = '    <input data-role="none" type="hidden" name="meld_da" value="1">';
    $o[] = $haken('meld_ein', !empty($b['ein']), meld_t('L_EIN', $k));
    $o[] = '    <div class="sm-hilfe">' . meld_e(sprintf(meld_t('HINWEIS', $k), MELD_WURZEL . '/' . ($ordner !== '' ? $ordner : '<ordner>'),
                                                    $ordner !== '' ? $ordner : '?'), $k) . '</div>';
    $o[] = '</div>';
    if ($anlaesse) {
        $o[] = '<div class="sm-feld" id="meldung_anlaesse">';
        $o[] = '    <label>' . meld_e(meld_t('L_ANLAESSE', $k), $k) . '</label>';
        foreach ($anlaesse as $a => $text) {
            $o[] = $haken('meld_anlass_' . $a, !empty($b['haken'][$a]), (string) $text) . '<br>';
        }
        $o[] = '    <div class="sm-hilfe">' . meld_e(meld_t('ANLAESSE_HINWEIS', $k), $k) . '</div>';
        $o[] = '</div>';
    }
    $o[] = '<div class="sm-feld">';
    $o[] = '    <label for="meld_sperre_min">' . meld_e(meld_t('L_SPERRE', $k), $k) . '</label>';
    $o[] = '    <input data-role="none" type="number" min="0" max="1440" id="meld_sperre_min" name="meld_sperre_min" value="'
         . meld_e((string) call_user_func($w, 'meld_sperre_min', $b['sperre_min']), $k) . '"' . call_user_func($m, 'meld_sperre_min') . '>';
    $o[] = '    <div class="sm-hilfe">' . meld_e(sprintf(meld_t('SPERRE_HINWEIS', $k), MELD_JE_STUNDE), $k) . '</div>';
    $o[] = '</div>';
    return implode("\n", $o) . "\n";
}

/* ------------------------------------------------------------------
 * Sicherung
 * ------------------------------------------------------------------ */

/**
 * Der Knoten fuer das Sicherungsmodul (sicherung.php): ein Block mit 'ein', 'sperre_min' und den Haken (offen, die
 * Pruefung entscheidet); fehlt der Block in einer aelteren Sicherung, bleibt der geltende. Ungueltig = abgewiesen.
 */
function meld_sicherung_knoten(array $anlaesse, array $k = array())
{
    return array(
        'art' => 'block',
        'schluessel' => array('ein' => array('art' => 'wert'), 'sperre_min' => array('art' => 'wert'), 'haken' => array('art' => 'offen')),
        'fehlt' => 'behalten',
        'pruefen' => function ($wert) use ($anlaesse, $k) {
            $f = meld_block_pruefen($wert, $anlaesse);
            $aus = array();
            foreach ($f as $x) { $aus[] = meld_beanstandung_text($x, $k); }
            return $aus;
        },
    );
}

/* ------------------------------------------------------------------
 * Ordner, Stand, Broker
 * ------------------------------------------------------------------ */

/** Ein gueltiger Plugin-Ordnername fuer das Thema. */
function meld_ordner_ok($o)
{
    return is_string($o) && preg_match('/^[a-z0-9][a-z0-9_-]{0,39}\z/', $o) === 1;
}

/**
 * Der Ordnername der Linie: $k['plugin'], sonst die SDK-Konstante LBPPLUGINDIR, sonst der letzte Teil des Datenordners ($k['ordner'] = data/plugins/<ordner>),
 * sonst der Ordner dieser Datei, wenn sie in einem Plugin-Baum liegt (.../plugins/<ordner>/meldung.php). Immer klein
 * geschrieben, auch wenn der Ordner es nicht ist (Midea2Lox). '' = keiner.
 */
function meld_ordner(array $k)
{
    $klein = function ($o) { return is_string($o) ? strtolower($o) : ''; };
    if (isset($k['plugin']) && meld_ordner_ok($klein($k['plugin']))) { return $klein($k['plugin']); }
    /* Die Konstante des LoxBerry-SDK (Ordnername), wenn die Linie es geladen hat. Gemessen 24.11.2026: MarstekVenus legt
     * ihren Datenordner als data/plugins/<ordner>.verlauf an - daraus allein ergibt sich kein Absender. */
    if (defined('LBPPLUGINDIR') && meld_ordner_ok($klein((string) constant('LBPPLUGINDIR')))) { return $klein((string) constant('LBPPLUGINDIR')); }
    if (isset($k['ordner']) && is_string($k['ordner']) && $k['ordner'] !== '') {
        $o = basename(rtrim(str_replace('\\', '/', $k['ordner']), '/'));
        /* Ein Ordnername traegt nie einen Punkt; MarstekVenus legt ihren Datenordner als <ordner>.verlauf an (gemessen
         * 24.11.2026) - dann gilt der Teil vor dem ersten Punkt. */
        if (strpos($o, '.') !== false) { $o = (string) substr($o, 0, (int) strpos($o, '.')); }
        if (meld_ordner_ok($klein($o)) && basename(dirname(rtrim(str_replace('\\', '/', $k['ordner']), '/'))) === 'plugins') { return $klein($o); }
    }
    $d = str_replace('\\', '/', __DIR__);
    if (basename(dirname($d)) === 'plugins' && meld_ordner_ok($klein(basename($d)))) { return $klein(basename($d)); }
    return '';
}

function meld_thema(array $k)
{
    $o = meld_ordner($k);
    return $o === '' ? '' : MELD_WURZEL . '/' . $o;
}

function meld_jetzt(array $k)
{
    return (isset($k['jetzt']) && is_callable($k['jetzt'])) ? (int) call_user_func($k['jetzt']) : time();
}

/** Den Stand unter einer Sperre aendern: $f($stand) -> array(neuer Stand|null, Ergebnis). null = nicht schreibbar. */
function meld_stand_aendern($f, array $k)
{
    $d = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($d === '' || !is_dir($d)) { return null; }
    $h = meld_auf($d . '/meldung_stand.json');
    if ($h === null) { return null; }
    $s = json_decode((string) stream_get_contents($h), true);
    $s = is_array($s) ? $s : array();
    list($neu, $erg) = call_user_func($f, $s);
    $ok = $neu === null || meld_fuellen($h, $neu);
    fclose($h);
    return $ok ? array($erg) : null;
}

/** Das letzte Ergebnis merken (Zeit, Lage, Grund, Zahl der Anlaesse; nie der Text). */
function meld_letzte_merken(array $q, $anzahl, array $k, $test = false)
{
    $d = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($d === '' || !is_dir($d)) { return false; }
    $js = json_encode(array('zeit' => meld_jetzt($k), 'lage' => (string) $q['lage'], 'grund' => (string) $q['grund'],
                            'anzahl' => (int) $anzahl, 'test' => $test ? 1 : 0));
    return meld_merker_schreiben($d . '/meldung_letzte.json', $js, 0600) !== '';
}

function meld_letzte(array $k)
{
    $d = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    $j = $d === '' ? null : json_decode(meld_merker_lesen($d . '/meldung_letzte.json'), true);
    return (is_array($j) && isset($j['zeit'], $j['lage'])) ? $j : null;
}

/**
 * Benachrichtigung des LoxBerry ablegen, $felder wie bei notify_ext(). Die reicht sie per HTTP an den Webserver weiter und
 * verschweigt, wenn er sie nicht annimmt. Mit $ordner (Datenordner der Linie) wartet sie dann in glocke_warte.json, und
 * meld_glocke(null, $ordner, <Pfad von loxberry_log.php>) im regelmaessigen Lauf versucht es wieder; ohne $ordner bleibt das
 * dem Rufer. Rueckgabe: abgelegt oder vorgemerkt. Blieb nur die Antwort aus, gilt sie als abgelegt. Dauer: hoechstens 16 Sekunden.
 */
function meld_glocke($felder, $ordner = '', $sdk = '', $ablegen = 'notify_ext')
{
    $l = array();
    $um = function ($f) use (&$l, $ordner) {     // die Liste lesen, aendern, schreiben; gesperrt ist sie nur dabei, nie waehrend des Versands
        if ($ordner === '') { $l = $f($l); return true; }
        $h = @fopen($ordner, 'r');
        if ($h !== false) { flock($h, LOCK_EX); }
        $vor = json_decode(meld_merker_lesen($ordner . '/glocke_warte.json'), true);
        $vor = is_array($vor) ? array_values(array_filter($vor, 'is_array')) : array();
        $l = array_slice($f($vor), -20);
        $ok = $l === $vor || meld_merker_schreiben($ordner . '/glocke_warte.json', $l ? json_encode($l, JSON_INVALID_UTF8_SUBSTITUTE) : '', 0600) !== '';
        if ($h !== false) { fclose($h); }
        return $ok;
    };
    $ok = $um(function ($l) use ($felder) { return $felder === null ? $l : array_merge($l, array($felder)); });
    if (!$ok) { return meld_glocke($felder, '', $sdk, $ablegen); }
    if ($l && !is_callable($ablegen) && $sdk !== '' && is_file($sdk)) { require_once $sdk; }
    $fremd = !isset($GLOBALS['lbpplugindir']);     // ohne diese Variable gilt sie als Meldung des Systems, nicht des Plugins
    $frist = ini_set('default_socket_timeout', '8');     // die Rufer brechen nach 20 bis 60 Sekunden ab
    $bis = microtime(true) + 8;
    $weg = true;
    while ($weg && $l && is_callable($ablegen) && microtime(true) < $bis) {
        $e = null;     // erst aus der Liste, dann hinaus: ein Abbruch verdoppelt nichts
        if (!$um(function ($l) use (&$e) { $e = array_shift($l); return $l; }) || $e === null) { break; }
        if ($fremd && isset($e['PACKAGE'])) { $GLOBALS['lbpplugindir'] = $e['PACKAGE']; }
        error_clear_last();
        try {
            @call_user_func($ablegen, $e);
            $f = error_get_last();
            $weg = $f === null || strpos($f['message'], 'ajax-notification-handler') === false || preg_match('/HTTP request failed!\s*\z/', $f['message']) === 1;
        } catch (Throwable $x) {     // etwa eine unlesbare general.json
            $weg = false;
        }
        if (!$weg) { $ok = $um(function ($l) use ($e) { return array_merge(array($e), $l); }); }
    }
    if ($frist !== false) { ini_set('default_socket_timeout', $frist); }
    if ($fremd) { unset($GLOBALS['lbpplugindir']); }
    return $ordner === '' ? !$l : $ok;
}

/** Sieht der Text wie ein Zugangsdatum aus? Dann wird er nicht gesendet. */
function meld_text_geheim($text)
{
    return preg_match('/(token|passwor[dt]|kennwort|passwd|secret|apikey|api_key)\s*[=:]\s*\S|gh[p]_[A-Za-z0-9]{8}|github_[p]at_|x-access-tok[e]n/i',
                      (string) $text) === 1;
}

/** Text auf hoechstens $n Zeichen kuerzen (UTF-8, ohne mbstring). */
function meld_kuerzen($s, $n)
{
    if (preg_match('//u', (string) $s) !== 1) { $s = htmlspecialchars_decode(htmlspecialchars((string) $s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_NOQUOTES); }
    preg_match_all('/./us', (string) $s, $m);
    if (count($m[0]) <= $n) { return (string) $s; }
    return implode('', array_slice($m[0], 0, max(0, $n - 1))) . '…';
}

/** Die Broker-Anmeldung aus general.json: array(host, port, user, pass) oder null. Nie ausgegeben. */
function meld_broker(array $k)
{
    if (isset($k['broker']) && is_array($k['broker'])) { return $k['broker']; }
    $home = (isset($k['home']) && is_string($k['home']) && $k['home'] !== '') ? $k['home']
          : (getenv('LBHOMEDIR') ? (string) getenv('LBHOMEDIR') : '/opt/loxberry');
    $f = rtrim($home, '/') . '/config/system/general.json';
    $g = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $m = (is_array($g) && isset($g['Mqtt']) && is_array($g['Mqtt'])) ? $g['Mqtt'] : null;
    if ($m === null || !isset($m['Brokerhost']) || !is_string($m['Brokerhost']) || $m['Brokerhost'] === '') { return null; }
    return array($m['Brokerhost'], isset($m['Brokerport']) ? (int) $m['Brokerport'] : 1883,
                 isset($m['Brokeruser']) ? (string) $m['Brokeruser'] : '', isset($m['Brokerpass']) ? (string) $m['Brokerpass'] : '');
}

function meld_mqtt_bauen($kopf, $rumpf)
{
    $n = strlen($rumpf);
    $l = '';
    do {
        $b = $n % 128;
        $n = (int) ($n / 128);
        $l .= chr($n > 0 ? $b | 128 : $b);
    } while ($n > 0);
    return chr($kopf) . $l . $rumpf;
}

/** Ein Paket aus dem Puffer: array(Kopfbyte, Rumpf, Rest) oder null. */
function meld_mqtt_paket($p)
{
    $n = strlen($p);
    if ($n < 2) { return null; }
    $len = 0;
    $mal = 1;
    $i = 1;
    do {
        if ($i >= $n || $i > 4) { return null; }
        $b = ord($p[$i]);
        $len += ($b & 127) * $mal;
        $mal *= 128;
        $i++;
    } while ($b & 128);
    if ($n < $i + $len) { return null; }
    return array(ord($p[0]), (string) substr($p, $i, $len), (string) substr($p, $i + $len));
}

/**
 * Eine Nachricht senden und die Quittung lesen (MQTT 3.1.1, QoS 0, saubere Sitzung): anmelden, die Quittung abonnieren,
 * nicht retained veroeffentlichen, bis $frist Sekunden auf eine NICHT retained Quittung warten, abmelden. Kein
 * mosquitto_pub: das Kennwort stuende sonst in der Prozessliste. $k['senden'] ersetzt den Weg in den Proben
 * (function ($thema, $nutzlast) -> Quittung|null|false; false = kein Broker).
 * Rueckgabe array('lage' => angenommen|abgelehnt|keine|kein_broker, 'grund' => Text hinter "abgelehnt: ").
 */
function meld_mqtt_senden($thema, $nutzlast, array $k, $frist = MELD_QUITTUNG_FRIST)
{
    $aus = array('lage' => 'kein_broker', 'grund' => '');
    if (isset($k['senden']) && is_callable($k['senden'])) {
        $q = call_user_func($k['senden'], $thema, $nutzlast);
    } else {
        $q = false;
        $b = meld_broker($k);
        if ($b !== null) { $q = meld_mqtt_sitzung($b, $thema, $nutzlast, $frist); }
    }
    if ($q === false) { return $aus; }
    if ($q === null) { $aus['lage'] = 'keine'; return $aus; }
    $q = trim((string) preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $q));
    if ($q === 'angenommen') { $aus['lage'] = 'angenommen'; return $aus; }
    $aus['lage'] = 'abgelehnt';
    $aus['grund'] = meld_kuerzen(trim((string) preg_replace('/^abgelehnt:\s*/', '', $q)), 120);
    return $aus;
}

/** Die Sitzung selbst: Quittung (string), null (keine), false (kein Broker / Anmeldung abgelehnt). */
function meld_mqtt_sitzung(array $b, $thema, $nutzlast, $frist)
{
    list($host, $port, $user, $pass) = $b;
    $s16 = function ($x) { return pack('n', strlen($x)) . $x; };
    $q_thema = $thema . '/quittung';
    $bis = microtime(true) + max(2, (int) $frist + 2);
    set_error_handler(function () { return true; });
    $h = stream_socket_client('tcp://' . (strpos($host, ':') !== false ? '[' . $host . ']' : $host) . ':' . (int) $port, $en, $es, 3,
                              STREAM_CLIENT_CONNECT);
    restore_error_handler();
    if ($h === false) { return false; }
    stream_set_blocking($h, false);
    $senden = function ($d) use ($h, $bis) {
        while ($d !== '') {
            set_error_handler(function () { return true; });
            $n = fwrite($h, $d);
            restore_error_handler();
            if ($n === false || microtime(true) > $bis) { return false; }
            $d = (string) substr($d, (int) $n);
        }
        return true;
    };
    $flaggen = 2 | ($user !== '' ? 128 : 0) | ($pass !== '' ? 64 : 0);
    $rumpf = $s16('MQTT') . chr(4) . chr($flaggen) . pack('n', 30) . $s16('meldung-' . getmypid() . '-' . mt_rand(1000, 9999))
           . ($user !== '' ? $s16($user) : '') . ($pass !== '' ? $s16($pass) : '');
    $erg = false;
    $puffer = '';
    $angemeldet = false;
    $gesendet = false;
    $warte_bis = 0.0;
    if ($senden(meld_mqtt_bauen(0x10, $rumpf))) {
        while (microtime(true) < ($warte_bis > 0 ? $warte_bis : $bis)) {
            $r = array($h);
            $w = null;
            $x = null;
            set_error_handler(function () { return true; });
            $c = stream_select($r, $w, $x, 0, 50000);
            $teil = ($c > 0) ? fread($h, 4096) : '';
            restore_error_handler();
            if ($c > 0 && ($teil === false || $teil === '') && feof($h)) { break; }
            $puffer .= (string) $teil;
            if (strlen($puffer) > 65536) { break; }
            while (($p = meld_mqtt_paket($puffer)) !== null) {
                $puffer = $p[2];
                $art = $p[0] >> 4;
                if ($art === 2 && !$angemeldet) {
                    if (strlen($p[1]) < 2 || ord($p[1][1]) !== 0) { $bis = 0.0; break; }      // Anmeldung abgelehnt
                    $angemeldet = true;
                    if (!$senden(meld_mqtt_bauen(0x82, pack('n', 1) . $s16($q_thema) . chr(0)))) { $bis = 0.0; break; }
                } elseif ($art === 9 && !$gesendet) {
                    if (!$senden(meld_mqtt_bauen(0x30, $s16($thema) . $nutzlast))) { $bis = 0.0; break; }
                    $gesendet = true;
                    $erg = null;
                    $warte_bis = microtime(true) + max(1, (int) $frist);
                } elseif ($art === 3 && $gesendet) {
                    $retain = ($p[0] & 1) === 1;
                    $qos = ($p[0] >> 1) & 3;
                    $r2 = $p[1];
                    if (strlen($r2) < 2) { continue; }
                    $l = (ord($r2[0]) << 8) | ord($r2[1]);
                    $t = (string) substr($r2, 2, $l);
                    $pl = (string) substr($r2, 2 + $l + ($qos > 0 ? 2 : 0));
                    if ($t === $q_thema && !$retain) { $erg = $pl; $warte_bis = microtime(true) - 1; break; }
                }
            }
            if ($bis === 0.0) { break; }
        }
        set_error_handler(function () { return true; });
        fwrite($h, meld_mqtt_bauen(0xE0, ''));
        restore_error_handler();
    }
    fclose($h);
    return $angemeldet ? $erg : false;
}

/* ------------------------------------------------------------------
 * Senden nach den Regeln
 * ------------------------------------------------------------------ */

/**
 * Die Eintraege einer Linie melden. $eintraege wie bei ansage_regel_sprechen(); ein Eintrag mit 'meldung' => false
 * wird uebergangen. $b: der wirksame Block (meld_block()). $k: 'ordner' (Datenordner), 't', wahlfrei 'plugin',
 * 'name' (Anzeigename der Linie fuer die Testmeldung), 'jetzt', 'senden', 'broker', 'home'.
 * Rueckgabe: 'regel' ('' = gesendet, AUS, ORDNER, KEIN_TEXT, ANLASS (alle durch Haken/Sperre zurueckgehalten),
 * BREMSE, STAND), 'einzeln' (Schluessel => '' oder Grund: HAKEN, SPERRE, NUR_NACH, GEHEIM, BREMSE), 'q' (Quittung oder
 * null), 'anlaesse' (gesendete Anlaesse). Nie der Text.
 */
function meld_regel_senden(array $eintraege, array $b, array $k)
{
    $aus = array('regel' => '', 'einzeln' => array(), 'q' => null, 'anlaesse' => array());
    if (empty($b['ein'])) { $aus['regel'] = 'AUS'; return $aus; }
    $thema = meld_thema($k);
    if ($thema === '') { $aus['regel'] = 'ORDNER'; return $aus; }
    $gueltig = array();
    foreach (function_exists('meld_ueberholt') ? meld_ueberholt($eintraege) : $eintraege as $e) {
        if (!is_array($e) || !isset($e['schluessel'], $e['text']) || !is_string($e['schluessel']) || !is_string($e['text'])) { continue; }
        if (array_key_exists('meldung', $e) && $e['meldung'] === false) { continue; }
        if (isset($e['weg']) && strpos((string) $e['weg'], 'm') === false) { continue; }
        if (trim($e['text']) === '') { continue; }
        $a = meld_anlass_von($e);
        if (!meld_anlass_an($b, $a)) { $aus['einzeln'][$e['schluessel']] = 'HAKEN'; continue; }
        if (meld_text_geheim($e['text'])) { $aus['einzeln'][$e['schluessel']] = 'GEHEIM'; continue; }
        $e['anlass'] = $a;
        $gueltig[] = $e;
    }
    if (!$gueltig) {
        $aus['regel'] = $aus['einzeln'] ? 'ANLASS' : 'KEIN_TEXT';
        return $aus;
    }
    $jetzt = meld_jetzt($k);
    $sperre = isset($b['sperre_min']) ? (int) $b['sperre_min'] : MELD_SPERRE_VORGABE;
    $erg = meld_stand_aendern(function ($st) use ($gueltig, $jetzt, $sperre) {
        foreach (array('z', 'g', 'b') as $f) { if (!isset($st[$f]) || !is_array($st[$f])) { $st[$f] = array(); } }
        $st['r'] = isset($st['r']) ? max(0, (int) $st['r']) : 0;
        $st['b'] = array_values(array_filter($st['b'], function ($t) use ($jetzt) { return is_int($t) && $jetzt - $t < 3600 && $t <= $jetzt; }));
        $einzeln = array();
        $wahl = array();
        $beginn = array();
        foreach ($gueltig as $e) {
            $s = $e['schluessel'];
            $sp = (isset($e['sperre_min']) && is_int($e['sperre_min']) && $e['sperre_min'] >= 0) ? $e['sperre_min'] : $sperre;
            if (isset($e['sperre_max'])) { $sp = min($sp, (int) $e['sperre_max']); }
            if (isset($e['nur_nach']) && is_string($e['nur_nach']) && empty($st['g'][$e['nur_nach']])) { $einzeln[$s] = 'NUR_NACH'; continue; }
            // Eine Entwarnung folgt nur auf eine gesendete Stoerung, deren Sperre gilt schon; eine zurueckgestellte Uhr sperrt nicht.
            if ($sp > 0 && !isset($e['nur_nach']) && isset($st['z'][$s]) && is_int($st['z'][$s]) && $jetzt >= $st['z'][$s] && $jetzt - $st['z'][$s] < $sp * 60) { $einzeln[$s] = 'SPERRE'; continue; }
            $einzeln[$s] = '';
            $wahl[] = $e;
        }
        if (!$wahl) { return array(null, array($einzeln, array(), false, 0, false)); }
        if (count($st['b']) >= MELD_JE_STUNDE) {
            foreach ($wahl as $e) { $einzeln[$e['schluessel']] = 'BREMSE'; }
            $st['r'] += count($wahl);
            return array($st, array($einzeln, array(), false, 0, true));
        }
        $dringend = false;
        $texte = array();
        foreach ($wahl as $e) {
            $st['z'][$e['schluessel']] = $jetzt;
            $st['g'][$e['schluessel']] = 1;
            if (isset($st['s'][$e['schluessel']])) { $beginn[$e['schluessel']] = $st['s'][$e['schluessel']]; unset($st['s'][$e['schluessel']]); }
            if (isset($st['w'][$e['schluessel']])) { unset($st['w'][$e['schluessel']], $st['o'][$e['schluessel']]); }     // wieder gestoert: die alte Entwarnung entfaellt
            if (isset($e['nur_nach']) && is_string($e['nur_nach'])) { unset($st['g'][$e['nur_nach']]); }
            if (!empty($e['dringend'])) { $dringend = true; }
            $texte[] = $e;
        }
        $zurueck = $st['r'];
        $st['r'] = 0;
        $st['b'][] = $jetzt;
        foreach ($st['z'] as $s => $t) { if (!is_int($t) || $jetzt - $t > 86400 * 2) { unset($st['z'][$s]); } }
        if (empty($st['s'])) { unset($st['s']); }
        return array($st, array($einzeln, $texte, $dringend, $zurueck, false, $beginn));
    }, $k);
    if ($erg === null) {
        foreach ($gueltig as $e) { $aus['einzeln'][$e['schluessel']] = 'STAND'; }
        $aus['regel'] = 'STAND';
        return $aus;
    }
    list($einzeln, $texte, $dringend, $zurueck, $gebremst) = $erg[0];
    $aus['einzeln'] = $einzeln + $aus['einzeln'];
    if ($gebremst) { $aus['regel'] = 'BREMSE'; return $aus; }
    if (!$texte) { $aus['regel'] = 'ANLASS'; return $aus; }
    $zeilen = array();
    $anl = array();
    foreach ($texte as $e) { $zeilen[] = trim($e['text']); $anl[$e['anlass']] = true; }
    if ($zurueck > 0) { $zeilen[] = sprintf(meld_t('SAMMEL', $k), $zurueck, MELD_JE_STUNDE); }
    $text = meld_kuerzen(implode("\n", $zeilen), MELD_TEXT_MAX);
    $aus['anlaesse'] = array_keys($anl);
    $nutzlast = json_encode(array('text' => $text, 'dringend' => $dringend ? 1 : 0, 'anlass' => implode(',', $aus['anlaesse']),
                                  'zeit' => $jetzt), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $aus['q'] = meld_mqtt_senden($thema, (string) $nutzlast, $k);
    meld_letzte_merken($aus['q'], count($aus['anlaesse']), $k);
    if ($aus['q']['lage'] === 'kein_broker') {
        $beginn = $erg[0][5];
        meld_stand_aendern(function ($st) use ($texte, $jetzt, $thema, $beginn) {
            $w = array();
            foreach ($texte as $e) {
                $s = $e['schluessel'];
                if (isset($e['nur_nach'])) { $w[(string) $e['nur_nach']] = array($thema, trim($e['text']), $e['anlass'], $jetzt); continue; }
                if (!isset($st['z'][$s]) || $st['z'][$s] !== $jetzt) { continue; }
                unset($st['z'][$s], $st['g'][$s]);
                if (isset($beginn[$s])) { $st['s'][$s] = $beginn[$s]; }
                $st['o'][$s] = isset($st['o'][$s]) && strpos($st['o'][$s], 'a') !== false ? 'ma' . strrchr($st['o'][$s], '@') : 'm@' . $jetzt;
            }
            array_pop($st['b']);     // und zaehlt nicht auf die Bremse
            return array(meld_entwarnung_merken($st, $w, $jetzt), null);
        }, $k);
    }
    return $aus;
}

/** Fuers Protokoll der Linie: eine Zeile ohne Text. */
function meld_regel_kurz(array $a)
{
    if ($a['regel'] !== '') {
        $z = array();
        foreach ($a['einzeln'] as $s => $g) { if ($g !== '') { $z[] = $g; } }
        return 'SignalBot: ' . $a['regel'] . ($z ? ' (' . implode(', ', array_unique($z)) . ')' : '');
    }
    $q = is_array($a['q']) ? $a['q'] : array('lage' => '?', 'grund' => '');
    return 'SignalBot: ' . implode(',', $a['anlaesse']) . ' -> ' . $q['lage'] . ($q['grund'] !== '' ? ': ' . $q['grund'] : '');
}

/**
 * Die Testmeldung des Reiters Test: geht an Haken, Sperre und Bremse vorbei (auch bei ausgeschaltetem Hauptschalter),
 * sonst derselbe Weg. Rueckgabe array(ok, Satz).
 */
function meld_testmeldung(array $k)
{
    $thema = meld_thema($k);
    if ($thema === '') { return array(false, meld_t('A_ORDNER', $k)); }
    $name = (isset($k['name']) && is_string($k['name']) && $k['name'] !== '') ? $k['name'] : meld_ordner($k);
    $text = sprintf(meld_t('TESTTEXT', $k), $name);
    $nutzlast = json_encode(array('text' => $text, 'dringend' => 0, 'anlass' => 'test', 'zeit' => meld_jetzt($k)),
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $q = meld_mqtt_senden($thema, (string) $nutzlast, $k);
    meld_letzte_merken($q, 0, $k, true);
    if ($q['lage'] === 'angenommen') { return array(true, meld_t('T_OK', $k)); }
    return array(false, sprintf(meld_t('T_NEIN', $k), meld_lage_text($q, meld_jetzt($k), $k)));
}

/** Eine Lage als Satz (fuer Test und Pruefzeile). */
function meld_lage_text(array $q, $zeit, array $k)
{
    $wann = date('d.m.Y H:i', (int) $zeit);
    switch ($q['lage']) {
        case 'angenommen': return sprintf(meld_t('A_ANGENOMMEN', $k), $wann);
        case 'abgelehnt':  return sprintf(meld_t('A_ABGELEHNT', $k), $wann, $q['grund']);
        case 'keine':      return sprintf(meld_t('A_KEINE', $k), $wann, MELD_QUITTUNG_FRIST, meld_ordner($k));
        default:           return sprintf(meld_t('A_BROKER', $k), $wann);
    }
}

/**
 * Die Zeile im Reiter Test: array(Stand, Satz) mit Stand 1 (in Ordnung), 0 (Fehler), -1 (Hinweis/grau).
 * $bean: die Beanstandungen aus meld_block(). Fragt nichts am Netz (der Knopf "Testmeldung senden" tut das).
 */
function meld_pruefzeile(array $b, array $bean, array $k)
{
    if ($bean) {
        $t = array();
        foreach ($bean as $x) { $t[] = meld_beanstandung_text($x, $k); }
        return array(0, sprintf(meld_t('A_BLOCK', $k), implode('; ', $t)));
    }
    if (empty($b['ein'])) { return array(-1, meld_t('A_AUS', $k)); }
    if (meld_ordner($k) === '') { return array(0, meld_t('A_ORDNER', $k)); }
    $l = meld_letzte($k);
    if ($l === null) { return array(-1, meld_t('A_NOCH_NICHT', $k)); }
    return array($l['lage'] === 'angenommen' ? 1 : 0,
                 meld_lage_text(array('lage' => (string) $l['lage'], 'grund' => isset($l['grund']) ? (string) $l['grund'] : ''), (int) $l['zeit'], $k));
}

/* ------------------------------------------------------------------
 * Selbsttest (php meldung.php --selbsttest)
 * ------------------------------------------------------------------ */

function meld_selbsttest()
{
    $n = 0;
    $fehl = array();
    $pruef = function ($name, $ist, $soll) use (&$n, &$fehl) {
        $n++;
        if ($ist !== $soll) { $fehl[] = $name . ': ist ' . var_export($ist, true) . ', soll ' . var_export($soll, true); }
    };
    $dir = sys_get_temp_dir() . '/meld_st_' . getmypid() . '_' . mt_rand(1000, 9999);
    $daten = $dir . '/data/plugins/probe_ordner';
    @mkdir($daten, 0700, true);
    $uhr = 1800000000;
    $gesendet = array();
    $antwort = 'angenommen';
    $k = array('ordner' => $daten, 'jetzt' => function () use (&$uhr) { return $uhr; },
               'senden' => function ($t, $p) use (&$gesendet, &$antwort) { $gesendet[] = array($t, $p); return $antwort; });
    $an = array('ausfall' => 'Ausfall', 'alarm' => 'Alarm');
    // Vorgaben und Block
    $v = meld_vorgaben($an, array('alarm' => 0));
    $pruef('vorgabe aus', $v['ein'], 0);
    $pruef('vorgabe haken wie ansage', $v['haken'], array('ausfall' => 1, 'alarm' => 0));
    $pruef('vorgabe sperre', $v['sperre_min'], 60);
    list($b, $f) = meld_block(null, $an);
    $pruef('nie gespeichert', array($b['ein'], $f), array(0, array()));
    list($b, $f) = meld_block(array('ein' => 1, 'haken' => array('ausfall' => 1), 'sperre_min' => 30), $an, array('alarm' => 0));
    $pruef('neuer anlass aus vorgabe', $b['haken'], array('ausfall' => 1, 'alarm' => 0));
    $pruef('gueltig ein', array($b['ein'], $b['sperre_min'], $f), array(1, 30, array()));
    list($b, $f) = meld_block(array('ein' => 1, 'haken' => array('fremd' => 1), 'sperre_min' => 30), $an);
    $pruef('fremder anlass beanstandet', array($b['ein'], $f), array(0, array('B_ANLASS|fremd')));
    list($b, $f) = meld_block(array('ein' => 2, 'haken' => array(), 'sperre_min' => 'x'), $an);
    $pruef('ungueltig gilt aus', array($b['ein'], $f), array(0, array('B_EIN', 'B_SPERRE')));
    list($b, $f) = meld_block('kaputt', $an);
    $pruef('kein block', $f, array('B_FORM'));
    list($b, $f) = meld_block(array('ein' => 1, 'haken' => array(), 'sperre_min' => 5, 'x' => 1), $an);
    $pruef('fremder schluessel', $f, array('B_FORM'));
    $pruef('sperre 1441', meld_sperre_wert(1441), null);
    $pruef('sperre "0"', meld_sperre_wert('0'), 0);
    $pruef('sperre -1', meld_sperre_wert(-1), null);
    // Anlass eines Eintrags
    $pruef('anlass erstes stueck', meld_anlass_von(array('schluessel' => 'alarm|3|trocken')), 'alarm');
    $pruef('anlass doppelpunkt', meld_anlass_von(array('schluessel' => 'ladeziel:1')), 'ladeziel');
    $pruef('anlass wieder', meld_anlass_von(array('schluessel' => 'wieder|ausfall|ab', 'nur_nach' => 'ausfall|ab')), 'ausfall');
    $pruef('anlass ausdruecklich', meld_anlass_von(array('schluessel' => 'x', 'anlass' => 'alarm')), 'alarm');
    // Ordner
    $pruef('ordner aus datenordner', meld_ordner(array('ordner' => '/opt/loxberry/data/plugins/chromecast-4lox-ng')), 'chromecast-4lox-ng');
    $pruef('ordner ohne plugins', meld_ordner(array('ordner' => '/tmp/abc')), '');
    $pruef('ordner mit zusatz', meld_ordner(array('ordner' => '/opt/loxberry/data/plugins/marstekvenus.verlauf')), 'marstekvenus');
    $pruef('ordner ausdruecklich', meld_ordner(array('plugin' => 'zigbee2mqttng')), 'zigbee2mqttng');
    $pruef('ordner ungueltig', meld_ordner(array('plugin' => 'A B')), '');
    $pruef('ordner gross', array(meld_thema(array('plugin' => 'Midea2Lox')), meld_ordner(array('ordner' => '/opt/loxberry/data/plugins/Midea2Lox'))), array('haus/meldung/midea2lox', 'midea2lox'));
    // Geheimnisse
    $pruef('geheim token', meld_text_geheim('Adresse ?token=abc123'), true);
    $pruef('geheim ghp', meld_text_geheim('gh' . 'p_ABCDEFGH1234'), true);
    $pruef('geheim pat', meld_text_geheim('github' . '_pat_11ABC'), true);
    $pruef('geheim harmlos', meld_text_geheim('Die Pumpe Keller meldet Trockenlauf.'), false);
    // Formular
    $mangel = array(); $bean = array();
    $nb = meld_formular_lesen(array('meld_da' => '1', 'meld_ein' => '1', 'meld_anlass_alarm' => '1', 'meld_sperre_min' => '15'), null, $an, $mangel, $bean);
    $pruef('formular', array($nb, $mangel), array(array('ein' => 1, 'haken' => array('ausfall' => 0, 'alarm' => 1), 'sperre_min' => 15), array()));
    $mangel = array(); $bean = array();
    $nb = meld_formular_lesen(array('meld_da' => '1', 'meld_sperre_min' => '9999'), array('ein' => 1, 'haken' => array('ausfall' => 1, 'alarm' => 1), 'sperre_min' => 20), $an, $mangel, $bean);
    $pruef('formular sperre beanstandet', array($nb['sperre_min'], $bean, count($mangel)), array(20, array('meld_sperre_min'), 1));
    $mangel = array(); $bean = array();
    $alt = array('ein' => 1, 'haken' => array('ausfall' => 1, 'alarm' => 1), 'sperre_min' => 20);
    $pruef('formular ohne block', meld_formular_lesen(array('x' => 1), $alt, $an, $mangel, $bean), $alt);
    $kaputt = array('ein' => 1, 'haken' => array('fremd' => 1), 'sperre_min' => 20);
    $pruef('formular ohne block behaelt ungueltigen dateiwert', meld_formular_lesen(array('x' => 1), $kaputt, $an, $mangel, $bean), $kaputt);
    $h = meld_formular_html(meld_vorgaben($an), $an, array(), array('ordner' => $daten,
        't' => function ($s) { return $s === 'SIGNALMELDUNG.HINWEIS' ? 'Thema %s Ordner %s' : $s; }));
    $pruef('html felder', substr_count($h, 'name="meld_'), 5);
    $pruef('html thema', strpos($h, 'haus/meldung/probe_ordner') !== false, true);
    // Senden
    $bl = array('ein' => 1, 'haken' => array('ausfall' => 1, 'alarm' => 0), 'sperre_min' => 60);
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|a', 'text' => 'Gerät A ist ausgefallen.')), array('ein' => 0) + $bl, $k);
    $pruef('aus sendet nicht', array($r['regel'], count($gesendet)), array('AUS', 0));
    $r = meld_regel_senden(array(array('schluessel' => 'alarm|a', 'text' => 'Alarm.')), $bl, $k);
    $pruef('haken aus', array($r['regel'], $r['einzeln'], count($gesendet)), array('ANLASS', array('alarm|a' => 'HAKEN'), 0));
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|a', 'text' => 'Gerät A ist ausgefallen.', 'dringend' => true),
                                 array('schluessel' => 'ausfall|b', 'text' => 'Gerät B ist ausgefallen.')), $bl, $k);
    $pruef('gesendet', array($r['regel'], $r['q']['lage'], count($gesendet)), array('', 'angenommen', 1));
    $pruef('thema', $gesendet[0][0], 'haus/meldung/probe_ordner');
    $j = json_decode($gesendet[0][1], true);
    $pruef('eine nachricht zwei zeilen', array($j['text'], $j['dringend'], $j['anlass']), array("Gerät A ist ausgefallen.\nGerät B ist ausgefallen.", 1, 'ausfall'));
    $pruef('nie text im ergebnis', strpos(json_encode($r), 'ausgefallen'), false);
    $uhr += 600;
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|a', 'text' => 'Gerät A ist ausgefallen.')), $bl, $k);
    $pruef('sperre', array($r['regel'], $r['einzeln']['ausfall|a'], count($gesendet)), array('ANLASS', 'SPERRE', 1));
    $r = meld_regel_senden(array(array('schluessel' => 'wieder|c', 'text' => 'C wieder da.', 'nur_nach' => 'ausfall|c')), $bl, $k);
    $pruef('nur_nach ohne stoerung', array($r['regel'], $r['einzeln']['wieder|c']), array('ANLASS', 'NUR_NACH'));
    $r = meld_regel_senden(array(array('schluessel' => 'wieder|a', 'text' => 'A wieder da.', 'nur_nach' => 'ausfall|a')), $bl, $k);
    $pruef('wieder nach stoerung', array($r['regel'], count($gesendet)), array('', 2));
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|g', 'text' => 'Zugang token=geheim')), $bl, $k);
    $pruef('geheim verworfen', array($r['regel'], $r['einzeln']['ausfall|g'], count($gesendet)), array('ANLASS', 'GEHEIM', 2));
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|k', 'text' => 'Klingel', 'sperre_min' => 0)), $bl, $k);
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|k', 'text' => 'Klingel', 'sperre_min' => 0)), $bl, $k);
    $pruef('sperre 0 je eintrag', array($r['regel'], count($gesendet)), array('', 4));
    // Bremse: hoechstens MELD_JE_STUNDE je Stunde, dann Sammelzeile
    for ($i = 0; $i < 12; $i++) { meld_regel_senden(array(array('schluessel' => 'ausfall|n' . $i, 'text' => 'N' . $i)), $bl, $k); }
    $pruef('bremse', count($gesendet), MELD_JE_STUNDE);
    $uhr += 3601;
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|z', 'text' => 'Z')), $bl, $k);
    $j = json_decode($gesendet[count($gesendet) - 1][1], true);
    $pruef('sammelzeile', array($r['regel'], substr_count($j['text'], "\n"), strpos($j['text'], 'SIGNALMELDUNG.SAMMEL') !== false),
           array('', 1, true));
    // Quittungen
    $antwort = 'abgelehnt: ABSENDER_NICHT_FREIGEGEBEN';
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|q', 'text' => 'Q')), $bl, $k);
    $pruef('abgelehnt', array($r['q']['lage'], $r['q']['grund']), array('abgelehnt', 'ABSENDER_NICHT_FREIGEGEBEN'));
    $pz = meld_pruefzeile($bl, array(), $k);
    $pruef('pruefzeile abgelehnt rot', $pz[0], 0);
    $antwort = null;
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|r', 'text' => 'R')), $bl, $k);
    $pruef('keine quittung', $r['q']['lage'], 'keine');
    $antwort = false;
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|s', 'text' => 'S')), $bl, $k);
    $pruef('kein broker', $r['q']['lage'], 'kein_broker');
    $antwort = 'angenommen';
    list($ok) = meld_testmeldung($k);
    $pruef('testmeldung', $ok, true);
    $pz = meld_pruefzeile($bl, array(), $k);
    $pruef('pruefzeile angenommen', $pz[0], 1);
    $pruef('pruefzeile aus', meld_pruefzeile(array('ein' => 0) + $bl, array(), $k)[0], -1);
    $pruef('pruefzeile beanstandet', meld_pruefzeile($bl, array('B_EIN'), $k)[0], 0);
    $lj = json_decode((string) file_get_contents($daten . '/meldung_letzte.json'), true);
    $pruef('letzte ohne text', array_keys($lj), array('zeit', 'lage', 'grund', 'anzahl', 'test'));
    $pruef('ohne ordner', meld_regel_senden(array(array('schluessel' => 'ausfall|x', 'text' => 'X')), $bl, array('senden' => $k['senden']))['regel'], 'ORDNER');
    $k2 = $k;
    $k2['ordner'] = $dir . '/data/plugins/fehlt';
    $k2['plugin'] = 'fehlt';
    $pruef('stand nicht schreibbar', meld_regel_senden(array(array('schluessel' => 'ausfall|y', 'text' => 'Y')), $bl, $k2)['regel'], 'STAND');
    // Sicherung
    $kn = meld_sicherung_knoten($an);
    $pruef('sicherung gueltig', call_user_func($kn['pruefen'], $bl), array());
    $pruef('sicherung ungueltig', count(call_user_func($kn['pruefen'], array('ein' => 1))), 2);
    // Flanke: array(Zeit, gestoert, erwartete Tat); dazwischen steht der Stand wie in der Datei der Linie
    $folge = function (array $schritte, $frist, $e = array('z' => 0, 's' => 0, 'g' => 0), $luecke = 600) {
        $aus = array();
        foreach ($schritte as $x) {
            list($e, $tat) = meld_flanke($e, $x[1], $frist, $x[0], $luecke);
            $e = json_decode((string) json_encode($e), true);
            $aus[] = $tat;
        }
        return array($aus, $e);
    };
    $takt = function ($von, $bis, $gest) { $a = array(); for ($t = $von; $t <= $bis; $t += 60) { $a[] = array($t, $gest); } return $a; };
    $pruef('flanke erster lauf gestoert', $folge(array(array(1000, true), array(9000, true), array(9060, false)), 0, null)[0], array('erster_lauf', 'nichts', 'nichts'));
    $pruef('flanke ohne frist', $folge(array(array(1000, true), array(1060, true), array(1120, false)), 0)[0], array('stoerung', 'nichts', 'wieder'));
    $r = $folge($takt(1000, 2800, true), 1800);
    $pruef('flanke nach frist genau einmal', array(array_count_values($r[0]), end($r[0]), $r[1]), array(array('nichts' => 30, 'stoerung' => 1), 'stoerung', array('z' => 1, 's' => 1000, 'g' => 1)));
    $r = $folge(array_merge($takt(1000, 1600, true), array(array(1660, false)), $takt(1720, 3400, true)), 1800);
    $pruef('flanke unterbrochen', array_count_values($r[0]), array('nichts' => count($r[0])));
    $r = $folge(array_merge($takt(1000, 1300, true), $takt(90000, 91740, true)), 1800);
    $pruef('flanke auszeit zaehlt nicht', array_count_values($r[0]), array('nichts' => count($r[0])));
    $pruef('flanke auszeit, dann volle frist', $folge(array_merge($takt(1000, 1300, true), $takt(90000, 91800, true)), 1800)[1]['s'], 90000);
    $pruef('flanke alter stand ohne t', $folge(array(array(50000, true)), 1800, array('z' => 1, 's' => 1000, 'g' => 0)), array(array('nichts'), array('z' => 1, 's' => 50000, 'g' => 0, 't' => 50000)));
    $pruef('flanke uhr zurueck', $folge(array(array(5000, true), array(2000, true), array(2060, true)), 1800)[1]['s'], 2000);
    $r = array();
    foreach (array(8, 90, 3600) as $weg) {
        $schritte = array_merge($takt(100000, 101200, true), $takt(101200 - $weg, 102400 - $weg, true));
        $r[] = array_count_values($folge($schritte, 1800)[0])['stoerung'];
    }
    $pruef('flanke uhr zurueck behaelt die Frist', $r, array(1, 1, 1));
    $pruef('flanke gemeldet uebersteht auszeit', $folge(array(array(90000, true), array(90060, false)), 0, array('z' => 1, 's' => 1000, 'g' => 1))[0], array('nichts', 'wieder'));
    $pruef('flanke langer takt', $folge(array(array(1000, true), array(4600, true)), 1800, array('z' => 0, 's' => 0, 'g' => 0), 10800)[0], array('nichts', 'stoerung'));
    $pruef('flanke frueheste zeit', array(meld_flanke(array('z' => 1, 's' => 1000, 'g' => 0, 't' => 1100), true, 120, 1150, 600, 1100)[1],
           meld_flanke(array('z' => 1, 's' => 1000, 'g' => 0, 't' => 1100), true, 120, 1150)[1], meld_flanke(array('z' => 1, 's' => 1000, 'g' => 0, 't' => 1200), true, 120, 1220, 600, 1100)[1],
           meld_flanke(array('z' => 1, 's' => 1000, 'g' => 0, 't' => 1100), true, 120, 1150, 600, 9999)[1]),
           array('nichts', 'stoerung', 'stoerung', 'stoerung'));
    $pruef('flanke ohne aussage', array(meld_flanke(array('z' => 1, 's' => 1000, 'g' => 1), null, 0, 2000), meld_flanke(null, null, 0, 2000), meld_flanke(array('z' => 0, 's' => 5, 'g' => 0), null, 0, 2000)),
           array(array(array('z' => 0, 's' => 2000, 'g' => 0), 'nichts'), array(array('z' => 0, 's' => 2000, 'g' => 0), 'nichts'), array(array('z' => 0, 's' => 5, 'g' => 0), 'nichts')));
    // Warteliste
    $w = function (array $l) { return implode(' ', array_map(function ($e) { return $e['schluessel'] . (isset($e['text']) ? $e['text'] : ''); }, meld_ueberholt($l))); };
    $st = array('schluessel' => 'aus|a', 'text' => '1');
    $wi = array('schluessel' => 'wieder|aus|a', 'text' => '2', 'nur_nach' => 'aus|a');
    $pruef('warteliste', array($w(array($st, $wi)), $w(array($wi, $st)), $w(array($st, array('text' => '3') + $st)), $w(array($st, $st)), $w(array($st, array('schluessel' => 'aus|b', 'text' => '4'), $wi)),
           $w(array($st + array('weg' => 'm'), $wi + array('weg' => 'a')))), array('wieder|aus|a2', 'aus|a1', 'aus|a1 aus|a3', 'aus|a1', 'aus|b4 wieder|aus|a2', 'aus|a1 wieder|aus|a2'));
    $start = $uhr;
    $e1 = array('schluessel' => 'ausfall|takt', 'text' => 'Weg.');
    $e2 = array('schluessel' => 'wieder|ausfall|takt', 'text' => 'Da.', 'nur_nach' => 'ausfall|takt');
    $folge = array();
    foreach (array(array(0, $e1), array(5, $e2), array(20, $e1), array(61, $e1), array(63, $e2)) as $x) {
        $uhr = $start + $x[0] * 60;
        $r = meld_regel_senden(array($x[1]), $bl, $k);
        $folge[] = $r['einzeln'][$x[1]['schluessel']];
    }
    $uhr = $start + 1800;
    $r = meld_regel_senden(array($e1), $bl, $k);
    $folge[] = $r['einzeln'][$e1['schluessel']];
    $uhr = $start;
    $pruef('entwarnung ohne sperre, uhr zurueck', $folge, array('', '', 'SPERRE', '', '', ''));
    $vor = count($gesendet);
    $r = meld_regel_senden(array(array('schluessel' => 'ausfall|weg', 'text' => 'Weg.'), array('schluessel' => 'wieder|weg', 'text' => 'Wieder da.', 'nur_nach' => 'ausfall|weg')), $bl, $k);
    $pruef('erledigt vor dem senden', array(count($gesendet) - $vor, $r['einzeln']), array(0, array('wieder|weg' => 'NUR_NACH')));
    $pruef('anlauf', array(meld_anlauf(0, 300, 5000, 299), meld_anlauf(0, 300, 5000, 300), meld_anlauf(4800, 300, 5000, 9999), meld_anlauf(4700, 300, 5000, 9999), meld_anlauf(6000, 300, 5000, 9999)),
           array(true, false, true, false, false));
    // MQTT-Paket
    $pk = meld_mqtt_bauen(0x30, str_repeat('a', 300));
    $p = meld_mqtt_paket($pk);
    $pruef('paket lang', array($p[0], strlen($p[1]), $p[2]), array(0x30, 300, ''));
    $pruef('paket halb', meld_mqtt_paket(substr($pk, 0, 10)), null);
    $pruef('kuerzen', array(meld_kuerzen('äöüß', 3), meld_kuerzen("Grün \xfc <&", 99)), array('äö…', "Grün \u{FFFD} <&"));
    $mf = $daten . '/merkerprobe/gemeldet';
    $me = meld_merker_ersatz($mf);
    $ml = array(meld_merker_lesen($mf), meld_merker_schreiben($mf, 'a1'), is_file($me), meld_merker_lesen($mf));
    @mkdir($daten . '/merkerprobe');
    $ml[] = meld_merker_lesen($mf);
    $ml[] = is_file($me);
    $ml[] = is_file($mf);
    $ml[] = meld_merker_schreiben($mf, "a2\n");
    $ml[] = meld_merker_lesen($mf);
    $ml[] = meld_merker_schreiben($mf, '');
    $ml[] = is_file($mf);
    $ml[] = count((array) glob($daten . '/merkerprobe/*'));
    @rmdir($daten . '/merkerprobe');
    $ml[] = meld_merker_schreiben($mf, '');
    $ml[] = is_file($me);
    $pruef('merker mit ersatz', $ml, array('', 'ersatz', true, 'a1', 'a1', false, true, 'daten', 'a2', 'daten', false, 0, 'daten', false));
    $mr = array();
    foreach (array(0600, 0640) as $r) {
        meld_merker_schreiben($mf, 'a1', $r);
        @mkdir($daten . '/merkerprobe');
        meld_merker_lesen($mf);
        clearstatcache();
        $mr[] = is_file($mf) && !is_file($me) ? fileperms($mf) & 0777 : 'fehlt';
        meld_merker_schreiben($mf, 'a1', $r);
        clearstatcache();
        $mr[] = fileperms($mf) & 0777;
        meld_merker_schreiben($mf, '');
        @rmdir($daten . '/merkerprobe');
    }
    file_put_contents($me, '{"alt":1}');
    $mo = array(meld_ort($mf) === $me, file_get_contents($me));
    meld_merker_schreiben($mf, '');
    @unlink($me);
    $mo[] = meld_ort($mf) === $me && is_file($me);
    file_put_contents($me, '{"neu":2}');
    @mkdir($daten . '/merkerprobe');
    $mo[] = meld_ort($mf) === $mf && !is_file($me);
    $mo[] = file_get_contents($mf);
    $mo[] = meld_ort($mf . '2') === $mf . '2' && !is_file($mf . '2');
    meld_merker_schreiben($mf, '');
    @rmdir($daten . '/merkerprobe');
    @mkdir($daten . '/merkerprobe');
    file_put_contents($mf, 'gut');
    file_put_contents($me, '');
    $mo[] = meld_ort($mf) === $mf && !is_file($me);
    $mh = meld_auf($mf);
    $mo[] = array(stream_get_contents($mh), meld_fuellen($mh, array('x' => INF)), rewind($mh), stream_get_contents($mh), meld_fuellen($mh, array(1)));
    fclose($mh);
    $mo[] = file_get_contents($mf);
    meld_merker_schreiben($mf, '');
    @rmdir($daten . '/merkerprobe');
    $pruef('ort einer Arbeitsdatei', $mo, array(true, '{"alt":1}', true, true, '{"neu":2}', true, true, array('gut', false, true, 'gut', true), '[1]'));
    $pruef('merker behaelt die Rechte', array($mr[0], $mr[2]), array($mr[1], $mr[3]));
    // Nachholen: array(Minute, Stand, wird gelegt); Meldung sperrt 60, Ansage 30 Minuten
    $ar = function ($z) use ($daten, $start) { file_put_contents($daten . '/ansage_regeln.json', json_encode(array('z' => array('ausfall|nach' => $start + $z * 60)))); };
    $sperren = function () use ($daten) { return array('m' => 60, 'a' => 30, 'ordner' => $daten); };
    $en = array('schluessel' => 'ausfall|nach', 'text' => 'Weg.');
    $lauf = function (array $schritte, $basis) use (&$uhr, $en, $bl, $k, $daten, $sperren) {
        $aus = array();
        foreach ($schritte as $x) {
            $uhr = $basis + $x[0] * 60;
            $w = meld_nachholen('ausfall|nach', $x[1], $uhr, $daten, $sperren);
            $e = $w !== '' ? $en + array('weg' => $w) : ($x[1] === 2 ? $en : null);
            $r = $e ? meld_regel_senden(array($e), $bl, $k) : null;
            $aus[] = !$e ? '.' : $w . (isset($r['einzeln']['ausfall|nach']) ? '/' . $r['einzeln']['ausfall|nach'] : '-');
        }
        return implode(' ', $aus);
    };
    $basis = $start + 86400 * 5;
    $pruef('nachholen genau einmal', $lauf(array(array(0, 2), array(1, 1), array(5, 0), array(20, 2), array(21, 1), array(59, 1), array(60, 1), array(61, 1), array(200, 1), array(201, 0)), $basis),
           '/ . . /SPERRE . . m/ . . .');
    $basis += 86400 * 5;
    $pruef('nachholen nur solange es anhaelt', $lauf(array(array(0, 2), array(5, 0), array(20, 2), array(30, 0), array(61, 1), array(70, 2), array(71, 1)), $basis), '/ . /SPERRE . . / .');
    $basis += 86400 * 5;
    $ar(($basis - $start) / 60 + 1);
    $pruef('nachholen je weg', $lauf(array(array(0, 2), array(5, 0), array(20, 2), array(30, 1), array(31, 1), array(32, 1), array(60, 1), array(61, 1)), $basis), '/ . /SPERRE . a- . m/ .');
    $ar(-120);
    meld_stand_aendern(function ($st) use ($start) {
        return array(array('o' => array('ausfall|weg' => 'm', 'ausfall|da' => 'm'), 'z' => array('ausfall|da' => $start - 7200, 'ausfall|nach' => $start - 7200)) + $st, null);
    }, array('ordner' => $daten));
    meld_nachholen('ausfall|nach', 1, $start, $daten, $sperren);
    $nst = json_decode((string) file_get_contents($daten . '/meldung_stand.json'), true);
    $pruef('nachholen vergisst Entferntes', isset($nst['o']) ? $nst['o'] : null, array('ausfall|da' => 'm'));
    meld_nachholen('ausfall|da', 0, $start, $daten, $sperren);
    $pruef('nachholen raeumt auf', array(strpos((string) file_get_contents($daten . '/meldung_stand.json'), '"o":'), meld_nachholen('x', 2, $uhr, $daten . '/fehlt', $sperren)), array(false, ''));
    $uhr = $basis + 86400;
    $r = array();
    foreach (array(0, 4, 5) as $m) {
        $uhr = $basis + 86400 + $m * 60;
        $r[] = meld_regel_senden(array(array('schluessel' => 'ausfall|max', 'text' => 'Rauch.', 'sperre_max' => 5)), $bl, $k)['einzeln']['ausfall|max'];
    }
    $nl = function ($s, $stand, $z) use (&$uhr, $daten, $sperren) { $uhr = $z; return meld_nachholen($s, $stand, $z, $daten, $sperren); };
    $ns = function ($s) use ($bl, $k) { return meld_regel_senden(array(array('schluessel' => $s, 'text' => 'Weg.', 'weg' => 'm')), $bl, $k)['q']['lage']; };
    $basis += 86400 * 5;
    $rn = array($nl('ausfall|rand', 2, $basis));
    $uhr += 2;
    $ns('ausfall|rand');
    $rn[] = $nl('ausfall|rand', 2, $basis + 3600);
    $uhr += 2;
    $ns('ausfall|rand');
    foreach (array(3660, 7201, 7300) as $z) { $rn[] = $nl('ausfall|rand', 1, $basis + $z); }
    $pruef('nachholen nicht doppelt', $rn, array('', '', '', '', ''));
    $basis += 86400 * 5;
    foreach (array('b1', 'b2') as $x) { $nl('ausfall|' . $x, 2, $basis); $ns('ausfall|' . $x); }
    foreach (array('b1', 'b2') as $x) { $nl('ausfall|' . $x, 2, $basis + 1200); }
    $pruef('nachholen nach langer Auszeit', array($nl('ausfall|b1', 1, $basis + 300000), $nl('ausfall|b2', 1, $basis + 300000)), array('m', 'm'));
    $basis += 86400 * 5;
    $antwort = false;
    $rn = array($nl('ausfall|br', 2, $basis), $ns('ausfall|br'), $nl('ausfall|br', 1, $basis + 60), $nl('ausfall|br', 1, $basis + 300));
    $antwort = 'angenommen';
    $rn[] = $ns('ausfall|br');
    $rn[] = $nl('ausfall|br', 1, $basis + 360);
    $pruef('nachholen nach Broker-Ausfall', $rn, array('', 'kein_broker', '', 'm', 'angenommen', ''));
    // Die Antwort blieb aus, derselbe Auftrag kommt mit der Zeit des ersten Versuchs noch einmal
    $basis += 86400 * 5;
    $antwort = false;
    $rn = array($nl('ausfall|nv', 2, $basis), $ns('ausfall|nv'), $nl('ausfall|nv', 2, $basis));
    $antwort = 'angenommen';
    $rn[] = $nl('ausfall|nv', 1, $basis + 360);
    $nl('ausfall|nv', 0, $basis + 420);
    $pruef('nachholen bei wiederholtem Auftrag', $rn, array('', 'kein_broker', '', 'm'));
    // Zwei Geraete: das eine laengst gemeldet, das andere faellt aus, waehrend der Broker fehlt
    $basis += 86400 * 5;
    $nl('ausfall|z1', 2, $basis);
    $ns('ausfall|z1');
    $antwort = false;
    $rn = array($nl('ausfall|z2', 2, $basis + 7200), $ns('ausfall|z2'));
    $antwort = 'angenommen';
    foreach (array(7260, 7560) as $z) { $rn[] = $nl('ausfall|z1', 1, $basis + $z); $rn[] = $nl('ausfall|z2', 1, $basis + $z); }
    $pruef('nachholen neben einer alten Stoerung', $rn, array('', 'kein_broker', '', '', '', 'm'));
    // Entwarnung ohne Broker: $ne legt sie, $ng zaehlt, was seit dem letzten Blick hinausging
    $ne = function ($s) use ($bl, $k) { return meld_regel_senden(array(array('schluessel' => 'wieder|' . $s, 'text' => $s . ' wieder da.', 'nur_nach' => $s, 'weg' => 'm')), $bl, $k)['q']['lage']; };
    $ng = function () use (&$gesendet) { $x = array_map(function ($g) { return json_decode($g[1], true)['text']; }, $gesendet); $gesendet = array(); return $x; };
    $schalter = array('aus' => array('ein' => 0) + $bl, 'haken' => array('haken' => array('ausfall' => 0, 'wieder' => 0) + $bl['haken']) + $bl, 'an' => $bl);
    $ow = function () use ($daten) { $st = json_decode((string) file_get_contents($daten . '/meldung_stand.json'), true); return array(isset($st['o']) ? $st['o'] : null, isset($st['w'])); };
    $offen = function ($s, $stand, $z, $b = null) use (&$uhr, $daten, $k) { $uhr = $z; meld_entwarnen($stand > 0 ? $s : '', $z, array('ordner' => $daten, 'senden' => $k['senden'], 'block' => $b)); };
    $rn = array();
    foreach (array('spaeter', 'wieder', 'alt', 'aus', 'haken', 'an') as $fall) {
        $basis += 86400 * 5;
        $s = 'ausfall|' . $fall;
        $antwort = 'angenommen';
        $nl($s, 2, $basis);
        $ns($s);
        $nl($s, 0, $basis + 600);
        $antwort = false;
        $lage = $ne($s);
        $ng();
        $offen('', 0, $basis + 660);     // noch zu frueh
        $offen('', 0, $basis + 900);     // vergeblich
        $vergeblich = count($ng());
        $antwort = 'angenommen';
        if ($fall === 'wieder') { $offen($s, 2, $basis + 1000); }
        if (isset($schalter[$fall])) { $offen('', 0, $basis + 1000, $schalter[$fall]); }
        $offen('', 0, $basis + ($fall === 'alt' ? 90000 : 1200));
        $offen('', 0, $basis + ($fall === 'alt' ? 90300 : 1500));
        $rn[] = array($lage, $vergeblich, $ng(), $ow());
    }
    $leer = array(null, false);
    $pruef('entwarnung nach Broker-Ausfall', $rn, array(array('kein_broker', 1, array('ausfall|spaeter wieder da.'), $leer),
        array('kein_broker', 1, array(), $leer), array('kein_broker', 1, array(), $leer), array('kein_broker', 1, array(), $leer),
        array('kein_broker', 1, array(), $leer), array('kein_broker', 1, array('ausfall|an wieder da.'), $leer)));
    file_put_contents($daten . '/meldung_stand.json', json_encode(array('z' => array('s1' => 500), 'o' => array('s2' => 'ma@500', 's3' => 'e@500'), 'w' => array('s3' => array('t', 'x', 'a', 500)))));
    file_put_contents($daten . '/ansage_regeln.json', json_encode(array('z' => array('s1' => 501))));
    $pruef('seither', array(meld_seither('s1', 500, $daten, 600), meld_seither('s1', 501, $daten, 600), meld_seither('s1', 502, $daten, 600), meld_seither('s1', 0, $daten, 600), meld_seither('s1', 400, $daten, 499),
        meld_seither('s2', 500, $daten, 600), meld_seither('s2', 501, $daten, 600), meld_seither('s3', 500, $daten, 600), meld_seither('fehlt', 1, $daten, 600)), array('ma', 'a', '', '', '', 'ma', '', 'm', ''));
    @unlink($daten . '/meldung_stand.json');
    // Stoerung wartet auf den Broker, dann SignalBot oder Haken aus: array(Block, zuletzt angesagt vor dem Beginn um/danach)
    $rn = array();
    foreach (array(array($schalter['an'], null), array($schalter['aus'], null), array($schalter['haken'], null), array($schalter['aus'], 60), array($schalter['aus'], -600)) as $x) {
        $basis += 86400 * 5;
        $antwort = false;
        file_put_contents($daten . '/ansage_regeln.json', json_encode(array('z' => $x[1] === null ? new stdClass() : array('ausfall|um' => $basis + $x[1]))));
        $sb = function () use ($daten, $x) { return array('m' => 60, 'a' => 30, 'ordner' => $daten, 'block' => $x[0]); };
        $nl('ausfall|um', 2, $basis);
        $ns('ausfall|um');
        $r1 = array();
        foreach (array(300, 360, 1500) as $z) { $r1[] = meld_nachholen('ausfall|um', 1, $basis + $z, $daten, $sb); }
        $rn[] = $r1;
        $nl('ausfall|um', 0, $basis + 1600);
    }
    @unlink($daten . '/ansage_regeln.json');
    $antwort = 'angenommen';
    $pruef('wartende Stoerung geht auf die Ansage ueber', $rn, array(array('m', '', ''), array('a', '', ''), array('a', '', ''), array('', '', ''), array('', '', 'a')));
    // Die Ansage wartet auf das Ende ihrer Sperre, dann ist sie aus: array(Ansage zu hoeren, Block, Haken im Schluessel)
    $rn = array();
    foreach (array(array(true, 'an', 'ausfall|ax'), array(false, 'an', 'ausfall|ax'), array(false, 'aus', 'ausfall|ax'), array(false, 'an', 'fremd|ax')) as $x) {
        $basis += 86400 * 5;
        file_put_contents($daten . '/meldung_stand.json', json_encode(array('o' => array($x[2] => 'a@' . $basis))));
        file_put_contents($daten . '/ansage_regeln.json', json_encode(array('z' => array($x[2] => $basis - 60))));
        $sb = function () use ($daten, $x, $schalter) {
            return array('m' => 60, 'a' => 30, 'ordner' => $daten, 'block' => $schalter[$x[1]], 'ansage' => $x[0], 'anlass' => 'ausfall');
        };
        $rn[] = array(meld_nachholen($x[2], 1, $basis + 300, $daten, $sb), meld_nachholen($x[2], 1, $basis + 1800, $daten, $sb));
    }
    $pruef('wartende Stoerung geht auf SignalBot ueber', $rn, array(array('', 'a'), array('m', ''), array('', 'a'), array('m', '')));
    // Ohne Broker gesprochen, eine Stunde spaeter SignalBot aus: keine zweite Ansage; die naechste Stoerung zaehlt neu
    $basis += 86400 * 5;
    @unlink($daten . '/meldung_stand.json');
    file_put_contents($daten . '/ansage_regeln.json', json_encode(array('z' => array('ausfall|sb' => $basis + 5))));
    $antwort = false;
    $sb = array('an' => null, 'aus' => null);
    foreach (array_keys($sb) as $x) {
        $sb[$x] = function () use ($daten, $x, $schalter) { return array('m' => 60, 'a' => 30, 'ordner' => $daten, 'block' => $schalter[$x]); };
    }
    $rn = array($nl('ausfall|sb', 2, $basis), $ns('ausfall|sb'));
    for ($z = 300; $z <= 3600; $z += 300) {
        $uhr = $basis + $z;
        if (meld_nachholen('ausfall|sb', 1, $uhr, $daten, $sb['an']) === 'm') { $rn[1] = $ns('ausfall|sb'); }
    }
    $rn[] = meld_nachholen('ausfall|sb', 1, $basis + 3660, $daten, $sb['aus']);
    $rn[] = strpos((string) file_get_contents($daten . '/meldung_stand.json'), '"s":');
    $antwort = 'angenommen';
    $pruef('nach Versuchen ohne Broker nicht noch einmal ansagen', $rn, array('', 'kein_broker', '', false));
    // Die Entwarnung wartet auf den Broker, die Stoerung kommt in der Sperre wieder und endet: eine Entwarnung steht aus
    $basis += 86400 * 5;
    $nl('ausfall|ew', 2, $basis);
    $ns('ausfall|ew');
    $antwort = false;
    $uhr = $basis + 600;
    $rn = array($ne('ausfall|ew'));
    $nl('ausfall|ew', 2, $basis + 660);
    $rn[] = $offen('ausfall|ew', 2, $basis + 660);
    $rn[] = meld_regel_senden(array(array('schluessel' => 'ausfall|ew', 'text' => 'Weg.', 'weg' => 'm')), $bl, $k)['einzeln']['ausfall|ew'];
    $antwort = 'angenommen';
    $nl('ausfall|ew', 0, $basis + 1200);
    $rn[] = $ne('ausfall|ew');
    $pruef('Entwarnung nach kurzer Rueckkehr der Stoerung', $rn, array('kein_broker', null, 'SPERRE', 'angenommen'));
    $pruef('Entwarnung neben wartender Stoerung', meld_entwarnung_merken(array('o' => array('x' => 'm@5')), array('x' => array('t', 'T', 'ausfall', 5)), 9),
           array('o' => array('x' => 'm@5'), 'g' => array('x' => 1), 'n' => 9));
    file_put_contents($daten . '/meldung_stand.json', json_encode(array('z' => array('ausfall|1' => 5, 'ausfall|2' => 6, 'ausfall|3' => 7, 'aus|2|x' => 8, 'plugin' => 9),
        'o' => array('ausfall|2' => 'm@5'), 's' => array('ausfall|2' => 4))));
    meld_umziehen(array(1 => 'A', 2 => 'B', 3 => 'C'), array(1 => 'B', 2 => 'C'), array('ordner' => $daten));
    $pruef('Meldestand zieht mit dem Geraet um', json_decode((string) file_get_contents($daten . '/meldung_stand.json'), true),
           array('z' => array('ausfall|1' => 6, 'ausfall|2' => 7, 'aus|1|x' => 8, 'plugin' => 9), 'o' => array('ausfall|1' => 'm@5'), 's' => array('ausfall|1' => 4)));
    foreach (array('meldung_stand.json', 'ansage_regeln.json') as $x) { @unlink($daten . '/' . $x); }
    // Benachrichtigung: der Webserver nimmt sie nicht an, dann wieder; einmal bleibt nur die Antwort aus
    $web = 'Connection refused';
    $gelegt = array();
    $gl = function ($text, $o) use (&$web, &$gelegt) {
        $erg = meld_glocke($text === null ? null : array('MESSAGE' => $text), $o, '', function ($e) use (&$web, &$gelegt) {
            if ($web !== '') { trigger_error('file_get_contents(http://localhost/ajax-notification-handler.cgi): failed to open stream: ' . $web, E_USER_WARNING); }
            if ($web === '' || $web === 'HTTP request failed! ') { $gelegt[] = $e['MESSAGE']; }
        });
        return array($erg, implode(' ', $gelegt), $o !== '' && is_file($o . '/glocke_warte.json'));
    };
    $rn = array($gl('A', ''), $gl('A', $daten), $gl('B', $daten), $gl(null, $daten));
    $web = 'HTTP request failed! HTTP/1.1 503 Service Unavailable';
    $rn[] = $gl(null, $daten);
    $web = '';
    $rn[] = $gl(null, $daten);
    $rn[] = $gl('C', '');
    $web = 'HTTP request failed! ';
    $rn[] = $gl('D', $daten);
    $pruef('glocke', $rn, array(array(false, '', false), array(true, '', true), array(true, '', true), array(true, '', true), array(true, '', true),
           array(true, 'A B', false), array(true, 'A B C', false), array(true, 'A B C D', false)));
    $merk = isset($GLOBALS['lbpplugindir']) ? $GLOBALS['lbpplugindir'] : null;
    $rn = array();
    foreach (array(null, 'anderes') as $x) {
        $GLOBALS['lbpplugindir'] = $x;
        meld_glocke(array('PACKAGE' => 'probe'), '', '', function () use (&$rn) { $rn[] = $GLOBALS['lbpplugindir']; });
        $rn[] = isset($GLOBALS['lbpplugindir']) ? $GLOBALS['lbpplugindir'] : '';
    }
    $GLOBALS['lbpplugindir'] = $merk;
    $pruef('glocke plugin', $rn, array('probe', '', 'anderes', 'anderes'));
    $rn = array();
    $gw = $daten . '/glocke_warte.json';
    $zwei = function ($e) use (&$rn, $gw, $daten, &$zwei) {     // waehrend A hinausgeht, laeuft ein zweiter Lauf
        $rn[] = $e['MESSAGE'] . ' ' . ini_get('default_socket_timeout') . ' ' . substr_count(meld_merker_lesen($gw), 'MESSAGE');
        if ($e['MESSAGE'] === 'A') { meld_glocke(null, $daten, '', $zwei); }
    };
    foreach (array('A', 'B', 'C') as $x) { meld_glocke(array('MESSAGE' => $x), $daten, '', 'gibt_es_nicht'); }
    $vor = ini_get('default_socket_timeout');
    $rn[] = array(meld_glocke(null, $daten, '', $zwei), is_file($gw), ini_get('default_socket_timeout') === $vor);
    $pruef('glocke zwei Laeufe zugleich', $rn, array('A 8 2', 'B 8 1', 'C 8 0', array(true, false, true)));
    $wirft = function () { throw new Exception('Cannot read general.json'); };
    $rn = array(meld_glocke(array('MESSAGE' => 'A'), '', '', $wirft), meld_glocke(array('MESSAGE' => 'B'), $daten, '', $wirft), meld_glocke(null, $daten, '', $wirft),
                meld_merker_lesen($gw));
    $pruef('glocke wirft', $rn, array(false, true, true, '[{"MESSAGE":"B"}]'));
    meld_merker_schreiben($gw, '');
    $rn = array();
    $pruef('glocke ohne Ordner', array(meld_glocke(array('MESSAGE' => 'A'), $daten . '/fehlt', '', function ($e) use (&$rn) { $rn[] = $e['MESSAGE']; }), $rn,
           is_file(meld_merker_ersatz($daten . '/fehlt/glocke_warte.json'))), array(true, array('A'), false));
    $pruef('sperre hoechstens', $r, array('', 'SPERRE', ''));
    $pruef('weg ansage', meld_regel_senden(array($en + array('weg' => 'a')), $bl, $k)['regel'], 'KEIN_TEXT');
    $pruef('warteliste weg', array($w(array($st + array('weg' => 'm'), $wi)), $w(array($st, $st + array('weg' => 'm')))), array('wieder|aus|a2', 'aus|a1 aus|a1'));
    $ff = $daten . '/flanke.json';
    file_put_contents($ff, json_encode(array('a' => array('z' => 1, 's' => 5, 'g' => 1), 'b' => array('z' => 0, 's' => 7, 'g' => 0))));
    $pruef('flanken still', array(meld_flanken_still($ff, 2000), json_decode((string) file_get_contents($ff), true), meld_flanken_still($ff, 3000), meld_flanken_still($ff . 'x')),
           array(1, array('a' => array('z' => 0, 's' => 2000, 'g' => 0), 'b' => array('z' => 0, 's' => 7, 'g' => 0)), 0, 0));
    foreach (array('meldung_stand.json', 'meldung_letzte.json', 'ansage_regeln.json', 'flanke.json') as $x) { @unlink($daten . '/' . $x); }
    @rmdir($daten); @rmdir($dir . '/data/plugins'); @rmdir($dir . '/data'); @rmdir($dir);
    return array($n, $fehl);
}

}

if (PHP_SAPI === 'cli' && isset($argv[1]) && $argv[1] === '--selbsttest'
        && isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    list($n, $f) = meld_selbsttest();
    echo 'meldung.php ' . MELD_FASSUNG . ': ' . $n . ' Faelle geprueft, ' . count($f) . " Fehlschlaege\n";
    foreach ($f as $z) { echo '  FEHL ' . $z . "\n"; }
    exit($f ? 1 : 0);
}
