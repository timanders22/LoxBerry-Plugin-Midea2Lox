<?php
/**
 * Midea2Lox - Bedienoberflaeche
 *
 * Ausschliesslich Oberflaeche. Die Werte holt der Dienst data/midea2lox.py,
 * der ueber system/daemons laeuft; Befehle nimmt er per UDP und - seit 4.5.18,
 * Haken im Reiter MQTT - ueber MQTT entgegen.
 *
 * ==================================================================
 * REIHENFOLGE IN DIESER DATEI - BAUVORSCHRIFT, NICHT GESCHMACK
 * ==================================================================
 *   1. Bibliothek laden
 *   2. Konfiguration lesen, Vorgaben vervollstaendigen
 *   3. WACHPOSTEN
 *   4. Reiterwahl
 *   5. ALLE Handler - darunter JEDER Download, der mit exit endet
 *   6. ERST JETZT LBWeb::lbheader()
 *   7. HTML
 *
 * Stand ein Download hinter dem Kopf, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON statt
 * einer Datei. Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos
 * und headers_sent() immer falsch.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('bezeichnung' => 2, 'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1,
    'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1, 'vk' => 2));
require_once 'loxberry_web.php';
require_once __DIR__ . '/mi_lib.php';

$mi_p        = mi_paths();
$mi_meldung  = '';
$mi_fehler   = array();
$mi_hinweise = array();

/* Vor jedem Lesen, Ergaenzen und Speichern der Einstellungen. */
list($mi_heilung, $mi_heilung_pfad) = mi_config_heilen();
if ($mi_heilung === 'geheilt') {
    $mi_hinweise[] = mi_e(mi_t('UI.ZWEIT_GEHEILT')
        . ($mi_heilung_pfad !== '' ? ' ' . sprintf(mi_t('UI.ZWEIT_KAPUTT'), $mi_heilung_pfad) : ''));
} elseif ($mi_heilung === 'fehler') {
    $mi_hinweise[] = mi_e(sprintf(mi_t('UI.ZWEIT_FEHLER'), $mi_heilung_pfad));
}
list($mi_heilung_g, $mi_heilung_pfad) = mi_devices_heilen();
if ($mi_heilung_g === 'geheilt') {
    $mi_hinweise[] = mi_e(mi_t('UI.ZWEIT_GERAETE')
        . ($mi_heilung_pfad !== '' ? ' ' . sprintf(mi_t('UI.ZWEIT_KAPUTT'), $mi_heilung_pfad) : ''));
} elseif ($mi_heilung_g === 'fehler') {
    $mi_hinweise[] = mi_e(sprintf(mi_t('UI.ZWEIT_FEHLER'), $mi_heilung_pfad));
}

$mi_cfg = mi_config_read();
$mi_fehlten = mi_cfg_fehlende();

/* ---------------------------------------------------------------- *
 * 3. Der Wachposten
 *
 * EIN Posten, nicht sieben einzelne Abfragen. Bis 4.2.12 gab es ihn
 * nicht - der Kopfkommentar behauptete ihn, gemessen trugen neun von
 * neun Formularen kein Merkmal. Damit genuegte eine fremde Seite, um bei
 * einem angemeldeten Anwender den Dienst anzuhalten oder die
 * Sicherungsdatei samt Midea-Passwort abzuholen.
 * ---------------------------------------------------------------- */
$mi_wache = mi_wachposten();
/* M9 (4.5.18, Gruppe 15): den gewuenschten Reiter VOR dem Leeren merken - bis 4.5.17 landete jede Abweisung
 * auf Einstellungen, und die Meldung stand unter "Es wurde nichts gespeichert", auch wenn der Knopf nichts
 * speichern wollte. Jetzt: derselbe Reiter, Meldung "Es wurde nichts ausgefuehrt" (unten, $mi_misslungen). */
$mi_wunsch_wache = (isset($_POST['activetab']) && is_string($_POST['activetab'])) ? $_POST['activetab'] : '';
if ($mi_wache !== '') {
    // Abgewiesen heisst gemeldet - und es wird NICHTS ausgefuehrt.
    $_POST = array();
}

/* Aktiver Reiter.
 *
 * Er kommt aus dem abgesendeten Formular (activetab) oder aus der Adresse
 * (?form=...). Letzteres brauchen die Reiter, seit sie echte Verweise sind.
 * Die Positivliste MUSS jeden Reiter enthalten - fehlt einer, ist er
 * sichtbar und anklickbar, aber nach jedem Absenden springt die Seite
 * zurueck auf Einstellungen. Die Zeile darunter, die Reiterleiste im HTML
 * und die id der Flaechen muessen deckungsgleich bleiben; der Reiter Test
 * zaehlt das nach (mi_smactive_probe). */
$mi_muster = '/^tab-(settings|schaubild|mqtt|loxone|automatik|test|log)\z/';
$mi_wunsch = $mi_wunsch_wache !== ''
    ? $mi_wunsch_wache
    : (isset($_GET['form']) && is_string($_GET['form']) ? 'tab-' . $_GET['form'] : '');
$mi_tab = preg_match($mi_muster, $mi_wunsch) ? $mi_wunsch : 'tab-settings';

$mi_test_titel = '';
$mi_test_text  = '';
// O2 (ab 4.5.10): Farbe des Testkastens nach Ergebnis, und eine eigene Liste
// fuer Vorgaenge, die nichts speichern (Dienstknoepfe) oder halb gelangen.
$mi_test_ok    = true;
$mi_misslungen = array();
if ($mi_wache !== '') {
    $mi_misslungen[] = sprintf(mi_t('UI.WACHE_NICHTS'), $mi_wache);
}
// X-2 (Verbesserungsbau 30.09.2026): die Eingaben eines beanstandeten
// Formulars fuer das GET nach der Umleitung (mi_x2_eingaben) - und beim GET
// die mitgereisten (mi_x2_pruefen).
$mi_eingaben = null;
$mi_x2 = null;
$mi_sb = require __DIR__ . '/schaubild_linie.php';
$mi_sb_felder = mi_fmt() . '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';

/* O1 (ab 4.5.10): das Ergebnis des vorigen POST - NUR beim GET gelesen
 * (Regeln/04: beim POST ist die Fehlerliste zugleich der Sammler der
 * Eingabepruefung, eine alte Meldung darin verhinderte das naechste
 * Speichern). mi_einmal_abholen() loescht die Datei beim Lesen. */
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    schaubild_abruf($mi_sb, $mi_sb_felder);
    $mi_em = mi_einmal_abholen();
    if (is_array($mi_em)) {
        $mi_emliste = function ($s) use ($mi_em) {
            return (isset($mi_em[$s]) && is_array($mi_em[$s]))
                ? array_values(array_filter($mi_em[$s], 'is_string')) : array();
        };
        $mi_fehler     = array_merge($mi_fehler, $mi_emliste('fehler'));
        $mi_misslungen = $mi_emliste('misslungen');
        $mi_hinweise   = array_values(array_unique(array_merge($mi_hinweise, $mi_emliste('hinweise'))));
        $mi_meldung    = (isset($mi_em['meldung']) && is_string($mi_em['meldung'])) ? $mi_em['meldung'] : '';
        $mi_test_titel = (isset($mi_em['test_titel']) && is_string($mi_em['test_titel'])) ? $mi_em['test_titel'] : '';
        $mi_test_text  = (isset($mi_em['test_text']) && is_string($mi_em['test_text'])) ? $mi_em['test_text'] : '';
        $mi_test_ok    = !empty($mi_em['test_ok']);
        $mi_x2         = mi_x2_pruefen(isset($mi_em['eingaben']) ? $mi_em['eingaben'] : null);
    }
}

/* GENAU EINE Aktion je Anfrage.
 *
 * Bis 4.3.2 stand jeder Handler fuer sich, und ein POST, das zwei
 * Aktionsfelder trug, loeste BEIDE aus. Gemessen mit "speichern" und
 * "dienst=stop" zugleich: der UDP-Port wurde geschrieben, angezeigt wurde
 * aber ausschliesslich der rote Kasten "Es wurde nichts gespeichert" - die
 * Ueberschrift log. Ein Sicherheitsloch war es nicht (ohne gueltiges
 * Formularmerkmal kommt nichts durch), eine falsche Auskunft schon.
 *
 * Fail closed: bei mehr als einer Aktion wird KEINE ausgefuehrt. */
$mi_aktionen = array('speichern', 'speichern_suchen', 'mqtt_speichern',
                     'bez_speichern', 'dienst', 'test', 'schalten', 'vorlage',
                     'mi_sichern', 'mi_zurueck', 'auto_speichern', 'action');
$mi_gesetzt = array();
foreach ($mi_aktionen as $mi_a) {
    if (isset($_POST[$mi_a])) { $mi_gesetzt[] = $mi_a; }
}
if (count($mi_gesetzt) > 1) {
    $mi_fehler[] = sprintf(mi_t('UI.MEHRERE_AKTIONEN'),
                           mi_e(implode(', ', $mi_gesetzt)));
    $_POST = array();
}

/* Ohne ablegbares Formularmerkmal ist die Oberflaeche nicht bedienbar - das
 * gehoert gesagt, bevor der erste Knopf ins Leere greift. */
if (mi_formtoken() === '') {
    $mi_hinweise[] = sprintf(mi_t('UI.WACHE_UNABLEGBAR'), mi_e($mi_p['datadir']));
}

/* Fehlende Schluessel werden AUFGESCHRIEBEN, nicht bei jedem Lauf neu
 * angenommen. Ein stiller Vorgabewert ist eine Annahme, keine Auskunft. */
/* M10 (4.5.18): NICHT waehrend einer Aktualisierung - sonst wird im Upgrade-Fenster aus der mitgelieferten
 * Vorgabe "Eigenes", und postinstall.sh spielt die Zweitschrift nicht zurueck. */
/* 4.5.28 (Entscheidung des Hausherrn 15.11.2026, "Ja, nennen und stehen lassen"): ergaenzt wird nur, was fehlt; eine
 * Einstellung der Datei, die diese Fassung nicht kennt, bleibt stehen und wird mit Namen genannt, nie mit Wert. Bis
 * 4.5.27 fiel sie hier still weg (mi_config_read() las nur die Vorgaben). Derselbe Kern wie in der Probe im Reiter
 * Test (mi_cfg_vervollstaendigen_datei()). */
if ($mi_fehlten && $mi_wache === '' && !mi_upgrade_laeuft()) {
    list($mi_vok, $mi_verg, $mi_vfremd, $mi_vschreib) = mi_cfg_vervollstaendigen_datei($mi_p['config']);
    if ($mi_vok && $mi_verg) {
        $mi_hinweise[] = mi_cfg_ergaenzt_satz($mi_verg, $mi_vfremd, $mi_vschreib);
    }
}

/* ---------------------------------------------------------------- *
 * 5. Handler
 * ---------------------------------------------------------------- */

// ---------- Schaubild (schaubild.php, schaubild_linie.php) ----------
if (isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($mi_sb_ok, $mi_sb_satz) = schaubild_absenden($mi_sb, $_POST);
    if ($mi_sb_ok) { $mi_meldung = mi_e($mi_sb_satz); } else { $mi_misslungen[] = mi_e($mi_sb_satz); }
    $mi_tab = 'tab-schaubild';
}

// ---------- Einstellungen speichern ----------
/* Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 4.5.34: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ((isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['meld_test'])) {
    list($mi_at, $mi_ag) = mi_meld_test();
    if ($mi_at) { $mi_hinweise[] = mi_e(mi_t('SIGNALMELDUNG.T_OK')); } else { $mi_fehler[] = mi_e($mi_ag); }
    $mi_tab = 'tab-settings';
}
if ((isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['ansage_test'])) {
    list($mi_at, $mi_ag) = mi_ansage_test();
    if ($mi_at) { $mi_hinweise[] = mi_e(mi_t('ANSAGEPLUGIN.M_TEST_OK')); } else { $mi_fehler[] = mi_e(mi_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $mi_ag); }
    $mi_tab = 'tab-settings';
}
if ((isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['ansage_speichern'])) {
    list($mi_ao, $mi_af, $mi_ah) = mi_ansage_post($_POST);
    if ($mi_af) { foreach ($mi_af as $mi_ax) { $mi_fehler[] = mi_e($mi_ax); } }
    elseif ($mi_ao) { $mi_hinweise[] = mi_e(trim(mi_t('ANSAGEPLUGIN.M_OK') . ' ' . implode(' ', $mi_ah))); }
    else { $mi_fehler[] = mi_e(mi_t('ANSAGEPLUGIN.M_FEHL')); }
    $mi_tab = 'tab-settings';
}
if (isset($_POST['speichern']) || isset($_POST['speichern_suchen'])) {
    $neu = $mi_cfg;
    $mi_x2_falsch = array();

    /* Jedes Feld durch mi_wert_pruefen() - dieselbe Positivliste, die auch
     * die zurueckgespielte Sicherung benutzt. Eine zweite Wahrheit ueber
     * zulaessige Werte gibt es nicht. */
    // 4.5.27: dazu tls (Verbindung zum Miniserver, G1).
    foreach (array('MINISERVER', 'UDP_PORT', 'maxConnectionLifetime',
                   'region', 'abfragetakt', 'lox_timeout', 'tls') as $feld) {
        $roh = isset($_POST[$feld]) ? $_POST[$feld] : '';
        if (!is_string($roh)) {
            $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), mi_e($feld));
            $mi_x2_falsch[] = $feld;
            continue;
        }
        $roh = trim($roh);
        $f = mi_wert_pruefen($feld, $roh);
        if ($f !== '') {
            $mi_fehler[] = $f;
            $mi_x2_falsch[] = $feld;
        } else {
            $neu[$feld] = $roh;
        }
    }

    $neu['DEBUG'] = (isset($_POST['DEBUG']) && $_POST['DEBUG'] === '1') ? '1' : '0';

    /* is_string() ZUERST. Mit MideaPassword[]=x war die Pruefung "leer heisst
     * unveraendert" bis 4.2.12 wirkungslos: ein Feld ist nicht '', der Wert
     * ging durch, und in der Datei stand danach MideaPassword=Array - das
     * gespeicherte Kennwort war zerstoert. Gemessen. */
    /* Auch diese beiden durch mi_wert_pruefen().
     *
     * Bis 4.3.2 wurde hier nur is_string() geprueft. Ein Kennwort mit einem
     * Zeilenumbruch darin fiel dann erst in mi_config_write() ueber
     * mi_wert_taugt() - richtig abgewiesen, aber gemeldet als "Die Datei
     * midea2lox.cfg liess sich nicht schreiben. Bitte die Rechte im
     * Konfigurationsordner pruefen." Der Anwender suchte damit im
     * Rechteordner nach einem Fehler, der in seinem Eingabefeld stand.
     * Gemessen. */
    if (isset($_POST['MideaUser'])) {
        if (!is_string($_POST['MideaUser'])) {
            $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'MideaUser');
            $mi_x2_falsch[] = 'MideaUser';
        } else {
            $f = mi_wert_pruefen('MideaUser', trim($_POST['MideaUser']));
            if ($f !== '') {
                $mi_fehler[] = $f;
                $mi_x2_falsch[] = 'MideaUser';
            } else {
                $neu['MideaUser'] = trim($_POST['MideaUser']);
            }
        }
    }
    /* b1 (Verbesserungsbau 30.09.2026): das Kennwort geht UNGEKUERZT in die
     * Pruefung und in die Datei - Leerzeichen am Rand gehoeren dazu
     * (mi_kennwort_kodieren in mi_lib.php). */
    if (isset($_POST['MideaPassword'])) {
        if (!is_string($_POST['MideaPassword'])) {
            $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'MideaPassword');
            $mi_x2_falsch[] = 'MideaPassword';
        } elseif ($_POST['MideaPassword'] !== ''
                  && ($f = mi_wert_pruefen('MideaPassword', $_POST['MideaPassword'])) !== '') {
            $mi_fehler[] = $f;
            // Markiert wird das Feld, sein Inhalt reist NIE mit (X-2).
            $mi_x2_falsch[] = 'MideaPassword';
        } elseif ($_POST['MideaPassword'] !== '') {
            // Leeres Passwortfeld heisst "unveraendert lassen", nicht
            // "loeschen" - geloescht wird ueber den ausdruecklichen Haken.
            $neu['MideaPassword'] = $_POST['MideaPassword'];
        }
    }
    if (isset($_POST['MideaPassword_loeschen']) && $_POST['MideaPassword_loeschen'] === '1') {
        $neu['MideaPassword'] = '';
    }

    /* Auch der selbst ermittelte Wert wird geprueft.
     *
     * mi_localip() faellt auf gethostbyname(gethostname()) zurueck, und das
     * liefert bei Misserfolg den HOSTNAMEN zurueck, nicht etwa nichts. In
     * der Datei stand dann "LoxberryIP=loxberry" - ein Wert, den die eigene
     * Positivliste abweist, und der Dienst endete beim Binden mit
     * "Bind failed". Ist der Wert unbrauchbar, bleibt der bisherige stehen
     * und die Seite sagt es. */
    $mi_ipneu = mi_localip();
    if (mi_wert_pruefen('LoxberryIP', $mi_ipneu) === '') {
        $neu['LoxberryIP'] = $mi_ipneu;
    } else {
        $mi_hinweise[] = sprintf(mi_t('UI.LOCALIP_UNBRAUCHBAR'), mi_e($mi_ipneu));
    }

    if (!$mi_fehler) {
        if (mi_config_write($neu)) {
            $mi_cfg = mi_config_read();
            if (isset($_POST['speichern_suchen'])) {
                require_once __DIR__ . '/mi_test.php';
                /* Auch dieser Zweig zieht den Dienst nach.
                 *
                 * Bis 4.3.2 fehlte der Neustart hier als einzigem
                 * Speicherweg. Wer den UDP-Port aenderte und diesen Knopf
                 * nahm, hatte danach eine Datei mit dem neuen Port, einen
                 * Dienst auf dem alten - der Python-Teil liest den Port nur
                 * beim Start - und einen Reiter Loxone, der ab sofort den
                 * neuen dokumentierte. */
                /* C4 (ab 4.5.10): ERST suchen, DANN neu starten. Bis 4.5.9
                 * stand der Neustart vor der Suche - eine neu gefundene
                 * Adresse kam damit erst beim naechsten Neustart im Dienst
                 * an (Bericht code Befund 4). Der Dienst uebernimmt eine
                 * geaenderte devices.cfg inzwischen auch selbst. */
                list($mi_test_titel, $mi_test_text, $mi_test_ok) = mi_test_ausfuehren('discover', $mi_cfg);
                $was = mi_dienst('restart');
                $mi_meldung = ($was === '')
                    ? mi_t('UI.GESPEICHERT_SUCHE')
                    : mi_t('UI.GESPEICHERT_SUCHE_OHNE_DIENST');
                $mi_tab = 'tab-test';
            } else {
                $was = mi_dienst('restart');
                if ($was === '') {
                    $mi_meldung = mi_t('UI.GESPEICHERT_NEUSTART');
                } else {
                    $mi_meldung = mi_t('UI.GESPEICHERT_OHNE_DIENST');
                }
                $mi_tab = 'tab-settings';
            }
        } else {
            $mi_fehler[] = mi_t('UI.CFG_SCHREIBFEHLER');
        }
    }
    if ($mi_fehler) {
        $mi_tab = 'tab-settings';
        $mi_eingaben = mi_x2_eingaben('settings', $mi_x2_falsch);
    }
}

// ---------- MQTT speichern (eigener Handler, eigener Reiter) ----------
if (isset($_POST['mqtt_speichern'])) {
    $roh = isset($_POST['mqtt_praefix']) ? $_POST['mqtt_praefix'] : '';
    $mi_x2_falsch = array();
    if (!is_string($roh)) {
        $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'mqtt_praefix');
        $mi_x2_falsch[] = 'mqtt_praefix';
    } else {
        /* Nr. 19 (B-Nachzug 01.10.2026): nur Leerraum am Rand faellt still
         * weg. Bis 4.5.12 schnitt diese Zeile auch Schraegstriche ab - aus
         * "/midea/" wurde still "midea" gespeichert, obwohl die
         * Positivliste den Schraegstrich am Rand abweist. Jetzt beanstandet
         * sie ihn, und gespeichert wird nichts. */
        $roh = trim($roh);
        $f = mi_wert_pruefen('mqtt_praefix', $roh);
        if ($f !== '') {
            $mi_fehler[] = $f;
            $mi_x2_falsch[] = 'mqtt_praefix';
        } elseif (hb_bereich($roh) !== '' && $roh !== (string) mi_cfg($mi_cfg, 'mqtt_praefix', '')) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
            // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
            /* 4.5.34 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
             * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
             * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
            $mi_fehler[] = sprintf(mi_t('HAUSBEREICH.FEHLER'), mi_e($roh), mi_e(hb_bereich($roh)));
            $mi_x2_falsch[] = 'mqtt_praefix';
        } else {
            $neu = $mi_cfg;
            $mi_alt_praefix = mi_mqtt_topic($mi_cfg);
            $neu['mqtt_praefix'] = $roh;
            // Gruppe 15 (4.5.18): die Haken der MQTT-Befehle (Kaestchen - fehlt heisst aus; der zweite ist ohne
            // den ersten ausgegraut und kommt dann nicht mit).
            $neu['befehle_mqtt_ein'] = (isset($_POST['befehle_mqtt_ein']) && $_POST['befehle_mqtt_ein'] === '1') ? '1' : '0';
            $neu['befehle_eingreifend_ein'] = (isset($_POST['befehle_eingreifend_ein'])
                && $_POST['befehle_eingreifend_ein'] === '1') ? '1' : '0';
            if (mi_config_write($neu)) {
                $mi_cfg = mi_config_read();
                /* M1 (ab 4.5.10): das bisherige Praefix merken. Der Dienst
                 * raeumt es nach dem Neustart am Broker ab (mit Nachlesen),
                 * die Deinstallation spaetestens. Bis 4.5.9 blieben 19
                 * retained Themen darunter stehen, auch connection/status
                 * (Bericht mqtt M1). */
                if ($mi_alt_praefix !== mi_mqtt_topic($mi_cfg)) {
                    if (mi_praefix_merken($mi_alt_praefix)) {
                        $mi_hinweise[] = sprintf(mi_t('UI.PRAEFIX_ALT_ABRAEUMEN'), mi_e($mi_alt_praefix));
                    } else {
                        $mi_hinweise[] = sprintf(mi_t('UI.PRAEFIX_LISTE_FEHLER'),
                                                 mi_e($mi_p['praefixe']), mi_e($mi_alt_praefix));
                    }
                }
                /* Das Abo wandert mit. Wer das Praefix aendert und die
                 * mqtt_subscriptions.cfg stehen laesst, abonniert danach
                 * einen Zweig, in den niemand mehr schreibt.
                 *
                 * Der Rueckgabewert wird ANGESEHEN. Bis 4.3.2 wurde er
                 * verworfen, und die Seite meldete gruen "Das Abo wurde
                 * mitgeschrieben", waehrend im selben Seitenaufbau darunter
                 * stand, die Datei fehle. Zwei einander widersprechende
                 * Saetze auf einer Seite - gemessen. */
                if (!mi_abo_datei_schreiben($mi_cfg)) {
                    $mi_hinweise[] = sprintf(mi_t('UI.ABO_SCHREIBFEHLER'),
                                             mi_e($mi_p['abo']));
                }
                $was = mi_dienst('restart');
                if ($was === '') {
                    $mi_meldung = mi_t('UI.MQTT_GESPEICHERT');
                } else {
                    $mi_meldung = mi_t('UI.GESPEICHERT_OHNE_DIENST');
                }
            } else {
                $mi_fehler[] = mi_t('UI.CFG_SCHREIBFEHLER');
            }
        }
    }
    $mi_tab = 'tab-mqtt';
    if ($mi_fehler) {
        $mi_eingaben = mi_x2_eingaben('mqtt', $mi_x2_falsch);
    }
}

// ---------- Die Automatik speichern ----------
if (isset($_POST['auto_speichern'])) {
    $mi_neu_auto = $mi_cfg;
    $mi_x2_falsch = array();
    /* 4.5.22: Mit Sonnenstrom vorkuehlen - die Felder je Geraet (vk[<Nummer>][<Feld>]) werden zur
     * EINEN Zeile "vorkuehlen" zusammengesetzt und danach wie jeder Schluessel durch
     * mi_wert_pruefen() geschickt. Die Zeile steht auch in $_POST, damit sie nach einer
     * Beanstandung mit den Eingaben zurueckreist (X-2). */
    if (isset($_POST['vk'])) {
        if (!is_array($_POST['vk'])) {
            $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'vk');
        } else {
            $mi_vk = array();
            foreach ($_POST['vk'] as $mi_vid => $mi_vf) {
                $mi_vid = (string) $mi_vid;
                if (!preg_match('/^[0-9]{10,19}\z/', $mi_vid) || !is_array($mi_vf)) {
                    $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'vk');
                    continue;
                }
                $mi_vk[$mi_vid] = array();
                foreach (mi_vk_vorgaben() as $mi_vn => $mi_vv) {
                    $mi_vk[$mi_vid][$mi_vn] = (isset($mi_vf[$mi_vn]) && is_string($mi_vf[$mi_vn])
                                               && mi_wert_taugt($mi_vf[$mi_vn]))
                        ? trim($mi_vf[$mi_vn]) : $mi_vv;
                }
            }
            $_POST['vorkuehlen'] = mi_vk_bauen($mi_vk);
        }
    }
    /* Jedes Feld durch mi_wert_pruefen(), und Beanstandungen werden
     * GESAMMELT, nicht ueberschrieben - sonst berichtigt der Anwender einen
     * Fehler nach dem anderen statt alle auf einmal. */
    foreach (array('auto_ein', 'auto_thema_regel', 'auto_thema_pv', 'auto_pv_ab',
                   'auto_verschiebung', 'auto_soll_min', 'auto_soll_max',
                   'auto_turbo', 'auto_schalten', 'auto_sperrzeit',
                   'auto_max_alter', 'auto_takt', 'auto_geraete',
                   'fenster_ein', 'fenster_frist', 'fenster_zuordnung',
                   'anwesenheit_ein', 'anwesenheit_verhalten', 'anwesenheit_verschiebung',
                   'anwesenheit_frist', 'anwesenheit_geraete', 'vorkuehlen') as $mi_k) {
        if (!isset($_POST[$mi_k])) { continue; }
        if (!is_string($_POST[$mi_k])) {
            $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), mi_e($mi_k));
            $mi_x2_falsch[] = $mi_k;
            continue;
        }
        $mi_w = trim($_POST[$mi_k]);
        $mi_f = mi_wert_pruefen($mi_k, $mi_w);
        if ($mi_f !== '') {
            $mi_fehler[] = $mi_f;
            $mi_x2_falsch[] = $mi_k;
            continue;
        }
        $mi_neu_auto[$mi_k] = $mi_w;
    }
    /* Zwei Werte, die einzeln stimmen und zusammen nicht: eine Untergrenze
     * ueber der Obergrenze. Der Dienst faengt das ab und bleibt aus - hier
     * gehoert es aber schon gesagt, statt es erst im Protokoll zu finden. */
    if (!$mi_fehler
        && (int) $mi_neu_auto['auto_soll_min'] > (int) $mi_neu_auto['auto_soll_max']) {
        $mi_fehler[] = mi_t('UI.PRUEF_SOLL_VERDREHT');
        $mi_x2_falsch[] = 'auto_soll_min';
        $mi_x2_falsch[] = 'auto_soll_max';
    }
    /* Eingeschaltet ohne ein einziges Thema waere ein Schalter ohne Wirkung. */
    if (!$mi_fehler && $mi_neu_auto['auto_ein'] === '1'
        && $mi_neu_auto['auto_thema_regel'] === ''
        && $mi_neu_auto['auto_thema_pv'] === '') {
        $mi_fehler[] = mi_t('UI.PRUEF_AUTO_OHNE_THEMA');
        $mi_x2_falsch[] = 'auto_ein';
        $mi_x2_falsch[] = 'auto_thema_regel';
        $mi_x2_falsch[] = 'auto_thema_pv';
    }
    /* c1: eingeschaltet ohne ein einziges zugeordnetes Fenster waere ein
     * Schalter ohne Wirkung. */
    if (!$mi_fehler && $mi_neu_auto['fenster_ein'] === '1'
        && $mi_neu_auto['fenster_zuordnung'] === '') {
        $mi_fehler[] = mi_t('UI.PRUEF_FENSTER_OHNE_ZUORDNUNG');
        $mi_x2_falsch[] = 'fenster_ein';
        $mi_x2_falsch[] = 'fenster_zuordnung';
    }
    /* c1: eine Geraetenummer, die devices.cfg nicht kennt, ist kein Fehler
     * (das Geraet kann nach der naechsten Suche kommen) - aber gesagt wird es. */
    if (!$mi_fehler) {
        $mi_fz = mi_fenster_zuordnung($mi_neu_auto['fenster_zuordnung']);
        $mi_fbek = array();
        foreach (mi_devices() as $mi_fd) { $mi_fbek[(string) $mi_fd['id']] = true; }
        $mi_funbek = is_array($mi_fz) ? array_diff(array_map('strval', array_keys($mi_fz)),
                                                    array_keys($mi_fbek)) : array();
        if ($mi_funbek) {
            $mi_hinweise[] = sprintf(mi_t('UI.FENSTER_GERAET_UNBEKANNT'),
                                     mi_e(implode(', ', $mi_funbek)));
        }
    }
    if (!$mi_fehler) {
        if (!mi_config_write($mi_neu_auto)) {
            $mi_fehler[] = mi_t('UI.CFG_SCHREIBFEHLER');
        } else {
            $mi_cfg = mi_config_read();
            // Der Dienst liest die Automatik NUR beim Start - ohne Neustart
            // gilt weiter, was vorher eingestellt war.
            $mi_was_auto = mi_dienst('restart');
            $mi_meldung = ($mi_was_auto === '')
                ? mi_t('UI.AUTO_GESPEICHERT')
                : mi_t('UI.AUTO_GESPEICHERT_OHNE_DIENST');
        }
    }
    $mi_tab = 'tab-automatik';
    if ($mi_fehler) {
        $mi_eingaben = mi_x2_eingaben('automatik', $mi_x2_falsch);
    }
}

// ---------- Bezeichnungen der Geraete speichern ----------
if (isset($_POST['bez_speichern'])) {
    $zuordnung = array();
    $mi_x2_falsch = array();
    $roh = isset($_POST['bezeichnung']) ? $_POST['bezeichnung'] : array();
    if (!is_array($roh)) {
        $mi_fehler[] = sprintf(mi_t('UI.PRUEF_UNTAUGLICH'), 'bezeichnung');
    } else {
        foreach ($roh as $id => $wert) {
            $id = trim((string) $id);
            // 10 bis 19 Ziffern - dieselbe Grenze wie im Dienst.
            // data/midea2lox.py sucht die Geraetenummer mit
            // "len(eachArg) in range(10,20) and eachArg.isdigit()". Eine
            // neun- oder zwanzigstellige Nummer nahm die Oberflaeche bis
            // 4.3.2 an, der Dienst erkannte sie nie als Geraetenummer.
            if (!preg_match('/^\d{10,19}$/', $id)) {
                $mi_fehler[] = sprintf(mi_t('UI.PRUEF_GERAETE_ID'), mi_e($id));
                continue;
            }
            if (!is_string($wert) || !mi_wert_taugt($wert) || strlen(trim($wert)) > 120) {
                $mi_fehler[] = sprintf(mi_t('UI.PRUEF_BEZEICHNUNG'), mi_e($id));
                $mi_x2_falsch[] = 'bezeichnung[' . $id . ']';
                continue;
            }
            $zuordnung[$id] = trim($wert);
        }
    }
    // Alle Beanstandungen melden - aber nur dann speichern, wenn keine da
    // ist. Melden ist richtig, halb speichern nicht.
    if (!$mi_fehler && $zuordnung) {
        if (mi_devices_bezeichnung_schreiben($zuordnung)) {
            $mi_meldung = mi_t('UI.BEZ_GESPEICHERT');
        } else {
            $mi_fehler[] = mi_t('UI.BEZ_SCHREIBFEHLER');
        }
    }
    $mi_tab = 'tab-settings';
    if ($mi_fehler) {
        $mi_eingaben = mi_x2_eingaben('geraete', $mi_x2_falsch);
    }
}

// ---------- Dienst steuern ----------
if (isset($_POST['dienst'])) {
    $was = is_string($_POST['dienst']) ? $_POST['dienst'] : '';
    $ergebnis = mi_dienst($was);
    if ($ergebnis === '') {
        if ($was === 'stop') {
            $mi_meldung = mi_t('UI.DIENST_ANGEHALTEN');
        } elseif ($was === 'start') {
            $mi_meldung = mi_t('UI.DIENST_GESTARTET');
        } else {
            $mi_meldung = mi_t('UI.DIENST_NEU');
        }
    } elseif ($ergebnis === 'fehlt') {
        // Bis 4.2.12 meldeten BEIDE Faelle "Startskript fehlt" - auch der,
        // in dem gar keine gueltige Aktion angefordert war.
        // O2 (ab 4.5.10): ein Dienstknopf speichert nichts - sein Scheitern
        // steht nicht unter "Es wurde nichts gespeichert".
        $mi_misslungen[] = sprintf(mi_t('UI.DIENST_SKRIPT_FEHLT'), mi_e($mi_p['daemon']));
    } elseif ($ergebnis === 'aktualisierung') {
        // Seit 4.5.7: waehrend einer Aktualisierung startet das Startskript
        // nicht und endet trotzdem mit 0. Ohne diesen Zweig stuende hier
        // "Der Dienst wurde neu gestartet" - eine Behauptung ohne Wirkung.
        $mi_hinweise[] = mi_t('UI.DIENST_UPGRADE');
    } elseif ($ergebnis === 'fehlgeschlagen') {
        // Seit 4.4.0 unterscheidbar: das Startskript LIEF, hat aber mit
        // einem Fehler geendet. Bis dahin meldete die Oberflaeche in diesem
        // Fall gruen "Der Dienst wurde gestartet".
        $mi_misslungen[] = mi_t('UI.DIENST_FEHLGESCHLAGEN');
    } else {
        $mi_misslungen[] = mi_t('UI.DIENST_UNBEKANNT');
    }
    $mi_tab = 'tab-settings';
}

// ---------- Pruefungen und Schaltbefehle des Reiters Test ----------
if (isset($_POST['test'])) {
    require_once __DIR__ . '/mi_test.php';
    $was = is_string($_POST['test']) ? $_POST['test'] : '';
    list($mi_test_titel, $mi_test_text, $mi_test_ok) = mi_test_ausfuehren($was, $mi_cfg);
    $mi_tab = 'tab-test';
}
if (isset($_POST['schalten'])) {
    require_once __DIR__ . '/mi_test.php';
    $id  = isset($_POST['schalt_id'])  && is_string($_POST['schalt_id'])  ? $_POST['schalt_id']  : '';
    $bef = isset($_POST['schalt_bef']) && is_string($_POST['schalt_bef']) ? $_POST['schalt_bef'] : '';
    $trocken = isset($_POST['schalten']) && $_POST['schalten'] === 'trocken';
    list($mi_test_titel, $mi_test_text, $mi_test_ok) = mi_schalten($mi_cfg, $id, $bef, $trocken);
    $mi_tab = 'tab-test';
}

// ---------- Loxone-Vorlagen herunterladen ----------
/* isset() an der Lesestelle - wie mi_wachposten() in mi_lib.php es schon
 * tut; unter der Kommandozeile gibt es REQUEST_METHOD nicht (13.09.2026). */
if (isset($_SERVER['REQUEST_METHOD'])
    && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vorlage'])) {
    $welche = is_string($_POST['vorlage']) ? $_POST['vorlage'] : '';
    // Gruppe 15 (4.5.18): die Eingangsvorlage ist entfallen; neu die Vorlage MQTT-Befehle.
    if ($welche === 'ausgang') {
        list($mi_vname, $mi_vinhalt) = mi_vorlage_ausgang($mi_cfg);
    } else {
        list($mi_vname, $mi_vinhalt) = mi_vorlage_mqtt_out($mi_cfg);
    }
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/x-download');
    header('Content-Disposition: attachment; filename="' . $mi_vname . '"');
    echo $mi_vinhalt;
    exit;
}

/* ---------------- Einstellungen sichern ----------------
 *
 * Seit 4.5.28 baut das gemeinsame Sicherungsmodul Kopf und Inhalt (sicherung_bauen(), Beschreibung
 * mi_sicherung_beschreibung()): _hinweis, _plugin = Midea2Lox, _fassung, _stand, bei Bedarf _warnung (X-3: das
 * Zurueckspielen wiese diese Datei ab - nur Namen, nie Werte), danach jede Einstellung oben samt Midea-Konto, die
 * Sprachansagen ohne Sprechtoken und der Teil "geraete". Bis 4.5.27 lagen die Einstellungen unter "einstellungen".
 *
 * Ausgegeben wird die VOLLE Konfiguration. Bei diesem Plugin ist das Geheimnis nicht nur das Midea-Kennwort, sondern
 * token und key je Geraet aus devices.cfg: nur damit kommt das Plugin ohne die Wolke an ein V3-Geraet. Ohne sie
 * stuenden nach dem Zurueckspielen alle Felder richtig, und man muesste trotzdem neu suchen lassen - die Datei waere fuer
 * ihren eigentlichen Zweck, den Umzug, wertlos. Damit traegt sie ein Geheimnis, und der Warnkasten am Knopf sagt das.
 *
 * Kodiert wie sicherung_json() und dazu JSON_INVALID_UTF8_SUBSTITUTE wie seit 4.3.3: eine von Hand in Latin-1
 * bearbeitete devices.cfg liess json_encode() bis 4.3.2 mit false enden, und der Knopf lieferte nichts. Bei gueltigem
 * UTF-8 sind die Bytes dieselben wie die von sicherung_json(). */
if (isset($_SERVER['REQUEST_METHOD'])
    && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mi_sichern'])) {
    $mi_js = json_encode(sicherung_bauen(mi_sicherung_beschreibung(), mi_sicherung_jetzt(), mi_sicherung_teile()),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (is_string($mi_js) && $mi_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="midea2lox_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $mi_js;
        exit;
    }
    $mi_misslungen[] = mi_t('UI.SICH_DL_FEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * Seit 4.5.28 ueber das gemeinsame Sicherungsmodul. sicherung_eingang() prueft den Haken zurueck_ok (ohne ihn wird
 * nichts gelesen und nichts geaendert), dann is_uploaded_file(), den Fehlercode des Uploads und die Groesse (256 KB
 * wie bisher) - das tat bis 4.5.27 dieser Zweig selbst. sicherung_zurueckspielen() liest (eine Sicherung bis 4.5.27
 * mit den Einstellungen unter "einstellungen" und den Geraeten daneben packt das Modul aus), prueft jeden Wert und
 * jedes Geraet, verwirft Unbekanntes mit Namen und aendert bei einer Beanstandung gar nichts. Gespeichert wird genau
 * der Stand, den das Modul liefert (mi_sicherung_speichern(): Geraetedatei zuerst, dann die Konfiguration, dann die
 * Zweitschriften). Danach wie bis 4.5.27, im Rueckruf 'nachziehen':
 *   - M1 (ab 4.5.10): ein anderes Praefix aus der Sicherung - das bisherige merken, der Dienst raeumt es nach dem
 *     Neustart ab;
 *   - die Abo-Datei des Gateways neu schreiben;
 *   - wie viele Geraete die Datei trug (keine: die Geraetedatei blieb, wie sie war);
 *   - den Dienst neu starten UND sagen, was mit ihm geschah (Punkt 7 der sieben).
 * Die Saetze des Moduls sind maskiert, die Meldungen dieser Seite werden roh ausgegeben. */
if (isset($_SERVER['REQUEST_METHOD'])
    && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mi_zurueck'])) {
    $mi_sb = mi_sicherung_beschreibung();
    list($mi_sroh, $mi_sr) = sicherung_eingang($mi_sb, $_POST, $_FILES, 'mi_sicherung');
    if ($mi_sr === null) {
        $mi_sb['speichern'] = 'mi_sicherung_speichern';
        $mi_sb['nachziehen'] = function ($neu, $jetzt, $r) use ($mi_p) {
            $saetze = array();
            /* DIE KONFIGURATION NEU LESEN (wie bis 4.5.27): sonst zeigte das Formular darunter weiter den alten Stand. */
            $nach = mi_config_read();
            $alt_praefix = mi_mqtt_topic($jetzt);
            if ($alt_praefix !== mi_mqtt_topic($nach)) {
                if (mi_praefix_merken($alt_praefix)) {
                    $saetze[] = sprintf(mi_t('UI.PRAEFIX_ALT_ABRAEUMEN'), mi_e($alt_praefix));
                } else {
                    $saetze[] = sprintf(mi_t('UI.PRAEFIX_LISTE_FEHLER'), mi_e($mi_p['praefixe']), mi_e($alt_praefix));
                }
            }
            if (!mi_abo_datei_schreiben($nach)) {
                $saetze[] = sprintf(mi_t('UI.ABO_SCHREIBFEHLER'), mi_e($mi_p['abo']));
            }
            $mi_ng = (isset($r['teile']['geraete']) && is_array($r['teile']['geraete'])) ? count($r['teile']['geraete']) : 0;
            if ($mi_ng > 0) {
                $saetze[] = sprintf(mi_t('UI.SICH_GERAETE_ZAHL'), $mi_ng);
            } else {
                $saetze[] = mi_t('UI.SICH_GERAETE_KEINE');
            }
            /* AUSGESCHRIEBEN statt als Bedingungsausdruck: sprachplatzhalter_pruefen.py erkennt einen Schluessel nur,
             * wenn er woertlich in der Klammer der Sprachfunktion steht. */
            if (mi_dienst('restart') === '') {
                $saetze[] = mi_t('UI.SICH_DIENST_NEU');
            } else {
                $saetze[] = mi_t('UI.SICH_DIENST_FEHL');
            }
            return $saetze;
        };
        $mi_sb['log'] = 'mi_ansage_zeile';
        $mi_sr = sicherung_zurueckspielen($mi_sb, $mi_sroh);
        $mi_cfg = mi_config_read();
    }
    $mi_sm = sicherung_meldungen($mi_sb, $mi_sr);
    foreach ($mi_sm['fehler'] as $mi_s) {
        $mi_fehler[] = $mi_s;
    }
    // Was beim Speichern misslang, sagt die Linie genauer als K_SCHREIBFEHLER (wie bis 4.5.27).
    $mi_sl = mi_sicherung_schreiblage();
    if ($mi_sl === 'geraete') {
        $mi_fehler[] = mi_t('UI.SICH_GERAETE_SCHREIBFEHLER');
    } elseif ($mi_sl === 'halb') {
        // O2: die Geraetedatei IST geschrieben - das gehoert nicht unter "Es wurde nichts gespeichert".
        $mi_misslungen[] = mi_t('UI.SICH_HALB');
    }
    if (!empty($mi_sr['gespeichert']) && !$mi_sm['fehler']) {
        $mi_meldung = implode(' ', $mi_sm['hinweise']);
    } else {
        foreach ($mi_sm['hinweise'] as $mi_s) {
            $mi_hinweise[] = $mi_s;
        }
    }
    $mi_tab = 'tab-settings';
}

/* ---------------------------------------------------------------- *
 * O1 (ab 4.5.10): JEDER POST endet mit einer Umleitung 303 (Regeln/04).
 *
 * Bis 4.5.9 wurde die Seite unmittelbar nach dem POST gerendert (HTTP 200,
 * kein Location); F5 wiederholte Speichern, Dienst-Neustart, Anhalten,
 * Zurueckspielen, Geraetesuche und "Befehl senden" (Bericht Oberflaeche
 * Befund 1). Das Ergebnis reist als Einmalmeldung. Die Downloads (Vorlage,
 * Sicherung) haben oben schon mit exit geendet. Laesst sich die Meldung
 * nicht ablegen, wird wie bisher unmittelbar geantwortet - sonst ginge das
 * Ergebnis verloren -, und der Hinweis sagt es.
 * ---------------------------------------------------------------- */
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $mi_abgelegt = mi_einmal_ablegen(array(
        'meldung'    => $mi_meldung,
        'fehler'     => $mi_fehler,
        'misslungen' => $mi_misslungen,
        'hinweise'   => $mi_hinweise,
        'test_titel' => $mi_test_titel,
        'test_text'  => $mi_test_text,
        'test_ok'    => $mi_test_ok ? 1 : 0,
        'eingaben'   => $mi_eingaben,
    ));
    if ($mi_abgelegt && !headers_sent()) {
        header('Location: index.php?form=' . substr($mi_tab, 4), true, 303);
        exit;
    }
    $mi_hinweise[] = sprintf(mi_t('UI.EINMAL_UNABLEGBAR'), mi_e($mi_p['einmal']));
}

$mi_pid     = mi_dienst_pid();
$mi_geraete = mi_devices();
$mi_mq      = mi_mqtt_config();
$mi_topic   = mi_mqtt_topic($mi_cfg);
$mi_port    = mi_cfg($mi_cfg, 'UDP_PORT', '7013');
$mi_ip      = mi_cfg($mi_cfg, 'LoxberryIP', mi_localip());
$mi_bsp     = mi_beispiel_id();

/* Eine unbekannte Region ist ein Aktualisierungsfall, kein Grund zu raten.
 * Bis 4.2.12 bot die Liste elf Regionen an; msmart-ng kennt drei. */
if (!array_key_exists($mi_cfg['region'], mi_regionen())) {
    $mi_hinweise[] = sprintf(mi_t('UI.REGION_UNBEKANNT'), mi_e($mi_cfg['region']));
}
/* O4 (ab 4.5.10): ein Miniserver, den es im LoxBerry nicht (mehr) gibt,
 * bekommt denselben Hinweis wie eine unbekannte Region. Bis 4.5.9 stand die
 * Auswahl dann ohne gewaehlte Option da, und das naechste Speichern schrieb
 * still MINISERVER1 (Bericht Oberflaeche Befund 6). */
$mi_msf = mi_wert_pruefen('MINISERVER', $mi_cfg['MINISERVER']);
if ($mi_msf !== '') {
    $mi_hinweise[] = $mi_msf . ' ' . mi_t('UI.MINISERVER_WAEHLEN');
}

require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
LBWeb::lbheader(plugin_kopftitel('Midea2Lox', __DIR__),
                'https://wiki.loxberry.de/plugins/midea2lox/start', 'help.html');

?>

<style>
.sm-wrap { max-width: 1100px; }
.sm-wrap h2 { color: #4f7d17; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px;
  font-size: 1.15em; margin: 22px 0 8px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.02em; margin: 16px 0 6px; }
/* Welle Bild 19 (4.5.15): Seiten, Schritte, Hinweise und Bild je Baustein-Liste (Bauart Sprachsteuerung 0.12.5). */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
.sm-small { font-size: 0.88em; color: #555; }
.sm-wrap .sm-breit { width: 100%; max-width: 640px; }
.sm-feld { margin: 10px 0; }
.sm-feld > label:first-child { display: block; font-weight: 600; margin-bottom: 4px; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-mono { font-family: monospace; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
  text-decoration: none !important; display: inline-block;
  padding: 9px 18px; cursor: pointer; font-size: 0.95em; color: #444 !important; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-pane { display: none; padding-top: 4px; }
.sm-pane.sm-active { display: block; }
.sm-rollen { overflow-x: auto; max-width: 100%; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; }
.sm-tbl td, .sm-tbl th { border: 1px solid #ddd; padding: 6px 9px; text-align: left; font-size: 0.9em; }
.sm-tbl th { background: #f0f0f0; }
.sm-row { margin: 8px 0; }
.sm-row label { display: block; font-weight: 600; font-size: 0.9em; margin-bottom: 2px; }
.sm-row input, .sm-row select { width: 100%; max-width: 420px; padding: 7px; box-sizing: border-box; }
.sm-alert { padding: 10px 12px; border-radius: 6px; margin: 10px 0; font-size: 0.9em; }
.sm-ok   { background: #eaf5e0; border: 1px solid #6dac20; }
.sm-warn { background: #fdf3e3; border: 1px solid #e0620d; }
.sm-info { background: #eef3f7; border: 1px solid #546e7a; }
.sm-log { background: #1e1e1e; color: #ddd; font-family: monospace; font-size: 0.82em;
  padding: 10px; border-radius: 6px; max-height: 460px; overflow: auto; white-space: pre-wrap; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-wrap .sm-knopfreihe button, .sm-wrap .sm-btn {
  border: 0 !important; border-radius: 6px !important; padding: 9px 16px !important;
  font-size: 0.9em !important; cursor: pointer; color: #fff !important;
  font-weight: 600 !important; text-shadow: none !important; box-shadow: none !important;
  opacity: 1 !important; margin: 0 !important; text-decoration: none; display: inline-block; }
.sm-wrap .sm-b-lesen button,   .sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-b-lesen button:hover,   .sm-wrap .sm-b-lesen button:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-b-technik button, .sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-b-technik button:hover, .sm-wrap .sm-b-technik button:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-b-aktion button,  .sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
.sm-wrap .sm-b-aktion button:hover,  .sm-wrap .sm-b-aktion button:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
.sm-step { border-left: 3px solid #6dac20; padding: 2px 0 2px 12px; margin: 14px 0; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-family: monospace;
  white-space: pre-wrap; font-size: 0.86em; }
.sm-scheibe { width: 12px; height: 12px; border-radius: 50%; display: inline-block;
  margin-right: 6px; vertical-align: -1px; }
.sm-gruen { background: #6dac20; } .sm-rot { background: #c62828; } .sm-grau { background: #9e9e9e; }
/* Statuskacheln - woertlich aus VORLAGE_hausstandard.css.html. In dieser
   Formatierung ist das <b> die grosse gruene Wertzeile, NICHT die
   Beschriftung. */
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. Nachgezogen am
   05.09.2026 nach Regeln/04; Wortlaut aus VORLAGE_hausstandard.css.html.

   Am Geraet gemessen (LoxBerry 4.0.0.15, components.css): die Rahmen-CSS
   zeichnet seit der neuen Oberflaeche selbst einen Pfeil - Regel
   ".lb-content select". Darauf kann sich eine Plugin-Oberflaeche nicht
   verlassen: die Regel gibt es erst seit dieser Fassung, und die eigene
   Feldregel loescht sie, sobald sie die Kurzform "background:" benutzt.
   Dann steht ein Auswahlfeld da, das aussieht wie ein Textfeld.

   Die Raute im SVG wird als %23 geschrieben: eine rohe Raute beendet in
   einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }

</style>

<div class="sm-wrap">

<?php if ($mi_fehler) { ?>
<div class="sm-alert sm-warn"><b><?php echo mi_t('UI.NICHT_GESPEICHERT'); ?></b><ul>
<?php foreach ($mi_fehler as $f) { echo '<li>' . $f . '</li>'; } ?>
</ul></div>
<?php } ?>
<?php if ($mi_misslungen) { ?>
<div class="sm-alert sm-warn"><b><?php echo mi_t('UI.VORGANG_MISSLUNGEN'); ?></b><ul>
<?php foreach ($mi_misslungen as $f) { echo '<li>' . $f . '</li>'; } ?>
</ul></div>
<?php } ?>
<?php if (!$mi_fehler && !$mi_misslungen && $mi_meldung !== '') { ?>
<div class="sm-alert sm-ok"><?php echo $mi_meldung; ?></div>
<?php } ?>
<?php foreach ($mi_hinweise as $h) { ?>
<div class="sm-alert sm-info"><?php echo $h; ?></div>
<?php } ?>

<?php /* Kopf (Entscheidung Nr. 43, seit 4.5.13): Statusuebersicht ueber den
   Reitern, immer sichtbar. Die Dienstzeile stand bis 4.5.12 im Reiter
   Einstellungen. Keine eigene Abfrage: PID, Geraete und Port stehen oben
   schon fest; die Miniserver-Liste kommt aus der LoxBerry-Konfiguration. */
$mi_kms = mi_miniserver_liste();
$mi_knr = (int) substr((string) $mi_cfg['MINISERVER'], 10);
$mi_kname = isset($mi_kms[$mi_knr]['Name']) ? $mi_kms[$mi_knr]['Name'] : $mi_cfg['MINISERVER'];
$mi_kip = isset($mi_kms[$mi_knr]['IPAddress']) ? $mi_kms[$mi_knr]['IPAddress'] : '';
?>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?php echo mi_te('KOPF.EIGENSCHAFT'); ?></th><th><?php echo mi_te('KOPF.WERT'); ?></th></tr>
<tr><td><?php echo mi_te('SETTINGS.HEAD_SERVICE'); ?></td>
    <td><span class="sm-scheibe <?php echo $mi_pid !== null ? 'sm-gruen' : 'sm-rot'; ?>"></span>
<?php
if ($mi_pid !== null) {
    echo sprintf(mi_t('UI.DIENST_LAEUFT_PID'), mi_e($mi_pid));
} else {
    echo sprintf(mi_t('UI.DIENST_GESTOPPT_SIEHE'), mi_te('COMMON.LABEL_LOG'));
}
?></td></tr>
<tr><td><?php echo mi_te('SETTINGS.HEAD_DEVICES'); ?></td>
    <td><?php echo count($mi_geraete); ?></td></tr>
<tr><td><?php echo mi_te('UI.MINISERVER'); ?></td>
    <td><?php echo mi_e($mi_kname) . ($mi_kip !== '' ? ' (' . mi_e($mi_kip) . ')' : ''); ?></td></tr>
<tr><td><?php echo mi_te('UI.UDP_PORT'); ?></td>
    <td><span class="sm-mono"><?php echo mi_e($mi_port); ?></span></td></tr>
<tr><td><?php echo mi_te('SETTINGS.HEAD_MIDEA'); ?></td>
    <td><?php echo mi_te($mi_cfg['MideaUser'] !== '' ? 'KOPF.KONTO_EIGEN' : 'KOPF.KONTO_SAMMEL'); ?></td></tr>
</table>

<!--
 * Reiter als echte Verweise, sm-active vom SERVER.
 *
 * Bis 4.0.0 standen hier <div class="sm-tab"> ohne Verweis, und sm-active
 * vergab allein das JavaScript am Seitenende. Da .sm-pane auf display:none
 * steht, war die Seite ohne JavaScript vollstaendig leer - und die Reiter
 * liessen sich nicht einmal anklicken, weil ein <div> kein Verweis ist.
 *
 * AUSGESCHRIEBEN, nicht aus einem Feld erzeugt. Eine erzeugte Leiste macht
 * hausstandard_pruefen.py blind: die Spalte "tab" stand fuer dieses Plugin
 * seit jeher auf einem Strich. Dass die drei Stellen dabei auseinanderlaufen
 * koennen, faengt die Selbstpruefung im Reiter Test ab (mi_smactive_probe).
 * Genau dieser Fehler - Schleife statt Ausschreiben - steht zweimal in
 * REGELN_1 unter "eigene Fehler"; die Aufloesung ist nicht "Schleife oder
 * Hand", sondern ausschreiben UND pruefen lassen.
-->
<div class="sm-tabs">
  <a class="sm-tab<?php echo $mi_tab === 'tab-settings' ? ' sm-active' : ''; ?>" data-ziel="tab-settings"
     href="index.php?form=settings"><?php echo mi_te('COMMON.LABEL_SETTINGS'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" data-ziel="tab-schaubild"
     href="index.php?form=schaubild"><?php echo mi_te('SCHAUBILD.REITER'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" data-ziel="tab-mqtt"
     href="index.php?form=mqtt"><?php echo mi_te('COMMON.LABEL_MQTT'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" data-ziel="tab-loxone"
     href="index.php?form=loxone"><?php echo mi_te('COMMON.LABEL_LOXONE'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-automatik' ? ' sm-active' : ''; ?>" data-ziel="tab-automatik"
     href="index.php?form=automatik"><?php echo mi_te('COMMON.LABEL_AUTOMATIK'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-test' ? ' sm-active' : ''; ?>" data-ziel="tab-test"
     href="index.php?form=test"><?php echo mi_te('COMMON.LABEL_TEST'); ?></a>
  <a class="sm-tab<?php echo $mi_tab === 'tab-log' ? ' sm-active' : ''; ?>" data-ziel="tab-log"
     href="index.php?form=log"><?php echo mi_te('COMMON.LABEL_LOG'); ?></a>
</div>

<!-- ============================ Einstellungen ============================ -->
<div class="sm-pane<?php echo $mi_tab === 'tab-settings' ? ' sm-active' : ''; ?>" id="tab-settings">
<div class="sm-hinweis"><?php echo mi_t('KOPF.WAS_IST_DAS'); ?></div>

<h2><?php echo mi_te('SETTINGS.HEAD_SERVICE'); ?></h2>
<?php /* Die Zeile "Der Dienst laeuft (PID n)" steht seit 4.5.13 in der
   Statusuebersicht ueber den Reitern (Entscheidung Nr. 43). */ ?>
<?php
/* O9 (ab 4.5.10): KEIN Python-Start fuer diese Zeile. Bis 4.5.9 startete
 * jeder Seitenaufruf die venv-Python fuenfmal (Bericht Oberflaeche Befund
 * 11); jetzt steht hier der Stand, den der Reiter Test zuletzt gemessen hat. */
$mi_fs = mi_fassungen(false);
?>
<p class="sm-small"><?php echo mi_t('UI.MSMART_NG'); ?> <span class="sm-mono"><?php
  echo mi_e($mi_fs['msmart'] !== '' ? $mi_fs['msmart'] : mi_t('UI.UNBEKANNT')); ?></span> <?php echo mi_t('UI.PYTHON'); ?> <span class="sm-mono"><?php
  echo mi_e($mi_fs['python'] !== '' ? $mi_fs['python'] : mi_t('UI.UNBEKANNT')); ?></span><?php
  if (!$mi_fs['zwischenspeicher']) { echo ' ' . mi_t('UI.FASSUNG_IM_TEST'); } ?></p>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo mi_t('UI.LEG_LESEN'); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo mi_t('UI.LEG_AKTION'); ?></span>
</div>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="dienst" value="start"><?php echo mi_t('UI.DIENST_STARTEN'); ?></button>
  </form>
</div>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="restart"><?php echo mi_t('UI.DIENST_NEU_STARTEN'); ?></button>
  </form>
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="stop"><?php echo mi_t('UI.DIENST_ANHALTEN'); ?></button>
  </form>
</div>

<?php
/* X-2: fuer dieses Formular die mitgereisten Eingaben statt der gespeicherten
 * Werte; nach dem Formular gilt wieder die gespeicherte Konfiguration. */
$mi_cfg_gespeichert = $mi_cfg;
$mi_cfg = mi_x2_ueberlagern($mi_cfg, $mi_x2, 'settings');
echo mi_x2_markierung($mi_x2, 'settings', 'tab-settings');
?>
<form method="post" action="index.php" autocomplete="off">
<?php echo mi_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">

<h2><?php echo mi_te('SETTINGS.HEAD_LOXONE'); ?></h2>
<div class="sm-row">
  <label for="MINISERVER"><?php echo mi_t('UI.MINISERVER'); ?></label>
  <select data-role="none" id="MINISERVER" name="MINISERVER">
<?php
$mi_liste = mi_miniserver_liste();
if (!$mi_liste) {
    echo '<option value="MINISERVER1" selected>MINISERVER1</option>';
} else {
    foreach ($mi_liste as $nr => $ms) {
        $wert = 'MINISERVER' . $nr;
        $name = isset($ms['Name']) ? $ms['Name'] : $wert;
        $ip   = isset($ms['IPAddress']) ? $ms['IPAddress'] : '';
        echo '<option value="' . mi_e($wert) . '"'
           . ($mi_cfg['MINISERVER'] === $wert ? ' selected' : '') . '>'
           . mi_e($name) . ($ip !== '' ? ' (' . mi_e($ip) . ')' : '') . '</option>';
    }
    // O4: den eingetragenen, aber nicht vorhandenen Miniserver zeigen und
    // waehlen - das Speichern weist ihn ab, statt still MINISERVER1 zu nehmen.
    if (!isset($mi_liste[(int) substr($mi_cfg['MINISERVER'], 10)])) {
        echo '<option value="' . mi_e($mi_cfg['MINISERVER']) . '" selected>'
           . mi_e(sprintf(mi_t('UI.MINISERVER_NICHT_DA'), $mi_cfg['MINISERVER'])) . '</option>';
    }
}
?>
  </select>
</div>
<div class="sm-row">
  <label for="UDP_PORT"><?php echo mi_t('UI.UDP_PORT'); ?></label>
  <input data-role="none" type="text" id="UDP_PORT" name="UDP_PORT"
         value="<?php echo mi_e($mi_cfg['UDP_PORT']); ?>">
  <p class="sm-small"><?php echo mi_t('UI.UDP_PORT_HILFE'); ?></p>
</div>
<div class="sm-row">
  <label for="lox_timeout"><?php echo mi_t('UI.LOX_TIMEOUT'); ?></label>
  <input data-role="none" type="text" id="lox_timeout" name="lox_timeout"
         value="<?php echo mi_e($mi_cfg['lox_timeout']); ?>">
  <p class="sm-small"><?php echo mi_t('UI.LOX_TIMEOUT_HILFE'); ?></p>
</div>
<?php
/* 4.5.27 (G1/G3): Verbindung des HTTP-Wegs zum Miniserver. Ein ungueltiger Wert (von Hand in der Datei oder
 * eben beanstandet, X-2) steht als eigene, gewaehlte Option da - das Formular deutet ihn nicht um. */
$mi_tls = (string) $mi_cfg['tls'];
$mi_vb = mi_ms_verbindung((string) $mi_cfg['MINISERVER'], $mi_tls);
?>
<div class="sm-row">
  <label for="tls"><?php echo mi_t('UI.TLS'); ?></label>
  <select data-role="none" id="tls" name="tls">
<?php
foreach (array('auto' => 'UI.TLS_AUTO', '0' => 'UI.TLS_AUS', '1' => 'UI.TLS_EIN', '2' => 'MSTLS.OPT_STRENG') as $mi_tw => $mi_tk) {
    echo '    <option value="' . mi_e($mi_tw) . '"' . ($mi_tls === (string) $mi_tw ? ' selected' : '') . '>'
       . mi_te($mi_tk) . '</option>' . "\n";
}
if (!mi_wert_tls($mi_tls)) {
    echo '    <option value="' . mi_e($mi_tls) . '" selected>'
       . mi_e(sprintf(mi_t('UI.TLS_UNGUELTIG'), $mi_tls)) . '</option>' . "\n";
}
?>
  </select>
  <p class="sm-small"><?php
if ($mi_vb['tls'] === null) {
    echo mi_te('UI.PRUEF_TLS');
} else {
    echo mi_e(sprintf(mi_t('UI.TLS_ZIEL'), $mi_vb['tls'] ? 'https' : 'http', (int) $mi_vb['port'],
                      $mi_vb['gelesen'] ? ($mi_vb['lb_https'] ? 'https' : 'http') : mi_t('UI.TLS_LB_UNBEKANNT')));
} ?></p>
<?php if ($mi_vb['widerspruch']) { ?>
  <div class="sm-alert sm-warn"><?php echo mi_te('UI.TLS_WIDERSPRUCH'); ?></div>
<?php } ?>
  <p class="sm-small"><?php echo mi_t('UI.TLS_HILFE'); ?></p>
  <p class="sm-small"><?php echo mi_te('MSTLS.HINWEIS'); ?></p>
</div>

<h2><?php echo mi_te('SETTINGS.HEAD_MIDEA'); ?></h2>
<div class="sm-hinweis"><?php echo mi_t('UI.KONTO_ERKLAERUNG'); ?></div>
<div class="sm-row">
  <label for="MideaUser"><?php echo mi_t('UI.BENUTZER'); ?></label>
  <input data-role="none" type="text" id="MideaUser" name="MideaUser"
         value="<?php echo mi_e($mi_cfg['MideaUser']); ?>">
</div>
<div class="sm-row">
  <label for="MideaPassword"><?php echo mi_t('UI.PASSWORT'); ?></label>
  <input data-role="none" type="password" id="MideaPassword" name="MideaPassword" value=""
         placeholder="<?php
             if ($mi_cfg['MideaPassword'] !== '') { echo mi_te('UI.PASSWORT_GESETZT'); }
             else { echo mi_te('UI.PASSWORT_LEER'); } ?>">
  <p class="sm-small">
    <label style="font-weight:normal; display:inline;">
      <input data-role="none" type="checkbox" name="MideaPassword_loeschen" value="1"
             style="width:auto; display:inline;">
      <?php echo mi_t('UI.PASSWORT_LOESCHEN'); ?>
    </label>
  </p>
</div>
<div class="sm-row">
  <label for="region"><?php echo mi_t('UI.REGION'); ?></label>
  <select data-role="none" id="region" name="region">
<?php foreach (mi_regionen() as $k => $v) { ?>
    <option value="<?php echo mi_e($k); ?>"<?php
      echo $mi_cfg['region'] === $k ? ' selected' : ''; ?>><?php
      echo mi_e(mi_t($v[0])) . ' &ndash; ' . mi_e(sprintf(mi_t('UI.REGION_SERVER'), $v[1])); ?></option>
<?php } ?>
  </select>
  <p class="sm-small"><?php echo mi_t('UI.REGION_HILFE'); ?></p>
</div>

<h2><?php echo mi_te('SETTINGS.HEAD_ADVANCED'); ?></h2>
<div class="sm-row">
  <label for="abfragetakt"><?php echo mi_t('UI.ABFRAGETAKT'); ?></label>
  <input data-role="none" type="text" id="abfragetakt" name="abfragetakt"
         value="<?php echo mi_e($mi_cfg['abfragetakt']); ?>">
  <p class="sm-small"><?php echo mi_t('UI.ABFRAGETAKT_HILFE'); ?></p>
</div>
<div class="sm-row">
  <label for="maxConnectionLifetime"><?php echo mi_t('UI.LEBENSDAUER'); ?></label>
  <input data-role="none" type="text" id="maxConnectionLifetime" name="maxConnectionLifetime"
         value="<?php echo mi_e($mi_cfg['maxConnectionLifetime']); ?>">
  <p class="sm-small"><?php echo mi_t('UI.LEBENSDAUER_HILFE'); ?></p>
</div>
<div class="sm-row">
  <label for="DEBUG"><?php echo mi_t('UI.DEBUG'); ?></label>
  <select data-role="none" id="DEBUG" name="DEBUG">
    <option value="0"<?php echo $mi_cfg['DEBUG'] !== '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.AUS'); ?></option>
    <option value="1"<?php echo $mi_cfg['DEBUG'] === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.EIN'); ?></option>
  </select>
  <p class="sm-small"><?php echo mi_t('UI.DEBUG_HILFE'); ?></p>
</div>

<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern" value="1"><?php echo mi_t('UI.SPEICHERN_NEUSTART'); ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_suchen" value="1"><?php echo mi_t('UI.SPEICHERN_SUCHEN'); ?></button>
</div>
</form>
<?php $mi_cfg = $mi_cfg_gespeichert; ?>

<h2><?php echo mi_te('SETTINGS.HEAD_DEVICES'); ?></h2>
<?php if (!$mi_geraete) { ?>
<div class="sm-alert sm-info"><?php echo mi_t('UI.KEINE_GERAETE'); ?></div>
<?php } else { ?>
<?php echo mi_x2_markierung($mi_x2, 'geraete', 'tab-settings'); ?>
<form method="post" action="index.php">
<?php echo mi_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:24%"><?php echo mi_te('UI.GERAETE_ID'); ?></th>
    <th style="width:22%"><?php echo mi_te('UI.IP_ADRESSE'); ?></th>
    <th style="width:14%"><?php echo mi_te('UI.PROTOKOLL'); ?></th>
    <th><?php echo mi_te('UI.BEZEICHNUNG'); ?></th></tr>
<?php foreach ($mi_geraete as $d) { ?>
<tr><td class="sm-mono"><?php echo mi_e($d['id']); ?></td>
    <td class="sm-mono"><?php echo mi_e($d['ip']); ?></td>
    <td><?php
        if ($d['token'] !== '' && $d['key'] !== '') { echo mi_te('UI.PROTOKOLL_V3'); }
        else { echo mi_te('UI.PROTOKOLL_V2'); } ?></td>
    <td><input data-role="none" type="text" style="max-width:100%"
        name="bezeichnung[<?php echo mi_e($d['id']); ?>]"
        value="<?php echo mi_e(mi_x2_bezeichnung($mi_x2, $d)); ?>"
        placeholder="<?php echo mi_e(mi_geraetename($d)); ?>"></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="bez_speichern" value="1"><?php echo mi_t('UI.BEZ_SPEICHERN'); ?></button>
</div>
</form>
<p class="sm-small"><?php echo mi_t('UI.GERAETE_DATEI'); ?>&#32;
<span class="sm-mono"><?php echo mi_e($mi_p['devices']); ?></span> <?php echo mi_t('UI.GERAETE_UEBERLEBT'); ?></p>
<?php } ?>

<?php echo mi_ansage_form_html(mi_fmt() . '<input data-role="none" type="hidden" name="activetab" value="tab-settings">'); ?>
<h2><?php echo mi_te('UI.H_SICHERUNG'); ?></h2>
<div class="sm-hinweis"><?php echo mi_t('UI.SICH_ERKLAERUNG'); ?></div>
<div class="sm-warnung"><?php echo mi_t('UI.SICH_WARNUNG'); ?></div>
<?php /* X-3: ein gespeicherter Wert, den das eigene Zurueckspielen abwiese. */
$mi_altwerte = mi_rueckspiel_altwerte();
if ($mi_altwerte) { ?>
<div class="sm-warnung"><?php echo sprintf(mi_t('UI.SICH_ALTWERT'), mi_e(implode(', ', $mi_altwerte))); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="mi_sichern" value="1"><?php echo mi_t('UI.K_SICHERN'); ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="file" name="mi_sicherung" accept=".json">
    <?php echo sicherung_haken_zeile(mi_sicherung_beschreibung()); ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="mi_zurueck" value="1"><?php echo mi_t('UI.K_ZURUECK'); ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo mi_t('UI.SICH_HILFE'); ?></p>
</div>

<!-- ================================= MQTT ================================= -->
<div class="sm-pane<?php echo $mi_tab === 'tab-schaubild' ? ' sm-active' : ''; ?>" id="tab-schaubild">
<h2><?php echo mi_te('SCHAUBILD.REITER'); ?></h2>
<?php echo schaubild_reiter_html($mi_sb, $mi_sb_felder); ?>
</div>

<div class="sm-pane<?php echo $mi_tab === 'tab-mqtt' ? ' sm-active' : ''; ?>" id="tab-mqtt">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo mi_t('UI.LEG_AKTION'); ?></span>
</div>

<h2><?php echo mi_te('UI.H_MQTT_ZUSTAND'); ?></h2>
<p class="sm-small"><?php echo mi_t('UI.MQTT_SYSTEMBESTANDTEIL'); ?></p>

<?php if (!$mi_mq) { ?>
<div class="sm-alert sm-warn"><?php echo mi_t('UI.MQTT_UNLESBAR'); ?></div>
<?php } else { ?>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:34%"><?php echo mi_te('UI.GROESSE'); ?></th><th><?php echo mi_te('UI.WERT'); ?></th></tr>
<tr><td><?php echo mi_te('UI.BROKER'); ?></td><td class="sm-mono"><?php
  echo mi_e($mi_mq['host'] . ':' . $mi_mq['port']); ?></td></tr>
<tr><td><?php echo mi_te('UI.EIGENER_BROKER'); ?></td><td><?php
  if ($mi_mq['local']) { echo mi_te('UI.JA'); } else { echo mi_t('UI.BROKER_FREMD'); } ?></td></tr>
<tr><td><?php echo mi_te('UI.GATEWAY_AUTOSTART'); ?></td><td><?php
  if ($mi_mq['autostart']) { echo mi_te('UI.JA'); } else { echo mi_t('UI.AUTOSTART_AUS'); } ?></td></tr>
<tr><td><?php echo mi_te('UI.BENUTZER'); ?></td><td class="sm-mono"><?php
  if ($mi_mq['user'] !== '') { echo mi_e($mi_mq['user']); } else { echo mi_te('UI.OHNE'); } ?></td></tr>
</table>
</div>
<?php } ?>

<h2><?php echo mi_te('UI.H_MQTT_EINSTELLUNGEN'); ?></h2>
<?php
$mi_cfg_gespeichert = $mi_cfg;
$mi_cfg = mi_x2_ueberlagern($mi_cfg, $mi_x2, 'mqtt');
echo mi_x2_markierung($mi_x2, 'mqtt', 'tab-mqtt');
?>
<form method="post" action="index.php">
<?php echo mi_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<div class="sm-row">
  <label for="mqtt_praefix"><?php echo mi_t('UI.MQTT_PRAEFIX'); ?></label>
  <input data-role="none" type="text" id="mqtt_praefix" name="mqtt_praefix"
         value="<?php echo mi_e($mi_cfg['mqtt_praefix']); ?>">
  <p class="sm-small"><?php echo mi_t('UI.MQTT_PRAEFIX_HILFE'); ?></p>
</div>
<?php /* Gruppe 15 (4.5.18, Entwurf 3.6): zwei Haken der MQTT-Befehle, ab Werk aus; der zweite gilt fuer
   ein, betriebsart, frostschutz und selbstreinigung und ist ohne den ersten ausgegraut. */ ?>
<div class="sm-row">
  <label style="font-weight:normal;"><input data-role="none" type="checkbox" id="befehle_mqtt_ein" name="befehle_mqtt_ein" value="1" style="width:auto; display:inline;"<?php
    echo mi_cfg($mi_cfg, 'befehle_mqtt_ein', '0') === '1' ? ' checked' : ''; ?>> <?php echo mi_t('UI.F_BEFEHLE_MQTT'); ?></label>
</div>
<div class="sm-row">
  <label style="font-weight:normal;"><input data-role="none" type="checkbox" id="befehle_eingreifend_ein" name="befehle_eingreifend_ein" value="1" style="width:auto; display:inline;"<?php
    echo mi_cfg($mi_cfg, 'befehle_eingreifend_ein', '0') === '1' ? ' checked' : '';
    echo mi_cfg($mi_cfg, 'befehle_mqtt_ein', '0') === '1' ? '' : ' disabled'; ?>> <?php echo mi_t('UI.F_BEFEHLE_EINGREIFEND'); ?></label>
  <p class="sm-small"><?php echo mi_t('UI.BEFEHLE_HILFE'); ?> <?php echo mi_t('UI.BEFEHLE_HEIMNETZ'); ?></p>
</div>
<script>
(function () {
    var a = document.getElementById('befehle_mqtt_ein'), b = document.getElementById('befehle_eingreifend_ein');
    if (!a || !b) { return; }
    a.addEventListener('change', function () { b.disabled = !a.checked; });
})();
</script>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="mqtt_speichern" value="1"><?php echo mi_t('UI.MQTT_SPEICHERN'); ?></button>
</div>
</form>
<?php $mi_cfg = $mi_cfg_gespeichert; ?>

<h2><?php echo mi_te('UI.H_ABO'); ?></h2>
<div class="sm-hinweis"><?php echo mi_abo_text(); ?></div>
<pre class="sm-pre"><?php echo mi_e($mi_topic); ?>/#</pre>
<?php
list($mi_abo_lage, $mi_abo_ist, $mi_abo_soll) = mi_abo_datei($mi_cfg);
if ($mi_abo_lage !== 'ok') { ?>
<div class="sm-alert sm-warn"><?php
  if ($mi_abo_lage === 'fehlt') {
      echo mi_t('UI.ABO_DATEI_FEHLT');
  } else {
      echo sprintf(mi_t('UI.ABO_DATEI_ABWEICHEND'), mi_e($mi_abo_ist), mi_e($mi_abo_soll));
  } ?></div>
<?php } ?>

<h2><?php echo mi_te('UI.H_THEMEN'); ?></h2>
<?php if (!$mi_geraete) { ?>
<p class="sm-small"><?php echo sprintf(mi_t('UI.THEMEN_OHNE_GERAETE'), mi_e($mi_topic)); ?></p>
<?php } ?>
<?php
$mi_gruppen = array('grund' => 'UI.GRUPPE_GRUND', 'komfort' => 'UI.GRUPPE_KOMFORT',
                    'energie' => 'UI.GRUPPE_ENERGIE');
foreach ($mi_gruppen as $mi_g => $mi_gt) { ?>
<h3><?php echo mi_te($mi_gt); ?></h3>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:40%"><?php echo mi_te('UI.THEMA'); ?></th><th style="width:10%"><?php echo mi_te('UI.EINHEIT'); ?></th><th style="width:10%"><?php echo mi_te('UI.THEMA_RETAIN'); ?></th><th><?php echo mi_te('UI.BEDEUTUNG'); ?></th></tr>
<?php foreach (mi_werte() as $wert => $info) {
        if ($info[2] !== $mi_g) { continue; } ?>
<tr><td class="sm-mono"><?php echo mi_e($mi_topic . '/' . $mi_bsp . '/' . $wert); ?></td>
    <td><?php echo $info[0]; ?></td>
    <td><?php echo mi_te(mi_retain($wert) ? 'UI.RETAIN_JA' : 'UI.RETAIN_NEIN'); ?></td>
    <td><?php echo mi_e(mi_t($info[1])); ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<div class="sm-hinweis"><?php echo mi_t('UI.RETAIN_ERKLAERUNG'); ?></div>

<h3><?php echo mi_te('UI.GRUPPE_STATUS'); ?></h3>
<div class="sm-hinweis"><?php echo mi_t('UI.STATUS_ERKLAERUNG'); ?></div>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:40%"><?php echo mi_te('UI.THEMA'); ?></th><th style="width:10%"><?php echo mi_te('UI.EINHEIT'); ?></th><th style="width:10%"><?php echo mi_te('UI.THEMA_RETAIN'); ?></th><th><?php echo mi_te('UI.BEDEUTUNG'); ?></th></tr>
<?php foreach (array_merge(mi_status_werte(), mi_automatik_werte()) as $wert => $info) { ?>
<tr><td class="sm-mono"><?php echo mi_e($mi_topic . '/' . $wert); ?></td>
    <td><?php echo $info[0]; ?></td>
    <td><?php echo mi_te(mi_retain($wert) ? 'UI.RETAIN_JA' : 'UI.RETAIN_NEIN'); ?></td>
    <td><?php echo mi_e(mi_t($info[1])); ?></td></tr>
<?php } ?>
</table>
</div>

<p class="sm-small"><b><?php echo mi_t('UI.MQTT_REGELWEG'); ?></b> <?php echo mi_t('UI.UDP_AUSWEICHWEG'); ?></p>
</div>

<!-- ========================= Einbindung in Loxone ========================= -->
<div class="sm-pane<?php echo $mi_tab === 'tab-loxone' ? ' sm-active' : ''; ?>" id="tab-loxone">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?php echo mi_t('UI.LEG_TECHNIK'); ?></span>
</div>

<h2><?php echo mi_te('UI.H_EINBINDUNG'); ?></h2>
<p class="sm-small"><?php echo sprintf(mi_t('UI.EINBINDUNG_EINLEITUNG'), mi_e($mi_port)); ?></p>
<?php /* Gruppe 15 (4.5.18, Entwurf 2.5/2.6, 3.8): die Werte kommen ueber das MQTT-Gateway in einfache Virtuelle
   Eingaenge (Namenstabelle), Befehle ueber MQTT (der Dienst abonniert sie selbst). Die Vorlage mit Virtuellen
   HTTP-Eingaengen (Kunstgriff http://localhost, R2_078) ist entfallen; der UDP-Weg steht zugeklappt unten. */
$mi_namen = mi_mqtt_namen($mi_cfg);
$mi_mbef = mi_mqtt_befehle(); ?>

<?php if (!$mi_geraete) { ?>
<div class="sm-alert sm-warn"><?php echo sprintf(mi_t('UI.EINBINDUNG_OHNE_GERAETE'), mi_e($mi_bsp)); ?></div>
<?php } ?>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT1'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT1_TEXT'); ?>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT2'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT2_TEXT'); ?>
<pre class="sm-pre"><?php echo mi_e($mi_topic); ?>/#</pre>
<?php echo mi_abo_text(); ?>
<p class="sm-hilfe"><?php echo mi_t('UI.ABO_BEFEHL_NICHT_ANHAKEN'); ?></p>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT3'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT3_TEXT'); ?>
<div class="sm-rollen">
<table class="sm-tbl" id="mi-namen">
<tr><th style="width:34%"><?php echo mi_te('UI.SP_GATEWAYNAME'); ?></th><th style="width:7%"><?php echo mi_te('UI.SP_ART'); ?></th>
    <th style="width:8%"><?php echo mi_te('UI.THEMA_RETAIN'); ?></th><th style="width:9%">V2</th>
    <th style="width:8%"><?php echo mi_te('UI.SP_FEHLWERT'); ?></th><th><?php echo mi_te('UI.BEDEUTUNG'); ?></th></tr>
<?php foreach ($mi_namen as $mi_nz) { ?>
<tr><td><span class="sm-mono mi-gwname"><?php echo mi_e($mi_nz['name']); ?></span><br><span class="sm-small sm-mono"><?php echo mi_e($mi_topic . '/' . $mi_nz['thema']); ?></span></td>
    <td><?php echo mi_te($mi_nz['text'] ? 'UI.ART_TEXT' : 'UI.ART_ZAHL'); ?></td>
    <td><?php echo mi_te($mi_nz['retained'] ? 'UI.RETAIN_JA' : 'UI.RETAIN_NEIN'); ?></td>
    <td><?php if ($mi_nz['v2'] === 'N') { echo mi_te('UI.V2_NONCACHED'); } elseif ($mi_nz['v2'] === 'H') { echo mi_te('UI.V2_HAKEN'); } ?></td>
    <td class="sm-mono"><?php echo mi_e($mi_nz['fehlwert']); ?></td>
    <td><?php echo mi_e(mi_t($mi_nz['s'])); ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?php echo mi_t('UI.NAMENSTABELLE_HILFE'); ?></p>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-technik" type="button" id="mi-namen-kopieren"><?php echo mi_te('UI.K_NAMEN_KOPIEREN'); ?></button>
<span class="sm-small" id="mi-namen-kopiert"></span>
</div>
<script>
(function () {
    var k = document.getElementById('mi-namen-kopieren');
    if (!k) { return; }
    k.addEventListener('click', function () {
        var n = [];
        var l = document.querySelectorAll('#mi-namen .mi-gwname');
        for (var i = 0; i < l.length; i++) { n.push(l[i].textContent); }
        var t = n.join('\n');
        var fertig = function () { document.getElementById('mi-namen-kopiert').textContent = <?php echo json_encode(mi_t('UI.KOPIERT'), JSON_HEX_TAG | JSON_HEX_AMP); ?>; };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(t).then(fertig, function () { window.prompt('', t); });
        } else {
            window.prompt('', t);
        }
    });
})();
</script>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT4_MQTT'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT4_MQTT_TEXT'); ?>
<?php if (!$mi_mbef) { ?>
<div class="sm-alert sm-warn"><?php echo mi_t('UI.MQTT_BEFEHLE_UNLESBAR'); ?></div>
<?php } else { ?>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:26%"><?php echo mi_te('UI.SP_BEFEHLSTITEL'); ?></th><th style="width:36%"><?php echo mi_te('UI.SP_THEMA'); ?></th>
    <th><?php echo mi_te('UI.BEFEHL_EIN'); ?></th><th><?php echo mi_te('UI.BEFEHL_AUS'); ?></th><th><?php echo mi_te('UI.SP_HAKEN'); ?></th></tr>
<?php foreach ($mi_mbef as $mi_mb) { ?>
<tr><td><?php echo mi_e('Midea2Lox: ' . $mi_mb['titel']); ?></td>
    <td class="sm-mono"><?php echo mi_e($mi_topic . '/befehl/' . $mi_bsp . '/' . $mi_mb['name']); ?></td>
    <td class="sm-mono"><?php echo mi_e($mi_mb['ein']); ?></td>
    <td class="sm-mono"><?php echo $mi_mb['aus'] !== '' ? mi_e($mi_mb['aus']) : '&mdash;'; ?></td>
    <td><?php echo mi_te($mi_mb['eingreifend'] ? 'UI.HAKEN_BEIDE' : 'UI.HAKEN_EINER'); ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>
<p class="sm-hilfe"><?php echo mi_t('UI.BEFEHLE_GATEWAY'); ?> <?php echo mi_t('UI.BEFEHLE_HEIMNETZ'); ?></p>
<?php if ($mi_geraete && $mi_mbef) { ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="mqtt"><?php echo mi_t('UI.K_VORLAGE_MQTT'); ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo mi_t('UI.VORLAGE_WARNUNG'); ?></p>
<?php } ?>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT5'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT5_TEXT'); ?>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT6'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT6_TEXT'); ?>
<?php
/**
 * Die Baustein-Listen von Schritt 6 - Welle Bild 19 (4.5.15, Hausherr 11.10.2026: Vollausstattung, ein
 * absoluter Laie soll das Maximum leicht uebernehmen koennen; Entwurf Welle 19 md, E1-E18, 18.10.2026). DREI
 * Seiten wie im LoxBerry-Plugins Musterprojekt (Musterprojekt/baustein_listen.txt, Abschnitte "Midea2Lox" 31,
 * "Midea2Lox Betrieb" 27, "Midea2Lox Komfort und Energie" 40 Zeilen - Stand Gruppe 15, 4.5.18). Bis 4.5.14 stand hier EINE Liste mit
 * 20 Zeilen (Schluessel UI.BL_*). Berichtigt gegen sie: die Formel "Alter des Lebenszeichens" hatte einen
 * Eingang T, den es an einer Formel nicht gibt, und das falsche Vorzeichen - "Plugin steht" meldete nie (jetzt
 * Analogwertvalidierung am Lebenszeichen status/zaehler); "online" kommt nur mit Abfragetakt; die
 * Solltemperatur schickt temp.<v.1>; Intelligente Raumregelung und Merker als Quelle hatten kein Muster.
 *
 * Jede Zeile ist EIN Sprachschluessel BAUSTEIN.Z<Seite>_<Nr> "Typ | Name | Parameter | Eingaenge" (Zeilen mit
 * Prozentzeichen dort doppelt und ueber sprintf() geholt, angezeigt mit einem; deutsch wortgleich mit der Liste;
 * Bausteinnamen auch englisch deutsch). DIE NAMEN WERDEN GERECHNET, NICHT ABGESCHRIEBEN: 'gw' = Name eines
 * Eingangs aus dem MQTT-Gateway (Praefix aus dem Reiter MQTT, Nummer des ersten Geraets - wie mi_vorlage() sie
 * bildet), 'bf' = Titel eines Vorlagenbefehls (Nummer des ersten Geraets - wie mi_vorlage_ausgang()). Mit dem
 * Werkspraefix und ohne Geraet steht genau der Name der Liste da (Beispielnummer 123456789012).
 *
 * Rueckgabe: Liste von array('seite', 'bild', 'zeilen' => array(array(Nr, Typ, Name, Parameter, Eingaenge),
 * ...), 'schritte', 'hinweise'). Zellen und Schritte sind Klartext (unten maskiert), die Hinweise
 * freigegebenes HTML aus der Sprachdatei.
 */
function mi_bausteinliste($mi_bl_topic, $mi_bl_bsp)
{
    // Seitenname (= Config-Seite im Musterprojekt, deshalb fest), Bild, Zeilen, Kasten, Hinweise.
    // Gruppe 15 (4.5.18): Liste 79b695e2 (31/27/40 Zeilen); 'gw' = Name aus dem MQTT-Gateway, 'bf' = Befehl
    // ueber MQTT (Thema im Parameter mit eigenem Praefix und eigener Geraetenummer gerechnet).
    $seiten = array(
        array('Midea2Lox', 'einbindung_loxone.png', array(
            array(mi_t('BAUSTEIN.Z1_01'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_02'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_03'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_04')),
            array(mi_t('BAUSTEIN.Z1_05')),
            array(mi_t('BAUSTEIN.Z1_06')),
            array(mi_t('BAUSTEIN.Z1_07')),
            array(mi_t('BAUSTEIN.Z1_08')),
            array(mi_t('BAUSTEIN.Z1_09')),
            array(mi_t('BAUSTEIN.Z1_10')),
            array(mi_t('BAUSTEIN.Z1_11'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_12'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_13'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_14'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_15'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_16')),
            array(mi_t('BAUSTEIN.Z1_17')),
            array(mi_t('BAUSTEIN.Z1_18')),
            array(mi_t('BAUSTEIN.Z1_19')),
            array(mi_t('BAUSTEIN.Z1_20')),
            array(mi_t('BAUSTEIN.Z1_21')),
            array(mi_t('BAUSTEIN.Z1_22'), 'bf'),
            array(mi_t('BAUSTEIN.Z1_23')),
            array(mi_t('BAUSTEIN.Z1_24'), 'bf'),
            array(mi_t('BAUSTEIN.Z1_25')),
            array(mi_t('BAUSTEIN.Z1_26'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_27'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_28'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_29'), 'gw'),
            array(mi_t('BAUSTEIN.Z1_30')),
            array(mi_t('BAUSTEIN.Z1_31'), 'gw'),
        ), array(
            'BAUSTEIN.SEITE1_SCHRITT1',
            'BAUSTEIN.SEITE1_SCHRITT2',
            'BAUSTEIN.SEITE1_SCHRITT3',
            'BAUSTEIN.SEITE1_SCHRITT4',
            'BAUSTEIN.SEITE1_SCHRITT5',
            'BAUSTEIN.SEITE1_SCHRITT6',
            'BAUSTEIN.SEITE1_SCHRITT7',
        ), array(
            'BAUSTEIN.SEITE1_H1',
            'BAUSTEIN.SEITE1_H2',
            'BAUSTEIN.SEITE1_H3',
            'BAUSTEIN.SEITE1_H4',
            'BAUSTEIN.SEITE1_H5',
            'BAUSTEIN.SEITE1_H6',
            'BAUSTEIN.SEITE1_H7',
            'BAUSTEIN.SEITE1_H8',
            'BAUSTEIN.SEITE1_H9',
        )),
        array('Midea2Lox Betrieb', 'einbindung_loxone_betrieb.png', array(
            array(mi_t('BAUSTEIN.Z2_01')),
            array(mi_t('BAUSTEIN.Z2_02'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_03'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_04'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_05'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_06'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_07')),
            array(mi_t('BAUSTEIN.Z2_08'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_09'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_10'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_11'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_12'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_13'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_14')),
            array(mi_t('BAUSTEIN.Z2_15'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_16'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_17'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_18'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_19')),
            array(mi_t('BAUSTEIN.Z2_20'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_21'), 'gw'),
            array(mi_t('BAUSTEIN.Z2_22'), 'gw'),
            array(mi_t('BAUSTEIN.Z2_23'), 'gw'),
            array(mi_t('BAUSTEIN.Z2_24'), 'gw'),
            array(mi_t('BAUSTEIN.Z2_25')),
            array(mi_t('BAUSTEIN.Z2_26'), 'bf'),
            array(mi_t('BAUSTEIN.Z2_27')),
        ), array(
            'BAUSTEIN.SEITE2_SCHRITT1',
            'BAUSTEIN.SEITE2_SCHRITT2',
            'BAUSTEIN.SEITE2_SCHRITT3',
            'BAUSTEIN.SEITE2_SCHRITT4',
        ), array(
            'BAUSTEIN.SEITE2_H1',
            'BAUSTEIN.SEITE2_H2',
            'BAUSTEIN.SEITE2_H3',
            'BAUSTEIN.SEITE2_H4',
        )),
        array('Midea2Lox Komfort und Energie', 'einbindung_loxone_komfort_energie.png', array(
            array(mi_t('BAUSTEIN.Z3_01')),
            array(mi_t('BAUSTEIN.Z3_02'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_03')),
            array(mi_t('BAUSTEIN.Z3_04'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_05')),
            array(mi_t('BAUSTEIN.Z3_06'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_07')),
            array(mi_t('BAUSTEIN.Z3_08'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_09')),
            array(mi_t('BAUSTEIN.Z3_10'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_11')),
            array(mi_t('BAUSTEIN.Z3_12'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_13')),
            array(mi_t('BAUSTEIN.Z3_14'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_15')),
            array(mi_t('BAUSTEIN.Z3_16'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_17')),
            array(mi_t('BAUSTEIN.Z3_18'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_19'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_20'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_21'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_22'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_23'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_24'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_25'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_26'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_27')),
            array(mi_t('BAUSTEIN.Z3_28'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_29')),
            array(mi_t('BAUSTEIN.Z3_30'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_31'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_32'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_33')),
            array(mi_t('BAUSTEIN.Z3_34')),
            array(mi_t('BAUSTEIN.Z3_35')),
            array(mi_t('BAUSTEIN.Z3_36'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_37'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_38'), 'bf'),
            array(mi_t('BAUSTEIN.Z3_39'), 'gw'),
            array(mi_t('BAUSTEIN.Z3_40')),
        ), array(
            'BAUSTEIN.SEITE3_SCHRITT1',
            'BAUSTEIN.SEITE3_SCHRITT2',
            'BAUSTEIN.SEITE3_SCHRITT3',
        ), array(
            'BAUSTEIN.SEITE3_H1',
            'BAUSTEIN.SEITE3_H2',
            'BAUSTEIN.SEITE3_H3',
            'BAUSTEIN.SEITE3_H4',
            'BAUSTEIN.SEITE3_H5',
        )),
    );
    $aus = array();
    foreach ($seiten as $mi_s) {
        $mi_zeilen = array();
        foreach ($mi_s[2] as $mi_i => $mi_z) {
            $mi_c = array_pad(explode(' | ', $mi_z[0], 4), 4, '');
            if (isset($mi_z[1])) {
                $mi_c[1] = mi_baustein_name($mi_c[1], $mi_z[1], $mi_bl_topic, $mi_bl_bsp);
                if ($mi_z[1] === 'bf') {
                    $mi_c[2] = str_replace('Midea2Lox/befehl/123456789012/',
                                           $mi_bl_topic . '/befehl/' . $mi_bl_bsp . '/', $mi_c[2]);
                }
            }
            $mi_zeilen[] = array_merge(array($mi_i + 1), $mi_c);
        }
        $aus[] = array('seite' => $mi_s[0], 'bild' => $mi_s[1], 'zeilen' => $mi_zeilen,
                       'schritte' => array_map('mi_t', $mi_s[3]), 'hinweise' => array_map('mi_t', $mi_s[4]));
    }
    return $aus;
}

/** Name einer Listenzeile mit eigenem Praefix und eigener Geraetenummer (Liste: Midea2Lox, 123456789012).
 *  4.5.17: Eingangsnamen ('gw') ueber mi_gateway_name() - ein Schraegstrich im Praefix wird _, wie im Gateway. */
function mi_baustein_name($name, $art, $topic, $bsp)
{
    $name = (string) $name;
    if ($art === 'gw' && strpos($name, 'Midea2Lox_') === 0) {
        $rest = substr($name, strlen('Midea2Lox_'));
        if (strpos($rest, '123456789012_') === 0) {
            $rest = $bsp . '_' . substr($rest, strlen('123456789012_'));
        }
        return mi_gateway_name($topic, $rest);
    }
    // Gruppe 15 (4.5.18): Befehle heissen fest "Midea2Lox: <Titel>" (wie im Musterprojekt); Praefix und Nummer
    // stehen im Thema des Parameters (mi_bausteinliste).
    return $name;
}

/** Eine Seite: Ueberschrift (= Seitenname in Config), Kasten, Tabelle, Hinweise, Bild, Link. */
function mi_bausteinseite_zeigen($mi_bs)
{ ?>
<h4 class="sm-h4"><?php echo mi_e($mi_bs['seite']); ?></h4>
<div class="sm-hinweis"><b><?php echo mi_te('UI.SCHRITTE_TITEL'); ?></b>
<ol class="sm-schritte">
<?php foreach ($mi_bs['schritte'] as $mi_bx) { ?>
<li><?php echo mi_e($mi_bx); ?></li>
<?php } ?>
</ol></div>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th>#</th><th><?php echo mi_te('UI.BAUSTEIN_TYP'); ?></th><th><?php echo mi_te('UI.NAME_VORSCHLAG'); ?></th>
    <th><?php echo mi_te('UI.PARAMETER'); ?></th><th><?php echo mi_te('UI.EINGAENGE'); ?></th></tr>
<?php foreach ($mi_bs['zeilen'] as $mi_bz) { ?>
<tr><td><?php echo (int) $mi_bz[0]; ?></td><td><?php echo mi_e($mi_bz[1]); ?></td><td><?php echo mi_e($mi_bz[2]); ?></td>
    <td><?php echo mi_e($mi_bz[3]); ?></td><td><?php echo mi_e($mi_bz[4]); ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?php echo mi_te('UI.HINWEISE_TITEL'); ?></b>
<ul class="sm-schritte">
<?php foreach ($mi_bs['hinweise'] as $mi_bx) { ?>
<li><?php echo $mi_bx; ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="<?php echo mi_e($mi_bs['bild']); ?>" alt="<?php echo mi_e(sprintf(mi_t('UI.BILD_ALT'), $mi_bs['seite'])); ?>" loading="lazy">
<figcaption><?php echo mi_e(sprintf(mi_t('UI.BILD_UNTERSCHRIFT'), $mi_bs['seite'])); ?></figcaption>
</figure>
<p class="sm-hilfe"><?php echo mi_t('UI.MUSTERPROJEKT'); ?></p>
<?php }
foreach (mi_bausteinliste($mi_topic, $mi_bsp) as $mi_bs) {
    mi_bausteinseite_zeigen($mi_bs);
}
?>
</div>

<div class="sm-step"><b><?php echo mi_te('UI.SCHRITT7'); ?></b><br><br>
<?php echo mi_t('UI.SCHRITT7_TEXT'); ?>
</div>
<?php /* Gruppe 15 (4.5.18): der UDP-Befehlseingang bleibt fuer bestehende Anlagen (F-E16) - zugeklappt. Die
   Vorlage traegt jetzt auch die acht rate_select-Befehle (E4, F-E8). */ ?>
<details class="sm-step"><summary><b><?php echo mi_te('UI.UDP_ALT_TITEL'); ?></b></summary><br>
<?php echo sprintf(mi_t('UI.SCHRITT4_TEXT'), mi_e($mi_ip), mi_e($mi_port)); ?>
<pre class="sm-pre">/dev/udp/<?php echo mi_e($mi_ip); ?>/<?php echo mi_e($mi_port); ?></pre>
<?php echo mi_t('UI.SCHRITT4_TEXT2'); ?>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:34%"><?php echo mi_te('UI.WAS'); ?></th><th><?php echo mi_te('UI.BEFEHL_EIN'); ?></th><th><?php echo mi_te('UI.BEFEHL_AUS'); ?></th></tr>
<?php foreach (mi_befehle() as $b) { ?>
<tr><td><?php echo mi_e(mi_t($b[0])); ?></td>
    <td class="sm-mono"><?php echo mi_e($mi_bsp . ' ' . $b[1]); ?></td>
    <td class="sm-mono"><?php echo $b[2] !== null ? mi_e($mi_bsp . ' ' . $b[2]) : '&mdash;'; ?></td></tr>
<?php } ?>
</table>
</div>
<?php echo mi_t('UI.SCHRITT4_TEMP'); ?>
<p class="sm-small"><?php echo sprintf(mi_t('UI.UDP_WEG'), mi_e($mi_port), mi_e($mi_topic)); ?></p>
<?php if ($mi_geraete) { ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="ausgang"><?php echo mi_t('UI.K_VORLAGE_AUS'); ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo mi_t('UI.VORLAGE_WARNUNG'); ?></p>
<?php } ?>
</details>
</div>

<!-- ============================== Automatik =============================== -->
<div class="sm-pane<?php echo $mi_tab === 'tab-automatik' ? ' sm-active' : ''; ?>" id="tab-automatik">

<div class="sm-alert sm-info"><?php echo mi_t('UI.AUTO_EINLEITUNG'); ?></div>

<?php
list($mi_al, $mi_ad, $mi_aalter) = mi_automatik_lage($mi_cfg);
$mi_apunkt = array('ok' => 'sm-gruen', 'aus' => 'sm-grau', 'fehlt' => 'sm-rot',
                   'alt' => 'sm-rot', 'unlesbar' => 'sm-rot');
?>
<div class="sm-kacheln">
  <div class="sm-kachel">
    <b><span class="sm-scheibe <?php echo $mi_apunkt[$mi_al]; ?>"></span><?php
      /* O5 (ab 4.5.10): "alt" traegt eine Zahl - bis 4.5.9 stand hier
       * woertlich "seit %d s kein Durchgang" (Bericht Oberflaeche Befund 7). */
      if ($mi_al === 'alt') {
          echo mi_e(sprintf(mi_t('UI.AUTO_LAGE_ALT'), (int) $mi_aalter));
      } else {
          echo mi_te('UI.AUTO_LAGE_' . strtoupper($mi_al));
      } ?></b>
    <?php echo mi_te('UI.AUTO_K_LAGE'); ?>
  </div>
  <div class="sm-kachel">
    <b><?php echo $mi_al === 'ok' ? (int) $mi_ad['geraete'] : '&mdash;'; ?></b>
    <?php echo mi_te('UI.AUTO_K_GERAETE'); ?>
  </div>
  <div class="sm-kachel" style="min-width: 260px;">
    <b style="font-size: 1em;"><?php echo $mi_al === 'ok' && isset($mi_ad['grund'])
        ? mi_e($mi_ad['grund']) : '&mdash;'; ?></b>
    <?php echo mi_te('UI.AUTO_K_GRUND'); ?>
  </div>
</div>

<?php
$mi_cfg_gespeichert = $mi_cfg;
$mi_cfg = mi_x2_ueberlagern($mi_cfg, $mi_x2, 'automatik');
echo mi_x2_markierung($mi_x2, 'automatik', 'tab-automatik');
?>
<form method="post" action="index.php">
<?php echo mi_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-automatik">

<div class="sm-step">
<h3><?php echo mi_te('UI.AUTO_S1'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.AUTO_S1_TEXT'); ?></p>
<table class="sm-tbl">
<tr><td><?php echo mi_te('UI.AUTO_F_EIN'); ?></td>
    <td><select data-role="none" name="auto_ein">
      <option value="0"<?php echo mi_cfg($mi_cfg, 'auto_ein', '0') === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.AUS'); ?></option>
      <option value="1"<?php echo mi_cfg($mi_cfg, 'auto_ein', '0') === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.EIN'); ?></option>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_THEMA_REGEL'); ?></td>
    <td><input data-role="none" type="text" name="auto_thema_regel" size="42"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_thema_regel', '')); ?>"
        placeholder="spot_awattar/regel/1/aktiv"></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_THEMA_PV'); ?></td>
    <td><input data-role="none" type="text" name="auto_thema_pv" size="42"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_thema_pv', '')); ?>"
        placeholder="einspeisebremse/ueberschuss"></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_PV_AB'); ?></td>
    <td><input data-role="none" type="text" name="auto_pv_ab" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_pv_ab', '1500')); ?>"> W</td></tr>
</table>
<p class="sm-small"><?php echo mi_t('UI.AUTO_S1_HINWEIS'); ?></p>
</div>

<div class="sm-step">
<h3><?php echo mi_te('UI.AUTO_S2'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.AUTO_S2_TEXT'); ?></p>
<table class="sm-tbl">
<tr><td><?php echo mi_te('UI.AUTO_F_VERSCHIEBUNG'); ?></td>
    <td><input data-role="none" type="text" name="auto_verschiebung" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_verschiebung', '20')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_F_VERSCHIEBUNG_EINHEIT'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_SOLL_MIN'); ?></td>
    <td><input data-role="none" type="text" name="auto_soll_min" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_soll_min', '16')); ?>"> &deg;C</td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_SOLL_MAX'); ?></td>
    <td><input data-role="none" type="text" name="auto_soll_max" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_soll_max', '30')); ?>"> &deg;C</td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_TURBO'); ?></td>
    <td><select data-role="none" name="auto_turbo">
      <option value="0"<?php echo mi_cfg($mi_cfg, 'auto_turbo', '0') === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.NEIN'); ?></option>
      <option value="1"<?php echo mi_cfg($mi_cfg, 'auto_turbo', '0') === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.JA'); ?></option>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_SCHALTEN'); ?></td>
    <td><select data-role="none" name="auto_schalten">
      <option value="0"<?php echo mi_cfg($mi_cfg, 'auto_schalten', '0') === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.NEIN'); ?></option>
      <option value="1"<?php echo mi_cfg($mi_cfg, 'auto_schalten', '0') === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.JA'); ?></option>
    </select></td></tr>
</table>
<div class="sm-alert sm-warn"><?php echo mi_t('UI.AUTO_S2_WARNUNG'); ?></div>
</div>

<div class="sm-step">
<h3><?php echo mi_te('UI.AUTO_S3'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.AUTO_S3_TEXT'); ?></p>
<table class="sm-tbl">
<tr><td><?php echo mi_te('UI.AUTO_F_SPERRZEIT'); ?></td>
    <td><input data-role="none" type="text" name="auto_sperrzeit" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_sperrzeit', '120')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_MINUTEN'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_MAX_ALTER'); ?></td>
    <td><input data-role="none" type="text" name="auto_max_alter" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_max_alter', '900')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_SEKUNDEN'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_TAKT'); ?></td>
    <td><input data-role="none" type="text" name="auto_takt" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_takt', '300')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_SEKUNDEN'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.AUTO_F_GERAETE'); ?></td>
    <td><input data-role="none" type="text" name="auto_geraete" size="42"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'auto_geraete', '')); ?>"
        placeholder="<?php echo mi_e(mi_t('UI.AUTO_F_GERAETE_LEER')); ?>"></td></tr>
</table>
</div>

<div class="sm-step">
<h3><?php echo mi_te('UI.FENSTER_S'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.FENSTER_S_TEXT'); ?></p>
<table class="sm-tbl">
<tr><td><?php echo mi_te('UI.FENSTER_F_EIN'); ?></td>
    <td><select data-role="none" name="fenster_ein">
      <option value="0"<?php echo mi_cfg($mi_cfg, 'fenster_ein', '0') === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.AUS'); ?></option>
      <option value="1"<?php echo mi_cfg($mi_cfg, 'fenster_ein', '0') === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.EIN'); ?></option>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.FENSTER_F_FRIST'); ?></td>
    <td><input data-role="none" type="text" name="fenster_frist" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'fenster_frist', '60')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_SEKUNDEN'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.FENSTER_F_ZUORDNUNG'); ?></td>
    <td><input data-role="none" type="text" name="fenster_zuordnung" size="42"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'fenster_zuordnung', '')); ?>"
        placeholder="<?php echo mi_e($mi_bsp . ':wohnzimmer_links+wohnzimmer_rechts'); ?>"></td></tr>
</table>
<p class="sm-small"><?php echo mi_t('UI.FENSTER_S_HINWEIS'); ?></p>
</div>

<?php /* Gruppe 15 (4.5.18, V1, Entwurf Abschnitt 7): Anwesenheit ueber haus/anwesenheit/jemand, ab Werk aus. */ ?>
<div class="sm-step">
<h3><?php echo mi_te('UI.ANW_S'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.ANW_S_TEXT'); ?></p>
<table class="sm-tbl">
<tr><td><?php echo mi_te('UI.ANW_F_EIN'); ?></td>
    <td><select data-role="none" name="anwesenheit_ein">
      <option value="0"<?php echo mi_cfg($mi_cfg, 'anwesenheit_ein', '0') === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.AUS'); ?></option>
      <option value="1"<?php echo mi_cfg($mi_cfg, 'anwesenheit_ein', '0') === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.EIN'); ?></option>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.ANW_F_VERHALTEN'); ?></td>
    <td><select data-role="none" name="anwesenheit_verhalten">
<?php foreach (array('verschieben' => 'UI.ANW_V_VERSCHIEBEN', 'spar' => 'UI.ANW_V_SPAR', 'aus' => 'UI.ANW_V_AUS') as $mi_av => $mi_ak) { ?>
      <option value="<?php echo $mi_av; ?>"<?php echo mi_cfg($mi_cfg, 'anwesenheit_verhalten', 'verschieben') === $mi_av ? ' selected' : ''; ?>><?php echo mi_te($mi_ak); ?></option>
<?php } ?>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.ANW_F_VERSCHIEBUNG'); ?></td>
    <td><input data-role="none" type="text" name="anwesenheit_verschiebung" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'anwesenheit_verschiebung', '30')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_F_VERSCHIEBUNG_EINHEIT'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.ANW_F_FRIST'); ?></td>
    <td><input data-role="none" type="text" name="anwesenheit_frist" size="8"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'anwesenheit_frist', '300')); ?>">
        <span class="sm-small"><?php echo mi_te('UI.AUTO_SEKUNDEN'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.ANW_F_GERAETE'); ?></td>
    <td><input data-role="none" type="text" name="anwesenheit_geraete" size="42"
        value="<?php echo mi_e(mi_cfg($mi_cfg, 'anwesenheit_geraete', '')); ?>"
        placeholder="<?php echo mi_e(mi_t('UI.AUTO_F_GERAETE_LEER')); ?>"></td></tr>
</table>
<p class="sm-small"><?php echo mi_t('UI.ANW_S_HINWEIS'); ?></p>
</div>

<?php /* 4.5.22: Mit Sonnenstrom vorkuehlen - je Geraet ein Schalter, AB WERK AUS. Die Felder
         reisen als vk[<Nummer>][<Feld>] und werden beim Speichern zur Zeile "vorkuehlen". */
$mi_vk_cfg = mi_vk_lesen(mi_cfg($mi_cfg, 'vorkuehlen', ''), false);
$mi_vk_geraete = mi_devices();
?>
<div class="sm-step">
<h3><?php echo mi_te('UI.VK_S'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.VK_S_TEXT'); ?></p>
<div class="sm-alert sm-info"><?php echo mi_t('UI.VK_S_BEISPIEL'); ?></div>
<?php if (!$mi_vk_geraete) { ?>
<p class="sm-small"><?php echo mi_te('UI.VK_OHNE_GERAETE'); ?></p>
<?php }
foreach ($mi_vk_geraete as $mi_vg) {
    $mi_vid = (string) $mi_vg['id'];
    $mi_vw = isset($mi_vk_cfg[$mi_vid]) ? $mi_vk_cfg[$mi_vid] : mi_vk_vorgaben();
    $mi_vn = 'vk[' . mi_e($mi_vid) . ']';
    $mi_vfeld = function ($feld, $groesse) use ($mi_vn, $mi_vw) {
        return '<input data-role="none" type="text" name="' . $mi_vn . '[' . $feld . ']" size="' . (int) $groesse
             . '" value="' . mi_e(isset($mi_vw[$feld]) ? $mi_vw[$feld] : '') . '">';
    };
?>
<table class="sm-tbl">
<tr><th colspan="2"><?php echo mi_e(mi_geraetename($mi_vg)); ?></th></tr>
<tr><td><?php echo mi_te('UI.VK_F_EIN'); ?></td>
    <td><select data-role="none" name="<?php echo $mi_vn; ?>[ein]">
      <option value="0"<?php echo (string) $mi_vw['ein'] !== '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.AUS'); ?></option>
      <option value="1"<?php echo (string) $mi_vw['ein'] === '1' ? ' selected' : ''; ?>><?php echo mi_te('UI.EIN'); ?></option>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_AB'); ?></td>
    <td><?php echo $mi_vfeld('ab', 6); ?> W, <?php echo mi_te('UI.VK_F_MINDESTENS'); ?> <?php echo $mi_vfeld('dauer', 4); ?> <?php echo mi_te('UI.AUTO_MINUTEN'); ?>
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_AB_HILFE'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_BEZUG'); ?></td>
    <td><?php echo $mi_vfeld('bezug', 6); ?> W, <?php echo mi_te('UI.VK_F_MINDESTENS'); ?> <?php echo $mi_vfeld('bezugdauer', 4); ?> <?php echo mi_te('UI.AUTO_MINUTEN'); ?>
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_BEZUG_HILFE'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_FENSTER'); ?></td>
    <td><?php echo $mi_vfeld('von', 3); ?> &ndash; <?php echo $mi_vfeld('bis', 3); ?> <?php echo mi_te('UI.VK_UHR'); ?></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_AUSSEN'); ?></td>
    <td><?php echo $mi_vfeld('aussen', 4); ?> &deg;C
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_AUSSEN_HILFE'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_RAUM'); ?></td>
    <td><?php echo $mi_vfeld('raum', 4); ?> &deg;C
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_RAUM_HILFE'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_SOLL'); ?></td>
    <td><?php echo $mi_vfeld('soll', 4); ?> &deg;C</td></tr>
<tr><td><?php echo mi_te('UI.VK_F_SCHUTZ'); ?></td>
    <td><?php echo mi_te('UI.VK_F_LAUF'); ?> <?php echo $mi_vfeld('lauf', 4); ?> <?php echo mi_te('UI.AUTO_MINUTEN'); ?>,
        <?php echo mi_te('UI.VK_F_PAUSE'); ?> <?php echo $mi_vfeld('pause', 4); ?> <?php echo mi_te('UI.AUTO_MINUTEN'); ?>
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_SCHUTZ_HILFE'); ?></span></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_ANW'); ?></td>
    <td><select data-role="none" name="<?php echo $mi_vn; ?>[anw]">
<?php foreach (array('egal' => 'UI.VK_ANW_EGAL', 'da' => 'UI.VK_ANW_DA', 'weg' => 'UI.VK_ANW_WEG') as $mi_va => $mi_vt) { ?>
      <option value="<?php echo $mi_va; ?>"<?php echo (string) $mi_vw['anw'] === $mi_va ? ' selected' : ''; ?>><?php echo mi_te($mi_vt); ?></option>
<?php } ?>
    </select></td></tr>
<tr><td><?php echo mi_te('UI.VK_F_PROGNOSE'); ?></td>
    <td><select data-role="none" name="<?php echo $mi_vn; ?>[prognose]">
      <option value="1"<?php echo (string) $mi_vw['prognose'] !== '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.JA'); ?></option>
      <option value="0"<?php echo (string) $mi_vw['prognose'] === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.NEIN'); ?></option>
    </select>
        <br><span class="sm-small"><?php echo mi_te('UI.VK_F_PROGNOSE_HILFE'); ?></span></td></tr>
<?php /* 4.5.23: Hausakku - zaehlt Sonnenstrom, der gerade in den Akku geht, zum Start? (frei_w; ab Werk ja) */ ?>
<tr><td><?php echo mi_te('UI.VK_F_AKKU'); ?></td>
    <td><select data-role="none" name="<?php echo $mi_vn; ?>[akku]">
      <option value="1"<?php echo (string) $mi_vw['akku'] !== '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.JA'); ?></option>
      <option value="0"<?php echo (string) $mi_vw['akku'] === '0' ? ' selected' : ''; ?>><?php echo mi_te('UI.NEIN'); ?></option>
    </select>
        <br><span class="sm-small"><?php echo mi_t('UI.VK_F_AKKU_HILFE'); ?></span></td></tr>
</table>
<?php } ?>
<p class="sm-small"><?php echo mi_t('UI.VK_S_HINWEIS'); ?></p>
</div>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo mi_t('UI.LEG_AKTION'); ?></span>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="auto_speichern" value="1"><?php echo mi_te('UI.AUTO_SPEICHERN'); ?></button>
</div>
</form>
<?php $mi_cfg = $mi_cfg_gespeichert; ?>

<div class="sm-step">
<h3><?php echo mi_te('UI.AUTO_S4'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.AUTO_S4_TEXT'); ?></p>
<table class="sm-tbl">
<tr><th><?php echo mi_te('UI.AUTO_TH_THEMA'); ?></th><th><?php echo mi_te('UI.AUTO_TH_BEDEUTUNG'); ?></th></tr>
<?php /* AUS DERSELBEN QUELLE wie der Reiter MQTT und die Loxone-Vorlage.
         Eine zweite, von Hand gepflegte Liste waere eine zweite Wahrheit -
         und die laeuft frueher oder spaeter auseinander. */
foreach (mi_automatik_werte() as $mi_t1 => $mi_t2) { ?>
<tr><td class="sm-mono"><?php echo mi_e(mi_mqtt_topic($mi_cfg) . '/' . $mi_t1); ?></td>
    <td><?php echo mi_te($mi_t2[1]); ?></td></tr>
<?php } ?>
</table>
</div>

</div>

<!-- ================================= Test ================================= -->
<div class="sm-pane<?php echo $mi_tab === 'tab-test' ? ' sm-active' : ''; ?>" id="tab-test">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo mi_t('UI.LEG_LESEN'); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo mi_t('UI.LEG_AKTION'); ?></span>
</div>

<?php if ($mi_test_titel !== '') { ?>
<div class="sm-alert <?php echo $mi_test_ok ? 'sm-ok' : 'sm-warn'; ?>"><b><?php echo $mi_test_titel; ?></b></div>
<?php echo $mi_test_text; ?>
<?php } ?>

<h2><?php echo mi_te('TEST.HEAD_SELFCHECK'); ?></h2>
<?php
/* O9 (ab 4.5.10): die Selbstpruefung (drei Python-Starts) laeuft nur, wenn
 * der Reiter Test angefordert ist. Der Reiter ist deshalb ein echter Verweis
 * (siehe Skript am Seitenende); auf den anderen Reitern steht hier nur der
 * Hinweis. */
if ($mi_tab !== 'tab-test') { ?>
<p class="sm-small"><?php echo mi_t('UI.PRUEFUNG_NUR_IM_TEST'); ?></p>
<?php } else { ?>
<div class="sm-rollen">
<table class="sm-tbl">
<tr><th style="width:44%"><?php echo mi_te('UI.FRAGE'); ?></th><th><?php echo mi_te('UI.ANTWORT'); ?></th></tr>
<?php
require_once __DIR__ . '/mi_test.php';
foreach (mi_pruefungen($mi_cfg) as $c) {
    // Drei Ausgaenge: Haken, Kreuz, Strich. Ein Strich ist ausdruecklich
    // KEIN Haken - was nicht gemessen werden konnte, sagt das.
    $zeichen = ($c[1] === 1) ? '&#10004; ' : (($c[1] === 0) ? '&#10008; ' : '&ndash; ');
?>
<tr><td><?php echo $c[0]; ?></td><td><?php echo $zeichen . $c[2]; ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<h2><?php echo mi_te('UI.H_NACHSEHEN'); ?></h2>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="umgebung"><?php echo mi_t('UI.K_UMGEBUNG'); ?></button>
  </form>
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="status"><?php echo mi_t('UI.K_STATUS'); ?></button>
  </form>
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="themen"><?php echo mi_t('UI.K_THEMEN'); ?></button>
  </form>
</div>

<h2><?php echo mi_te('UI.H_SCHALTEN'); ?></h2>
<div class="sm-warnung"><?php echo mi_t('UI.SCHALTEN_WARNUNG'); ?></div>
<?php if (!$mi_geraete) { ?>
<div class="sm-alert sm-info"><?php echo mi_t('UI.KEINE_GERAETE'); ?></div>
<?php } else { ?>
<form method="post" action="index.php">
<?php echo mi_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<div class="sm-row">
  <label for="schalt_id"><?php echo mi_t('UI.SCHALT_GERAET'); ?></label>
  <select data-role="none" id="schalt_id" name="schalt_id">
<?php foreach ($mi_geraete as $d) { ?>
    <option value="<?php echo mi_e($d['id']); ?>"><?php echo $d['name']; ?> (<?php echo mi_e($d['id']); ?>)</option>
<?php } ?>
  </select>
</div>
<div class="sm-row">
  <label for="schalt_bef"><?php echo mi_t('UI.SCHALT_BEFEHL'); ?></label>
  <select data-role="none" id="schalt_bef" name="schalt_bef">
<?php foreach (mi_befehle() as $b) {
        if (strpos($b[1], '<v') !== false) { continue; } ?>
    <option value="<?php echo mi_e($b[1]); ?>"><?php echo mi_e(mi_t($b[0]) . ' - ' . $b[1]); ?></option>
<?php   if ($b[2] !== null) { ?>
    <option value="<?php echo mi_e($b[2]); ?>"><?php echo mi_e(mi_t($b[0]) . ' - ' . $b[2]); ?></option>
<?php   }
      } ?>
  </select>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="schalten" value="trocken"><?php echo mi_t('UI.K_TROCKEN'); ?></button>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="schalten" value="senden"><?php echo mi_t('UI.K_SENDEN'); ?></button>
</div>
</form>
<?php } ?>

<h2><?php echo mi_te('UI.H_GERAETESUCHE'); ?></h2>
<p class="sm-small"><?php echo mi_t('UI.GERAETESUCHE_TEXT'); ?></p>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <?php echo mi_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="discover"><?php echo mi_t('UI.K_SUCHEN'); ?></button>
  </form>
</div>
</div>

<!-- ============================== Logdateien ============================== -->
<div class="sm-pane<?php echo $mi_tab === 'tab-log' ? ' sm-active' : ''; ?>" id="tab-log">
<h2><?php echo mi_te('UI.H_LOGDATEIEN'); ?></h2>
<?php
/* ==================================================================
 * DER EIGENE PROTOKOLLINHALT WIRD IMMER GEZEIGT - BEFUND VOM GERAET
 * ==================================================================
 *
 * Bis 4.3.1 stand hier ein ENTWEDER-ODER: gibt es LBWeb::loglist_html(),
 * wird nur die benutzt, sonst der Rueckfall. Am Geraet gemessen
 * (29.08.2026, LoxBerry 4, Gateway V1): der Reiter zeigte ausser der Ueberschrift
 * NICHTS.
 *
 * Der Grund ist keine kaputte Funktion. loglist_html() listet die
 * Protokolle, die ueber LoxBerry::Log angemeldet sind - der Python-Dienst
 * dieses Plugins schreibt seine Datei aber selbst, mit einem
 * RotatingFileHandler, und meldet nichts an. LoxBerry kennt also kein
 * Protokoll und liefert korrekt eine leere Liste.
 *
 * Warum die Pruefkette das nicht gefunden hat: die SDK-Attrappe liefert bei
 * loglist_html() eine feste Zeichenkette ("Protokoll-Attrappe"), also immer
 * etwas. Der Zweig wurde betreten und sah gefuellt aus. Das ist dieselbe zu
 * milde Attrappe wie beim Sprachpfad.
 *
 * Jetzt UND statt ENTWEDER-ODER: die Liste von LoxBerry, falls sie etwas
 * hergibt, und darunter immer das eigene Protokoll - das ist die Datei, in
 * der wirklich etwas steht.
 * ================================================================== */
$mi_lbliste = '';
if (class_exists('LBWeb', false) && method_exists('LBWeb', 'loglist_html')) {
    $mi_lbliste = trim((string) LBWeb::loglist_html());
}
if ($mi_lbliste !== '') {
    echo $mi_lbliste;
}
$mi_zeilen = mi_log_tail();
?>
<h3><?php echo mi_te('UI.H_LOG_EIGEN'); ?></h3>
<p class="sm-small"><?php echo mi_t('UI.LOG_RUECKFALL'); ?>&#32;
<span class="sm-mono"><?php echo mi_e($mi_p['log']); ?></span></p>
<?php if (!$mi_zeilen) { ?>
<div class="sm-alert sm-info"><?php echo mi_t('UI.LOG_LEER'); ?></div>
<?php } else { ?>
<div class="sm-log"><?php
  foreach ($mi_zeilen as $z) { echo mi_e($z) . "\n"; }
?></div>
<?php } ?>
</div>

</div><!-- /sm-wrap -->

<script>
(function () {
    var reiter = document.querySelectorAll('.sm-tab');
    var seiten = document.querySelectorAll('.sm-pane');
    function zeige(ziel) {
        for (var i = 0; i < reiter.length; i++) {
            reiter[i].classList.toggle('sm-active',
                reiter[i].getAttribute('data-ziel') === ziel);
        }
        for (var j = 0; j < seiten.length; j++) {
            seiten[j].classList.toggle('sm-active', seiten[j].id === ziel);
        }
        // M11 (4.5.18): F5 bleibt auf dem gewaehlten Reiter.
        if (window.history && history.replaceState) {
            history.replaceState(null, '', 'index.php?form=' + ziel.substr(4));
        }
    }
    for (var k = 0; k < reiter.length; k++) {
        reiter[k].addEventListener('click', function (e) {
            // O9: der Reiter Test wird vom Server gerechnet - dorthin folgt
            // der Browser dem Verweis, statt nur umzuschalten.
            if (this.getAttribute('data-ziel') === 'tab-test') { return; }
            e.preventDefault();
            zeige(this.getAttribute('data-ziel'));
        });
    }
    zeige(<?php echo json_encode($mi_tab); ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>

<?php LBWeb::lbfooter(); ?>
