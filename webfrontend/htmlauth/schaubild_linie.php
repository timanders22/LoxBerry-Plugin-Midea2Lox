<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('mi_config_read')) { require_once __DIR__ . '/mi_lib.php'; }
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('mi_schaubild')) {

/** Die zuletzt vom Dienst abgelegten Werte je Geraet (data/werte.json). */
function mi_schaubild_werte()
{
    $f = mi_paths()['werte'];
    $d = is_readable($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($d) && isset($d['geraete']) && is_array($d['geraete']) ? $d['geraete'] : array();
}

/** Name der Auswahl (kuehlen, leise ...) zu dem Wort, das der Dienst meldet. */
function mi_schaubild_wahl($befehl, $wort)
{
    $t = mi_mqtt_befehle_python();
    foreach (is_array($t) && isset($t[$befehl]) && is_string($wort) ? $t[$befehl]['karte'] : array() as $name => $udp) {
        if (strcasecmp($udp, 'ac.' . $wort) === 0) { return (string) $name; }
    }
    return null;
}

function mi_schaubild_auswahl($befehl)
{
    $aus = array();
    $t = mi_mqtt_befehle_python();
    foreach (is_array($t) && isset($t[$befehl]) ? $t[$befehl]['werte'] : array() as $w) { $aus[$w] = mi_t('BILD.W_' . strtoupper($w)); }
    return $aus;
}

function mi_schaubild()
{
    $c = mi_config_read();
    $geraete = mi_devices();
    $alle = mi_schaubild_werte();
    $jetzt = time();
    $stand = null;
    $ringe = array();
    $karten = array();
    $regler = array();
    foreach ($geraete as $i => $g) {
        $id = (string) $g['id'];
        $name = mi_geraetename($g);
        $w = isset($alle[$id]) && is_array($alle[$id]) ? $alle[$id] : array();
        $z = function ($k, $ab) use ($w) { return isset($w[$k]) && is_numeric($w[$k]) && (float) $w[$k] >= $ab ? (float) $w[$k] : null; };
        if (isset($w['ts'])) { $stand = max((int) $stand, (int) $w['ts']); }
        $da = isset($w['online']) && (int) $w['online'] === 1;
        $an = $z('power_state', 0);
        $raum = $z('indoor_temperature', -60);
        $soll = $z('target_temperature', 0);
        $aussen = $z('outdoor_temperature', -60);
        $art = mi_schaubild_wahl('betriebsart', isset($w['operational_mode']) ? $w['operational_mode'] : null);
        $lage = !$w ? mi_t('BILD.UNBEKANNT') : (!$da ? mi_t('BILD.WEG') : ($an === null ? '' : ($an > 0 ? ($art !== null ? mi_t('BILD.W_' . strtoupper($art)) : mi_t('BILD.AN')) : mi_t('BILD.AUS'))));
        if ($raum !== null) {
            $m = array();
            if ($soll !== null) { $m[] = array('name' => mi_t('BILD.SOLL'), 'wert' => $soll); }
            if ($aussen !== null) { $m[] = array('name' => mi_t('BILD.AUSSEN'), 'wert' => $aussen); }
            $grenzen = array_merge(array($raum), array_column($m, 'wert'));
            $ringe[] = array('name' => $name, 'unter' => $lage, 'wert' => $raum, 'einheit' => '°C', 'stellen' => 1, 'min' => min(10, floor(min($grenzen))), 'max' => max(35, ceil(max($grenzen))), 'marken' => $m) + ($an > 0 ? array() : array('art' => 'grau'));
        }
        $werte = array();
        $L = array('t' => 'mi_t');
        if ($raum !== null) { $werte[] = array(mi_t('BILD.RAUM'), schaubild_zahl($raum, 1, $L) . ' °C'); }
        if ($z('indoor_humidity', 0) !== null) { $werte[] = array(mi_t('BILD.FEUCHTE'), schaubild_zahl($z('indoor_humidity', 0), 0, $L) . ' %'); }
        if ($z('real_time_power_usage', 0) !== null) { $werte[] = array(mi_t('BILD.LEISTUNG'), schaubild_zahl($z('real_time_power_usage', 0), 0, $L) . ' W'); }
        $ids = array();
        foreach (array('soll', 'ein', 'betriebsart', 'luefter') as $b) {
            if (count($regler) >= 12 || (count($geraete) > 3 && ($b === 'betriebsart' || $b === 'luefter'))) { continue; }
            $r = array('id' => 'g' . $i . '_' . $b, 'name' => mi_t('BILD.B_' . strtoupper($b)), 'befehl' => '{geraet}/' . $b, 'teile' => array('geraet' => $id), 'frage' => mi_t('BILD.FRAGE'));
            if ($b === 'soll') { $r += array('min' => 16, 'max' => 30, 'schritt' => 0.5, 'stellen' => 1, 'einheit' => '°C', 'wert' => $soll); }
            elseif ($b === 'ein') { $r += array('wert' => $an === null ? null : ($an > 0 ? '1' : '0')); }
            else { $r += array('werte' => mi_schaubild_auswahl($b), 'wert' => $b === 'luefter' ? mi_schaubild_wahl($b, isset($w['fan_speed']) ? $w['fan_speed'] : null) : $art); }
            $regler[] = $r;
            $ids[] = $r['id'];
        }
        $karten[] = array('name' => $name, 'text' => $lage, 'lage' => !$w || !$da ? 'weg' : ($an > 0 ? 'an' : 'aus'), 'werte' => $werte, 'regler' => $ids);
    }
    $spuren = array();
    list(, $vk) = mi_vorkuehlen_lage($c);
    $heute = strtotime('today 00:00');
    $namen = array();
    foreach ($geraete as $g) { $namen[(string) $g['id']] = mi_geraetename($g); }
    foreach ((array) mi_vk_lesen(mi_cfg($c, 'vorkuehlen', '')) as $id => $k) {
        if ((string) $k['ein'] !== '1' || !isset($namen[$id])) { continue; }
        $s = is_array($vk) && isset($vk['geraete'][$id]) && is_array($vk['geraete'][$id]) ? $vk['geraete'][$id] : array();
        $strecken = array(array('von' => $heute + 3600 * (int) $k['von'], 'bis' => $heute + 3600 * (int) $k['bis'], 'art' => 'plan', 'text' => sprintf(mi_t('BILD.VK_TEXT'), (int) $k['ab'], (int) $k['soll'])));
        if (!empty($s['laeuft_seit'])) { $strecken[] = array('von' => max($heute, (int) $s['laeuft_seit']), 'bis' => $jetzt, 'art' => 'gut', 'text' => mi_t('BILD.VK_LAEUFT')); }
        $spuren[] = array('name' => $namen[$id], 'unter' => !empty($s['laeuft_seit']) ? mi_t('BILD.VK_LAEUFT') : '', 'strecken' => $strecken);
    }
    $takt = (int) mi_cfg($c, 'abfragetakt', '0');
    return array('stand' => $stand, 'alt_ab' => $takt > 0 ? max(300, 3 * $takt) : 3600, 'hinweis' => $geraete && $takt === 0 ? mi_t('BILD.X_TAKT') : '',
        'teile' => array(
            array('art' => 'ring', 'id' => 'raeume', 'titel' => mi_t('BILD.T_RAUM'), 'ringe' => $ringe, 'leer' => mi_t($geraete ? 'BILD.LEER_WERTE' : 'BILD.LEER_GERAETE')),
            array('art' => 'karten', 'id' => 'geraete', 'titel' => mi_t('BILD.T_GERAETE'), 'karten' => $karten, 'leer' => mi_t('BILD.LEER_GERAETE')),
            array('art' => 'zeitleiste', 'id' => 'vorkuehlen', 'titel' => mi_t('BILD.T_VK'), 'text' => mi_t('BILD.X_VK'), 'von' => $heute, 'bis' => $heute + 86400, 'jetzt' => $jetzt, 'spuren' => $spuren,
                'legende' => array('plan' => mi_t('BILD.VK_FENSTER'), 'gut' => mi_t('BILD.VK_LAEUFT')), 'leer' => mi_t('BILD.LEER_VK'))),
        'regler' => $regler);
}

/** Ein Befehl an den eigenen Dienst: derselbe Weg wie aus Loxone und aus dem Reiter Test. */
function mi_schaubild_senden($id, $wort)
{
    if (!in_array((string) $id, array_map('strval', array_column(mi_devices(), 'id')), true)) { return array(false, mi_t('UI.SCHALT_ID_UNBEKANNT')); }
    $paket = $id . ' ' . $wort;
    $s = @fsockopen('udp://127.0.0.1', (int) mi_cfg(mi_config_read(), 'UDP_PORT', '7013'), $nr, $text, 3);
    $n = $s ? @fwrite($s, $paket) : false;
    if ($s) { fclose($s); }
    return $n === strlen($paket) ? array(true, '') : array(false, mi_t('UI.SCHALT_NICHT_GESENDET'));
}

function mi_schaubild_befehle()
{
    $aus = array();
    foreach ((array) mi_mqtt_befehle_python() as $name => $b) {
        if (!in_array($name, array('ein', 'betriebsart', 'luefter', 'soll'), true)) { continue; }
        $e = array('art' => $b['art'], 'eingreifend' => $b['eingreifend']);
        if ($b['art'] === 'zahl') { list($e['min'], $e['max']) = array_map('intval', explode('..', $b['werte'][0])); }
        if ($b['art'] === 'auswahl') { $e['werte'] = $b['werte']; }
        $karte = $b['karte'];
        $e['tun'] = function ($w, $t) use ($karte) {
            return mi_schaubild_senden($t['geraet'], isset($karte[$w]) ? $karte[$w] : str_replace('<v>', $w, $karte['<v>']));
        };
        $aus['{geraet}/' . $name] = $e;
    }
    return array('befehle' => $aus, 'einstellungen' => function () { return array('praefix' => mi_mqtt_topic()); });
}

function mi_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'mi_t',
        'titel' => 'Midea2Lox',
        'bild' => 'mi_schaubild',
        'cfg' => function () {
            $c = mi_config_read();
            return array('schaubild' => array('takt' => $c['schaubild_takt'], 'steuern' => $c['schaubild_steuern']));
        },
        'speichern' => function ($block) {
            $c = mi_config_read();
            $c['schaubild_takt'] = (string) $block['takt'];
            $c['schaubild_steuern'] = (string) $block['steuern'];
            return mi_config_write($c) ? true : mi_t('BILD.F_SPEICHERN');
        },
        'befehle' => 'mi_schaubild_befehle',
        'sperre' => function ($befehl, $wert) {
            list($alter) = mi_lebenszeichen();
            return $alter === null || $alter > 180 ? mi_t('BILD.G_DIENST') : '';
        },
    );
    return $L;
}

}
return mi_schaubild_linie();
