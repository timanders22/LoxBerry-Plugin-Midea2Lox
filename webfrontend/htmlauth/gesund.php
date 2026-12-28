<?php
/**
 * Gemeinsamer Healthcheck der LoxBerry-Plugins.
 *
 * Stammfassung: Werkzeuge/gemeinsam/gesund.php, in jeder Linie BYTE-GLEICH neben der Bibliothek der Linie; dazu
 * bin/healthcheck (byte-gleich) und bin/gesund_linie.php (linieneigen). Geaendert wird nur der Stamm, dann verteilt.
 *
 * bin/gesund_linie.php liefert array(
 *   'name'       => Anzeigename,
 *   'bibliothek' => 'html/xx_lib.php' | 'htmlauth/xx_lib.php' | 'bin/xx_lib.php',
 *   'lage'       => Name der Funktion der Bibliothek, die die Fakten der Linie liefert (siehe unten),
 *   'takt'       => array('cron.01min', ...)  Cron-Ordner, in denen die Linie eine Datei ablegt,
 *   'konfig'     => array('xx.json' => '.backup.json'): Einstellungsdatei in config/plugins/<ordner>/ und ihre
 *                   Zweitschrift config/plugins/<ordner><...> ('' = keine). Ist sie beschaedigt oder verschwunden, sagt
 *                   das Modul es selbst und fragt die Linie nicht mehr,
 *   'sdk'        => true, wenn die Bibliothek das LoxBerry-SDK braucht (wahlfrei),
 *   'vorher'     => function () { xx_nur_lesen(true); } (wahlfrei));
 *
 * Die Funktion 'lage' schreibt nichts und liefert array(
 *   'bereit'  => false, solange das Plugin nicht eingerichtet ist (dann entfallen MQTT, Haken und Bruecke),
 *   'befunde' => array(array(Stufe, Satz) | null, ...),   Stufe 3 Fehler, 4 Warnung, 6 Hinweis,
 *   'gut'     => Satz, wenn nichts zu beanstanden ist,
 *   'mqtt'    => '' (aus) | 'udp' (ueber das Gateway) | 'broker' (unmittelbar),
 *   'haken'   => array(array('thema' =>, 'name' =>, 'noncached' =>), ...) | null).
 * Kein Protokollpfad: LoxBerry setzt den Inhalt der in 'logfile' genannten Datei als HTML in seine Seite.
 *
 * Die Texte stehen hier und nicht in den Sprachdateien: Der Healthcheck muss auch dann einen Satz sagen, wenn
 * Bibliothek oder Sprachdateien fehlen.
 *
 * PHP 7.4 bis 8.5. Selbsttest: php gesund.php --selbsttest
 */

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
        && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit;
}
if (!function_exists('gesund_fassung')) {

define('GESUND_FASSUNG', '1.2.0');
define('GESUND_MARKE_GILT', 3600);
define('GESUND_HOCHFAHREN', 600);
define('GESUND_NACHSICHT', 86400);
define('GESUND_NAMEN_MAX', 12);
define('GESUND_HAKEN_MAX', 6);
define('GESUND_TEXT_MAX', 1500);

function gesund_fassung()
{
    return GESUND_FASSUNG;
}

/* ---------------------------------------------------------------- Texte */

function gesund_texte()
{
    return array(
        'UNBEKANNT' => array('Kein LoxBerry-Verzeichnis gefunden – nichts geprüft.',
            'No LoxBerry directory found – nothing checked.'),
        'UNVOLLSTAENDIG' => array('Das Plugin ist unvollständig installiert (%s fehlt). Abhilfe: Plugin neu installieren.',
            'The plugin is not completely installed (%s is missing). Remedy: reinstall the plugin.'),
        'ABSTURZ' => array('Die Selbstprüfung des Plugins ist abgebrochen: %s.',
            'The self-check of the plugin was aborted: %s.'),
        'UPDATE' => array('Das Plugin wird gerade aktualisiert.', 'The plugin is being updated.'),
        'UPDATE_DIENST' => array('Das Plugin wird gerade aktualisiert – der Dienst wurde nicht angefasst. Lief er vorher und wurde er seitdem nicht angehalten, startet ihn die Installation am Ende selbst; sonst danach erneut starten.',
            'The plugin is being updated – the service was not touched. If it was running before and has not been stopped since, the installation starts it at the end; otherwise start it again afterwards.'),
        'UPDATE_HAENGT' => array('Eine Aktualisierung wurde vor %s begonnen und nicht abgeschlossen. Abhilfe: Plugin noch einmal installieren.',
            'An update was started %s ago and not completed. Remedy: install the plugin again.'),
        'TAKT_FEHLT' => array('Der Hintergrundtakt fehlt (%s), das Plugin läuft nicht von selbst. Abhilfe: Plugin neu installieren.',
            'The background schedule is missing (%s), the plugin does not run by itself. Remedy: reinstall the plugin.'),
        'GATEWAY_FEHLT' => array('Das Plugin sendet über MQTT, im LoxBerry ist aber kein MQTT-Gateway eingerichtet.',
            'The plugin sends via MQTT, but no MQTT gateway is set up on the LoxBerry.'),
        'GATEWAY_UDP' => array('Das Plugin sendet über MQTT, das MQTT-Gateway hat aber keinen UDP-Eingang – es kommt nichts an.',
            'The plugin sends via MQTT, but the MQTT gateway has no UDP input – nothing arrives.'),
        'GATEWAY_AUS' => array('Das Plugin sendet über MQTT, das MQTT-Gateway startet aber nicht von selbst.',
            'The plugin sends via MQTT, but the MQTT gateway does not start automatically.'),
        'HAKEN_FEHLT' => array('Im MQTT-Gateway V2 ohne Haken: %s. Nötig nur für Werte, die in Loxone verwendet werden.',
            'Not ticked in MQTT gateway V2: %s. Only needed for values that are used in Loxone.'),
        'HAKEN_NC' => array('Im MQTT-Gateway V2 fehlt „Noncached“ bei: %s.', 'In MQTT gateway V2 "Noncached" is missing for: %s.'),
        'HAKEN_NC_ZUVIEL' => array('Im MQTT-Gateway V2 steht „Noncached“ zu viel bei: %s.',
            'In MQTT gateway V2 "Noncached" is set but not needed for: %s.'),
        'BRUECKE_STEHT' => array('Befehle über MQTT sind eingeschaltet, die Befehlsbrücke läuft aber nicht.',
            'Commands via MQTT are switched on, but the command bridge is not running.'),
        'BRUECKE_DEFEKT' => array('Die Befehlsbrücke kann nicht starten. Den Grund nennt der Reiter „Test“ des Plugins.',
            'The command bridge cannot start. The "Test" tab of the plugin names the reason.'),
        'HOCHFAHREN' => array('Der LoxBerry läuft erst seit %1$s. %2$s', 'The LoxBerry has only been running for %1$s. %2$s'),
        'DIENST_FOLGT' => array('Der Dienst startet noch.', 'The service is still starting.'),
        'BRUECKE_FOLGT' => array('Die Befehlsbrücke startet noch.', 'The command bridge is still starting.'),
        'DIENST_STEHT' => array('Der Dienst läuft nicht, obwohl er eingeschaltet ist.', 'The service is not running although it is switched on.'),
        'DIENST_AUS' => array('Der Dienst ist angehalten (so eingestellt).', 'The service is stopped (as configured).'),
        'WAS_ABRUF' => array('Letzter gelungener Abruf', 'Last successful retrieval'),
        'WAS_LAUF' => array('Letzter Lauf im Hintergrund', 'Last background run'),
        'WAS_MESSUNG' => array('Letzte Messung', 'Last measurement'),
        'WAS_LEBEN' => array('Letztes Lebenszeichen des Dienstes', 'Last sign of life of the service'),
        'WAS_WERTE' => array('Letzte Werte', 'Last values'),
        'NIE_ABRUF' => array('Noch kein gelungener Abruf.', 'No successful retrieval yet.'),
        'NIE_LAUF' => array('Noch kein Lauf im Hintergrund.', 'No background run yet.'),
        'NIE_MESSUNG' => array('Noch keine Messung.', 'No measurement yet.'),
        'NIE_LEBEN' => array('Noch kein Lebenszeichen des Dienstes.', 'No sign of life of the service yet.'),
        'NIE_WERTE' => array('Noch keine Werte.', 'No values yet.'),
        'ALT' => array('%1$s vor %2$s, erwartet nach höchstens %3$s.', '%1$s %2$s ago, expected after %3$s at most.'),
        'VOR' => array('%1$s vor %2$s.', '%1$s %2$s ago.'),
        'SEIT_START' => array('Der Dienst läuft seit %s. %s', 'The service has been running for %s. %s'),
        'ORDNER_DATEN' => array('Der Datenordner des Plugins lässt sich nicht beschreiben (Speicherkarte voll, nur lesbar oder falsche Rechte). Was sich das Plugin merkt, geht beim nächsten Neustart des LoxBerry verloren.',
            'The data folder of the plugin is not writable (memory card full, read-only or wrong permissions). What the plugin remembers is lost at the next restart of the LoxBerry.'),
        'ORDNER_KONFIG' => array('Der Konfigurationsordner des Plugins lässt sich nicht beschreiben (Speicherkarte voll, nur lesbar oder falsche Rechte). Geänderte Einstellungen werden nicht gespeichert.',
            'The configuration folder of the plugin is not writable (memory card full, read-only or wrong permissions). Changed settings are not saved.'),
        'ORDNER_BEIDE' => array('Daten- und Konfigurationsordner des Plugins lassen sich nicht beschreiben (Speicherkarte voll, nur lesbar oder falsche Rechte). Geänderte Einstellungen werden nicht gespeichert, und was sich das Plugin merkt, geht beim nächsten Neustart des LoxBerry verloren.',
            'The data and configuration folders of the plugin are not writable (memory card full, read-only or wrong permissions). Changed settings are not saved, and what the plugin remembers is lost at the next restart of the LoxBerry.'),
        'EINRICHTEN' => array('Noch nicht eingerichtet.', 'Not set up yet.'),
        'EINRICHTEN_WAS' => array('Noch nicht eingerichtet: %s.', 'Not set up yet: %s.'),
        'FEHLT' => array('In den Einstellungen fehlt: %s.', 'Missing in the settings: %s.'),
        'AUS' => array('Im Plugin ausgeschaltet (so eingestellt).', 'Switched off in the plugin (as configured).'),
        'KONFIG' => array('Die gespeicherten Einstellungen sind beschädigt. Abhilfe: im Plugin die Einstellungen prüfen und speichern oder eine Sicherung zurückspielen.',
            'The stored settings are damaged. Remedy: check and save the settings in the plugin or restore a backup.'),
        'KONFIG_FEHLT' => array('Die gespeicherten Einstellungen fehlen oder sind beschädigt, eine Zweitschrift ist aber vorhanden. Abhilfe: die Seite des Plugins einmal öffnen, dann werden sie zurückgeholt. Bleibt die Meldung, eine Sicherung zurückspielen.',
            'The stored settings are missing or damaged, but a second copy exists. Remedy: open the page of the plugin once, then they are restored. If the message remains, restore a backup.'),
        'KONFIG_LESEN' => array('Das Plugin darf seine Einstellungsdatei %s nicht lesen. Abhilfe: Eigentümer loxberry und Rechte 0600 setzen.',
            'The plugin is not allowed to read its settings file %s. Remedy: set owner loxberry and permissions 0600.'),
        'RECHTE' => array('Die Datei %1$s trägt die Rechte %2$s statt 0600.', 'The file %1$s has permissions %2$s instead of 0600.'),
        'MINISERVER' => array('Im LoxBerry ist kein Miniserver eingetragen.', 'No Miniserver is configured on the LoxBerry.'),
        'MINISERVER_NR' => array('Der gewählte Miniserver (Nr. %s) ist im LoxBerry nicht eingetragen oder hat keine Adresse. Abhilfe: in den Einstellungen des Plugins einen anderen wählen.',
            'The selected Miniserver (no. %s) is not configured on the LoxBerry or has no address. Remedy: choose another one in the settings of the plugin.'),
        'STUMM' => array('Keine Antwort von: %s.', 'No answer from: %s.'),
        'GUT' => array('In Ordnung.', 'OK.'),
        'UND_WEITERE' => array('und %d weitere', 'and %d more'),
        'S' => array('%d s', '%d s'),
        'MIN' => array('%d min', '%d min'),
        'STD' => array('%d h', '%d h'),
        'STD_MIN' => array('%d h %d min', '%d h %d min'),
        'TAGE' => array('%d Tagen', '%d days'),
    );
}

/** 'de' oder 'en': SDK, sonst LBLANG, sonst die Sprache des LoxBerry. */
function gesund_sprache($wurzel = '')
{
    $s = '';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $s = (string) LBSystem::lblanguage();
    }
    if ($s === '') { $s = (string) getenv('LBLANG'); }
    if ($s === '' && $wurzel !== '') {
        $g = gesund_json($wurzel . '/config/system/general.json');
        $s = isset($g['Base']['Lang']) && is_string($g['Base']['Lang']) ? $g['Base']['Lang'] : '';
    }
    $s = strtolower(substr($s, 0, 2));
    return $s === '' || $s === 'de' ? 'de' : 'en';
}

function gesund_t($id)
{
    static $t = null;
    if ($t === null) { $t = gesund_texte(); }
    if (!isset($t[$id])) { return (string) $id; }
    $s = $t[$id][gesund_sprache() === 'de' ? 0 : 1];
    $a = array_slice(func_get_args(), 1);
    return $a ? vsprintf($s, $a) : $s;
}

function gesund_dauer($s)
{
    $s = max(0, (int) $s);
    if ($s < 120) { return gesund_t('S', $s); }
    if ($s < 7200) { return gesund_t('MIN', (int) round($s / 60)); }
    $m = (int) round($s / 60);
    if ($s < 36000 && $m % 60 !== 0) { return gesund_t('STD_MIN', intdiv($m, 60), $m % 60); }
    if ($s < 172800) { return gesund_t('STD', (int) round($s / 3600)); }
    return gesund_t('TAGE', (int) round($s / 86400));
}

function gesund_aufzaehlung(array $namen, $max = GESUND_NAMEN_MAX)
{
    $n = array_values(array_unique(array_map('strval', $namen)));
    $t = implode(', ', array_slice($n, 0, $max));
    return count($n) > $max ? $t . ' ' . gesund_t('UND_WEITERE', count($n) - $max) : $t;
}

/**
 * LoxBerry setzt den Text ungeprueft als HTML in die Seite und dekodiert ihn fuer die Benachrichtigung ein weiteres Mal:
 * Auszeichnung entfernen, spitze Klammern ersetzen, kein "&" vor etwas, das eine Entitaet werden koennte.
 */
function gesund_klartext($s)
{
    $s = (string) $s;
    if (preg_match('//u', $s) !== 1) {
        $s = (string) preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $s);
    }
    $s = (string) preg_replace('#<br\s*/?>|</(p|li|div)>#i', ' ', $s);
    $s = (string) preg_replace('#</?[a-zA-Z][^<>]*>#', '', $s);
    for ($i = 0; $i < 5; $i++) {
        $n = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        if ($n === $s) { break; }
        $s = $n;
    }
    $s = str_replace(array('<', '>'), array('‹', '›'), $s);
    $s = (string) preg_replace('/&(?=[#A-Za-z])/', '＆', $s);
    return trim((string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $s));
}

/* ------------------------------------------------- Bausteine: array(Stufe, Satz) oder null */

/** Array (6, Satz), solange der LoxBerry hochfaehrt: Der Minutentakt startet Dienste erst nach dem Healthcheck aus cron.reboot. */
function gesund_hochfahren($id)
{
    $l = gesund_laufzeit();
    return $l >= 0 && $l < GESUND_HOCHFAHREN ? array(6, gesund_t('HOCHFAHREN', gesund_dauer($l), gesund_t($id))) : null;
}

function gesund_b_dienst($soll, $laeuft)
{
    if ($soll && !$laeuft) {
        $h = gesund_hochfahren('DIENST_FOLGT');
        return $h !== null ? $h : array(3, gesund_t('DIENST_STEHT'));
    }
    return !$soll && !$laeuft ? array(6, gesund_t('DIENST_AUS')) : null;
}

/** Alter einer Datei in s, -1 = keine. Zukunft zaehlt als 0: Nach einem Stromausfall geht die Uhr bis zum Abgleich nach. */
function gesund_dateialter($datei)
{
    if ((string) $datei === '' || !@is_file($datei)) { return -1; }
    clearstatcache(true, $datei);
    return max(0, time() - (int) @filemtime($datei));
}

/** Laufzeit des LoxBerry in s, -1 = unbekannt. $probe nur fuer den Selbsttest, false setzt zurueck. */
function gesund_laufzeit($probe = null)
{
    static $p = false;
    if ($probe !== null) { $p = $probe; }
    if ($p !== false) { return (int) $p; }
    $u = @is_readable('/proc/uptime') ? (string) @file_get_contents('/proc/uptime') : '';
    return $u !== '' ? (int) $u : -1;
}

/**
 * Urteil ueber das Alter, nie ueber einen einzelnen Versuch. $was: ABRUF, LAUF, MESSUNG, LEBEN, WERTE. $alter < 0:
 * noch nie. $warn: Warnschwelle unter $grenze oder null. $seit_start: Laufzeit des Dienstes in s oder -1.
 * Nach dem Start des Dienstes und nach einem Neustart des LoxBerry (cron.reboot ruft den Healthcheck) laeuft die Frist
 * neu, hoechstens GESUND_NACHSICHT lang; bis dahin ist ein alter Stand ein Hinweis mit beiden Zeiten, kein "In Ordnung":
 * Ein Dienst, den ein Waechter immer wieder startet, saehe sonst dauerhaft gesund aus.
 */
function gesund_b_alter($was, $alter, $grenze, $warn = null, $seit_start = -1)
{
    $alter = (int) $alter;
    $grenze = (int) $grenze;
    $start = (int) $seit_start;
    $eng = $warn !== null ? min($grenze, (int) $warn) : $grenze;
    if ($alter >= 0 && $alter <= $eng) { return null; }
    $gilt = $alter < 0 ? PHP_INT_MAX : $alter;
    $jung = '';
    foreach (array('SEIT_START' => $start, 'HOCHFAHREN' => gesund_laufzeit()) as $id => $l) {
        if ($l >= 0 && $l <= GESUND_NACHSICHT && $l < $gilt) {
            $gilt = $l;
            $jung = $id;
        }
    }
    if ($alter < 0) {
        if ($start > $grenze) { return array(3, gesund_t('SEIT_START', gesund_dauer($start), gesund_t('NIE_' . $was))); }
        if ($jung !== '' && $gilt <= $eng) { return array(6, gesund_t($jung, gesund_dauer($gilt), gesund_t('NIE_' . $was))); }
        return array(4, gesund_t('NIE_' . $was));
    }
    if ($gilt > $grenze) {
        return array(3, gesund_t('ALT', gesund_t('WAS_' . $was), gesund_dauer($alter), gesund_dauer($grenze)));
    }
    if ($gilt > $eng) {
        return array(4, gesund_t('ALT', gesund_t('WAS_' . $was), gesund_dauer($alter), gesund_dauer($eng)));
    }
    return array(6, gesund_t($jung, gesund_dauer($gilt), gesund_t('VOR', gesund_t('WAS_' . $was), gesund_dauer($alter))));
}

/** Der Satz fuer 'gut': "In Ordnung. Letzter gelungener Abruf vor 3 min." */
function gesund_gut($was = '', $alter = -1, $zusatz = '')
{
    $t = gesund_t('GUT');
    if ($was !== '' && (int) $alter >= 0) { $t .= ' ' . gesund_t('VOR', gesund_t('WAS_' . $was), gesund_dauer($alter)); }
    return $zusatz !== '' ? $t . ' ' . $zusatz : $t;
}

function gesund_b_einrichten($was = '')
{
    return array(6, $was === '' ? gesund_t('EINRICHTEN') : gesund_t('EINRICHTEN_WAS', $was));
}

/** Eingerichtet, aber eine Pflichtangabe fehlt. $namen: Beschriftungen der leeren Felder. */
function gesund_b_fehlt(array $namen)
{
    return $namen ? array(4, gesund_t('FEHLT', gesund_aufzaehlung($namen))) : null;
}

function gesund_b_aus()
{
    return array(6, gesund_t('AUS'));
}

function gesund_b_konfig($beschaedigt)
{
    return $beschaedigt ? array(3, gesund_t('KONFIG')) : null;
}

/** 0 = fehlt oder leer, 1 = lesbar mit Inhalt, 2 = beschaedigt, 3 = keine Leserechte. .json als JSON, .cfg und .conf als Zeilen "name=wert"
 *  oder "name wert", sonst nur Nullbytes (SD-Karte nach einem Stromausfall). */
function gesund_konfig_lage($datei)
{
    if (!@is_file($datei)) { return 0; }
    if (!@is_readable($datei)) { return 3; }
    $s = trim((string) @file_get_contents($datei), " \t\r\n");
    if ($s === '') { return 0; }
    $art = strtolower((string) pathinfo($datei, PATHINFO_EXTENSION));
    if ($art === 'json' || ($art === 'conf' && $s[0] === '{')) {
        $d = json_decode($s, true);
        return is_array($d) ? ($d ? 1 : 0) : 2;
    }
    if (strpos($s, "\0") !== false) { return 2; }
    if ($art !== 'cfg' && $art !== 'conf') { return 1; }
    $s = trim((string) preg_replace('/^[ \t]*(?:[#;].*|\[[^\]\r\n]*\][ \t]*)?$/m', '', $s));
    if ($s === '') { return 0; }
    return preg_match('/^[ \t]*[A-Za-z0-9_.\-]+[ \t]*(?:=|[ \t]\S)/m', $s) === 1 ? 1 : 2;
}

/** Eine Zweitschrift aus lauter leeren Werten: Daraus holt keine Seite etwas zurueck. */
function gesund_nur_leer($datei)
{
    $d = json_decode((string) @file_get_contents($datei), true);
    if (!is_array($d)) { return false; }
    $leer = true;
    array_walk_recursive($d, function ($w) use (&$leer) { $leer = $leer && ($w === '' || $w === null || $w === false); });
    return $leer;
}

function gesund_b_konfig_datei($wurzel, $ordner, array $dateien)
{
    foreach ($dateien as $datei => $zweit) {
        $basis = $wurzel . '/config/plugins/' . $ordner;
        $lage = gesund_konfig_lage($basis . '/' . $datei);
        if ($lage === 3) { return array(3, gesund_t('KONFIG_LESEN', $datei)); }
        if ($lage !== 1 && (string) $zweit !== '' && gesund_konfig_lage($basis . $zweit) === 1 && !gesund_nur_leer($basis . $zweit)) {
            return array(3, gesund_t('KONFIG_FEHLT'));
        }
        if ($lage === 2) { return array(3, gesund_t('KONFIG')); }
    }
    return null;
}

function gesund_b_rechte($datei)
{
    if ((string) $datei === '' || !@is_file($datei)) { return null; }
    clearstatcache(true, $datei);
    $r = substr(sprintf('%o', (int) @fileperms($datei)), -4);
    return $r === '0600' ? null : array(4, gesund_t('RECHTE', basename($datei), $r));
}

/** $nr: die gewaehlte Nummer, wenn im LoxBerry nur andere Miniserver eingetragen sind. */
function gesund_b_miniserver($da, $nr = '')
{
    if ($da) { return null; }
    return array(3, (string) $nr !== '' ? gesund_t('MINISERVER_NR', (string) $nr) : gesund_t('MINISERVER'));
}

function gesund_b_stumm(array $namen)
{
    if (!$namen) { return null; }
    $l = gesund_laufzeit();
    return array($l >= 0 && $l < GESUND_HOCHFAHREN ? 6 : 4, gesund_t('STUMM', gesund_aufzaehlung($namen)));
}

/* ------------------------------------------------------------ MQTT-Gateway */

/** $nachsichtig: ungueltiges UTF-8 ersetzen (Dateien des LoxBerry, in die auch fremde Plugins schreiben). */
function gesund_json($datei, $nachsichtig = false)
{
    $d = @is_file($datei) ? json_decode((string) @file_get_contents($datei), true, 512, $nachsichtig ? JSON_INVALID_UTF8_SUBSTITUTE : 0) : null;
    return is_array($d) ? $d : null;
}

/** Mqtt.Gatewayautostart wie im LoxBerry: ohne Angabe ein, sonst die Wertemenge von is_enabled(). */
function gesund_autostart($wert)
{
    if ($wert === true || $wert === null) { return true; }
    if (!is_scalar($wert)) { return false; }
    $w = strtolower(trim((string) $wert));
    return $wert !== false && ($w === '' || in_array($w, array('1', 'true', 'yes', 'on', 'enabled', 'enable', 'check', 'checked', 'select', 'selected'), true));
}

/** Abos des Gateways V2: Thema => Noncached; null = nicht lesbar. $daten: Inhalt der subscriptions.json. */
function gesund_abos($daten)
{
    if (!is_array($daten)) { return null; }
    $liste = array();
    foreach (array('Subscriptions', 'subscriptions') as $s) {
        if (isset($daten[$s]) && is_array($daten[$s])) {
            $liste = $daten[$s];
            break;
        }
    }
    $abo = array();
    foreach ($liste as $e) {
        if (!is_array($e)) { continue; }
        $id = '';
        foreach (array('Id', 'id', 'Topic', 'topic') as $k) {
            if (isset($e[$k]) && is_string($e[$k])) {
                $id = $e[$k];
                break;
            }
        }
        if ($id === '') { continue; }
        $nc = false;
        foreach (array('Noncached', 'noncached') as $k) {
            if (isset($e[$k])) {
                $nc = $e[$k] === true
                    || (is_scalar($e[$k]) && in_array(strtolower(trim((string) $e[$k])), array('1', 'true', 'yes', 'on'), true));
            }
        }
        $abo[$id] = $nc;
    }
    return $abo;
}

/**
 * Soll (thema, name, noncached) gegen die Abos: array(1|0, ohne Haken, Noncached fehlt, Noncached zu viel,
 * Zahl der Haken, Zahl der Themen).
 */
function gesund_haken_abgleich(array $soll, array $abo)
{
    $fehlt = array();
    $nc_fehlt = array();
    $nc_zuviel = array();
    $da = 0;
    foreach ($soll as $e) {
        if (!array_key_exists($e['thema'], $abo)) {
            $fehlt[] = $e['name'];
            continue;
        }
        $da++;
        if ($e['noncached'] && !$abo[$e['thema']]) {
            $nc_fehlt[] = $e['name'];
        } elseif (!$e['noncached'] && $abo[$e['thema']]) {
            $nc_zuviel[] = $e['name'];
        }
    }
    return array(($fehlt || $nc_fehlt || $nc_zuviel) ? 0 : 1, $fehlt, $nc_fehlt, $nc_zuviel, $da, count($soll));
}

/** array(gefunden, fassung, udpport, autostart) aus general.json. */
function gesund_gateway($wurzel)
{
    $g = gesund_json($wurzel . '/config/system/general.json', true);
    $m = isset($g['Mqtt']) && is_array($g['Mqtt']) ? $g['Mqtt'] : (isset($g['mqtt']) && is_array($g['mqtt']) ? $g['mqtt'] : array());
    $m = array_change_key_case($m);
    $hol = function ($k) use ($m) { return isset($m[$k]) && is_scalar($m[$k]) ? (string) $m[$k] : ''; };
    return array('gefunden' => (bool) $m, 'fassung' => (int) $hol('gatewayversion'), 'udpport' => (int) $hol('udpinport'),
        'autostart' => gesund_autostart(isset($m['gatewayautostart']) ? $m['gatewayautostart'] : null));
}

function gesund_b_gateway($wurzel, $weg)
{
    if ((string) $weg === '') { return null; }
    $g = gesund_gateway($wurzel);
    if (!$g['gefunden']) { return array(4, gesund_t('GATEWAY_FEHLT')); }
    if ($weg === 'udp' && $g['udpport'] <= 0) { return array(4, gesund_t('GATEWAY_UDP')); }
    return $g['autostart'] ? null : array(4, gesund_t('GATEWAY_AUS'));
}

/** Fehlende Haken sind ein Hinweis: Noetig sind sie nur fuer Werte, die in Loxone verwendet werden. Ueberzaehliges
 *  Noncached schadet nicht und wird nur im Reiter Test verglichen. */
function gesund_b_haken($wurzel, array $soll)
{
    $g = gesund_gateway($wurzel);
    if (!$soll || $g['fassung'] < 2) { return null; }
    $abo = gesund_abos(gesund_json($wurzel . '/config/system/subscriptions.json'));
    if ($abo === null) { return null; }
    list(, $fehlt, $nc) = gesund_haken_abgleich($soll, $abo);
    $t = array();
    if ($fehlt) { $t[] = gesund_t('HAKEN_FEHLT', gesund_aufzaehlung($fehlt, GESUND_HAKEN_MAX)); }
    if ($nc) { $t[] = gesund_t('HAKEN_NC', gesund_aufzaehlung($nc, GESUND_HAKEN_MAX)); }
    return $t ? array(6, implode(' ', $t)) : null;
}

/* ------------------------------------------- Befehlsbruecke, Takt, Upgrade-Marke */

function gesund_b_bruecke($bin)
{
    if (!function_exists('bb_soll_ermitteln')) {
        if (!is_file($bin . '/befehlsbruecke.php') || !is_file($bin . '/befehle_zuordnung.php')) { return null; }
        if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
        require_once $bin . '/befehlsbruecke.php';
    }
    list($soll) = bb_soll_ermitteln();
    if ($soll === 1) { return null; }
    if ($soll !== 0) { return array(4, gesund_t('BRUECKE_DEFEKT')); }
    $z = bb_zustand_lesen();
    $alter = is_array($z) && isset($z['ts']) ? time() - (int) $z['ts'] : -1;
    $gut = $alter >= 0 && $alter <= BB_WACHE_GRENZE && !empty($z['abo']) && bb_dienste();
    if ($gut) { return null; }
    $h = gesund_hochfahren('BRUECKE_FOLGT');
    return $h !== null ? $h : array(4, gesund_t('BRUECKE_STEHT'));
}

/** Der Name, unter dem LoxBerry die Cron-Dateien eines Plugins ablegt; '' = Ordner nicht in der Datenbank. */
function gesund_pluginname($wurzel, $ordner)
{
    $d = gesund_json($wurzel . '/data/system/plugindatabase.json', true);
    foreach (isset($d['plugins']) && is_array($d['plugins']) ? $d['plugins'] : array() as $e) {
        if (isset($e['folder'], $e['name']) && (string) $e['folder'] === $ordner) { return (string) $e['name']; }
    }
    return '';
}

function gesund_b_takt($wurzel, $ordner, array $takte)
{
    $name = $takte ? gesund_pluginname($wurzel, $ordner) : '';
    if ($name === '') { return null; }
    $fehlt = array();
    foreach ($takte as $t) {
        $f = 'system/cron/' . $t . '/' . $name;
        if (!is_file($wurzel . '/' . $f) || !is_executable($wurzel . '/' . $f)) { $fehlt[] = $f; }
    }
    return $fehlt ? array(3, gesund_t('TAKT_FEHLT', implode(', ', $fehlt))) : null;
}

/** Unter 64 KiB freiem Platz gilt ein Ordner wie in meld_ort() als nicht beschreibbar. $frei nur fuer den Selbsttest. */
function gesund_beschreibbar($ordner, $frei = null)
{
    if (!is_dir($ordner)) { return !is_link($ordner); }     // Verweis ins Leere: der Datentraeger fehlt
    if (!is_writable($ordner)) { return false; }
    $frei = $frei === null ? (function_exists('disk_free_space') ? @disk_free_space($ordner) : false) : $frei;
    return $frei === false || $frei >= 65536;
}

function gesund_b_ordner($wurzel, $ordner, $frei = null)
{
    $d = gesund_beschreibbar($wurzel . '/data/plugins/' . $ordner, $frei);
    $k = gesund_beschreibbar($wurzel . '/config/plugins/' . $ordner, $frei);
    return $d && $k ? null : array(4, gesund_t($d ? 'ORDNER_KONFIG' : ($k ? 'ORDNER_DATEN' : 'ORDNER_BEIDE')));
}

/** array(gilt, Alter in s): Unixzeit in der Marke, hoechstens GESUND_MARKE_GILT alt (Regeln/06); keine Marke: (false, -1). */
function gesund_marke($wurzel, $ordner, $jetzt = null)
{
    $f = $wurzel . '/data/plugins/' . $ordner . '.upgrade_laeuft';
    if (!is_file($f)) { return array(false, -1); }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $t = trim((string) @file_get_contents($f));
    $t = preg_match('/^[0-9]{1,12}\z/', $t) ? (int) $t : 0;
    if ($t <= 0 || $t > $jetzt + 300) { return array(false, max(0, $jetzt - (int) @filemtime($f))); }
    return array($jetzt - $t < GESUND_MARKE_GILT, max(0, $jetzt - $t));
}

/** Fuer die Dienstknoepfe: '' = erlaubt, sonst der Satz. Unter der Marke startet nichts und nichts startet neu, Anhalten geht immer. */
function gesund_dienst_sperre($wurzel, $ordner, $befehl = 'restart')
{
    if ($befehl === 'stop' || (string) $wurzel === '') { return ''; }
    list($gilt) = gesund_marke($wurzel, $ordner);
    return $gilt ? gesund_t('UPDATE_DIENST') : '';
}

/* ---------------------------------------------------------------- Urteil */

/** Die schlechteste Stufe gewinnt (3, 4, 6, 5); die Saetze stehen in dieser Reihenfolge. */
function gesund_urteil(array $befunde, $gut = '')
{
    $texte = array(3 => array(), 4 => array(), 6 => array());
    // Der Einleitungssatz der Schonfrist ("Der LoxBerry läuft erst seit …") steht nur einmal da.
    $anfang = array();
    foreach (array('HOCHFAHREN', 'SEIT_START') as $id) { $anfang[] = str_replace('%s', '[^.]+', preg_quote(substr(gesund_t($id, '%s', ''), 0, -1), '/')); }
    $gesagt = array();
    foreach ($befunde as $n => $b) {
        if ($b === null) { continue; }
        if (!is_array($b) || !isset($b[0], $b[1]) || !is_numeric($b[0]) || !is_scalar($b[1])) {
            $b = array(4, gesund_t('ABSTURZ', 'Befund ' . $n));
        }
        $s = (int) $b[0];
        $t = gesund_klartext($b[1]);
        if ($s === 5 || $t === '') { continue; }
        if (preg_match('/\A(?:' . implode('|', $anfang) . ') (?=.)/u', $t, $m) === 1) {
            if (isset($gesagt[$m[0]])) { $t = substr($t, strlen($m[0])); }
            $gesagt[$m[0]] = true;
        }
        if (!isset($texte[$s])) { $s = 4; }
        if (preg_match('/[.!?…]\z/u', $t) !== 1) { $t .= '.'; }
        if (!in_array($t, $texte[$s], true)) { $texte[$s][] = $t; }
    }
    foreach (array(3, 4, 6) as $s) {
        if ($texte[$s]) { return array($s, implode(' ', array_merge($texte[3], $texte[4], $texte[6]))); }
    }
    $gut = gesund_klartext($gut);
    return array(5, $gut !== '' ? $gut : gesund_t('GUT'));
}

/** Fakten der Linie und gemeinsame Pruefungen zusammen: array(Stufe, Text). Auch fuer die Oberflaeche. */
function gesund_gesamt(array $lage, $wurzel, $ordner, array $takte = array())
{
    $b = array('ordner' => gesund_b_ordner($wurzel, $ordner)) + (isset($lage['befunde']) && is_array($lage['befunde']) ? array_values($lage['befunde']) : array());
    $b[] = gesund_b_takt($wurzel, $ordner, $takte);
    list(, $seit) = gesund_marke($wurzel, $ordner);
    if ($seit >= GESUND_MARKE_GILT) { $b[] = array(4, gesund_t('UPDATE_HAENGT', gesund_dauer($seit))); }
    if (!array_key_exists('bereit', $lage) || $lage['bereit']) {
        $weg = isset($lage['mqtt']) ? (string) $lage['mqtt'] : '';
        $gw = gesund_b_gateway($wurzel, $weg);
        $b[] = $gw;
        if ($weg !== '' && $gw === null && isset($lage['haken']) && is_array($lage['haken'])) {
            $b[] = gesund_b_haken($wurzel, $lage['haken']);
        }
        $b[] = gesund_b_bruecke($wurzel . '/bin/plugins/' . $ordner);
    }
    return gesund_urteil($b, isset($lage['gut']) ? $lage['gut'] : '');
}

/* ------------------------------------------------ Ablauf (bin/healthcheck) */

/** Die Antwort an LoxBerry, genau einmal; danach ist der Lauf zu Ende. */
function gesund_antwort(array $g, $stufe, $text, $beenden = true)
{
    if (!empty($GLOBALS['gesund_geantwortet'])) { return; }
    $GLOBALS['gesund_geantwortet'] = true;
    while (ob_get_level() > 0) { ob_end_clean(); }
    $a = array('desc' => gesund_klartext($g['name']));
    if ($stufe !== null) {
        $text = gesund_klartext($text);
        // Die Benachrichtigung reiht nur die Texte aneinander, ohne Namen des Plugins.
        if ((int) $stufe === 3 && strpos($text, $a['desc'] . ':') !== 0) { $text = $a['desc'] . ': ' . $text; }
        if (preg_match('/^.{' . GESUND_TEXT_MAX . '}/us', $text, $m) === 1 && $m[0] !== $text) { $text = $m[0] . ' …'; }
        $a['status'] = (int) $stufe;
        $a['result'] = $text;
        if (!empty($g['url'])) { $a['url'] = $g['url']; }
    }
    echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    // Was die Bibliothek beim Beenden noch ausgibt, haengte sonst am JSON.
    ini_set('display_errors', '0');
    ob_start(function () { return ''; });
    if ($beenden) { exit(0); }
}

/** Nur Art und Fundstelle: Meldungen und Aufrufwerte koennen Zugangsdaten tragen. */
function gesund_stelle($art, $datei, $zeile)
{
    return $art . ' in ' . basename((string) $datei) . ':' . (int) $zeile;
}

function gesund_absturz(array $g)
{
    if (!empty($GLOBALS['gesund_geantwortet'])) { return; }
    $e = error_get_last();
    $hart = $e && ($e['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR));
    $wo = $hart ? gesund_stelle($e['type'] === E_PARSE ? 'ParseError' : 'Error', $e['file'], $e['line']) : 'exit';
    gesund_antwort($g, 3, gesund_t('ABSTURZ', $wo), false);
}

/** Vor dem Laden der Bibliothek: Titel, Upgrade-Marke, Vollstaendigkeit. Liefert die zu ladenden Dateien in 'laden'. */
function gesund_beginn($bin, $was)
{
    $ordner = basename($bin);
    $wurzel = basename(dirname($bin)) === 'plugins' ? dirname(dirname(dirname($bin))) : '';
    if ($wurzel !== '' && !is_file($wurzel . '/config/system/general.json')) { $wurzel = ''; }
    $g = array('bin' => $bin, 'ordner' => $wurzel !== '' ? $ordner : '', 'wurzel' => $wurzel, 'name' => $ordner,
        'url' => '', 'laden' => array(), 'lage' => '', 'takt' => array(), 'vorher' => null);
    register_shutdown_function(function () use (&$g) { gesund_absturz($g); });
    putenv('LBLANG=' . gesund_sprache($wurzel));

    $l = is_file($bin . '/gesund_linie.php') ? require $bin . '/gesund_linie.php' : null;
    if (is_array($l) && isset($l['name'])) { $g['name'] = (string) $l['name']; }
    if (strtolower($was) === 'title') { gesund_antwort($g, null, ''); }
    if ($wurzel === '') { gesund_antwort($g, 0, gesund_t('UNBEKANNT')); }
    if (is_file($wurzel . '/webfrontend/htmlauth/plugins/' . $ordner . '/index.php')) {
        $g['url'] = '/admin/plugins/' . $ordner . '/index.php';
    }
    list($update) = gesund_marke($wurzel, $ordner);
    if ($update) { gesund_antwort($g, 6, gesund_t('UPDATE')); }
    if (!is_array($l) || empty($l['bibliothek']) || empty($l['lage'])) {
        gesund_antwort($g, 3, gesund_t('UNVOLLSTAENDIG', 'gesund_linie.php'));
    }
    list($baum, $datei) = array_pad(explode('/', (string) $l['bibliothek'], 2), 2, '');
    $lib = $baum === 'bin' ? $bin . '/' . $datei : $wurzel . '/webfrontend/' . $baum . '/plugins/' . $ordner . '/' . $datei;
    if ($datei === '' || !is_file($lib)) { gesund_antwort($g, 3, gesund_t('UNVOLLSTAENDIG', basename($lib))); }
    $k = gesund_b_konfig_datei($wurzel, $ordner, isset($l['konfig']) && is_array($l['konfig']) ? $l['konfig'] : array());
    if ($k !== null) {
        list($stufe, $satz) = gesund_urteil(array($k, gesund_b_ordner($wurzel, $ordner)));
        gesund_antwort($g, $stufe, $satz);
    }
    foreach (empty($l['sdk']) ? array() : array('loxberry_system.php', 'loxberry_io.php') as $f) {
        if (stream_resolve_include_path($f) !== false) { $g['laden'][] = $f; }
    }
    $g['laden'][] = $lib;
    $g['lage'] = $l['lage'];
    $g['takt'] = isset($l['takt']) && is_array($l['takt']) ? $l['takt'] : array();
    $g['vorher'] = isset($l['vorher']) ? $l['vorher'] : null;
    return $g;
}

function gesund_ende(array $g)
{
    try {
        if (is_callable($g['vorher'])) { call_user_func($g['vorher']); }
        if (!is_callable($g['lage'])) { gesund_antwort($g, 3, gesund_t('UNVOLLSTAENDIG', (string) $g['lage'] . '()')); }
        $lage = call_user_func($g['lage']);
        if (!is_array($lage) || !isset($lage['befunde']) || !is_array($lage['befunde'])) {
            gesund_antwort($g, 3, gesund_t('ABSTURZ', (string) $g['lage'] . '()'));
        }
        list($stufe, $text) = gesund_gesamt($lage, $g['wurzel'], $g['ordner'], $g['takt']);
    } catch (Throwable $e) {
        $stufe = 3;
        $text = gesund_t('ABSTURZ', gesund_stelle(get_class($e), $e->getFile(), $e->getLine()));
    }
    gesund_antwort($g, $stufe, $text);
}

/* ------------------------------------------------------------- Selbsttest */

/** Schreibt nur in einen eigenen Zeitordner und raeumt ihn ab. Rueckgabe array(Faelle, Fehlschlaege, Zeilen). */
function gesund_selbsttest()
{
    $n = 0; $f = 0; $z = array();
    $pruef = function ($name, $ist, $soll) use (&$n, &$f, &$z) {
        $n++;
        if ($ist === $soll) { return; }
        $f++;
        $z[] = 'FEHL ' . $name . ': ist ' . var_export($ist, true) . ', soll ' . var_export($soll, true);
    };
    $alt = getenv('LBLANG');
    putenv('LBLANG=de');
    $w = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/gesund_selbsttest_' . getmypid() . '_' . mt_rand(1000, 9999);
    $leg = function ($rel, $inhalt) use ($w) {
        if (!is_dir(dirname($w . '/' . $rel))) { @mkdir(dirname($w . '/' . $rel), 0700, true); }
        file_put_contents($w . '/' . $rel, $inhalt);
    };
    foreach (gesund_texte() as $id => $t) {
        $p = function ($s) { preg_match_all('/%(?:\d\$)?[sd]/', $s, $m); sort($m[0]); return $m[0]; };
        $pruef('Text ' . $id, array(count($t), $t[0] !== '' && $t[1] !== '', $p($t[0]) === $p($t[1])), array(2, true, true));
    }
    $pruef('Rang 3 vor 4 vor 6', gesund_urteil(array(array(6, 'c'), null, array(4, 'b.'), array(3, 'a'), array(4, 'b')), 'gut'), array(3, 'a. b. c.'));
    $pruef('Rang 6 schlaegt 5', gesund_urteil(array(array(5, 'x'), array(6, 'c')), 'gut'), array(6, 'c.'));
    $auf = gesund_t('HOCHFAHREN', '2 min', '');
    $pruef('Einleitung nur einmal', gesund_urteil(array(array(6, $auf . 'A.'), array(6, $auf . 'B.'), array(6, gesund_t('HOCHFAHREN', '3 min', 'C.')))),
        array(6, 'Der LoxBerry läuft erst seit 2 min. A. B. Der LoxBerry läuft erst seit 3 min. C.'));
    $pruef('nichts zu beanstanden', gesund_urteil(array(null, array(5, 'x')), 'gut'), array(5, 'gut'));
    $pruef('ohne Satz', gesund_urteil(array()), array(5, 'In Ordnung.'));
    $pruef('unbekannte Stufe wird Warnung', gesund_urteil(array(array(1, 'x')))[0], 4);
    $pruef('Auszeichnung', gesund_klartext('<b>A</b> &amp; <a href="x">B</a><br>C'), 'A & B C');
    $pruef('Markup aus Namen', gesund_klartext('WLAN &lt;img src=x onerror=alert(1)&gt; <5 min'), 'WLAN ‹img src=x onerror=alert(1)› ‹5 min');
    $pruef('kein gueltiges UTF-8', gesund_klartext("a\xffb\n c"), 'a?b c');
    $pruef('mehrfach kodiert', gesund_klartext('&amp;amp;lt;img&amp;amp;gt; A&#60B Haus & Hof'), '‹img› A＆#60B Haus & Hof');
    $pruef('Entitaet ohne Semikolon', gesund_klartext('&amp;#60a x&ltb B&O'), '＆#60a x＆ltb B＆O');
    $pruef('Dauer', array(gesund_dauer(119), gesund_dauer(120), gesund_dauer(7200), gesund_dauer(16200), gesund_dauer(36100), gesund_dauer(172800)),
        array('119 s', '2 min', '2 h', '4 h 30 min', '10 h', '2 Tagen'));
    $pruef('Aufzaehlung', gesund_aufzaehlung(array('a', 'b', 'b', 'c'), 2), 'a, b und 1 weitere');
    gesund_laufzeit(1000000);
    $pruef('Dienst', array(gesund_b_dienst(true, true), gesund_b_dienst(true, false)[0], gesund_b_dienst(false, false)[0], gesund_b_dienst(false, true)), array(null, 3, 6, null));
    $pruef('stumm', array(gesund_b_stumm(array()), gesund_b_stumm(array('a'))[0]), array(null, 4));
    $pruef('Befund falsch geformt', array(gesund_urteil(array(array('x'), null))[0], gesund_urteil(array(3, 'Satz'))[0]), array(4, 4));
    $pruef('Alter gut', gesund_b_alter('ABRUF', 100, 600), null);
    $pruef('Alter Warnung', gesund_b_alter('ABRUF', 400, 600, 300)[0], 4);
    $pruef('Alter Fehler', gesund_b_alter('ABRUF', 7200, 600), array(3, 'Letzter gelungener Abruf vor 2 h, erwartet nach höchstens 10 min.'));
    $pruef('Alter nie', gesund_b_alter('LAUF', -1, 600), array(4, 'Noch kein Lauf im Hintergrund.'));
    $pruef('Alter nie, lange gelaufen', gesund_b_alter('ABRUF', -1, 600, null, 700)[0], 3);
    $pruef('Alter nie, eben gestartet', gesund_b_alter('ABRUF', -1, 600, 300, 200), array(6, 'Der Dienst läuft seit 3 min. Noch kein gelungener Abruf.'));
    $pruef('Alter nie, ueber der Warnschwelle', gesund_b_alter('ABRUF', -1, 600, 300, 400)[0], 4);
    $pruef('Alter alt, eben gestartet', gesund_b_alter('ABRUF', 9000, 600, null, 30), array(6, 'Der Dienst läuft seit 30 s. Letzter gelungener Abruf vor 2 h 30 min.'));
    $pruef('Alter frisch, eben gestartet', gesund_b_alter('ABRUF', 500, 600, null, 30), null);
    $pruef('Alter alt, zwischen Warnung und Grenze gestartet', gesund_b_alter('ABRUF', 9000, 600, 300, 400)[0], 4);
    $pruef('Nachsicht hoechstens ein Tag', gesund_b_alter('ABRUF', 900000, 600000, null, 90000)[0], 3);
    $pruef('Alter alt, laeuft lange', gesund_b_alter('ABRUF', 9000, 600, null, 8000)[0], 3);
    gesund_laufzeit(90);
    $pruef('Alter alt, LoxBerry eben gestartet', gesund_b_alter('LAUF', 9000, 600), array(6, 'Der LoxBerry läuft erst seit 90 s. Letzter Lauf im Hintergrund vor 2 h 30 min.'));
    $pruef('Alter nie, LoxBerry eben gestartet', gesund_b_alter('LAUF', -1, 600)[0], 6);
    $pruef('Dienst, LoxBerry eben gestartet', array(gesund_b_dienst(true, false)[0], gesund_b_dienst(true, true), gesund_b_stumm(array('a'))[0]), array(6, null, 6));
    gesund_laufzeit(600);
    $pruef('Dienst, LoxBerry laeuft', gesund_b_dienst(true, false)[0], 3);
    gesund_laufzeit(false);
    $pruef('Dateialter', array(gesund_dateialter($w . '/fehlt'), gesund_dateialter('')), array(-1, -1));
    $leg('zeit', 'x');
    touch($w . '/zeit', time() + 9000);
    $pruef('Dateialter Zukunft', gesund_dateialter($w . '/zeit'), 0);
    $ko = array();
    foreach (array('fehlt' => null, 'leer' => '', 'nichts' => '{}', 'gut' => '{"a":1}', 'kaputt' => '{kaputt') as $name => $inhalt) {
        foreach (array('ohne' => null, 'zweit' => '{"a":1}', 'zweit_leer' => '{}', 'zweit_werte_leer' => '{"a":"","b":{"c":""}}') as $zn => $zi) {
            foreach (array('config/plugins/o/x.json' => $inhalt, 'config/plugins/o.backup.json' => $zi) as $rel => $i) {
                if ($i === null) { @unlink($w . '/' . $rel); } else { $leg($rel, $i); }
            }
            $b = gesund_b_konfig_datei($w, 'o', array('x.json' => '.backup.json'));
            $ko[] = $b === null ? 0 : ($b[1] === gesund_t('KONFIG') ? 1 : 2);
        }
    }
    $pruef('Einstellungsdatei', implode('', array_map('strval', $ko)), '0200' . '0200' . '0200' . '0000' . '1211');
    $cfg = array();
    foreach (array("; Kopf\n[A]\nB=1\n", "# Kopf\r\nport 12004\r\n", "# Kopf\n[A]\n\n", "\0\0\0\0", "B=1\n\0\0", '%&/', '') as $i) {
        $leg('config/plugins/o/x.cfg', $i);
        $cfg[] = gesund_konfig_lage($w . '/config/plugins/o/x.cfg');
    }
    $pruef('Einstellungsdatei cfg', $cfg, array(1, 1, 0, 2, 2, 2, 0));
    $conf = array();
    foreach (array("{\n  \"meters\": []\n}\n", '{}', '{"meters": [', "port 12004\n") as $i) {
        $leg('config/plugins/o/x.conf', $i);
        $conf[] = gesund_konfig_lage($w . '/config/plugins/o/x.conf');
    }
    $pruef('Einstellungsdatei conf', $conf, array(1, 0, 2, 1));
    $pruef('Autostart', array_map('gesund_autostart', array(null, '', 1, '1', true, 'enabled', 0, '0', false, 'false', array())),
        array(true, true, true, true, true, true, false, false, false, false, false));
    $abo = gesund_abos(array('Subscriptions' => array(array('Id' => 'a/b', 'Noncached' => 'true'), array('Id' => 'a/c'), 'x', array('Id' => ''))));
    $pruef('Abos', $abo, array('a/b' => true, 'a/c' => false));
    $pruef('Abos unlesbar', gesund_abos(null), null);
    $soll = array(array('thema' => 'a/b', 'name' => 'a_b', 'noncached' => false), array('thema' => 'a/c', 'name' => 'a_c', 'noncached' => true),
        array('thema' => 'a/d', 'name' => 'a_d', 'noncached' => false));
    $pruef('Abgleich', gesund_haken_abgleich($soll, $abo), array(0, array('a_d'), array('a_c'), array('a_b'), 2, 3));

    $general = function ($m) use ($leg) { $leg('config/system/general.json', json_encode(array('Base' => array('Lang' => 'de'), 'Mqtt' => $m))); };
    $gut = array('Gatewayversion' => 2, 'Udpinport' => '11884', 'Gatewayautostart' => 1);
    $general($gut);
    $leg('config/system/subscriptions.json', json_encode(array('Subscriptions' => array(array('Id' => 'a/b', 'Noncached' => false)))));
    $pruef('Gateway gut', gesund_b_gateway($w, 'udp'), null);
    $pruef('MQTT aus', gesund_b_gateway($w, ''), null);
    $pruef('Haken fehlen: Hinweis', gesund_b_haken($w, $soll)[0], 6);
    $pruef('Haken vollstaendig', gesund_b_haken($w, array($soll[0])), null);
    $leg('config/system/subscriptions.json', json_encode(array('Subscriptions' => array(array('Id' => 'a/b', 'Noncached' => true)))));
    $pruef('Noncached zu viel ist kein Hinweis', gesund_b_haken($w, array($soll[0])), null);
    $general(array('Gatewayversion' => 1) + $gut);
    $pruef('Gateway V1 braucht keine Haken', gesund_b_haken($w, $soll), null);
    $general(array('Udpinport' => '') + $gut);
    $pruef('kein UDP', array(gesund_b_gateway($w, 'udp')[0], gesund_b_gateway($w, 'broker')), array(4, null));
    $general(array_diff_key($gut, array('Gatewayautostart' => 1)));
    $pruef('Autostart ohne Angabe', gesund_b_gateway($w, 'broker'), null);
    $general(array('Gatewayautostart' => 0) + $gut);
    $pruef('kein Autostart', gesund_b_gateway($w, 'broker')[0], 4);
    $general(array());
    $pruef('kein Gateway', gesund_b_gateway($w, 'udp')[0], 4);
    $general($gut);

    $leg('data/system/plugindatabase.json', json_encode(array('plugins' => array('m' => array('folder' => 'ordner', 'name' => 'Name')))));
    $pruef('Takt fehlt', gesund_b_takt($w, 'ordner', array('cron.01min'))[0], 3);
    $leg('data/system/plugindatabase.json', "{\"plugins\":{\"f\":{\"author\":\"M\xfcller\"},\"m\":{\"folder\":\"ordner\",\"name\":\"Name\"}}}");
    $pruef('fremdes Byte in der Plugin-Datenbank', gesund_pluginname($w, 'ordner'), 'Name');
    $pruef('Takt ohne Angabe', gesund_b_takt($w, 'ordner', array()), null);
    $pruef('Takt, Ordner unbekannt', gesund_b_takt($w, 'fremd', array('cron.01min')), null);
    if (DIRECTORY_SEPARATOR === '/') {
        $leg('system/cron/cron.01min/Name', "#!/bin/sh\n");
        chmod($w . '/system/cron/cron.01min/Name', 0644);
        $pruef('Takt nicht ausfuehrbar', gesund_b_takt($w, 'ordner', array('cron.01min'))[0], 3);
        chmod($w . '/system/cron/cron.01min/Name', 0755);
        $pruef('Takt da', gesund_b_takt($w, 'ordner', array('cron.01min')), null);
    }
    $leg('data/plugins/ordner/x', '');
    $pruef('Ordner beschreibbar', array(gesund_b_ordner($w, 'ordner'), gesund_b_ordner($w, 'gibt_es_nicht', 0)), array(null, null));
    $pruef('Karte voll', array(gesund_b_ordner($w, 'ordner', 65535), gesund_b_ordner($w, 'ordner', 65536)), array(array(4, gesund_t('ORDNER_DATEN')), null));
    $leg('config/plugins/ordner/x', '');
    $pruef('Karte voll, beide Ordner', gesund_b_ordner($w, 'ordner', 0), array(4, gesund_t('ORDNER_BEIDE')));
    if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
        chmod($w . '/config/plugins/ordner', 0500);
        $r = gesund_gesamt(array('befunde' => array(array(4, 'a'))), $w, 'ordner');
        $pruef('Konfigurationsordner gesperrt', $r, array(4, gesund_t('ORDNER_KONFIG') . ' a.'));
        chmod($w . '/config/plugins/ordner', 0700);
    }
    $pruef('keine Marke', gesund_marke($w, 'ordner'), array(false, -1));
    $jetzt = time();
    foreach (array('frisch' => array((string) ($jetzt - 10), array(true, 10)), 'alt' => array((string) ($jetzt - 4000), array(false, 4000)),
                 'Zukunft' => array((string) ($jetzt + 500), false), 'Vorlauf' => array((string) ($jetzt + 200), array(true, 0)),
                 'leer' => array('', false)) as $name => $m) {
        $leg('data/plugins/ordner.upgrade_laeuft', $m[0]);
        $ist = gesund_marke($w, 'ordner', $jetzt);
        $pruef('Marke ' . $name, is_array($m[1]) ? $ist : $ist[0], $m[1]);
    }
    $leg('data/plugins/ordner.upgrade_laeuft', (string) ($jetzt - 4000));
    $r = gesund_gesamt(array('befunde' => array(), 'mqtt' => 'udp', 'haken' => $soll), $w, 'ordner');
    $pruef('Gesamt: alte Marke vor Haken', array($r[0], strpos($r[1], 'Eine Aktualisierung') === 0, strpos($r[1], 'a_d') !== false), array(4, true, true));
    $pruef('Dienstknopf, alte Marke', gesund_dienst_sperre($w, 'ordner'), '');
    $leg('data/plugins/ordner.upgrade_laeuft', (string) $jetzt);
    $pruef('Dienstknopf, frische Marke', array(gesund_dienst_sperre($w, 'ordner') !== '', gesund_dienst_sperre($w, 'ordner', 'start') !== '',
        gesund_dienst_sperre($w, 'ordner', 'stop'), gesund_dienst_sperre('', 'ordner')), array(true, true, '', ''));
    unlink($w . '/data/plugins/ordner.upgrade_laeuft');
    $pruef('Dienstknopf, keine Marke', gesund_dienst_sperre($w, 'ordner'), '');
    $pruef('Gesamt: nicht eingerichtet', gesund_gesamt(array('bereit' => false, 'befunde' => array(gesund_b_einrichten()), 'mqtt' => 'udp', 'haken' => $soll), $w, 'ordner'),
        array(6, 'Noch nicht eingerichtet.'));
    $pruef('Gesamt: gut', gesund_gesamt(array('befunde' => array(null), 'gut' => gesund_gut('ABRUF', 180), 'mqtt' => 'udp', 'haken' => array($soll[0])), $w, 'ordner'),
        array(5, 'In Ordnung. Letzter gelungener Abruf vor 3 min.'));
    putenv('LBLANG=en');
    $pruef('englisch', gesund_gut('ABRUF', 180), 'OK. Last successful retrieval 3 min ago.');
    putenv('LBLANG');
    $pruef('Sprache aus general.json', gesund_sprache($w), 'de');
    putenv($alt === false ? 'LBLANG' : 'LBLANG=' . $alt);

    $weg = function ($d) use (&$weg) {
        foreach (array_diff((array) @scandir($d), array('.', '..')) as $e) {
            is_dir($d . '/' . $e) ? $weg($d . '/' . $e) : @unlink($d . '/' . $e);
        }
        @rmdir($d);
    };
    $weg($w);
    $pruef('Zeitordner abgeraeumt', is_dir($w), false);
    return array($n, $f, $z);
}

}

if (PHP_SAPI === 'cli' && isset($argv[0], $argv[1]) && $argv[1] === '--selbsttest' && realpath($argv[0]) === realpath(__FILE__)) {
    list($gesund_n, $gesund_f, $gesund_z) = gesund_selbsttest();
    echo implode("\n", $gesund_z), $gesund_z ? "\n" : '';
    printf("Healthcheck-Modul %s: %d Faelle geprueft, %d Fehlschlaege.\n", GESUND_FASSUNG, $gesund_n, $gesund_f);
    exit($gesund_f === 0 ? 0 : 1);
}
