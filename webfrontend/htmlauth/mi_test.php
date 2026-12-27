<?php
/**
 * Midea2Lox - die Aktionen und Pruefungen des Reiters Test
 */

require_once __DIR__ . '/mi_lib.php';

function mi_block($text)
{
    return '<div class="sm-log">' . mi_e($text) . '</div>';
}

/**
 * 4.5.28 (Entscheidung des Hausherrn 15.11.2026, "Ja, nennen und stehen lassen"): Nennt das Ergaenzen fehlender
 * Einstellungen eine unbekannte Einstellung mit Namen, laesst es sie stehen, und bleibt ihr Wert aus der Meldung?
 *
 * Gemessen mit Wirkung an einer PROBEDATEI in einem eigenen Ordner unter dem temporaeren Verzeichnis, nicht an der
 * echten Konfiguration: die Vorgaben ohne abfragetakt und eine unbekannte Einstellung mit Wert. Gerufen wird derselbe
 * Kern wie beim Seitenaufruf (mi_cfg_vervollstaendigen_datei(), Satz mi_cfg_ergaenzt_satz()). Danach werden
 * Probedatei und Ordner entfernt. Rueckgabe: array(1 | 0 | 2, Text) - 2 heisst nicht feststellbar.
 */
function mi_vervollstaendigen_probe()
{
    $ord = rtrim(sys_get_temp_dir(), '/\\') . '/mi_vprobe_' . getmypid() . '_' . mt_rand(100000, 999999);
    if (!@mkdir($ord, 0700)) {
        return array(2, sprintf(mi_t('UI.ERG_FREMD_NICHT'), mi_e($ord)));
    }
    $cfg = $ord . '/midea2lox.cfg';
    $name = 'zz_probe_unbekannt';
    $wert = 'ProbeWert' . mt_rand(100000, 999999);
    $d = mi_vorgaben();
    unset($d['abfragetakt']);
    $z = "[default]\n";
    foreach ($d as $k => $v) { $z .= $k . '=' . $v . "\n"; }
    $z .= $name . '=' . $wert . "\n";
    $erg = (@file_put_contents($cfg, $z) === strlen($z)) ? mi_cfg_vervollstaendigen_datei($cfg) : null;
    $satz = is_array($erg) ? mi_cfg_ergaenzt_satz($erg[1], $erg[2], $erg[3]) : '';
    $nach = is_file($cfg) ? mi_ini_lesen($cfg) : null;
    foreach (glob($ord . '/*') ?: array() as $f) {
        if (is_file($f)) { @unlink($f); }
    }
    @rmdir($ord);
    if (!is_array($erg)) {
        return array(2, sprintf(mi_t('UI.ERG_FREMD_NICHT'), mi_e($ord)));
    }
    $default = (is_array($nach) && isset($nach['default']) && is_array($nach['default'])) ? $nach['default'] : array();
    $mangel = array();
    if (strpos($satz, $name) === false) { $mangel[] = mi_t('UI.ERG_FREMD_M_NAME'); }
    if (strpos($satz, $wert) !== false) { $mangel[] = mi_t('UI.ERG_FREMD_M_WERT'); }
    if (!isset($default[$name]) || $default[$name] !== $wert) { $mangel[] = mi_t('UI.ERG_FREMD_M_WEG'); }
    if (!$erg[0] || $erg[1] !== array('abfragetakt') || !isset($default['abfragetakt'])) {
        $mangel[] = mi_t('UI.ERG_FREMD_M_ERG');
    }
    if ($mangel) {
        return array(0, sprintf(mi_t('UI.ERG_FREMD_FEHL'), implode(' ', $mangel)));
    }
    return array(1, sprintf(mi_t('UI.ERG_FREMD_OK'), mi_e($name)));
}

/**
 * Die Selbstpruefung: je Zeile eine Frage mit Haekchen, Kreuz oder Strich.
 *
 * Liefert eine Liste aus (Frage, 1|0|2, Antworttext).
 *   1 = Haken, 0 = Kreuz, 2 = Strich ("nicht feststellbar").
 *
 * Ein Strich ist ausdruecklich KEIN Haken. Bis 4.2.12 gab es nur zwei
 * Zustaende, und "ich kann es nicht messen" sah aus wie "kaputt" oder wie
 * "in Ordnung", je nachdem, wie die Zeile gebaut war.
 *
 * Jede Zeile, die die eigene Datei liest, meldet die Zahl der angesehenen
 * Stellen mit. Eine Null ist dann kein "in Ordnung", sondern der Hinweis,
 * dass nichts gemessen wurde.
 */
function mi_pruefungen($cfg)
{
    $p = mi_paths();
    $z = array();

    // ---- Umgebung ----
    $venv = is_executable($p['venv']);
    $z[] = array(mi_e(mi_t('PRUEF.VENV')), $venv ? 1 : 0,
        $venv ? mi_e(mi_t('UI.VORHANDEN'))
              : sprintf(mi_t('UI.VENV_FEHLT'), mi_e($p['venv'])));

    /* Ohne virtuelle Umgebung ist NICHTS messbar - dann gehoert hier ein
     * Strich hin, kein Kreuz. Bis 4.3.2 setzte diese Zeile im selben Fall
     * ein Kreuz ("nicht ladbar - bitte das Plugin neu installieren"), die
     * Zeile darunter einen Strich: zwei verschiedene Urteile fuer EINE
     * Ursache, und das Kreuz schickte den Anwender auf eine Neuinstallation
     * wegen einer Frage, die gar nicht gestellt werden konnte. */
    /* O9 (ab 4.5.10): EINMAL messen und ablegen - der Reiter Einstellungen
     * zeigt diesen Stand, ohne selbst Python zu starten. */
    $fs = mi_fassungen(true);
    $msmart = $fs['msmart'];
    $z[] = array(mi_e(mi_t('PRUEF.MSMART')),
        $msmart !== '' ? 1 : ($venv ? 0 : 2),
        $msmart !== '' ? sprintf(mi_t('UI.FASSUNG_IST'), mi_e($msmart))
                       : ($venv ? mi_t('UI.NICHT_LADBAR') : mi_t('UI.OHNE_VENV')));

    /* Ein Strich OHNE Text ist kein Strich, sondern eine Luecke. Bis 4.3.2
     * stand in der Antwortspalte dieser beiden Zeilen im nicht messbaren
     * Fall gar nichts - der Grundsatz im Kopf dieser Funktion ("was nicht
     * gemessen werden konnte, sagt das") wurde ausgerechnet hier nicht
     * eingehalten. */
    $py = $fs['python'];
    $z[] = array(mi_e(mi_t('PRUEF.PYTHON')), $py !== '' ? 1 : 2,
        $py !== '' ? sprintf(mi_t('UI.FASSUNG_IST'), mi_e($py))
                   : mi_t('UI.NICHT_FESTSTELLBAR'));

    /* OFFENER PUNKT bis zur Messung am Geraet: unter paho-mqtt 2.x ist
     * mqtt.Client(client_id=...) ohne CallbackAPIVersion ein Fehler beim
     * Anlegen - der Dienst faellt dann STILL auf HTTP zurueck. Der Dienst
     * seit 4.3.0 uebergibt sie, wenn die Bibliothek sie kennt; diese Zeile
     * macht die Fassung sichtbar, damit die Frage beantwortbar wird, statt
     * offen zu bleiben. postinstall.sh klemmt paho auf < 2.0.0. */
    $paho = $fs['paho'];
    $z[] = array(mi_e(mi_t('PRUEF.PAHO')), $paho !== '' ? 1 : 2,
        $paho !== '' ? sprintf(mi_t('UI.FASSUNG_IST'), mi_e($paho))
                     : mi_t('UI.NICHT_FESTSTELLBAR'));

    // ---- Dienst ----
    $pid = mi_dienst_pid();
    $z[] = array(mi_e(mi_t('PRUEF.DIENST')), $pid !== null ? 1 : 0,
        $pid !== null ? sprintf(mi_t('UI.LAEUFT_PID'), mi_e($pid))
                      : mi_e(mi_t('UI.GESTOPPT')));

    /* Zwei Zeilen zu den beiden Fragen, die daemon/daemon seit 4.5.7 vor
     * jedem Start stellt (Hausregeln Abschnitt 6: zu jeder Regel gehoert das
     * Werkzeug, das sie findet). Beide sind Auskunft, kein Urteil: ein
     * bewusst angehaltener Dienst ist kein Fehler, eine laufende
     * Aktualisierung auch nicht - deshalb ein Strich und kein Kreuz. */
    $soll = is_file($p['sollmarke']);
    $z[] = array(mi_e(mi_t('PRUEF.SOLL')), $soll ? 1 : 2,
        $soll ? mi_e(mi_t('UI.SOLL_JA')) : mi_t('UI.SOLL_NEIN'));

    $malter = mi_upgrade_alter();
    if (mi_upgrade_laeuft()) {
        $z[] = array(mi_e(mi_t('PRUEF.MARKE')), 2,
            sprintf(mi_t('UI.MARKE_JA'), (int) $malter));
    } elseif (is_file($p['marke'])) {
        $z[] = array(mi_e(mi_t('PRUEF.MARKE')), 1,
            sprintf(mi_t('UI.MARKE_ALT'), mi_e($p['marke'])));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.MARKE')), 1, mi_e(mi_t('UI.MARKE_NEIN')));
    }

    /* Arbeitet der Dienst noch? Ein Prozess kann dastehen und nichts tun.
     * Ueber einen Dienst, der gar nicht laeuft, wird kein Herzschlag
     * beurteilt - sonst stuenden hier zwei rote Zeilen fuer eine Ursache. */
    list($alter, $zaehler, $ok) = mi_lebenszeichen();
    if ($pid === null) {
        $z[] = array(mi_e(mi_t('PRUEF.HERZSCHLAG')), 2, mi_e(mi_t('UI.DIENST_LAEUFT_NICHT')));
    } elseif ($alter === null) {
        $z[] = array(mi_e(mi_t('PRUEF.HERZSCHLAG')), 2, mi_e(mi_t('UI.KEIN_LEBENSZEICHEN')));
    } else {
        // Der Dienst schlaegt jede Minute. Bis zum dreifachen Takt ist alles
        // in Ordnung; darueber ist es eine Auskunft, kein Urteil.
        $gut = ($alter >= -60 && $alter <= 180);
        /* Der dritte Zustand bekommt seinen eigenen Satz. "ok=0" las sich
         * wie ein Fehlschlag, auch wenn noch gar kein Durchgang stattgefunden
         * hatte - am Geraet genau so aufgetreten. */
        if ((int) $ok === -1) {
            $text = sprintf(mi_t('UI.HERZSCHLAG_OHNE_DURCHGANG'), (int) $alter,
                            $zaehler === null ? '?' : (int) $zaehler);
        } else {
            $text = sprintf(mi_t('UI.HERZSCHLAG_ALTER'), (int) $alter,
                            $zaehler === null ? '?' : (int) $zaehler,
                            $ok === null ? '?' : (int) $ok);
        }
        $z[] = array(mi_e(mi_t('PRUEF.HERZSCHLAG')), $gut ? 1 : 0, $text);
    }

    // ---- Konfiguration ----
    list($lage, $lagetext) = mi_cfg_lage();
    $z[] = array(mi_e(mi_t('PRUEF.KONFIGURATION')), $lage === 'ok' ? 1 : 0, $lagetext);

    // 4.5.28: nennt das Ergaenzen Unbekanntes und laesst es stehen? (an einer Probedatei, nicht an der Konfiguration)
    list($mi_vst, $mi_vtx) = mi_vervollstaendigen_probe();
    $z[] = array(mi_e(mi_t('PRUEF.ERG_FREMD')), $mi_vst, $mi_vtx);

    $f = mi_wert_pruefen('UDP_PORT', mi_cfg($cfg, 'UDP_PORT', ''));
    $z[] = array(mi_e(mi_t('PRUEF.UDP_PORT')), $f === '' ? 1 : 0,
        $f === '' ? mi_e(mi_cfg($cfg, 'UDP_PORT', '')) : $f);

    // ---- Midea-Konto ----
    /* Bis 4.2.12 stand hier "Midea-Zugangsdaten hinterlegt" mit einem Kreuz,
     * wenn das Feld leer war, und dem Satz "Geraetesuche nicht moeglich".
     * Beides war falsch: die Felder wurden im ganzen data/-Baum NIRGENDS
     * gelesen, und die Suche laeuft ohne Konto ueber die Sammelkonten von
     * msmart-ng. Seit 4.3.0 werden sie wirklich uebergeben - und die Zeile
     * sagt, was tatsaechlich der Fall ist. */
    $u = mi_cfg($cfg, 'MideaUser', '');
    $pw = mi_cfg($cfg, 'MideaPassword', '');
    if ($u !== '' && $pw !== '') {
        $z[] = array(mi_e(mi_t('PRUEF.KONTO')), 1,
            sprintf(mi_t('UI.KONTO_EIGEN'), mi_e($u)));
    } elseif ($u === '' && $pw === '') {
        $z[] = array(mi_e(mi_t('PRUEF.KONTO')), 1, mi_t('UI.KONTO_SAMMEL'));
    } else {
        // msmart-ng wirft bei genau einem von beiden ein ValueError.
        $z[] = array(mi_e(mi_t('PRUEF.KONTO')), 0, mi_t('UI.KONTO_HALB'));
    }

    $reg = mi_cfg($cfg, 'region', '');
    $ms = mi_region_msmart($reg);
    $z[] = array(mi_e(mi_t('PRUEF.REGION')), $ms !== '' ? 1 : 0,
        $ms !== '' ? sprintf(mi_t('UI.REGION_ZUORDNUNG'), mi_e($reg), mi_e($ms))
                   : sprintf(mi_t('UI.REGION_UNBEKANNT'), mi_e($reg)));

    // ---- Geraete ----
    $dev = mi_devices();
    $z[] = array(mi_e(mi_t('PRUEF.GERAETE')), $dev ? 1 : 0,
        $dev ? sprintf(mi_t('UI.GERAETE_ANZAHL'), count($dev))
             : mi_t('UI.GERAETE_KEINE'));

    // 4.5.34: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)?
    $mi_hb = mi_pruef_praefix_haus($cfg);
    $z[] = array(mi_e(mi_t('HAUSBEREICH.F_TEST')), $mi_hb[0] === -1 ? 2 : $mi_hb[0], $mi_hb[1]);

    // ---- MQTT ----
    $mq = mi_mqtt_config();
    if (!$mq) {
        $z[] = array(mi_e(mi_t('PRUEF.GATEWAY')), 2, mi_t('UI.GATEWAY_UNLESBAR'));
    } elseif (!$mq['autostart']) {
        $z[] = array(mi_e(mi_t('PRUEF.GATEWAY')), 0,
            sprintf(mi_t('UI.GATEWAY_OHNE_AUTOSTART'), mi_e($mq['host'] . ':' . $mq['port'])));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.GATEWAY')), 1,
            sprintf(mi_t('UI.GATEWAY_OK'), mi_e($mq['host'] . ':' . $mq['port'])));
    }

    $gwf = mi_gateway_fassung();
    $z[] = array(mi_e(mi_t('PRUEF.GATEWAY_FASSUNG')), $gwf > 0 ? 1 : 2,
        $gwf > 0 ? sprintf(mi_t('UI.GATEWAY_FASSUNG_IST'), $gwf)
                 : mi_t('UI.GATEWAY_FASSUNG_UNBEKANNT'));

    /* OFFENER PUNKT: dass LoxBerry config/plugins/<Ordner>/mqtt_subscriptions.cfg
     * ueberhaupt liest, ist seit dem 13.09.2026 am Geraet BELEGT - es tut
     * es. Diese Zeile beantwortet trotzdem nur, was sie selbst messen kann:
     * ob die Datei da ist und zum Praefix passt. Ob das Gateway sie
     * eingelesen hat, sagt die Zeile darunter. */
    list($abolage, $aboist, $abosoll) = mi_abo_datei($cfg);
    $z[] = array(mi_e(mi_t('PRUEF.ABO_DATEI')), $abolage === 'ok' ? 1 : 0,
        $abolage === 'ok' ? mi_e($abosoll)
            : ($abolage === 'fehlt' ? mi_t('UI.ABO_DATEI_FEHLT')
               : sprintf(mi_t('UI.ABO_DATEI_ABWEICHEND'), mi_e($aboist), mi_e($abosoll))));

    /* Die Frage, die wirklich zaehlt: ist das Thema abonniert?
     *
     * BERICHTIGT AM 13.09.2026. Bis 4.5.3 stand hier, das Gateway lese
     * config/plugins/<Ordner>/mqtt_subscriptions.cfg nicht. Das war falsch,
     * und die Zeile zeigte deshalb ein Kreuz, waehrend alles lief.
     *
     * Was wirklich gilt, im Quelltext des Geraets und am laufenden Gateway
     * belegt: es liest sie und abonniert daraus. Die Messung vom 29.08.2026
     * hatte in config/system/subscriptions.json nachgesehen - dort landen
     * Plugin-Abos NIE, das Gateway haelt sie nur im Arbeitsspeicher.
     *
     * Es gibt also ZWEI Wege, auf denen unser Thema abonniert sein kann:
     * der Anwender hat es selbst eingetragen ('ja'), oder unsere
     * mitgelieferte Datei tut es ('mitgeliefert'). Beide sind ein Haken. */
    list($eingetragen, $treffer, $gesamt) = mi_abo_eingetragen($cfg);
    if ($eingetragen === 'unlesbar') {
        $z[] = array(mi_e(mi_t('PRUEF.ABO_EINGETRAGEN')), 2, mi_t('UI.ABO_LISTE_UNLESBAR'));
    } elseif ($gesamt === 0) {
        $z[] = array(mi_e(mi_t('PRUEF.ABO_EINGETRAGEN')), 2, mi_t('UI.ABO_LISTE_LEER'));
    } elseif ($eingetragen === 'ja') {
        $z[] = array(mi_e(mi_t('PRUEF.ABO_EINGETRAGEN')), 1,
            sprintf(mi_t('UI.ABO_EINGETRAGEN_JA'), mi_e(implode(', ', $treffer)), $gesamt));
    } elseif ($eingetragen === 'mitgeliefert') {
        $z[] = array(mi_e(mi_t('PRUEF.ABO_EINGETRAGEN')), 1,
            sprintf(mi_t('UI.ABO_EINGETRAGEN_MITGELIEFERT'),
                    mi_e(implode(', ', $treffer)), $gesamt));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.ABO_EINGETRAGEN')), 0,
            sprintf(mi_t('UI.ABO_EINGETRAGEN_NEIN'), mi_e(mi_mqtt_topic($cfg)), $gesamt));
    }

    // ---- Die eigene Datei gegen sich selbst ----
    list($tok, $tl, $tv, $tf, $laenge) = mi_smactive_probe();
    $z[] = array(mi_e(mi_t('PRUEF.REITER')), $laenge === 0 ? 2 : ($tok ? 1 : 0),
        $laenge === 0 ? mi_t('UI.NICHTS_ANGESEHEN')
            : sprintf(mi_t('UI.REITER_ZAHLEN'), $tl, $tv, $tf));

    list($fok, $fform, $fmerk) = mi_formularprobe();
    $z[] = array(mi_e(mi_t('PRUEF.FORMULARE')), $fform === 0 ? 2 : ($fok ? 1 : 0),
        $fform === 0 ? mi_t('UI.NICHTS_ANGESEHEN')
            : sprintf(mi_t('UI.FORMULAR_ZAHLEN'), $fform, $fmerk));

    list($thok, $thg, $thn, $thd) = mi_themen_probe();
    $z[] = array(mi_e(mi_t('PRUEF.THEMEN')), $thok === null ? 2 : ($thok ? 1 : 0),
        $thok === null ? mi_t('UI.DIENST_NICHT_LESBAR')
            : sprintf(mi_t('UI.THEMEN_ZAHLEN'), $thg, $thn)
              . ($thd ? ' &ndash; ' . mi_e(implode(', ', $thd)) : ''));

    list($spok, $spanz, $spfehlt) = mi_sprache_probe();
    $z[] = array(mi_e(mi_t('PRUEF.SPRACHE')), $spanz === 0 ? 2 : ($spok ? 1 : 0),
        $spanz === 0 ? mi_t('UI.NICHTS_ANGESEHEN')
            : ($spok ? sprintf(mi_t('UI.SPRACHE_ZAHLEN'), $spanz)
                     : sprintf(mi_t('UI.SPRACHE_FEHLEN'), count($spfehlt), $spanz,
                               mi_e(implode(', ', $spfehlt)))));

    list($vok, $vanz, $vname) = mi_vorlagen_probe($cfg);
    $z[] = array(mi_e(mi_t('PRUEF.VORLAGEN')), $vanz === 0 ? 2 : ($vok ? 1 : 0),
        $vanz === 0 ? mi_t('UI.NICHTS_ANGESEHEN')
            : ($vok ? sprintf(mi_t('UI.VORLAGEN_OK'), $vanz)
                    : sprintf(mi_t('UI.VORLAGEN_KAPUTT'), mi_e($vname))));

    /* Fuehren Oberflaeche und Dienst dieselbe Retain-Liste?
     *
     * Zwei Listen an zwei Orten laufen auseinander, sobald jemand nur eine
     * anfasst - und man merkt es nicht, weil beide fuer sich stimmig
     * aussehen. Deshalb haelt diese Zeile sie gegeneinander. */
    list($sbok, $sbsatz) = schaubild_pruefzeile(require __DIR__ . '/schaubild_linie.php');
    $z[] = array(mi_e(mi_t('SCHAUBILD.PRUEFUNG')), $sbok ? 1 : 0, mi_e($sbsatz));

    list($rok, $ranz, $rab) = mi_retain_probe();
    $z[] = array(mi_e(mi_t('PRUEF.RETAIN')), $rok === null ? 2 : ($rok ? 1 : 0),
        $rok === null ? mi_t('UI.DIENST_NICHT_LESBAR')
            : ($rok ? sprintf(mi_t('UI.RETAIN_GLEICH'), $ranz)
                    : sprintf(mi_t('UI.RETAIN_UNGLEICH'), mi_e(implode(', ', $rab)))));

    // ---- Automatik (ab 4.5.0) ----
    //
    // Drei Zeilen, und die beiden letzten sind die wichtigen: ob die
    // Automatik LAEUFT, sagt noch nicht, ob sie etwas HOERT. Ob das
    // MQTT-Gateway die Themen der Nachbarplugins an den Broker weitergibt,
    // laesst sich nur an der Anlage feststellen - deshalb steht hier der
    // zuletzt empfangene Wert samt Alter und keine Behauptung.
    list($al, $ad, $aalter) = mi_automatik_lage($cfg);
    if ($al === 'aus') {
        $z[] = array(mi_e(mi_t('PRUEF.AUTO_LAEUFT')), 2, mi_t('UI.AUTO_LAGE_AUS'));
    } elseif ($al === 'ok') {
        $z[] = array(mi_e(mi_t('PRUEF.AUTO_LAEUFT')), 1,
            sprintf(mi_t('UI.AUTO_LAEUFT_SEIT'), (int) $aalter,
                    mi_e((string) $ad['grund'])));
    } elseif ($al === 'fehlt') {
        $z[] = array(mi_e(mi_t('PRUEF.AUTO_LAEUFT')), 0, mi_t('UI.AUTO_LAGE_FEHLT'));
    } elseif ($al === 'alt') {
        $z[] = array(mi_e(mi_t('PRUEF.AUTO_LAEUFT')), 0,
            sprintf(mi_t('UI.AUTO_LAGE_ALT'), (int) $aalter));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.AUTO_LAEUFT')), 0, mi_t('UI.AUTO_LAGE_UNLESBAR'));
    }

    foreach (array(
        array('auto_thema_regel', 'PRUEF.AUTO_REGEL'),
        array('auto_thema_pv',    'PRUEF.AUTO_PV')) as $paar) {
        $thema = mi_cfg($cfg, $paar[0], '');
        if ($thema === '') {
            $z[] = array(mi_e(mi_t($paar[1])), 2, mi_t('UI.AUTO_KEIN_THEMA'));
        } elseif ($al !== 'ok' || !isset($ad['abo']) || !is_array($ad['abo'])) {
            $z[] = array(mi_e(mi_t($paar[1])), 2,
                sprintf(mi_t('UI.AUTO_NICHT_MESSBAR'), mi_e($thema)));
        } elseif (!array_key_exists($thema, $ad['abo'])) {
            $z[] = array(mi_e(mi_t($paar[1])), 0,
                sprintf(mi_t('UI.AUTO_NICHTS_EMPFANGEN'), mi_e($thema)));
        } else {
            $z[] = array(mi_e(mi_t($paar[1])), 1,
                sprintf(mi_t('UI.AUTO_EMPFANGEN'), mi_e($thema),
                        mi_e((string) $ad['abo'][$thema])));
        }
    }

    // ---- Fenster offen -> Geraet aus (Verbesserungsbau 30.09.2026, c1) ----
    //
    // Die Zeilen sagen, ob die Kopplung etwas HOERT. Fehlt die Quelle, kommt
    // nur ein alter zurueckbehaltener Wert oder '-', passiert nichts - das
    // Geraet laeuft wie ohne Kopplung weiter, und genau das steht hier.
    list($fl, $fd, $falter) = mi_fenster_lage($cfg);
    if ($fl === 'aus') {
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 2, mi_t('UI.FENSTER_LAGE_AUS'));
    } elseif ($fl === 'fehlt') {
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 0, mi_t('UI.FENSTER_LAGE_FEHLT'));
    } elseif ($fl === 'unlesbar') {
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 0, mi_t('UI.FENSTER_LAGE_UNLESBAR'));
    } elseif ($fl === 'alt') {
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 0,
            sprintf(mi_t('UI.FENSTER_LAGE_ALT'), (int) $falter));
    } elseif (empty($fd['mqtt'])) {
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 0, mi_t('UI.FENSTER_OHNE_MQTT'));
    } else {
        $fg = (isset($fd['geraete']) && is_array($fd['geraete'])) ? $fd['geraete'] : array();
        $z[] = array(mi_e(mi_t('PRUEF.FENSTER')), 1,
            sprintf(mi_t('UI.FENSTER_LAEUFT'), (int) $fd['frist'], count($fg)));
        $jetzt = time();
        foreach ($fd['fenster'] as $fname => $fe) {
            $frage = mi_e(sprintf(mi_t('PRUEF.FENSTER_QUELLE'), 'haus/tuer/' . $fname . '/offen'));
            $fw = (is_array($fe) && isset($fe['wert']) && is_string($fe['wert'])) ? $fe['wert'] : null;
            if ($fw === null) {
                $z[] = array($frage, 0, mi_t('UI.FENSTER_NIE'));
            } elseif ($fw === '-') {
                $z[] = array($frage, 0, mi_t('UI.FENSTER_KEINE_AUSSAGE'));
            } elseif (empty($fe['live'])) {
                $z[] = array($frage, 2, sprintf(mi_t('UI.FENSTER_NUR_RETAIN'), mi_e($fw)));
            } elseif ($fw !== '0' && $fw !== '1') {
                $z[] = array($frage, 0, sprintf(mi_t('UI.FENSTER_UNLESBAR'), mi_e(substr($fw, 0, 20))));
            } elseif (!empty($fe['offen_seit'])) {
                $z[] = array($frage, 1, sprintf(mi_t('UI.FENSTER_OFFEN_SEIT'),
                    max(0, $jetzt - (int) $fe['offen_seit'])));
            } else {
                $z[] = array($frage, 1, sprintf(mi_t('UI.FENSTER_EMPFANGEN'), mi_e($fw),
                    max(0, $jetzt - (int) $fe['empfangen'])));
            }
        }
        foreach ($fg as $fgid => $fge) {
            if (is_array($fge) && !empty($fge['aus_befohlen'])) {
                $z[] = array(mi_e(sprintf(mi_t('PRUEF.FENSTER_BEFEHL'), (string) $fgid)), 1,
                    sprintf(mi_t('UI.FENSTER_AUS_BEFOHLEN'),
                            max(0, $jetzt - (int) $fge['aus_befohlen'])));
            }
        }
    }


    // ---- Gruppe 15 (4.5.18): Testknopf/UDP, MQTT-Befehle, Fehlwerte, Namenstabelle, Anwesenheit ----
    //
    // M16/E5: der Dienst horcht seit 4.5.18 auf allen Adressen, der Knopf "Senden" schickt an 127.0.0.1.
    // LoxberryIP bleibt Ziel der UDP-Vorlage - weicht er von der lokalen Adresse ab (DHCP), zeigt die
    // Vorlage in Loxone auf eine alte Adresse. Auskunft, kein Urteil (Strich).
    $lip = mi_cfg($cfg, 'LoxberryIP', '');
    $loc = mi_localip();
    if ($lip !== '' && $lip !== $loc) {
        $z[] = array(mi_e(mi_t('PRUEF.LOXBERRYIP')), 2, sprintf(mi_t('UI.LOXBERRYIP_ALT'), mi_e($lip), mi_e($loc)));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.LOXBERRYIP')), 1, sprintf(mi_t('UI.LOXBERRYIP_OK'), mi_e($lip !== '' ? $lip : $loc)));
    }

    /* 4.5.27 (G1/G3/G4): Verbindungsart des HTTP-Wegs. Die Einstellung gegen den LoxBerry, und - Wirkung, nicht
     * Rueckgabewert - gegen das, womit der laufende Dienst wirklich sendet (lebenszeichen.json, miniserver). */
    $mi_tw = array_key_exists('tls', $cfg) ? (string) $cfg['tls'] : 'auto';
    $mi_vb = mi_ms_verbindung(mi_cfg($cfg, 'MINISERVER', 'MINISERVER1'), $mi_tw);
    list(, , , $mi_ld) = mi_lebenszeichen();
    $mi_lms = (is_array($mi_ld) && isset($mi_ld['miniserver']) && is_array($mi_ld['miniserver'])) ? $mi_ld['miniserver'] : null;
    if ($mi_vb['tls'] === null) {
        $z[] = array(mi_e(mi_t('PRUEF.TLS')), 0, mi_te('UI.PRUEF_TLS'));
    } elseif ($mi_vb['widerspruch']) {
        $z[] = array(mi_e(mi_t('PRUEF.TLS')), 0, mi_te('UI.TLS_WIDERSPRUCH'));
    } elseif ($pid !== null && $mi_lms !== null && isset($mi_lms['tls'], $mi_lms['port'])
              && ((bool) $mi_lms['tls'] !== $mi_vb['tls'] || (int) $mi_lms['port'] !== (int) $mi_vb['port'])) {
        $z[] = array(mi_e(mi_t('PRUEF.TLS')), 0, mi_e(sprintf(mi_t('UI.TLS_DIENST_ANDERS'),
            $mi_lms['tls'] ? 'https' : 'http', (int) $mi_lms['port'], $mi_vb['tls'] ? 'https' : 'http', (int) $mi_vb['port'])));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.TLS')), 1, mi_e(sprintf(mi_t('UI.TLS_ZIEL'), $mi_vb['tls'] ? 'https' : 'http',
            (int) $mi_vb['port'], $mi_vb['gelesen'] ? ($mi_vb['lb_https'] ? 'https' : 'http') : mi_t('UI.TLS_LB_UNBEKANNT'))));
    }
    if ($mi_vb['tls'] !== null && $mi_vb['adresse'] !== '') {
        list($mi_zs, $mi_zt) = mstls_pruefzeile($mi_vb['adresse'], $mi_vb['port'], $mi_vb['tls'], $mi_tw === '2', 'mi_t');
        $z[] = array(mi_e(mi_t('MSTLS.PRUEF')), $mi_zs < 0 ? 2 : $mi_zs, mi_e($mi_zt));
    }
    if ($mi_lms !== null && !empty($mi_lms['umleitung'])) {
        $z[] = array(mi_e(mi_t('PRUEF.TLS_UMLEITUNG')), 0, mi_te('UI.TLS_UMLEITUNG'));
    }

    list($bl, $bq, $balter) = mi_befehle_lage($cfg);
    if ($bl === 'aus') {
        $z[] = array(mi_e(mi_t('PRUEF.MQTT_BEFEHLE')), 2, mi_t('UI.BEFEHLE_LAGE_AUS'));
    } elseif ($bl === 'fehlt' || $bl === 'alt') {
        $z[] = array(mi_e(mi_t('PRUEF.MQTT_BEFEHLE')), 0, mi_t('UI.BEFEHLE_LAGE_STUMM'));
    } elseif ($bl === 'ok') {
        $z[] = array(mi_e(mi_t('PRUEF.MQTT_BEFEHLE')), 1, (is_array($bq) && isset($bq['ts']))
            ? sprintf(mi_t('UI.BEFEHLE_LAGE_ZULETZT'), mi_e((string) $bq['thema']), mi_e((string) $bq['quittung']),
                      max(0, time() - (int) $bq['ts']))
            : mi_t('UI.BEFEHLE_LAGE_OK'));
    } else {
        $z[] = array(mi_e(mi_t('PRUEF.MQTT_BEFEHLE')), 0, mi_t('UI.BEFEHLE_LAGE_ABO'));
    }

    list($zok, $zanz, $zab) = mi_mqtt_zuordnung_probe();
    $z[] = array(mi_e(mi_t('PRUEF.ZUORDNUNG')), $zok === null ? 2 : ($zok ? 1 : 0),
        $zok === null ? mi_t('UI.DIENST_NICHT_LESBAR')
            : ($zok ? sprintf(mi_t('UI.ZUORDNUNG_GLEICH'), $zanz)
                    : sprintf(mi_t('UI.ZUORDNUNG_UNGLEICH'), mi_e(implode(', ', $zab)))));

    list($fok, $fanz, $fab) = mi_fehlwert_probe();
    $z[] = array(mi_e(mi_t('PRUEF.FEHLWERTE')), $fok === null ? 2 : ($fok ? 1 : 0),
        $fok === null ? mi_t('UI.DIENST_NICHT_LESBAR')
            : ($fok ? sprintf(mi_t('UI.FEHLWERTE_GLEICH'), $fanz)
                    : sprintf(mi_t('UI.FEHLWERTE_UNGLEICH'), mi_e(implode(', ', $fab)))));

    list($nok, $nanz, $nhaken, $nab) = mi_namen_probe($cfg);
    $z[] = array(mi_e(mi_t('PRUEF.NAMEN')), $nok ? 1 : 0,
        $nok ? sprintf(mi_t('UI.NAMEN_OK'), $nanz, $nhaken)
             : sprintf(mi_t('UI.NAMEN_FALSCH'), mi_e(implode(', ', $nab))));

    // V1: hoert die Kopplung etwas? Schweigt die Quelle, gilt das Verhalten ohne Anwesenheit.
    list($al2, $ad2, $aalter2) = mi_anwesenheit_lage($cfg);
    if ($al2 === 'aus') {
        $z[] = array(mi_e(mi_t('PRUEF.ANWESENHEIT')), 2, mi_t('UI.ANW_LAGE_AUS'));
    } elseif ($al2 === 'fehlt' || $al2 === 'unlesbar' || $al2 === 'alt') {
        $z[] = array(mi_e(mi_t('PRUEF.ANWESENHEIT')), 0, mi_t('UI.ANW_LAGE_STUMM'));
    } elseif (empty($ad2['mqtt'])) {
        $z[] = array(mi_e(mi_t('PRUEF.ANWESENHEIT')), 0, mi_t('UI.ANW_OHNE_MQTT'));
    } elseif (empty($ad2['lebt']) || !in_array($ad2['wert'], array('0', '1'), true)) {
        $z[] = array(mi_e(mi_t('PRUEF.ANWESENHEIT')), 0,
            ($ad2['zaehler_alter'] === null) ? mi_t('UI.ANW_NIE') : sprintf(mi_t('UI.ANW_SCHWEIGT'), (int) $ad2['zaehler_alter']));
    } else {
        $halt = (isset($ad2['halt']) && is_array($ad2['halt'])) ? $ad2['halt'] : array();
        $z[] = array(mi_e(mi_t('PRUEF.ANWESENHEIT')), 1,
            sprintf(mi_t('UI.ANW_LAEUFT'), mi_e((string) $ad2['wert']), (int) $ad2['zaehler_alter'], count($halt),
                    mi_e((string) $ad2['verhalten'])));
    }

    // 4.5.22: Mit Sonnenstrom vorkuehlen - kommt haus/energie an, und was tut jedes Geraet?
    list($vok, $vanz, $vab) = mi_vk_probe();
    $z[] = array(mi_e(mi_t('PRUEF.VK_FELDER')), $vok === null ? 2 : ($vok ? 1 : 0),
        $vok === null ? mi_t('UI.DIENST_NICHT_LESBAR')
            : ($vok ? sprintf(mi_t('UI.VK_FELDER_GLEICH'), $vanz)
                    : sprintf(mi_t('UI.VK_FELDER_UNGLEICH'), mi_e(implode(', ', $vab)))));
    list($vl, $vd, $valter) = mi_vorkuehlen_lage($cfg);
    if ($vl === 'aus') {
        $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 2, mi_t('UI.VK_LAGE_AUS'));
    } elseif ($vl !== 'ok') {
        $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 0, mi_t('UI.VK_LAGE_STUMM'));
    } else {
        $ve = (isset($vd['energie']) && is_array($vd['energie'])) ? $vd['energie'] : array();
        $vzu = isset($ve['empfangen']) && $ve['empfangen'] !== null ? max(0, time() - (int) $ve['empfangen']) : null;
        if (empty($vd['mqtt'])) {
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 0, mi_t('UI.VK_OHNE_MQTT'));
        } elseif (!empty($ve['energie_ok']) && isset($ve['frei']) && $ve['frei'] !== null) {
            // 4.5.23: frei_w kam gueltig an - es gilt (Start mit akku = 0 weiter ueber die Einspeisung).
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 1, sprintf(mi_t('UI.VK_ENERGIE_OK_FREI'),
                (int) $ve['frei'], mi_e(isset($ve['frei_quelle']) ? (string) $ve['frei_quelle'] : '?'),
                $ve['ueberschuss'] === null ? '-' : (string) (int) $ve['ueberschuss'],
                $ve['bezug'] === null ? '-' : (string) (int) $ve['bezug'], $vzu === null ? 0 : $vzu));
        } elseif (!empty($ve['energie_ok'])) {
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 1, sprintf(mi_t('UI.VK_ENERGIE_OK'),
                $ve['ueberschuss'] === null ? 0 : (int) $ve['ueberschuss'], $ve['bezug'] === null ? '-' : (string) (int) $ve['bezug'],
                $vzu === null ? 0 : $vzu) . ' ' . mi_t('UI.VK_ENERGIE_OHNE_FREI'));
        } elseif ($ve['zaehler_alter'] === null) {
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 0, mi_t('UI.VK_ENERGIE_NIE'));
        } elseif (empty($ve['lebt'])) {
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 0, sprintf(mi_t('UI.VK_ENERGIE_STILL'), (int) $ve['zaehler_alter']));
        } else {
            $z[] = array(mi_e(mi_t('PRUEF.VK_ENERGIE')), 0, sprintf(mi_t('UI.VK_ENERGIE_OK0'),
                mi_e((string) $ve['ok']), $vzu === null ? '-' : (string) $vzu));
        }
        $vnamen = array();
        foreach (mi_devices() as $vdev) { $vnamen[(string) $vdev['id']] = mi_geraetename($vdev); }
        $vger = (isset($vd['geraete']) && is_array($vd['geraete'])) ? $vd['geraete'] : array();
        // 4.5.23: welche Groesse je Geraet gilt - frei_w oder ueberschuss_w/bezug_w (aus dem Dienst).
        $vgilt = array('frei_w' => mi_t('UI.VK_GROESSE_FREI'), 'ueberschuss_w' => mi_t('UI.VK_GROESSE_UEBER'),
                       'bezug_w' => mi_t('UI.VK_GROESSE_BEZUG'));
        foreach ($vger as $vgid => $vg) {
            if (!is_array($vg)) { continue; }
            $vname = isset($vnamen[(string) $vgid]) ? $vnamen[(string) $vgid] : (string) $vgid;
            $vfrage = mi_e(sprintf(mi_t('PRUEF.VK_GERAET'), $vname));
            $vmass = '';
            if (!empty($vg['ein']) && isset($vg['start_nach'], $vg['stopp_nach'])
                && isset($vgilt[(string) $vg['start_nach']], $vgilt[(string) $vg['stopp_nach']])) {
                $vmass = ' &ndash; ' . mi_e(sprintf(mi_t('UI.VK_GILT'), $vgilt[(string) $vg['start_nach']],
                                                     $vgilt[(string) $vg['stopp_nach']]));
            }
            if (!empty($vg['laeuft_seit'])) {
                // Der Grund nur, wenn er mehr sagt als die Laufzeit (etwa "Mindestlaufzeit noch 5 min").
                $vgr = (string) $vg['grund'];
                $z[] = array($vfrage, 1, sprintf(mi_t('UI.VK_LAEUFT_SEIT'),
                    (int) floor(max(0, time() - (int) $vg['laeuft_seit']) / 60))
                    . (($vgr !== '' && strpos($vgr, 'laeuft seit') !== 0) ? ' &ndash; ' . mi_e($vgr) : '') . $vmass);
            } elseif (empty($vg['ein'])) {
                $z[] = array($vfrage, 2, mi_t('UI.VK_GERAET_AUS'));
            } else {
                $z[] = array($vfrage, 2, sprintf(mi_t('UI.VK_WARTET'), mi_e((string) $vg['grund'])) . $vmass);
            }
        }
    }

    return $z;
}

/** Geraetesuche anstossen. Rueckgabe seit 4.5.10: array(Text, gelungen). */
function mi_discover()
{
    $p = mi_paths();
    $skript = $p['datadir'] . '/discover.py';
    if (!is_readable($skript)) {
        return array(sprintf(mi_t('UI.DISCOVER_FEHLT'), $skript), false);
    }
    $alt = getcwd();
    @chdir($p['datadir']);
    list($code, $aus) = mi_python(array($skript));
    if ($alt !== false) { @chdir($alt); }
    /* Den Rueckgabewert auswerten, nicht nur die Ausgabe. Bis 4.2.12 wurde
     * $code geholt und nie angesehen: ein abgestuerztes discover.py und ein
     * erfolgreiches ohne Ausgabe endeten fuer den Anwender im gleichen
     * gruenen Kasten. Eine leere Ausgabe bei Rueckgabewert ungleich 0 ist
     * kein "nichts gefunden", sondern das Gegenteil. */
    mi_zweitschrift_ziehen('devices.cfg');
    $text = trim($aus);
    // M7 (4.5.18): Rueckgabe 3 = es laeuft schon eine Suche - kein Abbruch, nur warten.
    if ($code === 3) {
        return array($text !== '' ? $text : mi_t('UI.DISCOVER_OHNE_AUSGABE'), false);
    }
    if ($code !== 0) {
        // O2 (ab 4.5.10): eine abgebrochene Suche steht nicht mehr im gruenen
        // Kasten (Bericht Oberflaeche Befund 4).
        return array(sprintf(mi_t('UI.DISCOVER_ABBRUCH'), (int) $code) . "\n\n"
             . ($text !== '' ? $text : mi_t('UI.DISCOVER_OHNE_AUSGABE')), false);
    }
    // C4 (ab 4.5.10): der Dienst uebernimmt geaenderte Angaben aus
    // devices.cfg beim naechsten Befehl, ohne Neustart - das wird gesagt.
    return array(($text !== '' ? $text : mi_t('UI.DISCOVER_OHNE_AUSGABE'))
                 . "\n\n" . mi_t('UI.DISCOVER_OHNE_NEUSTART'), true);
}

/**
 * Zustand aller Geraete.
 *
 * Bewusst nur lesend: eine eigene Abfrage wuerde mit dem laufenden Dienst
 * um die Verbindung zum Klimageraet streiten. Wer wirklich schalten will,
 * nimmt den Abschnitt "Schalten" - der geht ueber den Dienst.
 */
function mi_status()
{
    $p = mi_paths();
    $geraete = mi_devices();
    if (!$geraete) {
        return mi_t('UI.STATUS_KEINE_GERAETE');
    }
    $aus = mi_t('UI.STATUS_HINTERLEGT') . "\n";
    foreach ($geraete as $d) {
        /* Kein html_entity_decode(). mi_geraetename() liefert laut eigener
         * Zusage ROH; der Aufruf war im Normalfall wirkungslos und frass im
         * Sonderfall Zeichen - eine Bezeichnung "Bad &amp; Flur" erschien
         * hier als "Bad & Flur". */
        $aus .= sprintf("  %-16s %-16s %-4s %s\n", $d['id'], $d['ip'],
                        ($d['token'] !== '' ? 'V3' : 'V2'),
                        mi_geraetename($d));
    }
    list($alter, $zaehler, $ok) = mi_lebenszeichen();
    $aus .= "\n" . mi_t('UI.STATUS_LEBENSZEICHEN') . ' ';
    if ($alter === null) {
        $aus .= mi_t('UI.KEIN_LEBENSZEICHEN');
    } elseif ((int) $ok === -1) {
        $aus .= sprintf(mi_t('UI.HERZSCHLAG_OHNE_DURCHGANG_ROH'), (int) $alter,
                        $zaehler === null ? '?' : (int) $zaehler);
    } else {
        $aus .= sprintf(mi_t('UI.HERZSCHLAG_ALTER_ROH'), (int) $alter,
                        $zaehler === null ? '?' : (int) $zaehler,
                        $ok === null ? '?' : (int) $ok);
    }
    $aus .= "\n\n" . mi_t('UI.STATUS_LETZTE_ZEILEN') . "\n";
    $aus .= "--------------------------------------------------------------\n";
    if (!is_readable($p['log'])) {
        return $aus . mi_t('UI.STATUS_KEIN_LOG');
    }
    $zeilen = mi_log_tail(40);
    $aus .= $zeilen ? implode("\n", array_reverse($zeilen)) : mi_t('UI.LOG_LEER');
    return $aus;
}

/** Die Themenliste gegen den Sendecode des Dienstes halten. */
function mi_themen_bericht()
{
    list($ok, $gesendet, $genannt, $abweichend) = mi_themen_probe();
    if ($ok === null) {
        return mi_t('UI.DIENST_NICHT_LESBAR') . "\n" . mi_paths()['dienst'];
    }
    $aus = sprintf(mi_t('UI.THEMEN_ZAHLEN_ROH'), $gesendet, $genannt) . "\n\n";
    if (!$abweichend) {
        return $aus . mi_t('UI.THEMEN_DECKUNGSGLEICH');
    }
    $aus .= mi_t('UI.THEMEN_ABWEICHEND') . "\n";
    foreach ($abweichend as $t) {
        $aus .= '  ' . $t . "\n";
    }
    return $aus;
}

/**
 * Einen Befehl an den eigenen Dienst schicken.
 *
 * Ueber UDP an den eigenen Dienst, nicht unmittelbar an das Klimageraet:
 * sonst streiten sich zwei Verbindungen um dasselbe Geraet. Der Weg ist
 * damit derselbe, den auch Loxone benutzt - was hier funktioniert,
 * funktioniert dort.
 *
 * Der Trockenlauf ist ein PARAMETER derselben Funktion, kein zweiter Weg.
 * Ein Trockenlauf, der durch anderen Code laeuft, misst anderen Code.
 */
function mi_schalten($cfg, $id, $befehl, $trocken)
{
    $titel = $trocken ? mi_t('UI.T_TROCKEN') : mi_t('UI.T_SCHALTEN');

    /* O2 (ab 4.5.10): drittes Element "gelungen". Bis 4.5.9 stand ueber jeder
     * Antwort der gruene Kasten "Befehl gesendet" - auch ueber "Es wurde
     * nichts gesendet" (Bericht Oberflaeche Befund 4). Der Titel sagt jetzt,
     * was geschah, und die Farbe folgt dem Ergebnis. */
    $nicht = mi_t('UI.T_SCHALTEN_NICHT');

    // Beide Enden pruefen: die Geraete-ID muss eine der hinterlegten sein,
    // der Befehl einer aus der Liste. Fail closed.
    $ids = array();
    foreach (mi_devices() as $d) { $ids[] = (string) $d['id']; }
    if (!in_array((string) $id, $ids, true)) {
        return array($trocken ? $titel : $nicht, mi_block(mi_t('UI.SCHALT_ID_UNBEKANNT')), false);
    }
    $erlaubt = array();
    foreach (mi_befehle() as $b) {
        // Seit 4.5.15 jeder Befehl mit '<v' (temp.<v.1>, humidity.<v.0>): ein Platzhalter, kein Befehl.
        if (strpos($b[1], '<v') === false) { $erlaubt[] = $b[1]; }
        if ($b[2] !== null)  { $erlaubt[] = $b[2]; }
    }
    if (!in_array((string) $befehl, $erlaubt, true)) {
        return array($trocken ? $titel : $nicht, mi_block(mi_t('UI.SCHALT_BEFEHL_UNBEKANNT')), false);
    }

    // M16 (4.5.18, Gruppe 15): an 127.0.0.1 - der Dienst horcht seit 4.5.18 auf allen Adressen (E5), und
    // LoxberryIP war nach einem DHCP-Wechsel ohne erneutes Speichern ein totes Ziel.
    $ip   = '127.0.0.1';
    $port = (int) mi_cfg($cfg, 'UDP_PORT', '7013');
    $paket = $id . ' ' . $befehl;

    $text  = sprintf(mi_t('UI.SCHALT_ZIEL'), $ip, $port) . "\n";
    $text .= mi_t('UI.SCHALT_PAKET') . ' ' . $paket . "\n";

    if ($trocken) {
        $text .= "\n" . mi_t('UI.SCHALT_TROCKEN_HINWEIS');
        return array($titel, mi_block($text), true);
    }

    $s = @fsockopen('udp://' . $ip, $port, $errno, $errstr, 3);
    if (!$s) {
        $text .= "\n" . sprintf(mi_t('UI.SCHALT_FEHLER'), (int) $errno, $errstr);
        return array($nicht, mi_block($text), false);
    }
    stream_set_timeout($s, 3);
    $n = @fwrite($s, $paket);
    fclose($s);
    $gesendet = ($n !== false && (int) $n === strlen($paket));
    $text .= "\n" . (!$gesendet
        ? mi_t('UI.SCHALT_NICHT_GESENDET')
        : sprintf(mi_t('UI.SCHALT_GESENDET'), (int) $n));
    $text .= "\n" . mi_t('UI.SCHALT_NACHSEHEN');
    return array($gesendet ? $titel : $nicht, mi_block($text), $gesendet);
}

/** Eine Aktion des Reiters Test ausfuehren.
 *  Rueckgabe seit 4.5.10: array(Titel, HTML, gelungen) - O2. */
function mi_test_ausfuehren($was, $cfg)
{
    switch ($was) {
        case 'discover':
            list($mi_suchtext, $mi_suche_gut) = mi_discover();
            return array(mi_t('UI.T_SUCHE'), mi_block($mi_suchtext), $mi_suche_gut);
        case 'status':
            return array(mi_t('UI.T_STATUS'), mi_block(mi_status()), true);
        case 'themen':
            list($mi_thok) = mi_themen_probe();
            return array(mi_t('UI.T_THEMEN'), mi_block(mi_themen_bericht()), $mi_thok === true);
        case 'umgebung':
            $p = mi_paths();
            $z = array();
            $z[] = sprintf('%-20s: %s', mi_t('UI.U_ORDNER'), $p['plugin']);
            $z[] = sprintf('%-20s: %s%s', mi_t('UI.U_VENV'), $p['venv'],
                is_executable($p['venv']) ? '  [' . mi_t('UI.VORHANDEN') . ']'
                                          : '  [' . mi_t('UI.U_FEHLT') . ']');   // beide woertlich
            $z[] = sprintf('%-20s: %s', mi_t('UI.U_PYTHON'),
                mi_python_version() ?: mi_t('UI.UNBEKANNT'));
            $z[] = sprintf('%-20s: %s', 'msmart-ng',
                mi_msmart_version() ?: mi_t('UI.NICHT_LADBAR'));
            $z[] = sprintf('%-20s: %s', 'paho-mqtt',
                mi_paho_version() ?: mi_t('UI.UNBEKANNT'));
            $z[] = '';
            foreach (array('config' => 'midea2lox.cfg', 'devices' => 'devices.cfg',
                           'abo' => 'mqtt_subscriptions.cfg',
                           'log' => 'midea2lox.log') as $k => $name) {
                $z[] = sprintf('%-20s: %s', $name, is_readable($p[$k])
                    ? sprintf(mi_t('UI.U_VORHANDEN_KB'),
                              number_format(filesize($p[$k]) / 1024, 1, ',', '.'))
                    : mi_t('UI.U_NICHT_VORHANDEN'));
            }
            $z[] = '';
            $mq = mi_mqtt_config();
            $z[] = sprintf('%-20s: %s', mi_t('UI.U_GATEWAY'), $mq
                ? $mq['host'] . ':' . $mq['port'] . ' (Autostart '
                  . ($mq['autostart'] ? mi_t('UI.EIN') : mi_t('UI.AUS')) . ', V'
                  . (mi_gateway_fassung() ?: '?') . ')'
                : mi_t('UI.GATEWAY_UNLESBAR'));
            $z[] = sprintf('%-20s: %s', mi_t('UI.U_PRAEFIX'), mi_mqtt_topic($cfg));
            $z[] = sprintf('%-20s: %s', mi_t('UI.U_REGION'),
                mi_cfg($cfg, 'region', '') . ' -> '
                . (mi_region_msmart(mi_cfg($cfg, 'region', '')) ?: '?'));
            return array(mi_t('UI.T_UMGEBUNG'), mi_block(implode("\n", $z)), true);
    }
    return array(mi_t('UI.T_UNBEKANNT'),
        '<p class="sm-small">' . mi_e(mi_t('UI.T_UNBEKANNT_TEXT')) . '</p>', false);
}
