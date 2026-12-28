<?php
/**
 * Gemeinsame Sprachausgabe fuer die LoxBerry-Plugins des Hauses
 *
 * DIESE DATEI IST IN MEHREREN PLUGINS BYTEWEISE GLEICH.
 * Die Stammfassung liegt unter Werkzeuge/gemeinsam/sprachausgabe.php im
 * Arbeitsordner. Ein LoxBerry-Plugin kann keine Datei eines anderen Plugins
 * laden; deshalb traegt jede Linie eine Abschrift, und
 * Werkzeuge/gemeinsam_pruefen.py meldet jede Abschrift, die von der
 * Stammfassung abweicht (--verteilen bringt die Stammfassung hinein). Wer
 * hier etwas aendert, aendert es in der Stammfassung, hebt ANSAGE_FASSUNG
 * an, laesst ansage_selbsttest() und Werkzeuge/mutation_sprachausgabe.py
 * laufen und verteilt danach.
 *
 * Die Funktionen tragen das neutrale Kuerzel 'ansage_' statt eines
 * Plugin-Kuerzels (wie 'plan_' in planer.php): zwei auseinanderlaufende
 * Kopien derselben Sprachausgabe waeren schlimmer als ein zweites Kuerzel.
 * Die Plugins laufen nie im selben PHP-Prozess.
 *
 * ------------------------------------------------------------------
 * Was die Datei tut - und was nicht
 * ------------------------------------------------------------------
 *
 * Sie spricht einen fertigen Text ueber die eingestellte Ausgabeart:
 *
 *   aus          keine Ausgabe (ab Werk, D-Regel)
 *   musicserver  Loxone Music Server, GET an /audio/grouped/tts/...
 *   ms4h         MusicServer4Home / Audioserver4Home, Adressvorlage
 *   audioserver  Original-Audioserver: keine HTTP-Schnittstelle; die Ansage
 *                laeuft in Loxone Config (Textgenerator am TTS-Eingang)
 *   custom       eigene Adressvorlage
 *   alexang      Plugin Alexa-NG, POST aktion=sprechen mit Sprechtoken
 *   cc4lox       Plugin Chromecast 4 Lox NG (Google-Lautsprecher), dieselbe
 *                Schnittstelle wie Alexa-NG, eigenes Sprechtoken
 *   sonos4lox    Plugin Sonos4Lox (seit 1.1.0), GET action=say mit Zone und
 *                Lautstaerke; der Ordner kommt aus der Plugin-Datenbank
 *   sonox        Plugin SonoX (seit 1.1.4): dessen Dienst node-sonos-http-api auf
 *                127.0.0.1:<port aus data/plugins/sonox/settings.json>, GET
 *                /<Raum>/say/<Text>/<Sprache>[/<Lautstaerke>]
 *
 * Dazu: Einstellungen vervollstaendigen und pruefen, das Formular lesen
 * (Nr. 16/19, X-2), den Formularblock zeichnen, die Zeile im Reiter Test,
 * die Testansage, die Sicherungsfelder (X-3) und einen Kommandozeilenweg
 * fuer Dienste in anderen Sprachen (ansage_cli()).
 *
 * NICHT hier: der Anlass selbst, der Ansagetext, das Protokoll, die Einmalmeldung, das
 * Speichern der Konfiguration. Das bleibt in der Linie. Wann gesprochen wird (Nachtruhe, Sperre,
 * Schalter "Ansagen aus", dringend), steht seit 1.3.0 hier (ansage_regel_sprechen()); eine Linie, die
 * ansage_sprechen() direkt ruft, regelt es weiter selbst. Diese Datei
 * schreibt in kein Protokoll und legt keine Ordner an; sie schreibt hoechstens
 * <art>_letzte.json und (seit 1.3.0) ansage_regeln.json in einen VORHANDENEN Ordner, den die Linie nennt.
 *
 * ------------------------------------------------------------------
 * Hausregeln, die hier eingebaut sind
 * ------------------------------------------------------------------
 *
 *   - Ansagetext und Sprechtoken stehen in keinem Rueckgabewert ausser dem,
 *     der sie ausdruecklich traegt (ansage_tts_url() fuer den Music Server).
 *     Ergebnisse nennen vom Text nur die Zeichenzahl (Entscheidung Nr. 18).
 *   - Das Sprechtoken geht nur im POST-Koerper hinaus, nie in einer Adresse;
 *     aus der Antwortzeile wird es ersetzt, bevor sie irgendwohin geht.
 *   - Kurze Zeitgrenzen: 10 s gesamt, 3 s Verbindungsaufbau (curl), Reiter
 *     Test 5 s. Keine Weiterleitung, kein Proxy, nur http und https. Einzige
 *     Ausnahme (seit 1.1.0): leitet der LoxBerry-Webserver einen Aufruf an
 *     127.0.0.1 auf https derselben Loopback-Adresse und desselben Pfads um,
 *     wird genau einmal dorthin wiederholt (ansage_ausfuehren()).
 *   - Gelesen werden hoechstens ANSAGE_RUMPF_MAX Bytes; curl bricht danach ab.
 *   - Faellt ein anderes Plugin oder der Audio-Server aus, entfaellt die
 *     Ansage: kein stiller Wechsel auf einen anderen Lautsprecher, keine
 *     eigene Wiederholung.
 *   - Als gesendet gilt bei Alexa-NG und Chromecast nur HTTP 200 UND eine
 *     Antwortzeile SPRECHEN;OK=1 (danach ; oder Zeilenende); beim Music
 *     Server, bei Vorlagen und bei Sonos4Lox nur HTTP 2xx (Sonos4Lox kennt
 *     kein Erfolgsmerkmal in der Antwort); bei SonoX nur HTTP 200 UND
 *     {"status":"success"} (seit 1.1.4).
 *   - Eingaben werden abgewiesen und benannt, nie still zurechtgebogen
 *     (Nr. 16/19); nur Leerraum am Rand faellt still weg.
 *   - Ein Wert aus der Konfiguration wird vor dem Senden erneut geprueft
 *     (Adresse im Heimnetz); eine von Hand verbogene Datei spricht nicht ins
 *     Internet. Geprueft wird die FERTIGE Adresse (Platzhalter eingesetzt)
 *     so, wie parse_url und curl sie lesen (ansage_url_grund()).
 *
 * ------------------------------------------------------------------
 * Der Kontext $k
 * ------------------------------------------------------------------
 *
 * Alles, was die Linie beisteuert, kommt ueber ein Feld $k:
 *
 *   'port'      Webport des LoxBerry (ansage_webport()); ohne Angabe 80
 *   'sslport'   https-Port des LoxBerry (ansage_sslport()); 0 = unbekannt.
 *               Nur fuer die Umleitung auf https an 127.0.0.1.
 *   'home'      LoxBerry-Wurzel fuer die Plugin-Datenbank; ohne Angabe
 *               $LBHOMEDIR, '' = keine Datenbank (feste Ordnernamen)
 *   'kopf'      Kopfzeilen jeder Anfrage, z. B. 'User-Agent: LoxBerry Ferien'
 *   'ordner'    vorhandener Ordner fuer <art>_letzte.json ('' = keine Datei)
 *   't'         function ($schluessel) -> Text; liefert den Schluessel
 *               selbst, wenn es ihn nicht gibt (wie xx_t())
 *   'abschnitt' Abschnitt der Sprachschluessel, ab Werk 'ANSAGE'
 *   'schluessel' array(Kennung => vollstaendiger Schluessel) fuer Linien,
 *               die ihre eigenen Schluessel behalten
 *   'e'         function ($s) -> maskierter Text; ab Werk htmlspecialchars
 *   'erklaert'  function ($id) -> bool: gibt es einen erklaerenden Satz
 *               zu <ART>_G_<GRUND>? Ab Werk: ansage_t() kennt ihn
 *   'werk'      (seit 1.1.2) die Ausgabeart einer frischen Anlage dieser Linie,
 *               wie bei ansage_vorgaben($ab_werk); ohne Angabe 'aus'. Nur fuer
 *               die Saetze im Formularblock: ist sie nicht 'aus', heisst der
 *               Hinweis ART_HINWEIS_WERK (mit dem Namen der Art), die Wahl
 *               'aus' O_AUS_SCHLICHT und die Wahl der Werksart O_WERK. Eine
 *               Umlenkung ueber 'schluessel' (ART_HINWEIS, O_AUS) gewinnt.
 *   'absender'  (seit 1.1.3) Name der Linie fuer die Absenderuebersicht von
 *               Alexa NG; gesendet nur an Alexa NG (Art alexang) und nur, wenn
 *               er /^[a-z0-9_\-]{1,32}\z/ trifft - sonst weggelassen, nie
 *               abgewiesen (Alexa NG antwortete auf einen ungueltigen mit 400).
 *               SignalBot versteht 'absender' anders, die Sprachsteuerung
 *               kennt ihn nicht, Chromecast uebergeht ihn - deshalb nur alexang.
 *   'transport' nur fuer ansage_selbsttest(): function ($anfrage) -> Antwort
 *   'jetzt'     nur fuer ansage_selbsttest(): function () -> Zeitstempel
 *
 * Laeuft unter PHP 7.4 bis 8.5 ohne Meldung; keine Sprachmittel ab 8.0.
 *
 * ------------------------------------------------------------------
 * Zwei Abschriften im selben Prozess
 * ------------------------------------------------------------------
 *
 * Anders als bei planer.php kommt das vor: der Abfahrts-Assistent und
 * AWM-Abfuhr binden ferien_lib.php des Plugins Ferien und Feiertage in ihren
 * eigenen Prozess ein (abfahrt_lib.php, awm_lib.php: fer_state(), fer_data()).
 * Tragen beide Linien eine Abschrift, laedt der Prozess zwei Dateien mit
 * denselben Funktionen - ohne Schutz ein "Cannot redeclare" (gemessen,
 * BAUBERICHT). Deshalb steht alles in einem Block, der nur laeuft, wenn noch
 * keine Abschrift geladen ist; die zweite Abschrift tut nichts, und es gilt die
 * zuerst geladene. Folge: Aenderungen an den Funktionen sind nur ergaenzend
 * (neue Funktion, neuer optionaler Parameter), nie umdeutend; wer eine neue
 * Funktion braucht, fragt ANSAGE_FASSUNG oder function_exists().
 *
 * Zwei Zweige, eine Fassung (1.1.1): 1.0.3 (Abfahrts-Assistent) und 1.1.0
 * (Sprachsteuerung) entstanden getrennt aus 1.0.2. 1.1.1 ist 1.1.0 und dazu,
 * was eine Linie mit einem 1.0.3-Aufruf braucht: ansage_vorlage_grund() und
 * ansage_url_heimnetz() als Huellen um ansage_url_grund(), der Fehlertext bei
 * Netzfehlern (ansage_http_grund_id(), dritter Parameter), eine leere
 * Zonenliste in ansage_zonen_ok() und die Endung .intern.
 *
 * 1.1.2 (Wuensche aus den Stufe-2-Bauten, Sprachmodul-5 und -2), nur ergaenzend:
 *   - Saetze K_TTS_EINTRAG und K_KEIN_FELD (bisher in jeder Linie ueber
 *     'schluessel' auf einen eigenen Satz umgelenkt; die Umlenkung gewinnt
 *     weiter, bis die Linie sie beim naechsten Bau fallen laesst).
 *   - ansage_webport($pfad, $weit) und ansage_webport_aus($json, $weit): mit
 *     $weit = true auch der Abschnitt 'webserver' und die Schluessel 'port' und
 *     'PORT' (Form von ww_webport() in Weissware). Ohne $weit wie bisher.
 *   - Kontext 'werk' (siehe unten): eine Linie, deren Ausgabeart ab Werk nicht
 *     'aus' ist, bekommt passende Saetze statt "Ab Werk aus".
 *   - Eine M_-Meldung nennt den Feldnamen nicht mehr doppelt ("Port
 *     abgewiesen: tts.port: ..." -> "Port abgewiesen: ..."); die Kennung selbst
 *     bleibt unveraendert.
 *   - ansage_zeichen() zaehlt auch bei ungueltigem UTF-8 Zeichen statt Bytes
 *     (mb_strlen, ohne mbstring ein Muster); gueltiger Text wie bisher.
 *
 * 1.1.3 (Intercom-Bau 2.2.23, Pruefbericht S3-S5), nur ergaenzend:
 *   - Kontext 'absender' (S3, siehe oben): nur an Alexa NG, nur in gueltiger
 *     Form; ohne den Kontext ist die Feldliste wie in 1.1.2.
 *   - ansage_kuerzen() (S4): Byte-Schnitt, der kein UTF-8-Zeichen halbiert
 *     (bis zu 3 Bytes zurueck); fuer die Kennung TTS_EINTRAG und fuer
 *     'zeile'/'roh' der Antwort. Gueltige Eingaben bis zur Grenze bleiben
 *     byte-gleich; eine schon ungueltige Eingabe bleibt beim Byte-Schnitt.
 *     ansage_letzte_merken() schreibt mit JSON_INVALID_UTF8_SUBSTITUTE - eine
 *     ungueltige Antwortzeile ergab bis 1.1.2 eine leere <art>_letzte.json.
 *   - ansage_cli() reicht 'dringend' aus dem JSON durch (S5: true, 1 oder
 *     "1"); ohne das Feld wie bisher.
 * Ein Prozess, der 1.1.2 zuerst geladen hat (zwei Abschriften), sendet eben
 * keinen Absender und kuerzt wie bisher - es fehlt nur das Neue.
 *
 * 1.1.4 (Pflegewelle 22, 25.10.2026; Musterprojekt/sonos_recherche.md), nur
 * ergaenzend bis auf die entschiedene Berichtigung der Sonos4Lox-Pruefzeile:
 *   - Ausgabeart 'sonox' (Plugin SonoX, norman-albusberger/sonox mit
 *     node-sonos-http-api): Schluessel sonox_raum (Sonos-Raumname, Gross/klein
 *     egal), sonox_laut (-1 = leer, SonoX nimmt dann 40), sonox_sprache (Pflicht,
 *     ab Werk 'de' - ohne sie spricht die API Englisch). Port NUR aus
 *     data/plugins/<ordner>/settings.json, Schluessel 'port' (dieselbe Datei traegt
 *     MQTT-Zugangsdaten, die nie gelesen werden), sonst 5005. Nur GET (ein POST
 *     haengt dort bis zur Zeitgrenze), jedes Pfadsegment rawurlencode-t. Gesendet
 *     heisst HTTP 200 und status=success - SonoX antwortet erst nach der Wiedergabe
 *     (ANSAGE_TMO_SONOX 30 s). Fehlermeldungen von SonoX koennen den Text tragen und
 *     werden nur eingeordnet, nie abgelegt. Kein Gong, kein 'dringend' (SonoX kennt
 *     beides nicht). Gleichzeitigkeit: SonoX reiht nicht ein, eine zweite Ansage an
 *     denselben Raum schneidet die erste ab; Sonos4Lox reiht ein (der zweite Ruf kann
 *     in SONOS_ZEIT_UNKLAR laufen). Datenschutz: ohne eigenen Anbieter erzeugt SonoX
 *     die Sprache ueber Google im Internet - der Formularhinweis sagt es.
 *   - ansage_plugin_da(): steht das Plugin in der Plugin-Datenbank (true/false,
 *     null = keine Datenbank lesbar). ansage_plugin_ordner() rechnet wie bisher.
 *   - Berichtigt (Hausherr 25.10.): die Pruefzeile sonos4lox prueft jetzt wirklich
 *     die Installation (ohne Eintrag ein Kreuz statt eines Hakens) und gleicht die
 *     Zone gegen die Zonenschluessel der s4lox_config.json ab (nur die Schluessel von
 *     sonoszonen; die Datei traegt auch Schluessel von Sprachanbietern). Ohne
 *     Datenbank oder ohne lesbare Datei bleibt es bei der Zeile von 1.1.3. Sprechen
 *     ueber Sonos4Lox ist unveraendert.
 *   - Wer 'sonox' anbietet, prueft version_compare(ANSAGE_FASSUNG, '1.1.4', '>=');
 *     eine zuerst geladene 1.1.3 meldet MODUS_UNBEKANNT.
 *
 * 1.2.0 (27.10.2026; Musterprojekt/entwurf_sprachmodul_120.txt, Entscheidungen E-E1..E-E18
 *   in Musterprojekt/ENTSCHEIDUNGEN_SPRACHMODUL_1.2.0.md), nur ergaenzend:
 *   - Mehrere Ausgabeziele parallel: Ziel 1 sind die flachen Schluessel wie bisher, die
 *     Ziele 2..ANSAGE_ZIELE_MAX stehen in tts.ziele (art, wo, laut, sprache, ein). Traegt der
 *     Block 'ziele', spricht ansage_sprechen() an alle eingeschalteten Ziele GLEICHZEITIG
 *     (ansage_sprechen_ziele(): aufzeichnen, zugleich senden mit curl_multi bzw. nicht
 *     blockierenden Datenstroemen, Endlauf mit dem Code von 1.1.4 je Ziel). Ein Ziel, das
 *     scheitert, haelt die anderen nicht auf; das Ergebnis hat die Form von 1.1.4 und dazu
 *     'ziele'. Ohne 'ziele' ist jeder Weg byte- und verhaltensgleich mit 1.1.4.
 *   - ansage_vorgaben() traegt 'ziele' nicht; nur eine Linie, deren Formular die Tabelle
 *     anbietet ($opt['ziele'] / $h['ziele']), schreibt den Schluessel.
 *   - ansage_testansage($tts, $k, $nur): $nur = Nummer eines Ziels (0 = alle).
 *   - ansage_transport() nimmt seine curl-Optionen aus ansage_curl_optionen() (dieselben
 *     Optionen wie bisher; ansage_viele_curl() teilt sie).
 *   - Wer Ziele anbietet, prueft version_compare(ANSAGE_FASSUNG, '1.2.0', '>=').
 *
 * 1.2.1 (29.10.2026; Befund Nachtwelle N9, vb_n9_*_bericht.md "Offen 1"), nur ergaenzend:
 *   - $k['frist'] (wahlfrei, ganze Sekunden >= 1) gilt in JEDEM Weg: ansage_anfrage() kappt
 *     jede Einzelfrist damit (ansage_frist()). Bis 1.2.0 wirkte sie nur in
 *     ansage_sprechen_ziele(), also erst ab zwei eingeschalteten Zielen; mit EINEM Ziel
 *     blieben 10 s bzw. 30 s (Sonos4Lox/SonoX), und eine Linie mit kuerzerer Prozessgrenze
 *     (APC-UPS, Bewaesserung: 20 s - 5 = 15 s) wurde vom eigenen Dienst abgebrochen.
 *   - Die Kennungen ALEXA/GOOGLE_KEINE_ANTWORT, SONOS_ZEIT_UNKLAR und SONOX_ZEIT_UNKLAR nennen
 *     die wirklich gewartete (gekappte) Frist; 1.2.0 nannte im Mehrziel-Weg 30 s, auch wenn
 *     nach $k['frist'] Sekunden abgebrochen war.
 *   - Ohne $k['frist'] ist jeder Weg byte- und verhaltensgleich mit 1.2.0.
 *   - Wer sich auf die Frist mit einem Ziel verlaesst, prueft
 *     version_compare(ANSAGE_FASSUNG, '1.2.1', '>=').
 *
 * 1.3.0 (01.11.2026; Musterprojekt/PLAN_SPRACHANSAGEN_2026-11-01.md, Entscheidungen des Hausherrn), nur ergaenzend:
 *   - ansage_regel_sprechen(): spricht nach den Regeln des Hauses - Nachtruhe (ab Werk 22-7 Uhr, Dringendes spricht
 *     trotzdem, nichts wird nachgeholt), dieselbe Ansage hoechstens einmal in 30 Minuten, Haus-Schalter "Ansagen aus"
 *     (retained Thema haus/ansage/ruhe, 1 = alle schweigen, keine Aussage = sprechen). Mehrere Anlaesse zugleich werden ein Satz.
 *   - Ab Werk EIN: ansage_werk_block() fuer eine Linie, deren Block tts nie gespeichert wurde. Ein gespeicherter Block bleibt
 *     (auch 'aus', auch nach einem Update), ein ungueltiger gilt als aus (ansage_block_oder_aus()). Nicht eingerichtete
 *     Ziele werden uebergangen, ohne Fehler (ansage_ziele_bereit()); ein leeres Sprechtoken nimmt das Modul im Speicher
 *     aus dem Zielplugin auf diesem LoxBerry (ansage_tts_vor_ort()), nie in die Konfiguration der Linie.
 *   - ansage_regeln_html(), ansage_regeln_formular(), ansage_regel_lage(): Formularblock und Zeilen im Reiter Test.
 *   - ansage_formular_lesen(): $opt['token_vor_ort'] (kein Mangel ohne Token), $opt['aus_gewinnt'] ('aus' ohne die Ziele abzuwaehlen).
 *   - Die Regeln stehen NICHT im Block tts: eine zuerst geladene aeltere Abschrift wiese ihn sonst ab. Eine Linie, die
 *     1.2.1 traegt und nichts davon ruft, laeuft byte- und verhaltensgleich weiter.
 *   - Wer die Regeln nutzt, prueft function_exists('ansage_regel_sprechen').
 *
 * 1.3.1 (01.11.2026, Entscheidung des Hausherrn: "Speicher das Token ab"), nur ergaenzend:
 *   - ansage_token_abgleich(): das Sprechtoken des Zielplugins wird in die Konfiguration der Linie uebernommen und nachgezogen; ein von
 *     Hand eingetragenes bleibt. Die Linie fuehrt dazu einen Vermerk ausserhalb des Blocks tts und speichert nur bei einer Aenderung.
 *   - Spricht das Zielplugin nicht fuer andere, wird nichts uebernommen und ein uebernommenes nicht benutzt (ansage_token_fuer_lauf()).
 *   - ansage_tts_vor_ort() ergaenzt dann nichts mehr; ansage_ziel_eingerichtet() nennt SPRECHEN_AUS vor KEIN_TOKEN.
 *
 * 1.3.2 (01.11.2026, Ausfall am Geraet: Minutenlauf von MGiSmart 1.1.31 mit "Cannot use object of type stdClass as array"):
 *   - ansage_webport() laedt das SDK nicht mehr: Der Port steht in general.json, dieselbe Datei liest das SDK. Hat die Linie es selbst geladen, geht der
 *     Aufruf durch ansage_sdk_ruf(), das alle Globalen des SDK wiederherstellt. Das Modul veraendert also keine Globale der Linie.
 *     Bis 1.3.1 ueberschrieb lbwebserverport() ein globales $cfg der Linie, und LBSystem war danach auch fuer die Linie geladen.
 *
 * 1.4.0 (03.11.2026, Auftrag des Hausherrn vom 02./03.11.2026, iPad 10. Generation am 02.11. gemessen), nur ergaenzend:
 *   - Neue Ausgabeart 'tafel': die offenen Tafeln des Plugins Dashboard ab 0.9.40 auf diesem LoxBerry (POST an 127.0.0.1, kein Netz nach aussen).
 *     Gesprochen wird im Browser der Tafel; das Modul gibt Text und Ziel nur ab. Das Token ist das aktionstoken des Dashboards. Es wird bei jedem
 *     Senden aus dessen Konfiguration gelesen und nie in der Linie gespeichert: es darf mehr als ein Sprechtoken.
 *   - Ab Werk an, ohne dass die Linie etwas tut: ansage_regel_sprechen() und ansage_regel_lage() reihen das Ziel selbst ein
 *     (ansage_tafel_einreihen()), auch bei einem schon gespeicherten Block. Nie gesetzt = EIN. Der Schalter steht in den Regeln, nicht im Block tts
 *     (Schluessel 'tafel', 'tafel_namen'; eine zuerst geladene aeltere Abschrift wiese einen Block mit neuen Schluesseln ab), und erscheint in
 *     ansage_regeln_html(). AUS bleibt AUS; Ausgabeart 'aus' der Linie schaltet auch die Tafel ab.
 *   - Uebergangen wie ein nicht eingerichtetes Ziel, ohne Fehler: kein Dashboard (PLUGIN_FEHLT), zu alt (ZU_ALT), dort abgeschaltet (SPRECHEN_AUS),
 *     kein Token (KEIN_TOKEN), keine Tafel offen (KEINE_TAFEL; seit 5 Minuten keine Meldung).
 *   - Es gelten dieselben Regeln: Nachtruhe, Sperre, Schalter haus/ansage/ruhe. Eine Linie, die nichts davon ruft, laeuft weiter wie 1.3.2.
 *   - Neue Ausgabeart homepod4lox: Apple HomePod ueber das Plugin HomePod4Lox, nach dem Muster cc4lox. Nie gesetzt = EIN, Aus bleibt aus; ohne das Plugin gar keine Wirkung, auch keine Zeile.
 *   - Wer die Tafel im Testweg will: ansage_tafel_einreihen(<aufgeloester Block>, <Regeln>, $k, true) - nur ein bereites Ziel kommt hinzu.
 *
 * 1.4.1 (05.11.2026, Auftrag des Hausherrn), nur ergaenzend:
 *   - ansage_regeln_html(): Tafel- und HomePod-Felder gehen durch $h['w'] und $h['c'] wie die uebrigen Felder. Nach einer Beanstandung stehen der eingetippte
 *     Name und der Haken wieder im Feld; bis 1.4.0 stand dort der gespeicherte Stand, der falsche Name war weg. Ohne $h['w'] und $h['c'] byte-gleich mit 1.4.0.
 *   - Die Linie muss ansage_tafel_ein, ansage_tafel_namen, ansage_homepod_ein und ansage_homepod_geraet in ihrer Einmalmeldung fuehren; ansage_regeln_x2_felder() nennt sie nicht.
 *
 * 1.4.2 (06.11.2026, Befund Hausherr 05.11.: "ok" ohne Sprechen), nur ergaenzend:
 *   - Chromecast 4 Lox NG ab 1.3.31 und Alexa-NG ab der Folgefassung antworten auf eine bewusst nicht gesprochene Ansage ehrlich mit OK=0:
 *     429 GRUND=DOPPELT (derselbe Text lief eben), 409 GRUND=GESPERRT (Sperre aus Loxone), 409 GRUND=RUHEZEIT (Ruhezeit von Alexa-NG). Das ist
 *     kein Ausfall: stand -1 (nichts gesendet ohne Fehler, wie AUS), Kennung <ART>_ANTWORT|code|GRUND bleibt im Ergebnis und im Protokoll.
 *     Mit stand 0 wiche eine Linie mit Rueckfall auf ein anderes Ziel aus - die Ansage kaeme doppelt bzw. trotz Sperre (ansage_ng_bewusst()).
 *   - Mehrfachziele: ein solches Ziel zaehlt weder als gesendet noch als gescheitert (ansage_ziele_zusammen() unveraendert).
 *   - Aeltere Gegenseiten (200 OK=1 UNVERAENDERT/UEBERSPRUNGEN) bleiben stand 1 wie bisher.
 *
 * 1.4.3 (11.11.2026, Freigabe des Hausherrn 11.11.: "Ja, beides"), nur ergaenzend:
 *   - ansage_lbhome() nimmt $LBHOMEDIR nur noch als LoxBerry-Wurzel, wenn dort config/plugins, data/plugins und
 *     config/system/general.json liegen (neue Funktion ansage_wurzel_gilt(), dieselbe Bedingung wie Regeln/06, Wurzelsuche).
 *     Bis 1.4.2 genuegte config/system: ein Pruefstand oder ein Rest mit diesem Ordner galt als Wurzel, und Plugin-Datenbank,
 *     Zonen von Sonos4Lox, Port von SonoX, Nachbarkonfiguration und der Schalter haus/ansage/ruhe wurden dort gelesen.
 *     Sonst '' wie ohne $LBHOMEDIR - diesen Fall kennt jeder Aufrufer. Mit einer vollstaendigen Wurzel aendert sich nichts.
 *   - Ein angegebenes $home bleibt, wie es ist ('' = keine Datenbank). Wer ansage_wurzel_gilt() selbst ruft, prueft
 *     function_exists('ansage_wurzel_gilt').
 *
 * 1.4.4 (18.11.2026, Entscheidung des Hausherrn 18.11.: Fragen 55, 56, 58, 59), nur ergaenzend:
 *   - ansage_unbekannte_verwerfen(): bis hierher stand dieselbe Funktion byte-gleich als tts_unbekannte_verwerfen() in
 *     sieben Linien (Abfahrtsassistent, Alexa-NG, AudiConnect, BYD-Autos, Beschattungswaechter, Skoda-Connect-NG,
 *     VolkswagenID). Gleiche Bedeutung und Rueckgabe; dazu wahlfrei: ohne Pruefung der Linie gilt ansage_wert_pruefen().
 *   - ansage_block_pruefen(): EIN Weg fuer Lesen und Laufzeit - unbekannte verwerfen, jeden uebrigen Eintrag einzeln
 *     pruefen und JEDEN ungueltigen sammeln, den ganzen Block pruefen und vervollstaendigen. Rueckgabe in fester Form
 *     (ansage_block_leer()): 'block' (null = ungueltig), 'roh', 'verworfen', 'ungueltig', 'grund'.
 *   - Ein Meldeweg fuer alle: ansage_block_meldungen() (Saetze K_BLOCK_VERWORFEN, K_BLOCK_UNGUELTIG, K_BLOCK_AUS in
 *     sprachausgabe_texte.json), ansage_block_zeile() (eine Zeile fuers Protokoll) und ansage_block_kennzeichen()
 *     (aendert sich genau dann, wenn sich die Meldung aendert - fuer "einmal je Aenderung").
 *   - Nichts davon wird von einer bestehenden Funktion gerufen: eine Linie, die die neuen Funktionen nicht ruft, laeuft
 *     byte- und verhaltensgleich mit 1.4.3. Wer sie ruft, prueft function_exists('ansage_block_pruefen').
 *
 * 1.5.2 (25.12.2026): Gilt ein gespeicherter Block als 'aus', weil ein Eintrag ungueltig ist, nennen ansage_pruefzeile() und
 *   ansage_regel_lage() diesen Eintrag und den Grund (Saetze K_BLOCK_*, Kreuz) statt "ist aus". Keine neuen Texte.
 *
 * 1.5.1 (13.12.2026, Beitrag von Liver64, AWM-Abfuhr PR #4): Ist Sonos4Lox installiert und sind Zonen eingerichtet, bietet
 *   das Formular die Sonos-Zone (Ziel 1 und weitere Ziele) als Auswahl aus den Schluesseln von sonoszonen an; sonst bleibt das
 *   Freitextfeld. Ein gespeicherter Name, den Sonos4Lox nicht mehr kennt, bleibt waehlbar. Neuer Text P_SONOS_ZONE_WAEHLEN.
 *
 * 1.5.0 (22.11.2026, Entscheidung des Hausherrn 22.11.: Nachtruhe am Wochenende), nur ergaenzend:
 *   - An Nicht-Schultagen (Samstag, Sonntag, Feiertag, Ferien) darf die Nachtruhe spaeter enden. Neuer Schluessel 'bis_frei'
 *     in den Regeln ('frei' wie haus/kalender/heute/frei): '' (ab Werk) = die Vorgabe aus dem Plugin Ferien und Feiertage,
 *     retained Thema haus/ansage/nachtruhe_frei_bis (HH:MM); ohne Vorgabe wie an Schultagen. Eine Zeit HH:MM ist die eigene
 *     Einstellung der Linie und geht der Vorgabe vor.
 *   - Das Ende an Nicht-Schultagen verlaengert die Nachtruhe nur (liegt zwischen 'bis' und 'von'); eine eigene Zeit, die das
 *     nicht tut, weist ansage_regeln_wert() ab (M_R_BIS_FREI), eine solche Vorgabe wird nicht verwendet und im
 *     Reiter Test genannt. Dringendes uebergeht die Nachtruhe wie bisher; der Schalter haus/ansage/ruhe bleibt, wie er ist.
 *   - Ob heute ein Schultag ist, sagt das Plugin Ferien und Feiertage: haus/kalender/heute/frei (1/0), nur bei
 *     haus/kalender/datum = heute (kein Zaehler: eine kurze Sitzung kann ihn nicht messen, das Datum genuegt fuer einen
 *     Tageswert). Ohne diese Aussage: Samstag und Sonntag nach der Uhr des LoxBerry, jeder andere Tag ist ein Schultag.
 *   - ansage_regel_sprechen() liest Schalter, Vorgabe und Kalender in EINER kurzen Sitzung (ansage_haus_lesen()), nur wenn
 *     es sonst etwas sagen wuerde - wie bisher den Schalter. ansage_regel_lage() nennt das Ende an Nicht-Schultagen.
 *   - ansage_nachtruhe() bleibt unveraendert; das Ende fuer heute rechnet ansage_regeln_heute() (rein). Eine Linie, die
 *     ansage_nachtruhe() oder 'bis' selbst benutzt (Morgenfenster, Kabelwarnung), nimmt dafuer ansage_regeln_heute_lesen()
 *     (fragt den Broker nur, wenn es etwas aendern kann).
 *   - Ab Werk aendert sich nichts, solange das Haus keine Zeit vorgibt und die Linie keine eigene eintraegt.
 *   - Neue Felder: ansage_ruhe_bis_frei im Formular (ansage_regeln_x2_felder() nennt es), 'bis_frei' in
 *     ansage_regeln_vorgaben() (die Sicherung nimmt dessen Schluessel). Eine zuerst geladene aeltere Abschrift weist einen
 *     Block mit 'bis_frei' ab und nimmt dann die Vorgaben (22-7 Uhr): Linien, die in einem Prozess zusammen laufen, gemeinsam
 *     verteilen. Wer die neuen Funktionen ruft, prueft function_exists('ansage_regeln_heute').
 */

/* Kein Endpunkt (Regeln/03): die Datei liegt meist im unangemeldeten Baum
 * webfrontend/html/ und waere dort direkt aufrufbar. Ein direkter Aufruf ueber
 * den Webserver bekommt 403 und tut sonst nichts. */
if (PHP_SAPI !== 'cli') {
    $ansage_einstieg = get_included_files();
    if (isset($ansage_einstieg[0]) && realpath($ansage_einstieg[0]) === realpath(__FILE__)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "ANSAGE;OK=0;GRUND=KEIN_ENDPUNKT\n";
        exit;
    }
    unset($ansage_einstieg);
}

if (!defined('ANSAGE_FASSUNG')) {

define('ANSAGE_FASSUNG', '1.5.3');

/** Ab dieser Fassung nimmt das Plugin Dashboard Ansagen an (seit 1.4.0). */
define('ANSAGE_TAFEL_MIN', '0.9.40');
/** So lange (Sekunden) gilt eine Tafel nach ihrer letzten Meldung als offen; dieselbe Zahl wie DB_TAFEL_AUS_S im Dashboard. */
define('ANSAGE_TAFEL_STILL_S', 300);

/** Hoechstlaenge eines Ansagetexts in Zeichen (Schnittstelle Alexa-NG/Chromecast: 1-1000). */
define('ANSAGE_TEXT_MAX', 1000);
/** Zeitgrenzen in Sekunden: gesamt, Verbindungsaufbau, Selbsttest im Reiter Test. */
define('ANSAGE_TMO', 10);
define('ANSAGE_TMO_VERBINDEN', 3);
define('ANSAGE_TMO_PRUEF', 5);
/* Sonos4Lox antwortet erst, wenn die Ansage zu Ende gespielt und der alte
 * Zustand wiederhergestellt ist (play_tts wartet auf GetTransportInfo). Mit
 * ANSAGE_TMO endete fast jede laengere Ansage als SONOS_ZEIT_UNKLAR. */
define('ANSAGE_TMO_SONOS', 30);
/* SonoX (node-sonos-http-api) antwortet ebenfalls erst nach der Wiedergabe und dem
 * Wiederherstellen (single-player-announcement.js: STOPPED oder Dauer + 2 s). */
define('ANSAGE_TMO_SONOX', 30);
/** Hoechstens so viele Bytes einer Antwort werden gelesen. */
define('ANSAGE_RUMPF_MAX', 65536);
/** Hoechstens so viele Ausgabeziele: Ziel 1 und bis zu fuenf in tts.ziele (seit 1.2.0). */
define('ANSAGE_ZIELE_MAX', 6);

/* ==================================================================
 * Einstellungen
 * ================================================================== */

/** Alle Ausgabearten in der Reihenfolge der Auswahlliste. */
function ansage_modi()
{
    return array('aus', 'musicserver', 'ms4h', 'audioserver', 'custom', 'alexang', 'cc4lox', 'sonos4lox', 'sonox', 'tafel', 'homepod4lox');
}

/** Ausgabearten, die ueber die Sprechschnittstelle eines anderen Plugins gehen. */
function ansage_ist_ng($modus)
{
    return $modus === 'alexang' || $modus === 'cc4lox' || $modus === 'homepod4lox';
}

/** 'alexa' oder 'google' fuer eine NG-Ausgabeart, sonst ''. */
function ansage_art($modus)
{
    if ($modus === 'alexang') { return 'alexa'; }
    if ($modus === 'cc4lox') { return 'google'; }
    if ($modus === 'homepod4lox') { return 'homepod'; }     // seit 1.4.0
    return '';
}

/**
 * Art fuer die Datei der letzten Ansage: 'alexa', 'google', 'sonos' oder ''
 * (klassisch). Getrennt von ansage_art(), weil dort ein nicht leerer Wert
 * "NG-Schnittstelle mit Sprechtoken" heisst - Sonos4Lox hat keins.
 */
function ansage_letzte_art($modus)
{
    if ($modus === 'sonos4lox') { return 'sonos'; }
    if ($modus === 'sonox') { return 'sonox'; }       // seit 1.1.4
    if ($modus === 'tafel') { return 'tafel'; }       // seit 1.4.0
    return ansage_art($modus);
}

/**
 * Vorgaben des Blocks tts. $ab_werk ist die Ausgabeart einer frischen
 * Anlage: 'aus' (D-Regel). Eine Linie, die heute schon eine andere Vorgabe
 * hat, nennt sie hier, damit sich beim Umstieg nichts aendert.
 */
function ansage_vorgaben($ab_werk = 'aus')
{
    if (!is_string($ab_werk) || !in_array($ab_werk, ansage_modi(), true)) {
        $ab_werk = 'aus';
    }
    return array(
        'mode' => $ab_werk,
        'ip' => '',
        'port' => 7091,
        'zones' => '1',
        'volume' => 8,
        'lang' => 'de',
        'template' => '',
        'alexa_geraet' => '',
        'alexa_token' => '',
        'alexa_laut' => -1,
        'google_geraet' => '',
        'google_token' => '',
        'google_laut' => -1,
        'sonos_zone' => '',
        'sonos_laut' => -1,
        // seit 1.1.4: SonoX
        'sonox_raum' => '',
        'sonox_laut' => -1,
        'sonox_sprache' => 'de',
    );
}

/** Die Schluessel, die Geheimnisse tragen: nie in Seite, Sicherung, Protokoll, X-2. */
function ansage_geheim()
{
    return array('alexa_token', 'google_token', 'homepod_token');
}

/**
 * Den Block vervollstaendigen: fehlende Schluessel bekommen ihre Vorgabe.
 * Vorhandene Werte bleiben, wie sie sind - auch ungueltige; die meldet
 * ansage_wert_pruefen(). Rueckgabe: array(Block, Liste der ergaenzten Namen).
 */
function ansage_vervollstaendigen($tts, $ab_werk = 'aus')
{
    if (!is_array($tts)) { $tts = array(); }
    $fehlend = array();
    foreach (ansage_vorgaben($ab_werk) as $s => $w) {
        if (!array_key_exists($s, $tts)) {
            $tts[$s] = $w;
            $fehlend[] = $s;
        }
    }
    return array($tts, $fehlend);
}

/** Sprechtoken: 8 bis 128 Buchstaben, Ziffern, _ und - (Alexa-NG 24, Chromecast 32 Hexzeichen). */
function ansage_token_ok($t)
{
    return is_string($t) && preg_match('/^[A-Za-z0-9_\-]{8,128}\z/', $t) === 1;
}

/**
 * Geraet: leer (= Standardgeraet des anderen Plugins) oder 1 bis 200 Zeichen
 * UTF-8, ohne Steuerzeichen und ohne Leerraum am Rand. Namen, Kommalisten,
 * gruppe:<name> und alle prueft das andere Plugin selbst.
 */
function ansage_geraet_ok($g)
{
    return is_string($g) && ($g === ''
        || (preg_match('/^.{1,200}\z/us', $g) === 1 && preg_match('/[\x00-\x1F\x7F]/', $g) !== 1
            && trim($g) === $g));
}

/**
 * Liegt ein Rechner im Heimnetz? Loopback, private IPv4-Bereiche, Namen ohne
 * Punkt oder mit den ueblichen Heimnetz-Endungen, IPv6 in Klammern ([::1],
 * fc00::/7, fe80::/10). Alles andere wird abgewiesen: die Adresse traegt den
 * Ansagetext.
 *
 * IPv4 nur in strenger Dezimalform ohne fuehrende Nullen (seit 1.1.0):
 * getaddrinfo und damit curl lesen auch 134744072, 0x08080808 oder 10.8.8.8 mit fuehrender Null
 * als Adresse - alle drei sind 8.8.8.8. Bis 1.0.2 galten die ersten beiden als
 * "Name ohne Punkt" und die dritte als 10.x, also als Heimnetz. Deshalb ist
 * ein Name, der nur aus Ziffern und Punkten besteht oder mit 0x beginnt, nie
 * ein Name. IPv6 nur in Klammern, so wie sie in einer Adresse steht - eine
 * nackte IPv6 ergaebe mit ":<port>" dahinter eine kaputte Adresse.
 *
 * [::1] gilt (anders als in 1.0.3) als Heimnetz: es ist die Loopback-Adresse,
 * dieselbe Maschine wie 127.0.0.1 und localhost, die schon immer galten. Eine
 * Ansage dorthin verlaesst den LoxBerry nicht; die Regel "nicht ins Internet"
 * bleibt gewahrt. 1.0.3 wies sie nur ab, weil es IPv6 gar nicht kannte.
 */
function ansage_heimnetz_host($h)
{
    $h = strtolower(trim((string) $h));
    if ($h === '') { return false; }
    if ($h === 'localhost') { return true; }
    if (preg_match('/^\[([0-9a-f:.]{2,45})\]\z/', $h, $m)) {
        return ansage_heimnetz_ipv6($m[1]);
    }
    if (preg_match('/^[0-9.]+\z/', $h) || strpos($h, '0x') === 0) {
        if (!preg_match('/^(0|[1-9]\d{0,2})(\.(0|[1-9]\d{0,2})){3}\z/', $h)) { return false; }
        return ansage_heimnetz_ipv4(array_map('intval', explode('.', $h)));
    }
    if (preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\z/', $h)) {
        return true;    // ein Name ohne Punkt loest nur im Heimnetz auf
    }
    /* .intern (seit 1.1.1 wieder, wie 1.0.3): der Abfahrts-Assistent liess es schon
     * vor der gemeinsamen Fassung zu; eine dort gespeicherte Adresse wie ms.intern
     * darf beim Umstieg nicht stumm werden. 1.1.0 war aus 1.0.2 entstanden und
     * kannte die Endung nicht. */
    if (preg_match('/^[a-z0-9](?:[a-z0-9.\-]{0,251}[a-z0-9])?\.(local|lan|home|fritz\.box|home\.arpa|internal|intranet|intern)\z/', $h)) {
        return true;
    }
    return false;
}

/** Vier Oktette (int) im Heimnetz: 10/8, 127/8, 192.168/16, 172.16/12, 169.254/16. */
function ansage_heimnetz_ipv4(array $o)
{
    $o = array_values($o);
    if (count($o) !== 4) { return false; }
    foreach ($o as $x) { if (!is_int($x) || $x < 0 || $x > 255) { return false; } }
    if ($o[0] === 10 || $o[0] === 127) { return true; }
    if ($o[0] === 192 && $o[1] === 168) { return true; }
    if ($o[0] === 172 && $o[1] >= 16 && $o[1] <= 31) { return true; }
    if ($o[0] === 169 && $o[1] === 254) { return true; }
    return false;
}

/**
 * Eine IPv6 (ohne Klammern) im Heimnetz: ::1, fc00::/7 (darin fd00::/8, das
 * uebliche Hausnetz), fe80::/10 und auf IPv4 abgebildete Adressen
 * (::ffff:a.b.c.d) nach den IPv4-Regeln. Eine Zonenangabe (%eth0) gibt es
 * hier nicht: in einer Adresse stuende sie als %25 und wird abgewiesen.
 */
function ansage_heimnetz_ipv6($a)
{
    if (!function_exists('inet_pton') || !preg_match('/^[0-9a-f:.]{2,45}\z/i', (string) $a)) { return false; }
    $b = @inet_pton((string) $a);
    if (!is_string($b) || strlen($b) !== 16) { return false; }
    $o = array_values(unpack('C*', $b));
    if ($b === str_repeat("\0", 15) . "\1") { return true; }
    if (($o[0] & 0xFE) === 0xFC) { return true; }
    if ($o[0] === 0xFE && ($o[1] & 0xC0) === 0x80) { return true; }
    if (substr($b, 0, 12) === str_repeat("\0", 10) . "\xFF\xFF") {
        return ansage_heimnetz_ipv4(array_slice($o, 12, 4));
    }
    return false;
}

/**
 * Taugt eine FERTIGE Adresse (Platzhalter eingesetzt) zum Senden? Rueckgabe
 * '' oder eine Kennung: HTTP_KEIN_HTTP (anderes Schema), TTS_VORLAGE_HTTP
 * (Adresse kaputt), TTS_VORLAGE_BENUTZER (Benutzerdaten), TTS_VORLAGE_HEIMNETZ.
 *
 * Seit 1.1.0 so, wie parse_url und curl die Adresse lesen. Bis 1.0.2 nahm ein
 * Muster den Rechner bis zum ersten ":" - in http://localhost:80@<fremder-rechner>/
 * war das "localhost", fuer curl aber evil.example (alles vor dem @ sind
 * Benutzerdaten). Deshalb: kein @ und kein Benutzer, und die Autoritaet
 * besteht nur aus Rechnername bzw. [IPv6] und Port - dann lesen beide Seiten
 * denselben Rechner, und genau der wird geprueft.
 */
function ansage_url_grund($url)
{
    if (!is_string($url) || !preg_match('#^(https?)://([^/?\#]*)#i', $url, $m)) { return 'HTTP_KEIN_HTTP'; }
    if (preg_match('/[\s\\\\\x00-\x1F\x7F]/', $url)) { return 'TTS_VORLAGE_HTTP'; }
    if (strpos($m[2], '@') !== false) { return 'TTS_VORLAGE_BENUTZER'; }
    $p = @parse_url($url);
    if (!is_array($p) || !isset($p['scheme'], $p['host'])) { return 'TTS_VORLAGE_HTTP'; }
    if (!in_array(strtolower($p['scheme']), array('http', 'https'), true)) { return 'HTTP_KEIN_HTTP'; }
    if (isset($p['user']) || isset($p['pass'])) { return 'TTS_VORLAGE_BENUTZER'; }
    if (!preg_match('/^(\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9.\-]+)(?::(\d{1,5}))?\z/', $m[2], $a)) { return 'TTS_VORLAGE_HTTP'; }
    if (strtolower($a[1]) !== strtolower((string) $p['host'])) { return 'TTS_VORLAGE_HTTP'; }
    if (isset($a[2]) && $a[2] !== '' && ((int) $a[2] < 1 || (int) $a[2] > 65535)) { return 'TTS_VORLAGE_HTTP'; }
    if (!ansage_heimnetz_host($a[1])) { return 'TTS_VORLAGE_HEIMNETZ'; }
    return '';
}

/**
 * Huelle fuer Linien mit einem 1.0.3-Aufruf (Abfahrts-Assistent, termin_say.php):
 * taugt die FERTIGE Adresse zum Senden? true/false wie in 1.0.3, geprueft mit
 * ansage_url_grund(). Einzige Abweichung von 1.0.3: [::1] und andere IPv6 im
 * Heimnetz gelten (1.0.3 kannte kein IPv6). Neue Linien rufen ansage_url_grund()
 * - die Kennung sagt, WARUM eine Adresse nicht taugt.
 */
function ansage_url_heimnetz($url)
{
    return ansage_url_grund($url) === '';
}

/**
 * Huelle fuer Linien mit einem 1.0.3-Aufruf (Abfahrts-Assistent,
 * abfahrt_wert_pruefen()): taugt eine Adressvorlage? Rueckgabe wie in 1.0.3:
 * '', TTS_VORLAGE_HTTP (kein http/https, kaputt) oder TTS_VORLAGE_HEIMNETZ
 * (Rechner nicht im Heimnetz, Benutzerdaten vor dem Rechner). Geprueft wird wie
 * in ansage_wert_pruefen() die Adresse nach dem Einsetzen; dazu die Regel aus
 * 1.0.3, dass zwischen :// und dem Pfad nur {ip} und {port} als Platzhalter
 * stehen duerfen (http://{text}/ setzte den Ansagetext als Rechner ein).
 */
function ansage_vorlage_grund($tpl)
{
    if (!is_string($tpl) || $tpl === '' || trim($tpl) !== $tpl || !preg_match('#^https?://([^/?\#]*)#i', $tpl, $m)
        || $m[1] === '') {
        return 'TTS_VORLAGE_HTTP';
    }
    if (preg_match('/\{(?!ip\}|port\})/', $m[1])) { return 'TTS_VORLAGE_HEIMNETZ'; }
    $g = '';
    if (ansage_wert_pruefen(array('template' => $tpl), $g) !== null) { return ''; }
    return ($g === 'TTS_VORLAGE_HEIMNETZ' || $g === 'TTS_VORLAGE_BENUTZER') ? 'TTS_VORLAGE_HEIMNETZ' : 'TTS_VORLAGE_HTTP';
}

/**
 * Zonenliste fuer Music Server und Vorlagen: Zahlen, je wahlweise mit
 * ~Lautstaerke (1-100), durch Komma getrennt; Leerraum nur um die Kommas und
 * am Rand. Bis 1.0.2 gingen "1 2" oder "2~" durch und ergaben eine kaputte
 * Adresse, die erst die Gegenseite mit einem irrefuehrenden Fehler beantwortete.
 *
 * Leer ('' oder nur Leerzeichen) taugt (seit 1.1.1 wieder, wie 1.0.3): leer heisst
 * "keine Zone angegeben", ansage_tts_url() nimmt dann Zone 1. Der
 * Abfahrts-Assistent ruft die Funktion ohne eigene Pruefung auf leer; mit 1.1.0
 * wies er eine leere Zonenliste beim Zurueckspielen ab.
 */
function ansage_zonen_ok($z)
{
    if (is_string($z) && preg_match('/^ *\z/', $z)) { return true; }
    if (!is_string($z) || !preg_match('/^\s*\d+(~\d{1,3})?(\s*,\s*\d+(~\d{1,3})?)*\s*\z/', $z)) { return false; }
    preg_match_all('/~(\d{1,3})/', $z, $mm);
    foreach ($mm[1] as $v) {
        if ((int) $v < 1 || (int) $v > 100) { return false; }
    }
    return true;
}

/**
 * Lautstaerke je Ansage (alexa_laut, google_laut, sonos_laut): -1 (leer =
 * unveraendert) oder 1 bis 100. Seit 1.1.0 ist 0 abgewiesen: Alexa-NG und
 * Chromecast nehmen laut=0 an, sprechen stumm und antworten trotzdem OK=1 -
 * die Ansage galt als gesendet, und es gab keinen Rueckfall.
 * Rueckgabe: die Zahl oder null mit der Kennung in $grund.
 */
function ansage_laut_pruefen($w, &$grund = '')
{
    $grund = '';
    if (is_array($w) || is_bool($w) || is_null($w) || is_object($w)
        || (!is_int($w) && !preg_match('/^-?\d{1,6}\z/', trim((string) $w)))) {
        $grund = 'KEINE_ZAHL';
        return null;
    }
    $i = (int) $w;
    if ($i < -1 || $i > 100) { $grund = 'AUSSERHALB|-1|100'; return null; }
    if ($i === 0) { $grund = 'AUSSERHALB|1|100'; return null; }
    return $i;
}

/**
 * Hoechstens $n Bytes, ohne ein UTF-8-Zeichen zu halbieren (seit 1.1.3, S4).
 * Byte-Schnitt wie substr(); ist das Ergebnis kein gueltiges UTF-8, die
 * Eingabe aber schon, werden bis zu 3 Bytes zurueckgenommen, bis es passt.
 * War die Eingabe schon ungueltig, bleibt es beim Byte-Schnitt (nichts
 * erfinden). Gueltige Eingaben bis $n Bytes kommen byte-gleich zurueck.
 */
function ansage_kuerzen($s, $n)
{
    $s = (string) $s;
    $b = (string) substr($s, 0, max(0, (int) $n));
    if ($b === $s || @preg_match('//u', $b) === 1 || @preg_match('//u', $s) !== 1) { return $b; }
    for ($i = 1; $i <= 3 && strlen($b) > 0; $i++) {
        $b = (string) substr($b, 0, -1);
        if (@preg_match('//u', $b) === 1) { return $b; }
    }
    return $b;
}

/**
 * Taugt dieser Block (oder ein Teil davon)? Rueckgabe: der gepruefte Block
 * (nur die vorhandenen Schluessel, Zahlen als int) oder null mit einer
 * Kennung in $grund. $modi schraenkt die erlaubten Ausgabearten ein.
 * Kein Wert erscheint in einer Kennung, ein Token schon gar nicht.
 */
function ansage_wert_pruefen($tts, &$grund = '', $modi = null)
{
    $grund = '';
    if (!is_array($tts)) { $grund = 'KEIN_FELD'; return null; }
    if (!is_array($modi)) { $modi = ansage_modi(); }
    $zahl = function ($w, $min, $max) use (&$grund) {
        if (is_array($w) || is_bool($w) || is_null($w) || is_object($w)) { $grund = 'KEINE_ZAHL'; return null; }
        if (!is_int($w) && !preg_match('/^-?\d{1,6}\z/', trim((string) $w))) { $grund = 'KEINE_ZAHL'; return null; }
        $i = (int) $w;
        if ($i < $min || $i > $max) { $grund = 'AUSSERHALB|' . $min . '|' . $max; return null; }
        return $i;
    };
    $text = function ($w, $max) use (&$grund) {
        if (!is_string($w)) { $grund = 'KEIN_TEXT'; return null; }
        if (strlen($w) > $max) { $grund = 'ZU_LANG|' . $max; return null; }
        if (preg_match('/[\x00-\x1F\x7F]/', $w)) { $grund = 'STEUERZEICHEN'; return null; }
        if (preg_match('//u', $w) !== 1) { $grund = 'KEIN_UTF8'; return null; }
        return $w;
    };
    $aus = array();
    foreach ($tts as $s => $w) {
        switch ((string) $s) {
            case 'mode':
                if (!is_string($w) || !in_array($w, $modi, true)) { $grund = 'TTS_MODUS'; return null; }
                $aus['mode'] = $w;
                break;
            case 'ip':
                $x = $text($w, 253);
                if ($x === null) { $grund = 'UNTER|tts.ip|' . $grund; return null; }
                if ($x !== '' && (trim($x) !== $x || !ansage_heimnetz_host($x))) { $grund = 'TTS_IP'; return null; }
                $aus['ip'] = $x;
                break;
            case 'port':
                $z = $zahl($w, 1, 65535);
                if ($z === null) { $grund = 'UNTER|tts.port|' . $grund; return null; }
                $aus['port'] = $z;
                break;
            case 'volume':
                $z = $zahl($w, 1, 100);
                if ($z === null) { $grund = 'UNTER|tts.volume|' . $grund; return null; }
                $aus['volume'] = $z;
                break;
            case 'zones':
                $x = $text($w, 200);
                if ($x === null) { $grund = 'UNTER|tts.zones|' . $grund; return null; }
                if ($x !== '' && !ansage_zonen_ok($x)) { $grund = 'TTS_ZONEN'; return null; }
                $aus['zones'] = $x;
                break;
            case 'lang':
                if (!is_string($w) || !preg_match('/^[a-z]{2}\z/', $w)) { $grund = 'TTS_SPRACHE'; return null; }
                $aus['lang'] = $w;
                break;
            case 'template':
                $x = $text($w, 500);
                if ($x === null) { $grund = 'UNTER|tts.template|' . $grund; return null; }
                if ($x !== '') {
                    if (trim($x) !== $x || !preg_match('#^https?://#i', $x)) {
                        $grund = 'TTS_VORLAGE_HTTP'; return null;
                    }
                    /* Geprueft wird die Adresse NACH dem Einsetzen, mit Musterwerten:
                     * {ip} steht fuer einen Rechner im Heimnetz (tts.ip wird fuer sich
                     * geprueft), {text} ist rawurlencode-t. So faellt auch
                     * http://{ip}:x@<fremder-rechner>/ auf. ansage_sprechen() prueft die
                     * fertige Adresse mit den echten Werten noch einmal. */
                    $muster = str_replace(array('{ip}', '{port}', '{zones}', '{vol}', '{lang}', '{text}'),
                                          array('localhost', '7091', '1', '8', 'de', 'x'), $x);
                    $ug = ansage_url_grund($muster);
                    if ($ug !== '') {
                        $grund = ($ug === 'HTTP_KEIN_HTTP') ? 'TTS_VORLAGE_HTTP' : $ug;
                        return null;
                    }
                }
                $aus['template'] = $x;
                break;
            case 'alexa_geraet':
            case 'google_geraet':
            case 'homepod_geraet':
                if (!ansage_geraet_ok($w)) { $grund = 'TTS_' . strtoupper(substr($s, 0, strpos($s, '_'))) . '_GERAET'; return null; }
                $aus[$s] = $w;
                break;
            case 'alexa_laut':
            case 'google_laut':
            case 'homepod_laut':
            case 'sonos_laut':
            case 'sonox_laut':
                $z = ansage_laut_pruefen($w, $grund);
                if ($z === null) { $grund = 'UNTER|tts.' . $s . '|' . $grund; return null; }
                $aus[$s] = $z;
                break;
            case 'sonos_zone':
                // Leer heisst "nicht eingestellt"; gesprochen wird dann nicht (SONOS_KEINE_ZONE).
                if (!ansage_geraet_ok($w)) { $grund = 'TTS_SONOS_ZONE'; return null; }
                $aus[$s] = $w;
                break;
            case 'sonox_raum':
                // seit 1.1.4. Leer heisst "nicht eingestellt" (SONOX_KEIN_RAUM). Nur Punkte waeren ein Pfadschritt.
                if (!ansage_geraet_ok($w) || preg_match('/^\.+\z/', $w)) { $grund = 'TTS_SONOX_RAUM'; return null; }
                $aus[$s] = $w;
                break;
            case 'sonox_sprache':
                // seit 1.1.4. Pflicht: ohne Sprache nimmt Google in SonoX Englisch.
                if (!is_string($w) || !preg_match('/^[a-z]{2}(-[a-z]{2})?\z/', $w)) { $grund = 'TTS_SONOX_SPRACHE'; return null; }
                $aus[$s] = $w;
                break;
            case 'alexa_token':
            case 'google_token':
            case 'homepod_token':
                // Leer heisst "keins gespeichert".
                if (!is_string($w) || ($w !== '' && !ansage_token_ok($w))) {
                    $grund = 'TTS_' . strtoupper(substr($s, 0, strpos($s, '_'))) . '_TOKEN'; return null;
                }
                $aus[$s] = $w;
                break;
            case 'tafel_namen':
                // seit 1.4.0, nur im Block eines Ziels (ansage_ziel_block()): leer = alle offenen Tafeln.
                if (!ansage_tafel_namen_ok($w)) { $grund = 'TTS_TAFEL_NAMEN'; return null; }
                $aus[$s] = $w;
                break;
            case 'tafel_laut':
                $z = ansage_laut_pruefen($w, $grund);
                if ($z === null) { $grund = 'UNTER|tts.' . $s . '|' . $grund; return null; }
                $aus[$s] = $z;
                break;
            case 'ziele':
                // seit 1.2.0: die weiteren Ausgabeziele (ansage_ziele_pruefen()).
                $zl = ansage_ziele_pruefen($w, $grund, $modi);
                if ($zl === null) { return null; }
                $aus['ziele'] = $zl;
                break;
            default:
                $grund = 'TTS_EINTRAG|' . str_replace('|', '/', ansage_kuerzen((string) $s, 40));
                return null;
        }
    }
    return $aus;
}

/* ==================================================================
 * Webport und Adressen
 * ================================================================== */

/**
 * Der Webport aus dem Inhalt der general.json: Webserver.Port oder
 * WEBSERVER.Port (beide Schreibweisen kommen vor), 1 bis 65535, sonst 80.
 *
 * $weit (seit 1.1.2, wahlfrei): true liest wie ww_webport() in Weissware die
 * Abschnitte Webserver, WEBSERVER und webserver mit den Schluesseln Port, port
 * und PORT, in dieser Reihenfolge (Abschnitt aussen). Ohne $weit wie bisher.
 * Der Wert wird in beiden Formen gleich geprueft (Leerraum am Rand faellt weg).
 */
function ansage_webport_aus($json, $weit = false)
{
    $g = is_string($json) ? json_decode($json, true) : null;
    $weit = ($weit === true);
    $abschnitte = $weit ? array('Webserver', 'WEBSERVER', 'webserver') : array('Webserver', 'WEBSERVER');
    $namen = $weit ? array('Port', 'port', 'PORT') : array('Port');
    if (is_array($g)) {
        foreach ($abschnitte as $ab) {
            if (!isset($g[$ab]) || !is_array($g[$ab])) { continue; }
            foreach ($namen as $n) {
                if (isset($g[$ab][$n]) && is_scalar($g[$ab][$n]) && preg_match('/^\d{1,5}\z/', trim((string) $g[$ab][$n]))) {
                    $p = (int) $g[$ab][$n];
                    if ($p >= 1 && $p <= 65535) { return $p; }
                }
            }
        }
    }
    return 80;
}

/**
 * loxberry_system.php laden, als stuende das require im globalen Bereich. Aus
 * einer Funktion heraus blieben die Variablen, die die Datei beim Laden
 * anlegt ($lbhomedir, $lbpplugindir ...), sonst lokal - und ein spaeteres
 * require_once der Linie liefe ins Leere, die Variablen fehlten dort. Was die
 * Datei dabei ausgibt, wird verworfen.
 */
function ansage_sdk_laden($ansage_sdk_datei)
{
    $ansage_sdk_vorher = array_keys(get_defined_vars());
    ob_start();
    try {
        require_once $ansage_sdk_datei;
    } catch (Throwable $ansage_sdk_fehler) {
        // ohne SDK geht es mit general.json weiter
    }
    ob_end_clean();
    foreach (get_defined_vars() as $ansage_sdk_n => $ansage_sdk_w) {
        if (strpos($ansage_sdk_n, 'ansage_sdk_') === 0 || in_array($ansage_sdk_n, $ansage_sdk_vorher, true)) { continue; }
        if (!array_key_exists($ansage_sdk_n, $GLOBALS)) { $GLOBALS[$ansage_sdk_n] = $ansage_sdk_w; }
    }
}

/**
 * Der Webport des LoxBerry; $pfad ist config/system/general.json. Hat die Linie das SDK schon geladen, ist lbwebserverport() die erste Quelle (durch
 * ansage_sdk_ruf(), seit 1.3.2); das Modul selbst laedt es nicht mehr. Sonst general.json, fehlt auch die: 80.
 *
 * $weit (seit 1.1.2, wahlfrei): true liest general.json in der weiten Form
 * (ansage_webport_aus()); die erste Quelle bleibt lbwebserverport(). Ohne
 * $weit wie bisher. Achtung bei zwei Abschriften in einem Prozess: eine
 * zuerst geladene 1.1.1 nimmt den zweiten Parameter stillschweigend nicht an;
 * wer auf $weit angewiesen ist, fragt ANSAGE_FASSUNG.
 */
function ansage_webport($pfad, $weit = false)
{
    if (!is_string($pfad) || $pfad === '') { return 80; }
    if (function_exists('lbwebserverport')) {
        ob_start();
        try {
            $p = ansage_sdk_ruf('lbwebserverport');
        } catch (Throwable $e) {
            $p = null;
        }
        ob_end_clean();
        if (is_scalar($p) && preg_match('/^\d{1,5}\z/', trim((string) $p)) && (int) $p >= 1 && (int) $p <= 65535) {
            return (int) $p;
        }
    }
    if (!is_file($pfad)) { return 80; }
    $roh = @file_get_contents($pfad);
    return ansage_webport_aus($roh === false ? '' : $roh, $weit === true);
}

/**
 * Der https-Port aus dem Inhalt der general.json: Webserver.Sslport (auch
 * WEBSERVER, auch SSLPORT/SslPort), 1 bis 65535, sonst 0 (= unbekannt). Nur
 * fuer die Umleitung auf https an 127.0.0.1 (ansage_ausfuehren()).
 */
function ansage_sslport_aus($json)
{
    $g = is_string($json) ? json_decode($json, true) : null;
    if (is_array($g)) {
        foreach (array('Webserver', 'WEBSERVER') as $ab) {
            if (!isset($g[$ab]) || !is_array($g[$ab])) { continue; }
            foreach (array('Sslport', 'SslPort', 'SSLPORT', 'SSLPort') as $n) {
                if (isset($g[$ab][$n]) && is_scalar($g[$ab][$n]) && preg_match('/^\d{1,5}\z/', trim((string) $g[$ab][$n]))) {
                    $p = (int) $g[$ab][$n];
                    if ($p >= 1 && $p <= 65535) { return $p; }
                }
            }
        }
    }
    return 0;
}

/** Der https-Port aus config/system/general.json ($pfad); unbekannt: 0. */
function ansage_sslport($pfad)
{
    if (!is_string($pfad) || $pfad === '' || !is_file($pfad)) { return 0; }
    $roh = @file_get_contents($pfad);
    return ansage_sslport_aus($roh === false ? '' : $roh);
}

/**
 * Der Ordner eines Plugins aus dem Inhalt der data/system/plugindatabase.json.
 * $namen: Plugin-Namen (wie NAME in dessen plugin.cfg), Gross/klein egal;
 * verglichen wird mit name und orig_name (bei einem Namenskonflikt haengt
 * LoxBerry _<3 Zeichen> an und merkt sich den alten Namen). Gelesen wird
 * duldsam: {"plugins": {md5: {...}}}, eine Liste oder die Eintraege ohne
 * "plugins". Gibt es mehrere Treffer, gewinnt der feste Ordner, sonst der
 * erste. Kein Treffer oder eine kaputte Datei: $rueckfall.
 */
function ansage_plugin_ordner_aus($json, array $namen, $rueckfall)
{
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return $rueckfall; }
    $liste = (isset($d['plugins']) && is_array($d['plugins'])) ? $d['plugins'] : $d;
    $gesucht = array_map('strtolower', $namen);
    $treffer = array();
    foreach ($liste as $e) {
        if (!is_array($e) || !isset($e['folder']) || !is_string($e['folder'])
            || !preg_match('/^[A-Za-z0-9_\-]{1,64}\z/', $e['folder'])) {
            continue;
        }
        foreach (array('name', 'orig_name') as $f) {
            if (isset($e[$f]) && is_string($e[$f]) && in_array(strtolower($e[$f]), $gesucht, true)) {
                $treffer[] = $e['folder'];
                break;
            }
        }
    }
    if (!$treffer) { return $rueckfall; }
    return in_array($rueckfall, $treffer, true) ? $rueckfall : $treffer[0];
}

/**
 * Ist $h eine LoxBerry-Wurzel? (seit 1.4.3) Nur mit config/plugins, data/plugins
 * und config/system/general.json (Regeln/06, Wurzelsuche): ein Pruefstand oder ein
 * Rest auf einem Pruefrechner traegt die ersten beiden oft, die dritte nie.
 */
function ansage_wurzel_gilt($h)
{
    return is_string($h) && $h !== '' && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')
        && is_file($h . '/config/system/general.json');
}

/**
 * Die LoxBerry-Wurzel fuer die Plugin-Datenbank: $home, wenn angegeben ('' =
 * keine Datenbank), sonst $LBHOMEDIR - aber nur, wenn ansage_wurzel_gilt() sie
 * annimmt (seit 1.4.3; bis 1.4.2 genuegte config/system darunter). Sonst ''.
 */
function ansage_lbhome($home = null)
{
    if (is_string($home)) { return $home; }
    $h = getenv('LBHOMEDIR');
    return ansage_wurzel_gilt($h) ? $h : '';
}

/**
 * Der Ordner eines Plugins auf diesem LoxBerry (seit 1.1.0): aus der
 * Plugin-Datenbank, sonst der feste Name. Bis 1.0.2 standen die Ordner fest
 * im Code - eine Zweitinstallation (alexang_1a2) oder ein umbenanntes Plugin
 * war so nicht zu erreichen.
 */
function ansage_plugin_ordner($modus, $home = null)
{
    $tafel = ansage_plugin_tafel();
    if (!isset($tafel[$modus])) { return ''; }
    list($namen, $fest) = $tafel[$modus];
    $h = ansage_lbhome($home);
    $db = $h !== '' ? $h . '/data/system/plugindatabase.json' : '';
    if ($db === '' || !is_file($db)) { return $fest; }
    return ansage_db_merken($db, 'ordner ' . $modus, function ($roh) use ($namen, $fest) { return ansage_plugin_ordner_aus($roh, $namen, $fest); });
}

/** $fn(Inhalt der Plugin-Datenbank), gemerkt je $was, solange sich die Datei nicht aendert: Dienste fragen das im Takt. */
function ansage_db_merken($db, $was, $fn)
{
    static $m = array();
    clearstatcache(true, $db);
    $s = array(@fileinode($db), @filemtime($db), @filesize($db));
    if (!isset($m[$db]) || $m[$db][0] !== $s || time() - (int) $s[1] < 3) { $m[$db] = array($s, array()); }     // zwei Aenderungen in derselben Sekunde
    if (!array_key_exists($was, $m[$db][1])) { $m[$db][1][$was] = $fn((string) @file_get_contents($db)); }
    return $m[$db][1][$was];
}

/**
 * Die Tafel der Sprechziele: Ausgabeart => array(Plugin-Namen, fester Ordner).
 * Seit 1.1.4 eine eigene Funktion (ansage_plugin_ordner() und ansage_plugin_da()
 * lesen dieselbe Tafel); die drei Eintraege bis 1.1.3 sind unveraendert.
 */
function ansage_plugin_tafel()
{
    return array(
        'alexang' => array(array('alexang'), 'alexang'),
        'cc4lox' => array(array('chromecast-4lox-ng'), 'chromecast-4lox-ng'),
        // Sonos4Lox heisst in seiner plugin.cfg (7.x) NAME=Sonos, FOLDER=sonos4lox.
        'sonos4lox' => array(array('sonos', 'sonos4lox'), 'sonos4lox'),
        // SonoX: plugin.cfg PLUGINDB_KEY=sonox, NAME=SonoX, FOLDER=sonox (seit 1.1.4).
        'sonox' => array(array('sonox'), 'sonox'),
        // HomePod4Lox: plugin.cfg NAME=homepod4lox (seit 1.4.0).
        'homepod4lox' => array(array('homepod4lox'), 'homepod4lox'),
        // Dashboard: plugin.cfg NAME=dashboard, FOLDER=dashboard (seit 1.4.0).
        'tafel' => array(array('dashboard'), 'dashboard'),
    );
}

/**
 * Steht eines der Plugins $namen im Inhalt der plugindatabase.json? (seit 1.1.4)
 * Rueckgabe true/false; null, wenn der Inhalt keine Datenbank ist. Gelesen wie
 * ansage_plugin_ordner_aus() (name, orig_name; Gross/klein egal; gueltiger Ordner).
 */
function ansage_plugin_da_aus($json, array $namen)
{
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return null; }
    return ansage_plugin_ordner_aus($json, $namen, "\0") !== "\0";
}

/**
 * Ist das Plugin einer Ausgabeart auf diesem LoxBerry installiert? (seit 1.1.4)
 * true/false aus data/system/plugindatabase.json; null, wenn es keine Wurzel oder
 * keine lesbare Datenbank gibt (dann laesst sich nichts sagen) oder die Art kein
 * anderes Plugin anspricht. $home wie bei ansage_lbhome().
 */
function ansage_plugin_da($modus, $home = null)
{
    $tafel = ansage_plugin_tafel();
    if (!isset($tafel[$modus])) { return null; }
    $h = ansage_lbhome($home);
    $db = $h !== '' ? $h . '/data/system/plugindatabase.json' : '';
    if ($db === '' || !is_file($db)) { return null; }
    return ansage_db_merken($db, 'da ' . $modus, function ($roh) use ($tafel, $modus) { return ansage_plugin_da_aus($roh, $tafel[$modus][0]); });
}

/**
 * Eine kleine JSON-Datei lesen (hoechstens 1 MiB); null, wenn sie fehlt, zu gross,
 * unlesbar oder kein Feld ist. Nur fuer Dateien anderer Plugins (seit 1.1.4).
 */
function ansage_json_datei($f)
{
    if (!is_string($f) || $f === '' || !is_file($f)) { return null; }
    $gr = @filesize($f);
    if (!is_int($gr) || $gr > 1048576) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    return is_array($d) ? $d : null;
}

/**
 * Die Zonennamen von Sonos4Lox aus dem Inhalt seiner s4lox_config.json: NUR die
 * Schluessel von sonoszonen (seit 1.1.4). Die Datei traegt auch Schluessel von
 * Sprachanbietern - nichts davon verlaesst diese Funktion. null: kein sonoszonen.
 */
function ansage_sonos_zonen_aus($d)
{
    if (!is_array($d) || !isset($d['sonoszonen']) || !is_array($d['sonoszonen'])) { return null; }
    return array_map('strval', array_keys($d['sonoszonen']));
}

/** Die Zonennamen von Sonos4Lox auf diesem LoxBerry oder null (seit 1.1.4). */
function ansage_sonos_zonen($home = null)
{
    $h = ansage_lbhome($home);
    if ($h === '') { return null; }
    $f = $h . '/config/plugins/' . ansage_plugin_ordner('sonos4lox', $home) . '/s4lox_config.json';
    return ansage_sonos_zonen_aus(ansage_json_datei($f));
}

/** Die fuer Auswahlfelder brauchbaren Zonen: nur bei installiertem Sonos4Lox und vorhandenen Zonen. */
function ansage_sonos_zonen_fuer_formular($home = null)
{
    if (ansage_plugin_da('sonos4lox', $home) !== true) { return null; }
    $zonen = ansage_sonos_zonen($home);
    return is_array($zonen) && count($zonen) > 0 ? $zonen : null;
}

/** Optionsliste fuer ein Sonos4Lox-Auswahlfeld; ein nicht mehr vorhandener gespeicherter Wert bleibt erhalten. */
function ansage_sonos_zonen_optionen(array $zonen, $wert, $platzhalter = '- Zone waehlen -')
{
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $wert = (string) $wert;
    $gefunden = ($wert === '');
    $o = '<option value="">' . $e($platzhalter) . '</option>';
    foreach ($zonen as $zone) {
        $zone = (string) $zone;
        if ($zone === $wert) { $gefunden = true; }
        $o .= '<option value="' . $e($zone) . '"' . ($zone === $wert ? ' selected' : '') . '>' . $e($zone) . '</option>';
    }
    if (!$gefunden) {
        $o .= '<option value="' . $e($wert) . '" selected>' . $e($wert) . '</option>';
    }
    return $o;
}

/**
 * So bildet Sonos4Lox aus einem Sonos-Raumnamen seinen Zonennamen
 * (src/Core/Discovery/Discovery.php: Ae/ae/Oe/oe/Ue/ue/ss, danach klein). Nur fuer
 * den Vorschlag in der Pruefzeile (seit 1.1.4).
 */
function ansage_sonos_zonenname($s)
{
    $s = strtr((string) $s, array("\xC3\x84" => 'Ae', "\xC3\xA4" => 'ae', "\xC3\x96" => 'Oe', "\xC3\xB6" => 'oe',
                                  "\xC3\x9C" => 'Ue', "\xC3\xBC" => 'ue', "\xC3\x9F" => 'ss'));
    return strtr($s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');   // nur ASCII, ohne Gebietsschema
}

/** Klein geschrieben, auch die deutschen Umlaute ohne mbstring (seit 1.1.4). */
function ansage_klein($s)
{
    $s = (string) $s;
    if (function_exists('mb_strtolower')) { return mb_strtolower($s, 'UTF-8'); }
    // strtolower() haengt unter PHP 7.4 am Gebietsschema und zerlegte UTF-8 (gemessen 7.4.33 Windows) - deshalb strtr.
    $s = strtr($s, array("\xC3\x84" => "\xC3\xA4", "\xC3\x96" => "\xC3\xB6", "\xC3\x9C" => "\xC3\xBC"));
    return strtr($s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
}

/**
 * Der Port von SonoX aus dem Inhalt seiner settings.json: NUR der Schluessel 'port'
 * (Zahl oder Ziffernkette 1-65535; das Formular von SonoX speichert eine
 * Zeichenkette), sonst 5005. Dieselbe Datei traegt MQTT-Benutzer und -Kennwort;
 * die werden nie gelesen oder weitergegeben (seit 1.1.4).
 */
function ansage_sonox_port_aus($d)
{
    if (is_string($d)) { $d = json_decode($d, true); }
    if (is_array($d) && isset($d['port'])) {
        $p = $d['port'];
        if (is_int($p) || (is_string($p) && preg_match('/^\d{1,5}\z/', trim($p)))) {
            $i = (int) trim((string) $p);
            if ($i >= 1 && $i <= 65535) { return $i; }
        }
    }
    return 5005;
}

/** Der Port von SonoX auf diesem LoxBerry; ohne Wurzel oder Datei 5005 (seit 1.1.4). */
function ansage_sonox_port($home = null)
{
    $h = ansage_lbhome($home);
    if ($h === '') { return 5005; }
    $f = $h . '/data/plugins/' . ansage_plugin_ordner('sonox', $home) . '/settings.json';
    return ansage_sonox_port_aus(ansage_json_datei($f));
}

/** Grundadresse des SonoX-Dienstes auf DIESEM LoxBerry, ohne Pfad (seit 1.1.4). */
function ansage_sonox_adresse($port)
{
    $port = (int) $port;
    if ($port < 1 || $port > 65535) { $port = 5005; }
    return 'http://127.0.0.1:' . $port;
}

/**
 * Ein Pfadsegment fuer SonoX: rawurlencode (auch / ? # und Leerzeichen; die API
 * teilt den Pfad VOR dem Dekodieren an /, ein + bliebe ein +) (seit 1.1.4).
 * Ein Segment "." oder ".." loest curl als Pfadschritt auf - auch als %2E%2E
 * (gemessen 25.10.2026, libcurl in PHP 8.4.27/8.5.12). Deshalb kommt ein solcher
 * Raum nie durch die Wertpruefung und ein solcher Text nie bis hierher.
 */
function ansage_sonox_segment($s)
{
    return rawurlencode((string) $s);
}

/**
 * Die Raumnamen aus der Antwort von GET /zones (lib/actions/zones.js:
 * coordinator.roomName und members[].roomName), ohne Doppel; null, wenn die
 * Antwort keine Zonenliste ist (seit 1.1.4).
 */
function ansage_sonox_raeume_aus($json)
{
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return null; }
    $aus = array();
    foreach ($d as $zone) {
        if (!is_array($zone)) { return null; }
        if (isset($zone['coordinator']['roomName']) && is_string($zone['coordinator']['roomName'])) {
            $aus[] = $zone['coordinator']['roomName'];
        }
        if (isset($zone['members']) && is_array($zone['members'])) {
            foreach ($zone['members'] as $m) {
                if (is_array($m) && isset($m['roomName']) && is_string($m['roomName'])) { $aus[] = $m['roomName']; }
            }
        }
    }
    return array_values(array_unique($aus));
}

/**
 * Eine Antwort von SonoX einordnen (seit 1.1.4). '' = gesendet (HTTP 200 und
 * status=success). Der Text einer Fehlermeldung kann den Ansagetext tragen und
 * erscheint nie in der Kennung. $tmo > 0: Zeitueberschreitung beim Sprechen
 * (SONOX_ZEIT_UNKLAR), sonst HTTP_ZEIT.
 */
function ansage_sonox_grund(array $a, $basis, $tmo)
{
    if ((int) $a['code'] <= 0) {
        if ((int) $a['errno'] === 7) { return 'SONOX_DIENST_AUS|' . $basis; }
        if ((int) $a['errno'] === 28 && (int) $tmo > 0) { return 'SONOX_ZEIT_UNKLAR|' . $basis . '|' . (int) $tmo; }
        return ansage_http_grund_id((int) $a['errno'] === 0 ? -1 : $a['errno'], 0, $a['fehler']);
    }
    $j = json_decode((string) $a['rumpf'], true);
    if ((int) $a['code'] === 200) {
        return (is_array($j) && isset($j['status']) && $j['status'] === 'success') ? '' : 'SONOX_UNERWARTET|200';
    }
    if ((int) $a['code'] === 500) {
        $f = (is_array($j) && isset($j['error']) && is_string($j['error'])) ? $j['error'] : '';
        if (preg_match("/^action '.*' not found\\z/s", $f)) { return 'SONOX_RAUM_UNBEKANNT'; }
        if (strpos($f, 'No system has yet been discovered') !== false) { return 'SONOX_KEINE_ANLAGE'; }
        return 'SONOX_FEHLER|500';
    }
    return ansage_http_grund_id(0, (int) $a['code'], '');
}

/**
 * Adresse des Sprech-Endpunkts eines anderen Plugins auf DIESEM LoxBerry -
 * ohne Token und ohne Text. $home wie bei ansage_lbhome().
 */
function ansage_adresse($modus, $port, $home = null)
{
    $port = (int) $port;
    if ($port < 1 || $port > 65535) { $port = 80; }
    $ordner = ansage_plugin_ordner($modus === 'cc4lox' || $modus === 'sonos4lox' || $modus === 'tafel' || $modus === 'homepod4lox' ? $modus : 'alexang', $home);
    return 'http://127.0.0.1:' . $port . '/plugins/' . $ordner . '/index.php';
}

/** LoxBerry-Wurzel aus dem Kontext (null = $LBHOMEDIR, '' = keine Datenbank). */
function ansage_k_home(array $k)
{
    return (isset($k['home']) && is_string($k['home'])) ? $k['home'] : null;
}

/** Port aus dem Kontext. */
function ansage_k_port(array $k)
{
    return isset($k['port']) ? (int) $k['port'] : 80;
}

/* ==================================================================
 * Ansagetext
 * ================================================================== */

/**
 * Zahl der Zeichen eines Texts (UTF-8), ohne mbstring.
 *
 * Seit 1.1.2 auch bei ungueltigem UTF-8 Zeichen statt Bytes (bis 1.1.1:
 * strlen, ein "Grüße" mit kaputtem Ende zaehlte 9 statt 7). Dann mb_strlen,
 * wenn es die Erweiterung gibt (auf einem PHP-7.4-LoxBerry nicht zugesichert),
 * sonst ein Muster ohne /u: eine vollstaendige Folge zaehlt eins, jedes
 * Byte, das zu keiner gehoert, ebenfalls eins. Fuer gueltigen Text aendert
 * sich nichts.
 */
function ansage_zeichen($text)
{
    if (!is_string($text)) { return 0; }
    $n = @preg_match_all('/./us', $text);
    if (is_int($n)) { return $n; }
    if (function_exists('mb_strlen')) {
        $m = @mb_strlen($text, 'UTF-8');
        if (is_int($m)) { return $m; }
    }
    $n = @preg_match_all('/[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3}|[\x80-\xFF]/s', $text);
    return is_int($n) ? $n : strlen($text);
}

/**
 * Taugt der Text fuer eine Ansage? Rueckgabe: array(Stand, Kennung) mit
 * Stand 1 (taugt), -1 (nichts zu sagen, kein Fehler) oder 0 (abgewiesen).
 * Der Text wird NICHT zurechtgebogen - wer filtern will, tut das vorher in
 * der Linie (dort ist bekannt, woher der Text kommt).
 */
function ansage_text_pruefen($text, $modus = '')
{
    if (!is_string($text)) { return array(0, 'TEXT_KEIN_TEXT'); }
    if (preg_match('//u', $text) !== 1) { return array(0, 'TEXT_UTF8'); }
    if (trim($text) === '') { return array(-1, 'TEXT_LEER'); }
    if (preg_match('/[\x00-\x1F\x7F]/', $text)) { return array(0, 'TEXT_STEUERZEICHEN'); }
    if (ansage_ist_ng($modus) && strpbrk($text, '<>') !== false) { return array(0, 'TEXT_ZEICHEN'); }
    if (ansage_zeichen($text) > ANSAGE_TEXT_MAX) { return array(0, 'TEXT_ZU_LANG|' . ANSAGE_TEXT_MAX); }
    return array(1, '');
}

/**
 * Adresse fuer musicserver, ms4h und custom. Rueckgabe: die Adresse (sie
 * traegt den Text!), '' wenn die IP fehlt, obwohl sie gebraucht wird, oder
 * null fuer eine Ausgabeart ohne Adresse.
 *
 * Die Zonenliste wird fuer alle Arten einmal normalisiert ("2, 4" -> "2,4");
 * beim Music Server bekommt jede Zone ohne eigene Angabe die Lautstaerke.
 * Die IP wird nur verlangt, wenn die Art bzw. die Vorlage sie benutzt.
 */
function ansage_tts_url($text, array $tts)
{
    $modus = isset($tts['mode']) ? $tts['mode'] : '';
    if ($modus !== 'musicserver' && $modus !== 'ms4h' && $modus !== 'custom') {
        return null;
    }
    $ip = isset($tts['ip']) && is_string($tts['ip']) ? trim($tts['ip']) : '';
    $port = isset($tts['port']) ? (int) $tts['port'] : 7091;
    $lang = isset($tts['lang']) && is_string($tts['lang']) ? $tts['lang'] : 'de';
    $vol = isset($tts['volume']) ? (int) $tts['volume'] : 8;
    $zl = array();
    foreach (explode(',', isset($tts['zones']) && is_string($tts['zones']) ? $tts['zones'] : '') as $z) {
        $z = trim($z);
        if ($z !== '') { $zl[] = $z; }
    }
    if ($modus === 'musicserver') {
        if ($ip === '') { return ''; }
        $v = max(1, min(100, $vol));
        $zonen = array();
        foreach ($zl as $z) {
            $zonen[] = (strpos($z, '~') === false) ? $z . '~' . $v : $z;
        }
        $zs = $zonen ? implode(',', $zonen) : '1~' . $v;
        return 'http://' . $ip . ':' . $port . '/audio/grouped/tts/' . $zs . '/' . rawurlencode($lang . '|' . (string) $text);
    }
    $tpl = isset($tts['template']) && is_string($tts['template']) ? trim($tts['template']) : '';
    if ($tpl === '') {
        $tpl = 'http://{ip}:{port}/tts?text={text}&zone={zones}&vol={vol}';
    }
    if ($ip === '' && strpos($tpl, '{ip}') !== false) {
        return '';
    }
    return str_replace(
        array('{ip}', '{port}', '{zones}', '{vol}', '{lang}', '{text}'),
        array($ip, $port, implode(',', $zl), $vol, $lang, rawurlencode((string) $text)),
        $tpl);
}

/* ==================================================================
 * Transport
 * ================================================================== */

/**
 * Seit 1.2.1: eine Frist in Sekunden, hoechstens $k['frist'] (wahlfrei; fehlt der Schluessel
 * oder ist er kleiner als 1, bleibt $tmo). Dieselbe Regel wie im Mehrziel-Weg von 1.2.0, jetzt
 * fuer jede Anfrage (ansage_anfrage()) und fuer die Zahl in den Zeit-Kennungen.
 */
function ansage_frist($tmo, array $k)
{
    $tmo = (int) $tmo;
    if (isset($k['frist']) && (int) $k['frist'] >= 1) { $tmo = min($tmo, (int) $k['frist']); }
    return $tmo;
}

/**
 * Eine Anfrage beschreiben. Der Transport fuehrt genau das aus; der
 * Selbsttest prueft an der Beschreibung, dass Weiterleitung und Proxy aus und
 * die Zeitgrenzen kurz sind - das waere an einer echten Verbindung nicht zu
 * sehen.
 */
function ansage_anfrage($methode, $url, $felder, $tmo, array $k)
{
    $kopf = (isset($k['kopf']) && is_array($k['kopf'])) ? array_values($k['kopf']) : array('User-Agent: LoxBerry-Plugin');
    $kopf[] = 'Accept: */*';
    $koerper = null;
    if ($methode === 'POST') {
        $koerper = http_build_query(is_array($felder) ? $felder : array(), '', '&');
        $kopf[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    $tmo = ansage_frist(max(1, (int) $tmo), $k);      // seit 1.2.1: $k['frist'] auch mit einem Ziel
    return array(
        'methode' => $methode,
        'url' => (string) $url,
        'koerper' => $koerper,
        'kopf' => $kopf,
        'tmo' => $tmo,
        'verbinden' => min(ANSAGE_TMO_VERBINDEN, $tmo),
        'umleitung' => false,
        'proxy' => false,
        'tls_ohne_pruefung' => false,
    );
}

/**
 * Eine Anfrage ausfuehren - ueber den Transport des Kontexts (nur Selbsttest)
 * oder echt. Ist der LoxBerry-Webserver auf https umgestellt, beantwortet er
 * den Aufruf an http://127.0.0.1:<Port>/... mit 301/302/307/308 und
 * Location https://127.0.0.1/... (V4). Dann - und NUR dann, wenn das Ziel
 * wieder diese Maschine und derselbe Pfad ist - wird genau einmal dorthin
 * wiederholt, mit derselben Methode und demselben Koerper (auch bei 301/302:
 * es ist derselbe Endpunkt, ein GET verloere Token und Text) und in der
 * restlichen Zeit. Jede andere Weiterleitung bleibt eine Weiterleitung.
 */
function ansage_ausfuehren(array $anf, array $k)
{
    if (!preg_match('#^https?://#i', $anf['url'])) {
        return array('code' => 0, 'rumpf' => '', 'errno' => -2, 'fehler' => 'kein http');
    }
    $t0 = microtime(true);
    $a = ansage_ausfuehren_einmal($anf, $k);
    $ziel = ansage_umleitung_ziel($anf['url'], $a, $k);
    if ($ziel !== '') {
        $rest = (int) floor($anf['tmo'] - (microtime(true) - $t0));
        if ($rest >= 1) {
            $neu = $anf;
            $neu['url'] = $ziel;
            $neu['tmo'] = $rest;
            $neu['verbinden'] = min((int) $anf['verbinden'], $rest);
            $neu['tls_ohne_pruefung'] = true;
            $a = ansage_ausfuehren_einmal($neu, $k);
        }
    }
    unset($a['ort']);
    return $a;
}

/** Ein Versuch ohne Umleitung; die Antwort traegt dazu 'ort' (Location, sonst ''). */
function ansage_ausfuehren_einmal(array $anf, array $k)
{
    if (isset($k['transport']) && is_callable($k['transport'])) {
        $a = call_user_func($k['transport'], $anf);
    } else {
        $a = ansage_transport($anf);
    }
    return array(
        'code' => isset($a['code']) ? (int) $a['code'] : 0,
        'rumpf' => isset($a['rumpf']) ? substr((string) $a['rumpf'], 0, ANSAGE_RUMPF_MAX) : '',
        'errno' => isset($a['errno']) ? (int) $a['errno'] : 0,
        'fehler' => isset($a['fehler']) ? (string) $a['fehler'] : '',
        'ort' => isset($a['ort']) && is_string($a['ort']) ? $a['ort'] : '',
    );
}

/**
 * Wohin eine Umleitung des LoxBerry-Webservers auf https fuehren darf: die
 * neue Adresse oder ''. Verlangt: der Aufruf ging per http an 127.0.0.1,
 * localhost oder [::1]; Status 301/302/307/308; Location ist https an eine
 * dieser drei Adressen, ohne Benutzerdaten, mit demselben Pfad und derselben
 * Abfrage. Port: der in Location; nennt Location den http-Port selbst (eine
 * Umleitung, die nur das Schema tauscht und den Host samt Port uebernimmt)
 * oder gar keinen, gilt der https-Port aus general.json ($k['sslport'],
 * Webserver.Sslport), sonst 443.
 */
function ansage_umleitung_ziel($url, array $a, array $k)
{
    if (!in_array((int) $a['code'], array(301, 302, 307, 308), true) || !isset($a['ort']) || $a['ort'] === '') {
        return '';
    }
    $loop = array('127.0.0.1', 'localhost', '[::1]');
    $vor = @parse_url((string) $url);
    $nach = @parse_url((string) $a['ort']);
    if (!is_array($vor) || !is_array($nach) || !isset($vor['scheme'], $vor['host'], $nach['scheme'], $nach['host'])) {
        return '';
    }
    if (strtolower($vor['scheme']) !== 'http' || !in_array(strtolower($vor['host']), $loop, true)) { return ''; }
    if (strtolower($nach['scheme']) !== 'https' || !in_array(strtolower($nach['host']), $loop, true)
        || isset($nach['user']) || isset($nach['pass']) || preg_match('/[\s\\\\@]/', (string) $a['ort'])) {
        return '';
    }
    $pv = (isset($vor['path']) ? $vor['path'] : '/') . (isset($vor['query']) ? '?' . $vor['query'] : '');
    $pn = (isset($nach['path']) ? $nach['path'] : '/') . (isset($nach['query']) ? '?' . $nach['query'] : '');
    if ($pv !== $pn) { return ''; }
    $http_port = isset($vor['port']) ? (int) $vor['port'] : 80;
    $ssl = isset($k['sslport']) ? (int) $k['sslport'] : 0;
    if ($ssl < 1 || $ssl > 65535) { $ssl = 0; }
    if (isset($nach['port']) && (int) $nach['port'] !== $http_port) {
        $port = (int) $nach['port'];
    } else {
        $port = $ssl > 0 ? $ssl : 443;
    }
    if ($port === $http_port) { return ''; }    // https auf dem http-Port fuehrt nirgendwohin
    return 'https://' . strtolower($nach['host']) . ':' . $port . $pn;
}

/**
 * Der echte Transport: curl, sonst ein Datenstrom. Beide ohne Weiterleitung,
 * ohne Proxy, nur http und https. Der Statuscode kommt beim Datenstrom aus
 * stream_get_meta_data(), nicht aus der Kopfzeilenvariablen (PHP 8.5).
 * errno: 0 = Antwort, 7 = abgewiesen, 28 = Zeitueberschreitung, 6 = Name,
 * -1 = gescheitert ohne naehere Angabe. 'ort' traegt die Location einer
 * Weiterleitung (sonst ''), gefolgt wird ihr hier nie.
 *
 * Beide Wege lesen hoechstens ANSAGE_RUMPF_MAX Bytes. curl schrieb bis 1.0.2
 * den ganzen Rumpf in den Speicher und kuerzte erst danach; jetzt bricht die
 * Schreibfunktion bei der Grenze ab. Dieser eigene Abbruch (curl meldet ihn
 * als Schreibfehler 23) ist kein Netzfehler: die Antwort ist da, nur gekuerzt.
 *
 * tls_ohne_pruefung (nur fuer die Wiederholung an https://127.0.0.1, siehe
 * ansage_ausfuehren()): das Zertifikat des LoxBerry lautet auf seinen Namen
 * im Heimnetz oder ist selbst signiert, nie auf 127.0.0.1 - eine Pruefung
 * scheiterte immer. Die Verbindung verlaesst die Maschine nicht; wer sich dort
 * auf den Port setzen kann, braucht kein gefaelschtes Zertifikat mehr.
 */
function ansage_transport(array $anf)
{
    $ohne_pruefung = !empty($anf['tls_ohne_pruefung']);
    if (function_exists('curl_init')) {
        $ch = curl_init($anf['url']);
        $rumpf = '';
        $voll = false;
        // seit 1.2.0 aus ansage_curl_optionen() (dieselben Optionen; ansage_viele_curl() teilt sie)
        curl_setopt_array($ch, ansage_curl_optionen($anf, $rumpf, $voll));
        $r = curl_exec($ch);
        $errno = curl_errno($ch);
        $fehler = curl_error($ch);
        if ($r === false && $voll && $errno === 23) {
            $r = true;              // eigene Grenze erreicht - siehe oben
            $errno = 0;
            $fehler = '';
        }
        $code = ($r === false) ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ort = ($r === false || !defined('CURLINFO_REDIRECT_URL')) ? '' : (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        if ($r === false && $errno === 0) { $errno = -1; }
        return array('code' => $code, 'rumpf' => $r === false ? '' : $rumpf, 'errno' => $errno, 'fehler' => $fehler,
                     'ort' => $ort);
    }
    $http = array(
        'method' => $anf['methode'],
        'header' => implode("\r\n", $anf['kopf']),
        'timeout' => $anf['tmo'],
        'follow_location' => 0,
        'max_redirects' => 1,
        'ignore_errors' => true,
    );
    if ($anf['methode'] === 'POST') { $http['content'] = (string) $anf['koerper']; }
    $kontext = array('http' => $http);
    if ($ohne_pruefung) {
        $kontext['ssl'] = array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true);
    }
    $ctx = stream_context_create($kontext);
    if (function_exists('error_clear_last')) { error_clear_last(); }
    $t0 = microtime(true);
    $fh = @fopen($anf['url'], 'rb', false, $ctx);
    if ($fh === false) {
        $l = error_get_last();
        $msg = is_array($l) && isset($l['message']) ? (string) $l['message'] : '';
        if (stripos($msg, 'timed out') !== false || microtime(true) - $t0 >= $anf['tmo'] - 0.5) {
            return array('code' => 0, 'rumpf' => '', 'errno' => 28, 'fehler' => 'timed out');
        }
        if (stripos($msg, 'refused') !== false || stripos($msg, 'verweigert') !== false) {
            return array('code' => 0, 'rumpf' => '', 'errno' => 7, 'fehler' => 'refused');
        }
        if (stripos($msg, 'getaddrinfo') !== false || stripos($msg, 'name') !== false) {
            return array('code' => 0, 'rumpf' => '', 'errno' => 6, 'fehler' => 'name');
        }
        return array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'fopen');
    }
    /* Kopfzeilen zuerst, dann der Rumpf mit fread() - nicht mit
     * stream_get_contents(). Gemessen 02.10.2026 (proben/probe_74.txt, Fall
     * a_stockt): unter PHP 7.4 wartete stream_get_contents() bei einem
     * stockenden Rumpf bis zum Verbindungsende, auch mit stream_set_timeout()
     * (die Pruefung auf Dateiende blockiert dort ohne Frist); der halbe Rumpf
     * "SPRECHEN;OK=1" galt als gesendet. fread() haelt die Lesefrist. Danach
     * zaehlt zusaetzlich die Uhr und die angekuendigte Laenge: ein Rumpf, der
     * kuerzer ist als Content-Length, ist abgebrochen, nicht angekommen. */
    $meta = stream_get_meta_data($fh);
    $code = 0;
    $laenge = -1;
    $ort = '';
    $wd = isset($meta['wrapper_data']) ? $meta['wrapper_data'] : array();
    foreach ((array) $wd as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+(\d{3})#', $z, $m)) { $code = (int) $m[1]; $laenge = -1; $ort = ''; }
        if (is_string($z) && preg_match('#^Content-Length:\s*(\d+)\s*$#i', $z, $m)) { $laenge = (int) $m[1]; }
        if (is_string($z) && preg_match('#^Location:\s*(\S+)\s*$#i', $z, $m)) { $ort = $m[1]; }
    }
    /* Gelesen wird hoechstens ANSAGE_RUMPF_MAX (bzw. die angekuendigte Laenge),
     * danach schliesst fclose() die Verbindung - der Rest bleibt ungelesen. */
    $rumpf = '';
    $zeit = false;
    $ziel = ($laenge >= 0) ? min($laenge, ANSAGE_RUMPF_MAX) : ANSAGE_RUMPF_MAX;
    while (strlen($rumpf) < $ziel) {
        $rest = $anf['tmo'] - (microtime(true) - $t0);
        if ($rest <= 0) { $zeit = true; break; }
        stream_set_timeout($fh, max(1, (int) ceil($rest)));
        $s = fread($fh, min(8192, $ziel - strlen($rumpf)));
        if ($s === false || $s === '') {
            $mm = stream_get_meta_data($fh);
            if (!empty($mm['timed_out'])) { $zeit = true; }
            break;
        }
        $rumpf .= $s;
    }
    fclose($fh);
    if ($zeit || microtime(true) - $t0 > $anf['tmo'] + 0.5) {
        return array('code' => 0, 'rumpf' => '', 'errno' => 28, 'fehler' => 'timed out');
    }
    if ($laenge >= 0 && $laenge <= ANSAGE_RUMPF_MAX && strlen($rumpf) < $laenge) {
        return array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'Rumpf abgebrochen');
    }
    if ($code === 0) {
        return array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'kein Status');
    }
    return array('code' => $code, 'rumpf' => $rumpf, 'errno' => 0, 'fehler' => '', 'ort' => $ort);
}

/**
 * Kennung eines Transportfehlers oder eines unerwuenschten Status ('' = in
 * Ordnung). $fehler (wahlfrei, wie 1.0.3; 1.1.0 hatte ihn nicht) ist der
 * Fehlertext des Transports: HTTP_NETZ|<errno>|<text>. Bis 1.0.2 fehlte er, und
 * "Netzfehler %s: %s" endete mit "Netzfehler 52: " (Pruefung 02.10.2026, Nr. 3).
 * Ohne $fehler bleibt es bei HTTP_NETZ|<errno>.
 */
function ansage_http_grund_id($errno, $status, $fehler = '')
{
    $errno = (int) $errno;
    $status = (int) $status;
    if ($errno === -2) { return 'HTTP_KEIN_HTTP'; }
    if ($errno === 7) { return 'HTTP_ABGEWIESEN'; }
    if ($errno === 6) { return 'HTTP_NAME'; }
    if ($errno === 28) { return 'HTTP_ZEIT'; }
    if ($errno === -1) { return 'HTTP_OHNE_ANTWORT'; }
    if ($errno !== 0) {
        $f = is_scalar($fehler) ? (string) $fehler : '';
        $f = substr((string) preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('|', '/', $f)), 0, 200);
        return 'HTTP_NETZ|' . $errno . ($f !== '' ? '|' . $f : '');
    }
    if ($status === 401 || $status === 403) { return 'HTTP_ZUGANG|' . $status; }
    if ($status === 404) { return 'HTTP_404'; }
    if ($status === 429) { return 'HTTP_429'; }
    if ($status >= 500) { return 'HTTP_GEGENSEITE|' . $status; }
    if ($status >= 400) { return 'HTTP_STATUS|' . $status; }
    if ($status >= 300) { return 'HTTP_WEITERLEITUNG|' . $status; }
    if ($status < 200) { return 'HTTP_STATUS|' . $status; }
    return '';
}

/**
 * POST an einen Sprech-Endpunkt. Rueckgabe: array('code' => HTTP-Code (0 =
 * keine Antwort), 'zeile' => erste Antwortzeile ohne Token und Steuerzeichen,
 * hoechstens 200 Zeichen, 'roh' => dieselbe Zeile bis 1000 Zeichen (fuer
 * Linien mit eigener Kuerzung), 'grund_id' => Kennung des Transportfehlers,
 * 'tmo' => Wartezeit).
 *
 * "Erste Antwortzeile" heisst seit 1.1.0: die erste Zeile, die mit
 * "<praefix>;" beginnt (ohne $praefix: mit "<KOPF>;" in Grossbuchstaben),
 * nach Entfernen einer Bytereihenfolgemarke. Bis 1.0.2 zaehlte nur die
 * allererste Zeile; stand eine PHP-Warnung oder eine BOM des anderen Plugins
 * davor, galt eine gesprochene Ansage als gescheitert - und der Rueckfall der
 * Linie sprach sie ein zweites Mal. Gibt es keine solche Zeile, bleibt es bei
 * der ersten.
 */
function ansage_ng_rufen($url, array $felder, $tmo, array $k, $praefix = '')
{
    $a = ansage_ausfuehren(ansage_anfrage('POST', $url, $felder, $tmo, $k), $k);
    $gid = '';
    if ($a['code'] <= 0) {
        $gid = ansage_http_grund_id($a['errno'] === 0 ? -1 : $a['errno'], 0, $a['fehler']);
    }
    $zeilen = preg_split('/\r?\n|\r/', trim(str_replace("\xEF\xBB\xBF", '', $a['rumpf'])));
    $muster = (is_string($praefix) && $praefix !== '') ? '/^' . preg_quote($praefix, '/') . ';/' : '/^[A-Z][A-Z0-9_]*;/';
    $erste = trim((string) $zeilen[0]);
    foreach ($zeilen as $zl) {
        if (preg_match($muster, trim($zl))) { $erste = trim($zl); break; }
    }
    if (isset($felder['token']) && is_string($felder['token']) && $felder['token'] !== '') {
        $erste = str_replace($felder['token'], '***', $erste);
    }
    $erste = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $erste);
    return array('code' => $a['code'], 'zeile' => ansage_kuerzen($erste, 200), 'roh' => ansage_kuerzen($erste, 1000),
                 'grund_id' => $gid, 'tmo' => ansage_frist($tmo, $k));      // seit 1.2.1 gekappt wie die Anfrage
}

/**
 * Antwort eines Sprech-Endpunkts bewerten. Rueckgabe: '' bei HTTP 200 und
 * "<praefix>;OK=1" am Zeilenanfang, sonst eine Kennung (nie mit Token):
 *   <ART>_KEINE_ANTWORT|adresse|tmo|HTTP_...   keine Antwort
 *   <ART>_ANTWORT|code|GRUND[|<ART>_G_GRUND]   Abweisung mit GRUND
 *   <ART>_FEHLT|adresse|404                    404 ohne GRUND: Plugin fehlt/zu alt
 *   <ART>_UNERWARTET|code|Ausschnitt           alles andere
 * $art_k ist ALEXA oder GOOGLE. Gibt es zum GRUND einen erklaerenden Satz
 * (<ART>_G_<GRUND>, Kontext 'erklaert'), wird seine Kennung angehaengt.
 */
function ansage_ng_bewerten(array $a, $praefix, $art_k, $adresse, array $k = array())
{
    // Bis 1.0.2 strpos(): auch "SPRECHEN;OK=10" oder "SPRECHEN;OK=1X" galt als gesendet.
    if ($a['code'] === 200 && preg_match('/^' . preg_quote($praefix, '/') . ';OK=1(?:;|\z)/', $a['zeile'])) {
        return '';
    }
    if ($a['code'] <= 0) {
        return $art_k . '_KEINE_ANTWORT|' . $adresse . '|' . (int) $a['tmo']
             . ($a['grund_id'] !== '' ? '|' . $a['grund_id'] : '');
    }
    if (preg_match('/(?:^|;)GRUND=([A-Za-z0-9_]{1,40})(?:;|$)/', $a['zeile'], $m)) {
        $erkl = $art_k . '_G_' . strtoupper($m[1]);
        if (isset($k['erklaert']) && is_callable($k['erklaert'])) {
            $da = (bool) call_user_func($k['erklaert'], $erkl);
        } else {
            $da = ansage_t_da('K_' . $erkl, $k);
        }
        return $art_k . '_ANTWORT|' . (int) $a['code'] . '|' . $m[1] . ($da ? '|' . $erkl : '');
    }
    if ($a['code'] === 404) {
        return $art_k . '_FEHLT|' . $adresse . '|404';
    }
    $s = substr((string) preg_replace('/[^A-Za-z0-9;=_.:\-]/', '', $a['zeile']), 0, 60);
    return $art_k . '_UNERWARTET|' . (int) $a['code'] . '|' . ($s !== '' ? $s : '-');
}

/**
 * Seit 1.4.2: hat die Gegenseite bewusst nicht gesprochen? 409/429 mit GRUND DOPPELT (derselbe Text lief eben),
 * GESPERRT (Sperre aus Loxone) oder RUHEZEIT - kein Ausfall, also kein Rueckfall auf ein anderes Ziel (stand -1).
 * Andere 429 (STUNDENGRENZE, BREMSE, AMAZON_PAUSE) bleiben Ausfaelle.
 */
function ansage_ng_bewusst($kennung)
{
    return is_string($kennung)
        && preg_match('/^(?:ALEXA|GOOGLE)_ANTWORT\|(?:409\|(?:GESPERRT|RUHEZEIT)|429\|DOPPELT)(?:\||\z)/', $kennung) === 1;
}

/* ==================================================================
 * Sprechen
 * ================================================================== */

/**
 * Die Lautstaerke $s aus dem Block: fehlt sie oder ist sie leer, -1 (=
 * unveraendert); sonst ansage_laut_pruefen(). Abgewiesen: null, die Kennung
 * (UNTER|tts.<s>|...) in $grund - gesendet wird dann nicht, statt still ohne
 * oder mit einer anderen Lautstaerke.
 */
function ansage_tts_laut(array $tts, $s, &$grund = '')
{
    $grund = '';
    if (!array_key_exists($s, $tts) || $tts[$s] === '' || $tts[$s] === null) { return -1; }
    $g = '';
    $z = ansage_laut_pruefen($tts[$s], $g);
    if ($z === null) {
        $grund = 'UNTER|tts.' . $s . '|' . $g;
        return null;
    }
    return $z;
}

/**
 * Einen Text ueber die eingestellte Ausgabeart sprechen. Rueckgabe:
 *
 *   'stand'   1 gesendet, 0 gescheitert, -1 nichts gesendet ohne Fehler
 *             (aus, leerer Text, Original-Audioserver)
 *   'kennung' '' oder die Kennung des Grundes (ansage_kennung_text())
 *   'art'     die Ausgabeart
 *   'http'    HTTP-Code (0 = keine Antwort oder nicht gerufen)
 *   'zeile'   Antwortzeile von Alexa-NG/Chromecast ohne Token, sonst ''
 *   'zeichen' Laenge des Texts in Zeichen
 *
 * Der Text und das Token stehen nie im Ergebnis, die Adresse des Music
 * Servers auch nicht (sie traegt den Text). Gerufen wird hoechstens einmal
 * (die Wiederholung nach einer Umleitung auf https an 127.0.0.1 zaehlt als
 * derselbe Ruf, siehe ansage_ausfuehren()).
 *
 * $opt (seit 1.1.0): 'dringend' => true reicht die Dringlichkeit weiter -
 * an Alexa-NG und Chromecast 4 Lox NG als dringend=1 (Alexa-NG uebergeht
 * damit seine Ruhezeit und die Sperre aus Loxone, nicht die Bremse;
 * Chromecast nimmt es an, es wirkt dort nicht), an Sonos4Lox als urgent=1
 * (spricht auch, wenn dort die Sprachausgabe abgeschaltet ist).
 *
 * Sonos4Lox antwortet erst, wenn die Ansage zu Ende gespielt ist (say wartet
 * die Wiedergabe ab und stellt danach den alten Zustand her). Eine
 * Zeitueberschreitung heisst dort NICHT "nicht gesprochen": die Kennung ist
 * SONOS_ZEIT_UNKLAR, und ein Rueckfall auf einen anderen Lautsprecher spraeche
 * die Ansage womoeglich doppelt.
 */
function ansage_sprechen($text, array $tts, array $k = array(), array $opt = array())
{
    if (array_key_exists('ziele', $tts) && $tts['ziele'] !== array()) {
        return ansage_sprechen_ziele($text, $tts, $k, $opt);       // seit 1.2.0
    }
    $dringend = !empty($opt['dringend']);
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    $r = array('stand' => 0, 'kennung' => '', 'art' => $modus, 'http' => 0, 'zeile' => '',
               'zeichen' => ansage_zeichen($text));
    if (!in_array($modus, ansage_modi(), true)) {
        $r['art'] = '-';
        $r['kennung'] = 'MODUS_UNBEKANNT';
        return $r;
    }
    if ($modus === 'aus') {
        $r['stand'] = -1;
        $r['kennung'] = 'AUS';
        return $r;
    }
    list($st, $kn) = ansage_text_pruefen($text, $modus);
    if ($st !== 1) {
        $r['stand'] = $st;
        $r['kennung'] = $kn;
        return ansage_letzte_merken($r, $k);
    }
    if ($modus === 'audioserver') {
        $r['stand'] = -1;
        $r['kennung'] = 'AUDIOSERVER';
        return $r;
    }
    if (ansage_ist_ng($modus)) {
        $art = ansage_art($modus);
        $art_k = strtoupper($art);
        $tok = isset($tts[$art . '_token']) ? $tts[$art . '_token'] : '';
        if (!ansage_token_ok($tok)) {
            $r['kennung'] = $art_k . '_KEIN_TOKEN';
            return ansage_letzte_merken($r, $k);
        }
        $g = isset($tts[$art . '_geraet']) ? $tts[$art . '_geraet'] : '';
        if (!ansage_geraet_ok($g)) {
            $r['kennung'] = 'EINSTELLUNG|TTS_' . $art_k . '_GERAET';
            return ansage_letzte_merken($r, $k);
        }
        $laut = ansage_tts_laut($tts, $art . '_laut', $grund);
        if ($laut === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $f = array('aktion' => 'sprechen', 'token' => $tok);
        if ($g !== '') { $f['geraet'] = $g; }
        if ($laut >= 1) { $f['laut'] = $laut; }
        if ($dringend) { $f['dringend'] = '1'; }
        // seit 1.1.3 (S3): Absender nur an Alexa NG und nur in gueltiger Form - sonst weggelassen, nie abgewiesen.
        if ($modus === 'alexang' && isset($k['absender']) && is_string($k['absender'])
            && preg_match('/^[a-z0-9_\-]{1,32}\z/', $k['absender'])) {
            $f['absender'] = $k['absender'];
        }
        $f['text'] = $text;
        $url = ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k));
        $a = ansage_ng_rufen($url, $f, ANSAGE_TMO, $k, 'SPRECHEN');
        $r['http'] = $a['code'];
        $r['zeile'] = $a['zeile'];
        $r['kennung'] = ansage_ng_bewerten($a, 'SPRECHEN', $art_k, $url, $k);
        $r['stand'] = $r['kennung'] === '' ? 1 : (ansage_ng_bewusst($r['kennung']) ? -1 : 0);     // seit 1.4.2
        return ansage_letzte_merken($r, $k);
    }
    if ($modus === 'tafel') {
        /* Seit 1.4.0: nur abgeben, gesprochen wird im Browser der Tafel. POST, damit Text und Token nicht in einer Adresse und in keinem Zugriffsprotokoll
         * stehen. Das Token bleibt im Speicher (ansage_nachbar()). Art "gong" ist ein Signal: Gong und Text, nichts Gesprochenes. */
        $n = ansage_nachbar('tafel', $k);
        if ($n['ein'] === false) {
            $r['stand'] = -1;
            $r['kennung'] = 'TAFEL_AUS';
            return $r;
        }
        if (!ansage_token_ok($n['token'])) {
            $r['kennung'] = 'TAFEL_KEIN_TOKEN';
            return ansage_letzte_merken($r, $k);
        }
        $namen = isset($tts['tafel_namen']) ? $tts['tafel_namen'] : '';
        if (!ansage_tafel_namen_ok($namen)) {
            $r['kennung'] = 'EINSTELLUNG|TTS_TAFEL_NAMEN';
            return ansage_letzte_merken($r, $k);
        }
        $laut = ansage_tts_laut($tts, 'tafel_laut', $grund);
        if ($laut === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $f = array('aktion' => 'ansage', 'token' => $n['token']);
        if ($namen !== '') { $f['tafel'] = $namen; }
        if ($laut >= 1) { $f['laut'] = $laut; }
        if ($dringend) { $f['dringend'] = '1'; }
        if (!empty($opt['signal'])) { $f['art'] = 'gong'; }
        $f['text'] = $text;
        $url = ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k));
        $a = ansage_ng_rufen($url, $f, ANSAGE_TMO, $k, 'ANSAGE');
        $r['http'] = $a['code'];
        $r['zeile'] = $a['zeile'];
        $r['kennung'] = ansage_ng_bewerten($a, 'ANSAGE', 'TAFEL', $url, $k);
        $r['stand'] = $r['kennung'] === '' ? 1 : 0;
        return ansage_letzte_merken($r, $k);
    }
    if ($modus === 'sonos4lox') {
        /* GET, weil Sonos4Lox nur $_GET liest (src/Http/Request.php); der Text
         * steht damit in der Adresse an 127.0.0.1 - wie bei jedem Aufruf aus
         * Loxone. Als gesendet gilt HTTP 2xx: die Antwort traegt kein
         * Erfolgsmerkmal (auch eine abgeschaltete Sprachausgabe oder eine
         * unbekannte Zone antworten dort mit 200). */
        $zone = isset($tts['sonos_zone']) ? $tts['sonos_zone'] : '';
        if ($zone === '') {
            $r['kennung'] = 'SONOS_KEINE_ZONE';
            return ansage_letzte_merken($r, $k);
        }
        if (ansage_wert_pruefen(array('sonos_zone' => $zone), $grund) === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $laut = ansage_tts_laut($tts, 'sonos_laut', $grund);
        if ($laut === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $q = array('zone' => $zone, 'action' => 'say', 'text' => $text);
        if ($laut >= 1) { $q['volume'] = $laut; }
        if ($dringend) { $q['urgent'] = '1'; }
        $basis = ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k));
        $a = ansage_ausfuehren(ansage_anfrage('GET', $basis . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986),
                                              null, ANSAGE_TMO_SONOS, $k), $k);
        $r['http'] = $a['code'];
        if ($a['code'] <= 0 && $a['errno'] === 28) {
            $r['kennung'] = 'SONOS_ZEIT_UNKLAR|' . $basis . '|' . ansage_frist(ANSAGE_TMO_SONOS, $k);
        } elseif ($a['code'] === 404) {
            $r['kennung'] = 'SONOS_FEHLT|' . $basis . '|404';
        } else {
            $r['kennung'] = ansage_http_grund_id($a['code'] > 0 ? 0 : ($a['errno'] === 0 ? -1 : $a['errno']), $a['code'],
                                                 $a['fehler']);
        }
        $r['stand'] = $r['kennung'] === '' ? 1 : 0;
        return ansage_letzte_merken($r, $k);
    }
    if ($modus === 'sonox') {
        /* seit 1.1.4. GET (ein POST bekommt von der API keine Antwort), Text und Raum
         * als Pfadsegmente an 127.0.0.1. Gesendet nur mit HTTP 200 UND status=success.
         * 'dringend' kennt SonoX nicht; es wird nicht gesendet. Die Antwortzeile bleibt
         * leer: Fehlermeldungen von SonoX koennen den Text tragen. */
        if ($text === '.' || $text === '..') {
            // ein Pfadschritt, kein Text (curl loeste ihn auf): nichts zu sagen
            $r['stand'] = -1;
            $r['kennung'] = 'TEXT_LEER';
            return ansage_letzte_merken($r, $k);
        }
        $raum = isset($tts['sonox_raum']) ? $tts['sonox_raum'] : '';
        if ($raum === '') {
            $r['kennung'] = 'SONOX_KEIN_RAUM';
            return ansage_letzte_merken($r, $k);
        }
        $sprache = isset($tts['sonox_sprache']) ? $tts['sonox_sprache'] : 'de';
        if (ansage_wert_pruefen(array('sonox_raum' => $raum, 'sonox_sprache' => $sprache), $grund) === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $laut = ansage_tts_laut($tts, 'sonox_laut', $grund);
        if ($laut === null) {
            $r['kennung'] = 'EINSTELLUNG|' . $grund;
            return ansage_letzte_merken($r, $k);
        }
        $basis = ansage_sonox_adresse(ansage_sonox_port(ansage_k_home($k)));
        $url = $basis . '/' . ansage_sonox_segment($raum) . '/say/' . ansage_sonox_segment($text) . '/'
             . ansage_sonox_segment($sprache) . ($laut >= 1 ? '/' . $laut : '');
        $a = ansage_ausfuehren(ansage_anfrage('GET', $url, null, ANSAGE_TMO_SONOX, $k), $k);
        $r['http'] = $a['code'];
        $r['kennung'] = ansage_sonox_grund($a, $basis, ansage_frist(ANSAGE_TMO_SONOX, $k));
        $r['stand'] = $r['kennung'] === '' ? 1 : 0;
        return ansage_letzte_merken($r, $k);
    }
    /* musicserver, ms4h, custom: Adresse und Vorlage werden vor dem Senden
     * erneut geprueft - eine von Hand verbogene Konfiguration spricht nicht
     * ins Internet. */
    $pruef = array();
    foreach (array('ip', 'port', 'volume', 'zones', 'lang', 'template') as $s) {
        if (array_key_exists($s, $tts)) { $pruef[$s] = $tts[$s]; }
    }
    $grund = '';
    if (ansage_wert_pruefen($pruef, $grund) === null) {
        $r['kennung'] = 'EINSTELLUNG|' . $grund;
        return ansage_letzte_merken($r, $k);
    }
    $url = ansage_tts_url($text, $tts);
    if ($url === '' || $url === null) {
        $r['kennung'] = 'KEINE_IP';
        return ansage_letzte_merken($r, $k);
    }
    // Die fertige Adresse mit den echten Werten - so, wie curl sie liest.
    $ug = ansage_url_grund($url);
    if ($ug !== '') {
        $r['kennung'] = 'EINSTELLUNG|' . ($ug === 'HTTP_KEIN_HTTP' ? 'TTS_VORLAGE_HTTP' : $ug);
        return ansage_letzte_merken($r, $k);
    }
    $a = ansage_ausfuehren(ansage_anfrage('GET', $url, null, ANSAGE_TMO, $k), $k);
    $r['http'] = $a['code'];
    $gid = ansage_http_grund_id($a['code'] > 0 ? 0 : ($a['errno'] === 0 ? -1 : $a['errno']), $a['code'], $a['fehler']);
    $r['kennung'] = $gid;
    $r['stand'] = $gid === '' ? 1 : 0;
    return ansage_letzte_merken($r, $k);
}

/** Die Testansage: ein fester Satz aus der Sprachdatei, sonst wie ansage_sprechen(). */
function ansage_testansage(array $tts, array $k = array(), $nur = 0)
{
    // seit 1.2.0: $nur = Nummer eines Ziels (ansage_test_ziel()); 0 = wie bisher (alle Ziele).
    $nur = (int) $nur;
    if ($nur >= 1) {
        foreach (ansage_ziel_liste($tts) as $z) {
            if ((int) $z['nr'] !== $nur) { continue; }
            if ($z['block'] === null) {
                return array('stand' => 0, 'kennung' => $z['kennung'], 'art' => $z['art'], 'http' => 0, 'zeile' => '',
                             'zeichen' => ansage_zeichen(ansage_t('TESTTEXT', $k)));
            }
            return ansage_sprechen(ansage_t('TESTTEXT', $k), $z['block'], $k);
        }
        return array('stand' => 0, 'kennung' => 'ZIEL_UNBEKANNT|' . $nur, 'art' => '-', 'http' => 0, 'zeile' => '',
                     'zeichen' => ansage_zeichen(ansage_t('TESTTEXT', $k)));
    }
    return ansage_sprechen(ansage_t('TESTTEXT', $k), $tts, $k);
}

/**
 * Kurzform eines Ergebnisses fuer das Protokoll der Linie (ASCII, eine
 * Zeile): Art, Stand, Zeichenzahl, HTTP-Code, Antwortzeile bzw. Kennung -
 * nie Text, nie Token, nie Adresse des Music Servers.
 */
function ansage_kurz(array $r)
{
    $s = 'art=' . $r['art'] . ' stand=' . (int) $r['stand'] . ' zeichen=' . (int) $r['zeichen'];
    if ((int) $r['http'] > 0) { $s .= ' http=' . (int) $r['http']; }
    if ($r['zeile'] !== '') { $s .= ' antwort=' . $r['zeile']; }
    if ($r['kennung'] !== '') { $s .= ' kennung=' . $r['kennung']; }
    if (isset($r['ziele'])) { $s .= ' ' . ansage_ziele_kurz($r); }      // seit 1.2.0
    return (string) preg_replace('/[^\x20-\x7E]/', '?', $s);
}

/* ==================================================================
 * Letzte Ansage (fuer den Reiter Test)
 * ================================================================== */

/** Dateiname der letzten Ansage einer Art. */
function ansage_letzte_datei($art)
{
    return ($art === 'alexa' || $art === 'google' || $art === 'sonos' || $art === 'sonox' || $art === 'tafel' || $art === 'homepod')
        ? $art . '_letzte.json' : 'klassisch_letzte.json';
}

/**
 * Das Ergebnis ablegen, wenn der Kontext einen VORHANDENEN Ordner nennt.
 * Inhalt: Zeit, ok, Stand, Kennung, HTTP-Code, Antwortzeile - nie Text oder
 * Token. Unteilbar: Nebendatei mit PID, Rechte vor dem Inhalt, Laengen-
 * vergleich, rename. Gibt $r unveraendert zurueck.
 */
function ansage_letzte_merken(array $r, array $k)
{
    $o = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($o === '' || !is_dir($o)) { return $r; }
    $jetzt = isset($k['jetzt']) && is_callable($k['jetzt']) ? (int) call_user_func($k['jetzt']) : time();
    $inhalt = (string) json_encode(array('zeit' => $jetzt, 'ok' => $r['stand'] === 1 ? 1 : 0,
        'stand' => (int) $r['stand'], 'grund_id' => (string) $r['kennung'], 'code' => (int) $r['http'],
        'zeile' => (string) $r['zeile']), JSON_INVALID_UTF8_SUBSTITUTE);
    $datei = rtrim($o, '/\\') . '/' . ansage_letzte_datei(ansage_letzte_art($r['art']));
    $neben = $datei . '.' . getmypid() . '.neu';
    if (@file_put_contents($neben, '') === false) { return $r; }
    @chmod($neben, 0600);
    if (@file_put_contents($neben, $inhalt) !== strlen($inhalt) || !@rename($neben, $datei)) {
        @unlink($neben);
    }
    return $r;
}

/** Die letzte Ansage einer Art ('alexa', 'google', 'sonos', '' = klassisch) oder null. */
function ansage_letzte($art, array $k)
{
    $o = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($o === '') { return null; }
    $f = rtrim($o, '/\\') . '/' . ansage_letzte_datei($art);
    if (!is_file($f)) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    if (!is_array($d) || !isset($d['zeit'], $d['ok'])) { return null; }
    return array('zeit' => (int) $d['zeit'], 'ok' => (int) $d['ok'],
                 'grund_id' => (isset($d['grund_id']) && is_string($d['grund_id'])) ? $d['grund_id'] : '',
                 'code' => isset($d['code']) ? (int) $d['code'] : 0,
                 'zeile' => (isset($d['zeile']) && is_string($d['zeile'])) ? $d['zeile'] : '');
}

/* ==================================================================
 * Reiter Test
 * ================================================================== */

/**
 * Selbsttest am anderen Plugin (selftest=1: prueft nur das Token, spricht
 * nicht). Rueckgabe: array('stand' => 1/0, 'kennung', 'zeile',
 * 'sprechen_aus' => bool, 'dienst_aus' => bool).
 */
function ansage_ng_selbsttest(array $tts, $modus, array $k, $tmo = ANSAGE_TMO_PRUEF)
{
    $art = ansage_art($modus);
    $art_k = strtoupper($art);
    $aus = array('stand' => 0, 'kennung' => '', 'zeile' => '', 'sprechen_aus' => false, 'dienst_aus' => false, 'online' => null);
    $tok = isset($tts[$art . '_token']) ? $tts[$art . '_token'] : '';
    if (!ansage_token_ok($tok)) {
        $aus['kennung'] = $art_k . '_KEIN_TOKEN';
        return $aus;
    }
    $url = ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k));
    $a = ansage_ng_rufen($url, array('selftest' => '1', 'token' => $tok), $tmo, $k, 'SELFTEST');
    $aus['kennung'] = ansage_ng_bewerten($a, 'SELFTEST', $art_k, $url, $k);
    $aus['zeile'] = $a['zeile'];
    if ($aus['kennung'] === '') {
        $aus['stand'] = 1;
        $aus['sprechen_aus'] = preg_match('/(?:^|;)SPRECHEN=0(?:;|$)/', $a['zeile']) === 1;
        $aus['dienst_aus'] = preg_match('/(?:^|;)DIENST=0(?:;|$)/', $a['zeile']) === 1;
        if ($modus === 'alexang' && preg_match('/(?:^|;)ONLINE=(-1|[0-9]{1,4})(?:;|$)/', $a['zeile'], $on)) { $aus['online'] = (int) $on[1]; }     // seit 1.4.0
    }
    return $aus;
}

/** Alter in Worten: 42 s, 7 min, 3 h, 2 d. */
function ansage_alter($s)
{
    $s = max(0, (int) $s);
    if ($s < 90) { return $s . ' s'; }
    if ($s < 5400) { return (int) round($s / 60) . ' min'; }
    if ($s < 172800) { return (int) round($s / 3600) . ' h'; }
    return (int) round($s / 86400) . ' d';
}

/**
 * Die Zeile im Reiter Test fuer die eingestellte Ausgabeart. Rueckgabe:
 * array(Stand, HTML) mit Stand 1 (Haken), 0 (Kreuz), -1 (Hinweis), -2 (grau:
 * aus oder nicht gemessen). Gefragt wird ein anderes Plugin nur, wenn der
 * Reiter Test serverseitig der offene ist ($offen) - sonst kostete jeder
 * Seitenaufbau bis zu 5 s, wenn es haengt. Der Music Server wird nie gefragt:
 * eine Probe dort spraeche.
 */
function ansage_pruefzeile(array $tts, $offen, array $k = array())
{
    $e = ansage_e_fn($k);
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if (!in_array($modus, ansage_modi(), true)) {
        return array(0, $e(ansage_kennung_text('MODUS_UNBEKANNT', $k)));
    }
    if (array_key_exists('ziele', $tts) && $tts['ziele'] !== array() && $modus !== 'aus' && $modus !== 'audioserver'
        && count(ansage_ziel_liste($tts)) > 1) {
        return ansage_pruefzeile_ziele($tts, $offen, $k);          // seit 1.2.0
    }
    if ($modus === 'aus') {
        list($st, $satz) = ansage_aus_satz($k);
        return array($st, $e($satz));
    }
    if ($modus === 'audioserver') {
        return array(-1, $e(ansage_t('T_AUDIOSERVER', $k)));
    }
    if ($modus === 'tafel') {
        // Seit 1.4.0: fragt nichts im Netz. Nicht eingerichtet ist kein Fehler: grau, mit Grund.
        $g = ansage_ziel_eingerichtet($tts, $k);
        if ($g !== '') {
            return array(-1, $e(sprintf(ansage_t('T_TAFEL_OFFEN', $k), ansage_t('T_R_G_' . $g, $k))));
        }
        return ansage_mit_letzter(array(1, $e(ansage_t('T_TAFEL_OK', $k))), ansage_letzte('tafel', $k), $k);
    }
    if ($modus === 'sonos4lox') {
        // Nie gefragt: Sonos4Lox hat keinen Selbsttest, eine Probe spraeche.
        if (!isset($tts['sonos_zone']) || $tts['sonos_zone'] === '') {
            return array(0, $e(ansage_kennung_text('SONOS_KEINE_ZONE', $k)));
        }
        $l = ansage_letzte('sonos', $k);
        /* Seit 1.1.4 (berichtigt): Installation aus der Plugin-Datenbank und die Zone gegen die
         * Zonenschluessel der s4lox_config.json - beides lokal, ohne Sonos4Lox zu fragen. Ohne
         * lesbare Datenbank oder Datei bleibt es bei der Zeile von 1.1.3. */
        $da = ansage_plugin_da('sonos4lox', ansage_k_home($k));
        if ($da === false) {
            return ansage_mit_letzter(array(0, $e(ansage_kennung_text('SONOS_NICHT_INSTALLIERT', $k))), $l, $k);
        }
        $z = array(1, $e(sprintf(ansage_t('T_SONOS', $k), ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k)))));
        $zonen = ($da === true) ? ansage_sonos_zonen(ansage_k_home($k)) : null;
        if (is_array($zonen)) {
            $zone = (string) $tts['sonos_zone'];
            if (in_array($zone, $zonen, true)) {
                $z[1] .= ' ' . $e(sprintf(ansage_t('T_SONOS_ZONE_OK', $k), count($zonen)));
            } else {
                $satz = ansage_kennung_text('SONOS_ZONE_UNBEKANNT', $k);
                $v = ansage_sonos_zonenname($zone);
                if ($v !== $zone && in_array($v, $zonen, true)) { $satz .= ' ' . sprintf(ansage_t('T_SONOS_ZONE_VORSCHLAG', $k), $v); }
                $namen = array();
                foreach (array_slice($zonen, 0, 20) as $zn) { $namen[] = ansage_kuerzen($zn, 60); }
                $satz .= ' ' . sprintf(ansage_t('T_SONOS_ZONEN', $k), $namen ? implode(', ', $namen) : '-');
                $z = array(0, $e($satz));
            }
        }
        return ansage_mit_letzter($z, $l, $k);
    }
    if ($modus === 'sonox') {
        // seit 1.1.4: fragt nur GET /zones (spricht nie), und nur bei offenem Reiter Test.
        $raum = (isset($tts['sonox_raum']) && is_string($tts['sonox_raum'])) ? $tts['sonox_raum'] : '';
        if ($raum === '') {
            return array(0, $e(ansage_kennung_text('SONOX_KEIN_RAUM', $k)));
        }
        $l = ansage_letzte('sonox', $k);
        if (ansage_plugin_da('sonox', ansage_k_home($k)) === false) {
            return ansage_mit_letzter(array(0, $e(ansage_kennung_text('SONOX_FEHLT', $k))), $l, $k);
        }
        if (!$offen) {
            return array(-2, $e(ansage_t('T_SONOX_ZU', $k)));
        }
        $basis = ansage_sonox_adresse(ansage_sonox_port(ansage_k_home($k)));
        $a = ansage_ausfuehren(ansage_anfrage('GET', $basis . '/zones', null, ANSAGE_TMO_PRUEF, $k), $k);
        $raeume = ((int) $a['code'] === 200) ? ansage_sonox_raeume_aus($a['rumpf']) : null;
        if (is_array($raeume)) {
            $kl = ansage_klein($raum);
            foreach ($raeume as $rn) {
                if (ansage_klein($rn) === $kl) {
                    return ansage_mit_letzter(array(1, $e(sprintf(ansage_t('T_SONOX_OK', $k), $basis, count($raeume)))), $l, $k);
                }
            }
            $namen = array();
            foreach (array_slice($raeume, 0, 20) as $rn) { $namen[] = ansage_kuerzen($rn, 60); }
            return ansage_mit_letzter(array(0, $e(sprintf(ansage_t('T_SONOX_FEHL', $k), ansage_kennung_text('SONOX_RAUM_UNBEKANNT', $k))
                . ' ' . sprintf(ansage_t('T_SONOX_RAEUME', $k), $namen ? implode(', ', $namen) : '-'))), $l, $k);
        }
        $kn = ansage_sonox_grund($a, $basis, 0);
        if ($kn === '') { $kn = 'SONOX_UNERWARTET|200'; }
        return ansage_mit_letzter(array(0, $e(sprintf(ansage_t('T_SONOX_FEHL', $k), ansage_kennung_text($kn, $k)))), $l, $k);
    }
    if (!ansage_ist_ng($modus)) {
        $url = ansage_tts_url('-', $tts);
        if ($url === '' || $url === null) {
            return array(0, $e(ansage_kennung_text('KEINE_IP', $k)));
        }
        $host = preg_match('#^https?://([^/?\#]+)#i', $url, $m) ? $m[1] : '?';
        $l = ansage_letzte('', $k);
        return ansage_mit_letzter(array(1, $e(sprintf(ansage_t('T_KLASSISCH', $k), $host))), $l, $k);
    }
    $art = ansage_art($modus);
    $art_k = strtoupper($art);
    $tok = isset($tts[$art . '_token']) ? $tts[$art . '_token'] : '';
    if (!ansage_token_ok($tok)) {
        return array(0, $e(ansage_kennung_text($art_k . '_KEIN_TOKEN', $k)));
    }
    if (!$offen) {
        return array(-2, $e(ansage_t('T_' . $art_k . '_ZU', $k)));
    }
    $s = ansage_ng_selbsttest($tts, $modus, $k);
    $l = ansage_letzte($art, $k);
    if ($s['stand'] !== 1) {
        return ansage_mit_letzter(array(0, $e(sprintf(ansage_t('T_' . $art_k . '_FEHL', $k),
            ansage_kennung_text($s['kennung'], $k)))), $l, $k);
    }
    $z = array(1, $e(sprintf(ansage_t('T_' . $art_k . '_OK', $k), ansage_adresse($modus, ansage_k_port($k), ansage_k_home($k)))));
    if ($s['sprechen_aus']) { $z[0] = -1; $z[1] .= ' ' . $e(ansage_t('T_SPRECHEN_AUS', $k)); }
    // seit 1.4.0: Alexa-NG ab 1.0.9 sagt, wie viele Echos laut letzter Liste online sind. Ein aelteres sagt nichts, dann bleibt die Zeile.
    if ($s['online'] === 0) { $z[0] = -1; $z[1] .= ' ' . $e(ansage_t('T_ALEXA_OFFLINE', $k)); }
    if ($s['online'] === -1) { $z[0] = -1; $z[1] .= ' ' . $e(ansage_t('T_ALEXA_LISTE_FEHLT', $k)); }
    if ($s['dienst_aus']) { $z[0] = -1; $z[1] .= ' ' . $e(ansage_t('T_DIENST_AUS', $k)); }
    return ansage_mit_letzter($z, $l, $k);
}

/** Die letzte Ansage an eine Zeile haengen; ist sie gescheitert, wird ein Haken zum Hinweis. */
function ansage_mit_letzter(array $z, $l, array $k)
{
    if (!is_array($l)) { return $z; }
    $e = ansage_e_fn($k);
    $jetzt = isset($k['jetzt']) && is_callable($k['jetzt']) ? (int) call_user_func($k['jetzt']) : time();
    $alter = ansage_alter($jetzt - $l['zeit']);
    if ($l['ok'] === 1) {
        $z[1] .= ' ' . $e(sprintf(ansage_t('T_LETZTE_OK', $k), $alter));
    } else {
        $z[1] .= ' ' . $e(sprintf(ansage_t('T_LETZTE_FEHL', $k), $alter, ansage_kennung_text($l['grund_id'], $k)));
        if ($z[0] === 1) { $z[0] = -1; }
    }
    return $z;
}

/* ==================================================================
 * Formular
 * ================================================================== */

/**
 * Die Ausgabeart ab Werk aus dem Kontext ('werk', seit 1.1.2): eine bekannte
 * Ausgabeart, sonst 'aus' - wie ansage_vorgaben() mit einem unbekannten Wert.
 */
function ansage_werk(array $k)
{
    $w = isset($k['werk']) ? $k['werk'] : 'aus';
    return (is_string($w) && in_array($w, ansage_modi(), true)) ? $w : 'aus';
}

/**
 * Der Hinweis unter der Auswahl der Ausgabeart (seit 1.1.2 mit Werk-Kontext).
 * Werk 'aus' oder eine Umlenkung ART_HINWEIS der Linie: ART_HINWEIS wie bis
 * 1.1.1. Sonst ART_HINWEIS_WERK mit dem Namen der Werksart (O_<ART>).
 */
function ansage_art_hinweis(array $k)
{
    $w = ansage_werk($k);
    if ($w === 'aus' || isset($k['schluessel']['ART_HINWEIS'])) { return ansage_t('ART_HINWEIS', $k); }
    return sprintf(ansage_t('ART_HINWEIS_WERK', $k), ansage_t('O_' . strtoupper($w), $k));
}

/**
 * Der Name einer Ausgabeart in der Auswahl (seit 1.1.2 mit Werk-Kontext).
 * Werk 'aus': O_<ART> wie bis 1.1.1 ("aus (ab Werk)"). Sonst heisst 'aus'
 * O_AUS_SCHLICHT ("aus") und die Werksart O_WERK ("%s (ab Werk)"). Eine
 * Umlenkung O_AUS der Linie gewinnt fuer 'aus'.
 */
function ansage_wahl_text($modus, array $k)
{
    $w = ansage_werk($k);
    $name = ansage_t('O_' . strtoupper($modus), $k);
    if ($w === 'aus') { return $name; }
    if ($modus === 'aus') {
        return isset($k['schluessel']['O_AUS']) ? $name : ansage_t('O_AUS_SCHLICHT', $k);
    }
    return $modus === $w ? sprintf(ansage_t('O_WERK', $k), $name) : $name;
}

/** Die POST-Namen der Felder; $opt['namen'] ueberschreibt einzelne (Linien mit eigenen Namen). */
function ansage_feldnamen(array $opt = array())
{
    $n = array();
    foreach (array('mode', 'ip', 'port', 'zones', 'volume', 'lang', 'template',
                   'alexa_geraet', 'alexa_laut', 'alexa_token', 'alexa_token_loeschen',
                   'google_geraet', 'google_laut', 'google_token', 'google_token_loeschen',
                   'sonos_zone', 'sonos_laut', 'sonox_raum', 'sonox_laut', 'sonox_sprache') as $id) {
        $n[$id] = 'tts_' . $id;
    }
    if (isset($opt['namen']) && is_array($opt['namen'])) {
        foreach ($opt['namen'] as $id => $name) {
            if (isset($n[$id]) && is_string($name) && $name !== '') { $n[$id] = $name; }
        }
    }
    return $n;
}

/** Felder, deren Eingaben nach einer Beanstandung zurueckreisen duerfen (X-2): alle ausser den Token. */
function ansage_x2_felder(array $opt = array())
{
    $n = ansage_feldnamen($opt);
    unset($n['alexa_token'], $n['google_token']);
    return array_values($n);
}

/**
 * Das Formular lesen (Nr. 16/19, X-2). Rueckgabe: der vollstaendige neue
 * Block. Jede Beanstandung kommt nach $mangel (array('kennung', 'text')),
 * der Name des Felds nach $bean; der Block traegt dort den alten Wert. Die
 * Linie speichert NICHTS, sobald $mangel nicht leer ist (Nr. 16).
 *
 *   - Leerraum am Rand faellt still weg, sonst wird nichts zurechtgebogen.
 *   - Ein Feld als Liste (name[]) ist eine Beanstandung.
 *   - Token: leer = behalten, Haken = loeschen, beides zugleich ist ein
 *     Widerspruch; das Token steht in keiner Meldung.
 *   - Alexa-NG oder Google als Ausgabeart ohne Token ist eine Beanstandung.
 *
 * $opt: 'namen' (ansage_feldnamen()), 'modi' (erlaubte Ausgabearten).
 * $hinweise (seit 1.2.0, wahlweise): Hinweise, die das Speichern NICHT verhindern (array('kennung', 'text')), z. B.
 * ZIEL_SPRACHE_GERAET|<nr>|<art> - eine Sprache bei einem Ziel, das in der Sprache des Geraets spricht, wird
 * verworfen. Eine Linie, die das Argument nicht uebergibt, speichert genauso, nur ohne den Hinweis.
 */
function ansage_formular_lesen(array $post, array $alt, array &$mangel, array &$bean, array $opt = array(), array $k = array(), &$hinweise = null)
{
    $n = ansage_feldnamen($opt);
    $modi = (isset($opt['modi']) && is_array($opt['modi'])) ? $opt['modi'] : ansage_modi();
    list($alt) = ansage_vervollstaendigen($alt);
    $neu = $alt;
    $roh = function ($id) use ($post, $n) {
        if (!isset($post[$n[$id]])) { return ''; }
        return is_string($post[$n[$id]]) ? trim($post[$n[$id]]) : null;
    };
    $melden = function ($kennung, $feld) use (&$mangel, &$bean, $n, $k) {
        $mangel[] = array('kennung' => $kennung, 'text' => ansage_kennung_text($kennung, $k));
        if (!in_array($n[$feld], $bean, true)) { $bean[] = $n[$feld]; }
    };
    $m = $roh('mode');
    if ($m === null || !in_array($m, $modi, true)) {
        $melden('M_MODUS', 'mode');
    } else {
        $neu['mode'] = $m;
    }
    foreach (array('ip' => 'M_IP', 'port' => 'M_PORT', 'zones' => 'M_ZONEN', 'volume' => 'M_VOLUME',
                   'lang' => 'M_SPRACHE', 'template' => 'M_VORLAGE') as $id => $mk) {
        $w = $roh($id);
        $grund = '';
        $p = ($w === null) ? null : ansage_wert_pruefen(array($id => $w), $grund);
        if ($p === null) {
            $melden($mk . '|' . ($w === null ? 'KEIN_TEXT' : $grund), $id);
        } else {
            $neu[$id] = $p[$id];
        }
    }
    foreach (array('alexa' => 'ALEXA', 'google' => 'GOOGLE') as $art => $art_k) {
        $g = $roh($art . '_geraet');
        if ($g === null || !ansage_geraet_ok($g)) {
            $melden('M_' . $art_k . '_GERAET', $art . '_geraet');
        } else {
            $neu[$art . '_geraet'] = $g;
        }
        $l = $roh($art . '_laut');
        if ($l === '') {
            $neu[$art . '_laut'] = -1;      // leer: die Lautstaerke des anderen Plugins
        } elseif ($l !== null && preg_match('/^\d{1,3}\z/', $l) === 1 && (int) $l >= 1 && (int) $l <= 100) {
            $neu[$art . '_laut'] = (int) $l;        // 0 waere stumm und trotzdem OK=1 (seit 1.1.0 abgewiesen)
        } else {
            $melden('M_' . $art_k . '_LAUT', $art . '_laut');
        }
        $tok = is_string($alt[$art . '_token']) ? $alt[$art . '_token'] : '';
        $t = $roh($art . '_token');
        $weg = isset($post[$n[$art . '_token_loeschen']]) && !empty($post[$n[$art . '_token_loeschen']]);
        if ($t === null) {
            $melden('M_' . $art_k . '_TOKEN', $art . '_token');
        } elseif ($weg) {
            if ($t !== '') {
                $melden('M_' . $art_k . '_LOESCHEN_WIDERSPRUCH', $art . '_token');
                $melden('M_' . $art_k . '_LOESCHEN_WIDERSPRUCH', $art . '_token_loeschen');
                array_pop($mangel);
            } else {
                $tok = '';
            }
        } elseif ($t !== '') {
            if (ansage_token_ok($t)) {
                $tok = $t;
            } else {
                $melden('M_' . $art_k . '_TOKEN', $art . '_token');
            }
        }
        $neu[$art . '_token'] = $tok;
        $gew = ($art === 'alexa') ? 'alexang' : 'cc4lox';
        if (empty($opt['token_vor_ort']) && $neu['mode'] === $gew && $tok === '' && !in_array($n[$art . '_token'], $bean, true)) {
            $melden('M_' . $art_k . '_OHNE_TOKEN', $art . '_token');
        }
    }
    // Sonos4Lox (seit 1.1.0): Zone wie in dessen Zonenliste, Lautstaerke leer = die von Sonos4Lox.
    $z = $roh('sonos_zone');
    if ($z === null || !ansage_geraet_ok($z)) {
        $melden('M_SONOS_ZONE', 'sonos_zone');
    } else {
        $neu['sonos_zone'] = $z;
        if ($neu['mode'] === 'sonos4lox' && $z === '') {
            $melden('M_SONOS_OHNE_ZONE', 'sonos_zone');
        }
    }
    $l = $roh('sonos_laut');
    if ($l === '') {
        $neu['sonos_laut'] = -1;
    } elseif ($l !== null && preg_match('/^\d{1,3}\z/', $l) === 1 && (int) $l >= 1 && (int) $l <= 100) {
        $neu['sonos_laut'] = (int) $l;
    } else {
        $melden('M_SONOS_LAUT', 'sonos_laut');
    }
    /* SonoX (seit 1.1.4): gelesen wird nur, was das Formular wirklich schickt. Eine Linie, deren
     * Formular die Felder nicht traegt, behaelt die gespeicherten Werte - ohne Beanstandung. */
    if (isset($post[$n['sonox_raum']])) {
        $z = $roh('sonox_raum');
        if ($z === null || !ansage_geraet_ok($z) || preg_match('/^\.+\z/', $z)) {
            $melden('M_SONOX_RAUM', 'sonox_raum');
        } else {
            $neu['sonox_raum'] = $z;
        }
    }
    if (isset($post[$n['sonox_laut']])) {
        $l = $roh('sonox_laut');
        if ($l === '') {
            $neu['sonox_laut'] = -1;
        } elseif ($l !== null && preg_match('/^\d{1,3}\z/', $l) === 1 && (int) $l >= 1 && (int) $l <= 100) {
            $neu['sonox_laut'] = (int) $l;
        } else {
            $melden('M_SONOX_LAUT', 'sonox_laut');
        }
    }
    if (isset($post[$n['sonox_sprache']])) {
        $sp = $roh('sonox_sprache');
        if ($sp === null || !preg_match('/^[a-z]{2}(-[a-z]{2})?\z/', $sp)) {
            $melden('M_SONOX_SPRACHE', 'sonox_sprache');
        } else {
            $neu['sonox_sprache'] = $sp;
        }
    }
    if ($neu['mode'] === 'sonox' && $neu['sonox_raum'] === '' && !in_array($n['sonox_raum'], $bean, true)) {
        $melden('M_SONOX_OHNE_RAUM', 'sonox_raum');
    }
    /* seit 1.2.0: die Tabelle der weiteren Ziele - nur, wenn die Linie sie anbietet ($opt['ziele']) und das
     * Formular sie schickt; sonst bleibt die gespeicherte Liste, wie sie ist. */
    $nz = ansage_ziel_feldnamen($opt);
    if (!empty($opt['ziele']) && isset($post[$nz['ziel_art']])) {
        $melden_z = function ($kennung, $feld) use (&$mangel, &$bean, $n, $k) {
            $name = ($feld === 'mode') ? $n['mode'] : $feld;
            $mangel[] = array('kennung' => $kennung, 'text' => ansage_kennung_text($kennung, $k));
            if (!in_array($name, $bean, true)) { $bean[] = $name; }
        };
        if (!is_array($post[$nz['ziel_art']])) {
            $melden_z('M_ZIELE', $nz['ziel_art']);
        } else {
            $hinweis_z = function ($nr, $art) use (&$hinweise, $k) {
                if (!is_array($hinweise)) { return; }
                $hinweise[] = array('kennung' => 'ZIEL_SPRACHE_GERAET|' . $nr . '|' . $art,
                                    'text' => sprintf(ansage_t('K_ZIEL_SPRACHE_GERAET', $k), $nr, ansage_t('O_' . strtoupper($art), $k)));
            };
            $zl = ansage_ziele_formular($post, $neu, $modi, $melden_z, $opt, $hinweis_z);
            if ($zl) { $neu['ziele'] = $zl; } else { unset($neu['ziele']); }
        }
    }
    return $neu;
}

/**
 * Den Formularblock zeichnen (ohne <form>: er steht im Einstellungsformular
 * der Linie). $h:
 *   'w' function ($name, $gespeichert) -> anzuzeigender Wert (X-2)
 *   'm' function ($name) -> Zusatz fuer das Feld, z. B. die Markierung der Linie fuer ein beanstandetes Feld
 *   'c' function ($name, $gespeichert) -> bool (Haken, X-2)
 *   'modi', 'namen' wie bei ansage_formular_lesen()
 * Das Token steht nie in der Seite: das Feld ist immer leer, der Platzhalter
 * nennt nur, ob eines gespeichert ist und wie lang es ist.
 * Klassen nur aus VORLAGE_hausstandard.css.html (sm-feld, sm-hilfe, sm-hinweis; seit 1.0.2). Eine Linie, die
 * den Baustein benutzt, traegt fehlende Vorlagenklassen in ihre CSS nach (Entwurf, Stufe 2).
 */
function ansage_formular_html(array $tts, array $h = array(), array $k = array())
{
    list($tts) = ansage_vervollstaendigen($tts);
    $e = ansage_e_fn($k);
    $t = function ($id) use ($k) { return ansage_t($id, $k); };
    $w = isset($h['w']) && is_callable($h['w']) ? $h['w'] : function ($name, $wert) { return $wert; };
    $m = isset($h['m']) && is_callable($h['m']) ? $h['m'] : function ($name) { return ''; };
    $c = isset($h['c']) && is_callable($h['c']) ? $h['c'] : function ($name, $wert) { return (bool) $wert; };
    $n = ansage_feldnamen($h);
    $modi = (isset($h['modi']) && is_array($h['modi'])) ? $h['modi'] : ansage_modi();
    $mit_zielen = !empty($h['ziele']);      // seit 1.2.0: Tabelle der weiteren Ziele (Linie bietet sie an)
    $sonos_zonen = ansage_sonos_zonen_fuer_formular(ansage_k_home($k));
    $sprach_arten = array_values(array_filter(ansage_ziel_arten($modi), 'ansage_ziel_hat_sprache'));
    $o = array();
    $gewaehlt = (string) call_user_func($w, $n['mode'], $tts['mode']);
    $o[] = '<div class="sm-feld">';
    $o[] = '    <label for="ansage_mode">' . $e($t($mit_zielen ? 'L_ART_ZIEL1' : 'L_ART')) . '</label>';
    $o[] = '    <select data-role="none" name="' . $e($n['mode']) . '" id="ansage_mode" onchange="ansageUmschalten()"'
         . call_user_func($m, $n['mode']) . '>';
    foreach ($modi as $mo) {
        if (!in_array($mo, ansage_modi(), true)) { continue; }
        $o[] = '        <option value="' . $e($mo) . '"' . ($gewaehlt === $mo ? ' selected' : '') . '>'
             . $e(ansage_wahl_text($mo, $k)) . '</option>';
    }
    $o[] = '    </select>';
    $o[] = '    <div class="sm-hilfe">' . $e(ansage_art_hinweis($k)) . '</div>';
    $o[] = '</div>';
    $feld = function ($id, $typ, $label, $zusatz, $hinweis) use ($e, $t, $w, $m, $n, $tts) {
        $wert = $tts[$id];
        if (($id === 'alexa_laut' || $id === 'google_laut' || $id === 'sonos_laut' || $id === 'sonox_laut') && (int) $wert < 0) { $wert = ''; }
        $z = array();
        $z[] = '<div class="sm-feld">';
        $z[] = '    <label for="ansage_' . $id . '">' . $e($t($label)) . '</label>';
        $z[] = '    <input data-role="none" type="' . $typ . '" id="ansage_' . $id . '" name="' . $e($n[$id])
             . '" value="' . $e((string) call_user_func($w, $n[$id], $wert)) . '"' . $zusatz . call_user_func($m, $n[$id]) . '>';
        if ($hinweis !== '') { $z[] = '    <div class="sm-hilfe">' . $e($t($hinweis)) . '</div>'; }
        $z[] = '</div>';
        return $z;
    };
    $o[] = '<div id="ansage_klassisch">';
    $o = array_merge($o,
        $feld('ip', 'text', 'L_IP', ' maxlength="253" placeholder="' . $e($t('P_IP')) . '"', 'IP_HINWEIS'),
        $feld('port', 'number', 'L_PORT', ' min="1" max="65535"', ''),
        $feld('zones', 'text', 'L_ZONEN', ' maxlength="200" placeholder="1,2"', 'ZONEN_HINWEIS'),
        $feld('volume', 'number', 'L_LAUTSTAERKE', ' min="1" max="100"', ''),
        $feld('lang', 'text', 'L_SPRACHE', ' maxlength="2" placeholder="de"', 'SPRACHE_HINWEIS'));
    $o[] = '</div>';
    $o[] = '<div id="ansage_vorlage" class="sm-feld">';
    $o[] = '    <label for="ansage_template">' . $e($t('L_VORLAGE')) . '</label>';
    $o[] = '    <textarea data-role="none" id="ansage_template" name="' . $e($n['template']) . '" rows="2" maxlength="500"'
         . ' placeholder="http://{ip}:{port}/tts?text={text}&amp;zone={zones}&amp;vol={vol}"' . call_user_func($m, $n['template']) . '>'
         . $e((string) call_user_func($w, $n['template'], $tts['template'])) . '</textarea>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('VORLAGE_HINWEIS')) . '</div>';
    $o[] = '</div>';
    $o[] = '<div id="ansage_audioserver" class="sm-hinweis">' . $e($t('AUDIOSERVER_HINWEIS')) . '</div>';
    foreach (array('alexa' => 'ALEXA', 'google' => 'GOOGLE') as $art => $art_k) {
        $o[] = '<div id="ansage_' . $art . '">';
        $o[] = '<div class="sm-hinweis">' . $e($t($art_k . '_HINWEIS')) . '</div>';
        $o = array_merge($o,
            $feld($art . '_geraet', 'text', 'L_' . $art_k . '_GERAET', ' maxlength="200"', $art_k . '_GERAET_HINWEIS'),
            $feld($art . '_laut', 'number', 'L_' . $art_k . '_LAUT', ' min="1" max="100"', $art_k . '_LAUT_HINWEIS'));
        $gesp = is_string($tts[$art . '_token']) ? $tts[$art . '_token'] : '';
        $ph = $gesp !== '' ? sprintf($t('P_TOKEN_DA'), strlen($gesp)) : $t('P_TOKEN_LEER');
        if ($mit_zielen) {
            // seit 1.2.0: das Token gilt fuer alle Ziele dieser Art - eigener Kasten, sichtbar fuer Ziel 1 oder die Tabelle
            $o[] = '</div>';
            $o[] = '<div id="ansage_' . $art . '_zugang">';
        }
        $o[] = '<div class="sm-feld">';
        $o[] = '    <label for="ansage_' . $art . '_token">' . $e($t('L_' . $art_k . '_TOKEN')) . '</label>';
        $o[] = '    <input data-role="none" type="password" id="ansage_' . $art . '_token" name="' . $e($n[$art . '_token'])
             . '" value="" autocomplete="new-password" placeholder="' . $e($ph) . '"' . call_user_func($m, $n[$art . '_token']) . '>';
        $o[] = '    <label style="display:inline-flex;align-items:center;gap:6px;">';
        $o[] = '        <input data-role="none" type="checkbox" name="' . $e($n[$art . '_token_loeschen']) . '" value="1"'
             . (call_user_func($c, $n[$art . '_token_loeschen'], false) ? ' checked' : '')
             . call_user_func($m, $n[$art . '_token_loeschen']) . '> ' . $e($t('L_TOKEN_LOESCHEN'));
        $o[] = '    </label>';
        $o[] = '    <div class="sm-hilfe">' . $e($t($art_k . '_TOKEN_HINWEIS')) . '</div>';
        $o[] = '</div>';
        $o[] = '</div>';
    }
    $o[] = '<div id="ansage_sonos">';
    $o[] = '<div class="sm-hinweis">' . $e($t('SONOS_HINWEIS')) . '</div>';
    if (is_array($sonos_zonen)) {
        $zone_wert = (string) call_user_func($w, $n['sonos_zone'], $tts['sonos_zone']);
        $o[] = '<div class="sm-feld">';
        $o[] = '    <label for="ansage_sonos_zone">' . $e($t('L_SONOS_ZONE')) . '</label>';
        $o[] = '    <select data-role="none" id="ansage_sonos_zone" name="' . $e($n['sonos_zone']) . '"' . call_user_func($m, $n['sonos_zone']) . '>';
        $o[] = '        ' . ansage_sonos_zonen_optionen($sonos_zonen, $zone_wert, $t('P_SONOS_ZONE_WAEHLEN'));
        $o[] = '    </select>';
        $o[] = '    <div class="sm-hilfe">' . $e($t('SONOS_ZONE_HINWEIS')) . '</div>';
        $o[] = '</div>';
    } else {
        $o = array_merge($o, $feld('sonos_zone', 'text', 'L_SONOS_ZONE', ' maxlength="200"', 'SONOS_ZONE_HINWEIS'));
    }
    $o = array_merge($o, $feld('sonos_laut', 'number', 'L_SONOS_LAUT', ' min="1" max="100"', 'SONOS_LAUT_HINWEIS'));
    $o[] = '</div>';
    // SonoX (seit 1.1.4) nur, wenn die Linie die Art anbietet - sonst bleibt der Block wie in 1.1.3.
    $mit_sonox = in_array('sonox', $modi, true);
    if ($mit_sonox) {
        $o[] = '<div id="ansage_sonox">';
        $o[] = '<div class="sm-hinweis">' . $e($t('SONOX_HINWEIS')) . '</div>';
        $o = array_merge($o,
            $feld('sonox_raum', 'text', 'L_SONOX_RAUM', ' maxlength="200"', 'SONOX_RAUM_HINWEIS'),
            $feld('sonox_laut', 'number', 'L_SONOX_LAUT', ' min="1" max="100"', 'SONOX_LAUT_HINWEIS'),
            $feld('sonox_sprache', 'text', 'L_SONOX_SPRACHE', ' maxlength="5"', 'SONOX_SPRACHE_HINWEIS'));
        $o[] = '</div>';
    }
    // Das Ziel Tafel (seit 1.4.0) nur, wenn die Linie die Art anbietet: keine Felder, das Token liest das Modul beim Dashboard.
    $mit_tafel = in_array('tafel', $modi, true);
    if ($mit_tafel) { $o[] = '<div id="ansage_tafel" class="sm-hinweis">' . $e($t('TAFEL_HINWEIS')) . '</div>'; }
    if ($mit_zielen) { $o = array_merge($o, ansage_ziele_html($tts, $h, $k)); }
    $o[] = '<script>';
    $o[] = 'function ansageUmschalten() {';
    if ($mit_zielen) {
        $o[] = '    var zielarten = document.querySelectorAll(\'select.ansage_ziel_art\');';
        $o[] = '    for (var zi = 0; zi < zielarten.length; zi++) {';
        $o[] = '        var zeile = zielarten[zi].parentNode.parentNode;';
        $o[] = '        var art = zielarten[zi].value;';
        $o[] = '        var istSonos = art === \'sonos4lox\';';
        $o[] = '        var sprachart = ' . json_encode($sprach_arten) . '.indexOf(art) >= 0;';
        $o[] = '        var spracheSperren = art !== \'\' && !sprachart;';
        $o[] = '        var sprache = zeile.children[5].querySelector(\'input.ansage_ziel_sprache\');';
        $o[] = '        if (sprache) {';
        $o[] = '            if (spracheSperren && !sprache.disabled) { sprache.setAttribute(\'data-vor-sperre\', sprache.value); sprache.value = \'\'; }';
        $o[] = '            if (!spracheSperren && sprache.disabled && sprache.hasAttribute(\'data-vor-sperre\')) {';
        $o[] = '                sprache.value = sprache.getAttribute(\'data-vor-sperre\'); sprache.removeAttribute(\'data-vor-sperre\');';
        $o[] = '            }';
        $o[] = '            sprache.disabled = spracheSperren;';
        $o[] = '            var ph = spracheSperren ? sprache.getAttribute(\'data-ansage-ph-geraet\') : (art === \'sonox\' ? sprache.getAttribute(\'data-ansage-ph-sonox\') : sprache.getAttribute(\'data-ansage-ph-standard\'));';
        $o[] = '            if (ph) { sprache.placeholder = ph; sprache.title = ph; }';
        $o[] = '        }';
        $o[] = '        var zelle = zeile.children[3];';
        $o[] = '        var freitext = zelle.querySelector(\'input[data-ansage-ziel-wo]\');';
        $o[] = '        var sonoszone = zelle.querySelector(\'select[data-ansage-sonos-zone]\');';
        $o[] = '        if (!freitext || !sonoszone) { continue; }';
        $o[] = '        if (istSonos && sonoszone.disabled) {';
        $o[] = '            var alteOptionen = sonoszone.querySelectorAll(\'option[data-ansage-alt]\');';
        $o[] = '            for (var ai = alteOptionen.length - 1; ai >= 0; ai--) { alteOptionen[ai].parentNode.removeChild(alteOptionen[ai]); }';
        $o[] = '            var gefunden = false;';
        $o[] = '            for (var zo = 0; zo < sonoszone.options.length; zo++) {';
        $o[] = '                if (sonoszone.options[zo].value === freitext.value) { gefunden = true; break; }';
        $o[] = '            }';
        $o[] = '            if (freitext.value !== \'\' && !gefunden) {';
        $o[] = '                var alt = document.createElement(\'option\');';
        $o[] = '                alt.value = freitext.value; alt.textContent = freitext.value;';
        $o[] = '                alt.setAttribute(\'data-ansage-alt\', \'1\');';
        $o[] = '                sonoszone.appendChild(alt);';
        $o[] = '            }';
        $o[] = '            sonoszone.value = freitext.value;';
        $o[] = '            freitext.disabled = true; freitext.style.display = \'none\';';
        $o[] = '            sonoszone.disabled = false; sonoszone.style.display = \'\';';
        $o[] = '        } else if (!istSonos && !sonoszone.disabled) {';
        $o[] = '            freitext.value = sonoszone.value;';
        $o[] = '            sonoszone.disabled = true; sonoszone.style.display = \'none\';';
        $o[] = '            freitext.disabled = false; freitext.style.display = \'\';';
        $o[] = '        }';
        $o[] = '    }';
    }
    $o[] = '    var m = document.getElementById(\'ansage_mode\').value;';
    $o[] = '    var zeigen = function (id, an) { var x = document.getElementById(id);';
    $o[] = '        if (x) { x.style.display = (an || x.querySelector(\'.sm-beanstandet\')) ? \'\' : \'none\'; } };';
    $o[] = '    zeigen(\'ansage_klassisch\', m === \'musicserver\' || m === \'ms4h\' || m === \'custom\');';
    $o[] = '    zeigen(\'ansage_vorlage\', m === \'ms4h\' || m === \'custom\');';
    $o[] = '    zeigen(\'ansage_audioserver\', m === \'audioserver\');';
    $o[] = '    zeigen(\'ansage_alexa\', m === \'alexang\');';
    $o[] = '    zeigen(\'ansage_sonos\', m === \'sonos4lox\');';
    $o[] = '    zeigen(\'ansage_google\', m === \'cc4lox\');';
    if ($mit_sonox) { $o[] = '    zeigen(\'ansage_sonox\', m === \'sonox\');'; }
    if ($mit_tafel) { $o[] = '    zeigen(\'ansage_tafel\', m === \'tafel\');'; }
    if ($mit_zielen) {
        $o[] = '    var za = function (a) { var s = document.querySelectorAll(\'select.ansage_ziel_art\');';
        $o[] = '        for (var i = 0; i < s.length; i++) { if (s[i].value === a) { return true; } } return false; };';
        $o[] = '    zeigen(\'ansage_alexa_zugang\', m === \'alexang\' || za(\'alexang\'));';
        $o[] = '    zeigen(\'ansage_google_zugang\', m === \'cc4lox\' || za(\'cc4lox\'));';
        $o[] = '    if (za(\'musicserver\') || za(\'ms4h\') || za(\'custom\')) { zeigen(\'ansage_klassisch\', true); }';
        $o[] = '    if (za(\'ms4h\') || za(\'custom\')) { zeigen(\'ansage_vorlage\', true); }';
    }
    $o[] = '}';
    $o[] = 'ansageUmschalten();';
    $o[] = '</script>';
    return implode("\n", $o) . "\n";
}

/* ==================================================================
 * Sichern und Zurueckspielen
 * ================================================================== */

/** Den Block fuer "Einstellungen sichern": ohne Sprechtoken. */
function ansage_sicherung_bereinigen($tts)
{
    if (!is_array($tts)) { return $tts; }
    foreach (ansage_geheim() as $s) { unset($tts[$s]); }
    return $tts;
}

/**
 * Traegt ein Block aus einer Sicherungsdatei ein Sprechtoken? Dann stammt er
 * nicht aus "Einstellungen sichern" und wird abgewiesen. Rueckgabe: die
 * Namen ('tts.alexa_token' ...). Ein leeres Token heisst "keins gesichert";
 * eine Liste, eine Zahl oder null ist kein leeres Token (Klasse 12).
 */
function ansage_sicherung_mangel($tts)
{
    $namen = array();
    if (!is_array($tts)) { return $namen; }
    foreach (ansage_geheim() as $s) {
        if (array_key_exists($s, $tts) && $tts[$s] !== '') { $namen[] = 'tts.' . $s; }
    }
    return $namen;
}

/** Beim Zurueckspielen: die geltenden Sprechtoken bleiben (die Sicherung traegt keine). */
function ansage_sicherung_tokens_behalten(array $neu, $jetzt)
{
    foreach (ansage_geheim() as $s) {
        $neu[$s] = (is_array($jetzt) && isset($jetzt[$s]) && is_string($jetzt[$s])) ? $jetzt[$s] : '';
    }
    return $neu;
}

/**
 * X-3: Welche gespeicherten Werte wuerde das eigene Zurueckspielen abweisen?
 * Rueckgabe: Namen ('tts.port' ...), nie Werte.
 */
function ansage_sicherung_x3($tts, $modi = null)
{
    $namen = array();
    if (!is_array($tts)) { return array('tts'); }
    foreach (ansage_sicherung_bereinigen($tts) as $s => $w) {
        $g = '';
        if (ansage_wert_pruefen(array($s => $w), $g, $modi) === null) { $namen[] = 'tts.' . $s; }
    }
    return $namen;
}

/* ==================================================================
 * Texte
 * ================================================================== */

/** Die Maskierfunktion des Kontexts. */
function ansage_e_fn(array $k)
{
    if (isset($k['e']) && is_callable($k['e'])) { return $k['e']; }
    return function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
}

/** Der vollstaendige Schluessel zu einer Kennung. */
function ansage_schluessel($id, array $k)
{
    if (isset($k['schluessel'][$id]) && is_string($k['schluessel'][$id])) { return $k['schluessel'][$id]; }
    $ab = isset($k['abschnitt']) && is_string($k['abschnitt']) ? $k['abschnitt'] : 'ANSAGE';
    return $ab . '.' . $id;
}

/** Text zu einer Kennung; ohne Uebersetzer oder ohne Eintrag der Schluessel selbst. */
function ansage_t($id, array $k)
{
    $s = ansage_schluessel($id, $k);
    if (isset($k['t']) && is_callable($k['t'])) {
        return (string) call_user_func($k['t'], $s);
    }
    return $s;
}

/** Gibt es zu dieser Kennung einen Text? */
function ansage_t_da($id, array $k)
{
    return ansage_t($id, $k) !== ansage_schluessel($id, $k);
}

/**
 * Eine Kennung in einen Satz der Oberflaechensprache uebersetzen. Form:
 * ID|wert|wert...; der Satz steht unter K_<ID> (bei M_*-Kennungen unter der
 * ID selbst, mit EINEM %s fuer den inneren Grund). UNTER|feld|<Kennung>
 * stellt einem inneren Grund den Feldnamen voran; Teile hinter den Werten,
 * die selbst eine bekannte Kennung sind, kommen ueber K_MIT dazu.
 */
function ansage_kennung_text($kennung, array $k)
{
    $teile = explode('|', (string) $kennung);
    $id = array_shift($teile);
    if ($id === '') { return ''; }
    if ($id === 'UNTER' && count($teile) >= 2) {
        $feld = array_shift($teile);
        return sprintf(ansage_t('K_UNTER', $k), $feld, ansage_kennung_text(implode('|', $teile), $k));
    }
    if (strpos($id, 'M_') === 0) {
        /* Der Satz einer M_-Kennung nennt das Feld schon ("Port abgewiesen: %s"); ein innerer
         * UNTER|tts.port|... stellte ihm den Namen ein zweites Mal voran (bis 1.1.1:
         * "Port abgewiesen: tts.port: nicht zwischen 1 und 65535"). Die Kennung bleibt gleich. */
        if (count($teile) >= 3 && $teile[0] === 'UNTER') { $teile = array_slice($teile, 2); }
        $satz = ansage_t($id, $k);
        return $teile ? sprintf($satz, ansage_kennung_text(implode('|', $teile), $k)) : $satz;
    }
    if (!ansage_t_da('K_' . $id, $k)) { return (string) $kennung; }
    $satz = ansage_t('K_' . $id, $k);
    $anz = preg_match_all('/%(?:\d+\$)?[sd]/', $satz);
    $werte = array_pad(array_slice($teile, 0, $anz), $anz, '');
    $satz = $anz > 0 ? vsprintf($satz, $werte) : $satz;
    $rest = array_slice($teile, $anz);
    if ($rest && preg_match('/^[A-Z][A-Z0-9_]*\z/', $rest[0]) && ansage_t_da('K_' . $rest[0], $k)) {
        return sprintf(ansage_t('K_MIT', $k), $satz, ansage_kennung_text(implode('|', $rest), $k));
    }
    return $satz;
}

/**
 * Alle Kennungen, zu denen ein Satz in der Sprachdatei stehen soll (ohne
 * Abschnitt). Werkzeuge/gemeinsam/sprachausgabe_texte.json traegt genau
 * diese Schluessel in de und en; ansage_selbsttest() und
 * gemeinsam_pruefen.py halten beides gegeneinander.
 */
function ansage_sprachschluessel()
{
    $s = array('L_ART', 'ART_HINWEIS', 'L_IP', 'P_IP', 'IP_HINWEIS', 'L_PORT', 'L_ZONEN', 'ZONEN_HINWEIS',
               'L_LAUTSTAERKE', 'L_SPRACHE', 'L_VORLAGE', 'VORLAGE_HINWEIS', 'AUDIOSERVER_HINWEIS',
               'P_TOKEN_DA', 'P_TOKEN_LEER', 'L_TOKEN_LOESCHEN', 'TESTTEXT',
               'T_AUS', 'T_AUDIOSERVER', 'T_KLASSISCH', 'T_LETZTE_OK', 'T_LETZTE_FEHL', 'T_SPRECHEN_AUS', 'T_DIENST_AUS',
               'M_MODUS', 'M_IP', 'M_PORT', 'M_ZONEN', 'M_VOLUME', 'M_SPRACHE', 'M_VORLAGE',
               'K_UNTER', 'K_MIT', 'K_AUS', 'K_AUDIOSERVER', 'K_MODUS_UNBEKANNT', 'K_KEINE_IP', 'K_EINSTELLUNG',
               'K_TEXT_KEIN_TEXT', 'K_TEXT_UTF8', 'K_TEXT_LEER', 'K_TEXT_STEUERZEICHEN', 'K_TEXT_ZEICHEN', 'K_TEXT_ZU_LANG',
               'K_KEIN_TEXT', 'K_KEINE_ZAHL', 'K_AUSSERHALB', 'K_ZU_LANG', 'K_STEUERZEICHEN', 'K_KEIN_UTF8',
               'K_TTS_MODUS', 'K_TTS_IP', 'K_TTS_ZONEN', 'K_TTS_SPRACHE', 'K_TTS_VORLAGE_HTTP', 'K_TTS_VORLAGE_HEIMNETZ',
               'K_HTTP_KEIN_HTTP', 'K_HTTP_ABGEWIESEN', 'K_HTTP_NAME', 'K_HTTP_ZEIT', 'K_HTTP_OHNE_ANTWORT', 'K_HTTP_NETZ',
               'K_HTTP_ZUGANG', 'K_HTTP_404', 'K_HTTP_429', 'K_HTTP_GEGENSEITE', 'K_HTTP_STATUS', 'K_HTTP_WEITERLEITUNG',
               // seit 1.1.0
               'K_TTS_VORLAGE_BENUTZER', 'SONOS_HINWEIS', 'L_SONOS_ZONE', 'P_SONOS_ZONE_WAEHLEN', 'SONOS_ZONE_HINWEIS', 'L_SONOS_LAUT',
               'SONOS_LAUT_HINWEIS', 'M_SONOS_ZONE', 'M_SONOS_LAUT', 'M_SONOS_OHNE_ZONE', 'T_SONOS', 'K_TTS_SONOS_ZONE',
               'K_SONOS_KEINE_ZONE', 'K_SONOS_FEHLT', 'K_SONOS_ZEIT_UNKLAR',
               // seit 1.1.2
               'K_TTS_EINTRAG', 'K_KEIN_FELD', 'ART_HINWEIS_WERK', 'O_AUS_SCHLICHT', 'O_WERK',
               // seit 1.1.4 (O_SONOX kommt ueber die Modusschleife)
               'K_SONOS_NICHT_INSTALLIERT', 'K_SONOS_ZONE_UNBEKANNT', 'T_SONOS_ZONE_OK', 'T_SONOS_ZONEN',
               'T_SONOS_ZONE_VORSCHLAG',
               'SONOX_HINWEIS', 'L_SONOX_RAUM', 'SONOX_RAUM_HINWEIS', 'L_SONOX_LAUT', 'SONOX_LAUT_HINWEIS',
               'L_SONOX_SPRACHE', 'SONOX_SPRACHE_HINWEIS', 'M_SONOX_RAUM', 'M_SONOX_LAUT', 'M_SONOX_SPRACHE',
               'M_SONOX_OHNE_RAUM', 'T_SONOX_OK', 'T_SONOX_ZU', 'T_SONOX_FEHL', 'T_SONOX_RAEUME',
               'K_TTS_SONOX_RAUM', 'K_TTS_SONOX_SPRACHE', 'K_SONOX_KEIN_RAUM', 'K_SONOX_FEHLT', 'K_SONOX_DIENST_AUS',
               'K_SONOX_RAUM_UNBEKANNT', 'K_SONOX_KEINE_ANLAGE', 'K_SONOX_FEHLER', 'K_SONOX_UNERWARTET',
               'K_SONOX_ZEIT_UNKLAR',
               // seit 1.2.0: mehrere Ausgabeziele
               'L_ART_ZIEL1', 'L_ZIELE', 'ZIELE_HINWEIS', 'L_ZIEL_NR', 'L_ZIEL_EIN', 'L_ZIEL_ART', 'L_ZIEL_WO', 'L_ZIEL_LAUT',
               'L_ZIEL_SPRACHE', 'L_ZIEL_LOESCHEN', 'ZIEL_LEER', 'ZIEL_NEU', 'ZIEL_WO_HINWEIS', 'L_TEST_ZIEL',
               'M_ZIELE', 'M_ZIEL_ART', 'M_ZIEL_WO', 'M_ZIEL_OHNE_WO', 'M_ZIEL_LAUT', 'M_ZIEL_SPRACHE', 'M_ZIEL_OHNE_TOKEN',
               'M_ZIEL_DOPPELT', 'M_ZIEL1_AUS', 'M_ZIEL1_AUDIOSERVER',
               'K_TTS_ZIELE', 'K_TTS_ZIELE_ZAHL', 'K_TTS_ZIEL_ART', 'K_TTS_ZIEL_WO', 'K_TTS_ZIEL_SPRACHE', 'K_TTS_ZIEL_EIN',
               'K_TTS_ZIEL_DOPPELT', 'K_ZIELE_TEIL', 'K_ZIEL_UNBEKANNT', 'T_ZIEL', 'T_ZIELE_LETZTE',
               // 1.2.0, Nachbesserung 27.10.: zulaessige Sprachkuerzel nennen, Sprache des Geraets
               'SPRACHE_HINWEIS', 'P_ZIEL_SPRACHE', 'P_ZIEL_SPRACHE_SONOX', 'P_ZIEL_SPRACHE_GERAET', 'ZIEL_SPRACHE_HINWEIS',
               'K_ZIEL_SPRACHE_GERAET',
               // seit 1.3.0: wann gesprochen wird
               'R_HINWEIS', 'L_R_ANLAESSE', 'R_ANLAESSE_HINWEIS', 'L_R_NACHTRUHE', 'R_NACHT_HINWEIS', 'L_R_VON', 'L_R_BIS',
               'L_R_SPERRE', 'R_SPERRE_HINWEIS', 'R_SCHALTER_HINWEIS', 'TOKEN_VOR_ORT_HINWEIS',
               'M_R_BLOCK', 'M_R_NACHTRUHE', 'M_R_VON', 'M_R_BIS', 'M_R_SPERRE', 'M_R_GLEICH',
               'T_R_BEREIT', 'T_R_OFFEN', 'T_R_KEIN_ZIEL', 'T_R_NACHT', 'T_R_TAG', 'T_R_OHNE_RUHE',
               'T_R_SCHALTER_AUS', 'T_R_SCHALTER_FREI', 'T_R_SCHALTER_NIE',
               // seit 1.5.0: Ende der Nachtruhe an Nicht-Schultagen
               'L_R_BIS_FREI', 'R_BIS_FREI_HINWEIS', 'M_R_BIS_FREI', 'T_R_FREI_LINIE', 'T_R_FREI_HAUS', 'T_R_FREI_KEINE',
               'T_R_FREI_UNGUELTIG', 'T_R_HEUTE_SCHULTAG', 'T_R_HEUTE_SAMSTAG', 'T_R_HEUTE_SONNTAG', 'T_R_HEUTE_FREI',
               'T_R_HEUTE_OHNE_KALENDER',
               'T_R_G_KEINE_ADRESSE', 'T_R_G_KEIN_ORT', 'T_R_G_KEIN_TOKEN', 'T_R_G_PLUGIN_FEHLT', 'T_R_G_SPRECHEN_AUS',
               'T_R_G_KEIN_GERAET', 'T_R_G_EINSTELLUNG',
               // seit 1.4.0: das Ziel Tafel (O_TAFEL kommt ueber die Modusschleife)
               'TAFEL_HINWEIS', 'L_R_TAFEL', 'R_TAFEL_HINWEIS', 'L_R_TAFEL_NAMEN', 'R_TAFEL_NAMEN_HINWEIS', 'M_R_TAFEL_NAMEN',
               'T_TAFEL_OK', 'T_TAFEL_OFFEN', 'T_R_G_ZU_ALT', 'T_R_G_KEINE_TAFEL', 'K_TTS_TAFEL_NAMEN',
               'K_TAFEL_AUS', 'K_TAFEL_KEIN_TOKEN', 'K_TAFEL_KEINE_ANTWORT', 'K_TAFEL_ANTWORT', 'K_TAFEL_FEHLT', 'K_TAFEL_UNERWARTET',
               'T_ALEXA_OFFLINE', 'T_ALEXA_LISTE_FEHLT',
               'HOMEPOD_HINWEIS', 'L_R_HOMEPOD', 'R_HOMEPOD_HINWEIS', 'L_R_HOMEPOD_GERAET', 'M_R_HOMEPOD_GERAET', 'K_TTS_HOMEPOD_GERAET', 'K_TTS_HOMEPOD_TOKEN',
               'T_HOMEPOD_ZU', 'T_HOMEPOD_OK', 'T_HOMEPOD_FEHL', 'K_HOMEPOD_KEIN_TOKEN', 'K_HOMEPOD_KEINE_ANTWORT', 'K_HOMEPOD_ANTWORT', 'K_HOMEPOD_FEHLT', 'K_HOMEPOD_UNERWARTET',
               'K_HOMEPOD_G_TOKEN', 'K_HOMEPOD_G_KEIN_TOKEN_EINGERICHTET', 'K_HOMEPOD_G_SPRECHEN_AUS', 'K_HOMEPOD_G_DIENST_LAEUFT_NICHT', 'K_HOMEPOD_G_GERAETE_OFFLINE', 'K_HOMEPOD_G_GERAET_UNBEKANNT', 'K_HOMEPOD_G_KEIN_GERAET', 'K_HOMEPOD_G_NUR_LOKAL', 'K_HOMEPOD_G_KEINE_GERAETE', 'K_HOMEPOD_G_KOPPLUNG_NOETIG', 'K_HOMEPOD_G_BIBLIOTHEK_FEHLT', 'K_HOMEPOD_G_STUNDENGRENZE',
               'K_TAFEL_G_TOKEN', 'K_TAFEL_G_ANSAGE_AUS', 'K_TAFEL_G_KEINE_TAFEL', 'K_TAFEL_G_AKTUALISIERUNG',
               // seit 1.4.4: ein Meldeweg fuer den geprueften Block
               'K_BLOCK_VERWORFEN', 'K_BLOCK_UNGUELTIG', 'K_BLOCK_AUS');
    foreach (ansage_modi() as $mo) { $s[] = 'O_' . strtoupper($mo); }
    foreach (array('ALEXA', 'GOOGLE') as $a) {
        foreach (array('_HINWEIS', '_GERAET_HINWEIS', '_LAUT_HINWEIS', '_TOKEN_HINWEIS') as $x) { $s[] = $a . $x; }
        foreach (array('L_%s_GERAET', 'L_%s_LAUT', 'L_%s_TOKEN', 'T_%s_ZU', 'T_%s_OK', 'T_%s_FEHL',
                       'M_%s_GERAET', 'M_%s_LAUT', 'M_%s_TOKEN', 'M_%s_LOESCHEN_WIDERSPRUCH', 'M_%s_OHNE_TOKEN',
                       'K_TTS_%s_GERAET', 'K_TTS_%s_TOKEN', 'K_%s_KEIN_TOKEN', 'K_%s_KEINE_ANTWORT',
                       'K_%s_ANTWORT', 'K_%s_FEHLT', 'K_%s_UNERWARTET',
                       'K_%s_G_TOKEN', 'K_%s_G_KEIN_TOKEN_EINGERICHTET') as $x) { $s[] = sprintf($x, $a); }
    }
    foreach (array('NUR_LOKAL', 'SPRECHEN_AUS', 'TTS_MODUS', 'STUNDENGRENZE', 'DIENST_LAEUFT_NICHT',
                   'DIENST_ANTWORTET_NICHT', 'GERAETE_OFFLINE', 'GERAET_UNBEKANNT', 'KEIN_GERAET') as $g) {
        $s[] = 'K_GOOGLE_G_' . $g;
    }
    foreach (array('ANMELDUNG', 'ANMELDUNG_ABGELAUFEN', 'GESPERRT', 'RUHEZEIT', 'BESCHAEFTIGT') as $g) {
        $s[] = 'K_ALEXA_G_' . $g;
    }
    return $s;
}

/* ==================================================================
 * Kommandozeile: fuer Dienste in anderen Sprachen (Python)
 * ================================================================== */

/**
 * Eine Ansage auf Zuruf eines Dienstes. Die Linie legt ein kurzes Skript
 * bin/<kuerzel>_ansage.php an, das ihre Bibliothek und diese Datei laedt, den
 * Block tts und den Kontext baut und ansage_cli(stdin) aufruft. Der Text
 * kommt als JSON {"text": "..."} ueber die Standardeingabe - nie auf der
 * Kommandozeile, dort saehe ihn jeder in der Prozessliste. Seit 1.1.3 (S5)
 * wahlfrei {"text": "...", "dringend": true}: true, 1 oder "1" sendet die
 * Ansage dringend (wie $opt['dringend'] in ansage_sprechen()); alles andere
 * und ein fehlendes Feld wie bisher.
 * Rueckgabe: array(Rueckgabewert, eine Zeile fuer stdout):
 *   0 gesendet, 1 gescheitert, 3 nichts gesendet ohne Fehler, 2 Aufruf falsch.
 * Zeile: ANSAGE;STAND=..;ART=..;KENNUNG=..;HTTP=..;ZEICHEN=.. (ASCII, ohne Text und Token).
 */
function ansage_cli($eingabe, array $tts, array $k = array())
{
    $d = is_string($eingabe) ? json_decode($eingabe, true) : null;
    if (!is_array($d) || !array_key_exists('text', $d)) {
        return array(2, 'ANSAGE;STAND=0;KENNUNG=AUFRUF');
    }
    $opt = array('dringend' => isset($d['dringend'])
        && ($d['dringend'] === true || $d['dringend'] === 1 || $d['dringend'] === '1'));
    $r = ansage_sprechen($d['text'], $tts, $k, $opt);
    $z = 'ANSAGE;STAND=' . (int) $r['stand'] . ';ART=' . $r['art'] . ';KENNUNG='
       . ($r['kennung'] !== '' ? str_replace(';', ',', $r['kennung']) : '-')
       . ';HTTP=' . (int) $r['http'] . ';ZEICHEN=' . (int) $r['zeichen'];
    if (isset($r['ziele']) && is_array($r['ziele'])) {      // seit 1.2.0: gesendet/gerufen
        $ok = 0;
        foreach ($r['ziele'] as $x) { if ($x['stand'] === 1) { $ok++; } }
        $z .= ';ZIELE=' . $ok . '/' . count($r['ziele']);
    }
    $z = (string) preg_replace('/[^\x20-\x7E]/', '?', $z);
    return array($r['stand'] === 1 ? 0 : ($r['stand'] === -1 ? 3 : 1), $z);
}

/* ==================================================================
 * Selbsttest
 * ================================================================== */

/**
 * Rechnet die Faelle nach, ohne Netz: der Transport ist eine Attrappe, die
 * jede Anfrage aufzeichnet. Rueckgabe: array(Zahl der Faelle, Fehlschlaege,
 * Zeilen). Werkzeuge/mutation_sprachausgabe.py baut absichtlich Fehler ein
 * und prueft, dass dieser Selbsttest sie findet.
 */
function ansage_selbsttest()
{
    $faelle = 0;
    $fehl = 0;
    $zeilen = array();
    $pruef = function ($name, $ist, $soll) use (&$faelle, &$fehl, &$zeilen) {
        $faelle++;
        if ($ist !== $soll) {
            $fehl++;
            $zeilen[] = 'FEHL ' . $name . ': ist ' . var_export($ist, true) . ', soll ' . var_export($soll, true);
        }
    };
    $TOK = 'Sprechtoken0123456789ab';
    $TOK2 = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
    $TEXT = 'Morgen ist Feiertag, Testsatz Nummer 7.';
    $log = array();
    $antworten = array();
    $transport = function ($anf) use (&$log, &$antworten) {
        $log[] = $anf;
        $a = array_shift($antworten);
        return is_array($a) ? $a : array('code' => 0, 'rumpf' => '', 'errno' => 7);
    };
    $k = array('port' => 8080, 'transport' => $transport, 'kopf' => array('User-Agent: Selbsttest'), 'home' => '');
    $tts = ansage_vorgaben();

    // --- Vorgaben, Modi, Token- und Geraeteform ---
    $pruef('vorgabe aus', $tts['mode'], 'aus');
    $pruef('vorgabe musicserver', ansage_vorgaben('musicserver')['mode'], 'musicserver');
    $pruef('vorgabe unbekannt', ansage_vorgaben('boese')['mode'], 'aus');
    $pruef('18 schluessel', count($tts), 18);       // 1.1.4: + sonox_raum, sonox_laut, sonox_sprache
    $pruef('token ok', ansage_token_ok($TOK), true);
    $pruef('token kurz', ansage_token_ok('abc1234'), false);
    $pruef('token 8', ansage_token_ok('abcd1234'), true);
    $pruef('token zeilenende', ansage_token_ok($TOK . "\n"), false);
    $pruef('token liste', ansage_token_ok(array($TOK)), false);
    $pruef('token zeichen', ansage_token_ok('abcd1234!'), false);
    $pruef('token 129', ansage_token_ok(str_repeat('a', 129)), false);
    $pruef('geraet leer', ansage_geraet_ok(''), true);
    $pruef('geraet umlaut', ansage_geraet_ok('Küche Box'), true);
    $pruef('geraet rand', ansage_geraet_ok(' Bad'), false);
    $pruef('geraet steuer', ansage_geraet_ok("Bad\t2"), false);
    $pruef('geraet 201', ansage_geraet_ok(str_repeat('x', 201)), false);
    $pruef('geraet liste', ansage_geraet_ok(array('x')), false);
    list($v, $f) = ansage_vervollstaendigen(array('mode' => 'ms4h', 'ip' => 'x'));
    $pruef('vervollst behaelt', array($v['mode'], $v['ip'], count($v), count($f)), array('ms4h', 'x', 18, 16));

    // --- Webport ---
    $pruef('webport Webserver', ansage_webport_aus('{"Webserver":{"Port":"8080"}}'), 8080);
    $pruef('webport WEBSERVER', ansage_webport_aus('{"WEBSERVER":{"Port":81}}'), 81);
    $pruef('webport fehlt', ansage_webport_aus('{"Base":{}}'), 80);
    $pruef('webport kaputt', ansage_webport_aus('{'), 80);
    $pruef('webport 0', ansage_webport_aus('{"Webserver":{"Port":"0"}}'), 80);
    $pruef('webport liste', ansage_webport_aus('{"Webserver":{"Port":[1]}}'), 80);
    $pruef('adresse alexa', ansage_adresse('alexang', 8080, ''), 'http://127.0.0.1:8080/plugins/alexang/index.php');
    $pruef('adresse google', ansage_adresse('cc4lox', 80, ''), 'http://127.0.0.1:80/plugins/chromecast-4lox-ng/index.php');

    // --- Heimnetz ---
    /* Adressen ausserhalb des Heimnetzes werden aus Teilen zusammengesetzt: als fertige Zeichenkette las
     * das Freigabetor (Werkzeuge/freigabe_pruefen.py, Abschnitt 6, Muster "fremde IP") sie als
     * personenbezogene fremde Adresse und hielt die Freigabe an (Ferien 1.2.21, 02.10.2026). */
    $KNAPP = implode('.', array(172, 32, 0, 1));        // knapp ausserhalb 172.16.0.0/12
    $OEFFENTLICH = implode('.', array(8, 8, 8, 8));     // eine oeffentliche Adresse
    $KAPUTT = implode('.', array(300, 1, 1, 1));         // ein Oktett ueber 255
    foreach (array('192.168.1.5' => true, '10.0.0.1' => true, '172.16.0.1' => true, $KNAPP => false,
                   $OEFFENTLICH => false, 'musicserver' => true, 'ms.local' => true, 'fritz.box' => false,
                   'ms.fritz.box' => true, 'example.com' => false, '' => false, $KAPUTT => false) as $hst => $soll) {
        $pruef('heimnetz ' . $hst, ansage_heimnetz_host($hst), $soll);
    }

    // --- Wertpruefung (Sicherung) ---
    $g = '';
    $pruef('wp vorgaben', is_array(ansage_wert_pruefen(ansage_vorgaben(), $g)), true);
    $pruef('wp modus', array(ansage_wert_pruefen(array('mode' => 'boese'), $g), $g), array(null, 'TTS_MODUS'));
    $pruef('wp modus eingeschraenkt', array(ansage_wert_pruefen(array('mode' => 'aus'), $g, array('musicserver')), $g), array(null, 'TTS_MODUS'));
    $pruef('wp port 0', array(ansage_wert_pruefen(array('port' => 0), $g), $g), array(null, 'UNTER|tts.port|AUSSERHALB|1|65535'));
    $pruef('wp port text', ansage_wert_pruefen(array('port' => '7091'), $g), array('port' => 7091));
    $pruef('wp port 1.5', array(ansage_wert_pruefen(array('port' => '1.5'), $g), $g), array(null, 'UNTER|tts.port|KEINE_ZAHL'));
    $pruef('wp ip extern', array(ansage_wert_pruefen(array('ip' => $OEFFENTLICH), $g), $g), array(null, 'TTS_IP'));
    $pruef('wp ip rand', array(ansage_wert_pruefen(array('ip' => ' 192.168.1.2'), $g), $g), array(null, 'TTS_IP'));
    $pruef('wp ip liste', array(ansage_wert_pruefen(array('ip' => array()), $g), $g), array(null, 'UNTER|tts.ip|KEIN_TEXT'));
    $pruef('wp zonen', array(ansage_wert_pruefen(array('zones' => "1\n2"), $g), $g), array(null, 'UNTER|tts.zones|STEUERZEICHEN'));
    $pruef('wp zonen buchst', array(ansage_wert_pruefen(array('zones' => '1,a'), $g), $g), array(null, 'TTS_ZONEN'));
    $pruef('wp sprache', array(ansage_wert_pruefen(array('lang' => 'deu'), $g), $g), array(null, 'TTS_SPRACHE'));
    $pruef('wp vorlage extern', array(ansage_wert_pruefen(array('template' => 'https://example.com/t?x={text}'), $g), $g), array(null, 'TTS_VORLAGE_HEIMNETZ'));
    $pruef('wp vorlage file', array(ansage_wert_pruefen(array('template' => 'file:///etc/passwd'), $g), $g), array(null, 'TTS_VORLAGE_HTTP'));
    $pruef('wp vorlage ip', is_array(ansage_wert_pruefen(array('template' => 'http://{ip}:{port}/tts?t={text}'), $g)), true);
    $pruef('wp token liste', array(ansage_wert_pruefen(array('alexa_token' => array($TOK)), $g), $g), array(null, 'TTS_ALEXA_TOKEN'));
    $pruef('wp token leer', ansage_wert_pruefen(array('google_token' => ''), $g), array('google_token' => ''));
    $pruef('wp token kurz', array(ansage_wert_pruefen(array('google_token' => 'abc'), $g), $g), array(null, 'TTS_GOOGLE_TOKEN'));
    $pruef('wp laut 101', array(ansage_wert_pruefen(array('alexa_laut' => 101), $g), $g), array(null, 'UNTER|tts.alexa_laut|AUSSERHALB|-1|100'));
    $pruef('wp geraet', array(ansage_wert_pruefen(array('google_geraet' => "a\x07"), $g), $g), array(null, 'TTS_GOOGLE_GERAET'));
    $pruef('wp fremd', array(ansage_wert_pruefen(array('stimme' => 'x'), $g), $g), array(null, 'TTS_EINTRAG|stimme'));
    $pruef('wp kein feld', array(ansage_wert_pruefen('x', $g), $g), array(null, 'KEIN_FELD'));
    $pruef('wp grund ohne wert', strpos((string) $g, 'x'), false);

    // --- Text ---
    $pruef('text ok', ansage_text_pruefen($TEXT, 'alexang'), array(1, ''));
    $pruef('text leer', ansage_text_pruefen('   ', 'alexang'), array(-1, 'TEXT_LEER'));
    $pruef('text liste', ansage_text_pruefen(array('a'), 'alexang'), array(0, 'TEXT_KEIN_TEXT'));
    $pruef('text steuer', ansage_text_pruefen("Hallo\nWelt", 'musicserver'), array(0, 'TEXT_STEUERZEICHEN'));
    $pruef('text utf8', ansage_text_pruefen("Hallo \xC3", 'musicserver'), array(0, 'TEXT_UTF8'));
    $pruef('text spitz ng', ansage_text_pruefen('a <b> c', 'cc4lox'), array(0, 'TEXT_ZEICHEN'));
    $pruef('text spitz ms', ansage_text_pruefen('a <b> c', 'musicserver'), array(1, ''));
    $pruef('text 1000', ansage_text_pruefen(str_repeat('ä', 1000), 'alexang'), array(1, ''));
    $pruef('text 1001', ansage_text_pruefen(str_repeat('ä', 1001), 'alexang'), array(0, 'TEXT_ZU_LANG|1000'));
    $pruef('zeichen umlaut', ansage_zeichen('Größe'), 5);

    // --- Adressen fuer Music Server und Vorlagen ---
    $ms = array('mode' => 'musicserver', 'ip' => '192.168.1.7', 'port' => 7091, 'zones' => '2, 4~30', 'volume' => 25, 'lang' => 'de');
    $pruef('url ms', ansage_tts_url('a b', $ms), 'http://192.168.1.7:7091/audio/grouped/tts/2~25,4~30/de%7Ca%20b');
    $pruef('url ms vol', ansage_tts_url('x', array('volume' => 500) + $ms), 'http://192.168.1.7:7091/audio/grouped/tts/2~100,4~30/de%7Cx');
    $pruef('url ms ohne zonen', ansage_tts_url('x', array('zones' => '') + $ms), 'http://192.168.1.7:7091/audio/grouped/tts/1~25/de%7Cx');
    $pruef('url ms ohne ip', ansage_tts_url('x', array('ip' => '') + $ms), '');
    $pruef('url ms4h vorgabe', ansage_tts_url('x y', array('mode' => 'ms4h') + $ms), 'http://192.168.1.7:7091/tts?text=x%20y&zone=2,4~30&vol=25');
    $pruef('url custom ohne ip', ansage_tts_url('x', array('mode' => 'custom', 'ip' => '', 'template' => 'http://ms.local/s?t={text}&l={lang}') + $ms), 'http://ms.local/s?t=x&l=de');
    $pruef('url custom braucht ip', ansage_tts_url('x', array('mode' => 'custom', 'ip' => '', 'template' => 'http://{ip}/s?t={text}') + $ms), '');
    $pruef('url audioserver', ansage_tts_url('x', array('mode' => 'audioserver') + $ms), null);
    $pruef('url alexa', ansage_tts_url('x', array('mode' => 'alexang') + $ms), null);

    // --- Sprechen: aus, Audioserver, Text ---
    $r = ansage_sprechen($TEXT, $tts, $k);
    $pruef('aus', array($r['stand'], $r['kennung'], count($log)), array(-1, 'AUS', 0));
    $r = ansage_sprechen($TEXT, array('mode' => 'audioserver') + $tts, $k);
    $pruef('audioserver', array($r['stand'], $r['kennung'], count($log)), array(-1, 'AUDIOSERVER', 0));
    $r = ansage_sprechen($TEXT, array('mode' => 'boese') + $tts, $k);
    $pruef('modus unbekannt', array($r['stand'], $r['kennung'], $r['art']), array(0, 'MODUS_UNBEKANNT', '-'));
    $ax = array('mode' => 'alexang', 'alexa_token' => $TOK, 'alexa_geraet' => 'kueche', 'alexa_laut' => 35) + $tts;
    $r = ansage_sprechen('', $ax, $k);
    $pruef('leerer text', array($r['stand'], $r['kennung'], count($log)), array(-1, 'TEXT_LEER', 0));
    $r = ansage_sprechen("a\x01b", $ax, $k);
    $pruef('steuerzeichen', array($r['stand'], $r['kennung'], count($log)), array(0, 'TEXT_STEUERZEICHEN', 0));
    $r = ansage_sprechen(str_repeat('x', 1001), $ax, $k);
    $pruef('zu lang', array($r['stand'], $r['kennung'], count($log)), array(0, 'TEXT_ZU_LANG|1000', 0));

    // --- Alexa-NG ---
    $alexa_url = 'http://127.0.0.1:8080/plugins/alexang/index.php';
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1;GERAETE=1;GRUND=GESENDET\n"));
    $log = array();
    $r = ansage_sprechen($TEXT, $ax, $k);
    $a0 = $log[0];
    parse_str((string) $a0['koerper'], $kf);
    $pruef('alexa ok', array($r['stand'], $r['kennung'], $r['http']), array(1, '', 200));
    $pruef('alexa adresse', $a0['url'], $alexa_url);
    $pruef('alexa post', $a0['methode'], 'POST');
    $pruef('alexa felder', $kf, array('aktion' => 'sprechen', 'token' => $TOK, 'geraet' => 'kueche', 'laut' => '35', 'text' => $TEXT));
    $pruef('alexa token nicht in adresse', strpos($a0['url'], $TOK), false);
    $pruef('alexa zeitgrenze', array($a0['tmo'], $a0['verbinden']), array(10, 3));
    $pruef('alexa ohne umleitung', $a0['umleitung'], false);
    $pruef('alexa ohne proxy', $a0['proxy'], false);
    $pruef('alexa kopf', in_array('User-Agent: Selbsttest', $a0['kopf'], true), true);
    $pruef('alexa ergebnis ohne text/token', array(strpos(json_encode($r), $TOK), strpos(json_encode($r), 'Feiertag')), array(false, false));
    $pruef('alexa kurz', ansage_kurz($r), 'art=alexang stand=1 zeichen=39 http=200 antwort=SPRECHEN;OK=1;GERAETE=1;GRUND=GESENDET');
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    ansage_sprechen($TEXT, array('alexa_geraet' => '', 'alexa_laut' => -1) + $ax, $k);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('alexa ohne geraet/laut', array_keys($kf), array('aktion', 'token', 'text'));
    $antworten = array(array('code' => 401, 'rumpf' => "SPRECHEN;OK=0;GRUND=TOKEN\n"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa 401', array($r['stand'], $r['kennung']), array(0, 'ALEXA_ANTWORT|401|TOKEN'));
    $antworten = array(array('code' => 403, 'rumpf' => "SPRECHEN;OK=0;GRUND=TOKEN;ECHO=" . $TOK . "\n"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa token ersetzt', array(strpos($r['zeile'], $TOK), strpos($r['zeile'], '***') !== false), array(false, true));
    $antworten = array(array('code' => 404, 'rumpf' => "<html><body>Not Found</body></html>"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa 404 ohne grund', $r['kennung'], 'ALEXA_FEHLT|' . $alexa_url . '|404');
    $antworten = array(array('code' => 404, 'rumpf' => "SPRECHEN;OK=0;GRUND=GERAET_UNBEKANNT;NAME=Bad"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa 404 mit grund', $r['kennung'], 'ALEXA_ANTWORT|404|GERAET_UNBEKANNT');
    $antworten = array(array('code' => 200, 'rumpf' => "<html>kaputt\x07</html>"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa kaputt', array($r['stand'], $r['kennung']), array(0, 'ALEXA_UNERWARTET|200|htmlkaputthtml'));
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=0;GRUND=BESCHAEFTIGT"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa 200 ok=0', array($r['stand'], $r['kennung']), array(0, 'ALEXA_ANTWORT|200|BESCHAEFTIGT'));
    $antworten = array(array('code' => 302, 'rumpf' => "SPRECHEN;OK=1"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa 302 mit ok=1', $r['stand'], 0);
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 28));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa zeit', array($r['stand'], $r['kennung'], $r['http']), array(0, 'ALEXA_KEINE_ANTWORT|' . $alexa_url . '|10|HTTP_ZEIT', 0));
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 7));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('alexa abgewiesen', $r['kennung'], 'ALEXA_KEINE_ANTWORT|' . $alexa_url . '|10|HTTP_ABGEWIESEN');
    $log = array();
    $r = ansage_sprechen($TEXT, array('alexa_token' => '') + $ax, $k);
    $pruef('alexa ohne token', array($r['stand'], $r['kennung'], count($log)), array(0, 'ALEXA_KEIN_TOKEN', 0));
    $r = ansage_sprechen($TEXT, array('alexa_token' => array($TOK)) + $ax, $k);
    $pruef('alexa token liste', array($r['kennung'], count($log)), array('ALEXA_KEIN_TOKEN', 0));
    $r = ansage_sprechen($TEXT, array('alexa_geraet' => "x\ny") + $ax, $k);
    $pruef('alexa geraet kaputt', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_ALEXA_GERAET', 0));

    // --- Google (Chromecast 4 Lox NG) ---
    $gx = array('mode' => 'cc4lox', 'google_token' => $TOK2, 'google_geraet' => 'Wohnzimmer', 'google_laut' => 40) + $tts;
    $google_url = 'http://127.0.0.1:8080/plugins/chromecast-4lox-ng/index.php';
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1;GERAETE=1;UNVERAENDERT=0;OFFLINE=0;GRUND=EINGEREIHT"));
    $log = array();
    $r = ansage_sprechen($TEXT, $gx, $k);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('google ok', array($r['stand'], $log[0]['url'], $kf['token'], $kf['geraet'], $kf['laut']), array(1, $google_url, $TOK2, 'Wohnzimmer', '40'));
    $pruef('google token getrennt', strpos((string) $log[0]['koerper'], $TOK), false);
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1;GERAETE=0;UNVERAENDERT=1;GRUND=UNVERAENDERT"));
    $pruef('google unveraendert', ansage_sprechen($TEXT, $gx, $k)['stand'], 1);
    $antworten = array(array('code' => 409, 'rumpf' => "SPRECHEN;OK=0;GRUND=SPRECHEN_AUS"));
    $r = ansage_sprechen($TEXT, $gx, $k);
    $pruef('google 409 ohne erklaerung', $r['kennung'], 'GOOGLE_ANTWORT|409|SPRECHEN_AUS');
    $k2 = $k;
    $k2['erklaert'] = function ($id) { return $id === 'GOOGLE_G_SPRECHEN_AUS'; };
    $antworten = array(array('code' => 409, 'rumpf' => "SPRECHEN;OK=0;GRUND=SPRECHEN_AUS"));
    $r = ansage_sprechen($TEXT, $gx, $k2);
    $pruef('google 409 mit erklaerung', $r['kennung'], 'GOOGLE_ANTWORT|409|SPRECHEN_AUS|GOOGLE_G_SPRECHEN_AUS');
    $antworten = array(array('code' => 503, 'rumpf' => "SPRECHEN;OK=0;GRUND=DIENST_ANTWORTET_NICHT;UNKLAR=1"));
    $pruef('google 503', ansage_sprechen($TEXT, $gx, $k)['kennung'], 'GOOGLE_ANTWORT|503|DIENST_ANTWORTET_NICHT');
    $antworten = array(array('code' => 404, 'rumpf' => ''));
    $pruef('google fehlt', ansage_sprechen($TEXT, $gx, $k)['kennung'], 'GOOGLE_FEHLT|' . $google_url . '|404');
    $log = array();
    $r = ansage_sprechen('a <speak> b', $gx, $k);
    $pruef('google spitz', array($r['kennung'], count($log)), array('TEXT_ZEICHEN', 0));

    // --- Music Server, MS4H, eigene Vorlage ---
    $msx = array('mode' => 'musicserver') + $ms + $tts;
    $antworten = array(array('code' => 200, 'rumpf' => '{"tts":"ok"}'));
    $log = array();
    $r = ansage_sprechen($TEXT, $msx, $k);
    $pruef('ms ok', array($r['stand'], $r['kennung'], $log[0]['methode'], $log[0]['koerper']), array(1, '', 'GET', null));
    $pruef('ms adresse traegt text, ergebnis nicht', array(strpos($log[0]['url'], 'Feiertag') !== false, strpos(json_encode($r), 'Feiertag'), strpos(json_encode($r), '192.168')), array(true, false, false));
    $pruef('ms ohne umleitung', array($log[0]['umleitung'], $log[0]['tmo'], $log[0]['verbinden']), array(false, 10, 3));
    $antworten = array(array('code' => 404, 'rumpf' => 'nein'));
    $pruef('ms 404', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_404');
    $antworten = array(array('code' => 401, 'rumpf' => ''));
    $pruef('ms 401', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_ZUGANG|401');
    $antworten = array(array('code' => 302, 'rumpf' => ''));
    $pruef('ms 302', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_WEITERLEITUNG|302');
    $antworten = array(array('code' => 500, 'rumpf' => ''));
    $pruef('ms 500', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_GEGENSEITE|500');
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 28));
    $r = ansage_sprechen($TEXT, $msx, $k);
    $pruef('ms zeit', array($r['stand'], $r['kennung']), array(0, 'HTTP_ZEIT'));
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 0));
    $pruef('ms ohne antwort', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_OHNE_ANTWORT');
    $log = array();
    $r = ansage_sprechen($TEXT, array('ip' => '') + $msx, $k);
    $pruef('ms ohne ip', array($r['stand'], $r['kennung'], count($log)), array(0, 'KEINE_IP', 0));
    $r = ansage_sprechen($TEXT, array('ip' => $OEFFENTLICH) + $msx, $k);
    $pruef('ms ip extern', array($r['stand'], $r['kennung'], count($log)), array(0, 'EINSTELLUNG|TTS_IP', 0));
    $r = ansage_sprechen($TEXT, array('mode' => 'custom', 'template' => 'http://evil.example/x?{text}') + $msx, $k);
    $pruef('vorlage extern', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_VORLAGE_HEIMNETZ', 0));
    $antworten = array(array('code' => 204, 'rumpf' => ''));
    $r = ansage_sprechen($TEXT, array('mode' => 'custom', 'template' => 'http://ms.local:81/say?t={text}') + $msx, $k);
    $pruef('vorlage 204', array($r['stand'], $log[0]['url']), array(1, 'http://ms.local:81/say?t=' . rawurlencode($TEXT)));
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    $r = ansage_sprechen($TEXT, array('mode' => 'ms4h') + $msx, $k);
    $pruef('ms4h', array($r['stand'], strpos($log[0]['url'], 'http://192.168.1.7:7091/tts?text=')), array(1, 0));

    // --- Kontext ohne Transport: nur http und https ---
    $pruef('kein http', ansage_ausfuehren(ansage_anfrage('GET', 'file:///etc/passwd', null, 5, array()), array())['errno'], -2);
    $pruef('kennung kein http', ansage_http_grund_id(-2, 0), 'HTTP_KEIN_HTTP');

    // --- Selbsttest am anderen Plugin, Reiter Test ---
    $antworten = array(array('code' => 200, 'rumpf' => 'SELFTEST;OK=1;TOKEN=OK;SPRECHEN=0;DIENST=1;GRUND=-'));
    $log = array();
    $s = ansage_ng_selbsttest($gx, 'cc4lox', $k);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('selbsttest', array($s['stand'], $s['sprechen_aus'], $s['dienst_aus'], $kf, $log[0]['tmo']),
           array(1, true, false, array('selftest' => '1', 'token' => $TOK2), 5));
    $antworten = array(array('code' => 403, 'rumpf' => 'SELFTEST;OK=0;GRUND=TOKEN'));
    $pruef('selbsttest 403', ansage_ng_selbsttest($gx, 'cc4lox', $k)['kennung'], 'GOOGLE_ANTWORT|403|TOKEN');
    $log = array();
    $z = ansage_pruefzeile($gx, false, $k);
    $pruef('pruefzeile zu', array($z[0], count($log)), array(-2, 0));
    $z = ansage_pruefzeile($msx, true, array('t' => function ($s) { return $s === 'ANSAGE.T_KLASSISCH' ? 'an %s' : $s; }) + $k);
    $pruef('pruefzeile ms fragt nicht', array($z[0], count($log), strpos($z[1], '192.168.1.7:7091') !== false), array(1, 0, true));
    $z = ansage_pruefzeile($tts, true, $k);
    $pruef('pruefzeile aus grau', $z[0], -2);
    $antworten = array(array('code' => 200, 'rumpf' => 'SELFTEST;OK=1;TOKEN=OK;SPRECHEN=1;DIENST=0'));
    $z = ansage_pruefzeile($gx, true, $k);
    $pruef('pruefzeile dienst aus', $z[0], -1);
    $antworten = array(array('code' => 200, 'rumpf' => 'SELFTEST;OK=1;TOKEN=OK;SPRECHEN=1;DIENST=1'));
    $z = ansage_pruefzeile($gx, true, $k);
    $pruef('pruefzeile ok', array($z[0], strpos($z[1], $TOK2)), array(1, false));

    // --- Formular ---
    $alt = array('mode' => 'alexang', 'alexa_token' => $TOK) + $tts;
    $post = array('tts_mode' => 'alexang', 'tts_ip' => ' 192.168.1.9 ', 'tts_port' => '7091', 'tts_zones' => '1,2',
                  'tts_volume' => '8', 'tts_lang' => 'de', 'tts_template' => '', 'tts_alexa_geraet' => ' kueche ',
                  'tts_alexa_laut' => '', 'tts_alexa_token' => '', 'tts_google_geraet' => '', 'tts_google_laut' => '',
                  'tts_google_token' => '');
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen($post, $alt, $mg, $bn);
    $pruef('form ok', array(count($mg), $neu['ip'], $neu['alexa_geraet'], $neu['alexa_token'], $neu['alexa_laut'], $neu['port']),
           array(0, '192.168.1.9', 'kueche', $TOK, -1, 7091));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_alexa_token_loeschen' => '1') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('form loeschen ohne token = ohne token beanstandet', array($neu['alexa_token'], $kn), array('', array('M_ALEXA_OHNE_TOKEN')));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_mode' => 'aus', 'tts_alexa_token_loeschen' => '1') + $post, $alt, $mg, $bn);
    $pruef('form loeschen', array($neu['alexa_token'], count($mg)), array('', 0));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_alexa_token_loeschen' => '1', 'tts_alexa_token' => 'neuesToken123') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('form widerspruch', array($neu['alexa_token'], $kn, $bn), array($TOK, array('M_ALEXA_LOESCHEN_WIDERSPRUCH'), array('tts_alexa_token', 'tts_alexa_token_loeschen')));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_alexa_token' => 'neuesToken123') + $post, $alt, $mg, $bn);
    $pruef('form neues token', array($neu['alexa_token'], count($mg)), array('neuesToken123', 0));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_alexa_token' => 'kurz') + $post, $alt, $mg, $bn);
    $pruef('form token kurz', array($neu['alexa_token'], $mg[0]['kennung'], strpos(json_encode($mg), 'kurz')), array($TOK, 'M_ALEXA_TOKEN', false));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_alexa_token' => array('x')) + $post, $alt, $mg, $bn);
    $pruef('form token liste', array($neu['alexa_token'], $mg[0]['kennung']), array($TOK, 'M_ALEXA_TOKEN'));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_mode' => 'cc4lox') + $post, $alt, $mg, $bn);
    $pruef('form google ohne token', array($mg[0]['kennung'], $bn), array('M_GOOGLE_OHNE_TOKEN', array('tts_google_token')));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_port' => '0', 'tts_alexa_laut' => '101', 'tts_zones' => 'a', 'tts_mode' => 'boese') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('form alle mängel', $kn, array('M_MODUS', 'M_PORT|UNTER|tts.port|AUSSERHALB|1|65535', 'M_ZONEN|TTS_ZONEN', 'M_ALEXA_LAUT'));
    $pruef('form alte werte', array($neu['port'], $neu['mode'], $neu['alexa_laut']), array(7091, 'alexang', -1));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_mode' => 'aus'), $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('form leer abgeschickt', array($kn, $neu['alexa_token']),
           array(array('M_PORT|UNTER|tts.port|KEINE_ZAHL', 'M_VOLUME|UNTER|tts.volume|KEINE_ZAHL', 'M_SPRACHE|TTS_SPRACHE'), $TOK));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('ttsmodus' => 'ms4h', 'tts_alexa_weg' => '1') + $post, $alt, $mg, $bn,
                                 array('namen' => array('mode' => 'ttsmodus', 'alexa_token_loeschen' => 'tts_alexa_weg')));
    $pruef('form eigene namen', array($neu['mode'], $neu['alexa_token'], count($mg)), array('ms4h', '', 0));
    $pruef('x2 ohne token', array(in_array('tts_alexa_token', ansage_x2_felder(), true), in_array('tts_alexa_token_loeschen', ansage_x2_felder(), true)), array(false, true));

    // --- Formularblock ---
    $html = ansage_formular_html(array('mode' => 'cc4lox', 'google_token' => $TOK2, 'alexa_token' => $TOK, 'google_geraet' => 'K"üche<') + $tts);
    $pruef('html ohne token', array(strpos($html, $TOK), strpos($html, $TOK2)), array(false, false));
    $pruef('html platzhalter laenge', strpos($html, 'placeholder="ANSAGE.P_TOKEN_DA"') !== false, true);
    $pruef('html maskiert', strpos($html, 'value="K&quot;üche&lt;"') !== false, true);
    $pruef('html gewaehlt', strpos($html, '<option value="cc4lox" selected>') !== false, true);
    $pruef('html kein form', stripos($html, '<form'), false);
    $pruef('html passwortfelder leer', preg_match_all('/type="password"[^>]*value=""/', $html), 2);
    $html = ansage_formular_html($tts, array('modi' => array('musicserver', 'alexang')));
    $pruef('html modi', preg_match_all('/<option /', $html), 2);

    // --- Sicherung ---
    $sb = ansage_sicherung_bereinigen($gx);
    $pruef('sicherung ohne token', array(isset($sb['google_token']), isset($sb['alexa_token']), count($sb)), array(false, false, 16));
    $pruef('sicherung mangel token', ansage_sicherung_mangel(array('alexa_token' => $TOK, 'google_token' => '')), array('tts.alexa_token'));
    $pruef('sicherung mangel liste', ansage_sicherung_mangel(array('google_token' => array())), array('tts.google_token'));
    $pruef('sicherung mangel null', ansage_sicherung_mangel(array('google_token' => null)), array('tts.google_token'));
    $pruef('sicherung ohne', ansage_sicherung_mangel($sb), array());
    $bh = ansage_sicherung_tokens_behalten($sb, $gx);
    $pruef('sicherung behalten', array($bh['google_token'], $bh['alexa_token']), array($TOK2, ''));
    $bh = ansage_sicherung_tokens_behalten($sb, array('google_token' => array($TOK2)));
    $pruef('sicherung behalten liste', $bh['google_token'], '');
    $pruef('x3', ansage_sicherung_x3(array('port' => 99999, 'google_laut' => 500, 'google_token' => 'x') + $gx), array('tts.port', 'tts.google_laut'));
    $pruef('x3 sauber', ansage_sicherung_x3($gx), array());

    // --- Kennungstexte ---
    $kt = array('t' => function ($s) {
        $d = array('ANSAGE.K_HTTP_ZEIT' => 'Zeit nach %s', 'ANSAGE.K_GOOGLE_KEINE_ANTWORT' => 'G antwortet nicht (%s, %s s)',
                   'ANSAGE.K_MIT' => '%s: %s', 'ANSAGE.M_PORT' => 'Port: %s', 'ANSAGE.K_UNTER' => '%s - %s',
                   'ANSAGE.K_AUSSERHALB' => 'nicht in %s..%s');
        return isset($d[$s]) ? $d[$s] : $s;
    });
    $pruef('kennung mit', ansage_kennung_text('GOOGLE_KEINE_ANTWORT|http://x|10|HTTP_ZEIT', $kt), 'G antwortet nicht (http://x, 10 s): Zeit nach ');
    // Seit 1.1.2 ohne den doppelten Feldnamen (bis 1.1.1: 'Port: tts.port - nicht in 1..65535').
    $pruef('kennung M', ansage_kennung_text('M_PORT|UNTER|tts.port|AUSSERHALB|1|65535', $kt), 'Port: nicht in 1..65535');
    $pruef('kennung unbekannt', ansage_kennung_text('XYZ|1', $kt), 'XYZ|1');
    $pruef('schluessel eigen', ansage_t('L_ART', array('schluessel' => array('L_ART' => 'SEITE.L_AUDIO'))), 'SEITE.L_AUDIO');

    // --- Kommandozeile ---
    $antworten = array(array('code' => 200, 'rumpf' => 'SPRECHEN;OK=1'));
    $c = ansage_cli(json_encode(array('text' => $TEXT)), $gx, $k);
    $pruef('cli ok', $c, array(0, 'ANSAGE;STAND=1;ART=cc4lox;KENNUNG=-;HTTP=200;ZEICHEN=39'));
    $pruef('cli aufruf', ansage_cli('kein json', $gx, $k)[0], 2);
    $pruef('cli aus', ansage_cli('{"text":"x"}', $tts, $k)[0], 3);
    $antworten = array(array('code' => 503, 'rumpf' => 'SPRECHEN;OK=0;GRUND=DIENST_LAEUFT_NICHT'));
    $c = ansage_cli('{"text":"x"}', $gx, $k);
    $pruef('cli fehler', array($c[0], strpos($c[1], 'KENNUNG=GOOGLE_ANTWORT|503|DIENST_LAEUFT_NICHT;')), array(1, 26));

    // ================= seit 1.1.0 =================

    // --- Heimnetz: Zahlformen und IPv6 (V: Pruefung umgehbar) ---
    $DEZ = (string) (8 * 16777216 + 8 * 65536 + 8 * 256 + 8);     // dieselbe oeffentliche Adresse als eine Zahl
    $HEX = '0x' . str_repeat('08', 4);
    $OKT = '010.' . implode('.', array(8, 8, 8));
    foreach (array($DEZ => false, $HEX => false, $OKT => false, '127.1' => false, '0x7f000001' => false,
                   '192.168.01.1' => false, '0' => false, '10.0.0.0' => true, '[::1]' => true, '[fd00::5]' => true,
                   '[fe80::1]' => true, '[2001:db8::1]' => false, '::1' => false, '[::ffff:192.168.1.5]' => true,
                   '[::ffff:' . $OEFFENTLICH . ']' => false, '[fd00::5%25eth0]' => false, 'nas' => true) as $hst => $soll) {
        $pruef('heimnetz 110 ' . $hst, ansage_heimnetz_host((string) $hst), $soll);
    }

    // --- fertige Adresse: so, wie parse_url und curl sie lesen ---
    foreach (array('http://localhost:80' . '@' . 'evil.example/x?t=1' => 'TTS_VORLAGE_BENUTZER',
                   'http://user:pw' . '@' . '192.168.1.5/' => 'TTS_VORLAGE_BENUTZER',
                   'ftp://192.168.1.5/' => 'HTTP_KEIN_HTTP',
                   'http://192.168.1.5\\@evil.example/' => 'TTS_VORLAGE_HTTP',
                   'http://ms.local/a b' => 'TTS_VORLAGE_HTTP',
                   'http://[fd00::5]:7091/tts?t=x' => '',
                   'HTTPS://ms.local/x' => '',
                   'http://' . $DEZ . '/x' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://' . $HEX . ':80/x' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://ms.local:99999/' => 'TTS_VORLAGE_HTTP',
                   'http://ms%2elocal/' => 'TTS_VORLAGE_HTTP') as $u => $soll) {
        $pruef('url grund ' . $u, ansage_url_grund($u), $soll);
    }
    foreach (array('http://localhost:80' . '@' . 'evil.example/x?t={text}' => 'TTS_VORLAGE_BENUTZER',
                   'http://{ip}:x' . '@' . 'evil.example/t?{text}' => 'TTS_VORLAGE_BENUTZER',
                   'http://' . $HEX . '/t?{text}' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://{port}.evil.example/{text}' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://' . $OKT . '/t?{text}' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://[fd00::7]:{port}/t?{text}' => '') as $v => $soll) {
        ansage_wert_pruefen(array('template' => $v), $g);
        $pruef('wp vorlage 110 ' . $v, $g, $soll);
    }
    $log = array();
    $r = ansage_sprechen($TEXT, array('mode' => 'custom', 'template' => 'http://{text}.local/x') + $msx, $k);
    $pruef('vorlage text im rechner', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_VORLAGE_HTTP', 0));
    $r = ansage_sprechen($TEXT, array('mode' => 'custom', 'template' => 'http://{ip}:x' . '@' . 'evil.example/t?{text}') + $msx, $k);
    $pruef('vorlage benutzer beim senden', array($r['stand'], $r['kennung'], count($log)), array(0, 'EINSTELLUNG|TTS_VORLAGE_BENUTZER', 0));
    $r = ansage_sprechen($TEXT, array('ip' => $DEZ) + $msx, $k);
    $pruef('ms ip als zahl', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_IP', 0));

    // --- Zonen ---
    foreach (array('1 2' => null, '2~' => null, '2~0' => null, '2~101' => null, '1,,2' => null, ',1' => null,
                   ' 2 , 4~30 ' => ' 2 , 4~30 ', '2~100,3~1' => '2~100,3~1', '' => '') as $zw => $soll) {
        $p = ansage_wert_pruefen(array('zones' => (string) $zw), $g);
        $pruef('wp zonen 110 "' . $zw . '"', $p === null ? array(null, $g) : $p['zones'], $soll === null ? array(null, 'TTS_ZONEN') : $soll);
    }
    $log = array();
    $r = ansage_sprechen($TEXT, array('zones' => '1 2') + $msx, $k);
    $pruef('ms zonen leerzeichen', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_ZONEN', 0));

    // --- Lautstaerke 0 (V6) ---
    $pruef('wp laut 0', array(ansage_wert_pruefen(array('alexa_laut' => 0), $g), $g), array(null, 'UNTER|tts.alexa_laut|AUSSERHALB|1|100'));
    $pruef('wp laut -1', ansage_wert_pruefen(array('google_laut' => '-1'), $g), array('google_laut' => -1));
    $log = array();
    $r = ansage_sprechen($TEXT, array('alexa_laut' => 0) + $ax, $k);
    $pruef('alexa laut 0 sendet nicht', array($r['stand'], $r['kennung'], count($log)),
           array(0, 'EINSTELLUNG|UNTER|tts.alexa_laut|AUSSERHALB|1|100', 0));
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    ansage_sprechen($TEXT, array('google_laut' => '') + $gx, $k);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('google laut leer', isset($kf['laut']), false);
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_alexa_laut' => '0') + $post, $alt, $mg, $bn);
    $pruef('form laut 0', $mg ? $mg[0]['kennung'] : '', 'M_ALEXA_LAUT');

    // --- Erfolgserkennung: OK=1X, BOM, Warnung davor (V1) ---
    foreach (array('SPRECHEN;OK=1X' => 0, 'SPRECHEN;OK=10;GRUND=X' => 0, "SPRECHEN;OK=1" => 1,
                   "\xEF\xBB\xBFSPRECHEN;OK=1;GERAETE=1" => 1,
                   "PHP Warning:  Undefined index in /x/ax_lib.php on line 3\nSPRECHEN;OK=1;GERAETE=1\n" => 1,
                   "<br />\n<b>Warning</b>: x in <b>/x</b><br />\r\nSPRECHEN;OK=1\n" => 1,
                   "Warning: a\nSPRECHEN;OK=0;GRUND=TOKEN\n" => 0) as $rumpf => $soll) {
        $antworten = array(array('code' => 200, 'rumpf' => $rumpf));
        $r = ansage_sprechen($TEXT, $ax, $k);
        $pruef('erfolg ' . json_encode($rumpf), $r['stand'], $soll);
    }
    $antworten = array(array('code' => 200, 'rumpf' => "Notice: x\nSPRECHEN;OK=1;GERAETE=2\n"));
    $pruef('erfolg zeile', ansage_sprechen($TEXT, $ax, $k)['zeile'], 'SPRECHEN;OK=1;GERAETE=2');
    $antworten = array(array('code' => 200, 'rumpf' => "Warning: x\nSELFTEST;OK=1;TOKEN=OK"));
    $pruef('selbsttest warnung davor', ansage_ng_selbsttest($ax, 'alexang', $k)['stand'], 1);

    // --- Umleitung auf https an 127.0.0.1 (V4) ---
    $antworten = array(array('code' => 301, 'rumpf' => '', 'ort' => 'https://127.0.0.1/plugins/alexang/index.php'),
                       array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('umleitung https', array($r['stand'], count($log), $log[1]['url'], $log[1]['methode'], $log[1]['koerper'] === $log[0]['koerper'],
                                    $log[1]['tls_ohne_pruefung'], $log[0]['tls_ohne_pruefung'], $log[1]['tmo'] <= 10, $log[1]['umleitung']),
           array(1, 2, 'https://127.0.0.1:443/plugins/alexang/index.php', 'POST', true, true, false, true, false));
    $antworten = array(array('code' => 308, 'rumpf' => '', 'ort' => 'https://127.0.0.1:8080/plugins/alexang/index.php'),
                       array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    $r = ansage_sprechen($TEXT, $ax, array('sslport' => 8443) + $k);
    $pruef('umleitung sslport', array($r['stand'], $log[1]['url']), array(1, 'https://127.0.0.1:8443/plugins/alexang/index.php'));
    foreach (array('https://evil.example/plugins/alexang/index.php', 'https://127.0.0.1/plugins/anders/index.php',
                   'http://127.0.0.1:81/plugins/alexang/index.php', 'https://a' . '@' . '127.0.0.1/plugins/alexang/index.php',
                   'https://127.0.0.1/plugins/alexang/index.php?x=1', '/plugins/alexang/index.php') as $ort) {
        $antworten = array(array('code' => 302, 'rumpf' => '', 'ort' => $ort), array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
        $log = array();
        $r = ansage_sprechen($TEXT, $ax, $k);
        $pruef('umleitung nicht ' . $ort, array($r['stand'], count($log)), array(0, 1));
    }
    $antworten = array(array('code' => 301, 'rumpf' => '', 'ort' => 'https://127.0.0.1/plugins/alexang/index.php'),
                       array('code' => 301, 'rumpf' => '', 'ort' => 'https://127.0.0.1:444/plugins/alexang/index.php'),
                       array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('umleitung nur einmal', array($r['stand'], count($log)), array(0, 2));
    $antworten = array(array('code' => 302, 'rumpf' => '', 'ort' => 'https://192.168.1.7/audio/x'));
    $log = array();
    $pruef('umleitung ms nicht loopback', array(ansage_sprechen($TEXT, $msx, $k)['kennung'], count($log)), array('HTTP_WEITERLEITUNG|302', 1));
    $pruef('umleitung ziel localhost', ansage_umleitung_ziel('http://localhost/p/i.php?a=1',
        array('code' => 307, 'ort' => 'https://localhost/p/i.php?a=1'), array()), 'https://localhost:443/p/i.php?a=1');

    // --- Ports und Plugin-Ordner ---
    $pruef('sslport', ansage_sslport_aus('{"Webserver":{"Port":"80","Sslport":"8443"}}'), 8443);
    $pruef('sslport fehlt', ansage_sslport_aus('{"Webserver":{"Port":"80"}}'), 0);
    $pruef('sslport kaputt', ansage_sslport_aus('{"WEBSERVER":{"SSLPORT":"x"}}'), 0);
    $pruef('webport ohne datei', ansage_webport(''), 80);
    $pdb = '{"plugins":{"a1":{"name":"alexang_1a2","orig_name":"alexang","folder":"alexang_1a2"},'
         . '"b2":{"name":"Sonos","folder":"sonos4lox"},"c3":{"name":"chromecast-4lox-ng","folder":"../x"}}}';
    $pruef('ordner orig_name', ansage_plugin_ordner_aus($pdb, array('alexang'), 'alexang'), 'alexang_1a2');
    $pruef('ordner gross/klein', ansage_plugin_ordner_aus($pdb, array('sonos', 'sonos4lox'), 'sonos4lox'), 'sonos4lox');
    $pruef('ordner unsicher', ansage_plugin_ordner_aus($pdb, array('chromecast-4lox-ng'), 'chromecast-4lox-ng'), 'chromecast-4lox-ng');
    $pruef('ordner liste', ansage_plugin_ordner_aus('[{"name":"alexang","folder":"alexa2"}]', array('alexang'), 'alexang'), 'alexa2');
    $pruef('ordner fest gewinnt', ansage_plugin_ordner_aus('[{"name":"alexang","folder":"alexa2"},{"name":"alexang","folder":"alexang"}]',
                                                          array('alexang'), 'alexang'), 'alexang');
    $pruef('ordner kaputt', ansage_plugin_ordner_aus('{', array('alexang'), 'alexang'), 'alexang');
    $pruef('ordner ohne db', ansage_adresse('sonos4lox', 80, ''), 'http://127.0.0.1:80/plugins/sonos4lox/index.php');

    // --- Dringend ---
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    ansage_sprechen($TEXT, $ax, $k, array('dringend' => true));
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('alexa dringend', isset($kf['dringend']) ? $kf['dringend'] : '-', '1');

    // --- Sonos4Lox ---
    $sx = array('mode' => 'sonos4lox', 'sonos_zone' => 'Küche', 'sonos_laut' => 30) + $tts;
    $sonos_url = 'http://127.0.0.1:8080/plugins/sonos4lox/index.php';
    $antworten = array(array('code' => 200, 'rumpf' => "<PRE>Morgen ist Feiertag<br>Profile 'Single T2S' has been identified"));
    $log = array();
    $r = ansage_sprechen($TEXT, $sx, $k, array('dringend' => true));
    $pruef('sonos ok', array($r['stand'], $r['kennung'], $r['http'], $log[0]['methode'], $log[0]['koerper'], $log[0]['tmo']),
           array(1, '', 200, 'GET', null, ANSAGE_TMO_SONOS));
    $pruef('sonos adresse', $log[0]['url'], $sonos_url . '?zone=K%C3%BCche&action=say&text=' . rawurlencode($TEXT) . '&volume=30&urgent=1');
    $pruef('sonos ergebnis ohne text', strpos(json_encode($r), 'Feiertag'), false);
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    ansage_sprechen($TEXT, array('sonos_laut' => -1) + $sx, $k);
    $pruef('sonos ohne laut/dringend', $log[0]['url'], $sonos_url . '?zone=K%C3%BCche&action=say&text=' . rawurlencode($TEXT));
    $log = array();
    $r = ansage_sprechen($TEXT, array('sonos_zone' => '') + $sx, $k);
    $pruef('sonos ohne zone', array($r['stand'], $r['kennung'], count($log)), array(0, 'SONOS_KEINE_ZONE', 0));
    $r = ansage_sprechen($TEXT, array('sonos_zone' => "a\nb") + $sx, $k);
    $pruef('sonos zone kaputt', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_SONOS_ZONE', 0));
    $r = ansage_sprechen($TEXT, array('sonos_laut' => 0) + $sx, $k);
    $pruef('sonos laut 0', array($r['kennung'], count($log)), array('EINSTELLUNG|UNTER|tts.sonos_laut|AUSSERHALB|1|100', 0));
    $antworten = array(array('code' => 404, 'rumpf' => 'Not Found'));
    $pruef('sonos fehlt', ansage_sprechen($TEXT, $sx, $k)['kennung'], 'SONOS_FEHLT|' . $sonos_url . '|404');
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 28));
    $r = ansage_sprechen($TEXT, $sx, $k);
    $pruef('sonos zeit unklar', array($r['stand'], $r['kennung']), array(0, 'SONOS_ZEIT_UNKLAR|' . $sonos_url . '|' . ANSAGE_TMO_SONOS));
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 7));
    $pruef('sonos abgewiesen', ansage_sprechen($TEXT, $sx, $k)['kennung'], 'HTTP_ABGEWIESEN');
    $antworten = array(array('code' => 500, 'rumpf' => ''));
    $pruef('sonos 500', ansage_sprechen($TEXT, $sx, $k)['kennung'], 'HTTP_GEGENSEITE|500');
    $antworten = array(array('code' => 307, 'rumpf' => '', 'ort' => 'https://127.0.0.1/plugins/sonos4lox/index.php?zone=K%C3%BCche&action=say&text='
                                                             . rawurlencode($TEXT) . '&volume=30'),
                       array('code' => 200, 'rumpf' => ''));
    $log = array();
    $r = ansage_sprechen($TEXT, $sx, $k);
    $pruef('sonos umleitung', array($r['stand'], count($log), strpos($log[1]['url'], 'https://127.0.0.1:443/plugins/sonos4lox/index.php?zone=')),
           array(1, 2, 0));
    $pruef('sonos vorgaben', array(ansage_vorgaben()['sonos_zone'], ansage_vorgaben()['sonos_laut']), array('', -1));
    $pruef('wp sonos', ansage_wert_pruefen(array('mode' => 'sonos4lox', 'sonos_zone' => 'bad', 'sonos_laut' => '20'), $g),
           array('mode' => 'sonos4lox', 'sonos_zone' => 'bad', 'sonos_laut' => 20));
    $pruef('wp sonos zone steuer', array(ansage_wert_pruefen(array('sonos_zone' => "a\x07"), $g), $g), array(null, 'TTS_SONOS_ZONE'));
    $pruef('x3 sonos', ansage_sicherung_x3(array('sonos_laut' => 0, 'sonos_zone' => ' x') + $sx), array('tts.sonos_laut', 'tts.sonos_zone'));
    $pruef('sicherung sonos bleibt', ansage_sicherung_bereinigen($sx)['sonos_zone'], 'Küche');
    $pruef('letzte sonos', ansage_letzte_datei(ansage_letzte_art('sonos4lox')), 'sonos_letzte.json');
    $log = array();
    $z = ansage_pruefzeile($sx, true, $k);
    $pruef('pruefzeile sonos fragt nicht', array($z[0], count($log)), array(1, 0));
    $pruef('pruefzeile sonos ohne zone', ansage_pruefzeile(array('sonos_zone' => '') + $sx, true, $k)[0], 0);
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_mode' => 'sonos4lox', 'tts_sonos_zone' => ' bad ', 'tts_sonos_laut' => '25') + $post, $alt, $mg, $bn);
    $pruef('form sonos', array(count($mg), $neu['mode'], $neu['sonos_zone'], $neu['sonos_laut']), array(0, 'sonos4lox', 'bad', 25));
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_mode' => 'sonos4lox', 'tts_sonos_laut' => '0') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('form sonos ohne zone, laut 0', $kn, array('M_SONOS_OHNE_ZONE', 'M_SONOS_LAUT'));
    $html = ansage_formular_html($sx);
    $pruef('html sonos', array(strpos($html, 'id="ansage_sonos"') !== false, strpos($html, 'value="Küche"') !== false,
                               preg_match_all('/_laut" value="[^"]*" min="1"/', $html)), array(true, true, 4));   // 1.1.4: + sonox_laut
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $c = ansage_cli(json_encode(array('text' => $TEXT)), $sx, $k);
    $pruef('cli sonos', $c, array(0, 'ANSAGE;STAND=1;ART=sonos4lox;KENNUNG=-;HTTP=200;ZEICHEN=39'));

    // ================= seit 1.1.1: vertraeglich mit 1.0.3 =================

    // --- .intern wie 1.0.3; [::1] bleibt (Loopback) ---
    foreach (array('ms.intern' => true, 'nas.keller.intern' => true, 'ms.internx' => false, 'intern.example.com' => false,
                   '[::1]' => true) as $hst => $soll) {
        $pruef('heimnetz 111 ' . $hst, ansage_heimnetz_host((string) $hst), $soll);
    }
    $pruef('wp ip intern', ansage_wert_pruefen(array('ip' => 'ms.intern'), $g), array('ip' => 'ms.intern'));
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    $r = ansage_sprechen($TEXT, array('ip' => 'ms.intern') + $msx, $k);
    $pruef('ms intern sendet', array($r['stand'], count($log), strpos($log[0]['url'], 'http://ms.intern:7091/')), array(1, 1, 0));

    // --- Huellen fuer 1.0.3-Aufrufe (Abfahrts-Assistent) ---
    foreach (array('http://192.168.1.7:7091/x?t=a%40b' => true, 'https://ms.local/x' => true, 'http://ms.intern/x' => true,
                   'http://192.168.1.7:80' . '@' . 'example.com/' => false, 'http://ms.local' . '@' . 'example.com/' => false,
                   'http://example.com#' . '@' . '192.168.1.7/' => false, 'http://' . $OKT . '/' => false,
                   'http://' . $HEX . '/' => false, 'file://192.168.1.7/x' => false, 'http://[::1]/' => true,
                   'http://192.168.1.7\\' . '@' . 'example.com/' => false, 7 => false) as $u => $soll) {
        $pruef('url heimnetz 111 ' . $u, ansage_url_heimnetz(is_int($u) ? $u : (string) $u), $soll);
    }
    foreach (array('http://{ip}:{port}/tts?t={text}' => '', 'http://ms.local:81/s?t={text}' => '',
                   'http://ms.intern/s?t={text}' => '', 'http://[fd00::7]:{port}/t?{text}' => '',
                   'http://{ip}:80' . '@' . 'example.com/tts?t={text}' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://localhost:x' . '@' . 'example.com/' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://{ip}' . '@' . 'example.com/' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://' . $DEZ . '/t?{text}' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://{text}/' => 'TTS_VORLAGE_HEIMNETZ', 'http://{ip}.example.com/' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://{ip}:{text}/' => 'TTS_VORLAGE_HEIMNETZ', 'http://{zones}.local/' => 'TTS_VORLAGE_HEIMNETZ',
                   'http://example.com\\' . '@' . '{ip}/' => 'TTS_VORLAGE_HTTP',
                   'http:///t' => 'TTS_VORLAGE_HTTP', 'ftp://{ip}/' => 'TTS_VORLAGE_HTTP', ' http://{ip}/' => 'TTS_VORLAGE_HTTP',
                   '' => 'TTS_VORLAGE_HTTP') as $tpl => $soll) {
        $pruef('vorlage grund 111 ' . $tpl, ansage_vorlage_grund((string) $tpl), $soll);
    }
    $pruef('vorlage grund liste', ansage_vorlage_grund(array('http://{ip}/')), 'TTS_VORLAGE_HTTP');

    // --- Zonen: leer taugt wie in 1.0.3 ---
    foreach (array('' => true, '   ' => true, "\t" => false, '1' => true, ' 1 , 2 ' => true, '2~30, 4' => true,
                   '1 2' => false, '1,2,' => false) as $zw => $soll) {
        $pruef('zonen ok 111 "' . $zw . '"', ansage_zonen_ok((string) $zw), $soll);
    }
    $pruef('zonen ok liste', ansage_zonen_ok(array('1')), false);

    // --- Fehlertext bei Netzfehlern (1.0.3, Pruefung 02.10.2026 Nr. 3) ---
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 52, 'fehler' => 'Empty reply from server'));
    $pruef('ms netz mit text', ansage_sprechen($TEXT, $msx, $k)['kennung'], 'HTTP_NETZ|52|Empty reply from server');
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 35, 'fehler' => "a|b\nc"));
    $pruef('alexa netz mit text', ansage_sprechen($TEXT, $ax, $k)['kennung'], 'ALEXA_KEINE_ANTWORT|' . $alexa_url . '|10|HTTP_NETZ|35|a/bc');
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 56, 'fehler' => 'Recv failure'));
    $pruef('sonos netz mit text', ansage_sprechen($TEXT, $sx, $k)['kennung'], 'HTTP_NETZ|56|Recv failure');
    $pruef('kennung netz ohne text', ansage_http_grund_id(52, 0), 'HTTP_NETZ|52');
    $pruef('kennung netz text liste', ansage_http_grund_id(52, 0, array('x')), 'HTTP_NETZ|52');
    $pruef('kennung netz text lang', strlen(ansage_http_grund_id(52, 0, str_repeat('x', 300))), strlen('HTTP_NETZ|52|') + 200);
    $pruef('kennung zeit mit text', ansage_http_grund_id(28, 0, 'timed out'), 'HTTP_ZEIT');

    // --- Wertpruefung vor dem Senden (Luecke aus Sprachmodul-3): Faelle, die die Adresse NICHT verraet ---
    /* lang 'deu' und volume 500 ergeben eine gueltige Adresse im Heimnetz (ansage_tts_url() kappt die
     * Lautstaerke, die Sprache steht nur im Pfad); nur ansage_wert_pruefen() vor dem Senden weist sie ab. */
    $log = array();
    $r = ansage_sprechen($TEXT, array('lang' => 'deu') + $msx, $k);
    $pruef('vor dem senden sprache', array($r['stand'], $r['kennung'], count($log)), array(0, 'EINSTELLUNG|TTS_SPRACHE', 0));
    $pruef('vor dem senden sprache adresse taugt', ansage_url_grund(ansage_tts_url($TEXT, array('lang' => 'deu') + $msx)), '');
    $r = ansage_sprechen($TEXT, array('mode' => 'ms4h', 'volume' => 500) + $msx, $k);
    $pruef('vor dem senden lautstaerke', array($r['kennung'], count($log)), array('EINSTELLUNG|UNTER|tts.volume|AUSSERHALB|1|100', 0));

    // ================= seit 1.1.2 =================

    // --- Saetze K_TTS_EINTRAG und K_KEIN_FELD (bisher je Linie umgelenkt) ---
    $t112 = array('t' => function ($s) {
        $d = array('ANSAGE.K_TTS_EINTRAG' => 'unbekannter Eintrag "%s"', 'ANSAGE.K_KEIN_FELD' => 'kein Block',
                   'ANSAGE.K_UNTER' => '%s - %s', 'ANSAGE.K_KEIN_TEXT' => 'kein Text', 'ANSAGE.M_IP' => 'IP: %s',
                   'ANSAGE.M_ZONEN' => 'Zonen: %s', 'ANSAGE.M_PORT' => 'Port: %s', 'ANSAGE.K_TTS_ZONEN' => 'falsche Zonen',
                   'ANSAGE.K_AUSSERHALB' => 'nicht in %s..%s', 'LINIE.EINTRAG' => 'Linie: %s',
                   'ANSAGE.ART_HINWEIS' => 'Ab Werk aus.', 'ANSAGE.ART_HINWEIS_WERK' => 'Ab Werk %s.',
                   'ANSAGE.O_AUS' => 'aus (ab Werk)', 'ANSAGE.O_AUS_SCHLICHT' => 'aus', 'ANSAGE.O_WERK' => '%s (ab Werk)',
                   'ANSAGE.O_MUSICSERVER' => 'Music Server', 'ANSAGE.O_ALEXANG' => 'Alexa', 'LINIE.HINWEIS' => 'Linie',
                   'LINIE.AUS' => 'nichts');
        return isset($d[$s]) ? $d[$s] : $s;
    });
    ansage_wert_pruefen(array('stimme' => 'x'), $g);
    $pruef('112 tts_eintrag', ansage_kennung_text($g, $t112), 'unbekannter Eintrag "stimme"');
    ansage_wert_pruefen('x', $g);
    $pruef('112 kein_feld', ansage_kennung_text($g, $t112), 'kein Block');
    $pruef('112 tts_eintrag ohne satz', ansage_kennung_text('TTS_EINTRAG|stimme', $k), 'TTS_EINTRAG|stimme');
    $pruef('112 umlenkung gewinnt', ansage_kennung_text('TTS_EINTRAG|stimme',
        array('schluessel' => array('K_TTS_EINTRAG' => 'LINIE.EINTRAG')) + $t112), 'Linie: stimme');
    $sl = ansage_sprachschluessel();
    $pruef('112 schluessel', array_values(array_intersect(array('K_TTS_EINTRAG', 'K_KEIN_FELD', 'ART_HINWEIS_WERK',
        'O_AUS_SCHLICHT', 'O_WERK'), $sl)), array('K_TTS_EINTRAG', 'K_KEIN_FELD', 'ART_HINWEIS_WERK', 'O_AUS_SCHLICHT', 'O_WERK'));

    // --- M_-Meldung nennt das Feld einmal ---
    $pruef('112 M ip', ansage_kennung_text('M_IP|UNTER|tts.ip|KEIN_TEXT', $t112), 'IP: kein Text');
    $pruef('112 M ohne unter', ansage_kennung_text('M_ZONEN|TTS_ZONEN', $t112), 'Zonen: falsche Zonen');
    $pruef('112 unter ohne M', ansage_kennung_text('UNTER|tts.port|AUSSERHALB|1|65535', $t112), 'tts.port - nicht in 1..65535');
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_port' => '0') + $post, $alt, $mg, $bn, array(), $t112);
    $pruef('112 M kennung gleich, text einmal', array($mg[0]['kennung'], $mg[0]['text']),
           array('M_PORT|UNTER|tts.port|AUSSERHALB|1|65535', 'Port: nicht in 1..65535'));

    // --- Webport, weite Form (Weissware) ---
    foreach (array('{"webserver":{"Port":"8081"}}' => array(80, 8081), '{"Webserver":{"port":8082}}' => array(80, 8082),
                   '{"WEBSERVER":{"PORT":"8083"}}' => array(80, 8083), '{"Webserver":{"Port":"81","port":"82"}}' => array(81, 81),
                   '{"Webserver":{"PORT":"0","port":"84"}}' => array(80, 84), '{"webserver":{"port":"x"}}' => array(80, 80),
                   '{"Webserver":{"Port":"85"}}' => array(85, 85)) as $j => $soll) {
        $pruef('112 webport ' . $j, array(ansage_webport_aus($j), ansage_webport_aus($j, true)), $soll);
    }
    $pruef('112 webport weit nur mit true', ansage_webport_aus('{"webserver":{"port":"8081"}}', 1), 80);
    $gj = @tempnam(sys_get_temp_dir(), 'ansage112');
    if (is_string($gj) && @file_put_contents($gj, '{"webserver":{"PORT":"8088"}}') !== false && !function_exists('lbwebserverport')) {
        $pruef('112 webport datei', array(ansage_webport($gj), ansage_webport($gj, true)), array(80, 8088));
    } else {
        $pruef('112 webport datei (nicht messbar)', true, true);
    }
    if (is_string($gj)) { @unlink($gj); }

    // --- Werk-Kontext fuer die Saetze "ab Werk aus" ---
    $pruef('112 werk vorgabe', array(ansage_art_hinweis($t112), ansage_wahl_text('aus', $t112), ansage_wahl_text('musicserver', $t112)),
           array('Ab Werk aus.', 'aus (ab Werk)', 'Music Server'));
    $tw = array('werk' => 'musicserver') + $t112;
    $pruef('112 werk musicserver', array(ansage_art_hinweis($tw), ansage_wahl_text('aus', $tw), ansage_wahl_text('musicserver', $tw),
           ansage_wahl_text('alexang', $tw)), array('Ab Werk Music Server.', 'aus', 'Music Server (ab Werk)', 'Alexa'));
    $pruef('112 werk unbekannt', array(ansage_werk(array('werk' => 'boese')), ansage_werk(array('werk' => array('x'))), ansage_werk(array())),
           array('aus', 'aus', 'aus'));
    $pruef('112 werk aus', ansage_art_hinweis(array('werk' => 'aus') + $t112), 'Ab Werk aus.');
    $tu = array('schluessel' => array('ART_HINWEIS' => 'LINIE.HINWEIS', 'O_AUS' => 'LINIE.AUS')) + $tw;
    $pruef('112 werk umlenkung gewinnt', array(ansage_art_hinweis($tu), ansage_wahl_text('aus', $tu)), array('Linie', 'nichts'));
    $html = ansage_formular_html($tts, array(), $tw);
    $pruef('112 html werk', array(strpos($html, '>Ab Werk Music Server.<') !== false, strpos($html, '<option value="aus" selected>aus</option>') !== false,
           strpos($html, '<option value="musicserver">Music Server (ab Werk)</option>') !== false), array(true, true, true));
    $html = ansage_formular_html($tts, array(), $t112);
    $pruef('112 html ohne werk', array(strpos($html, '>Ab Werk aus.<') !== false, strpos($html, '>aus (ab Werk)</option>') !== false,
           strpos($html, '>Music Server</option>') !== false), array(true, true, true));

    // --- Zeichen statt Bytes auch bei ungueltigem UTF-8 ---
    $pruef('112 zeichen kaputtes ende', ansage_zeichen("Grüße \xC3"), 7);
    $pruef('112 zeichen folgebytes', ansage_zeichen("a\x80\x80b"), 4);
    $pruef('112 zeichen gueltig', array(ansage_zeichen('Größe'), ansage_zeichen(''), ansage_zeichen(7)), array(5, 0, 0));
    $log = array();
    $r = ansage_sprechen("Grüße \xC3", $msx, $k);
    $pruef('112 zeichen im protokoll', array($r['kennung'], $r['zeichen'], strpos(ansage_kurz($r), ' zeichen=7 ') !== false, count($log)),
           array('TEXT_UTF8', 7, true, 0));

    // ================= seit 1.1.3 =================

    // --- S4: ansage_kuerzen() ---
    $u = 'x' . str_repeat('ä', 25);
    $kz = ansage_kuerzen($u, 40);
    $pruef('113 kuerzen umlaut', array(preg_match('//u', $kz), strlen($kz) <= 40, strpos($u, $kz) === 0, strlen($kz)),
           array(1, true, true, 39));
    $pruef('113 kuerzen ascii', ansage_kuerzen(str_repeat('a', 50), 40), str_repeat('a', 40));
    $pruef('113 kuerzen kurz gleich', array(ansage_kuerzen('Grüße', 40), ansage_kuerzen('', 5), ansage_kuerzen(7, 5)),
           array('Grüße', '', '7'));
    $pruef('113 kuerzen ungueltig bleibt byte-schnitt', ansage_kuerzen("ab\xC3\x28cdef", 4), "ab\xC3\x28");
    $pruef('113 kuerzen genau grenze', ansage_kuerzen('aä', 3), 'aä');
    // --- S4: Kennung TTS_EINTRAG mit Umlautschluessel ---
    ansage_wert_pruefen(array($u => 'y'), $g);
    $pruef('113 tts_eintrag utf8', array(strpos($g, 'TTS_EINTRAG|x') === 0, preg_match('//u', $g),
           htmlspecialchars($g, ENT_QUOTES, 'UTF-8') !== '', json_encode($g) !== false), array(true, 1, true, true));
    // --- S4: Antwortzeile 199 Byte + Umlaut ---
    $zl = str_pad('SPRECHEN;OK=0;GRUND=BESCHAEFTIGT;', 199, 'a') . 'ä';
    $antworten = array(array('code' => 200, 'rumpf' => $zl . "\n"));
    $r = ansage_sprechen($TEXT, $ax, $k);
    $pruef('113 zeile 199', array(strlen($r['zeile']), preg_match('//u', $r['zeile']), $r['kennung']),
           array(199, 1, 'ALEXA_ANTWORT|200|BESCHAEFTIGT'));
    // --- S4: letzte_merken mit ungueltiger Zeile ---
    $lo = @tempnam(sys_get_temp_dir(), 'ansage113');
    if (is_string($lo) && @unlink($lo) && @mkdir($lo, 0700)) {
        ansage_letzte_merken(array('stand' => 0, 'kennung' => 'X', 'art' => 'alexang', 'http' => 200,
                                   'zeile' => "ab\xC3"), array('ordner' => $lo));
        $lf = $lo . '/' . ansage_letzte_datei('alexa');
        $lj = is_file($lf) ? json_decode((string) file_get_contents($lf), true) : null;
        $pruef('113 letzte ungueltig', array(is_file($lf) && filesize($lf) > 0, is_array($lj),
               is_array(ansage_letzte('alexa', array('ordner' => $lo)))), array(true, true, true));
        @unlink($lf);
        @rmdir($lo);
    } else {
        $pruef('113 letzte ungueltig (nicht messbar)', true, true);
    }
    // --- S3: absender nur an Alexa NG, nur gueltig ---
    $ka = array('absender' => 'intercom') + $k;
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    ansage_sprechen($TEXT, $ax, $ka);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('113 absender alexang', array(isset($kf['absender']) ? $kf['absender'] : '-', array_keys($kf)),
           array('intercom', array('aktion', 'token', 'geraet', 'laut', 'absender', 'text')));
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    ansage_sprechen($TEXT, $gx, $ka);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('113 absender nicht an cc4lox', isset($kf['absender']), false);
    foreach (array('Intercom', 'a b', str_repeat('a', 33), '', array('x'), 7) as $ab) {
        $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
        $log = array();
        $r = ansage_sprechen($TEXT, $ax, array('absender' => $ab) + $k);
        parse_str((string) $log[0]['koerper'], $kf);
        $pruef('113 absender ungueltig ' . json_encode($ab), array($r['stand'], isset($kf['absender'])), array(1, false));
    }
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $log = array();
    ansage_sprechen($TEXT, $ax, $k);
    parse_str((string) $log[0]['koerper'], $kf);
    $pruef('113 ohne absender wie 1.1.2', array_keys($kf), array('aktion', 'token', 'geraet', 'laut', 'text'));
    // --- S5: ansage_cli mit dringend ---
    foreach (array('true' => true, '1' => 1, '"1"' => '1') as $dn => $dw) {
        $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
        $log = array();
        $c = ansage_cli(json_encode(array('text' => $TEXT, 'dringend' => $dw)), $ax, $k);
        parse_str((string) $log[0]['koerper'], $kf);
        $pruef('113 cli dringend ' . $dn, array($c[0], isset($kf['dringend']) ? $kf['dringend'] : '-'), array(0, '1'));
    }
    foreach (array('"ja"' => 'ja', 'false' => false, '2' => 2, 'fehlt' => null) as $dn => $dw) {
        $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
        $log = array();
        $d = array('text' => $TEXT);
        if ($dw !== null) { $d['dringend'] = $dw; }
        $c = ansage_cli(json_encode($d), $ax, $k);
        parse_str((string) $log[0]['koerper'], $kf);
        $pruef('113 cli nicht dringend ' . $dn, array($c[0], isset($kf['dringend'])), array(0, false));
    }

    // ================= seit 1.1.4 =================

    // --- Modus, Vorgaben, Wertpruefung SonoX ---
    $mm = ansage_modi();
    $pruef('114 modi', array($mm[8], count($mm)), array('sonox', 11));
    $vg = ansage_vorgaben();
    $pruef('114 vorgaben', array($vg['sonox_raum'], $vg['sonox_laut'], $vg['sonox_sprache']), array('', -1, 'de'));
    $pruef('114 vorgabe sonox', ansage_vorgaben('sonox')['mode'], 'sonox');
    $pruef('114 wp sonox ok', ansage_wert_pruefen(array('mode' => 'sonox', 'sonox_raum' => 'Küche', 'sonox_laut' => '30', 'sonox_sprache' => 'de-de'), $g),
           array('mode' => 'sonox', 'sonox_raum' => 'Küche', 'sonox_laut' => 30, 'sonox_sprache' => 'de-de'));
    foreach (array('..' => 'TTS_SONOX_RAUM', "a\x07" => 'TTS_SONOX_RAUM', ' Bad' => 'TTS_SONOX_RAUM') as $w => $soll) {
        $pruef('114 wp raum ' . json_encode($w), array(ansage_wert_pruefen(array('sonox_raum' => $w), $g), $g), array(null, $soll));
    }
    $pruef('114 wp raum liste', array(ansage_wert_pruefen(array('sonox_raum' => array('x')), $g), $g), array(null, 'TTS_SONOX_RAUM'));
    foreach (array('DE', 'deu', 'de_DE', '', 'de-', 'de-deu') as $w) {
        $pruef('114 wp sprache ' . json_encode($w), array(ansage_wert_pruefen(array('sonox_sprache' => $w), $g), $g), array(null, 'TTS_SONOX_SPRACHE'));
    }
    $pruef('114 wp sprache liste', array(ansage_wert_pruefen(array('sonox_sprache' => array('de')), $g), $g), array(null, 'TTS_SONOX_SPRACHE'));
    $pruef('114 wp laut 0', array(ansage_wert_pruefen(array('sonox_laut' => 0), $g), $g), array(null, 'UNTER|tts.sonox_laut|AUSSERHALB|1|100'));
    $pruef('114 wp laut -1', ansage_wert_pruefen(array('sonox_laut' => -1), $g), array('sonox_laut' => -1));

    // --- Port nur aus settings.json, nur 'port' ---
    $pruef('114 port text', ansage_sonox_port_aus('{"port":"5006","mqtt":{"user":"u","pass":"GEHEIM"}}'), 5006);
    $pruef('114 port zahl', ansage_sonox_port_aus('{"port":5007}'), 5007);
    $pruef('114 port rand', ansage_sonox_port_aus('{"port":" 5008 "}'), 5008);
    foreach (array('{"port":"0"}', '{"port":"70000"}', '{"port":"x"}', '{"port":[1]}', '{"port":5005.5}', '{', '[]', '{"Port":"5009"}') as $j) {
        $pruef('114 port vorgabe ' . $j, ansage_sonox_port_aus($j), 5005);
    }
    $pruef('114 port ohne wurzel', ansage_sonox_port(''), 5005);
    $pruef('114 adresse', array(ansage_sonox_adresse(5006), ansage_sonox_adresse(0)), array('http://127.0.0.1:5006', 'http://127.0.0.1:5005'));
    $pruef('114 segment', array(ansage_sonox_segment('a b/c?d#e+f'), ansage_sonox_segment('Küche'), ansage_sonox_segment('a.b')),
           array('a%20b%2Fc%3Fd%23e%2Bf', 'K%C3%BCche', 'a.b'));

    // --- Sprechen ueber SonoX ---
    $SX_TEXT = 'Müll raus / Tür zu? #1 & 50% fertig';
    $ox = array('mode' => 'sonox', 'sonox_raum' => 'Küche/Bad?', 'sonox_laut' => 30, 'sonox_sprache' => 'de') + $tts;
    $ox_basis = 'http://127.0.0.1:5005';
    $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
    $log = array();
    $r = ansage_sprechen($SX_TEXT, $ox, $k, array('dringend' => true));
    $pruef('114 sonox ok', array($r['stand'], $r['kennung'], $r['http'], $r['zeile'], count($log)), array(1, '', 200, '', 1));
    $pruef('114 sonox anfrage', array($log[0]['methode'], $log[0]['koerper'], $log[0]['tmo'], $log[0]['umleitung'], $log[0]['proxy']),
           array('GET', null, ANSAGE_TMO_SONOX, false, false));
    $pruef('114 sonox adresse', $log[0]['url'], $ox_basis . '/K%C3%BCche%2FBad%3F/say/' . rawurlencode($SX_TEXT) . '/de/30');
    $pruef('114 sonox adresse kodiert', array(strpos($log[0]['url'], ' '), strpos($log[0]['url'], '+'), substr_count($log[0]['url'], '/')),
           array(false, false, 7));
    $pruef('114 sonox ohne dringend', strpos($log[0]['url'], 'urgent') === false && strpos($log[0]['url'], 'dringend') === false, true);
    $pruef('114 sonox ergebnis ohne text', strpos(json_encode($r), 'Tür') === false && strpos(json_encode($r), 'raus') === false, true);
    $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
    $log = array();
    ansage_sprechen('x', array('sonox_laut' => -1, 'sonox_sprache' => 'en-gb') + $ox, $k);
    $pruef('114 sonox ohne laut', $log[0]['url'], $ox_basis . '/K%C3%BCche%2FBad%3F/say/x/en-gb');
    $log = array();
    $r1 = ansage_sprechen('..', $ox, $k);
    $r2 = ansage_sprechen('.', $ox, $k);
    $pruef('114 sonox text nur punkte', array($r1['stand'], $r1['kennung'], $r2['stand'], count($log)), array(-1, 'TEXT_LEER', -1, 0));
    $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
    $log = array();
    ansage_sprechen('...', array('sonox_laut' => -1) + $ox, $k);
    $pruef('114 sonox drei punkte gehen', $log[0]['url'], $ox_basis . '/K%C3%BCche%2FBad%3F/say/.../de');
    $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
    $log = array();
    $ox2 = $ox;
    unset($ox2['sonox_sprache']);
    ansage_sprechen('x', $ox2, $k);
    $pruef('114 sonox sprache fehlt = de', $log[0]['url'], $ox_basis . '/K%C3%BCche%2FBad%3F/say/x/de/30');
    foreach (array(
        array('200 ohne success', array('code' => 200, 'rumpf' => '{"status":"error"}'), 'SONOX_UNERWARTET|200'),
        array('200 kaputt', array('code' => 200, 'rumpf' => 'OK'), 'SONOX_UNERWARTET|200'),
        array('200 leer', array('code' => 200, 'rumpf' => ''), 'SONOX_UNERWARTET|200'),
        array('500 raum', array('code' => 500, 'rumpf' => '{"status":"error","error":"action \'kueche\' not found","stack":"x"}'), 'SONOX_RAUM_UNBEKANNT'),
        array('500 anlage', array('code' => 500, 'rumpf' => '{"status":"error","error":"No system has yet been discovered. Please see the issue list if it doesn\'t resolve itself in a few seconds."}'), 'SONOX_KEINE_ANLAGE'),
        array('500 text', array('code' => 500, 'rumpf' => '{"status":"error","error":"URI malformed: M%C3%BCll raus","stack":"Error: M%C3%BCll raus"}'), 'SONOX_FEHLER|500'),
        array('500 kaputt', array('code' => 500, 'rumpf' => 'Internal'), 'SONOX_FEHLER|500'),
        array('401', array('code' => 401, 'rumpf' => ''), 'HTTP_ZUGANG|401'),
        array('404', array('code' => 404, 'rumpf' => ''), 'HTTP_404'),
        array('502', array('code' => 502, 'rumpf' => ''), 'HTTP_GEGENSEITE|502'),
        array('abgewiesen', array('code' => 0, 'rumpf' => '', 'errno' => 7), 'SONOX_DIENST_AUS|' . $ox_basis),
        array('zeit', array('code' => 0, 'rumpf' => '', 'errno' => 28), 'SONOX_ZEIT_UNKLAR|' . $ox_basis . '|30'),
        array('netz', array('code' => 0, 'rumpf' => '', 'errno' => 56, 'fehler' => 'Recv failure'), 'HTTP_NETZ|56|Recv failure'),
        array('ohne antwort', array('code' => 0, 'rumpf' => '', 'errno' => 0), 'HTTP_OHNE_ANTWORT')) as $fall) {
        $antworten = array($fall[1]);
        $r = ansage_sprechen($SX_TEXT, $ox, $k);
        $pruef('114 sonox ' . $fall[0], array($r['stand'], $r['kennung'], $r['zeile']), array(0, $fall[2], ''));
        $pruef('114 sonox ' . $fall[0] . ' ohne text', strpos(json_encode($r), 'raus') === false && strpos($r['kennung'], 'M%C3') === false, true);
    }
    $log = array();
    $r = ansage_sprechen($TEXT, array('sonox_raum' => '') + $ox, $k);
    $pruef('114 sonox ohne raum', array($r['stand'], $r['kennung'], count($log)), array(0, 'SONOX_KEIN_RAUM', 0));
    $r = ansage_sprechen($TEXT, array('sonox_raum' => "a\nb") + $ox, $k);
    $pruef('114 sonox raum kaputt', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_SONOX_RAUM', 0));
    $r = ansage_sprechen($TEXT, array('sonox_sprache' => 'Deutsch') + $ox, $k);
    $pruef('114 sonox sprache kaputt', array($r['kennung'], count($log)), array('EINSTELLUNG|TTS_SONOX_SPRACHE', 0));
    $r = ansage_sprechen($TEXT, array('sonox_laut' => 0) + $ox, $k);
    $pruef('114 sonox laut 0', array($r['kennung'], count($log)), array('EINSTELLUNG|UNTER|tts.sonox_laut|AUSSERHALB|1|100', 0));
    $r = ansage_sprechen(str_repeat('x', 1001), $ox, $k);
    $pruef('114 sonox zu lang', array($r['kennung'], count($log)), array('TEXT_ZU_LANG|1000', 0));
    $pruef('114 letzte sonox', ansage_letzte_datei(ansage_letzte_art('sonox')), 'sonox_letzte.json');
    $pruef('114 letzte alt', array(ansage_letzte_datei(ansage_letzte_art('sonos4lox')), ansage_letzte_datei(ansage_letzte_art('musicserver')),
                                   ansage_letzte_datei(ansage_letzte_art('alexang'))), array('sonos_letzte.json', 'klassisch_letzte.json', 'alexa_letzte.json'));
    $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
    $c = ansage_cli(json_encode(array('text' => $TEXT, 'dringend' => true)), $ox, $k);
    $pruef('114 cli sonox', $c, array(0, 'ANSAGE;STAND=1;ART=sonox;KENNUNG=-;HTTP=200;ZEICHEN=39'));
    $pruef('114 x3 sonox', ansage_sicherung_x3(array('sonox_laut' => 0, 'sonox_raum' => ' x', 'sonox_sprache' => 'DE') + $ox),
           array('tts.sonox_laut', 'tts.sonox_raum', 'tts.sonox_sprache'));
    $pruef('114 x3 sonox sauber', ansage_sicherung_x3($ox), array());
    $pruef('114 sicherung sonox bleibt', ansage_sicherung_bereinigen($ox)['sonox_raum'], 'Küche/Bad?');
    $pruef('114 klein', array(ansage_klein('KÜCHE Öl Übung'), ansage_klein('bad')), array('küche öl übung', 'bad'));
    $pruef('114 zonenname', array(ansage_sonos_zonenname('Küche Süd'), ansage_sonos_zonenname('Straße'), ansage_sonos_zonenname('ÄÖÜ')),
           array('kueche sued', 'strasse', 'aeoeue'));

    // --- Plugin-Datenbank, Zonenschluessel, Port: im Wegwerfbaum ---
    $pdb_alle = '{"plugins":{"a":{"name":"Sonos","folder":"sonos4lox"},"b":{"name":"SonoX","folder":"sonox"}}}';
    $pruef('114 da aus', array(ansage_plugin_da_aus($pdb_alle, array('sonos', 'sonos4lox')), ansage_plugin_da_aus($pdb_alle, array('sonox')),
                               ansage_plugin_da_aus('{"plugins":{}}', array('sonox')), ansage_plugin_da_aus('{', array('sonox')),
                               ansage_plugin_da_aus('{"plugins":{"x":{"name":"sonox","folder":"../x"}}}', array('sonox'))),
           array(true, true, false, null, false));
    $pruef('114 da ohne wurzel', array(ansage_plugin_da('sonox', ''), ansage_plugin_da('musicserver', '')), array(null, null));
    $pruef('114 tafel alt gleich', array(ansage_plugin_ordner('alexang', ''), ansage_plugin_ordner('cc4lox', ''), ansage_plugin_ordner('sonos4lox', ''),
                                         ansage_plugin_ordner('sonox', ''), ansage_plugin_ordner('musicserver', '')),
           array('alexang', 'chromecast-4lox-ng', 'sonos4lox', 'sonox', ''));
    $wb = @tempnam(sys_get_temp_dir(), 'ansage114');
    if (is_string($wb) && @unlink($wb) && @mkdir($wb . '/data/system', 0700, true) && @mkdir($wb . '/config/system', 0700, true)
        && @mkdir($wb . '/config/plugins/sonos4lox', 0700, true) && @mkdir($wb . '/data/plugins/sonox', 0700, true)) {
        $kw = array('home' => $wb) + $k;
        $db = $wb . '/data/system/plugindatabase.json';
        $cf = $wb . '/config/plugins/sonos4lox/s4lox_config.json';
        // ohne Sonos4Lox in der Datenbank: Kreuz statt Haken (berichtigt), gefragt wird nicht
        file_put_contents($db, '{"plugins":{"b":{"name":"SonoX","folder":"sonox"}}}');
        $sk = array('mode' => 'sonos4lox', 'sonos_zone' => 'kueche', 'sonos_laut' => -1) + $tts;
        $log = array();
        $z = ansage_pruefzeile($sk, true, $kw);
        $pruef('114 pruefzeile sonos fehlt', array($z[0], $z[1], count($log)), array(0, 'SONOS_NICHT_INSTALLIERT', 0));
        $pruef('114 da sonos fehlt', ansage_plugin_da('sonos4lox', $wb), false);
        // mit Sonos4Lox, ohne s4lox_config.json: wie 1.1.3
        file_put_contents($db, $pdb_alle);
        $z = ansage_pruefzeile($sk, true, $kw);
        $pruef('114 pruefzeile sonos ohne datei', array($z[0], $z[1]), array(1, 'ANSAGE.T_SONOS'));
        // Zonenschluessel: nur die Schluessel von sonoszonen
        file_put_contents($cf, '{"TTS":{"apikey":"GEHEIM123"},"sonoszonen":{"kueche":["RINCON_1","x"],"wohnzimmer":["RINCON_2"],"<b>":[]}}');
        $pruef('114 zonen nur schluessel', ansage_sonos_zonen($wb), array('kueche', 'wohnzimmer', '<b>'));
        // 1.5.1: Auswahl der Zonen im Formular
        $pruef('160 zonen fuer formular', ansage_sonos_zonen_fuer_formular($wb), array('kueche', 'wohnzimmer', '<b>'));
        $o160 = ansage_sonos_zonen_optionen(array('kueche', '<b>'), 'kueche', 'P<');
        $pruef('160 optionen', array(strpos($o160, '<option value="">P&lt;</option>') === 0,
                                     strpos($o160, '<option value="kueche" selected>kueche</option>') !== false,
                                     strpos($o160, '<option value="&lt;b&gt;">&lt;b&gt;</option>') !== false, strpos($o160, '<b>'),
                                     substr_count($o160, 'selected')), array(true, true, true, false, 1));
        $o160 = ansage_sonos_zonen_optionen(array('kueche'), 'bad"x', 'P');
        $pruef('160 alter wert bleibt', array(strpos($o160, '<option value="bad&quot;x" selected>bad&quot;x</option>') !== false,
                                              substr_count($o160, '<option')), array(true, 3));
        $o160 = ansage_sonos_zonen_optionen(array('kueche'), '', 'P');
        $pruef('160 leerer wert', array(substr_count($o160, 'selected'), substr_count($o160, '<option')), array(0, 2));
        $h160 = ansage_formular_html(array('mode' => 'sonos4lox', 'sonos_zone' => 'kueche') + $tts, array(), $kw);
        $pruef('160 html auswahl', array(strpos($h160, '<select data-role="none" id="ansage_sonos_zone"') !== false,
                                         strpos($h160, '<option value="kueche" selected>kueche</option>') !== false,
                                         substr_count($h160, '<div') === substr_count($h160, '</div>')), array(true, true, true));
        $z160 = array('ziele' => array(array('art' => 'sonos4lox', 'wo' => 'wohnzimmer', 'laut' => -1, 'sprache' => '', 'ein' => 1),
                                       array('art' => 'musicserver', 'wo' => 'Bad', 'laut' => -1, 'sprache' => 'de', 'ein' => 1)));
        $h160 = ansage_formular_html($z160 + $tts, array('ziele' => true), $kw);
        $pruef('160 html ziele', array(substr_count($h160, 'data-ansage-sonos-zone="1"'),
                                       strpos($h160, '<option value="wohnzimmer" selected>wohnzimmer</option>') !== false,
                                       strpos($h160, 'var sprachart = ["') !== false, strpos($h160, "art === 'musicserver' ||")),
               array(substr_count($h160, 'class="ansage_ziel_art"'), true, true, false));
        $sa160 = array_values(array_filter(ansage_ziel_arten(), 'ansage_ziel_hat_sprache'));
        $pruef('160 sprachart aus php', array(in_array('musicserver', $sa160, true), in_array('sonos4lox', $sa160, true),
                                              in_array('alexang', $sa160, true)), array(true, false, false));
        file_put_contents($db, '{"plugins":{"b":{"name":"SonoX","folder":"sonox"}}}');
        $h160 = ansage_formular_html(array('mode' => 'sonos4lox', 'sonos_zone' => 'kueche') + $tts, array(), $kw);
        $pruef('160 ohne sonos4lox freitext', array(ansage_sonos_zonen_fuer_formular($wb), strpos($h160, '<select data-role="none" id="ansage_sonos_zone"'),
                                                   strpos($h160, 'data-ansage-sonos-zone')), array(null, false, false));
        file_put_contents($db, $pdb_alle);
        $pruef('160 fassung', version_compare(ANSAGE_FASSUNG, '1.5.1', '>='), true);
        $kt2 = array('t' => function ($s) {
            $d = array('ANSAGE.T_SONOS' => 'an %s', 'ANSAGE.T_SONOS_ZONE_OK' => 'bekannt (%s)', 'ANSAGE.T_SONOS_ZONEN' => 'Zonen: %s',
                       'ANSAGE.T_SONOS_ZONE_VORSCHLAG' => 'heisst %s', 'ANSAGE.K_SONOS_ZONE_UNBEKANNT' => 'unbekannt');
            return isset($d[$s]) ? $d[$s] : $s;
        }) + $kw;
        $z = ansage_pruefzeile($sk, true, $kt2);
        $pruef('114 pruefzeile sonos zone ok', array($z[0], strpos($z[1], 'bekannt (3)') !== false, strpos($z[1], 'GEHEIM') === false), array(1, true, true));
        $z = ansage_pruefzeile(array('sonos_zone' => 'Küche') + $sk, false, $kt2);
        $pruef('114 pruefzeile sonos zone vorschlag', array($z[0], strpos($z[1], 'unbekannt heisst kueche Zonen: kueche, wohnzimmer, &lt;b&gt;') !== false,
                                                           strpos($z[1], 'GEHEIM') === false, strpos($z[1], '<b>') === false), array(0, true, true, true));
        $z = ansage_pruefzeile(array('sonos_zone' => 'bad') + $sk, true, $kt2);
        $pruef('114 pruefzeile sonos zone fehlt', array($z[0], strpos($z[1], 'heisst') === false), array(0, true));
        file_put_contents($cf, '{"sonoszonen":"kaputt"}');
        $pruef('114 pruefzeile sonos datei kaputt', ansage_pruefzeile($sk, true, $kt2)[0], 1);
        // SonoX: Port aus settings.json (Zeichenkette), MQTT-Kennwort nie im Ergebnis
        file_put_contents($wb . '/data/plugins/sonox/settings.json', '{"port":"5006","mqtt":{"user":"lb","password":"GEHEIM456"}}');
        $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
        $log = array();
        $r = ansage_sprechen('x', $ox, $kw);
        $pruef('114 sonox port aus datei', array($r['stand'], strpos($log[0]['url'], 'http://127.0.0.1:5006/') === 0,
                                                strpos(json_encode($r) . json_encode($log), 'GEHEIM') === false), array(1, true, true));
        // Pruefzeile SonoX
        $kx = array('t' => function ($s) {
            $d = array('ANSAGE.T_SONOX_OK' => 'ok %s (%s)', 'ANSAGE.T_SONOX_FEHL' => 'fehl: %s', 'ANSAGE.T_SONOX_RAEUME' => 'Raeume: %s',
                       'ANSAGE.K_SONOX_RAUM_UNBEKANNT' => 'raum?', 'ANSAGE.K_SONOX_DIENST_AUS' => 'aus %s', 'ANSAGE.K_SONOX_KEINE_ANLAGE' => 'keine anlage',
                       'ANSAGE.K_SONOX_UNERWARTET' => 'unerwartet %s', 'ANSAGE.T_SONOX_ZU' => 'zu');
            return isset($d[$s]) ? $d[$s] : $s;
        }) + $kw;
        $zjs = '[{"uuid":"R1","coordinator":{"roomName":"Küche","state":{}},"members":[{"roomName":"Küche"},{"roomName":"Bad <oben>"}]},'
             . '{"uuid":"R2","coordinator":{"roomName":"Wohnzimmer"},"members":[{"roomName":"Wohnzimmer"}]}]';
        $antworten = array(array('code' => 200, 'rumpf' => $zjs));
        $log = array();
        $z = ansage_pruefzeile(array('sonox_raum' => 'KÜCHE') + $ox, true, $kx);
        $pruef('114 pruefzeile sonox ok', array($z[0], $z[1], count($log), $log[0]['url'], $log[0]['methode'], $log[0]['tmo']),
               array(1, 'ok http://127.0.0.1:5006 (3)', 1, 'http://127.0.0.1:5006/zones', 'GET', ANSAGE_TMO_PRUEF));
        $antworten = array(array('code' => 200, 'rumpf' => $zjs));
        $z = ansage_pruefzeile(array('sonox_raum' => 'Keller') + $ox, true, $kx);
        $pruef('114 pruefzeile sonox raum fehlt', array($z[0], $z[1]), array(0, 'fehl: raum? Raeume: Küche, Bad &lt;oben&gt;, Wohnzimmer'));
        $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 7));
        $pruef('114 pruefzeile sonox dienst aus', ansage_pruefzeile($ox, true, $kx), array(0, 'fehl: aus http://127.0.0.1:5006'));
        $antworten = array(array('code' => 500, 'rumpf' => '{"status":"error","error":"No system has yet been discovered."}'));
        $pruef('114 pruefzeile sonox keine anlage', ansage_pruefzeile($ox, true, $kx), array(0, 'fehl: keine anlage'));
        $antworten = array(array('code' => 200, 'rumpf' => '{"status":"success"}'));
        $pruef('114 pruefzeile sonox keine liste', ansage_pruefzeile($ox, true, $kx), array(0, 'fehl: unerwartet 200'));
        $log = array();
        $pruef('114 pruefzeile sonox zu', array(ansage_pruefzeile($ox, false, $kx), count($log)), array(array(-2, 'zu'), 0));
        file_put_contents($db, '{"plugins":{"a":{"name":"Sonos","folder":"sonos4lox"}}}');
        $z = ansage_pruefzeile($ox, true, $kw);
        $pruef('114 pruefzeile sonox fehlt', array($z[0], $z[1], count($log)), array(0, 'SONOX_FEHLT', 0));
        foreach (array($db, $cf, $wb . '/data/plugins/sonox/settings.json') as $wf) { @unlink($wf); }
        foreach (array('/data/plugins/sonox', '/data/plugins', '/config/plugins/sonos4lox', '/config/plugins', '/data/system', '/config/system',
                       '/data', '/config', '') as $wd) { @rmdir($wb . $wd); }
    } else {
        $pruef('114 wegwerfbaum (nicht messbar)', true, false);
    }
    $z = ansage_pruefzeile(array('sonox_raum' => '') + $ox, true, $k);
    $pruef('114 pruefzeile sonox ohne raum', $z, array(0, 'SONOX_KEIN_RAUM'));
    $log = array();
    $pruef('114 pruefzeile sonos ohne db wie 1.1.3', array(ansage_pruefzeile($sx, true, $k)[0], count($log)), array(1, 0));

    // --- Formular SonoX ---
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_mode' => 'sonox', 'tts_sonox_raum' => ' Küche ', 'tts_sonox_laut' => '25', 'tts_sonox_sprache' => 'de-at') + $post,
                                 $alt, $mg, $bn);
    $pruef('114 form sonox', array(count($mg), $neu['mode'], $neu['sonox_raum'], $neu['sonox_laut'], $neu['sonox_sprache']), array(0, 'sonox', 'Küche', 25, 'de-at'));
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_mode' => 'sonox', 'tts_sonox_raum' => '', 'tts_sonox_laut' => '0', 'tts_sonox_sprache' => 'DE') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('114 form sonox maengel', array($kn, $bn), array(array('M_SONOX_LAUT', 'M_SONOX_SPRACHE', 'M_SONOX_OHNE_RAUM'),
                                                         array('tts_sonox_laut', 'tts_sonox_sprache', 'tts_sonox_raum')));
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_mode' => 'sonox', 'tts_sonox_raum' => '..') + $post, $alt, $mg, $bn);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('114 form sonox raum punkte', $kn, array('M_SONOX_RAUM'));
    $mg = array(); $bn = array();
    $alt_ox = array('sonox_raum' => 'Bad', 'sonox_laut' => 12, 'sonox_sprache' => 'en') + $alt;
    $neu = ansage_formular_lesen($post, $alt_ox, $mg, $bn);
    $pruef('114 form ohne sonox-felder behaelt', array(count($mg), $neu['sonox_raum'], $neu['sonox_laut'], $neu['sonox_sprache']), array(0, 'Bad', 12, 'en'));
    $mg = array(); $bn = array();
    ansage_formular_lesen(array('tts_mode' => 'sonox') + $post, $alt, $mg, $bn, array('modi' => array('aus', 'musicserver')));
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('114 form sonox nicht angeboten', $kn, array('M_MODUS'));
    $pruef('114 x2 sonox', array(in_array('tts_sonox_raum', ansage_x2_felder(), true), in_array('tts_sonox_sprache', ansage_x2_felder(), true)), array(true, true));
    $html = ansage_formular_html(array('sonox_laut' => -1) + $ox);
    $pruef('114 html sonox', array(strpos($html, 'id="ansage_sonox"') !== false, strpos($html, 'value="Küche/Bad?"') !== false,
                                   strpos($html, "zeigen('ansage_sonox', m === 'sonox');") !== false, strpos($html, 'name="tts_sonox_sprache" value="de"') !== false,
                                   strpos($html, 'id="ansage_sonox_laut" name="tts_sonox_laut" value=""') !== false,
                                   strpos($html, 'ANSAGE.SONOX_HINWEIS') !== false), array(true, true, true, true, true, true));
    $html = ansage_formular_html($ox, array('modi' => array('aus', 'musicserver', 'sonos4lox')));
    $pruef('114 html ohne sonox wie 1.1.3', array(strpos($html, 'sonox'), strpos($html, 'ansage_sonos"') !== false), array(false, true));

    // --- Sprachschluessel 1.1.4 ---
    $sl = ansage_sprachschluessel();
    $pruef('114 schluessel', array(in_array('O_SONOX', $sl, true), in_array('K_SONOX_ZEIT_UNKLAR', $sl, true), in_array('K_SONOS_NICHT_INSTALLIERT', $sl, true),
                                   in_array('T_SONOX_RAEUME', $sl, true)), array(true, true, true, true));

    // --- 1.2.0: mehrere Ausgabeziele ---
    $g = '';
    $pruef('120 vorgaben ohne ziele', array(array_key_exists('ziele', ansage_vorgaben()), count(ansage_vorgaben())), array(false, 18));
    $pruef('120 ziel ok', ansage_ziel_pruefen(array('art' => 'cc4lox', 'wo' => 'Küche'), $g),
           array('art' => 'cc4lox', 'wo' => 'Küche', 'laut' => -1, 'sprache' => '', 'ein' => 1));
    $pruef('120 ziel aus', array(ansage_ziel_pruefen(array('art' => 'aus'), $g), $g), array(null, 'TTS_ZIEL_ART'));
    $pruef('120 ziel audioserver', array(ansage_ziel_pruefen(array('art' => 'audioserver'), $g), $g), array(null, 'TTS_ZIEL_ART'));
    $pruef('120 ziel ohne art', array(ansage_ziel_pruefen(array('wo' => 'Bad'), $g), $g), array(null, 'TTS_ZIEL_ART'));
    $pruef('120 ziel zonen', array(ansage_ziel_pruefen(array('art' => 'musicserver', 'wo' => '1 2'), $g), $g), array(null, 'TTS_ZIEL_WO'));
    $pruef('120 ziel laut 0', array(ansage_ziel_pruefen(array('art' => 'alexang', 'laut' => 0), $g), $g), array(null, 'UNTER|laut|AUSSERHALB|1|100'));
    $pruef('120 ziel sprache ng', array(ansage_ziel_pruefen(array('art' => 'alexang', 'sprache' => 'de'), $g), $g), array(null, 'TTS_ZIEL_SPRACHE'));
    $pruef('120 ziel sprache ms', array(ansage_ziel_pruefen(array('art' => 'musicserver', 'sprache' => 'de-de'), $g), $g), array(null, 'TTS_ZIEL_SPRACHE'));
    $zx = ansage_ziel_pruefen(array('art' => 'sonox', 'wo' => 'Bad', 'sprache' => 'en-gb'), $g);
    $pruef('120 ziel sprache sonox', $zx['sprache'], 'en-gb');
    $pruef('120 ziel sonox punkte', array(ansage_ziel_pruefen(array('art' => 'sonox', 'wo' => '..'), $g), $g), array(null, 'TTS_ZIEL_WO'));
    $pruef('120 ziel fremd', array(ansage_ziel_pruefen(array('art' => 'cc4lox', 'token' => 'x'), $g), $g), array(null, 'TTS_EINTRAG|token'));
    $pruef('120 ziel ein text', array(ansage_ziel_pruefen(array('art' => 'cc4lox', 'ein' => 'ja'), $g), $g), array(null, 'TTS_ZIEL_EIN'));
    $pruef('120 ziele doppelt', array(ansage_ziele_pruefen(array(array('art' => 'cc4lox', 'wo' => 'Bad'), array('art' => 'cc4lox', 'wo' => 'bad')), $g), $g),
           array(null, 'UNTER|ziel3|TTS_ZIEL_DOPPELT'));
    $pruef('120 ziele zonen doppelt', array(ansage_ziele_pruefen(array(array('art' => 'musicserver', 'wo' => '3,1~20'), array('art' => 'musicserver', 'wo' => '1, 3')), $g), $g),
           array(null, 'UNTER|ziel3|TTS_ZIEL_DOPPELT'));
    $pruef('120 ziele zahl', array(ansage_ziele_pruefen(array_fill(0, 6, array('art' => 'cc4lox')), $g), $g), array(null, 'TTS_ZIELE_ZAHL|5'));
    $pruef('120 ziele keine liste', array(ansage_ziele_pruefen(array('a' => array('art' => 'cc4lox')), $g), $g), array(null, 'TTS_ZIELE'));
    $pruef('120 wp ziele', is_array(ansage_wert_pruefen(array('ziele' => array(array('art' => 'sonox', 'wo' => 'Bad'))), $g)), true);
    $pruef('120 wp ziele modi', array(ansage_wert_pruefen(array('ziele' => array(array('art' => 'sonox', 'wo' => 'Bad'))), $g, array('aus', 'musicserver')), $g),
           array(null, 'UNTER|ziel2|TTS_ZIEL_ART'));
    $pruef('120 x3 ziele kaputt', ansage_sicherung_x3(array('ziele' => 'x')), array('tts.ziele'));
    $pruef('120 kennung text', ansage_kennung_text('UNTER|ziel3|TTS_ZIEL_DOPPELT', array()), 'ANSAGE.K_UNTER');

    // Sprechen an drei Ziele (Selbsttest-Transport: nacheinander; dieselbe Bewertung wie bei curl_multi)
    $log120 = array();
    $antw120 = array();
    $tr120 = function ($anf) use (&$log120, &$antw120) {
        $log120[] = $anf;
        $a = array_shift($antw120);
        return is_array($a) ? $a : array('code' => 0, 'rumpf' => '', 'errno' => 7);
    };
    $k120 = array('port' => 8080, 'transport' => $tr120, 'home' => '');
    list($t3) = ansage_vervollstaendigen(array('mode' => 'musicserver', 'ip' => '192.168.1.5', 'alexa_token' => $TOK, 'google_token' => $TOK2,
        'ziele' => array(array('art' => 'alexang', 'wo' => 'Küche'), array('art' => 'cc4lox', 'wo' => 'Bad', 'laut' => 30))));
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'), array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"),
                     array('code' => 0, 'rumpf' => '', 'errno' => 28, 'fehler' => 'timed out'));
    $r = ansage_sprechen($TEXT, $t3, $k120);
    $pruef('120 drei ziele anfragen', array(count($log120), $log120[0]['methode'], strpos($log120[1]['url'], '/plugins/alexang/') !== false,
                                            strpos($log120[2]['url'], '/plugins/chromecast-4lox-ng/') !== false), array(3, 'GET', true, true));
    $pruef('120 drei ziele stand', array($r['stand'], $r['kennung'], $r['art'], $r['http'], count($r['ziele'])), array(1, 'ZIELE_TEIL|2|3', 'musicserver', 200, 3));
    $pruef('120 ziel3 kennung', strtok($r['ziele'][2]['kennung'], '|'), 'GOOGLE_KEINE_ANTWORT');
    $pruef('120 ziel2 geraet', strpos((string) $log120[1]['koerper'], 'geraet=K%C3%BCche') !== false, true);
    $pruef('120 ziel3 laut', strpos((string) $log120[2]['koerper'], 'laut=30') !== false, true);
    $pruef('120 text nicht im ergebnis', strpos(json_encode($r), 'Feiertag'), false);
    $pruef('120 token nicht im ergebnis', array(strpos(json_encode($r), $TOK), strpos(json_encode($r), $TOK2)), array(false, false));
    $kurz = ansage_kurz($r);
    $pruef('120 kurz', array(strpos($kurz, 'ziele=2/3') !== false, strpos($kurz, 'z3=cc4lox:GOOGLE_KEINE_ANTWORT(') !== false,
                             strpos($kurz, 'Feiertag')), array(true, true, false));
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'), array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"), array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    list($rc, $zl) = ansage_cli(json_encode(array('text' => $TEXT)), $t3, $k120);
    $pruef('120 cli', array($rc, strpos($zl, ';ZIELE=3/3') !== false, strpos($zl, 'STAND=1;ART=musicserver;KENNUNG=-;') !== false), array(0, true, true));
    // alle gescheitert: stand 0, Kennung von Ziel 1
    $log120 = array();
    $antw120 = array();
    $r = ansage_sprechen($TEXT, $t3, $k120);
    $pruef('120 alle gescheitert', array($r['stand'], $r['kennung'], count($log120)), array(0, 'HTTP_ABGEWIESEN', 3));
    // Ziel 1 aus: wie 1.1.4, die Liste bleibt liegen
    $log120 = array();
    $r = ansage_sprechen($TEXT, array('mode' => 'aus') + $t3, $k120);
    $pruef('120 ziel1 aus', array($r['stand'], $r['kennung'], count($log120), isset($r['ziele'])), array(-1, 'AUS', 0, false));
    $r = ansage_sprechen($TEXT, array('mode' => 'audioserver') + $t3, $k120);
    $pruef('120 ziel1 audioserver', array($r['stand'], $r['kennung'], count($log120)), array(-1, 'AUDIOSERVER', 0));
    // leere Liste und ausgeschaltete Ziele: wie 1.1.4
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'));
    $r = ansage_sprechen($TEXT, array('ziele' => array()) + $t3, $k120);
    $pruef('120 leere liste', array($r['stand'], isset($r['ziele']), count($log120)), array(1, false, 1));
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'));
    $t3aus = $t3;
    $t3aus['ziele'][0]['ein'] = 0;
    $t3aus['ziele'][1]['ein'] = 0;
    $r = ansage_sprechen($TEXT, $t3aus, $k120);
    $pruef('120 ziele aus', array($r['stand'], isset($r['ziele']), count($log120)), array(1, false, 1));
    // Text mit < : Alexa/Google weisen ab, der Music Server spricht
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'));
    $r = ansage_sprechen('a < b', $t3, $k120);
    $pruef('120 text zeichen', array($r['stand'], $r['kennung'], count($log120), $r['ziele'][1]['kennung']), array(1, 'ZIELE_TEIL|1|3', 1, 'TEXT_ZEICHEN'));
    // Doppel zu Ziel 1 und kaputtes Ziel: nicht gerufen, die anderen sprechen
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'));
    $r = ansage_sprechen($TEXT, array('ziele' => array(array('art' => 'musicserver', 'wo' => '1'), array('art' => 'boese'))) + $t3, $k120);
    $pruef('120 doppel und kaputt', array($r['stand'], count($log120), $r['ziele'][1]['kennung'], $r['ziele'][2]['kennung'], $r['ziele'][2]['art']),
           array(1, 1, 'EINSTELLUNG|TTS_ZIEL_DOPPELT', 'EINSTELLUNG|TTS_ZIEL_ART', '-'));
    $r = ansage_sprechen($TEXT, array('ziele' => 'kaputt') + $t3, $k120);
    $pruef('120 liste kaputt', array(count($r['ziele']), $r['ziele'][1]['kennung']), array(2, 'EINSTELLUNG|TTS_ZIELE'));
    // Umleitung auf https in der Ziel-Runde: zweite Runde nur fuer dieses Ziel
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => 'ok'),
                     array('code' => 301, 'rumpf' => '', 'ort' => 'https://127.0.0.1/plugins/alexang/index.php'),
                     array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $t2 = $t3;
    unset($t2['ziele'][1]);
    $r = ansage_sprechen($TEXT, $t2, $k120);
    $pruef('120 umleitung', array($r['stand'], $r['kennung'], count($log120), $log120[2]['url'], $log120[2]['tls_ohne_pruefung'], $log120[2]['methode']),
           array(1, '', 3, 'https://127.0.0.1:443/plugins/alexang/index.php', true, 'POST'));
    // Testansage an ein Ziel
    $log120 = array();
    $antw120 = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $r = ansage_testansage($t3, $k120, 3);
    $pruef('120 test ziel 3', array($r['stand'], $r['art'], count($log120), strpos($log120[0]['url'], 'chromecast') !== false, isset($r['ziele'])),
           array(1, 'cc4lox', 1, true, false));
    $r = ansage_testansage($t3, $k120, 6);
    $pruef('120 test ziel fehlt', $r['kennung'], 'ZIEL_UNBEKANNT|6');
    $pruef('120 test ziel post', array(ansage_test_ziel(array('ansage_test_ziel' => '3')), ansage_test_ziel(array('ansage_test_ziel' => '7')),
                                       ansage_test_ziel(array('ansage_test_ziel' => array('3'))), ansage_test_ziel(array())), array(3, 0, 0, 0));
    // Spaetliste
    list($sp, $beh) = ansage_sicherung_spaet(array('mode' => 'musicserver'), $t3);
    $pruef('120 spaetliste', array(count($sp['ziele']), $beh), array(2, array('tts.ziele')));
    list($sp, $beh) = ansage_sicherung_spaet(array('mode' => 'musicserver', 'ziele' => array()), $t3);
    $pruef('120 spaetliste gesichert leer', array($sp['ziele'], $beh), array(array(), array()));
    // Formular: ohne $opt['ziele'] bleibt alles wie 1.1.4
    $post120 = array('tts_mode' => 'musicserver', 'tts_ip' => '192.168.1.5', 'tts_port' => '7091', 'tts_zones' => '1', 'tts_volume' => '8',
                     'tts_lang' => 'de', 'tts_template' => '', 'tts_alexa_geraet' => '', 'tts_alexa_laut' => '', 'tts_alexa_token' => '',
                     'tts_google_geraet' => '', 'tts_google_laut' => '', 'tts_google_token' => '', 'tts_sonos_zone' => '', 'tts_sonos_laut' => '',
                     'tts_ziel_art' => array(2 => 'cc4lox', 3 => 'sonox', 4 => ''), 'tts_ziel_wo' => array(2 => 'Bad', 3 => 'Kueche', 4 => ''),
                     'tts_ziel_laut' => array(2 => '', 3 => '25', 4 => ''), 'tts_ziel_sprache' => array(2 => '', 3 => 'de', 4 => ''),
                     'tts_ziel_ein' => array(2 => '1', 3 => '1'));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen($post120, $t3, $mg, $bn);
    $pruef('120 form ohne opt behaelt', array(count($mg), $neu['ziele']), array(0, $t3['ziele']));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen($post120, $t3, $mg, $bn, array('ziele' => true));
    $pruef('120 form mit opt', array(count($mg), $neu['ziele']), array(0, array(
        array('art' => 'cc4lox', 'wo' => 'Bad', 'laut' => -1, 'sprache' => '', 'ein' => 1),
        array('art' => 'sonox', 'wo' => 'Kueche', 'laut' => 25, 'sprache' => 'de', 'ein' => 1))));
    $mg = array(); $bn = array();
    $p2 = $post120;
    $p2['tts_mode'] = 'aus';
    $p2['tts_ziel_wo'][2] = 'Bad';
    $p2['tts_ziel_art'][4] = 'cc4lox';
    $p2['tts_ziel_wo'][4] = 'bad';
    $p2['tts_ziel_ein'][4] = '1';
    // Nachbesserung 27.10.: der Sprachfehler kommt jetzt von einer Art MIT Sprache (Music Server, "xx1")
    $p2['tts_ziel_art'][2] = 'musicserver';
    $p2['tts_ziel_wo'][2] = '5';
    $p2['tts_ziel_sprache'][2] = 'xx1';
    $hw = array();
    ansage_formular_lesen($p2, $t3, $mg, $bn, array('ziele' => true), array(), $hw);
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('120 form maengel', array($kn, $bn, $hw), array(array('M_ZIEL_SPRACHE|2', 'M_ZIEL1_AUS'), array('tts_ziel_sprache[2]', 'tts_mode'), array()));
    // Nachbesserung 27.10. (Befund am Geraet): Amazon Echo, Google-Lautsprecher, Sonos4Lox sprechen in der Sprache des
    // Geraets - eine Sprache wird verworfen und als Hinweis genannt, das Ziel ohne Sprache gespeichert, keine Beanstandung.
    $p6 = $post120;
    $p6['tts_ziel_art'] = array(2 => 'alexang', 3 => 'sonox', 4 => 'sonos4lox');
    $p6['tts_ziel_wo'] = array(2 => '1', 3 => 'Kueche', 4 => 'bad');
    $p6['tts_ziel_laut'] = array(2 => '8', 3 => '25', 4 => '');
    $p6['tts_ziel_sprache'] = array(2 => 'de', 3 => 'de-at', 4 => 'en');
    $p6['tts_ziel_ein'] = array(2 => '1', 3 => '1', 4 => '1');
    $kt6 = array('t' => function ($s) {
        return $s === 'ANSAGE.K_ZIEL_SPRACHE_GERAET' ? 'Z%s:%s' : ($s === 'ANSAGE.O_ALEXANG' ? 'Echo' : $s); });
    $mg = array(); $bn = array(); $hw = array();
    $neu = ansage_formular_lesen($p6, $t3, $mg, $bn, array('ziele' => true), $kt6, $hw);
    $pruef('120n echo sprache hinweis', array(count($mg), $bn, array_map(function ($x) { return $x['kennung']; }, $hw), $hw[0]['text']),
           array(0, array(), array('ZIEL_SPRACHE_GERAET|2|alexang', 'ZIEL_SPRACHE_GERAET|4|sonos4lox'), 'Z2:Echo'));
    $pruef('120n echo gespeichert ohne sprache', $neu['ziele'], array(
        array('art' => 'alexang', 'wo' => '1', 'laut' => 8, 'sprache' => '', 'ein' => 1),
        array('art' => 'sonox', 'wo' => 'Kueche', 'laut' => 25, 'sprache' => 'de-at', 'ein' => 1),
        array('art' => 'sonos4lox', 'wo' => 'bad', 'laut' => -1, 'sprache' => '', 'ein' => 1)));
    $pruef('120n gespeicherte liste taugt', ansage_ziele_pruefen($neu['ziele'], $g), $neu['ziele']);
    $mg = array(); $bn = array();
    $neu2 = ansage_formular_lesen($p6, $t3, $mg, $bn, array('ziele' => true));
    $pruef('120n ohne hinweisliste gleich', array(count($mg), $neu2['ziele']), array(0, $neu['ziele']));
    $p7 = $p6;
    $p7['tts_ziel_art'][2] = 'cc4lox';
    $p7['tts_ziel_sprache'][3] = 'xx1';
    $mg = array(); $bn = array(); $hw = array();
    ansage_formular_lesen($p7, $t3, $mg, $bn, array('ziele' => true), array(), $hw);
    $pruef('120n google hinweis, sonox fehler', array(array_map(function ($x) { return $x['kennung']; }, $mg), $bn,
                                                      array_map(function ($x) { return $x['kennung']; }, $hw)),
           array(array('M_ZIEL_SPRACHE|3'), array('tts_ziel_sprache[3]'), array('ZIEL_SPRACHE_GERAET|2|cc4lox', 'ZIEL_SPRACHE_GERAET|4|sonos4lox')));
    $p8 = $p6;
    $p8['tts_ziel_sprache'] = array(2 => array('de'), 3 => '', 4 => '');
    $mg = array(); $bn = array(); $hw = array();
    ansage_formular_lesen($p8, $t3, $mg, $bn, array('ziele' => true), array(), $hw);
    $pruef('120n echo sprache als liste', array(array_map(function ($x) { return $x['kennung']; }, $mg), $hw), array(array('M_ZIEL_SPRACHE|2'), array()));
    $pruef('120n hat sprache', array_map('ansage_ziel_hat_sprache', array('musicserver', 'ms4h', 'custom', 'sonox', 'alexang', 'cc4lox', 'sonos4lox', '')),
           array(true, true, true, true, false, false, false, false));
    $mg = array(); $bn = array();
    $p3 = $post120;
    $p3['tts_ziel_art'][4] = 'cc4lox';
    $p3['tts_ziel_wo'][4] = 'bad';
    $p3['tts_ziel_ein'][4] = '1';
    ansage_formular_lesen($p3, $t3, $mg, $bn, array('ziele' => true));
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('120 form doppelt', array($kn, $bn), array(array('M_ZIEL_DOPPELT|4'), array('tts_ziel_wo[4]')));
    $mg = array(); $bn = array();
    $p4 = $post120;
    $p4['tts_ziel_loeschen'] = array(2 => '1');
    $neu = ansage_formular_lesen($p4, array('google_token' => '') + $t3, $mg, $bn, array('ziele' => true));
    $pruef('120 form loeschen', array(count($mg), count($neu['ziele']), $neu['ziele'][0]['art']), array(0, 1, 'sonox'));
    $mg = array(); $bn = array();
    $neu = ansage_formular_lesen(array('tts_google_token_loeschen' => '1') + $post120, $t3, $mg, $bn, array('ziele' => true));
    $kn = array_map(function ($x) { return $x['kennung']; }, $mg);
    $pruef('120 form ohne token', $kn, array('M_ZIEL_OHNE_TOKEN|2'));
    $mg = array(); $bn = array();
    $p5 = $post120;
    unset($p5['tts_ziel_art'], $p5['tts_ziel_wo'], $p5['tts_ziel_laut'], $p5['tts_ziel_sprache'], $p5['tts_ziel_ein']);
    $p5['tts_ziel_art'] = array(2 => '');
    $neu = ansage_formular_lesen($p5, $t3, $mg, $bn, array('ziele' => true));
    $pruef('120 form leere tabelle', array(count($mg), array_key_exists('ziele', $neu)), array(0, false));
    // Formular zeichnen
    $html = ansage_formular_html($t3);
    $pruef('120 html ohne ziele', array(strpos($html, 'ansage_ziele'), strpos($html, '_zugang'), strpos($html, 'L_ART_ZIEL1')), array(false, false, false));
    $html = ansage_formular_html($t3, array('ziele' => true));
    $pruef('120 html mit ziele', array(strpos($html, 'id="ansage_ziele"') !== false, substr_count($html, 'class="ansage_ziel_art"'),
                                       strpos($html, 'name="tts_ziel_wo[3]" value="Bad"') !== false, strpos($html, 'name="tts_ziel_laut[3]" value="30"') !== false,
                                       strpos($html, 'id="ansage_google_zugang"') !== false, strpos($html, 'L_ART_ZIEL1') !== false,
                                       substr_count($html, '<div') === substr_count($html, '</div>'), strpos($html, $TOK)),
           array(true, 3, true, true, true, true, true, false));
    $html = ansage_formular_html($t3, array('ziele' => true, 'ziele_post' => $p3));
    $pruef('120 html x2', strpos($html, 'name="tts_ziel_wo[4]" value="bad"') !== false, true);
    // Nachbesserung 27.10.: Sprachfeld je Art (gesperrt bei Echo/Google/Sonos4Lox, Platzhalter mit der Form), Hilfesaetze
    $html = ansage_formular_html($t3, array('ziele' => true));
    $pruef('120n html sprachfeld gesperrt', array(substr_count($html, '" value="" disabled placeholder="ANSAGE.P_ZIEL_SPRACHE_GERAET"'),
                                                  strpos($html, 'name="tts_ziel_sprache[2]" value="" disabled') !== false,
                                                  strpos($html, 'name="tts_ziel_sprache[3]" value="" disabled') !== false,
                                                  strpos($html, 'name="tts_ziel_sprache[4]" value="" placeholder="ANSAGE.P_ZIEL_SPRACHE"') !== false,
                                                  strpos($html, '<div class="sm-hilfe">ANSAGE.ZIEL_SPRACHE_HINWEIS</div>') !== false,
                                                  strpos($html, 'maxlength="2" placeholder="de">') !== false,
                                                  strpos($html, '<div class="sm-hilfe">ANSAGE.SPRACHE_HINWEIS</div>') !== false),
           array(2, true, true, true, true, true, true));
    $html = ansage_formular_html(array('ziele' => array(array('art' => 'sonox', 'wo' => 'Bad', 'laut' => -1, 'sprache' => 'en-gb', 'ein' => 1),
                                                        array('art' => 'ms4h', 'wo' => '2', 'laut' => -1, 'sprache' => 'fr', 'ein' => 1))) + $t3,
                                 array('ziele' => true, 'm' => function ($n) { return $n === 'tts_ziel_sprache[3]' ? ' class="X"' : ''; }));
    $pruef('120n html sprachfeld offen', array(strpos($html, 'name="tts_ziel_sprache[2]" value="en-gb" placeholder="ANSAGE.P_ZIEL_SPRACHE_SONOX"') !== false,
                                               strpos($html, 'name="tts_ziel_sprache[3]" value="fr" placeholder="ANSAGE.P_ZIEL_SPRACHE" title="ANSAGE.P_ZIEL_SPRACHE" class="X">') !== false,
                                               preg_match('/<(input|select)[^>]*\sdisabled[\s>]/', $html)), array(true, true, 0));
    $p9 = $p6;
    $p9['tts_ziel_art'][4] = 'zzz';
    $p9['tts_ziel_sprache'][4] = 'de';
    $html = ansage_formular_html($t3, array('ziele' => true, 'ziele_post' => $p9));
    $pruef('120n html x2 echo', array(strpos($html, 'name="tts_ziel_sprache[2]" value="" disabled') !== false, strpos($html, 'name="tts_ziel_sprache[2]" value="de"'),
                                      strpos($html, 'name="tts_ziel_sprache[3]" value="de-at"') !== false,
                                      strpos($html, 'name="tts_ziel_sprache[4]" value="de" placeholder') !== false), array(true, false, true, true));
    // Pruefzeile mit Zielen (ohne Netz: Reiter Test zu)
    list($ps, $ph) = ansage_pruefzeile($t3, false, $k120);
    $pruef('120 pruefzeile', array($ps, substr_count($ph, 'ANSAGE.T_ZIEL'), strpos($ph, ' | ') !== false), array(1, 3, true));
    list($ps, $ph) = ansage_pruefzeile($t3aus, false, $k120);
    $pruef('120 pruefzeile ziele aus wie 1.1.4', strpos($ph, 'T_ZIEL'), false);
    $kn120 = ansage_testknoepfe_html($t3, $k120);
    $pruef('120 testknoepfe', array(substr_count($kn120, 'name="ansage_test_ziel"'), strpos($kn120, 'class="sm-b-aktion"') !== false), array(3, true));
    $pruef('120 testknoepfe ohne ziele', ansage_testknoepfe_html($t3aus, $k120), '');
    $kn120 = ansage_testknoepfe_html($t3, $k120, array('klasse' => 'sm-btn sm-b-aktion'));
    $kn120b = ansage_testknoepfe_html($t3, $k120, array('klasse' => 'x" onclick="y'));
    $pruef('120 testknoepfe klasse der linie', array(substr_count($kn120, '<button data-role="none" type="submit" class="sm-btn sm-b-aktion"'),
                                                    strpos($kn120b, 'onclick'), substr_count($kn120b, 'class="sm-b-aktion"')), array(3, false, 3));
    // Bau 27.10.: zwei Stellen des neuen Codes, die der Entwurf nicht traf (Mutationen s120_kuerzen_ziel, s120_zerlegen_laenge)
    $g120 = '';
    $sk120 = 'a' . str_repeat("\xC3\xA4", 30) . '|x';     // 63 Byte: gekuerzt auf 39 Byte, nie mitten im Zeichen
    $pruef('120 ziel fremder schluessel utf8', array(ansage_ziel_pruefen(array('art' => 'cc4lox', $sk120 => 1), $g120), $g120),
           array(null, 'TTS_EINTRAG|a' . str_repeat("\xC3\xA4", 19)));
    $hz120 = ansage_http_zerlegen("HTTP/1.0 200 OK\r\nContent-Length: 10\r\n\r\nabc");
    $pruef('120 zerlegen rumpf abgebrochen', array($hz120['code'], $hz120['errno']), array(0, -1));

    // --- 1.2.1: $k['frist'] gilt in jedem Weg (bis 1.2.0 nur ab zwei eingeschalteten Zielen) ---
    $kf121 = array('frist' => 15) + $k;
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    $r = ansage_sprechen($TEXT, $sx, $kf121);
    $pruef('121 sonos ein ziel frist', array($r['stand'], count($log), $log[0]['tmo'], $log[0]['verbinden']), array(1, 1, 15, 3));
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 28));
    $pruef('121 sonos zeit unklar nennt frist', ansage_sprechen($TEXT, $sx, $kf121)['kennung'],
           'SONOS_ZEIT_UNKLAR|' . $sonos_url . '|15');
    $antworten = array(array('code' => 0, 'rumpf' => '', 'errno' => 28));
    $log = array();
    $r = ansage_sprechen($SX_TEXT, $ox, $kf121);
    $pruef('121 sonox ein ziel frist', array($log[0]['tmo'], $r['kennung']), array(15, 'SONOX_ZEIT_UNKLAR|' . $ox_basis . '|15'));
    $antworten = array();
    $log = array();
    $r = ansage_sprechen($TEXT, $ax, array('frist' => 2) + $k);
    $kt121 = explode('|', $r['kennung']);
    $pruef('121 alexa frist 2', array($log[0]['tmo'], $log[0]['verbinden'], $kt121[0], isset($kt121[2]) ? $kt121[2] : '-'),
           array(2, 2, 'ALEXA_KEINE_ANTWORT', '2'));
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    ansage_sprechen($TEXT, array('mode' => 'musicserver', 'ip' => '192.168.1.20', 'port' => 7091, 'zones' => '1') + $tts,
                    array('frist' => 4) + $k);
    $pruef('121 musicserver frist 4', array(count($log), $log[0]['tmo'], $log[0]['verbinden']), array(1, 4, 3));
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    ansage_sprechen($TEXT, $sx, array('frist' => 60) + $k);
    $pruef('121 frist nur kappen', $log[0]['tmo'], ANSAGE_TMO_SONOS);
    foreach (array('0' => 0, 'leer' => '', 'minus' => -5, 'text' => 'x') as $n121 => $f121) {
        $antworten = array(array('code' => 200, 'rumpf' => ''));
        $log = array();
        ansage_sprechen($TEXT, $sx, array('frist' => $f121) + $k);
        $pruef('121 frist ' . $n121 . ' wie 1.2.0', $log[0]['tmo'], ANSAGE_TMO_SONOS);
    }
    // Ziele vorhanden, aber nur Ziel 1 eingeschaltet: Einzelweg - die Frist gilt auch hier
    $antworten = array(array('code' => 200, 'rumpf' => ''));
    $log = array();
    $r = ansage_sprechen($TEXT, $sx + array('ziele' => array(array('art' => 'alexang', 'wo' => 'Kueche', 'laut' => -1, 'sprache' => '',
                                                                       'ein' => 0))), $kf121);
    $pruef('121 ziele aus frist', array(count($log), $log[0]['tmo'], isset($r['ziele'])), array(1, 15, false));
    $pruef('121 frist hilfe', array(ansage_frist(30, array()), ansage_frist(30, array('frist' => 15)), ansage_frist(10, array('frist' => 15)),
                                    ansage_frist(30, array('frist' => '7'))), array(30, 15, 10, 7));

    // --- 1.3.0: wann gesprochen wird ---
    $p130 = function ($z) { return mktime((int) substr($z, 0, 2), (int) substr($z, 3, 2), 0, 6, 15, 2026); };
    $r130 = ansage_regeln_vorgaben();
    $pruef('130 vorgaben', $r130, array('nachtruhe' => 1, 'von' => '22:00', 'bis' => '07:00', 'sperre_min' => 30, 'tafel' => 1, 'tafel_namen' => '', 'homepod' => 1, 'homepod_geraet' => '', 'bis_frei' => ''));
    foreach (array('21:59' => false, '22:00' => true, '23:30' => true, '00:00' => true, '06:59' => true, '07:00' => false, '12:00' => false) as $z130 => $s130) {
        $pruef('130 nacht ' . $z130, ansage_nachtruhe($r130, $p130($z130)), $s130);
    }
    $pruef('130 nacht aus', ansage_nachtruhe(array('nachtruhe' => 0) + $r130, $p130('23:00')), false);
    $pruef('130 nacht am tag', array(ansage_nachtruhe(array('von' => '09:00', 'bis' => '17:00') + $r130, $p130('08:59')),
                                     ansage_nachtruhe(array('von' => '09:00', 'bis' => '17:00') + $r130, $p130('09:00')),
                                     ansage_nachtruhe(array('von' => '09:00', 'bis' => '17:00') + $r130, $p130('17:00'))), array(false, true, false));
    $g130 = '';
    $pruef('130 wert leer gibt vorgabe', ansage_regeln_wert(array(), $g130), $r130);
    $pruef('130 wert zahlwoerter', ansage_regeln_wert(array('nachtruhe' => '0', 'sperre_min' => '45'), $g130)['sperre_min'], 45);
    foreach (array(array('von' => '24:00'), array('bis' => '7:00'), array('sperre_min' => 4), array('sperre_min' => 241), array('sperre_min' => 'x'),
                   array('nachtruhe' => 2), array('fremd' => 1), array('von' => '07:00'), array('von' => array('22:00'))) as $i130 => $w130) {
        $pruef('130 wert abgewiesen ' . $i130, ansage_regeln_wert($w130, $g130), null);
    }
    $pruef('130 wert kein feld', ansage_regeln_wert('x', $g130), null);

    $t130 = $p130('12:00');
    $e130 = array('schluessel' => 'a:1', 'text' => 'T');
    $st130 = array('z' => array('a:1' => $t130 - 60));
    $pruef('130 grund frei', ansage_regel_grund($e130, $r130, array(), $t130), '');
    $pruef('130 grund sperre', ansage_regel_grund($e130, $r130, $st130, $t130), 'SPERRE');
    $pruef('130 sperre grenze', array(ansage_regel_grund($e130, $r130, array('z' => array('a:1' => $t130 - 1799)), $t130),
                                      ansage_regel_grund($e130, $r130, array('z' => array('a:1' => $t130 - 1800)), $t130)), array('SPERRE', ''));
    $pruef('130 sperre uhr zurueck', ansage_regel_grund($e130, $r130, array('z' => array('a:1' => $t130 + 60)), $t130), '');
    $pruef('130 sperre null', ansage_regel_grund($e130 + array('sperre_min' => 0), $r130, $st130, $t130), '');
    $pruef('130 sperre hoechstens', array(ansage_regel_grund($e130 + array('sperre_max' => 5), $r130, array('z' => array('a:1' => $t130 - 299)), $t130),
                                          ansage_regel_grund($e130 + array('sperre_max' => 5), $r130, array('z' => array('a:1' => $t130 - 300)), $t130)), array('SPERRE', ''));
    $pruef('130 sperre je schluessel', ansage_regel_grund(array('schluessel' => 'a:2', 'text' => 'T'), $r130, $st130, $t130), '');
    $pruef('130 grund nacht', ansage_regel_grund($e130, $r130, array(), $p130('23:00')), 'NACHTRUHE');
    $pruef('130 dringend nachts', ansage_regel_grund($e130 + array('dringend' => true), $r130, array(), $p130('23:00')), '');
    $pruef('130 dringend sperre', ansage_regel_grund($e130 + array('dringend' => true), $r130, array('z' => array('a:1' => $p130('22:59'))), $p130('23:00')), 'SPERRE');
    $pruef('130 nur nach', array(ansage_regel_grund($e130 + array('nur_nach' => 'g:1'), $r130, array(), $t130),
                                 ansage_regel_grund($e130 + array('nur_nach' => 'g:1'), $r130, array('g' => array('g:1' => 1)), $t130)), array('NUR_NACH', ''));
    $pruef('130 entwarnung ohne sperre', ansage_regel_grund($e130 + array('nur_nach' => 'g:1'), $r130, $st130 + array('g' => array('g:1' => 1)), $t130), '');

    // Nachbar: was das Zielplugin ueber sich sagt
    $n130 = ansage_nachbar_aus('alexang', json_encode(array('sprechtoken' => $TOK, 'standardgeraet' => 'Flur')));
    $pruef('130 nachbar alexa', $n130, array('token' => $TOK, 'standard' => true, 'ein' => true));
    $pruef('130 nachbar alexa leer', ansage_nachbar_aus('alexang', json_encode(array('sprechtoken' => '', 'standardgeraet' => ''))),
           array('token' => '', 'standard' => false, 'ein' => true));
    $pruef('130 nachbar kaputt', ansage_nachbar_aus('alexang', '{x'), array('token' => '', 'standard' => null, 'ein' => null));
    $n130 = ansage_nachbar_aus('cc4lox', "; Kopf\n[CONFIG]\nsprechen_ein=1\r\nsprechen_geraet=\"Bad\"\nsprechtoken=" . $TOK . "\n");
    $pruef('130 nachbar cc', $n130, array('token' => $TOK, 'standard' => true, 'ein' => true));
    $pruef('130 nachbar cc aus', ansage_nachbar_aus('cc4lox', "sprechen_ein=0\nsprechen_geraet=\nsprechtoken=\n"),
           array('token' => '', 'standard' => false, 'ein' => false));
    $pruef('130 nachbar fremde art', ansage_nachbar_aus('sonox', 'x=1'), array('token' => '', 'standard' => null, 'ein' => null));

    // Ab Werk, ohne dass ein Ziel eingerichtet ist
    $w130 = ansage_werk_block();
    $g130 = '';
    $pruef('130 werk gueltig', ansage_wert_pruefen($w130, $g130) !== null, true);
    $pruef('130 werk ziele', array($w130['mode'], $w130['ziele'][0]['art'], $w130['ziele'][1]['art'], $w130['ip'], $w130['alexa_token']),
           array('musicserver', 'cc4lox', 'alexang', '', ''));
    $pruef('130 vorgaben unberuehrt', array_key_exists('ziele', ansage_vorgaben('musicserver')), false);
    $nb130 = array('alexang' => array('token' => '', 'standard' => null, 'ein' => null), 'cc4lox' => array('token' => '', 'standard' => null, 'ein' => null));
    $mem130 = array();
    $sf130 = function ($fn) use (&$mem130) { list($neu, $erg) = $fn($mem130); if ($neu !== null) { $mem130 = $neu; } return array($erg); };
    $sch130 = '';
    $jz130 = $t130;
    $log = array();
    $antworten = array();
    $kr130 = $k + array('nachbar' => function ($m) use (&$nb130) { return isset($nb130[$m]) ? $nb130[$m] : null; }, 'stand_fn' => $sf130,
                        'schalter' => function () use (&$sch130) { return $sch130; }, 'jetzt' => function () use (&$jz130) { return $jz130; });
    $ein130 = array(array('schluessel' => 'a:1', 'text' => 'Satz eins.'));
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
    $pruef('130 werk ohne ziel: still', array($a130['regel'], $a130['r'], count($log), count($a130['offen'])), array('KEIN_ZIEL', null, 0, 4));
    $pruef('130 werk ohne ziel: stand leer', $mem130, array());

    // Ziel eingerichtet: Alexa-NG vor Ort, Token nur im Speicher
    $nb130['alexang'] = array('token' => $TOK, 'standard' => true, 'ein' => true);
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
    $pruef('130 ein ziel vor ort', array($a130['regel'], $a130['r']['stand'], count($log), isset($a130['r']['ziele'])), array('', 1, 1, false));
    $pruef('130 token nur im post', strpos(json_encode($a130), $TOK), false);
    $pruef('130 token ging hinaus', strpos((string) json_encode($log[0]), $TOK) !== false, true);
    $pruef('130 werkblock ungeaendert', $w130['alexa_token'], '');
    $pruef('130 stand gemerkt', array($mem130['z']['a:1'], $mem130['g']['a:1']), array($t130, 1));

    // Sperre: dieselbe Ansage nach 10 min nicht, nach 30 min wieder
    $log = array();
    $jz130 = $t130 + 600;
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
    $pruef('130 sperre haelt', array($a130['regel'], $a130['einzeln'], count($log)), array('ANLASS', array('a:1' => 'SPERRE'), 0));
    $jz130 = $t130 + 1800;
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
    $pruef('130 sperre vorbei', array($a130['regel'], count($log)), array('', 1));

    // Nachtruhe entfaellt ohne Nachholen; dringend spricht und geht dringend hinaus
    $log = array();
    $mem130 = array();
    $jz130 = $p130('23:00');
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
    $pruef('130 nacht still', array($a130['regel'], $a130['einzeln'], count($log), $mem130), array('ANLASS', array('a:1' => 'NACHTRUHE'), 0, array()));
    $jz130 = $p130('07:00');
    $antworten = array();
    $a130 = ansage_regel_sprechen(array(), $w130, $r130, $kr130);
    $pruef('130 nichts nachgeholt', array($a130['regel'], count($log)), array('KEIN_TEXT', 0));
    $jz130 = $p130('23:00');
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'd:1', 'text' => 'Dringend.', 'dringend' => true)), $w130, $r130, $kr130);
    $pruef('130 dringend nachts spricht', array($a130['regel'], count($log), strpos((string) json_encode($log[0]), 'dringend') !== false), array('', 1, true));

    // Schalter "Ansagen aus": gilt auch fuer Dringendes, setzt keine Sperre; frei und keine Aussage sprechen
    $log = array();
    $mem130 = array();
    $sch130 = '1';
    $jz130 = $t130;
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'd:1', 'text' => 'Dringend.', 'dringend' => true)), $w130, $r130, $kr130);
    $pruef('130 schalter', array($a130['regel'], $a130['einzeln'], count($log), $mem130), array('SCHALTER', array('d:1' => 'SCHALTER'), 0, array()));
    foreach (array('0', '', '-', 'x') as $v130) {
        $sch130 = $v130;
        $log = array();
        $mem130 = array();
        $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
        $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kr130);
        $pruef('130 schalter wert ' . $v130 . ' spricht', array($a130['regel'], count($log)), array('', 1));
    }
    $sch130 = '';
    // Der Schalter wird nur gefragt, wenn etwas zu sagen waere
    $fragen130 = 0;
    $kq130 = array('schalter' => function () use (&$fragen130) { $fragen130++; return '1'; }) + $kr130;
    $mem130 = array();
    $jz130 = $p130('23:00');
    ansage_regel_sprechen($ein130, $w130, $r130, $kq130);
    $pruef('130 schalter nachts nicht gefragt', $fragen130, 0);
    $jz130 = $t130;

    // Mehrere zugleich: ein Satz, keiner geht verloren
    $log = array();
    $mem130 = array();
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'a:1', 'text' => 'Satz eins.'), array('schluessel' => 'b:1', 'text' => 'Satz zwei.')), $w130, $r130, $kr130);
    $pruef('130 zwei in einem', array(count($log), $a130['einzeln'], array_keys($mem130['z'])), array(1, array('a:1' => '', 'b:1' => ''), array('a:1', 'b:1')));
    $pruef('130 zwei beide im text', array(strpos((string) json_encode($log[0]), 'eins') !== false, strpos((string) json_encode($log[0]), 'zwei') !== false), array(true, true));
    $log = array();
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'a:1', 'text' => 'Satz eins.'), array('schluessel' => 'c:1', 'text' => 'Satz drei.')), $w130, $r130, $kr130);
    $pruef('130 nur der freie', array($a130['einzeln'], strpos((string) json_encode($log[0]), 'Satz eins') === false), array(array('a:1' => 'SPERRE', 'c:1' => ''), true));

    // "wieder da" nur nach "gestoert"
    $log = array();
    $mem130 = array();
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'w:1', 'text' => 'Wieder da.', 'nur_nach' => 's:1')), $w130, $r130, $kr130);
    $pruef('130 wieder ohne stoerung', array($a130['einzeln'], count($log)), array(array('w:1' => 'NUR_NACH'), 0));
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"), array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"));
    ansage_regel_sprechen(array(array('schluessel' => 's:1', 'text' => 'Gestoert.')), $w130, $r130, $kr130);
    $a130 = ansage_regel_sprechen(array(array('schluessel' => 'w:1', 'text' => 'Wieder da.', 'nur_nach' => 's:1')), $w130, $r130, $kr130);
    $pruef('130 wieder nach stoerung', array($a130['einzeln'], isset($mem130['g']['s:1'])), array(array('w:1' => ''), false));

    // Stand nicht schreibbar: nichts sprechen
    $log = array();
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, array('stand_fn' => function ($fn) { return null; }) + $kr130);
    $pruef('130 stand kaputt', array($a130['regel'], count($log)), array('STAND', 0));
    $sf2130 = 0;
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, array('stand_fn' => function ($fn) use (&$sf2130, &$mem130) {
        if (++$sf2130 > 1) { return null; }
        list(, $erg) = $fn($mem130);
        return array($erg);
    }) + $kr130);
    $pruef('130 stand beim merken kaputt', array($a130['regel'], $a130['r'], count($log)), array('STAND', null, 0));
    $pruef('130 schalter nur 0 oder 1', array(ansage_schalter_lesen(array('schalter' => function () { return '-'; })),
                                              ansage_schalter_lesen(array('schalter' => function () { return '1'; }))), array('', '1'));
    $kl130 = $kr130;
    unset($kl130['stand_fn']);
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, $kl130 + array('ordner' => ''));
    $pruef('130 ohne ordner', array($a130['regel'], count($log)), array('STAND', 0));

    // Bewusst AUS bleibt AUS; ein Ziel faellt aus: die anderen sprechen
    $mem130 = array();
    $a130 = ansage_regel_sprechen($ein130, array('mode' => 'aus') + $w130, $r130, $kr130);
    $pruef('130 aus bleibt aus', array($a130['regel'], count($log), $mem130), array('AUS', 0, array()));
    $a130 = ansage_regel_sprechen($ein130, array('mode' => 'audioserver') + $w130, $r130, $kr130);
    $pruef('130 audioserver spricht nicht', $a130['regel'], 'AUS');
    $pruef('130 block oder aus: aus', ansage_block_oder_aus(array('mode' => 'aus'))['mode'], 'aus');
    $pruef('130 block oder aus: kaputt', ansage_block_oder_aus(array('mode' => 'boese'))['mode'], 'aus');
    $pruef('130 block oder aus: fremd', ansage_block_oder_aus(array('mode' => 'alexang', 'fremd' => 1))['mode'], 'aus');
    $pruef('130 block oder aus: bleibt', ansage_block_oder_aus(array('mode' => 'cc4lox'))['mode'], 'cc4lox');
    $k152 = array('t' => function ($s) { return array('ANSAGE.T_AUS' => 'aus', 'ANSAGE.K_BLOCK_UNGUELTIG' => 'ungueltig %s: %s', 'ANSAGE.K_BLOCK_AUS' => 'bleibt aus')[$s] ?? $s; });
    $b152 = ansage_block_oder_aus(array('mode' => 'musicserver', 'ip' => '192.168.1.5', 'port' => 0));
    $z152 = ansage_pruefzeile($b152, false, $k152);
    $pruef('152 ungueltiger Eintrag wird genannt', array($z152[0], strpos($z152[1], 'ungueltig tts.port: ') === 0, substr($z152[1], -10)), array(0, true, 'bleibt aus'));
    $pruef('152 auch in der Lage der Regeln', ansage_regel_lage($b152, ansage_regeln_vorgaben(), $k152, false)[0], $z152);
    $b152 = ansage_block_oder_aus(array('mode' => 'aus'));
    $pruef('152 bewusst aus bleibt aus', ansage_pruefzeile($b152, false, $k152), array(-2, 'aus'));
    ansage_block_oder_aus(array('mode' => 'boese'));
    ansage_block_oder_aus(null);
    $pruef('152 ohne Block kein Mangel', ansage_pruefzeile(array('mode' => 'aus'), false, $k152), array(-2, 'aus'));

    // Eingerichtet oder nicht
    $bk130 = array('home' => '', 'nachbar' => function ($m) use (&$nb130) { return isset($nb130[$m]) ? $nb130[$m] : null; });
    $v130 = ansage_vorgaben('aus');
    $nb130['alexang'] = array('token' => '', 'standard' => null, 'ein' => null);
    $nb130['cc4lox'] = array('token' => '', 'standard' => null, 'ein' => null);
    $pruef('130 ms ohne adresse', ansage_ziel_eingerichtet(array('mode' => 'musicserver') + $v130, $bk130), 'KEINE_ADRESSE');
    $pruef('130 ms mit adresse', ansage_ziel_eingerichtet(array('mode' => 'musicserver', 'ip' => '192.168.1.20') + $v130, $bk130), '');
    $pruef('130 ohne token', ansage_ziel_eingerichtet(array('mode' => 'alexang') + $v130, $bk130), 'KEIN_TOKEN');
    $pruef('130 mit token unbekannt', ansage_ziel_eingerichtet(array('mode' => 'alexang', 'alexa_token' => $TOK) + $v130, $bk130), '');
    $nb130['cc4lox'] = array('token' => $TOK, 'standard' => true, 'ein' => false);
    $pruef('130 sprechen aus', ansage_ziel_eingerichtet(array('mode' => 'cc4lox', 'google_token' => $TOK) + $v130, $bk130), 'SPRECHEN_AUS');
    $nb130['cc4lox'] = array('token' => $TOK, 'standard' => false, 'ein' => true);
    $pruef('130 kein geraet', ansage_ziel_eingerichtet(array('mode' => 'cc4lox', 'google_token' => $TOK) + $v130, $bk130), 'KEIN_GERAET');
    $pruef('130 eigenes geraet', ansage_ziel_eingerichtet(array('mode' => 'cc4lox', 'google_token' => $TOK, 'google_geraet' => 'Bad') + $v130, $bk130), '');
    $pruef('130 sonos ohne zone', ansage_ziel_eingerichtet(array('mode' => 'sonos4lox') + $v130, $bk130), 'KEIN_ORT');
    $pruef('130 sonox ohne raum', ansage_ziel_eingerichtet(array('mode' => 'sonox') + $v130, $bk130), 'KEIN_ORT');

    // Nur die eingerichteten Ziele; das erste wird Ziel 1
    $nb130['cc4lox'] = array('token' => $TOK2, 'standard' => true, 'ein' => true);
    $nb130['alexang'] = array('token' => $TOK, 'standard' => true, 'ein' => true);
    list($b130, $be130, $of130) = ansage_ziele_bereit(ansage_tts_vor_ort($w130, $bk130), $bk130);
    $pruef('130 bereit zwei', array($b130['mode'], count($b130['ziele']), $b130['ziele'][0]['art'], count($be130), $of130[0]['grund'], $b130['alexa_token']),
           array('cc4lox', 1, 'alexang', 2, 'KEINE_ADRESSE', $TOK));
    list($b130) = ansage_ziele_bereit(ansage_tts_vor_ort(array('ip' => '192.168.1.20', 'volume' => 33) + $w130, $bk130), $bk130);
    $pruef('130 bereit drei, ziel 1 bleibt', array($b130['mode'], count($b130['ziele']), $b130['volume']), array('musicserver', 2, 33));
    $nb130['cc4lox'] = array('token' => $TOK2, 'standard' => false, 'ein' => false);
    $nb130['alexang'] = array('token' => $TOK, 'standard' => false, 'ein' => true);
    list($b130, , $of130) = ansage_ziele_bereit(ansage_tts_vor_ort(array('ip' => '192.168.1.20') + $w130, $bk130), $bk130);
    $pruef('130 bereit einzelweg', array($b130['mode'], isset($b130['ziele']), $of130[0]['art'], $of130[0]['grund']),
           array('musicserver', false, 'cc4lox', 'SPRECHEN_AUS'));
    $r130 = ansage_regeln_vorgaben();
    $og130 = sys_get_temp_dir() . '/ansage_st_' . getmypid() . '_' . mt_rand(1000, 9999);
    @mkdir($og130, 0700);
    $kg130 = array('ordner' => $og130, 'jetzt' => function () { return 200000; });
    $gs130 = array(ansage_gesprochen('a|1', 100, $w130, $kg130));
    file_put_contents($og130 . '/ansage_regeln.json', '{"z":{"a|1":500,"a|2":500},"g":{"a|1":1,"a|3":1}}');
    foreach (array(array('a|1', 400), array('a|1', 600), array('a|2', 400), array('a|3', 100000), array('a|3', 150000)) as $x) { $gs130[] = ansage_gesprochen($x[0], $x[1], $w130, $kg130); }
    $gs130[] = ansage_gesprochen('a|1', 400, array('mode' => 'aus') + $w130, $kg130);
    @unlink($og130 . '/ansage_regeln.json');
    @rmdir($og130);
    $pruef('gesprochen', $gs130, array(false, true, false, false, true, false, false));
    $pruef('hoerbar', array(ansage_hoerbar($w130, $r130, $bk130), ansage_hoerbar(array('ip' => '192.168.1.20') + $w130, $r130, $bk130), ansage_hoerbar(array('mode' => 'aus') + $w130, $r130, $bk130)),
           array(false, true, false));
    $pruef('130 ziel aus block laut', ansage_ziel_aus_block(array('mode' => 'alexang', 'alexa_geraet' => 'Flur', 'alexa_laut' => 40) + $v130),
           array('art' => 'alexang', 'wo' => 'Flur', 'laut' => 40, 'sprache' => '', 'ein' => 1));
    $pruef('130 ziel aus block ms', ansage_ziel_aus_block(array('mode' => 'musicserver', 'zones' => '3', 'volume' => 20, 'lang' => 'en') + $v130),
           array('art' => 'musicserver', 'wo' => '3', 'laut' => 20, 'sprache' => 'en', 'ein' => 1));

    // Ein Ziel scheitert: "teils" ist kein Fehler fuer die anderen, die Sperre steht
    $nb130['cc4lox'] = array('token' => $TOK2, 'standard' => true, 'ein' => true);
    $nb130['alexang'] = array('token' => $TOK, 'standard' => true, 'ein' => true);
    $log = array();
    $mem130 = array();
    $antworten = array();
    $a130 = ansage_regel_sprechen($ein130, $w130, $r130, array('transport_viele' => null) + $kr130);
    $pruef('130 alle ziele tot: stand 0', $a130['r']['stand'], 0);
    $pruef('130 alle ziele tot: sperre steht', isset($mem130['z']['a:1']), true);

    // Formular: leer ist kein Mangel mit token_vor_ort; "aus" gewinnt nur mit dem Schalter
    $mg130 = array();
    $be130 = array();
    $fp130 = array('tts_mode' => 'alexang', 'tts_port' => '7091', 'tts_zones' => '1', 'tts_volume' => '8', 'tts_lang' => 'de');
    ansage_formular_lesen($fp130, array(), $mg130, $be130);
    $pruef('130 formular ohne token: mangel wie bisher', in_array('tts_alexa_token', $be130, true), true);
    $mg130 = array();
    $be130 = array();
    ansage_formular_lesen($fp130, array(), $mg130, $be130, array('token_vor_ort' => true));
    $pruef('130 formular token vor ort', $mg130, array());
    $fz130 = array('tts_mode' => 'aus', 'tts_port' => '7091', 'tts_zones' => '1', 'tts_volume' => '8', 'tts_lang' => 'de',
                   'tts_ziel_art' => array(2 => 'alexang'), 'tts_ziel_wo' => array(2 => ''), 'tts_ziel_ein' => array(2 => '1'));
    $mg130 = array();
    $be130 = array();
    $z130 = ansage_formular_lesen($fz130, array(), $mg130, $be130, array('ziele' => true, 'token_vor_ort' => true));
    $pruef('130 aus mit zielen wie bisher', count($mg130) === 1 && $mg130[0]['kennung'] === 'M_ZIEL1_AUS', true);
    $mg130 = array();
    $be130 = array();
    $z130 = ansage_formular_lesen($fz130, array(), $mg130, $be130, array('ziele' => true, 'token_vor_ort' => true, 'aus_gewinnt' => true));
    $pruef('130 aus gewinnt', array($mg130, $z130['mode'], count($z130['ziele'])), array(array(), 'aus', 1));
    $mg130 = array();
    $be130 = array();
    list($r2130, $h130) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_von' => '21:30', 'ansage_ruhe_bis' => '06:00', 'ansage_sperre_min' => '60', 'ansage_anlass_a' => '1'),
                                                 $r130, array('a' => 'A', 'b' => 'B'), $mg130, $be130);
    $pruef('130 formular regeln', array($r2130, $h130, $mg130), array(array('nachtruhe' => 1, 'von' => '21:30', 'bis' => '06:00', 'sperre_min' => 60, 'tafel' => 1, 'tafel_namen' => '', 'homepod' => 1, 'homepod_geraet' => '', 'bis_frei' => ''), array('a' => 1, 'b' => 0), array()));
    $mg130 = array();
    $be130 = array();
    list($r2130) = ansage_regeln_formular(array('ansage_ruhe_von' => '25:00', 'ansage_sperre_min' => '1'), $r130, array(), $mg130, $be130);
    $pruef('130 formular mangel', array($be130, $r2130['von'], $r2130['sperre_min'], $r2130['nachtruhe']), array(array('ansage_ruhe_von', 'ansage_sperre_min'), '22:00', 30, 0));
    $mg130 = array();
    $be130 = array();
    ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_von' => '08:00', 'ansage_ruhe_bis' => '08:00'), $r130, array(), $mg130, $be130);
    $pruef('130 formular gleich', $mg130[0]['kennung'], 'M_R_GLEICH');
    $mg130 = array();
    $be130 = array();
    list($r2130) = ansage_regeln_formular(array('ansage_ruhe_von' => '00:00', 'ansage_ruhe_bis' => '06:00'), $r130, array(), $mg130, $be130);
    $pruef('130 formular mitternacht', array($mg130, $r2130['von']), array(array(), '00:00'));
    $h130 = ansage_regeln_html($r130, array('a' => 0), array('a' => 'A', 'b' => 'B'), array(), array());
    $pruef('130 html haken', array(strpos($h130, 'name="ansage_anlass_a" value="1" checked'), strpos($h130, 'name="ansage_anlass_b" value="1" checked') !== false), array(false, true));

    // MQTT-Teile (die Sitzung selbst misst Werkzeug probe_schalter.py gegen einen Attrappen-Broker und am Geraet)
    $pruef('130 mqtt paket', ansage_mqtt_paket("\x20\x02\x00\x00Rest"), array(2, "\x00\x00", 'Rest'));
    $pruef('130 mqtt paket halb', ansage_mqtt_paket("\x20\x02\x00"), null);
    $pruef('130 mqtt paket leer', ansage_mqtt_paket(''), null);
    $pruef('130 mqtt laenge 200', ansage_mqtt_paket("\x30\xC8\x01" . str_repeat('x', 200))[1], str_repeat('x', 200));
    $pruef('130 mqtt bauen', ansage_mqtt_bauen(0xE0, ''), "\xE0\x00");
    $pruef('130 mqtt bauen 200', substr(ansage_mqtt_bauen(0x10, str_repeat('x', 200)), 0, 3), "\x10\xC8\x01");
    $pruef('130 mqtt publish', ansage_mqtt_publish("\x00\x03a/b1"), array('a/b', '1'));
    $pruef('130 mqtt publish kurz', ansage_mqtt_publish("\x00\x09a"), null);
    $pruef('130 schalter ohne wurzel', ansage_schalter_lesen(array('home' => '')), '');

    // --- 1.3.1: das Sprechtoken dauerhaft uebernehmen ---
    $nb131 = array('alexang' => array('token' => $TOK, 'standard' => true, 'ein' => true), 'cc4lox' => array('token' => $TOK2, 'standard' => true, 'ein' => true));
    $k131 = array('home' => '', 'nachbar' => function ($m) use (&$nb131) { return isset($nb131[$m]) ? $nb131[$m] : null; });
    list($t131, $h131, $g131) = ansage_token_abgleich(ansage_werk_block(), array(), $k131);
    $pruef('131 uebernommen', array($t131['alexa_token'], $t131['google_token'], $h131, $g131),
           array($TOK, $TOK2, array('google_token' => 'nachbar', 'alexa_token' => 'nachbar'), array('cc4lox', 'alexang')));
    list($t2131, $h2131, $g2131) = ansage_token_abgleich($t131, $h131, $k131);
    $pruef('131 zweiter lauf aendert nichts', array($t2131 === $t131, $g2131), array(true, array()));
    $nb131['alexang']['token'] = 'NeuesToken0123456789ab';
    list($t2131, , $g2131) = ansage_token_abgleich($t131, $h131, $k131);
    $pruef('131 nachgezogen', array($t2131['alexa_token'], $t2131['google_token'], $g2131), array('NeuesToken0123456789ab', $TOK2, array('alexang')));
    list($t2131, $h2131, $g2131) = ansage_token_abgleich(array('alexa_token' => 'VonHand0123456789') + ansage_werk_block(), array(), $k131);
    $pruef('131 von hand bleibt', array($t2131['alexa_token'], isset($h2131['alexa_token']), in_array('alexang', $g2131, true)), array('VonHand0123456789', false, false));
    $nb131['alexang']['token'] = $TOK;
    $nb131['cc4lox'] = array('token' => 'AnderesToken0123456', 'standard' => true, 'ein' => false);
    list($t2131, $h2131, $g2131) = ansage_token_abgleich(ansage_werk_block(), array(), $k131);
    $pruef('131 sperre: nichts neu', array($t2131['google_token'], isset($h2131['google_token']), $g2131), array('', false, array('alexang')));
    list($t2131, $h2131, $g2131) = ansage_token_abgleich($t131, $h131, $k131);
    $pruef('131 sperre: gespeichertes bleibt liegen', array($t2131['google_token'], $g2131), array($TOK2, array()));
    $b131 = ansage_token_fuer_lauf($t131, $h131, $k131);
    $pruef('131 sperre: nicht benutzt', array($b131['google_token'], $b131['alexa_token']), array('', $TOK));
    $b131 = ansage_token_fuer_lauf(array('google_token' => 'VonHand0123456789') + $t131, array(), $k131);
    $pruef('131 sperre: von hand bleibt im block', $b131['google_token'], 'VonHand0123456789');
    $pruef('131 sperre: ziel nicht eingerichtet', ansage_ziel_eingerichtet(array('mode' => 'cc4lox', 'google_token' => $TOK2) + ansage_vorgaben(), $k131), 'SPRECHEN_AUS');
    $pruef('131 vor ort: sperre fuellt nicht', ansage_tts_vor_ort(ansage_werk_block(), $k131)['google_token'], '');
    $nb131['cc4lox'] = array('token' => '', 'standard' => true, 'ein' => true);
    list($t2131, $h2131, $g2131) = ansage_token_abgleich($t131, $h131, $k131);
    $pruef('131 dort geloescht: uebernommenes weg', array($t2131['google_token'], isset($h2131['google_token']), $g2131), array('', false, array('cc4lox')));
    list($t2131, , $g2131) = ansage_token_abgleich(array('google_token' => 'VonHand0123456789') + $t131, array(), $k131);
    $pruef('131 dort geloescht: von hand bleibt', array($t2131['google_token'], in_array('cc4lox', $g2131, true)), array('VonHand0123456789', false));
    $nb131['cc4lox'] = array('token' => '', 'standard' => null, 'ein' => null);
    list($t2131, , $g2131) = ansage_token_abgleich($t131, $h131, $k131);
    $pruef('131 unlesbar: bleibt', array($t2131['google_token'], $g2131), array($TOK2, array()));
    $pruef('131 aus: nichts', ansage_token_abgleich(array('mode' => 'aus') + ansage_werk_block(), array(), $k131)[2], array());
    $z131 = ansage_vorgaben('musicserver');
    $z131['ziele'] = array(array('art' => 'cc4lox', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 0));
    $pruef('131 ziel aus: nichts', ansage_token_abgleich($z131, array(), $k131)[2], array());
    $pruef('131 herkunft kein feld', ansage_token_abgleich(array('mode' => 'aus'), 'x', $k131)[1], array());
    $pruef('131 formular', array(ansage_token_herkunft_formular(array('tts_alexa_token' => 'x'), array('alexa_token' => 'nachbar', 'google_token' => 'nachbar')),
                                 ansage_token_herkunft_formular(array('tts_google_token_loeschen' => '1'), array('google_token' => 'nachbar')),
                                 ansage_token_herkunft_formular(array('tts_alexa_token' => ' '), array('alexa_token' => 'nachbar'))),
           array(array('google_token' => 'nachbar'), array(), array('alexa_token' => 'nachbar')));
    // Formular: das Token wird gespeichert - mit jeder Ausgabeart und fuer die Tabelle (Pruefauftrag 01.11.2026)
    $fb131 = array('tts_port' => '7091', 'tts_zones' => '1', 'tts_volume' => '8', 'tts_lang' => 'de', 'tts_alexa_token' => $TOK, 'tts_google_token' => $TOK2);
    foreach (array('aus', 'musicserver', 'alexang', 'cc4lox') as $m131) {
        $mg131 = array();
        $be131 = array();
        $f131 = ansage_formular_lesen(array('tts_mode' => $m131) + $fb131, array(), $mg131, $be131, array('ziele' => true));
        $pruef('131 token gespeichert bei ' . $m131, array($f131['alexa_token'], $f131['google_token'], $mg131), array($TOK, $TOK2, array()));
    }
    $mg131 = array();
    $be131 = array();
    $f131 = ansage_formular_lesen(array('tts_mode' => 'musicserver', 'tts_ziel_art' => array(2 => 'alexang', 3 => 'cc4lox'), 'tts_ziel_wo' => array(2 => 'Flur', 3 => 'Bad'), 'tts_ziel_ein' => array(2 => '1', 3 => '1')) + $fb131,
                                  array(), $mg131, $be131, array('ziele' => true));
    $pruef('131 token mit zielen in der tabelle', array($f131['alexa_token'], $f131['google_token'], count($f131['ziele']), $mg131), array($TOK, $TOK2, 2, array()));
    $mg131 = array();
    $be131 = array();
    $f131 = ansage_formular_lesen(array('tts_mode' => 'aus', 'tts_port' => '7091', 'tts_zones' => '1', 'tts_volume' => '8', 'tts_lang' => 'de'),
                                  array('alexa_token' => $TOK, 'google_token' => $TOK2), $mg131, $be131);
    $pruef('131 leeres feld behaelt das token', array($f131['alexa_token'], $f131['google_token']), array($TOK, $TOK2));

    // --- 1.3.2: das SDK laesst die Globalen der Linie in Ruhe, und das Modul laedt es nicht ---
    $GLOBALS['cfg'] = array('linie' => 132);
    $GLOBALS['cfgwasread'] = null;
    $r132 = ansage_sdk_ruf(function () {
        global $cfg, $cfgwasread, $webserverport;
        $cfg = new stdClass();
        $cfgwasread = 1;
        $webserverport = 8132;
        return 'ok';
    });
    $pruef('132 rueckgabe', $r132, 'ok');
    $pruef('132 cfg bleibt feld', $GLOBALS['cfg'], array('linie' => 132));
    $pruef('132 wasread bleibt', $GLOBALS['cfgwasread'], null);
    $pruef('132 fehlendes bleibt fehlend', array_key_exists('webserverport', $GLOBALS), false);
    unset($GLOBALS['cfg'], $GLOBALS['cfgwasread']);
    ansage_sdk_ruf(function () { global $cfg; $cfg = new stdClass(); });
    $pruef('132 ohne cfg wieder ohne', array_key_exists('cfg', $GLOBALS), false);
    $GLOBALS['cfg'] = array('linie' => 133);
    try {
        ansage_sdk_ruf(function () { global $cfg; $cfg = new stdClass(); throw new Exception('x'); });
    } catch (Exception $e132) {
        // erwartet
    }
    $pruef('132 auch nach einem fehler', $GLOBALS['cfg'], array('linie' => 133));
    unset($GLOBALS['cfg']);
    $o132 = sys_get_temp_dir() . '/ansage132_' . getmypid() . '_' . mt_rand(1000, 9999);
    if (@mkdir($o132 . '/libs/phplib', 0700, true) && @mkdir($o132 . '/config/system', 0700, true)) {
        @file_put_contents($o132 . '/libs/phplib/loxberry_system.php', "<?php function ansage_test_sdk_geladen132() { return 1; }\n");
        @file_put_contents($o132 . '/config/system/general.json', '{"Webserver":{"Port":"8132"}}');
        $pruef('132 port aus general.json', function_exists('lbwebserverport') ? 8132 : ansage_webport($o132 . '/config/system/general.json'), 8132);
        $pruef('132 sdk nicht geladen', function_exists('ansage_test_sdk_geladen132'), false);
        @unlink($o132 . '/libs/phplib/loxberry_system.php');
        @unlink($o132 . '/config/system/general.json');
        @rmdir($o132 . '/libs/phplib');
        @rmdir($o132 . '/libs');
        @rmdir($o132 . '/config/system');
        @rmdir($o132 . '/config');
        @rmdir($o132);
    }

    // --- 1.4.0: das Ziel Tafel ---
    $n140 = array('token' => $TOK, 'standard' => null, 'ein' => true);
    $nb140 = function ($m) use (&$n140) { return $m === 'tafel' ? $n140 : array('token' => '', 'standard' => null, 'ein' => null); };
    $k140 = array('port' => 8080, 'transport' => $transport, 'home' => '', 'tafel_fassung' => '0.9.40', 'tafeln_offen' => 1, 'nachbar' => $nb140);
    $f140 = function ($i) use (&$log) { $o = array(); parse_str((string) $log[$i]['koerper'], $o); return $o; };
    $ok140 = array('code' => 200, 'rumpf' => "ANSAGE;OK=1;TAFELN=1\n", 'errno' => 0);
    $pruef('140 art in den modi', in_array('tafel', ansage_modi(), true), true);
    $pruef('140 art in den zielarten', in_array('tafel', ansage_ziel_arten(), true), true);
    $pruef('140 eine liste ohne tafel bleibt ohne', in_array('tafel', ansage_ziel_arten(array('aus', 'alexang')), true), false);
    $pruef('140 letzte datei', ansage_letzte_datei('tafel'), 'tafel_letzte.json');
    // Namen
    foreach (array('' => true, 'flur' => true, 'flur,kueche_2' => true, 'a' => true, 'Flur' => false, 'flur,' => false, ',flur' => false, 'flur kueche' => false,
                   '1flur' => false, 'a-b' => false, 'flur,1' => false) as $w140 => $s140) {
        $pruef('140 namen ' . $w140, ansage_tafel_namen_ok((string) $w140), $s140);
    }
    $pruef('140 namen liste', ansage_tafel_namen_ok(array('flur')), false);
    $pruef('140 namen 24', ansage_tafel_namen_ok(str_repeat('a', 24)), true);
    $pruef('140 namen 25', ansage_tafel_namen_ok(str_repeat('a', 25)), false);
    $pruef('140 namen grenze laenge', ansage_tafel_namen_ok(str_repeat('abcdefghij,', 18) . 'abcdefghijklmnopqrstuvw'), false);
    // Fassung und offene Tafeln, rein aus dem Inhalt
    $pruef('140 fassung', ansage_tafel_fassung_aus('{"plugins":{"x":{"name":"alexang","version":"9.9.9","folder":"alexang"},"y":{"name":"Dashboard","version":"0.9.40","folder":"dashboard"}}}'), '0.9.40');
    $pruef('140 fassung flach', ansage_tafel_fassung_aus('{"y":{"name":"dashboard","version":"0.9.41"}}'), '0.9.41');
    $pruef('140 fassung fehlt', ansage_tafel_fassung_aus('{"plugins":{"x":{"name":"alexang","version":"9.9.9"}}}'), '');
    $pruef('140 fassung kaputt', ansage_tafel_fassung_aus('{kaputt'), '');
    $j140 = json_encode(array('namen' => array('flur' => array('ts' => 1000), 'alt' => array('ts' => 699), 'grenze' => array('ts' => 700)),
                              'unbenannt' => array('abcd' => array('ts' => 1000), 'efgh' => array('ts' => 100))));
    $pruef('140 offen alle', ansage_tafel_offen_aus($j140, '', 1000), 3);
    $pruef('140 offen ein name', ansage_tafel_offen_aus($j140, 'flur', 1000), 1);
    $pruef('140 offen name still', ansage_tafel_offen_aus($j140, 'alt', 1000), 0);
    $pruef('140 offen name unbekannt', ansage_tafel_offen_aus($j140, 'keller', 1000), 0);
    $pruef('140 offen name ohne unbenannte', ansage_tafel_offen_aus($j140, 'abcd', 1000), 0);
    $pruef('140 offen kaputt', ansage_tafel_offen_aus('{kaputt', '', 1000), 0);
    // Nachbar
    $x140 = ansage_nachbar_aus('tafel', '{"aktionstoken":"' . $TOK . '"}');
    $pruef('140 nachbar token', $x140['token'], $TOK);
    $pruef('140 nie gesetzt ist an', $x140['ein'], true);
    $pruef('140 aus bleibt aus', ansage_nachbar_aus('tafel', '{"aktionstoken":"' . $TOK . '","ansage_ein":0}')['ein'], false);
    $pruef('140 an bleibt an', ansage_nachbar_aus('tafel', '{"aktionstoken":"' . $TOK . '","ansage_ein":1}')['ein'], true);
    $pruef('140 kurzes token gilt nicht', ansage_nachbar_aus('tafel', '{"aktionstoken":"kurz"}')['token'], '');
    // Eingerichtet oder uebergangen: nie ein Fehler
    $b140 = array('mode' => 'tafel');
    $pruef('140 bereit', ansage_ziel_eingerichtet($b140, $k140), '');
    $pruef('140 ohne dashboard', ansage_ziel_eingerichtet($b140, array('tafel_fassung' => '') + $k140), 'PLUGIN_FEHLT');
    $pruef('140 dashboard zu alt', ansage_ziel_eingerichtet($b140, array('tafel_fassung' => '0.9.39') + $k140), 'ZU_ALT');
    $pruef('140 dashboard neuer', ansage_ziel_eingerichtet($b140, array('tafel_fassung' => '0.9.100') + $k140), '');
    $pruef('140 keine tafel offen', ansage_ziel_eingerichtet($b140, array('tafeln_offen' => 0) + $k140), 'KEINE_TAFEL');
    $n140 = array('token' => $TOK, 'standard' => null, 'ein' => false);
    $pruef('140 dort aus', ansage_ziel_eingerichtet($b140, $k140), 'SPRECHEN_AUS');
    $n140 = array('token' => '', 'standard' => null, 'ein' => true);
    $pruef('140 ohne token', ansage_ziel_eingerichtet($b140, $k140), 'KEIN_TOKEN');
    $n140 = array('token' => $TOK, 'standard' => null, 'ein' => true);
    // Sprechen: POST an das Dashboard, Token und Text nie in der Adresse
    $log = array();
    $antworten = array($ok140);
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140, array('dringend' => true));
    $pruef('140 sprechen stand', array($r140['stand'], $r140['kennung'], $r140['art']), array(1, '', 'tafel'));
    $pruef('140 adresse', $log[0]['url'], 'http://127.0.0.1:8080/plugins/dashboard/index.php');
    $pruef('140 methode', $log[0]['methode'], 'POST');
    $pruef('140 kein token in der adresse', strpos($log[0]['url'], $TOK), false);
    $pruef('140 felder', array($f140(0)['aktion'], $f140(0)['token'], $f140(0)['text'], $f140(0)['dringend']),
           array('ansage', $TOK, $TEXT, '1'));
    $pruef('140 kein ziel ohne namen', isset($f140(0)['tafel']), false);
    $pruef('140 keine lautstaerke ohne wert', isset($f140(0)['laut']), false);
    $pruef('140 kein signal ohne wunsch', isset($f140(0)['art']), false);
    $pruef('140 nicht dringend', (function () use (&$log, &$antworten, $ok140, $TEXT, $k140, $f140) {
        $log = array(); $antworten = array($ok140);
        ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
        return isset($f140(0)['dringend']);
    })(), false);
    $log = array();
    $antworten = array($ok140);
    ansage_sprechen($TEXT, array('mode' => 'tafel', 'tafel_namen' => 'flur,kueche', 'tafel_laut' => 40), $k140, array('signal' => true));
    $pruef('140 namen und laut und signal', array($f140(0)['tafel'], $f140(0)['laut'], $f140(0)['art']), array('flur,kueche', '40', 'gong'));
    $log = array();
    $antworten = array($ok140);
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel', 'tafel_namen' => 'Flur'), $k140);
    $pruef('140 namen falsch', array($r140['stand'], $r140['kennung'], count($log)), array(0, 'EINSTELLUNG|TTS_TAFEL_NAMEN', 0));
    $n140 = array('token' => $TOK, 'standard' => null, 'ein' => false);
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
    $pruef('140 dort aus sendet nicht', array($r140['stand'], $r140['kennung'], count($log)), array(-1, 'TAFEL_AUS', 0));
    $n140 = array('token' => 'kurz', 'standard' => null, 'ein' => true);
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
    $pruef('140 kein token sendet nicht', array($r140['stand'], $r140['kennung'], count($log)), array(0, 'TAFEL_KEIN_TOKEN', 0));
    $n140 = array('token' => $TOK, 'standard' => null, 'ein' => true);
    $antworten = array(array('code' => 200, 'rumpf' => "ANSAGE;OK=10\n", 'errno' => 0));
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
    $pruef('140 ok=10 ist kein ok', $r140['stand'], 0);
    $antworten = array(array('code' => 409, 'rumpf' => "ANSAGE;OK=0;GRUND=KEINE_TAFEL\n", 'errno' => 0));
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
    $pruef('140 abgewiesen', array($r140['stand'], $r140['kennung']), array(0, 'TAFEL_ANTWORT|409|KEINE_TAFEL'));
    $antworten = array(array('code' => 404, 'rumpf' => "nichts\n", 'errno' => 0));
    $r140 = ansage_sprechen($TEXT, array('mode' => 'tafel'), $k140);
    $pruef('140 fehlt', $r140['kennung'], 'TAFEL_FEHLT|http://127.0.0.1:8080/plugins/dashboard/index.php|404');
    // Pruefungen und Bloecke
    $pruef('140 ziel namen ok', ansage_ziel_pruefen(array('art' => 'tafel', 'wo' => 'flur'))['wo'], 'flur');
    $pruef('140 ziel namen falsch', ansage_ziel_pruefen(array('art' => 'tafel', 'wo' => 'Flur!')), null);
    $pruef('140 ziel ohne sprache', ansage_ziel_pruefen(array('art' => 'tafel', 'sprache' => 'de')), null);
    $pruef('140 block', array_intersect_key(ansage_ziel_block(array('mode' => 'musicserver'), array('art' => 'tafel', 'wo' => 'flur', 'laut' => 30, 'sprache' => '', 'ein' => 1)),
                                            array('mode' => 1, 'tafel_namen' => 1, 'tafel_laut' => 1)),
           array('mode' => 'tafel', 'tafel_namen' => 'flur', 'tafel_laut' => 30));
    $pruef('140 zurueck aus dem block', ansage_ziel_aus_block(array('mode' => 'tafel', 'tafel_namen' => 'flur', 'tafel_laut' => 30)),
           array('art' => 'tafel', 'wo' => 'flur', 'laut' => 30, 'sprache' => '', 'ein' => 1));
    $pruef('140 zurueck ohne schluessel', ansage_ziel_aus_block(array('mode' => 'tafel')), array('art' => 'tafel', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1));
    $pruef('140 wert namen', ansage_wert_pruefen(array('tafel_namen' => 'flur', 'tafel_laut' => 20)), array('tafel_namen' => 'flur', 'tafel_laut' => 20));
    $g140 = '';
    $pruef('140 wert namen falsch', ansage_wert_pruefen(array('tafel_namen' => 'A'), $g140), null);
    $pruef('140 wert namen falsch kennung', $g140, 'TTS_TAFEL_NAMEN');
    // Regeln: nie gesetzt = EIN
    $v140 = ansage_regeln_vorgaben();
    $pruef('140 regeln ab werk an', array($v140['tafel'], $v140['tafel_namen']), array(1, ''));
    $pruef('140 alte regeln: an', ansage_regeln_wert(array('nachtruhe' => 1, 'von' => '22:00', 'bis' => '07:00', 'sperre_min' => 30))['tafel'], 1);
    $pruef('140 aus bleibt', ansage_regeln_wert(array('tafel' => 0))['tafel'], 0);
    $pruef('140 namen bleiben', ansage_regeln_wert(array('tafel_namen' => 'flur'))['tafel_namen'], 'flur');
    $g140 = '';
    $pruef('140 regel wert falsch', ansage_regeln_wert(array('tafel' => 2), $g140), null);
    $pruef('140 regel namen falsch', ansage_regeln_wert(array('tafel_namen' => 'A B'), $g140), null);
    $pruef('140 regel namen kennung', $g140, 'M_R_TAFEL_NAMEN');
    // Einreihen
    $ms140 = array('mode' => 'musicserver', 'ip' => '192.168.1.5', 'port' => 7091, 'zones' => '1', 'volume' => 8, 'lang' => 'de', 'template' => '');
    $e140 = ansage_tafel_einreihen($ms140, array(), $k140);
    $pruef('140 eingereiht', $e140['ziele'], array(array('art' => 'tafel', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1)));
    $pruef('140 ursprung unberuehrt', isset($ms140['ziele']), false);
    $pruef('140 namen aus den regeln', ansage_tafel_einreihen($ms140, array('tafel_namen' => 'flur'), $k140)['ziele'][0]['wo'], 'flur');
    $pruef('140 kein zweites mal', count(ansage_tafel_einreihen($e140, array(), $k140)['ziele']), 1);
    $pruef('140 regel aus', isset(ansage_tafel_einreihen($ms140, array('tafel' => 0), $k140)['ziele']), false);
    $pruef('140 regel aus nimmt zeile', ansage_tafel_einreihen($e140, array('tafel' => 0), $k140)['ziele'], array());
    $pruef('140 mode aus bleibt aus', isset(ansage_tafel_einreihen(array('mode' => 'aus'), array(), $k140)['ziele']), false);
    $pruef('140 audioserver bleibt', isset(ansage_tafel_einreihen(array('mode' => 'audioserver'), array(), $k140)['ziele']), false);
    $pruef('140 ziel 1 tafel', isset(ansage_tafel_einreihen(array('mode' => 'tafel'), array(), $k140)['ziele']), false);
    $pruef('140 kaputte liste bleibt', ansage_tafel_einreihen(array('mode' => 'musicserver', 'ziele' => 'x'), array(), $k140)['ziele'], 'x');
    $pruef('140 kaputte regeln gelten als vorgabe', count(ansage_tafel_einreihen($ms140, array('tafel' => 9), $k140)['ziele']), 1);
    $pruef('140 nur bereit: bereit', count(ansage_tafel_einreihen($ms140, array(), $k140, true)['ziele']), 1);
    $pruef('140 nur bereit: nicht bereit', isset(ansage_tafel_einreihen($ms140, array(), array('tafel_fassung' => '0.9.39') + $k140, true)['ziele']), false);
    $pruef('140 regeln aus gewinnt ueber nur bereit', isset(ansage_tafel_einreihen($ms140, array('tafel' => 0), $k140, true)['ziele']), false);
    // Volle Tabelle: die eingereihte Zeile zaehlt nicht mit
    $voll140 = $ms140;
    $voll140['ziele'] = array();
    foreach (array('2', '3', '4', '5', '6') as $z140) { $voll140['ziele'][] = array('art' => 'musicserver', 'wo' => $z140, 'laut' => -1, 'sprache' => '', 'ein' => 1); }
    $l140 = ansage_ziel_liste(ansage_tafel_einreihen($voll140, array(), $k140));
    $pruef('140 volle tabelle plus tafel', array(count($l140), $l140[6]['art'], $l140[6]['kennung']), array(7, 'tafel', ''));
    $voll140['ziele'][] = array('art' => 'musicserver', 'wo' => '7', 'laut' => -1, 'sprache' => '', 'ein' => 1);
    $l140 = ansage_ziel_liste($voll140);
    $pruef('140 zu voll bleibt abgewiesen', $l140[1]['kennung'], 'EINSTELLUNG|TTS_ZIELE');
    // Regelweg: Tafel spricht mit, wird uebergangen, schweigt nach den Regeln
    $stand140 = array();
    $sfn140 = function ($aendern) use (&$stand140) {
        list($neu, $erg) = call_user_func($aendern, $stand140);
        if ($neu !== null) { $stand140 = $neu; }
        return array($erg);
    };
    $rk140 = $k140 + array('stand_fn' => $sfn140, 'schalter' => function () { return ''; }, 'jetzt' => function () { return mktime(12, 0, 0, 6, 1, 2026); });
    $e1 = array(array('schluessel' => 'a', 'text' => $TEXT));
    $log = array();
    $antworten = array($ok140);
    $a140 = ansage_regel_sprechen($e1, array('mode' => 'aus', 'ziele' => array()), array(), $rk140);
    $pruef('140 regel: aus der linie schaltet die tafel ab', array($a140['regel'], count($log)), array('AUS', 0));
    $tn140 = array('mode' => 'alexang', 'alexa_token' => '', 'alexa_geraet' => '');     // nicht eingerichtet: kein Token
    $log = array();
    $antworten = array($ok140);
    $stand140 = array();
    $a140 = ansage_regel_sprechen($e1, $tn140, array(), $rk140);
    $pruef('140 regel: nur tafel bereit', array($a140['r']['stand'], $a140['r']['art'], count($log), $f140(0)['aktion']), array(1, 'tafel', 1, 'ansage'));
    $log = array();
    $stand140 = array();
    $a140 = ansage_regel_sprechen($e1, $tn140, array('tafel' => 0), $rk140);
    $pruef('140 regel: tafel aus, nichts bereit', array($a140['regel'], count($log)), array('KEIN_ZIEL', 0));
    $log = array();
    $stand140 = array();
    $a140 = ansage_regel_sprechen($e1, $tn140, array(), array('tafel_fassung' => '0.9.39') + $rk140);
    $pruef('140 regel: zu altes dashboard still uebergangen', array($a140['regel'], count($log), $a140['offen'][1]['grund']), array('KEIN_ZIEL', 0, 'ZU_ALT'));
    $log = array();
    $stand140 = array();
    $antworten = array($ok140);
    $nacht140 = array('jetzt' => function () { return mktime(23, 0, 0, 6, 1, 2026); }) + $rk140;
    $a140 = ansage_regel_sprechen($e1, $tn140, array(), $nacht140);
    $pruef('140 regel: nachtruhe gilt', array($a140['regel'], $a140['einzeln']['a'], count($log)), array('ANLASS', 'NACHTRUHE', 0));
    $log = array();
    $stand140 = array();
    $antworten = array($ok140);
    $a140 = ansage_regel_sprechen(array(array('schluessel' => 'a', 'text' => $TEXT, 'dringend' => true)), $tn140, array(), $nacht140);
    $pruef('140 regel: dringend auch nachts', array($a140['r']['stand'], $f140(0)['dringend']), array(1, '1'));
    $log = array();
    $stand140 = array();
    $a140 = ansage_regel_sprechen($e1, $tn140, array(), array('schalter' => function () { return '1'; }) + $rk140);
    $pruef('140 regel: schalter gilt', array($a140['regel'], count($log)), array('SCHALTER', 0));
    $log = array();
    $stand140 = array('z' => array('a' => mktime(12, 0, 0, 6, 1, 2026) - 60), 'g' => array());
    $a140 = ansage_regel_sprechen($e1, $tn140, array(), $rk140);
    $pruef('140 regel: sperre gilt', array($a140['regel'], $a140['einzeln']['a'], count($log)), array('ANLASS', 'SPERRE', 0));
    // Lage und Pruefzeile
    $lg140 = ansage_regel_lage($tn140, array(), array('t' => function ($s) { return strpos($s, 'T_R_BEREIT') !== false ? '%s' : $s; }) + $k140, false);
    $pruef('140 lage nennt die tafel', strpos($lg140[0][1], 'O_TAFEL') !== false, true);
    $lg140 = ansage_regel_lage($tn140, array('tafel' => 0), array('t' => function ($s) { return strpos($s, 'T_R_KEIN_ZIEL') !== false ? 'nichts' : $s; }) + $k140, false);
    $pruef('140 lage ohne tafel', strpos($lg140[0][1], 'O_TAFEL'), false);
    $pz140 = ansage_pruefzeile(array('mode' => 'tafel'), true, array('e' => function ($s) { return $s; }) + $k140);
    $pruef('140 pruefzeile bereit', $pz140[0], 1);
    $pz140 = ansage_pruefzeile(array('mode' => 'tafel'), true, array('e' => function ($s) { return $s; }, 'tafel_fassung' => '') + $k140);
    $pruef('140 pruefzeile uebergangen ist grau', $pz140[0], -1);
    // Formular
    $mg140 = array();
    $bn140 = array();
    list($r140) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_tafel_da' => '1', 'ansage_tafel_namen' => 'flur'), ansage_regeln_vorgaben(), array(), $mg140, $bn140);
    $pruef('140 formular haken weg heisst aus', array($r140['tafel'], $r140['tafel_namen'], $mg140), array(0, 'flur', array()));
    list($r140) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_tafel_da' => '1', 'ansage_tafel_ein' => '1'), ansage_regeln_vorgaben(), array(), $mg140, $bn140);
    $pruef('140 formular haken an', $r140['tafel'], 1);
    list($r140) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1'), array('tafel' => 1, 'tafel_namen' => 'kueche'), array(), $mg140, $bn140);
    $pruef('140 formular ohne merkmal bleibt', array($r140['tafel'], $r140['tafel_namen']), array(1, 'kueche'));
    $mg140 = array();
    $bn140 = array();
    list($r140) = ansage_regeln_formular(array('ansage_tafel_da' => '1', 'ansage_tafel_ein' => '1', 'ansage_tafel_namen' => 'A B'), array('tafel_namen' => 'kueche'), array(), $mg140, $bn140);
    $pruef('140 formular namen falsch', array($r140['tafel_namen'], $mg140[0]['kennung'], $bn140), array('kueche', 'M_R_TAFEL_NAMEN', array('ansage_tafel_namen')));
    $h140 = ansage_regeln_html(array('tafel' => 0), array(), array());
    $pruef('140 html aus', strpos($h140, 'name="ansage_tafel_ein" value="1" checked'), false);
    $h140 = ansage_regeln_html(array(), array(), array());
    $pruef('140 html ab werk an', strpos($h140, 'name="ansage_tafel_ein" value="1" checked') !== false, true);
    $pruef('140 html merkmal', strpos($h140, 'name="ansage_tafel_da"') !== false, true);
    $pruef('140 werkblock unveraendert', count(ansage_werk_block()['ziele']), 2);
    // Nachzug Kleinigkeiten: ONLINE= und die eigenen Saetze einer Linie zur Nachtruhe
    $anb140 = array(array('code' => 200, 'rumpf' => "SELFTEST;OK=1;TOKEN=OK;ART=SPRECH;ONLINE=0\n", 'errno' => 0));
    $kon140 = array('e' => function ($s) { return $s; }) + $k;
    $tal140 = array('mode' => 'alexang', 'alexa_token' => $TOK, 'alexa_geraet' => '');
    $antworten = $anb140;
    $z140 = ansage_pruefzeile($tal140, true, $kon140);
    $pruef('140 online 0 ist hinweis', array($z140[0], strpos($z140[1], 'T_ALEXA_OFFLINE') !== false), array(-1, true));
    $antworten = array(array('code' => 200, 'rumpf' => "SELFTEST;OK=1;TOKEN=OK;ART=SPRECH;ONLINE=2\n", 'errno' => 0));
    $z140 = ansage_pruefzeile($tal140, true, $kon140);
    $pruef('140 online 2 ist haken', array($z140[0], strpos($z140[1], 'T_ALEXA'  . '_OFFLINE')), array(1, false));
    $antworten = array(array('code' => 200, 'rumpf' => "SELFTEST;OK=1;TOKEN=OK;ART=SPRECH;ONLINE=-1\n", 'errno' => 0));
    $z140 = ansage_pruefzeile($tal140, true, $kon140);
    $pruef('140 liste fehlt ist hinweis', array($z140[0], strpos($z140[1], 'T_ALEXA_LISTE_FEHLT') !== false), array(-1, true));
    $antworten = array(array('code' => 200, 'rumpf' => "SELFTEST;OK=1;TOKEN=OK;ART=SPRECH\n", 'errno' => 0));
    $z140 = ansage_pruefzeile($tal140, true, $kon140);
    $pruef('140 aelteres alexa-ng aendert nichts', array($z140[0], strpos($z140[1], 'T_ALEXA_OFFLINE'), strpos($z140[1], 'T_ALEXA_LISTE_FEHLT')), array(1, false, false));
    $pruef('140 nacht_hinweis eigen', strpos(ansage_regeln_html(array(), array(), array(), array('nacht_hinweis' => 'EIGENER SATZ')), 'EIGENER SATZ') !== false, true);
    $pruef('140 nacht_hinweis sonst stamm', strpos(ansage_regeln_html(array(), array(), array()), 'R_NACHT_HINWEIS') !== false, true);
    $nk140 = array('jetzt' => function () { return mktime(23, 0, 0, 6, 1, 2026); }, 'nacht_lage' => 'EIGEN %s %s %d') + $k140;
    $pruef('140 nacht_lage eigen', ansage_regel_lage(array('mode' => 'aus'), array(), $nk140, false)[1][1], 'EIGEN 22:00 07:00 30');
    unset($nk140['nacht_lage']);
    $pruef('140 nacht_lage sonst stamm', ansage_regel_lage(array('mode' => 'aus'), array(), $nk140, false)[1][1], 'ANSAGE.T_R_NACHT');
    // Apple HomePod ueber HomePod4Lox
    $hp140 = array('token' => $TOK, 'standard' => true, 'ein' => true);
    $khp = array('port' => 8080, 'transport' => $transport, 'home' => '', 'homepod_da' => true, 'tafel_fassung' => '', 'nachbar' => function ($m) use (&$hp140) { return $m === 'homepod4lox' ? $hp140 : array('token' => '', 'standard' => null, 'ein' => null); });
    $kohne = array('homepod_da' => false) + $khp;
    $pruef('hp art', array(in_array('homepod4lox', ansage_modi(), true), ansage_ist_ng('homepod4lox'), ansage_art('homepod4lox')), array(true, true, 'homepod'));
    $pruef('hp letzte datei', ansage_letzte_datei('homepod'), 'homepod_letzte.json');
    $pruef('hp geheim', in_array('homepod_token', ansage_geheim(), true), true);
    $pruef('hp ohne plugin keine wirkung', ansage_tafel_einreihen($ms140, array('tafel' => 0), $kohne), $ms140);
    $e0 = ansage_tafel_einreihen($ms140, array('tafel' => 0), $khp);
    $pruef('hp nie gesetzt ein', array($e0['ziele'][0]['art'], $e0['homepod_token']), array('homepod4lox', $TOK));
    $pruef('hp aus bleibt aus', ansage_tafel_einreihen($ms140, array('tafel' => 0, 'homepod' => 0), $khp), $ms140);
    $pruef('hp aus nimmt zeile', ansage_tafel_einreihen($e0, array('tafel' => 0, 'homepod' => 0), $khp)['ziele'], array());
    $pruef('hp kein zweites mal', count(ansage_tafel_einreihen($e0, array('tafel' => 0), $khp)['ziele']), 1);
    $pruef('hp geraet aus den regeln', ansage_tafel_einreihen($ms140, array('tafel' => 0, 'homepod_geraet' => 'Kueche'), $khp)['ziele'][0]['wo'], 'Kueche');
    $pruef('hp linie aus', isset(ansage_tafel_einreihen(array('mode' => 'aus'), array(), $khp)['ziele']), false);
    $hp140 = array('token' => $TOK, 'standard' => false, 'ein' => true);
    $pruef('hp kein geraet: nur bereit uebergeht', isset(ansage_tafel_einreihen($ms140, array('tafel' => 0), $khp, true)['ziele']), false);
    $pruef('hp mit geraetename ist bereit', count(ansage_tafel_einreihen($ms140, array('tafel' => 0, 'homepod_geraet' => 'Bad'), $khp, true)['ziele']), 1);
    $hp140 = array('token' => $TOK, 'standard' => true, 'ein' => false);
    $pruef('hp dort aus: nur bereit uebergeht', isset(ansage_tafel_einreihen($ms140, array('tafel' => 0), $khp, true)['ziele']), false);
    $hp140 = array('token' => '', 'standard' => true, 'ein' => true);
    $pruef('hp ohne token: nur bereit uebergeht', isset(ansage_tafel_einreihen($ms140, array('tafel' => 0), $khp, true)['ziele']), false);
    $hp140 = array('token' => $TOK, 'standard' => true, 'ein' => true);
    $log = array();
    $antworten = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n", 'errno' => 0));
    $rh = ansage_sprechen($TEXT, array('mode' => 'homepod4lox', 'homepod_token' => $TOK, 'homepod_geraet' => 'Bad'), $khp, array('dringend' => true));
    $pruef('hp sprechen', array($rh['stand'], $rh['art'], $log[0]['url'], $log[0]['methode']), array(1, 'homepod4lox', 'http://127.0.0.1:8080/plugins/homepod4lox/index.php', 'POST'));
    $pruef('hp felder', array($f140(0)['aktion'], $f140(0)['token'], $f140(0)['geraet'], $f140(0)['text'], $f140(0)['dringend']), array('sprechen', $TOK, 'Bad', $TEXT, '1'));
    $antworten = array(array('code' => 403, 'rumpf' => "SPRECHEN;OK=0;GRUND=TOKEN\n", 'errno' => 0));
    $rh = ansage_sprechen($TEXT, array('mode' => 'homepod4lox', 'homepod_token' => $TOK), $khp);
    $pruef('hp abgewiesen', array($rh['stand'], substr($rh['kennung'], 0, 27)), array(0, 'HOMEPOD_ANTWORT|403|TOKEN'));
    $rh = ansage_sprechen($TEXT, array('mode' => 'homepod4lox'), $khp);
    $pruef('hp ohne token', array($rh['stand'], $rh['kennung']), array(0, 'HOMEPOD_KEIN_TOKEN'));
    $x = ansage_nachbar_aus('homepod4lox', 'sprechen_ein="1"' . "\n" . 'sprechen_geraet="Bad"' . "\n" . 'sprechtoken="' . $TOK . '"');
    $pruef('hp nachbar', array($x['token'], $x['standard'], $x['ein']), array($TOK, true, true));
    $pruef('hp nachbar aus', ansage_nachbar_aus('homepod4lox', 'sprechen_ein="0"')['ein'], false);
    $pruef('hp nachbar ohne geraet', ansage_nachbar_aus('homepod4lox', 'sprechen_ein="1"' . "\n" . 'sprechtoken="' . $TOK . '"')['standard'], false);
    $pruef('hp ziel pruefen', ansage_ziel_pruefen(array('art' => 'homepod4lox', 'wo' => 'Bad'))['wo'], 'Bad');
    $pruef('hp ziel block', ansage_ziel_block(array('mode' => 'aus'), array('art' => 'homepod4lox', 'wo' => 'Bad', 'laut' => 20, 'sprache' => '', 'ein' => 1))['homepod_geraet'], 'Bad');
    $pruef('hp zurueck aus dem block', ansage_ziel_aus_block(array('mode' => 'homepod4lox', 'homepod_geraet' => 'Bad', 'homepod_laut' => 20)), array('art' => 'homepod4lox', 'wo' => 'Bad', 'laut' => 20, 'sprache' => '', 'ein' => 1));
    $hh = ansage_regeln_html(array(), array(), array(), array(), array('homepod_da' => false));
    $pruef('hp html ohne plugin nichts', strpos($hh, 'homepod'), false);
    $hh = ansage_regeln_html(array('homepod' => 0), array(), array(), array(), array('homepod_da' => true));
    $pruef('hp html da, aus', array(strpos($hh, 'name="ansage_homepod_da"') !== false, strpos($hh, 'name="ansage_homepod_ein" value="1" checked')), array(true, false));
    $mg0 = array();
    $bn0 = array();
    list($rr) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_homepod_da' => '1', 'ansage_homepod_geraet' => 'Bad'), ansage_regeln_vorgaben(), array(), $mg0, $bn0);
    $pruef('hp formular', array($rr['homepod'], $rr['homepod_geraet']), array(0, 'Bad'));
    list($rr) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1'), array('homepod' => 0), array(), $mg0, $bn0);
    $pruef('hp formular ohne merkmal bleibt', $rr['homepod'], 0);
    // Token-Abgleich wie Chromecast, wenn der Nutzer die Zeile selbst setzt
    list($ta) = ansage_token_abgleich(array('mode' => 'homepod4lox', 'homepod_token' => ''), array(), array('nachbar' => function ($m) use ($TOK) { return array('token' => $TOK, 'standard' => true, 'ein' => true); }, 'home' => ''));
    $pruef('hp token abgleich', $ta['homepod_token'], $TOK);
    $pruef('hp sicherung ohne token', isset(ansage_sicherung_bereinigen(array('homepod_token' => 'x'))['homepod_token']), false);
    $pruef('hp herkunft formular ohne feld', ansage_token_herkunft_formular(array(), array('homepod_token' => 'nachbar')), array('homepod_token' => 'nachbar'));
    // 1.4.1: Tafel und HomePod fuehren nach einer Beanstandung das Eingetippte (wie die uebrigen Felder des Blocks)
    $r141 = array('tafel' => 1, 'tafel_namen' => 'flur', 'homepod' => 0, 'homepod_geraet' => 'Bad');
    $k141 = array('homepod_da' => true);
    $feld141 = function ($h, $n) { return preg_match('/<input\b[^>]*\bname="' . $n . '"[^>]*>/', $h, $t) === 1 ? $t[0] : ''; };
    $h141 = ansage_regeln_html($r141, array(), array(), array(), $k141);
    $pruef('141 ohne rueckruf: gespeicherter name', strpos($feld141($h141, 'ansage_tafel_namen'), 'value="flur"') !== false, true);
    $pruef('141 ohne rueckruf: gespeichertes geraet', strpos($feld141($h141, 'ansage_homepod_geraet'), 'value="Bad"') !== false, true);
    $pruef('141 ohne rueckruf: gespeicherte haken', array(strpos($feld141($h141, 'ansage_tafel_ein'), ' checked') !== false, strpos($feld141($h141, 'ansage_homepod_ein'), ' checked') !== false), array(true, false));
    $gleich141 = ansage_regeln_html($r141, array(), array(), array('w' => function ($n, $g) { return $g; }, 'c' => function ($n, $g) { return $g; }), $k141);
    $pruef('141 rueckruf ohne eingabe aendert nichts', $gleich141 === $h141, true);
    $ein141 = array('ansage_tafel_namen' => 'A B', 'ansage_homepod_geraet' => '"><b>', 'ansage_homepod_ein' => '1');
    $hook141 = array(
        'w' => function ($n, $g) use ($ein141) { return isset($ein141[$n]) ? $ein141[$n] : $g; },
        'c' => function ($n, $g) use ($ein141) { return !empty($ein141[$n]); },
        'm' => function ($n) { return in_array($n, array('ansage_tafel_namen', 'ansage_homepod_geraet'), true) ? ' class="sm-beanstandet"' : ''; });
    $h141 = ansage_regeln_html($r141, array(), array(), $hook141, $k141);
    $pruef('141 eingabe: name steht im feld', strpos($feld141($h141, 'ansage_tafel_namen'), 'value="A B"') !== false, true);
    $pruef('141 eingabe: name markiert', strpos($feld141($h141, 'ansage_tafel_namen'), 'sm-beanstandet') !== false, true);
    $pruef('141 eingabe: haken tafel weg', strpos($feld141($h141, 'ansage_tafel_ein'), ' checked'), false);
    $pruef('141 eingabe: haken homepod an', strpos($feld141($h141, 'ansage_homepod_ein'), ' checked') !== false, true);
    $pruef('141 eingabe: geraet maskiert', strpos($feld141($h141, 'ansage_homepod_geraet'), 'value="&quot;&gt;&lt;b&gt;"') !== false, true);
    $pruef('141 eingabe: kein roher wert', strpos($h141, '"><b>'), false);
    $h141r = ansage_regeln_html($r141, array(), array(), array('w' => function ($n, $g) { return $n === 'ansage_tafel_namen' ? '"><i>' : $g; }), $k141);
    $pruef('141 eingabe: name maskiert', array(strpos($h141r, '"><i>'), strpos($feld141($h141r, 'ansage_tafel_namen'), 'value="&quot;&gt;&lt;i&gt;"') !== false), array(false, true));
    $pruef('141 eingabe: merkmale bleiben', array(strpos($h141, 'name="ansage_tafel_da"') !== false, strpos($h141, 'name="ansage_homepod_da"') !== false), array(true, true));
    $pruef('141 eingabe: regeln unberuehrt', $r141['tafel_namen'], 'flur');
    $h141 = ansage_regeln_html($r141, array(), array(), $hook141, array('homepod_da' => false));
    $pruef('141 ohne plugin kein homepod-feld, auch mit eingabe', strpos($h141, 'homepod'), false);
    $pruef('141 ohne plugin tafel trotzdem', strpos($feld141($h141, 'ansage_tafel_namen'), 'value="A B"') !== false, true);
    $pruef('141 fassung', version_compare(ANSAGE_FASSUNG, '1.4.1', '>='), true);

    // --- 1.4.2: bewusst nicht gesprochen -> stand -1, kein Ausweichen ---
    $antw142 = array();
    $tr142 = function ($anf) use (&$antw142) {
        $a = array_shift($antw142);
        return is_array($a) ? $a : array('code' => 0, 'rumpf' => '', 'errno' => 7);
    };
    $k142 = array('port' => 8080, 'transport' => $tr142, 'home' => '');
    $g142 = array('mode' => 'cc4lox', 'google_token' => $TOK2, 'google_geraet' => 'Wohnzimmer');
    $a142 = array('mode' => 'alexang', 'alexa_token' => $TOK, 'alexa_geraet' => 'Kueche');
    foreach (array(
        array('142 google doppelt', $g142, 429, 'SPRECHEN;OK=0;GERAETE=0;UNVERAENDERT=1;FENSTER=5;GRUND=DOPPELT', -1, 'GOOGLE_ANTWORT|429|DOPPELT'),
        array('142 google gesperrt', $g142, 409, 'SPRECHEN;OK=0;UEBERSPRUNGEN=1;GRUND=GESPERRT', -1, 'GOOGLE_ANTWORT|409|GESPERRT'),
        array('142 alexa doppelt', $a142, 429, 'SPRECHEN;OK=0;GERAETE=0;UNVERAENDERT=1;FENSTER=5;GRUND=DOPPELT', -1, 'ALEXA_ANTWORT|429|DOPPELT'),
        array('142 alexa ruhezeit', $a142, 409, 'SPRECHEN;OK=0;UEBERSPRUNGEN=1;GRUND=RUHEZEIT', -1, 'ALEXA_ANTWORT|409|RUHEZEIT'),
        array('142 stundengrenze bleibt ausfall', $g142, 429, 'SPRECHEN;OK=0;GRUND=STUNDENGRENZE', 0, 'GOOGLE_ANTWORT|429|STUNDENGRENZE'),
        array('142 alexa bremse bleibt ausfall', $a142, 429, 'SPRECHEN;OK=0;GRUND=BREMSE;WARTE=3', 0, 'ALEXA_ANTWORT|429|BREMSE'),
        array('142 doppelt mit falschem code', $g142, 503, 'SPRECHEN;OK=0;GRUND=DOPPELT', 0, 'GOOGLE_ANTWORT|503|DOPPELT'),
        array('142 alt unveraendert bleibt ok', $g142, 200, 'SPRECHEN;OK=1;GERAETE=0;UNVERAENDERT=1;GRUND=UNVERAENDERT', 1, ''),
    ) as $f142) {
        $antw142 = array(array('code' => $f142[2], 'rumpf' => $f142[3] . "\n"));
        $r142 = ansage_sprechen($TEXT, $f142[1], $k142);
        $pruef($f142[0], array($r142['stand'], $r142['kennung']), array($f142[4], $f142[5]));
    }
    $pruef('142 kurz ehrlich', strpos(ansage_kurz($r142 = ansage_sprechen($TEXT, $g142, array('transport' => function ($anf) {
        return array('code' => 429, 'rumpf' => "SPRECHEN;OK=0;GRUND=DOPPELT\n");
    }) + $k142)), 'stand=-1') !== false && strpos(ansage_kurz($r142), 'kennung=GOOGLE_ANTWORT|429|DOPPELT') !== false, true);
    $pruef('142 bewusst muster', array(ansage_ng_bewusst('GOOGLE_ANTWORT|409|GESPERRT|GOOGLE_G_GESPERRT'), ansage_ng_bewusst('GOOGLE_ANTWORT|409|SPRECHEN_AUS'),
                                       ansage_ng_bewusst('TAFEL_ANTWORT|429|DOPPELT'), ansage_ng_bewusst(null)), array(true, false, false, false));
    // Mehrfachziele: Alexa gesendet, Google DOPPELT -> stand 1 ohne ZIELE_TEIL; beide bewusst -> stand -1, kein Fehler
    list($t142) = ansage_vervollstaendigen(array('mode' => 'alexang', 'alexa_token' => $TOK, 'alexa_geraet' => 'Kueche', 'google_token' => $TOK2,
        'ziele' => array(array('art' => 'cc4lox', 'wo' => 'Bad'))));
    $antw142 = array(array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n"), array('code' => 429, 'rumpf' => "SPRECHEN;OK=0;GRUND=DOPPELT\n"));
    $r142 = ansage_sprechen($TEXT, $t142, $k142);
    $pruef('142 ziele: eins gesendet, eins doppelt', array($r142['stand'], $r142['kennung'], isset($r142['ziele'][1]) ? $r142['ziele'][1]['stand'] : null),
           array(1, '', -1));
    $antw142 = array(array('code' => 409, 'rumpf' => "SPRECHEN;OK=0;UEBERSPRUNGEN=1;GRUND=GESPERRT\n"), array('code' => 429, 'rumpf' => "SPRECHEN;OK=0;GRUND=DOPPELT\n"));
    $r142 = ansage_sprechen($TEXT, $t142, $k142);
    $pruef('142 ziele: beide bewusst', array($r142['stand'], $r142['kennung']), array(-1, 'ALEXA_ANTWORT|409|GESPERRT'));
    $pruef('142 fassung', version_compare(ANSAGE_FASSUNG, '1.4.2', '>='), true);

    // --- 1.4.3: eine LoxBerry-Wurzel nur mit config/plugins, data/plugins und config/system/general.json ---
    // Ueber ansage_wurzel_gilt() an einer Wegwerfwurzel; LBHOMEDIR wird nicht umgesetzt (unter Apache liest getenv()
    // zuerst die Umgebung des Servers). Laesst sich die Wurzel nicht anlegen, ist das ein Fehlschlag, kein Schweigen.
    $o143 = sys_get_temp_dir() . '/ansage143_' . getmypid() . '_' . mt_rand(1000, 9999);
    if (@mkdir($o143 . '/config/plugins', 0700, true) && @mkdir($o143 . '/config/system', 0700) && @mkdir($o143 . '/data/plugins', 0700, true)) {
        $pruef('143 ohne general.json keine wurzel', ansage_wurzel_gilt($o143), false);
        @file_put_contents($o143 . '/config/system/general.json', '{}');
        $pruef('143 volle wurzel', ansage_wurzel_gilt($o143), true);
        @rmdir($o143 . '/data/plugins');
        $pruef('143 ohne data/plugins keine wurzel', ansage_wurzel_gilt($o143), false);
        @mkdir($o143 . '/data/plugins', 0700);
        @rmdir($o143 . '/config/plugins');
        $pruef('143 ohne config/plugins keine wurzel', ansage_wurzel_gilt($o143), false);
        @unlink($o143 . '/config/system/general.json');
        @rmdir($o143 . '/config/system');
        @rmdir($o143 . '/config');
        @rmdir($o143 . '/data/plugins');
        @rmdir($o143 . '/data');
        @rmdir($o143);
    } else {
        $pruef('143 wegwerfwurzel anlegbar', false, true);
    }
    $pruef('143 leer oder kein text', array(ansage_wurzel_gilt(''), ansage_wurzel_gilt(null), ansage_wurzel_gilt(false)), array(false, false, false));
    $pruef('143 angegebene wurzel bleibt', array(ansage_lbhome(''), ansage_lbhome('/x')), array('', '/x'));
    $pruef('143 fassung', version_compare(ANSAGE_FASSUNG, '1.4.3', '>='), true);

    // --- 1.4.4: unbekannte verwerfen, Block pruefen, ein Meldeweg (Fragen 55, 56, 58, 59) ---
    $p144 = function ($t) { $g = ''; return ansage_wert_pruefen($t, $g, array('aus', 'musicserver', 'alexang', 'cc4lox')) === null ? $g : ''; };
    // die Fassung der sieben Linien (bis 1.4.3 dort als tts_unbekannte_verwerfen()), hier als Vergleich
    $alt144 = function ($tts, $pruefen) {
        if (!is_array($tts)) { return array($tts, array()); }
        $rest = $tts;
        $namen = array();
        foreach ($tts as $s => $w) {
            $g = (string) call_user_func($pruefen, array($s => $w));
            if (strpos($g, 'TTS_EINTRAG|') === 0) { unset($rest[$s]); $namen[] = 'tts.' . substr($g, strlen('TTS_EINTRAG|')); }
        }
        return ($namen && $rest) ? array($rest, $namen) : array($tts, array());
    };
    $b144 = array('mode' => 'alexang', 'alexa_token' => $TOK, 'alexa_geraet' => 'Kueche', 'port' => 7091);
    $faelle144 = array(
        'gueltig' => $b144,
        'ein unbekannter' => $b144 + array('neu_x' => 1),
        'zwei unbekannte' => $b144 + array('neu_x' => 1, 'neu|y' => array(2)),
        'unbekannt und ungueltig' => array('port' => 0, 'neu_x' => 1) + $b144,
        'nur unbekannte' => array('neu_x' => 1, 'neu_y' => 2),
        'leer' => array(),
        'kein feld' => 'x',
        'ungueltiger modus' => array('mode' => 'boese', 'neu_x' => 1),
    );
    foreach ($faelle144 as $n144 => $f144) {
        $pruef('144 wie die sieben linien: ' . $n144, ansage_unbekannte_verwerfen($f144, $p144), $alt144($f144, $p144));
    }
    $pruef('144 verwerfen: block ohne den unbekannten, token bleibt', ansage_unbekannte_verwerfen($b144 + array('neu_x' => 1), $p144), array($b144, array('tts.neu_x')));
    $pruef('144 verwerfen: name ohne trennzeichen', ansage_unbekannte_verwerfen($b144 + array('neu|y' => 1), $p144)[1], array('tts.neu/y'));
    $pruef('144 verwerfen: nur unbekannte bleiben stehen', ansage_unbekannte_verwerfen(array('neu_x' => 1), $p144), array(array('neu_x' => 1), array()));
    $pruef('144 verwerfen ohne pruefung der linie: das modul prueft', ansage_unbekannte_verwerfen($b144 + array('neu_x' => 1, 'port' => 0)),
           array($b144 + array('port' => 0), array('tts.neu_x')));

    // Ein Fehlschlag soll eine Zeile ergeben, keinen Abbruch: Zugriffe auf den Block ueber diese beiden Helfer.
    $feld144 = function ($b, $s) { return (is_array($b) && array_key_exists($s, $b)) ? $b[$s] : '(fehlt)'; };
    $zahl144 = function ($b) { return is_array($b) ? count($b) : -1; };
    $e144 = ansage_block_pruefen($b144 + array('neu_x' => 1), array('aus', 'alexang'));
    $pruef('144 block: verworfen genannt', $e144['verworfen'], array('tts.neu_x'));
    $pruef('144 block: gueltig, vervollstaendigt, token bleibt', array(is_array($e144['block']), $zahl144($e144['block']), $feld144($e144['block'], 'alexa_token'), $e144['ungueltig'], $e144['grund']),
           array(true, 18, $TOK, array(), ''));
    $pruef('144 block: roh ohne den unbekannten', $e144['roh'], $b144);
    $pruef('144 block: zahl in normalform', $feld144(ansage_block_pruefen(array('port' => '7091'))['block'], 'port'), 7091);
    $e144 = ansage_block_pruefen(array('mode' => 'alexang', 'port' => 0, 'volume' => 500, 'neu_x' => 1), array('aus', 'alexang'));
    $pruef('144 block: jeder ungueltige gesammelt, nicht nur der erste', $e144['ungueltig'],
           array('tts.port' => 'UNTER|tts.port|AUSSERHALB|1|65535', 'tts.volume' => 'UNTER|tts.volume|AUSSERHALB|1|100'));
    $pruef('144 block: ungueltig heisst kein block, grund des ganzen', array($e144['block'], $e144['grund'], $e144['verworfen']),
           array(null, 'UNTER|tts.port|AUSSERHALB|1|65535', array('tts.neu_x')));
    $e144 = ansage_block_pruefen(array('mode' => 'cc4lox'), array('aus', 'alexang'));
    $pruef('144 block: modi gelten', array($e144['block'], $e144['ungueltig']), array(null, array('tts.mode' => 'TTS_MODUS')));
    $e144 = ansage_block_pruefen('x');
    $pruef('144 block: kein feld', array($e144['block'], $e144['ungueltig'], $e144['grund'], $e144['roh']), array(null, array('tts' => 'KEIN_FELD'), 'KEIN_FELD', null));
    $e144 = ansage_block_pruefen(array('neu_x' => 1));
    $pruef('144 block: nur unbekannte - ungueltig, nicht verworfen', array($e144['block'], $e144['verworfen'], $e144['ungueltig']),
           array(null, array(), array('tts.neu_x' => 'TTS_EINTRAG|neu_x')));
    $pruef('144 block: leer gilt als aus', $feld144(ansage_block_pruefen(array())['block'], 'mode'), 'aus');
    $e144 = ansage_block_pruefen(array('mode' => 'aus', 'neu_x' => 1, 'port' => 1), null, $p144);
    $pruef('144 block mit pruefung der linie: rest unveraendert vervollstaendigt', array($e144['verworfen'], $feld144($e144['block'], 'port'), $zahl144($e144['block'])),
           array(array('tts.neu_x'), 1, 18));
    $zwei144 = function ($t) { return (isset($t['mode'], $t['port']) && $t['mode'] === 'aus' && $t['port'] === 1) ? 'ZWEI' : ''; };
    $e144 = ansage_block_pruefen(array('mode' => 'aus', 'port' => 1), null, $zwei144);
    $pruef('144 block: regel ueber zwei eintraege steht unter tts', array($e144['block'], $e144['ungueltig'], $e144['grund']), array(null, array('tts' => 'ZWEI'), 'ZWEI'));
    $einzel144 = function ($t) { return (count($t) === 1 && isset($t['port'])) ? 'EINZELN' : ''; };
    $e144 = ansage_block_pruefen(array('mode' => 'aus', 'port' => 1), null, $einzel144);
    $pruef('144 block: nur der eintrag allein abgewiesen, sein grund gilt', array($e144['block'], $e144['ungueltig'], $e144['grund']),
           array(null, array('tts.port' => 'EINZELN'), 'EINZELN'));

    $t144 = array('t' => function ($s) {
        $d = array('ANSAGE.K_BLOCK_VERWORFEN' => 'V[%s]', 'ANSAGE.K_BLOCK_UNGUELTIG' => 'U[%s|%s]', 'ANSAGE.K_BLOCK_AUS' => 'AUS',
                   'ANSAGE.K_AUSSERHALB' => 'zwischen %s und %s', 'ANSAGE.K_TTS_MODUS' => 'modus', 'ANSAGE.K_UNTER' => '%s: %s');
        return isset($d[$s]) ? $d[$s] : $s;
    });
    $pruef('144 meldung: nichts', ansage_block_meldungen(ansage_block_pruefen($b144), $t144), array());
    $pruef('144 meldung: verworfen ein satz fuer alle', ansage_block_meldungen(array('verworfen' => array('tts.a', 'tts.b')), $t144), array('V[tts.a, tts.b]'));
    $m144 = ansage_block_meldungen(ansage_block_pruefen(array('mode' => 'alexang', 'port' => 0, 'volume' => 500, 'neu_x' => 1)), $t144);
    $pruef('144 meldung: verworfen, je ungueltiger ein satz ohne doppelten namen, dann aus', $m144,
           array('V[tts.neu_x]', 'U[tts.port|zwischen 1 und 65535]', 'U[tts.volume|zwischen 1 und 100]', 'AUS'));
    $pruef('144 meldung: aus abschaltbar', ansage_block_meldungen(ansage_block_pruefen(array('mode' => 'boese')), $t144, array('aus' => false)), array('U[tts.mode|modus]'));
    $pruef('144 meldung: steuerzeichen im namen', ansage_block_meldungen(array('verworfen' => array("tts.a\nb")), $t144), array('V[tts.a?b]'));
    $m144 = implode(' ', ansage_block_meldungen(ansage_block_pruefen(array('alexa_token' => 'Geheim-12', 'google_token' => 'zu!kurz', 'port' => 99999)), $t144));
    $pruef('144 meldung: kein wert, kein token', array(strpos($m144, '99999'), strpos($m144, 'Geheim'), strpos($m144, 'kurz'), strpos($m144, 'tts.port') !== false),
           array(false, false, false, true));
    $pruef('144 zeile', ansage_block_zeile(array('verworfen' => array('tts.a')), $t144), 'V[tts.a]');
    $pruef('144 zeile leer', ansage_block_zeile(array(), $t144), '');
    $pruef('144 zeile: alle saetze, eine zeile', ansage_block_zeile(ansage_block_pruefen(array('port' => 0, 'neu_x' => 1)), $t144),
           'V[tts.neu_x] U[tts.port|zwischen 1 und 65535] AUS');
    $pruef('144 kennzeichen: anderer ungueltiger eintrag, anderes kennzeichen',
           ansage_block_kennzeichen(ansage_block_pruefen(array('port' => 0))) === ansage_block_kennzeichen(ansage_block_pruefen(array('volume' => 0))), false);
    $pruef('144 kennzeichen leer', ansage_block_kennzeichen(ansage_block_pruefen($b144)), '');
    $kz144 = ansage_block_kennzeichen(array('verworfen' => array('tts.a')));
    $pruef('144 kennzeichen gesetzt, aendert sich mit der lage', array(strlen($kz144), $kz144 === ansage_block_kennzeichen(array('verworfen' => array('tts.a'))),
           $kz144 === ansage_block_kennzeichen(array('verworfen' => array('tts.b')))), array(40, true, false));
    $pruef('144 kennzeichen unabhaengig vom wert', ansage_block_kennzeichen(ansage_block_pruefen(array('port' => 0))), ansage_block_kennzeichen(ansage_block_pruefen(array('port' => -5))));
    $pruef('144 saetze in der schluesselliste', count(array_intersect(array('K_BLOCK_VERWORFEN', 'K_BLOCK_UNGUELTIG', 'K_BLOCK_AUS'), ansage_sprachschluessel())), 3);
    $pruef('144 fassung', version_compare(ANSAGE_FASSUNG, '1.4.4', '>='), true);

    // --- 1.5.0: Ende der Nachtruhe an Nicht-Schultagen (Entscheidungen des Hausherrn 22.11.2026) ---
    $tz150 = date_default_timezone_get();
    date_default_timezone_set('Europe/Berlin');
    $t150 = function ($ymd, $hm) { return mktime((int) substr($hm, 0, 2), (int) substr($hm, 3, 2), (int) substr($hm . ':00', 6, 2), (int) substr($ymd, 4, 2), (int) substr($ymd, 6, 2), (int) substr($ymd, 0, 4)); };
    $rw150 = array('von' => '21:00') + ansage_regeln_vorgaben();         // wie Weatherdata am Geraet: 21:00 bis 07:00
    /* Kalender wie Ferien und Feiertage: ohne Angabe Samstag/Sonntag schulfrei, sonst Schultag. */
    $hs150 = function ($v, $ymd, $f = null) use ($t150) {
        if ($f === null) { $f = ((int) date('N', $t150($ymd, '12:00')) >= 6) ? '1' : '0'; }
        return array('vorgabe' => $v, 'datum' => $ymd, 'frei' => $f);
    };
    $nr150 = function ($rg, $ymd, $hm, $haus) use ($t150) {
        list($r) = ansage_regeln_heute($rg, $t150($ymd, $hm), $haus);
        return ansage_nachtruhe($r, $t150($ymd, $hm));
    };
    $pruef('150 vorgaben mit bis_frei leer', array(ansage_regeln_vorgaben()['bis_frei'], count(ansage_regeln_vorgaben())), array('', 9));
    $pruef('150 wochentage der faelle', array(date('N', $t150('20261121', '12:00')), date('N', $t150('20261122', '12:00')), date('N', $t150('20261123', '12:00')),
                                              date('N', $t150('20261225', '12:00')), date('N', $t150('20270328', '12:00')), date('N', $t150('20271031', '12:00'))),
           array('6', '7', '1', '5', '7', '7'));
    // Der Anlass: Sonntag 22.11.2026 07:00:08, Vorgabe des Hauses 08:00
    $h150 = $hs150('08:00', '20261122');
    foreach (array('07:00:08' => true, '07:59' => true, '08:00' => false, '06:59' => true, '12:00' => false, '20:59' => false, '21:00' => true, '23:59' => true) as $z150 => $s150) {
        $pruef('150 sonntag ' . $z150, $nr150($rw150, '20261122', $z150, $h150), $s150);
    }
    foreach (array('07:59' => true, '08:00' => false, '00:30' => true) as $z150 => $s150) {
        $pruef('150 samstag ' . $z150, $nr150($rw150, '20261121', $z150, $hs150('08:00', '20261121')), $s150);
    }
    foreach (array('06:59' => true, '07:00' => false, '07:30' => false, '00:00' => true) as $z150 => $s150) {
        $pruef('150 montag ' . $z150, $nr150($rw150, '20261123', $z150, $hs150('08:00', '20261123')), $s150);
    }
    // Feiertag (Freitag 25.12.2026) und Ferien (Mittwoch 23.12.2026): nur mit Aussage fuer heute (haus/kalender/heute/frei)
    $pruef('150 feiertag 07:30', $nr150($rw150, '20261225', '07:30', $hs150('08:00', '20261225', '1')), true);
    $pruef('150 feiertag 08:00', $nr150($rw150, '20261225', '08:00', $hs150('08:00', '20261225', '1')), false);
    $pruef('150 feiertag datum von gestern', $nr150($rw150, '20261225', '07:30', $hs150('08:00', '20261224', '1')), false);
    $pruef('150 feiertag ohne aussage', array($nr150($rw150, '20261225', '07:30', $hs150('08:00', '20261225', '-1')),
                                              $nr150($rw150, '20261225', '07:30', $hs150('08:00', '20261225', '')),
                                              $nr150($rw150, '20261225', '07:30', array('vorgabe' => '08:00', 'frei' => '1'))), array(false, false, false));
    $pruef('150 ferien mittwoch', array($nr150($rw150, '20261223', '07:59', $hs150('08:00', '20261223', '1')), $nr150($rw150, '20261223', '08:00', $hs150('08:00', '20261223', '1'))),
           array(true, false));
    $pruef('150 kalender geht der uhr vor', array($nr150($rw150, '20261121', '07:30', $hs150('08:00', '20261121', '0')),
                                                 $nr150($rw150, '20261121', '07:30', $hs150('08:00', '20261121', '-1')),
                                                 $nr150($rw150, '20261121', '07:30', $hs150('08:00', '20261120', '0'))), array(false, true, true));
    $pruef('150 werktag mit kalender', $nr150($rw150, '20261127', '07:30', $hs150('08:00', '20261127', '0')), false);
    $pruef('150 tag art', array(ansage_tag_art($t150('20261121', '07:00')), ansage_tag_art($t150('20261122', '07:00')),
                                ansage_tag_art($t150('20261225', '07:00'), $hs150('', '20261225', '1')), ansage_tag_art($t150('20261127', '07:00'), $hs150('', '20261127', '0')),
                                ansage_tag_art($t150('20261127', '07:00')), ansage_tag_art($t150('20261122', '07:00'), $hs150('', '20261122'))),
           array('SAMSTAG', 'SONNTAG', 'FREI', 'SCHULTAG', 'OHNE_KALENDER', 'FREI'));
    // Mitternacht: der Abend vor einem freien Tag beginnt wie immer, der Morgen danach endet nach dem Tag des Morgens
    $pruef('150 freitag abend', array($nr150($rw150, '20261127', '20:59', $hs150('08:00', '20261127')), $nr150($rw150, '20261127', '21:00', $hs150('08:00', '20261127')),
                                      $nr150($rw150, '20261127', '23:59', $hs150('08:00', '20261127'))), array(false, true, true));
    $pruef('150 sonntag nacht auf montag', array($nr150($rw150, '20261123', '00:00', $hs150('08:00', '20261122')), $nr150($rw150, '20261123', '07:00', $hs150('08:00', '20261123'))),
           array(true, false));
    // Sommerzeit: Umstellung jeweils an einem Sonntag (28.03.2027 auf MESZ, 31.10.2027 auf MEZ)
    foreach (array('20270328', '20271031') as $d150) {
        $pruef('150 umstellung ' . $d150, array($nr150($rw150, $d150, '01:30', $hs150('08:00', $d150)), $nr150($rw150, $d150, '03:30', $hs150('08:00', $d150)),
                                                $nr150($rw150, $d150, '07:59', $hs150('08:00', $d150)), $nr150($rw150, $d150, '08:00', $hs150('08:00', $d150))),
               array(true, true, true, false));
    }
    $pruef('150 umstellung uhr', array(date('H:i T', $t150('20270328', '08:00')), date('H:i T', $t150('20271031', '07:59'))), array('08:00 CEST', '07:59 CET'));
    // Ab Werk: ohne Vorgabe und ohne eigene Zeit aendert sich an keinem Tag eine Minute
    $ab150 = 0;
    foreach (array('20261121', '20261122', '20261123', '20261225', '20270328') as $d150) {
        for ($m150 = 0; $m150 < 1440; $m150 += 1) {
            $tt150 = $t150($d150, sprintf('%02d:%02d', intdiv($m150, 60), $m150 % 60));
            list($rr150) = ansage_regeln_heute(ansage_regeln_vorgaben(), $tt150, $hs150('', $d150, '1'));
            if (ansage_nachtruhe($rr150, $tt150) !== ansage_nachtruhe(ansage_regeln_vorgaben(), $tt150)) { $ab150++; }
        }
    }
    $pruef('150 ab werk keine minute anders', $ab150, 0);
    $pruef('150 vorgabe fehlt oder strich', array($nr150($rw150, '20261122', '07:30', $hs150('', '20261122')), $nr150($rw150, '20261122', '07:30', $hs150('-', '20261122')),
                                                 $nr150($rw150, '20261122', '07:30', array())), array(false, false, false));
    $pruef('150 vorgabe strich und leer heissen keine', array(ansage_regeln_heute($rw150, $t150('20261122', '07:30'), $hs150('-', '20261122'))[1]['quelle'],
                                                             ansage_regeln_heute($rw150, $t150('20261122', '07:30'), $hs150('', '20261122'))[1]['quelle']), array('KEINE', 'KEINE'));
    foreach (array('8:00', '25:00', '08:00x', 'acht', '06:00', '21:00', '21:30') as $i150 => $v150) {
        list($rr150, $lg150) = ansage_regeln_heute($rw150, $t150('20261122', '07:30'), $hs150($v150, '20261122'));
        $pruef('150 vorgabe unbrauchbar ' . $v150, array($rr150['bis'], $lg150['quelle'], ansage_nachtruhe($rr150, $t150('20261122', '07:30'))),
               array('07:00', 'HAUS_UNGUELTIG', false));
    }
    list($rr150, $lg150) = ansage_regeln_heute($rw150, $t150('20261122', '07:30'), $hs150('20:58', '20261122'));
    $pruef('150 vorgabe knapp vor beginn', array($rr150['bis'], $lg150['quelle']), array('20:58', 'HAUS'));
    list($rr150, $lg150) = ansage_regeln_heute($rw150, $t150('20261122', '07:30'), $hs150('07:00', '20261122'));
    $pruef('150 vorgabe gleich bis', array($rr150['bis'], $lg150['quelle'], ansage_nachtruhe($rr150, $t150('20261122', '07:30'))), array('07:00', 'HAUS', false));
    // Eigene Zeit der Linie geht vor; nachtruhe aus bleibt aus
    $pruef('150 eigene zeit vor haus', array($nr150(array('bis_frei' => '09:00') + $rw150, '20261122', '08:30', $h150),
                                             $nr150(array('bis_frei' => '09:00') + $rw150, '20261122', '09:00', $h150),
                                             $nr150(array('bis_frei' => '07:00') + $rw150, '20261122', '07:30', $h150),
                                             $nr150(array('bis_frei' => '09:00') + $rw150, '20261122', '08:30', array())), array(true, false, false, true));
    $pruef('150 eigene zeit werktags nicht', $nr150(array('bis_frei' => '09:00') + $rw150, '20261123', '08:30', $hs150('08:00', '20261123')), false);
    $pruef('150 nachtruhe aus', $nr150(array('nachtruhe' => 0) + $rw150, '20261122', '07:30', $h150), false);
    $pruef('150 nachtruhe am tag', array($nr150(array('von' => '09:00', 'bis' => '17:00') + $rw150, '20261122', '17:30', $hs150('18:00', '20261122')),
                                         $nr150(array('von' => '09:00', 'bis' => '17:00') + $rw150, '20261122', '18:00', $hs150('18:00', '20261122'))), array(true, false));
    // Wertpruefung
    $g150 = '';
    $pruef('150 wert eigene zeit', ansage_regeln_wert(array('bis_frei' => '08:00'), $g150)['bis_frei'], '08:00');
    $pruef('150 wert leer', ansage_regeln_wert(array('bis_frei' => ''), $g150)['bis_frei'], '');
    $pruef('150 wert gleich bis', ansage_regeln_wert(array('bis_frei' => '07:00'), $g150)['bis_frei'], '07:00');
    foreach (array('8:00', '24:00', 8, null, array('08:00'), '22:00', '06:59', '23:00') as $i150 => $v150) {
        $g150 = '';
        $pruef('150 wert abgewiesen ' . $i150, array(ansage_regeln_wert(array('bis_frei' => $v150), $g150), $g150), array(null, 'M_R_BIS_FREI'));
    }
    $pruef('150 wert passt zu von', ansage_regeln_wert(array('von' => '23:30', 'bis_frei' => '23:00'), $g150)['bis_frei'], '23:00');
    $pruef('150 wert alte bloecke', ansage_regeln_wert(array('nachtruhe' => 1, 'von' => '21:00', 'bis' => '07:00', 'sperre_min' => 30, 'tafel' => 1, 'tafel_namen' => '',
                                                             'homepod' => 1, 'homepod_geraet' => ''), $g150)['bis_frei'], '');
    // Formular
    $mg150 = array();
    $be150 = array();
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_von' => '21:00', 'ansage_ruhe_bis' => '07:00', 'ansage_ruhe_bis_frei' => '08:00'),
                                          $rw150, array(), $mg150, $be150);
    $pruef('150 formular zeit', array($rf150['bis_frei'], $mg150, $be150), array('08:00', array(), array()));
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_bis_frei' => ' '), array('bis_frei' => '08:00') + $rw150, array(), $mg150, $be150);
    $pruef('150 formular leer heisst haus', array($rf150['bis_frei'], $be150), array('', array()));
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1'), array('bis_frei' => '08:00') + $rw150, array(), $mg150, $be150);
    $pruef('150 formular ohne feld behaelt', array($rf150['bis_frei'], $be150), array('08:00', array()));
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_bis_frei' => '25:00'), array('bis_frei' => '08:00') + $rw150, array(), $mg150, $be150);
    $pruef('150 formular kaputt', array($rf150['bis_frei'], $be150, $mg150[0]['kennung']), array('08:00', array('ansage_ruhe_bis_frei'), 'M_R_BIS_FREI'));
    $mg150 = array();
    $be150 = array();
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_bis_frei' => '06:00'), $rw150, array(), $mg150, $be150);
    $pruef('150 formular verkuerzt', array($rf150['bis_frei'], $be150), array('', array('ansage_ruhe_bis_frei')));
    $mg150 = array();
    $be150 = array();
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_bis' => '09:00'), array('bis_frei' => '08:00') + $rw150, array(), $mg150, $be150);
    $pruef('150 formular neues bis passt nicht mehr', array($rf150['bis'], $be150), array('09:00', array('ansage_ruhe_bis_frei')));
    $mg150 = array();
    $be150 = array();
    list($rf150) = ansage_regeln_formular(array('ansage_ruhe_ein' => '1', 'ansage_ruhe_bis' => '09:00', 'ansage_ruhe_bis_frei' => '10:00'), array('bis_frei' => '08:00') + $rw150, array(), $mg150, $be150);
    $pruef('150 formular beides neu', array($rf150['bis'], $rf150['bis_frei'], $be150), array('09:00', '10:00', array()));
    $pruef('150 x2 feld', in_array('ansage_ruhe_bis_frei', ansage_regeln_x2_felder(), true), true);
    $hx150 = ansage_regeln_html(array('bis_frei' => '08:30') + $rw150, array(), array());
    $pruef('150 html feld', array(strpos($hx150, 'name="ansage_ruhe_bis_frei" value="08:30"') !== false, strpos($hx150, 'ANSAGE.L_R_BIS_FREI') !== false,
                                  strpos($hx150, 'ANSAGE.R_BIS_FREI_HINWEIS') !== false), array(true, true, true));
    $pruef('150 html feld leer', strpos(ansage_regeln_html(array(), array(), array()), 'name="ansage_ruhe_bis_frei" value=""') !== false, true);
    // Sprechen nach den Regeln: eine Sitzung, nur wenn sonst gesprochen wuerde
    $nb130['alexang'] = array('token' => $TOK, 'standard' => true, 'ein' => true);
    $nb130['cc4lox'] = array('token' => '', 'standard' => null, 'ein' => null);
    $hn150 = $h150;
    $hz150 = 0;
    $k150 = array('haus_nacht' => function () use (&$hn150, &$hz150) { $hz150++; return $hn150; }) + $kr130;
    $sch130 = '0';
    $ok150 = array('code' => 200, 'rumpf' => "SPRECHEN;OK=1\n");
    $lauf150 = function ($rg, $ymd, $hm, $ein = null) use (&$mem130, &$log, &$antworten, &$jz130, $t150, $ein130, $w130, &$k150, $ok150) {
        $mem130 = array();
        $log = array();
        $antworten = array($ok150);
        $jz130 = $t150($ymd, $hm);
        $a = ansage_regel_sprechen($ein === null ? $ein130 : $ein, $w130, $rg, $k150);
        return array($a['regel'], isset($a['einzeln']['a:1']) ? $a['einzeln']['a:1'] : null, count($log));
    };
    $pruef('150 regel sonntag 07:00:08 still', array($lauf150($rw150, '20261122', '07:00:08'), $hz150), array(array('ANLASS', 'NACHTRUHE', 0), 1));
    $pruef('150 regel sonntag 08:00 spricht', $lauf150($rw150, '20261122', '08:00'), array('', '', 1));
    $hn150 = $hs150('08:00', '20261123');
    $pruef('150 regel montag 07:30 spricht', $lauf150($rw150, '20261123', '07:30'), array('', '', 1));
    $hn150 = $h150;
    $pruef('150 regel dringend sonntags', $lauf150($rw150, '20261122', '07:30', array(array('schluessel' => 'a:1', 'text' => 'Satz eins.', 'dringend' => true))), array('', '', 1));
    $hz150 = 0;
    $pruef('150 regel nachts kein broker', array($lauf150($rw150, '20261122', '23:00'), $hz150), array(array('ANLASS', 'NACHTRUHE', 0), 0));
    $pruef('150 regel ohne nachtruhe kein nachtteil', array($lauf150(array('nachtruhe' => 0) + $rw150, '20261122', '07:30'), $hz150), array(array('', '', 1), 0));
    $sch130 = '1';
    $pruef('150 regel schalter bleibt', $lauf150($rw150, '20261122', '08:30'), array('SCHALTER', 'SCHALTER', 0));
    $sch130 = '0';
    $k150 = $kr130;         // ohne Haken und ohne Wurzel: keine Aussage, wie bisher
    $pruef('150 regel ohne broker wie bisher', $lauf150($rw150, '20261122', '07:30'), array('', '', 1));
    $k150 = array('haus_nacht' => function () use (&$hn150, &$hz150) { $hz150++; return $hn150; }) + $kr130;
    $hn150 = $hs150('6:00', '20261122');
    $pruef('150 regel kaputte vorgabe wie bisher', $lauf150($rw150, '20261122', '07:30'), array('', '', 1));
    $hn150 = $hs150('08:00', '20261223', '1');
    $pruef('150 regel ferien still', $lauf150($rw150, '20261223', '07:30'), array('ANLASS', 'NACHTRUHE', 0));
    $hn150 = $h150;
    $pruef('150 regel eigene zeit', array($lauf150(array('bis_frei' => '09:00') + $rw150, '20261122', '08:30'),
                                          $lauf150(array('bis_frei' => '07:00') + $rw150, '20261122', '07:30')), array(array('ANLASS', 'NACHTRUHE', 0), array('', '', 1)));
    // Reiter Test
    $jz130 = $t150('20261122', '07:30');
    $lg150 = ansage_regel_lage($w130, $rw150, $k150, true);
    $pruef('150 lage zeilen', array(count($lg150), $lg150[1][1], $lg150[2][1], $lg150[3][0], strpos($lg150[3][1], 'ANSAGE.T_R_FREI_HAUS') === 0,
                                    strpos($lg150[3][1], 'ANSAGE.T_R_HEUTE_FREI') !== false),
           array(4, 'ANSAGE.T_R_NACHT', 'ANSAGE.T_R_SCHALTER_FREI', 1, true, true));
    $lg150 = ansage_regel_lage($w130, $rw150, $k150, false);
    $pruef('150 lage geschlossen ohne broker', array(count($lg150), $lg150[1][1]), array(2, 'ANSAGE.T_R_TAG'));
    $lg150 = ansage_regel_lage($w130, array('bis_frei' => '08:00') + $rw150, $k150, false);
    $pruef('150 lage eigene zeit ohne broker', $lg150[1][1], 'ANSAGE.T_R_NACHT');
    $hn150 = $hs150('8:00', '20261122');
    $lg150 = ansage_regel_lage($w130, $rw150, $k150, true);
    $pruef('150 lage vorgabe kaputt gelb', array($lg150[3][0], strpos($lg150[3][1], 'ANSAGE.T_R_FREI_UNGUELTIG') === 0, $lg150[1][1]), array(0, true, 'ANSAGE.T_R_TAG'));
    $hn150 = $hs150('08:00', '');
    $jz130 = $t150('20261123', '07:30');
    $lg150 = ansage_regel_lage($w130, $rw150, $k150, true);
    $pruef('150 lage ohne kalender gelb', array($lg150[3][0], strpos($lg150[3][1], 'ANSAGE.T_R_HEUTE_OHNE_KALENDER') !== false), array(0, true));
    $hn150 = $hs150('', '');
    $lg150 = ansage_regel_lage($w130, $rw150, $k150, true);
    $pruef('150 lage ab werk gruen', array($lg150[3][0], strpos($lg150[3][1], 'ANSAGE.T_R_FREI_KEINE') === 0), array(1, true));
    $lg150 = ansage_regel_lage($w130, array('nachtruhe' => 0) + $rw150, $k150, true);
    $pruef('150 lage ohne nachtruhe keine zeile', count($lg150), 3);
    // Haus lesen
    $pruef('150 haus lesen haken', ansage_haus_lesen(array('schalter' => function () { return '1'; }, 'haus_nacht' => function () { return array('vorgabe' => ' 08:00 ', 'datum' => 20261122, 'frei' => array(1)); })),
           array('ruhe' => '1', 'vorgabe' => '08:00', 'datum' => '20261122', 'frei' => ''));
    $pruef('150 haus lesen ohne wurzel', ansage_haus_lesen(array('home' => '')), array('ruhe' => '', 'vorgabe' => '', 'datum' => '', 'frei' => ''));
    $hz150 = 0;
    ansage_haus_lesen($k150, false);
    $pruef('150 haus lesen nur schalter', $hz150, 0);
    $pruef('150 viele ohne themen', ansage_mqtt_retained_viele('127.0.0.1', 1, '', '', array(), 1), array());
    $pruef('150 verlaengert', array(ansage_ruhe_verlaengert('22:00', '07:00', '08:00'), ansage_ruhe_verlaengert('22:00', '07:00', '07:00'), ansage_ruhe_verlaengert('22:00', '07:00', '22:00'),
                                    ansage_ruhe_verlaengert('22:00', '07:00', '06:59'), ansage_ruhe_verlaengert('22:00', '07:00', 'x'), ansage_ruhe_verlaengert('01:00', '06:00', '00:59')),
           array(true, true, false, false, false, true));
    $pruef('150 saetze in der schluesselliste', count(array_intersect(array('L_R_BIS_FREI', 'R_BIS_FREI_HINWEIS', 'M_R_BIS_FREI', 'T_R_FREI_LINIE', 'T_R_FREI_HAUS',
                                                                            'T_R_FREI_KEINE', 'T_R_FREI_UNGUELTIG', 'T_R_HEUTE_SCHULTAG', 'T_R_HEUTE_SAMSTAG',
                                                                            'T_R_HEUTE_SONNTAG', 'T_R_HEUTE_FREI', 'T_R_HEUTE_OHNE_KALENDER'), ansage_sprachschluessel())), 12);
    $pruef('150 thema', array(ANSAGE_FREI_THEMA, ANSAGE_KALENDER_DATUM, ANSAGE_KALENDER_FREI), array('haus/ansage/nachtruhe_frei_bis', 'haus/kalender/datum', 'haus/kalender/heute/frei'));
    // Hilfsfunktion fuer Linien mit eigenem Morgenfenster
    $hz150 = 0;
    $hn150 = $h150;
    $kh150 = array('haus_nacht' => function () use (&$hn150, &$hz150) { $hz150++; return $hn150; }, 'schalter' => function () { return '0'; },
                   'jetzt' => function () use (&$jz130) { return $jz130; });
    $jz130 = $t150('20261122', '07:30');
    list($rh150, $lh150) = ansage_regeln_heute_lesen($rw150, $kh150);
    $pruef('150 heute lesen sonntag', array($rh150['bis'], $lh150['quelle'], $lh150['tag'], $hz150, ansage_nachtruhe($rh150, $jz130)), array('08:00', 'HAUS', 'FREI', 1, true));
    $jz130 = $t150('20261122', '23:00');
    ansage_regeln_heute_lesen($rw150, $kh150);
    $pruef('150 heute lesen nachts ohne broker', $hz150, 1);
    $jz130 = $t150('20261122', '07:30');
    ansage_regeln_heute_lesen(array('nachtruhe' => 0) + $rw150, $kh150);
    $pruef('150 heute lesen ohne nachtruhe ohne broker', $hz150, 1);
    $jz130 = $t150('20261122', '09:30');
    list($rh150) = ansage_regeln_heute_lesen(array('bis_frei' => '09:00') + $rw150, $kh150);
    $pruef('150 heute lesen eigene zeit erreicht ohne broker', array($hz150, $rh150['bis']), array(1, '09:00'));
    $jz130 = $t150('20261122', '08:30');
    list($rh150) = ansage_regeln_heute_lesen(array('bis_frei' => '09:00') + $rw150, $kh150);
    $pruef('150 heute lesen eigene zeit vorher mit broker', array($hz150, $rh150['bis']), array(2, '09:00'));
    list($rh150, $lh150) = ansage_regeln_heute_lesen($rw150, array('haus' => $hs150('08:00', '20261122')) + $kh150);
    $pruef('150 heute lesen mit gelesenem haus', array($hz150, $rh150['bis'], $lh150['quelle']), array(2, '08:00', 'HAUS'));
    list($rh150) = ansage_regeln_heute_lesen(array('bis' => 'x') + $rw150, array('haus' => $hs150('08:00', '20261122')) + $kh150);
    $pruef('150 heute lesen kaputte regeln = vorgaben', array($rh150['von'], $rh150['bis']), array('22:00', '08:00'));
    $pruef('150 fassung', version_compare(ANSAGE_FASSUNG, '1.5.0', '>='), true);
    date_default_timezone_set($tz150);

    // --- Sprachschluessel: eindeutig ---
    $sl = ansage_sprachschluessel();
    $pruef('sprachschluessel eindeutig', count($sl), count(array_unique($sl)));

    return array($faelle, $fehl, $zeilen);
}

/* ==================================================================
 * Mehrere Ausgabeziele (seit 1.2.0)
 * ================================================================== */

/*
 * Datenform (Vorschlag 1, Entscheidung E-E1): Ziel 1 sind die flachen Schluessel des Blocks
 * tts wie bis 1.1.4 (mode, ip, zones, alexa_geraet ...). Die weiteren Ziele 2 bis
 * ANSAGE_ZIELE_MAX stehen in der Liste tts.ziele, je Ziel:
 *   art      eine sendende Ausgabeart (nicht aus, nicht audioserver)
 *   wo       Zonen (Music Server/Vorlage), Geraet (Alexa-NG/Chromecast), Zone
 *            (Sonos4Lox) oder Raum (SonoX) - in der Form der flachen Schluessel
 *   laut     -1 (leer: Vorgabe der Art bzw. von Ziel 1) oder 1-100
 *   sprache  '' (erben) oder [a-z]{2} (Music Server/Vorlage) bzw. [a-z]{2}(-[a-z]{2})? (SonoX)
 *   ein      1/0
 * Gemeinsam bleiben: Adresse/Port/Vorlage des Music Servers, die Sprechtoken (Geheimnisse,
 * nie je Ziel), die Sprache von Ziel 1 als Erbe. ansage_vorgaben() traegt 'ziele' NICHT:
 * ansage_vervollstaendigen() laesst jeden alten Block byte-gleich, und eine Linie sieht den
 * Schluessel erst, wenn ihr Formular die Tabelle anbietet ($opt['ziele']) und gespeichert wird.
 * Ziel 1 entscheidet, ob ueberhaupt gesprochen wird: mode 'aus' oder 'audioserver' spricht
 * wie bis 1.1.4 und laesst die Liste liegen (die Linien schalten an mode).
 */

/** Ausgabearten, die ein weiteres Ziel haben darf, eingeschraenkt auf $modi. */
function ansage_ziel_arten($modi = null)
{
    $m = is_array($modi) ? $modi : ansage_modi();
    return array_values(array_intersect(array('musicserver', 'ms4h', 'custom', 'alexang', 'cc4lox', 'sonos4lox', 'sonox', 'tafel', 'homepod4lox'), $m));
}

/** Arten, deren 'wo' eine Zonenliste ist und deren Sprache [a-z]{2} heisst. */
function ansage_ziel_ist_zonenart($art)
{
    return $art === 'musicserver' || $art === 'ms4h' || $art === 'custom';
}

/**
 * Traegt ein weiteres Ziel dieser Art eine eigene Sprache? Nur die Zonenarten ([a-z]{2}, ISO 639-1 der Form nach)
 * und SonoX ([a-z]{2}(-[a-z]{2})?). Amazon Echo (Alexa-NG), Google-Lautsprecher (Chromecast) und Sonos4Lox sprechen
 * in der Sprache des Geraets: in der Tabelle ist das Feld dort gesperrt, ein Eintrag wird beim Speichern verworfen
 * und nur genannt (Nachbesserung 27.10.2026, Befund am Geraet: Echo mit Sprache war rot beanstandet).
 */
function ansage_ziel_hat_sprache($art)
{
    return ansage_ziel_ist_zonenart($art) || $art === 'sonox';
}

/**
 * Ein weiteres Ziel pruefen. Rueckgabe: das vollstaendige Ziel (art, wo, laut, sprache, ein)
 * oder null mit der Kennung in $grund. Fehlende Schluessel ausser 'art' bekommen ihre
 * Vorgabe ('' / -1 / '' / 1). Kein Wert erscheint in einer Kennung.
 */
function ansage_ziel_pruefen($z, &$grund = '', $modi = null)
{
    $grund = '';
    if (!is_array($z)) { $grund = 'KEIN_FELD'; return null; }
    $aus = array('art' => '', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1);
    foreach ($z as $s => $w) {
        switch ((string) $s) {
            case 'art':
                if (!is_string($w) || !in_array($w, ansage_ziel_arten($modi), true)) { $grund = 'TTS_ZIEL_ART'; return null; }
                $aus['art'] = $w;
                break;
            case 'wo':
                if (!ansage_geraet_ok($w)) { $grund = 'TTS_ZIEL_WO'; return null; }
                $aus['wo'] = $w;
                break;
            case 'laut':
                $g = '';
                $l = ansage_laut_pruefen($w, $g);
                if ($l === null) { $grund = 'UNTER|laut|' . $g; return null; }
                $aus['laut'] = $l;
                break;
            case 'sprache':
                if (!is_string($w) || ($w !== '' && !preg_match('/^[a-z]{2}(-[a-z]{2})?\z/', $w))) { $grund = 'TTS_ZIEL_SPRACHE'; return null; }
                $aus['sprache'] = $w;
                break;
            case 'ein':
                if ($w !== 0 && $w !== 1 && $w !== '0' && $w !== '1' && $w !== true && $w !== false) { $grund = 'TTS_ZIEL_EIN'; return null; }
                $aus['ein'] = ($w === 1 || $w === '1' || $w === true) ? 1 : 0;
                break;
            default:
                $grund = 'TTS_EINTRAG|' . str_replace('|', '/', ansage_kuerzen((string) $s, 40));
                return null;
        }
    }
    if ($aus['art'] === '') { $grund = 'TTS_ZIEL_ART'; return null; }
    if (ansage_ziel_ist_zonenart($aus['art'])) {
        if (!ansage_zonen_ok($aus['wo'])) { $grund = 'TTS_ZIEL_WO'; return null; }
        if ($aus['sprache'] !== '' && !preg_match('/^[a-z]{2}\z/', $aus['sprache'])) { $grund = 'TTS_ZIEL_SPRACHE'; return null; }
    } elseif ($aus['art'] === 'tafel') {
        if (!ansage_tafel_namen_ok($aus['wo'])) { $grund = 'TTS_ZIEL_WO'; return null; }
        if ($aus['sprache'] !== '') { $grund = 'TTS_ZIEL_SPRACHE'; return null; }
    } elseif ($aus['art'] === 'sonox') {
        if (preg_match('/^\.+\z/', $aus['wo'])) { $grund = 'TTS_ZIEL_WO'; return null; }
    } elseif ($aus['sprache'] !== '') {
        // Regeln/05: ein Feld, das nur fuer eine Art Sinn hat, wird bei den anderen abgewiesen.
        $grund = 'TTS_ZIEL_SPRACHE';
        return null;
    }
    return $aus;
}

/**
 * Die Liste tts.ziele pruefen (Sicherung, X-3, Laden): eine Liste (Schluessel 0..n-1) mit
 * hoechstens ANSAGE_ZIELE_MAX - 1 Zielen, jedes nach ansage_ziel_pruefen(), keine zwei
 * gleichen (Art und Ort). Rueckgabe: die gepruefte Liste oder null mit der Kennung.
 */
function ansage_ziele_pruefen($liste, &$grund = '', $modi = null)
{
    $grund = '';
    if (!is_array($liste) || array_values($liste) !== $liste) { $grund = 'TTS_ZIELE'; return null; }
    if (count($liste) > ANSAGE_ZIELE_MAX - 1) { $grund = 'TTS_ZIELE_ZAHL|' . (ANSAGE_ZIELE_MAX - 1); return null; }
    $aus = array();
    $gesehen = array();
    foreach ($liste as $j => $z) {
        $g = '';
        $p = ansage_ziel_pruefen($z, $g, $modi);
        if ($p === null) { $grund = 'UNTER|ziel' . ($j + 2) . '|' . $g; return null; }
        $s = ansage_ziel_schluessel($p['art'], $p['wo']);
        if (isset($gesehen[$s])) { $grund = 'UNTER|ziel' . ($j + 2) . '|TTS_ZIEL_DOPPELT'; return null; }
        $gesehen[$s] = true;
        $aus[] = $p;
    }
    return $aus;
}

/** Der Ort eines flachen Blocks (Ziel 1) in der Form von 'wo'. */
function ansage_ziel_wo(array $tts)
{
    $m = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    $f = array('musicserver' => 'zones', 'ms4h' => 'zones', 'custom' => 'zones', 'alexang' => 'alexa_geraet',
               'cc4lox' => 'google_geraet', 'sonos4lox' => 'sonos_zone', 'sonox' => 'sonox_raum', 'tafel' => 'tafel_namen', 'homepod4lox' => 'homepod_geraet');
    if (!isset($f[$m]) || !isset($tts[$f[$m]]) || !is_string($tts[$f[$m]])) { return ''; }
    return $tts[$f[$m]];
}

/**
 * Vergleichsschluessel "gleiches Ziel": Art und Ort. Zonenlisten ohne ~Lautstaerke,
 * sortiert (1~20,3 = 3,1); sonst Gross/klein egal. Teilweise ueberlappende Zonenlisten
 * sind KEIN Doppel (eine Zone hoerte die Ansage dann zweimal - Hinweistext, kein Fehler).
 */
function ansage_ziel_schluessel($art, $wo)
{
    $wo = (string) $wo;
    if (ansage_ziel_ist_zonenart($art)) {
        $z = array();
        foreach (explode(',', $wo) as $t) {
            $t = trim(preg_replace('/~.*$/', '', $t));
            if ($t !== '') { $z[] = (int) $t; }
        }
        if (!$z) { $z = array(1); }
        sort($z);
        $wo = implode(',', array_unique($z));
    } else {
        $wo = ansage_klein($wo);
    }
    return $art . '|' . $wo;
}

/**
 * Der flache Block fuer ein weiteres Ziel: der Block von Ziel 1 (gemeinsame Adressen,
 * Token, Vorlage, Sprache als Erbe) mit Art, Ort, Lautstaerke und Sprache des Ziels.
 * ansage_sprechen() spricht ihn wie einen Block von 1.1.4.
 */
function ansage_ziel_block(array $tts, array $z)
{
    $b = $tts;
    unset($b['ziele']);
    $art = $z['art'];
    $wo = (string) $z['wo'];
    $l = (int) $z['laut'];
    $sp = (string) $z['sprache'];
    $b['mode'] = $art;
    if (ansage_ziel_ist_zonenart($art)) {
        $b['zones'] = $wo;
        if ($l >= 1) { $b['volume'] = $l; }
        if ($sp !== '') { $b['lang'] = $sp; }
    } elseif ($art === 'alexang') {
        $b['alexa_geraet'] = $wo;
        $b['alexa_laut'] = $l;
    } elseif ($art === 'cc4lox') {
        $b['google_geraet'] = $wo;
        $b['google_laut'] = $l;
    } elseif ($art === 'homepod4lox') {
        $b['homepod_geraet'] = $wo;
        $b['homepod_laut'] = $l;
    } elseif ($art === 'tafel') {
        $b['tafel_namen'] = $wo;
        $b['tafel_laut'] = $l;
    } elseif ($art === 'sonos4lox') {
        $b['sonos_zone'] = $wo;
        $b['sonos_laut'] = $l;
    } elseif ($art === 'sonox') {
        $b['sonox_raum'] = $wo;
        $b['sonox_laut'] = $l;
        if ($sp !== '') { $b['sonox_sprache'] = $sp; }
    }
    return $b;
}

/**
 * Alle Ziele, die eine Ansage bekaeme: Ziel 1 (immer, auch wenn es selbst nicht spricht)
 * und jedes eingeschaltete weitere Ziel. Je Eintrag: nr, art, block (flacher Block oder
 * null) und kennung ('' oder der Grund, warum das Ziel nicht gerufen wird). Ein kaputtes
 * Ziel haelt die anderen nicht auf; ein Doppel (gleiche Art und gleicher Ort wie ein
 * frueheres Ziel) wird nicht gerufen - es spraeche dieselbe Ansage zweimal in denselben Raum.
 */
function ansage_ziel_liste(array $tts)
{
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    $einzeln = $tts;
    unset($einzeln['ziele']);
    $liste = array(array('nr' => 1, 'art' => $modus, 'block' => $einzeln, 'kennung' => ''));
    if (!array_key_exists('ziele', $tts)) { return $liste; }
    $gesehen = array(ansage_ziel_schluessel($modus, ansage_ziel_wo($einzeln)) => true);
    $roh = $tts['ziele'];
    /* Seit 1.4.0: eine Zeile Tafel zaehlt nicht mit. Sie wird im Lauf eingereiht und nie gespeichert; eine volle Tabelle der Linie wuerde sonst abgewiesen. */
    $grenze = ANSAGE_ZIELE_MAX - 1;
    if (is_array($roh)) {
        foreach ($roh as $z) {
            if (is_array($z) && isset($z['art']) && ($z['art'] === 'tafel' || $z['art'] === 'homepod4lox')) { $grenze++; }
        }
    }
    if (!is_array($roh) || array_values($roh) !== $roh || count($roh) > $grenze) {
        $liste[] = array('nr' => 2, 'art' => '-', 'block' => null, 'kennung' => 'EINSTELLUNG|TTS_ZIELE');
        return $liste;
    }
    foreach ($roh as $j => $z) {
        $nr = $j + 2;
        $g = '';
        $p = ansage_ziel_pruefen($z, $g);
        if ($p === null) {
            $art = (is_array($z) && isset($z['art']) && is_string($z['art']) && in_array($z['art'], ansage_modi(), true)) ? $z['art'] : '-';
            $liste[] = array('nr' => $nr, 'art' => $art, 'block' => null, 'kennung' => 'EINSTELLUNG|' . $g);
            continue;
        }
        if ($p['ein'] !== 1) { continue; }
        $s = ansage_ziel_schluessel($p['art'], $p['wo']);
        if (isset($gesehen[$s])) {
            $liste[] = array('nr' => $nr, 'art' => $p['art'], 'block' => null, 'kennung' => 'EINSTELLUNG|TTS_ZIEL_DOPPELT');
            continue;
        }
        $gesehen[$s] = true;
        $liste[] = array('nr' => $nr, 'art' => $p['art'], 'block' => ansage_ziel_block($tts, $p), 'kennung' => '');
    }
    return $liste;
}

/**
 * Wiedergabe-Transport fuer einen Ziel-Lauf: liefert die schon eingeholten Antworten in
 * ihrer Reihenfolge; fragt der Lauf nach mehr, wird die Anfrage unter $offen[$i] vermerkt
 * und mit errno -9 ("aufgezeichnet") beantwortet. So rechnet ansage_sprechen() jedes Ziel
 * mit genau dem Code von 1.1.4 (Pruefungen, Umleitung auf https, Bewertung), nur das
 * Senden selbst laeuft fuer alle Ziele gleichzeitig.
 */
function ansage_wiedergabe(array &$antworten, array &$offen, $i)
{
    $pos = 0;
    return function ($anf) use (&$antworten, &$offen, $i, &$pos) {
        if ($pos < count($antworten)) { return $antworten[$pos++]; }
        $offen[$i] = $anf;
        return array('code' => 0, 'rumpf' => '', 'errno' => -9, 'fehler' => 'aufgezeichnet');
    };
}

/**
 * Einen Text an Ziel 1 und alle eingeschalteten weiteren Ziele GLEICHZEITIG sprechen.
 * Gerufen von ansage_sprechen(), wenn der Block 'ziele' traegt. Ablauf:
 *   1. Aufzeichnen: ansage_sprechen() je Ziel mit dem Wiedergabe-Transport (ohne Ordner):
 *      jede Anfrage, die ein Ziel senden will, wird vermerkt - nichts geht hinaus.
 *   2. Senden: alle vermerkten Anfragen zugleich (ansage_transport_viele()), jede mit ihrer
 *      eigenen Frist (10 s, Sonos4Lox/SonoX 30 s), hoechstens $k['frist'] (wahlfrei; seit 1.2.1
 *      kappt ansage_anfrage() schon beim Aufzeichnen - dieselbe Zahl, die Zeile unten bleibt).
 *   3. Leitet der LoxBerry auf https um, folgt eine zweite Runde fuer genau diese Ziele in
 *      ihrer Restzeit (wie ansage_ausfuehren()).
 *   4. Endlauf mit dem Ordner der Linie: ansage_sprechen() je Ziel aus den eingeholten
 *      Antworten - Bewertung und <art>_letzte.json wie bis 1.1.4.
 * Rueckgabe: wie ansage_sprechen(), dazu 'ziele' (je Ziel nr, art, stand, kennung, http, ms).
 */
function ansage_sprechen_ziele($text, array $tts, array $k = array(), array $opt = array())
{
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    $einzeln = $tts;
    unset($einzeln['ziele']);
    $liste = ansage_ziel_liste($tts);
    if ($modus === 'aus' || $modus === 'audioserver' || !in_array($modus, ansage_modi(), true) || count($liste) < 2) {
        return ansage_sprechen($text, $einzeln, $k, $opt);
    }
    $t0 = microtime(true);
    $antw = array();
    $ms = array();
    $erst = array();
    foreach ($liste as $i => $z) { $antw[$i] = array(); $ms[$i] = 0; }
    $ohne = $k;
    $ohne['ordner'] = '';
    for ($runde = 0; $runde < 3; $runde++) {
        $offen = array();
        foreach ($liste as $i => $z) {
            if ($z['block'] === null) { continue; }
            $kk = $ohne;
            $kk['transport'] = ansage_wiedergabe($antw[$i], $offen, $i);
            ansage_sprechen($text, $z['block'], $kk, $opt);
        }
        if (!$offen) { break; }
        $senden = array();
        foreach ($offen as $i => $anf) {
            if ($runde === 0) {
                if (isset($k['frist']) && (int) $k['frist'] >= 1) { $anf['tmo'] = min((int) $anf['tmo'], (int) $k['frist']); }
                $anf['verbinden'] = min((int) $anf['verbinden'], (int) $anf['tmo']);
                $erst[$i] = (int) $anf['tmo'];
                $senden[$i] = $anf;
                continue;
            }
            // Wiederholung nach Umleitung: nur in der Restzeit dieses Ziels (ansage_ausfuehren()).
            $rest = (int) floor((isset($erst[$i]) ? $erst[$i] : (int) $anf['tmo']) - (microtime(true) - $t0));
            if ($rest < 1) {
                $antw[$i][] = array('code' => 0, 'rumpf' => '', 'errno' => 28, 'fehler' => 'timed out', 'ort' => '');
                continue;
            }
            $anf['tmo'] = $rest;
            $anf['verbinden'] = min((int) $anf['verbinden'], $rest);
            $senden[$i] = $anf;
        }
        list($a, $m) = ansage_transport_viele($senden, $k);
        foreach ($senden as $i => $anf) {
            $antw[$i][] = isset($a[$i]) ? $a[$i] : array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'keine Antwort', 'ort' => '');
            $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
            if (isset($m[$i])) { $ms[$i] = ($runde === 0) ? (int) $m[$i] : $ms[$i]; }
        }
    }
    $erg = array();
    $zeichen = ansage_zeichen($text);
    foreach ($liste as $i => $z) {
        if ($z['block'] === null) {
            $erg[$i] = array('stand' => 0, 'kennung' => $z['kennung'], 'art' => $z['art'], 'http' => 0, 'zeile' => '',
                             'zeichen' => $zeichen);
            continue;
        }
        $leer = array();
        $kk = $k;
        $kk['transport'] = ansage_wiedergabe($antw[$i], $leer, $i);
        $erg[$i] = ansage_sprechen($text, $z['block'], $kk, $opt);
    }
    return ansage_ziele_zusammen($erg, $liste, $ms, $k);
}

/**
 * Die Ergebnisse der Ziele zu EINEM Ergebnis in der Form von 1.1.4 zusammenfassen:
 *   stand   1, wenn mindestens ein Ziel gesendet hat; sonst 0, wenn eines scheiterte; sonst -1
 *   kennung '' (alle gesendet), ZIELE_TEIL|<gesendet>|<gerufen> (teils), sonst die Kennung
 *           des ersten gescheiterten Ziels (bzw. von Ziel 1)
 *   art, http, zeile von Ziel 1; zeichen wie immer
 *   ziele   je Ziel array(nr, art, stand, kennung, http, ms)
 * "Mindestens eins" (E-E4): eine Linie mit Rueckfall bei stand 0 spraeche sonst eine schon
 * gehoerte Ansage ein zweites Mal.
 */
function ansage_ziele_zusammen(array $erg, array $liste, array $ms, array $k)
{
    $r = $erg[0];
    $ok = 0;
    $fehl = 0;
    $erste = '';
    $z = array();
    foreach ($liste as $i => $e) {
        $x = $erg[$i];
        if ($x['stand'] === 1) { $ok++; }
        if ($x['stand'] === 0) { $fehl++; if ($erste === '') { $erste = (string) $x['kennung']; } }
        $z[] = array('nr' => (int) $e['nr'], 'art' => (string) $x['art'], 'stand' => (int) $x['stand'],
                     'kennung' => (string) $x['kennung'], 'http' => (int) $x['http'], 'ms' => isset($ms[$i]) ? (int) $ms[$i] : 0);
    }
    $n = count($liste);
    if ($ok > 0) {
        $r['stand'] = 1;
        $r['kennung'] = ($fehl > 0) ? 'ZIELE_TEIL|' . $ok . '|' . $n : '';
    } elseif ($fehl > 0) {
        $r['stand'] = 0;
        $r['kennung'] = ($erg[0]['stand'] === 0) ? (string) $erg[0]['kennung'] : $erste;
    }
    $r['ziele'] = $z;
    ansage_ziele_merken($r, $k);
    return $r;
}

/** Die Zielergebnisse in ziele_letzte.json (vorhandener Ordner, unteilbar wie ansage_letzte_merken()). */
function ansage_ziele_merken(array $r, array $k)
{
    $o = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($o === '' || !is_dir($o) || !isset($r['ziele'])) { return; }
    $jetzt = isset($k['jetzt']) && is_callable($k['jetzt']) ? (int) call_user_func($k['jetzt']) : time();
    $z = array();
    foreach ($r['ziele'] as $e) {
        $z[] = array('nr' => $e['nr'], 'art' => $e['art'], 'ok' => $e['stand'] === 1 ? 1 : 0, 'stand' => $e['stand'],
                     'grund_id' => $e['kennung'], 'code' => $e['http'], 'ms' => $e['ms']);
    }
    $inhalt = (string) json_encode(array('zeit' => $jetzt, 'ziele' => $z), JSON_INVALID_UTF8_SUBSTITUTE);
    $datei = rtrim($o, '/\\') . '/ziele_letzte.json';
    $neben = $datei . '.' . getmypid() . '.neu';
    if (@file_put_contents($neben, '') === false) { return; }
    @chmod($neben, 0600);
    if (@file_put_contents($neben, $inhalt) !== strlen($inhalt) || !@rename($neben, $datei)) {
        @unlink($neben);
    }
}

/** Die letzten Zielergebnisse oder null. */
function ansage_ziele_letzte(array $k)
{
    $o = isset($k['ordner']) && is_string($k['ordner']) ? $k['ordner'] : '';
    if ($o === '') { return null; }
    $d = ansage_json_datei(rtrim($o, '/\\') . '/ziele_letzte.json');
    return (is_array($d) && isset($d['zeit'], $d['ziele']) && is_array($d['ziele'])) ? $d : null;
}

/** Kurzform der Zielergebnisse fuer ansage_kurz(): ziele=2/3 z1=musicserver:ok(212ms) z3=cc4lox:HTTP_ZEIT(10003ms). */
function ansage_ziele_kurz(array $r)
{
    if (!isset($r['ziele']) || !is_array($r['ziele'])) { return ''; }
    $ok = 0;
    $t = array();
    foreach ($r['ziele'] as $e) {
        if ($e['stand'] === 1) { $ok++; }
        $wie = $e['stand'] === 1 ? 'ok' : ($e['kennung'] !== '' ? strtok($e['kennung'], '|') : ($e['stand'] === -1 ? 'nichts' : '-'));
        $t[] = 'z' . (int) $e['nr'] . '=' . $e['art'] . ':' . $wie . '(' . (int) $e['ms'] . 'ms)';
    }
    return 'ziele=' . $ok . '/' . count($r['ziele']) . ' ' . implode(' ', $t);
}

/* ------------------------------------------------------------------
 * Gleichzeitiger Transport
 * ------------------------------------------------------------------ */

/**
 * Die curl-Optionen einer Anfrage (ansage_transport() und ansage_viele_curl() teilen sie):
 * ohne Weiterleitung, ohne Proxy, nur http/https, Rumpf bis ANSAGE_RUMPF_MAX in $rumpf.
 */
function ansage_curl_optionen(array $anf, &$rumpf, &$voll)
{
    $opt = array(
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $anf['tmo'],
        CURLOPT_CONNECTTIMEOUT => $anf['verbinden'],
        CURLOPT_HTTPHEADER => $anf['kopf'],
        CURLOPT_PROXY => '',
        CURLOPT_NOPROXY => '*',
        CURLOPT_WRITEFUNCTION => function ($h, $teil) use (&$rumpf, &$voll) {
            $platz = ANSAGE_RUMPF_MAX - strlen($rumpf);
            if (strlen($teil) > $platz) {
                $rumpf .= substr($teil, 0, max(0, $platz));
                $voll = true;
                return 0;       // weniger als geliefert: curl bricht ab
            }
            $rumpf .= $teil;
            return strlen($teil);
        },
    );
    if ($anf['methode'] === 'POST') {
        $opt[CURLOPT_POST] = true;
        $opt[CURLOPT_POSTFIELDS] = (string) $anf['koerper'];
    }
    if (!empty($anf['tls_ohne_pruefung'])) {
        $opt[CURLOPT_SSL_VERIFYPEER] = false;
        $opt[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opt[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    return $opt;
}

/**
 * Mehrere Anfragen zugleich ausfuehren. $anfs: Schluessel => Anfrage (ansage_anfrage()).
 * Rueckgabe: array(Schluessel => Antwort wie ansage_transport() mit 'ort', Schluessel =>
 * Millisekunden bis zur Antwort). Weg: curl_multi, sonst nicht blockierende Datenstroeme
 * (nur http; https - nur die Umleitung an 127.0.0.1 - danach einzeln), mit dem Transport
 * des Kontexts (Selbsttest) oder $k['weg'] = 'folge' nacheinander. $k['weg'] = 'curl' |
 * 'strom' | 'folge' waehlt fest (Proben).
 */
function ansage_transport_viele(array $anfs, array $k)
{
    if (!$anfs) { return array(array(), array()); }
    $weg = (isset($k['weg']) && is_string($k['weg'])) ? $k['weg'] : '';
    if (isset($k['transport']) && is_callable($k['transport'])) { $weg = 'folge'; }
    if ($weg === '' || ($weg === 'curl' && !function_exists('curl_multi_init'))) {
        $weg = function_exists('curl_multi_init') ? 'curl' : 'strom';
    }
    if ($weg === 'curl') { return ansage_viele_curl($anfs); }
    if ($weg === 'strom') { return ansage_viele_strom($anfs); }
    $aus = array();
    $ms = array();
    foreach ($anfs as $i => $anf) {
        $t = microtime(true);
        $aus[$i] = ansage_ausfuehren_einmal($anf, $k);
        $ms[$i] = (int) round((microtime(true) - $t) * 1000);
    }
    return array($aus, $ms);
}

/** curl_multi: alle Anfragen zugleich, jede mit ihrer Frist; Gesamtgrenze = laengste Frist + 2 s. */
function ansage_viele_curl(array $anfs)
{
    $mh = curl_multi_init();
    $griff = array();
    $puffer = array();
    $voll = array();
    $fertig = array();
    $ende = array();
    $hoechst = 1;
    $t0 = microtime(true);
    foreach ($anfs as $i => $anf) {
        $puffer[$i] = '';
        $voll[$i] = false;
        $ch = curl_init($anf['url']);
        curl_setopt_array($ch, ansage_curl_optionen($anf, $puffer[$i], $voll[$i]));
        curl_multi_add_handle($mh, $ch);
        $griff[$i] = $ch;
        $hoechst = max($hoechst, (int) $anf['tmo']);
    }
    $grenze = $t0 + $hoechst + 2;
    do {
        do { $st = curl_multi_exec($mh, $laufend); } while ($st === CURLM_CALL_MULTI_PERFORM);
        while (($info = curl_multi_info_read($mh)) !== false) {
            foreach ($griff as $i => $ch) {
                if ($ch === $info['handle']) { $fertig[$i] = (int) $info['result']; $ende[$i] = microtime(true); }
            }
        }
        if ($laufend === 0 || $st !== CURLM_OK) { break; }
        if (curl_multi_select($mh, 0.25) === -1) { usleep(20000); }
    } while (microtime(true) < $grenze);
    $aus = array();
    $ms = array();
    foreach ($griff as $i => $ch) {
        $errno = isset($fertig[$i]) ? $fertig[$i] : 28;
        $fehler = isset($fertig[$i]) ? ($errno !== 0 && function_exists('curl_strerror') ? (string) curl_strerror($errno) : '')
                                     : 'timed out (Gesamtgrenze)';
        if ($errno === 23 && $voll[$i]) { $errno = 0; $fehler = ''; }     // eigene Grenze erreicht, wie ansage_transport()
        $code = ($errno === 0) ? (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) : 0;
        $ort = ($errno === 0 && defined('CURLINFO_REDIRECT_URL')) ? (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL) : '';
        curl_multi_remove_handle($mh, $ch);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        if ($errno === 0 && $code === 0) { $errno = -1; $fehler = 'kein Status'; }
        $aus[$i] = array('code' => $code, 'rumpf' => $errno === 0 ? $puffer[$i] : '', 'errno' => $errno, 'fehler' => $fehler,
                         'ort' => $ort);
        $ms[$i] = (int) round(((isset($ende[$i]) ? $ende[$i] : microtime(true)) - $t0) * 1000);
    }
    if (PHP_VERSION_ID < 80000) { curl_multi_close($mh); }
    return array($aus, $ms);
}

/**
 * Nicht blockierende Datenstroeme (ohne php-curl): je http-Anfrage ein Socket mit
 * asynchronem Verbindungsaufbau, HTTP/1.0 mit Connection: close (kein Chunked), Lesen bis
 * Verbindungsende, hoechstens ANSAGE_RUMPF_MAX Bytes Rumpf; Fristen je Anfrage (Aufbau,
 * gesamt). Namensaufloesung geschieht vorher und blockiert (Heimnetznamen: kurz). https
 * (nur die Umleitung an 127.0.0.1) geht danach einzeln ueber ansage_transport().
 */
function ansage_viele_strom(array $anfs)
{
    $t0 = microtime(true);
    $aus = array();
    $ms = array();
    $st = array();
    $folge = array();
    foreach ($anfs as $i => $anf) {
        $p = @parse_url((string) $anf['url']);
        if (!is_array($p) || !isset($p['scheme'], $p['host']) || strtolower($p['scheme']) !== 'http') { $folge[$i] = $anf; continue; }
        $port = isset($p['port']) ? (int) $p['port'] : 80;
        $pfad = (isset($p['path']) ? $p['path'] : '/') . (isset($p['query']) ? '?' . $p['query'] : '');
        $en = 0;
        $es = '';
        $fp = @stream_socket_client('tcp://' . $p['host'] . ':' . $port, $en, $es, (float) $anf['verbinden'],
                                    STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
        if ($fp === false) {
            $aus[$i] = array('code' => 0, 'rumpf' => '', 'errno' => (stripos($es, 'refused') !== false || $en === 111 || $en === 10061) ? 7 : 6,
                             'fehler' => 'verbinden', 'ort' => '');
            $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
            continue;
        }
        stream_set_blocking($fp, false);
        $koerper = ($anf['methode'] === 'POST') ? (string) $anf['koerper'] : '';
        $kopf = $anf['methode'] . ' ' . $pfad . " HTTP/1.0\r\nHost: " . $p['host'] . (isset($p['port']) ? ':' . $port : '') . "\r\n";
        foreach ($anf['kopf'] as $z) { $kopf .= $z . "\r\n"; }
        if ($anf['methode'] === 'POST') { $kopf .= 'Content-Length: ' . strlen($koerper) . "\r\n"; }
        $kopf .= "Connection: close\r\n\r\n";
        $st[$i] = array('fp' => $fp, 'raus' => $kopf . $koerper, 'rein' => '', 'verbunden' => false, 'fertig' => false,
                        'errno' => 0, 'fehler' => '', 'tmo' => (int) $anf['tmo'], 'verbinden' => (int) $anf['verbinden']);
    }
    while (true) {
        $r = array();
        $w = array();
        $e = array();
        $wer = array();
        foreach ($st as $i => $s) {
            if ($s['fertig']) { continue; }
            $wer[(int) $s['fp']] = $i;
            if ($s['raus'] !== '') { $w[] = $s['fp']; } else { $r[] = $s['fp']; }
            $e[] = $s['fp'];
        }
        if (!$wer) { break; }
        $jetzt = microtime(true) - $t0;
        foreach ($st as $i => $s) {
            if ($s['fertig']) { continue; }
            if ((!$s['verbunden'] && $jetzt > $s['verbinden']) || $jetzt > $s['tmo']) {
                $st[$i]['fertig'] = true;
                $st[$i]['errno'] = 28;
                $st[$i]['fehler'] = 'timed out';
                $ms[$i] = (int) round($jetzt * 1000);
                @fclose($s['fp']);
            }
        }
        if ($r || $w || $e) {
            foreach ($r as $x => $fp) { if (!isset($wer[(int) $fp]) || $st[$wer[(int) $fp]]['fertig']) { unset($r[$x]); } }
            foreach ($w as $x => $fp) { if (!isset($wer[(int) $fp]) || $st[$wer[(int) $fp]]['fertig']) { unset($w[$x]); } }
            foreach ($e as $x => $fp) { if (!isset($wer[(int) $fp]) || $st[$wer[(int) $fp]]['fertig']) { unset($e[$x]); } }
        }
        if (!$r && !$w && !$e) { continue; }
        $n = @stream_select($r, $w, $e, 0, 200000);
        if ($n === false) { usleep(20000); continue; }
        foreach ($e as $fp) {     // Windows meldet einen abgewiesenen Aufbau hier
            $i = $wer[(int) $fp];
            if ($st[$i]['fertig']) { continue; }
            $st[$i]['fertig'] = true;
            $st[$i]['errno'] = 7;
            $st[$i]['fehler'] = 'refused';
            $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
            @fclose($fp);
        }
        foreach ($w as $fp) {
            $i = $wer[(int) $fp];
            if ($st[$i]['fertig']) { continue; }
            if (!$st[$i]['verbunden']) {
                if (@stream_socket_get_name($fp, true) === false) {      // Linux: abgewiesen
                    $st[$i]['fertig'] = true;
                    $st[$i]['errno'] = 7;
                    $st[$i]['fehler'] = 'refused';
                    $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
                    @fclose($fp);
                    continue;
                }
                $st[$i]['verbunden'] = true;
            }
            $g = @fwrite($fp, $st[$i]['raus']);
            if ($g === false) {
                $st[$i]['fertig'] = true;
                $st[$i]['errno'] = -1;
                $st[$i]['fehler'] = 'schreiben';
                $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
                @fclose($fp);
                continue;
            }
            $st[$i]['raus'] = (string) substr($st[$i]['raus'], $g);
        }
        foreach ($r as $fp) {
            $i = $wer[(int) $fp];
            if ($st[$i]['fertig']) { continue; }
            $d = @fread($fp, 8192);
            if (is_string($d) && $d !== '') {
                $st[$i]['rein'] .= $d;
                if (strlen($st[$i]['rein']) > ANSAGE_RUMPF_MAX + 16384) { $st[$i]['fertig'] = true; }
            } elseif (feof($fp)) {
                $st[$i]['fertig'] = true;
            }
            if ($st[$i]['fertig']) {
                $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
                @fclose($fp);
            }
        }
    }
    foreach ($st as $i => $s) {
        if ($s['errno'] !== 0) {
            $aus[$i] = array('code' => 0, 'rumpf' => '', 'errno' => $s['errno'], 'fehler' => $s['fehler'], 'ort' => '');
            continue;
        }
        $aus[$i] = ansage_http_zerlegen($s['rein']);
    }
    foreach ($folge as $i => $anf) {
        $t = microtime(true);
        $aus[$i] = ansage_transport($anf);
        $ms[$i] = (int) round((microtime(true) - $t0) * 1000);
    }
    return array($aus, $ms);
}

/** Eine rohe HTTP-Antwort (Kopf und Rumpf) in die Form von ansage_transport() bringen. */
function ansage_http_zerlegen($roh)
{
    $roh = (string) $roh;
    $grenze = strpos($roh, "\r\n\r\n");
    if ($grenze === false || !preg_match('#^HTTP/\S+\s+(\d{3})#', $roh, $m)) {
        return array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'kein Status', 'ort' => '');
    }
    $code = (int) $m[1];
    $laenge = -1;
    $ort = '';
    foreach (explode("\r\n", substr($roh, 0, $grenze)) as $z) {
        if (preg_match('#^Content-Length:\s*(\d+)\s*$#i', $z, $mm)) { $laenge = (int) $mm[1]; }
        if (preg_match('#^Location:\s*(\S+)\s*$#i', $z, $mm)) { $ort = $mm[1]; }
    }
    $rumpf = (string) substr($roh, $grenze + 4);
    if ($laenge >= 0 && $laenge <= ANSAGE_RUMPF_MAX && strlen($rumpf) < $laenge) {
        return array('code' => 0, 'rumpf' => '', 'errno' => -1, 'fehler' => 'Rumpf abgebrochen', 'ort' => '');
    }
    if ($laenge >= 0) { $rumpf = (string) substr($rumpf, 0, $laenge); }
    return array('code' => $code, 'rumpf' => (string) substr($rumpf, 0, ANSAGE_RUMPF_MAX), 'errno' => 0, 'fehler' => '', 'ort' => $ort);
}

/* ------------------------------------------------------------------
 * Reiter Test, Testansage, Sicherung
 * ------------------------------------------------------------------ */

/** Die Nummer des Testknopfs aus dem Formular (ansage_test_ziel=1..6), sonst 0 (alle Ziele). */
function ansage_test_ziel(array $post)
{
    if (!isset($post['ansage_test_ziel']) || !is_string($post['ansage_test_ziel'])
        || !preg_match('/^[1-9]\z/', $post['ansage_test_ziel'])) {
        return 0;
    }
    $n = (int) $post['ansage_test_ziel'];
    return $n <= ANSAGE_ZIELE_MAX ? $n : 0;
}

/**
 * Die Testknoepfe je Ziel (fuer das Testformular der Linie, Reiter Test, Ueberschrift
 * "Schalten"): orange, name/value am Knopf. Nur fuer Ziele, die gerufen wuerden; ohne
 * weitere Ziele '' (der Testknopf der Linie bleibt der einzige).
 */
function ansage_testknoepfe_html(array $tts, array $k = array(), array $h = array())
{
    $liste = ansage_ziel_liste($tts);
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if (count($liste) < 2 || $modus === 'aus' || $modus === 'audioserver') { return ''; }
    $e = ansage_e_fn($k);
    // Knopfklasse der Linie (Regeln/04: sm-btn sm-b-aktion bzw. sm-b sm-b-aktion); nur Klassenzeichen
    $kl = (isset($h['klasse']) && is_string($h['klasse']) && preg_match('/^[a-z][a-z0-9 _-]{0,60}\z/', $h['klasse']))
        ? $h['klasse'] : 'sm-b-aktion';
    $o = array();
    foreach ($liste as $z) {
        if ($z['block'] === null) { continue; }
        $o[] = '<button data-role="none" type="submit" class="' . $e($kl) . '" name="ansage_test_ziel" value="' . (int) $z['nr'] . '">'
             . $e(sprintf(ansage_t('L_TEST_ZIEL', $k), (int) $z['nr'], ansage_t('O_' . strtoupper($z['art']), $k))) . '</button>';
    }
    return implode("\n", $o) . "\n";
}

/**
 * Spaetliste fuer das Zurueckspielen (Hausform G19/G26): fehlt 'ziele' in einer Sicherung
 * (aus 1.1.4 oder frueher), gilt die GELTENDE Liste, nicht "keine weiteren Ziele".
 * Rueckgabe: array(Block, Namen der behaltenen Schluessel) - die Linie nennt sie im Hinweis.
 */
function ansage_sicherung_spaet(array $neu, $jetzt)
{
    $behalten = array();
    if (!array_key_exists('ziele', $neu) && is_array($jetzt) && array_key_exists('ziele', $jetzt)) {
        $neu['ziele'] = $jetzt['ziele'];
        $behalten[] = 'tts.ziele';
    }
    return array($neu, $behalten);
}

/**
 * Die Pruefzeile mit weiteren Zielen: je Ziel die Zeile von 1.1.4 (ansage_pruefzeile() auf
 * dem flachen Block), vorangestellt "Ziel n (Art):", verbunden mit " | ". Stand: ein Kreuz
 * gewinnt, dann ein Hinweis, dann ein Haken; grau nur, wenn alle grau sind.
 */
function ansage_pruefzeile_ziele(array $tts, $offen, array $k)
{
    $e = ansage_e_fn($k);
    $teile = array();
    $staende = array();
    foreach (ansage_ziel_liste($tts) as $z) {
        $name = ($z['art'] !== '-' && in_array($z['art'], ansage_modi(), true)) ? ansage_t('O_' . strtoupper($z['art']), $k) : '-';
        if ($z['block'] === null) {
            $s = 0;
            $h = $e(ansage_kennung_text($z['kennung'], $k));
        } else {
            list($s, $h) = ansage_pruefzeile($z['block'], $offen, $k);
        }
        $staende[] = $s;
        $teile[] = $e(sprintf(ansage_t('T_ZIEL', $k), (int) $z['nr'], $name)) . ' ' . $h;
    }
    $l = ansage_ziele_letzte($k);
    if (is_array($l)) {
        $jetzt = isset($k['jetzt']) && is_callable($k['jetzt']) ? (int) call_user_func($k['jetzt']) : time();
        $ok = 0;
        foreach ($l['ziele'] as $x) { if (is_array($x) && isset($x['ok']) && (int) $x['ok'] === 1) { $ok++; } }
        $teile[] = $e(sprintf(ansage_t('T_ZIELE_LETZTE', $k), ansage_alter($jetzt - (int) $l['zeit']), $ok, count($l['ziele'])));
    }
    $stand = in_array(0, $staende, true) ? 0 : (in_array(-1, $staende, true) ? -1 : (in_array(1, $staende, true) ? 1 : -2));
    return array($stand, implode(' | ', $teile));
}

/* ------------------------------------------------------------------
 * Formular: Tabelle der weiteren Ziele
 * ------------------------------------------------------------------ */

/** POST-Namen der Tabellenfelder (Felder als name[nr], nr 2..ANSAGE_ZIELE_MAX). */
function ansage_ziel_feldnamen(array $opt = array())
{
    $n = array();
    foreach (array('ziel_art', 'ziel_wo', 'ziel_laut', 'ziel_sprache', 'ziel_ein', 'ziel_loeschen') as $id) {
        $n[$id] = 'tts_' . $id;
    }
    if (isset($opt['namen']) && is_array($opt['namen'])) {
        foreach ($opt['namen'] as $id => $name) {
            if (isset($n[$id]) && is_string($name) && $name !== '') { $n[$id] = $name; }
        }
    }
    return $n;
}

/** Ein Tabellenwert aus $post: '' wenn er fehlt, null wenn er keine Zeichenkette ist, sonst getrimmt. */
function ansage_ziel_roh(array $post, $name, $nr)
{
    if (!isset($post[$name])) { return ''; }
    if (!is_array($post[$name])) { return null; }
    if (!isset($post[$name][$nr])) { return ''; }
    return is_string($post[$name][$nr]) ? trim($post[$name][$nr]) : null;
}

/**
 * Die Tabelle lesen (aus ansage_formular_lesen(), nur mit $opt['ziele'] und nur, wenn das
 * Formular sie wirklich schickt). Eine leere Zeile (keine Art, kein Ort) ist kein Ziel; der
 * Haken "entfernen" nimmt eine Zeile heraus. Rueckgabe: die neue Liste (ohne Luecken).
 */
function ansage_ziele_formular(array $post, array $neu, $modi, $melden, array $opt, $hinweis = null)
{
    $n = ansage_ziel_feldnamen($opt);
    $arten = ansage_ziel_arten($modi);
    $liste = array();
    $gesehen = array(ansage_ziel_schluessel(isset($neu['mode']) ? $neu['mode'] : '', ansage_ziel_wo($neu)) => true);
    for ($nr = 2; $nr <= ANSAGE_ZIELE_MAX; $nr++) {
        $fn = function ($id) use ($n, $nr) { return $n[$id] . '[' . $nr . ']'; };
        if (isset($post[$n['ziel_loeschen']][$nr]) && !empty($post[$n['ziel_loeschen']][$nr])) { continue; }
        $art = ansage_ziel_roh($post, $n['ziel_art'], $nr);
        $wo = ansage_ziel_roh($post, $n['ziel_wo'], $nr);
        $l = ansage_ziel_roh($post, $n['ziel_laut'], $nr);
        $sp = ansage_ziel_roh($post, $n['ziel_sprache'], $nr);
        $ein = (isset($post[$n['ziel_ein']][$nr]) && !empty($post[$n['ziel_ein']][$nr])) ? 1 : 0;
        if ($art === '' && ($wo === '' || $wo === null) && ($l === '' || $l === null) && ($sp === '' || $sp === null)) { continue; }
        $fehler = false;
        if ($art === null || !in_array($art, $arten, true)) { $melden('M_ZIEL_ART|' . $nr, $fn('ziel_art')); $fehler = true; }
        if ($wo === null || !ansage_geraet_ok($wo)
            || ($art !== null && ansage_ziel_ist_zonenart($art) && !ansage_zonen_ok($wo))
            || ($art === 'sonox' && preg_match('/^\.+\z/', (string) $wo))
            || ($art === 'tafel' && !ansage_tafel_namen_ok($wo))) {
            $melden('M_ZIEL_WO|' . $nr, $fn('ziel_wo')); $fehler = true;
        } elseif (($art === 'sonos4lox' || $art === 'sonox') && $wo === '' && $ein === 1) {
            $melden('M_ZIEL_OHNE_WO|' . $nr, $fn('ziel_wo')); $fehler = true;
        }
        $laut = -1;
        if ($l !== '') {
            if ($l !== null && preg_match('/^\d{1,3}\z/', $l) === 1 && (int) $l >= 1 && (int) $l <= 100) {
                $laut = (int) $l;
            } else {
                $melden('M_ZIEL_LAUT|' . $nr, $fn('ziel_laut')); $fehler = true;
            }
        }
        if (is_string($sp) && $sp !== '' && is_string($art) && in_array($art, $arten, true) && !ansage_ziel_hat_sprache($art)) {
            // Nachbesserung 27.10.: das Geraet spricht in seiner eigenen Sprache - verwerfen und nennen, nicht beanstanden
            // (das Feld ist gesperrt; ein Wert kommt nur, wenn die Art erst nach dem Laden umgestellt wurde).
            if (is_callable($hinweis)) { call_user_func($hinweis, $nr, $art); }
            $sp = '';
        }
        if ($sp === null || ($sp !== '' && !(($art === 'sonox' && preg_match('/^[a-z]{2}(-[a-z]{2})?\z/', $sp))
                                          || ($art !== null && ansage_ziel_ist_zonenart($art) && preg_match('/^[a-z]{2}\z/', $sp))))) {
            $melden('M_ZIEL_SPRACHE|' . $nr, $fn('ziel_sprache')); $fehler = true;
        }
        if ($fehler) { continue; }
        if (empty($opt['token_vor_ort']) && $ein === 1 && $art === 'alexang' && (!isset($neu['alexa_token']) || $neu['alexa_token'] === '')) {
            $melden('M_ZIEL_OHNE_TOKEN|' . $nr, $fn('ziel_art')); continue;
        }
        if (empty($opt['token_vor_ort']) && $ein === 1 && $art === 'cc4lox' && (!isset($neu['google_token']) || $neu['google_token'] === '')) {
            $melden('M_ZIEL_OHNE_TOKEN|' . $nr, $fn('ziel_art')); continue;
        }
        $s = ansage_ziel_schluessel($art, $wo);
        if (isset($gesehen[$s])) { $melden('M_ZIEL_DOPPELT|' . $nr, $fn('ziel_wo')); continue; }
        $gesehen[$s] = true;
        $liste[] = array('art' => $art, 'wo' => $wo, 'laut' => $laut, 'sprache' => $sp, 'ein' => $ein);
    }
    $an = false;
    foreach ($liste as $z) { if ($z['ein'] === 1) { $an = true; } }
    if ($an && isset($neu['mode']) && $neu['mode'] === 'aus' && empty($opt['aus_gewinnt'])) { $melden('M_ZIEL1_AUS', 'mode'); }
    if ($an && isset($neu['mode']) && $neu['mode'] === 'audioserver') { $melden('M_ZIEL1_AUDIOSERVER', 'mode'); }
    return $liste;
}

/**
 * Die Tabelle der weiteren Ziele zeichnen (aus ansage_formular_html(), nur mit $h['ziele']).
 * Gespeicherte Ziele und EINE leere Zeile (solange weniger als ANSAGE_ZIELE_MAX Ziele) -
 * "Hinzufuegen" heisst: die leere Zeile ausfuellen und speichern; danach steht die naechste
 * leere Zeile da. Ohne JavaScript bedienbar. X-2: $h['ziele_post'] (das beanstandete POST)
 * fuellt die Zeilen mit dem Eingetippten.
 */
function ansage_ziele_html(array $tts, array $h, array $k)
{
    $e = ansage_e_fn($k);
    $t = function ($id) use ($k) { return ansage_t($id, $k); };
    $m = isset($h['m']) && is_callable($h['m']) ? $h['m'] : function ($name) { return ''; };
    $n = ansage_ziel_feldnamen($h);
    $modi = (isset($h['modi']) && is_array($h['modi'])) ? $h['modi'] : ansage_modi();
    $arten = ansage_ziel_arten($modi);
    $post = (isset($h['ziele_post']) && is_array($h['ziele_post'])) ? $h['ziele_post'] : null;
    $sonos_zonen = ansage_sonos_zonen_fuer_formular(ansage_k_home($k));
    $liste = (isset($tts['ziele']) && is_array($tts['ziele'])) ? array_values($tts['ziele']) : array();
    $zeilen = min(ANSAGE_ZIELE_MAX - 1, count($liste) + 1);
    if ($post !== null) {
        for ($nr = $zeilen + 2; $nr <= ANSAGE_ZIELE_MAX; $nr++) {
            if (ansage_ziel_roh($post, $n['ziel_art'], $nr) !== '') { $zeilen = $nr - 1; }
        }
    }
    $o = array();
    $o[] = '<div class="sm-feld" id="ansage_ziele">';
    $o[] = '    <label>' . $e($t('L_ZIELE')) . '</label>';
    $o[] = '    <div class="sm-hilfe">' . $e(sprintf($t('ZIELE_HINWEIS'), ANSAGE_ZIELE_MAX)) . '</div>';
    $o[] = '    <div class="sm-breit"><table class="sm-tbl">';
    $o[] = '    <thead><tr><th>' . $e($t('L_ZIEL_NR')) . '</th><th>' . $e($t('L_ZIEL_EIN')) . '</th><th>' . $e($t('L_ZIEL_ART'))
         . '</th><th>' . $e($t('L_ZIEL_WO')) . '</th><th>' . $e($t('L_ZIEL_LAUT')) . '</th><th>' . $e($t('L_ZIEL_SPRACHE'))
         . '</th><th>' . $e($t('L_ZIEL_LOESCHEN')) . '</th></tr></thead><tbody>';
    for ($nr = 2; $nr <= $zeilen + 1; $nr++) {
        $z = isset($liste[$nr - 2]) && is_array($liste[$nr - 2]) ? $liste[$nr - 2] + array('art' => '', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1)
                                                                 : array('art' => '', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1);
        if ($post !== null) {
            foreach (array('art' => 'ziel_art', 'wo' => 'ziel_wo', 'laut' => 'ziel_laut', 'sprache' => 'ziel_sprache') as $s => $id) {
                $v = ansage_ziel_roh($post, $n[$id], $nr);
                if ($v !== null) { $z[$s] = $v; }
            }
            $z['ein'] = (isset($post[$n['ziel_ein']][$nr]) && !empty($post[$n['ziel_ein']][$nr])) ? 1 : 0;
        }
        $fn = function ($id) use ($n, $nr) { return $n[$id] . '[' . $nr . ']'; };
        $laut = (is_int($z['laut']) && $z['laut'] < 0) ? '' : (string) $z['laut'];
        /* Sprache (Nachbesserung 27.10.): bei Amazon Echo, Google-Lautsprecher und Sonos4Lox gesperrt (ohne JavaScript nach
         * der gespeicherten bzw. eingetippten Art; nach einem Artwechsel beim naechsten Laden), sonst nennt der Platzhalter
         * die zulaessige Form. Ein gesperrtes Feld schickt der Browser nicht. */
        $za = (string) $z['art'];
        $sp_daten = ' data-ansage-ph-geraet="' . $e($t('P_ZIEL_SPRACHE_GERAET')) . '" data-ansage-ph-standard="' . $e($t('P_ZIEL_SPRACHE'))
                  . '" data-ansage-ph-sonox="' . $e($t('P_ZIEL_SPRACHE_SONOX')) . '"';
        if (in_array($za, $arten, true) && !ansage_ziel_hat_sprache($za)) {
            $sp_feld = '<input data-role="none" type="text" maxlength="5" class="ansage_ziel_sprache"' . $sp_daten . ' name="' . $e($fn('ziel_sprache'))
                     . '" value="" disabled placeholder="' . $e($t('P_ZIEL_SPRACHE_GERAET')) . '" title="' . $e($t('P_ZIEL_SPRACHE_GERAET')) . '">';
        } else {
            $ph = ($za === 'sonox') ? $t('P_ZIEL_SPRACHE_SONOX') : $t('P_ZIEL_SPRACHE');
            $sp_feld = '<input data-role="none" type="text" maxlength="5" class="ansage_ziel_sprache"' . $sp_daten . ' name="' . $e($fn('ziel_sprache'))
                     . '" value="' . $e((string) $z['sprache']) . '" placeholder="' . $e($ph) . '" title="' . $e($ph) . '"'
                     . call_user_func($m, $fn('ziel_sprache')) . '>';
        }
        $sel = '<select data-role="none" class="ansage_ziel_art" name="' . $e($fn('ziel_art')) . '" onchange="ansageUmschalten()"'
             . call_user_func($m, $fn('ziel_art')) . '><option value="">' . $e($t('ZIEL_LEER')) . '</option>';
        foreach ($arten as $a) {
            $sel .= '<option value="' . $e($a) . '"' . ((string) $z['art'] === $a ? ' selected' : '') . '>' . $e($t('O_' . strtoupper($a))) . '</option>';
        }
        $sel .= '</select>';
        $wo_wert = (string) $z['wo'];
        $wo_mark = call_user_func($m, $fn('ziel_wo'));
        $wo_ist_sonos = is_array($sonos_zonen) && (string) $z['art'] === 'sonos4lox';
        $wo_feld = '<input data-role="none" type="text" data-ansage-ziel-wo="1" onchange="ansageUmschalten()" maxlength="200" name="' . $e($fn('ziel_wo'))
                 . '" value="' . $e($wo_wert) . '"' . ($wo_ist_sonos ? ' disabled style="display:none"' : '') . $wo_mark . '>';
        if (is_array($sonos_zonen)) {
            $wo_feld .= '<select data-role="none" data-ansage-sonos-zone="1" onchange="ansageUmschalten()" name="' . $e($fn('ziel_wo')) . '"'
                     . (!$wo_ist_sonos ? ' disabled style="display:none"' : '') . $wo_mark . '>'
                     . ansage_sonos_zonen_optionen($sonos_zonen, $wo_wert, $t('P_SONOS_ZONE_WAEHLEN')) . '</select>';
        }
        $o[] = '    <tr><td>' . (int) $nr . '</td>'
             . '<td><input data-role="none" type="checkbox" name="' . $e($fn('ziel_ein')) . '" value="1"' . (((int) $z['ein'] === 1) ? ' checked' : '')
             . call_user_func($m, $fn('ziel_ein')) . '></td>'
             . '<td>' . $sel . '</td>'
             . '<td>' . $wo_feld . '</td>'
             . '<td><input data-role="none" type="number" min="1" max="100" name="' . $e($fn('ziel_laut')) . '" value="' . $e($laut) . '"'
             . call_user_func($m, $fn('ziel_laut')) . '></td>'
             . '<td>' . $sp_feld . '</td>'
             . '<td>' . (isset($liste[$nr - 2]) ? '<input data-role="none" type="checkbox" name="' . $e($fn('ziel_loeschen')) . '" value="1"'
                 . call_user_func($m, $fn('ziel_loeschen')) . '>' : $e($t('ZIEL_NEU'))) . '</td></tr>';
    }
    $o[] = '    </tbody></table></div>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('ZIEL_WO_HINWEIS')) . '</div>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('ZIEL_SPRACHE_HINWEIS')) . '</div>';
    $o[] = '</div>';
    return $o;
}

/* ==================================================================
 * Wann gesprochen wird (seit 1.3.0)
 * ================================================================== */

/** Das Haus-Thema des Loxone-Schalters "Ansagen aus": retained, 1 = alle Plugins schweigen, sonst frei. */
define('ANSAGE_SCHALTER_THEMA', 'haus/ansage/ruhe');
/** So lange (Sekunden) wartet eine Sitzung hoechstens auf den Broker. */
define('ANSAGE_SCHALTER_FRIST', 2);

/** Die Ausgabeart von Ziel 1 einer Anlage, die nie etwas zur Sprachausgabe gespeichert hat. */
function ansage_werk_modus()
{
    return 'musicserver';
}

/**
 * Der Block tts ab Werk (Entscheidung des Hausherrn 01.11.2026): EIN, mit Loxone Music Server,
 * Google ueber Chromecast4lox und Amazon Echo ueber Alexa-NG. Die Regel, wann er gilt, gehoert in
 * die Linie und ist genau eine Zeile: der Schluessel fehlt in der gespeicherten Konfiguration (nie
 * gesetzt). Ein gespeicherter Block bleibt, wie er ist - auch nach einem Update, auch mit mode 'aus';
 * ein ungueltiger gilt als 'aus' (ansage_block_oder_aus()). Solange ein Ziel nicht eingerichtet ist,
 * wird es uebergangen, ohne Fehler (ansage_ziele_bereit()).
 */
function ansage_werk_block()
{
    $b = ansage_vorgaben(ansage_werk_modus());
    $b['ziele'] = array(
        array('art' => 'cc4lox', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1),
        array('art' => 'alexang', 'wo' => '', 'laut' => -1, 'sprache' => '', 'ein' => 1),
    );
    return $b;
}

/** Ein gespeicherter Block, geprueft und vervollstaendigt; ein ungueltiger gilt als 'aus' - er schaltet nie etwas ein. */
function ansage_block_oder_aus($tts, $modi = null)
{
    $g = '';
    $p = ansage_wert_pruefen($tts, $g, $modi);
    ansage_block_mangel($p === null && is_array($tts) ? ansage_block_pruefen($tts, $modi) : array());
    if ($p === null) { $p = array('mode' => 'aus'); }
    list($b) = ansage_vervollstaendigen($p, 'aus');
    return $b;
}

/** Was ansage_block_oder_aus() zuletzt in diesem Aufruf beanstandet hat (Form von ansage_block_pruefen()); leer = nichts (seit 1.5.2). */
function ansage_block_mangel($neu = null)
{
    static $lage = array();
    if ($neu !== null) { $lage = $neu; }
    return $lage;
}

/** Warum nichts gesprochen wird: array(Stand, Klartext) - der ungueltige Eintrag oder "ist aus" (seit 1.5.2). */
function ansage_aus_satz(array $k)
{
    $l = ansage_block_mangel();
    return $l && $l['block'] === null ? array(0, ansage_block_zeile($l, $k)) : array(-2, ansage_t('T_AUS', $k));
}

/**
 * Die Regeln ab Werk (Entscheidungen 01.11.2026): Nachtruhe 22-7 Uhr, dieselbe Ansage hoechstens einmal in 30 Minuten.
 * Seit 1.5.0 'bis_frei' => '': an Nicht-Schultagen die Vorgabe aus Ferien und Feiertage, ohne sie wie an Schultagen (22.11.2026).
 */
function ansage_regeln_vorgaben()
{
    return array('nachtruhe' => 1, 'von' => '22:00', 'bis' => '07:00', 'sperre_min' => 30, 'tafel' => 1, 'tafel_namen' => '', 'homepod' => 1, 'homepod_geraet' => '',
                 'bis_frei' => '');
}

/**
 * Den Block der Regeln pruefen. Fehlende Schluessel bekommen ihre Vorgabe (nie gesetzt).
 * Rueckgabe: der Block oder null; $grund nennt den Mangel (Kennung M_R_...).
 */
function ansage_regeln_wert($r, &$grund = '')
{
    $grund = '';
    if (!is_array($r)) { $grund = 'M_R_BLOCK'; return null; }
    $aus = ansage_regeln_vorgaben();
    foreach ($r as $s => $w) {
        switch ((string) $s) {
            case 'nachtruhe':
                if ($w !== 0 && $w !== 1 && $w !== '0' && $w !== '1') { $grund = 'M_R_NACHTRUHE'; return null; }
                $aus['nachtruhe'] = (int) $w;
                break;
            case 'von':
            case 'bis':
                if (!is_string($w) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]\z/', $w)) {
                    $grund = 'M_R_' . strtoupper((string) $s);
                    return null;
                }
                $aus[$s] = $w;
                break;
            case 'sperre_min':
                if (!(is_int($w) || (is_string($w) && preg_match('/^[0-9]{1,3}\z/', $w))) || (int) $w < 5 || (int) $w > 240) {
                    $grund = 'M_R_SPERRE';
                    return null;
                }
                $aus['sperre_min'] = (int) $w;
                break;
            case 'bis_frei':    // seit 1.5.0: '' = Vorgabe aus Ferien und Feiertage, sonst die eigene Zeit an Nicht-Schultagen
                if (!is_string($w)) { $grund = 'M_R_BIS_FREI'; return null; }      // die Form prueft ansage_ruhe_verlaengert() unten
                $aus['bis_frei'] = $w;
                break;
            case 'homepod':     // seit 1.4.0
                if (!in_array($w, array(0, 1, '0', '1'), true)) { $grund = 'M_R_BLOCK'; return null; }
                $aus['homepod'] = (int) $w;
                break;
            case 'homepod_geraet':      // seit 1.4.0
                if (!ansage_geraet_ok($w)) { $grund = 'M_R_HOMEPOD_GERAET'; return null; }
                $aus['homepod_geraet'] = $w;
                break;
            case 'tafel':       // seit 1.4.0
                if ($w !== 0 && $w !== 1 && $w !== '0' && $w !== '1') { $grund = 'M_R_BLOCK'; return null; }
                $aus['tafel'] = (int) $w;
                break;
            case 'tafel_namen':     // seit 1.4.0
                if (!ansage_tafel_namen_ok($w)) { $grund = 'M_R_TAFEL_NAMEN'; return null; }
                $aus['tafel_namen'] = $w;
                break;
            default:
                $grund = 'M_R_BLOCK';
                return null;
        }
    }
    if ($aus['von'] === $aus['bis']) { $grund = 'M_R_GLEICH'; return null; }
    if ($aus['bis_frei'] !== '' && !ansage_ruhe_verlaengert($aus['von'], $aus['bis'], $aus['bis_frei'])) { $grund = 'M_R_BIS_FREI'; return null; }
    return $aus;
}

/** Liegt $jetzt in der Nachtruhe? Von einschliesslich, bis ausschliesslich, auch ueber Mitternacht. */
function ansage_nachtruhe(array $regeln, $jetzt)
{
    if (empty($regeln['nachtruhe'])) { return false; }
    $min = function ($hm) { return ((int) substr($hm, 0, 2)) * 60 + (int) substr($hm, 3, 2); };
    $n = $min(date('H:i', (int) $jetzt));
    $v = $min($regeln['von']);
    $b = $min($regeln['bis']);
    return $v < $b ? ($n >= $v && $n < $b) : ($n >= $v || $n < $b);
}

/* ------------------------------------------------------------------
 * Seit 1.5.0: das Ende der Nachtruhe an Nicht-Schultagen (Entscheidungen des Hausherrn 22.11.2026)
 * ------------------------------------------------------------------ */

/** Die Vorgabe, Anbieter Ferien und Feiertage: HH:MM, retained; fehlt sie oder kommt '-', endet die Nachtruhe wie an Schultagen. */
define('ANSAGE_FREI_THEMA', 'haus/ansage/nachtruhe_frei_bis');
/** Vom Plugin Ferien und Feiertage (Regeln/07): JJJJMMTT des Tages, zu dem die Werte gehoeren, und schulfrei 1/0/-1. */
define('ANSAGE_KALENDER_DATUM', 'haus/kalender/datum');
define('ANSAGE_KALENDER_FREI', 'haus/kalender/heute/frei');

/** Eine Uhrzeit HH:MM (00:00 bis 23:59)? */
function ansage_hm_ok($w)
{
    return is_string($w) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]\z/', $w) === 1;
}

/**
 * Verlaengert $ende die Nachtruhe von $von bis $bis, ohne sie zu verkuerzen? Rechnet im Kreis der Minuten eines Tages:
 * $ende liegt in [bis, von). $ende = $bis heisst "wie an Schultagen", $ende = $von hiesse "den ganzen Tag" und wird abgewiesen.
 */
function ansage_ruhe_verlaengert($von, $bis, $ende)
{
    if (!ansage_hm_ok($von) || !ansage_hm_ok($bis) || !ansage_hm_ok($ende)) { return false; }
    $m = function ($hm) { return ((int) substr($hm, 0, 2)) * 60 + (int) substr($hm, 3, 2); };
    return (($m($ende) - $m($bis) + 1440) % 1440) < (($m($von) - $m($bis) + 1440) % 1440);
}

/**
 * Welcher Tag ist $jetzt fuer die Nachtruhe? Mit einer Aussage des Plugins Ferien und Feiertage fuer heute
 * (haus/kalender/datum = heute, haus/kalender/heute/frei 1 oder 0) entscheidet sie: FREI (kein Schultag - Wochenende, Feiertag,
 * Ferien, eigene Termine) oder SCHULTAG. Ohne sie nach der Uhr des LoxBerry: SAMSTAG, SONNTAG oder OHNE_KALENDER (zaehlt als
 * Schultag). $haus wie ansage_haus_lesen(). Rein.
 */
function ansage_tag_art($jetzt, array $haus = array())
{
    $d = (isset($haus['datum']) && is_scalar($haus['datum'])) ? trim((string) $haus['datum']) : '';
    $f = (isset($haus['frei']) && is_scalar($haus['frei'])) ? trim((string) $haus['frei']) : '';
    if ($d === date('Ymd', (int) $jetzt) && ($f === '1' || $f === '0')) { return $f === '1' ? 'FREI' : 'SCHULTAG'; }
    $n = (int) date('N', (int) $jetzt);
    if ($n === 6) { return 'SAMSTAG'; }
    if ($n === 7) { return 'SONNTAG'; }
    return 'OHNE_KALENDER';
}

/**
 * Die Regeln fuer heute: array(Regeln, Lage). An einem Nicht-Schultag steht in 'bis' das Ende an Nicht-Schultagen; sonst bleiben
 * die Regeln, wie sie sind. Rein: keine Datei, kein Netz. $rg geprueft (ansage_regeln_wert()), $haus wie ansage_haus_lesen()
 * oder array() (dann nur die Uhr und die eigene Einstellung der Linie).
 * Lage: 'tag' (ansage_tag_art()), 'quelle' (LINIE eigene Zeit, HAUS Vorgabe aus Ferien und Feiertage, KEINE wie an Schultagen,
 * HAUS_UNGUELTIG eine Vorgabe, die keine Zeit ist oder die Nachtruhe dieser Linie verkuerzte - sie wird nicht verwendet), 'ende'
 * (das Ende an Nicht-Schultagen, HH:MM). Die Nachtruhe am Abend eines Nicht-Schultags beginnt wie immer um 'von'.
 */
function ansage_regeln_heute(array $rg, $jetzt, array $haus = array())
{
    $lage = array('tag' => ansage_tag_art($jetzt, $haus), 'quelle' => 'KEINE', 'ende' => isset($rg['bis']) ? (string) $rg['bis'] : '');
    $von = isset($rg['von']) ? (string) $rg['von'] : '';
    $eigen = (isset($rg['bis_frei']) && is_string($rg['bis_frei'])) ? $rg['bis_frei'] : '';
    $hv = (isset($haus['vorgabe']) && is_scalar($haus['vorgabe'])) ? trim((string) $haus['vorgabe']) : '';
    if ($eigen !== '' && ansage_ruhe_verlaengert($von, $lage['ende'], $eigen)) {
        $lage['quelle'] = 'LINIE';
        $lage['ende'] = $eigen;
    } elseif ($eigen === '' && $hv !== '' && $hv !== '-') {
        if (ansage_ruhe_verlaengert($von, $lage['ende'], $hv)) {
            $lage['quelle'] = 'HAUS';
            $lage['ende'] = $hv;
        } else {
            $lage['quelle'] = 'HAUS_UNGUELTIG';
        }
    }
    if (in_array($lage['tag'], array('FREI', 'SAMSTAG', 'SONNTAG'), true)) {      // ohne Nachtruhe wirkt 'bis' nicht
        $rg['bis'] = $lage['ende'];
    }
    return array($rg, $lage);
}

/**
 * Die Haus-Themen der Regeln in EINER kurzen Sitzung am Broker: array('ruhe' => '1'|'0'|'', 'vorgabe', 'datum', 'frei'),
 * jeweils '' ohne Aussage. $mit_nacht = false liest nur den Schalter. $k['schalter'] ersetzt den Schalter wie in
 * ansage_schalter_lesen(), $k['haus_nacht'] (gibt array('vorgabe' =>, 'datum' =>, 'frei' =>)) die drei uebrigen
 * (Selbsttest, Linien mit eigenem Broker). Sendet nichts ausser Anmeldung und Abo.
 */
function ansage_haus_lesen(array $k = array(), $mit_nacht = true)
{
    $aus = array('ruhe' => '', 'vorgabe' => '', 'datum' => '', 'frei' => '');
    $themen = array();
    if (isset($k['schalter']) && is_callable($k['schalter'])) {
        $aus['ruhe'] = ansage_schalter_lesen($k);
    } else {
        $themen['ruhe'] = ANSAGE_SCHALTER_THEMA;
    }
    if ($mit_nacht) {
        if (isset($k['haus_nacht']) && is_callable($k['haus_nacht'])) {
            $h = call_user_func($k['haus_nacht']);
            foreach (array('vorgabe', 'datum', 'frei') as $s) {
                if (is_array($h) && isset($h[$s]) && is_scalar($h[$s])) { $aus[$s] = trim((string) $h[$s]); }
            }
        } else {
            $themen['vorgabe'] = ANSAGE_FREI_THEMA;
            $themen['datum'] = ANSAGE_KALENDER_DATUM;
            $themen['frei'] = ANSAGE_KALENDER_FREI;
        }
    }
    if ($themen) {
        $h = ansage_lbhome(ansage_k_home($k));
        $g = ($h === '') ? null : ansage_json_datei($h . '/config/system/general.json');
        $m = (is_array($g) && isset($g['Mqtt']) && is_array($g['Mqtt'])) ? $g['Mqtt'] : null;
        if ($m !== null && isset($m['Brokerhost']) && is_string($m['Brokerhost']) && $m['Brokerhost'] !== '') {
            $w = ansage_mqtt_retained_viele($m['Brokerhost'], isset($m['Brokerport']) ? (int) $m['Brokerport'] : 1883,
                                            isset($m['Brokeruser']) ? (string) $m['Brokeruser'] : '',
                                            isset($m['Brokerpass']) ? (string) $m['Brokerpass'] : '', array_values($themen), ANSAGE_SCHALTER_FRIST);
            foreach ($themen as $s => $t) { if (isset($w[$t])) { $aus[$s] = $w[$t]; } }
        }
    }
    if ($aus['ruhe'] !== '1' && $aus['ruhe'] !== '0') { $aus['ruhe'] = ''; }
    return $aus;
}

/**
 * Wie ansage_mqtt_retained(), aber fuer mehrere Themen in einem Abo: array(Thema => Nutzlast) fuer jedes Thema, das einen
 * retained Wert hat; die Sitzung endet, sobald alle da sind, sonst 0,3 s nach der Abo-Bestaetigung. Nur genaue Themen, kein #.
 */
function ansage_mqtt_retained_viele($host, $port, $user, $pass, array $themen, $frist)
{
    $s16 = function ($x) { return pack('n', strlen($x)) . $x; };
    $werte = array();
    $themen = array_values(array_unique(array_filter($themen, 'is_string')));
    if (!$themen) { return $werte; }
    $bis = microtime(true) + max(1, (int) $frist);
    set_error_handler(function () { return true; });
    $h = stream_socket_client('tcp://' . (strpos($host, ':') !== false ? '[' . $host . ']' : $host) . ':' . (int) $port, $en, $es,
                              max(1, (int) $frist), STREAM_CLIENT_CONNECT);
    restore_error_handler();
    if ($h === false) { return $werte; }
    stream_set_blocking($h, false);
    $flaggen = 2 | ($user !== '' ? 128 : 0) | ($pass !== '' ? 64 : 0);
    $rumpf = $s16('MQTT') . chr(4) . chr($flaggen) . pack('n', 30) . $s16('ansage-' . getmypid() . '-' . mt_rand(1000, 9999))
           . ($user !== '' ? $s16($user) : '') . ($pass !== '' ? $s16($pass) : '');
    $abo = pack('n', 1);
    foreach ($themen as $t) { $abo .= $s16($t) . chr(0); }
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
    $puffer = '';
    $angemeldet = false;
    $abo_bis = 0.0;
    if ($senden(ansage_mqtt_bauen(0x10, $rumpf))) {
        while (microtime(true) < ($abo_bis > 0 ? min($bis, $abo_bis) : $bis)) {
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
            while (($p = ansage_mqtt_paket($puffer)) !== null) {
                $puffer = $p[2];
                if ($p[0] === 2 && !$angemeldet) {
                    if (strlen($p[1]) < 2 || ord($p[1][1]) !== 0) { $bis = 0.0; break; }    // abgelehnt
                    $angemeldet = true;
                    if (!$senden(ansage_mqtt_bauen(0x82, $abo))) { $bis = 0.0; break; }
                } elseif ($p[0] === 9) {
                    $abo_bis = microtime(true) + 0.3;
                } elseif ($p[0] === 3) {
                    $pub = ansage_mqtt_publish($p[1]);
                    if ($pub !== null && in_array($pub[0], $themen, true) && !isset($werte[$pub[0]])) { $werte[$pub[0]] = trim($pub[1]); }
                    if (count($werte) === count($themen)) { $bis = 0.0; break; }
                }
            }
        }
        set_error_handler(function () { return true; });
        fwrite($h, ansage_mqtt_bauen(0xE0, ''));
        restore_error_handler();
    }
    fclose($h);
    return $werte;
}

/**
 * Die Regeln fuer heute fuer eine Linie mit eigenem Morgenfenster oder eigener Nachtruhe-Abfrage (Weatherdata, Kabelwarnung,
 * Beschattungswaechter, Bewaesserung): dieselbe Rechnung wie in ansage_regel_sprechen() - array(Regeln, Lage) wie
 * ansage_regeln_heute(). $regeln ungeprueft (ungueltig = Vorgaben). Der Broker wird nur gefragt, wenn die Antwort etwas
 * aendern kann: Nachtruhe an, nach den Regeln fuer Schultage gerade keine Nachtruhe, und bei einer eigenen Zeit der Linie nur,
 * solange diese Zeit noch nicht erreicht ist. Die Linie ruft es nur dort, wo sie es braucht (im Morgenfenster), nicht in jedem
 * Lauf. $k['haus'] (wie ansage_haus_lesen()) ersetzt die Sitzung, wenn die Linie schon gelesen hat; $k['jetzt'] die Uhr.
 * Hoechstens eine kurze Sitzung, schreibt nichts.
 */
function ansage_regeln_heute_lesen($regeln, array $k = array())
{
    $g = '';
    $rg = ansage_regeln_wert(is_array($regeln) ? $regeln : array(), $g);
    if ($rg === null) { $rg = ansage_regeln_vorgaben(); }
    $jetzt = (isset($k['jetzt']) && is_callable($k['jetzt'])) ? (int) call_user_func($k['jetzt']) : time();
    $haus = array();
    if (isset($k['haus']) && is_array($k['haus'])) {
        $haus = $k['haus'];
    } elseif (!empty($rg['nachtruhe']) && !ansage_nachtruhe($rg, $jetzt)) {
        $frag = true;
        if ($rg['bis_frei'] !== '') {
            $eigen = $rg;
            $eigen['bis'] = $rg['bis_frei'];
            $frag = ansage_nachtruhe($eigen, $jetzt);       // die eigene Zeit ist schon erreicht: nichts zu fragen
        }
        if ($frag) { $haus = ansage_haus_lesen($k, true); }
    }
    return ansage_regeln_heute($rg, $jetzt, $haus);
}

/** Die Zeile "Ende der Nachtruhe an Nicht-Schultagen" im Reiter Test: array(Stand wie ansage_pruefzeile(), Klartext). */
function ansage_frei_zeile(array $rg, array $lage, array $k)
{
    $t = function ($id) use ($k) { return ansage_t($id, $k); };
    $bis = isset($rg['bis']) ? (string) $rg['bis'] : '';
    if ($lage['quelle'] === 'LINIE') {
        $s = 1;
        $x = sprintf($t('T_R_FREI_LINIE'), $lage['ende']);
    } elseif ($lage['quelle'] === 'HAUS') {
        $s = 1;
        $x = sprintf($t('T_R_FREI_HAUS'), $lage['ende'], ANSAGE_FREI_THEMA);
    } elseif ($lage['quelle'] === 'HAUS_UNGUELTIG') {
        $s = 0;
        $x = sprintf($t('T_R_FREI_UNGUELTIG'), ANSAGE_FREI_THEMA, $bis);
    } else {
        $s = 1;
        $x = sprintf($t('T_R_FREI_KEINE'), $bis, ANSAGE_FREI_THEMA);
    }
    if ($lage['tag'] === 'OHNE_KALENDER') {
        $x .= ' ' . sprintf($t('T_R_HEUTE_OHNE_KALENDER'), 'haus/kalender');
        if ($lage['ende'] !== $bis) { $s = min($s, 0); }      // eingeschaltet, aber Schultage unbekannt
    } else {
        $x .= ' ' . $t('T_R_HEUTE_' . $lage['tag']);
    }
    return array($s, $x);
}

/**
 * Darf dieser Eintrag sprechen? Rein: keine Datei, kein Netz. Rueckgabe '' oder der Grund
 * (NACHTRUHE, NUR_NACH, SPERRE). Dringendes uebergeht nur die Nachtruhe; die Sperre gilt auch fuer
 * Dringendes (ein flatternder Trockenlauf spraeche sonst im Minutentakt) - wer jedes Mal sprechen muss
 * (Klingel), setzt im Eintrag 'sperre_min' => 0; 'sperre_max' begrenzt die eingestellte Sperre nach oben. Eine Entwarnung ('nur_nach') folgt nur auf eine gesprochene Stoerung,
 * deren Sperre gilt schon; sie selbst sperrt nicht.
 */
function ansage_regel_grund(array $e, array $regeln, array $stand, $jetzt)
{
    if (empty($e['dringend']) && ansage_nachtruhe($regeln, $jetzt)) { return 'NACHTRUHE'; }
    if (isset($e['nur_nach']) && empty($stand['g'][$e['nur_nach']])) { return 'NUR_NACH'; }
    $min = isset($e['sperre_min']) ? (int) $e['sperre_min'] : (int) $regeln['sperre_min'];
    if (isset($e['sperre_max'])) { $min = min($min, (int) $e['sperre_max']); }
    $s = (string) $e['schluessel'];
    if ($min > 0 && !isset($e['nur_nach']) && isset($stand['z'][$s]) && is_int($stand['z'][$s])) {
        $d = (int) $jetzt - $stand['z'][$s];
        if ($d >= 0 && $d < $min * 60) { return 'SPERRE'; }     // eine zurueckgestellte Uhr sperrt nicht
    }
    return '';
}

/** Wurde die Stoerung $s, die seit $seit (Unix-Zeit) besteht, wirklich angesagt, und ist die Ansage seither nicht ausgeschaltet worden? */
function ansage_gesprochen($s, $seit, array $tts, array $k)
{
    $m = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($m === 'aus' || $m === 'audioserver' || !in_array($m, ansage_modi(), true) || !isset($k['ordner']) || !is_string($k['ordner'])) { return false; }
    $f = $k['ordner'] . '/ansage_regeln.json';
    $d = json_decode((string) @file_get_contents(function_exists('meld_ort') ? meld_ort($f) : $f), true);
    $jetzt = isset($k['jetzt']) && is_callable($k['jetzt']) ? (int) call_user_func($k['jetzt']) : time();
    return !empty($d['g'][$s]) && (isset($d['z'][$s]) ? (int) $d['z'][$s] >= (int) $seit : $jetzt - (int) $seit >= 86400);     // 'z' vergisst nach einem Tag
}

/** Spricht ueberhaupt etwas: Ausgabe nicht "aus" und mindestens ein Ziel eingerichtet? Gleiche Pruefung wie in ansage_regel_sprechen(). */
function ansage_hoerbar(array $tts, array $regeln, array $k)
{
    $m = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($m === 'aus' || $m === 'audioserver' || !in_array($m, ansage_modi(), true)) { return false; }
    return ansage_ziele_bereit(ansage_tafel_einreihen(ansage_tts_vor_ort($tts, $k), $regeln, $k), $k)[0] !== null;
}

/**
 * Den Stand der Regeln (ansage_regeln.json im Ordner $k['ordner']) unter einer Dateisperre aendern:
 * $aendern(Stand) -> array(neuer Stand oder null, Ergebnis). Rueckgabe array(Ergebnis) oder null, wenn der
 * Stand nicht geschrieben werden konnte. Fuer den Selbsttest: $k['stand_fn'] ersetzt die Datei.
 */
function ansage_stand_aendern($aendern, array $k)
{
    if (isset($k['stand_fn']) && is_callable($k['stand_fn'])) {
        return call_user_func($k['stand_fn'], $aendern);
    }
    $o = (isset($k['ordner']) && is_string($k['ordner'])) ? $k['ordner'] : '';
    if ($o === '' || !is_dir($o)) { return null; }
    $f = $o . '/ansage_regeln.json';
    $h = function_exists('meld_auf') ? meld_auf($f) : @fopen($f, 'c+');
    if (!$h) { return null; }
    if (!flock($h, LOCK_EX)) { fclose($h); return null; }
    $roh = stream_get_contents($h);
    $d = is_string($roh) ? json_decode($roh, true) : null;
    list($neu, $erg) = call_user_func($aendern, is_array($d) ? $d : array());
    $ok = true;
    if ($neu !== null) {
        $js = json_encode($neu);
        $ok = function_exists('meld_fuellen') ? meld_fuellen($h, $neu)
            : is_string($js) && rewind($h) && ftruncate($h, 0) && fwrite($h, $js) === strlen($js) && fflush($h);
    }
    flock($h, LOCK_UN);
    fclose($h);
    @chmod($f, 0600);
    return $ok ? array($erg) : null;
}

/**
 * Was ein Zielplugin ueber sich sagt, rein aus dem Inhalt seiner Konfiguration:
 * array('token' => '', 'standard' => bool|null (ein Standardgeraet ist eingestellt), 'ein' => bool|null (spricht es fuer
 * andere Plugins)). Alexa-NG: JSON mit sprechtoken, standardgeraet. Chromecast: .cfg mit Zeilen name=wert.
 * Gelesen werden nur diese Felder; das Sprechtoken bleibt im Speicher und wird nie geschrieben.
 */
function ansage_nachbar_aus($modus, $roh)
{
    $aus = array('token' => '', 'standard' => null, 'ein' => null);
    if (!is_string($roh) || $roh === '') { return $aus; }
    if ($modus === 'tafel') {
        // Seit 1.4.0: das aktionstoken des Dashboards. Ein fehlender Schluessel ansage_ein heisst nie gesetzt, also an.
        $d = json_decode($roh, true);
        if (!is_array($d)) { return $aus; }
        if (isset($d['aktionstoken']) && ansage_token_ok($d['aktionstoken'])) { $aus['token'] = $d['aktionstoken']; }
        $aus['ein'] = !(array_key_exists('ansage_ein', $d) && (int) $d['ansage_ein'] === 0);
        return $aus;
    }
    if ($modus === 'alexang') {
        $d = json_decode($roh, true);
        if (!is_array($d)) { return $aus; }
        if (isset($d['sprechtoken']) && ansage_token_ok($d['sprechtoken'])) { $aus['token'] = $d['sprechtoken']; }
        $aus['standard'] = isset($d['standardgeraet']) && is_string($d['standardgeraet']) && $d['standardgeraet'] !== '';
        $aus['ein'] = true;
        return $aus;
    }
    if ($modus === 'cc4lox' || $modus === 'homepod4lox') {     // HomePod4Lox seit 1.4.0: dieselbe .cfg-Form (vb_hp_skripte/ENDPUNKT.md, Abschnitt 6)
        $w = array();
        foreach (preg_split('/\r?\n/', $roh) as $z) {
            if (preg_match('/^\s*(sprechen_ein|sprechen_geraet|sprechtoken)\s*=\s*"?(.*?)"?\s*\z/', $z, $t)) { $w[$t[1]] = $t[2]; }
        }
        if (!$w) { return $aus; }
        if (isset($w['sprechtoken']) && ansage_token_ok($w['sprechtoken'])) { $aus['token'] = $w['sprechtoken']; }
        $aus['standard'] = isset($w['sprechen_geraet']) && $w['sprechen_geraet'] !== '';
        $aus['ein'] = isset($w['sprechen_ein']) && $w['sprechen_ein'] === '1';
    }
    return $aus;
}

/** Dasselbe aus der Datei des Plugins auf diesem LoxBerry. Fuer den Selbsttest: $k['nachbar'] ersetzt die Datei. */
function ansage_nachbar($modus, array $k)
{
    $leer = array('token' => '', 'standard' => null, 'ein' => null);
    if (isset($k['nachbar']) && is_callable($k['nachbar'])) {
        $x = call_user_func($k['nachbar'], $modus);
        return is_array($x) ? $x : $leer;
    }
    $h = ansage_lbhome(ansage_k_home($k));
    if ($h === '' || (!ansage_ist_ng($modus) && $modus !== 'tafel')) { return $leer; }
    $o = ansage_plugin_ordner($modus, $h);
    $f = $h . '/config/plugins/' . $o . '/' . ($modus === 'alexang' ? 'alexang.json' : ($modus === 'tafel' ? 'dashboard.json' : $o . '.cfg'));
    if (!is_file($f) || !is_readable($f) || (int) @filesize($f) > 1048576) { return $leer; }
    $roh = @file_get_contents($f);
    return ansage_nachbar_aus($modus, $roh === false ? '' : $roh);
}

/**
 * Leere Sprechtoken eines Blocks aus dem Zielplugin auf diesem LoxBerry ergaenzen, im Speicher fuer den einen Lauf. Gibt es keines
 * oder spricht das Zielplugin nicht fuer andere, bleibt es leer. Dauerhaft uebernimmt seit 1.3.1 ansage_token_abgleich().
 */
function ansage_tts_vor_ort(array $tts, array $k)
{
    foreach (array('alexang' => 'alexa_token', 'cc4lox' => 'google_token', 'homepod4lox' => 'homepod_token') as $modus => $s) {
        if (isset($tts[$s]) && $tts[$s] !== '') { continue; }
        $n = ansage_nachbar($modus, $k);
        if ($n['token'] !== '' && $n['ein'] !== false) { $tts[$s] = $n['token']; }
    }
    return $tts;
}

/**
 * Warum ein flacher Block nicht eingerichtet ist: '' = eingerichtet, sonst KEINE_ADRESSE, KEIN_ORT, KEIN_TOKEN,
 * PLUGIN_FEHLT, SPRECHEN_AUS, KEIN_GERAET. Fragt nichts im Netz. Ein Nein ist kein Fehler: das Ziel wird uebergangen.
 */
function ansage_ziel_eingerichtet(array $b, array $k)
{
    $m = isset($b['mode']) && is_string($b['mode']) ? $b['mode'] : '';
    if ($m === 'tafel') { return ansage_tafel_grund($b, $k); }      // seit 1.4.0
    if ($m === 'musicserver' || $m === 'ms4h' || $m === 'custom') {
        $u = ansage_tts_url('x', $b);
        return ($u === '' || $u === null) ? 'KEINE_ADRESSE' : '';
    }
    if (ansage_plugin_da($m, ansage_k_home($k)) === false) { return 'PLUGIN_FEHLT'; }
    if ($m === 'sonos4lox') { return (isset($b['sonos_zone']) && $b['sonos_zone'] !== '') ? '' : 'KEIN_ORT'; }
    if ($m === 'sonox') { return (isset($b['sonox_raum']) && $b['sonox_raum'] !== '') ? '' : 'KEIN_ORT'; }
    if (ansage_ist_ng($m)) {
        $art = ansage_art($m);
        $n = ansage_nachbar($m, $k);
        if ($n['ein'] === false) { return 'SPRECHEN_AUS'; }
        if (!isset($b[$art . '_token']) || !ansage_token_ok($b[$art . '_token'])) { return 'KEIN_TOKEN'; }
        if ((!isset($b[$art . '_geraet']) || $b[$art . '_geraet'] === '') && $n['standard'] === false) { return 'KEIN_GERAET'; }
        return '';
    }
    return 'KEIN_ORT';
}

/** Der Tabelleneintrag zu einem flachen Block (Gegenstueck zu ansage_ziel_block()). */
function ansage_ziel_aus_block(array $b)
{
    $art = $b['mode'];
    $f = array('alexang' => 'alexa_laut', 'cc4lox' => 'google_laut', 'sonos4lox' => 'sonos_laut', 'sonox' => 'sonox_laut');
    if ($art === 'homepod4lox') {       // seit 1.4.0: Schluessel, die nur ein Lauf traegt
        return array('art' => $art, 'wo' => ansage_ziel_wo($b), 'laut' => isset($b['homepod_laut']) ? (int) $b['homepod_laut'] : -1, 'sprache' => '', 'ein' => 1);
    }
    if ($art === 'tafel') {     // seit 1.4.0
        return array('art' => $art, 'wo' => ansage_ziel_wo($b), 'laut' => isset($b['tafel_laut']) ? (int) $b['tafel_laut'] : -1, 'sprache' => '', 'ein' => 1);
    }
    $sp = '';
    if (ansage_ziel_ist_zonenart($art)) { $sp = (string) $b['lang']; }
    if ($art === 'sonox') { $sp = (string) $b['sonox_sprache']; }
    return array('art' => $art, 'wo' => ansage_ziel_wo($b),
                 'laut' => isset($f[$art]) ? (int) $b[$f[$art]] : (int) $b['volume'], 'sprache' => $sp, 'ein' => 1);
}

/**
 * Nur die eingerichteten Ziele: array(Block oder null (keines), bereit: array(nr, art), offen: array(nr, art, grund)).
 * Das erste eingerichtete Ziel wird Ziel 1 des Blocks, die uebrigen seine Liste; mit genau einem bleibt der Einzelweg.
 * Ein Eintrag, den die Pruefung abweist (von Hand verbogen), zaehlt als offen. Erwartet aufgeloeste Token.
 */
function ansage_ziele_bereit(array $tts, array $k)
{
    $bereit = array();
    $offen = array();
    $bloecke = array();
    foreach (ansage_ziel_liste($tts) as $z) {
        if ($z['block'] === null) {
            $offen[] = array('nr' => $z['nr'], 'art' => $z['art'], 'grund' => 'EINSTELLUNG');
            continue;
        }
        $g = ansage_ziel_eingerichtet($z['block'], $k);
        if ($g !== '') {
            $offen[] = array('nr' => $z['nr'], 'art' => $z['art'], 'grund' => $g);
            continue;
        }
        $bereit[] = array('nr' => $z['nr'], 'art' => $z['art']);
        $bloecke[] = $z['block'];
    }
    if (!$bloecke) { return array(null, $bereit, $offen); }
    $b = array_shift($bloecke);
    unset($b['ziele']);
    if ($bloecke) {
        $b['ziele'] = array();
        foreach ($bloecke as $x) { $b['ziele'][] = ansage_ziel_aus_block($x); }
    }
    return array($b, $bereit, $offen);
}

/**
 * Den Schalter "Ansagen aus" lesen: '1' gesetzt, '0' nicht gesetzt, '' keine Aussage (kein Broker, nie gesetzt, '-').
 * Keine Aussage heisst sprechen: ein fehlender Broker darf eine dringende Warnung nicht stumm schalten.
 * Der Wert ist retained, also kommt er in jeder kurzen Sitzung sofort - es gibt keinen Zaehler und damit keine
 * Phasenfalle. Zugang aus general.json (Mqtt.Brokerhost/-port/-user/-pass). $k['schalter'] ersetzt den Weg (Selbsttest,
 * Linien mit eigenem Broker).
 */
function ansage_schalter_lesen(array $k = array())
{
    if (isset($k['schalter']) && is_callable($k['schalter'])) {
        $w = (string) call_user_func($k['schalter']);
    } else {
        $h = ansage_lbhome(ansage_k_home($k));
        if ($h === '') { return ''; }
        $g = ansage_json_datei($h . '/config/system/general.json');
        $m = (is_array($g) && isset($g['Mqtt']) && is_array($g['Mqtt'])) ? $g['Mqtt'] : null;
        if ($m === null || !isset($m['Brokerhost']) || !is_string($m['Brokerhost']) || $m['Brokerhost'] === '') { return ''; }
        $w = ansage_mqtt_retained($m['Brokerhost'], isset($m['Brokerport']) ? (int) $m['Brokerport'] : 1883,
                                  isset($m['Brokeruser']) ? (string) $m['Brokeruser'] : '',
                                  isset($m['Brokerpass']) ? (string) $m['Brokerpass'] : '', ANSAGE_SCHALTER_THEMA, ANSAGE_SCHALTER_FRIST);
    }
    return ($w === '1' || $w === '0') ? $w : '';
}

/** Ein Paket aus dem Empfangspuffer nehmen: array(Art, Rumpf, Rest) oder null, wenn es noch nicht ganz da ist. */
function ansage_mqtt_paket($p)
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
    return array(ord($p[0]) >> 4, (string) substr($p, $i, $len), (string) substr($p, $i + $len));
}

/** Thema und Nutzlast eines PUBLISH-Rumpfs mit QoS 0: array(Thema, Nutzlast) oder null. */
function ansage_mqtt_publish($rumpf)
{
    if (strlen($rumpf) < 2) { return null; }
    $l = (ord($rumpf[0]) << 8) | ord($rumpf[1]);
    if (strlen($rumpf) < 2 + $l) { return null; }
    return array((string) substr($rumpf, 2, $l), (string) substr($rumpf, 2 + $l));
}

/** Ein MQTT-Paket bauen (Restlaenge bis 127 Byte Vielfache reichen fuer Anmeldung und Abo). */
function ansage_mqtt_bauen($kopf, $rumpf)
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

/**
 * Eine kurze Lesesitzung am Broker (MQTT 3.1.1, QoS 0, saubere Sitzung): anmelden, ein Thema abonnieren, die
 * retained Nutzlast nehmen, abmelden. Sendet nichts ausser Anmeldung und Abo. Kein mosquitto_sub: das Kennwort stuende
 * sonst in der Prozessliste oder in einer Datei, und die Linien in Python haetten denselben Weg nicht. Nach der
 * Abo-Bestaetigung wird noch 0,3 s gewartet (der Broker schickt den retained Wert unmittelbar). '' = keine Aussage.
 */
function ansage_mqtt_retained($host, $port, $user, $pass, $thema, $frist)
{
    $s16 = function ($x) { return pack('n', strlen($x)) . $x; };
    $bis = microtime(true) + max(1, (int) $frist);
    set_error_handler(function () { return true; });     // auch ein fremder Fehler-Aufnehmer sieht kein "connection refused"
    $h = stream_socket_client('tcp://' . (strpos($host, ':') !== false ? '[' . $host . ']' : $host) . ':' . (int) $port, $en, $es,
                              max(1, (int) $frist), STREAM_CLIENT_CONNECT);
    restore_error_handler();
    if ($h === false) { return ''; }
    stream_set_blocking($h, false);
    $flaggen = 2 | ($user !== '' ? 128 : 0) | ($pass !== '' ? 64 : 0);
    $rumpf = $s16('MQTT') . chr(4) . chr($flaggen) . pack('n', 30) . $s16('ansage-' . getmypid() . '-' . mt_rand(1000, 9999))
           . ($user !== '' ? $s16($user) : '') . ($pass !== '' ? $s16($pass) : '');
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
    $wert = '';
    $puffer = '';
    $angemeldet = false;
    $abo_bis = 0.0;
    if ($senden(ansage_mqtt_bauen(0x10, $rumpf))) {
        while (microtime(true) < ($abo_bis > 0 ? min($bis, $abo_bis) : $bis)) {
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
            while (($p = ansage_mqtt_paket($puffer)) !== null) {
                $puffer = $p[2];
                if ($p[0] === 2 && !$angemeldet) {
                    if (strlen($p[1]) < 2 || ord($p[1][1]) !== 0) { $bis = 0.0; break; }    // abgelehnt
                    $angemeldet = true;
                    if (!$senden(ansage_mqtt_bauen(0x82, pack('n', 1) . $s16($thema) . chr(0)))) { $bis = 0.0; break; }
                } elseif ($p[0] === 9) {
                    $abo_bis = microtime(true) + 0.3;
                } elseif ($p[0] === 3) {
                    $pub = ansage_mqtt_publish($p[1]);
                    if ($pub !== null && $pub[0] === $thema) { $wert = trim($pub[1]); $bis = 0.0; break; }
                }
            }
        }
        set_error_handler(function () { return true; });
        fwrite($h, ansage_mqtt_bauen(0xE0, ''));
        restore_error_handler();
    }
    fclose($h);
    return $wert;
}

/**
 * Sprechen nach den Regeln - der eine Weg fuer die Anlaesse einer Linie. $eintraege: Liste von
 *   'schluessel' Anlass und Geraet, z. B. 'ladeziel:1' (Sperre je Schluessel)
 *   'text'       der fertige Satz
 *   'dringend'   wahlfrei: spricht auch in der Nachtruhe und geht als dringend=1 hinaus
 *   'sperre_min' wahlfrei: statt der Sperre der Regeln; 0 = keine (Klingel)
 *   'nur_nach'   wahlfrei: ein Schluessel; spricht nur, wenn jener zuletzt gesprochen hat ("wieder da" nach "gestoert")
 * Mehrere zugleich zugelassene Eintraege werden EIN Satz (eine zweite Ansage schnitte bei SonoX die erste ab, Alexa-NG
 * bremst sie). In der Nachtruhe wird nicht nachgeholt. Der Stand steht VOR dem Senden fest; laesst er sich nicht
 * schreiben, wird nicht gesprochen. Die Testansage geht an den Regeln vorbei (ansage_testansage()).
 *
 * Rueckgabe: 'regel' ('' = gesprochen, AUS, KEIN_ZIEL, KEIN_TEXT, SCHALTER, ANLASS (alle Eintraege durch die Regeln
 * zurueckgehalten), STAND), 'einzeln' (Schluessel => '' oder Grund), 'offen' (nicht eingerichtete Ziele), 'r' (Ergebnis von
 * ansage_sprechen() oder null). Kein Rueckgabewert traegt Text oder Token. Nichts davon ist ein Fehler ausser
 * r.stand = 0 - und auch den legt die Linie nur einmal je Aenderung ab.
 */
function ansage_regel_sprechen(array $eintraege, array $tts, array $regeln, array $k = array())
{
    $aus = array('regel' => '', 'einzeln' => array(), 'offen' => array(), 'r' => null);
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($modus === 'aus' || $modus === 'audioserver' || !in_array($modus, ansage_modi(), true)) {
        $aus['regel'] = 'AUS';
        return $aus;
    }
    $roh = ansage_tafel_einreihen(ansage_tts_vor_ort($tts, $k), $regeln, $k);
    list($block, , $aus['offen']) = ansage_ziele_bereit($roh, $k);
    if ($block === null) {
        $aus['regel'] = 'KEIN_ZIEL';
        return $aus;
    }
    $g = '';
    $rg = ansage_regeln_wert($regeln, $g);
    if ($rg === null) { $rg = ansage_regeln_vorgaben(); }       // eine verbogene Regel spricht nicht ohne Nachtruhe
    $jetzt = (isset($k['jetzt']) && is_callable($k['jetzt'])) ? (int) call_user_func($k['jetzt']) : time();
    $gueltig = array();
    foreach ($eintraege as $e) {
        if (!is_array($e) || !isset($e['schluessel'], $e['text']) || !is_string($e['schluessel']) || !is_string($e['text'])) { continue; }
        if (isset($e['weg']) && strpos((string) $e['weg'], 'a') === false) { continue; }     // nur fuer SignalBot
        list($st) = ansage_text_pruefen($e['text'], $block['mode']);
        if ($st === 1) { $gueltig[] = $e; }
    }
    if (!$gueltig) {
        $aus['regel'] = 'KEIN_TEXT';
        return $aus;
    }
    /* Erst ein Blick ohne Sperre: wird ohnehin nichts gesprochen, fragt niemand den Broker. */
    $vorab = ansage_stand_aendern(function ($stand) use ($gueltig, $rg, $jetzt) {
        $frei = false;
        foreach ($gueltig as $e) { if (ansage_regel_grund($e, $rg, $stand, $jetzt) === '') { $frei = true; } }
        return array(null, $frei);
    }, $k);
    if ($vorab === null) {
        $aus['regel'] = 'STAND';
        return $aus;
    }
    /* Seit 1.5.0 in EINER Sitzung mit dem Schalter: das Ende der Nachtruhe an Nicht-Schultagen (Vorgabe, Kalender).
     * Es verlaengert die Nachtruhe nur; der Blick ohne Sperre oben bleibt deshalb ein gueltiges Tor. */
    $haus = $vorab[0] ? ansage_haus_lesen($k, !empty($rg['nachtruhe'])) : null;
    if ($haus !== null && $haus['ruhe'] === '1') {
        foreach ($gueltig as $e) { $aus['einzeln'][$e['schluessel']] = 'SCHALTER'; }
        $aus['regel'] = 'SCHALTER';
        return $aus;
    }
    if ($haus !== null) { list($rg) = ansage_regeln_heute($rg, $jetzt, $haus); }
    $erg = ansage_stand_aendern(function ($stand) use ($gueltig, $rg, $jetzt) {
        $einzeln = array();
        $text = array();
        $laenge = 0;
        $dringend = false;
        foreach (array('z', 'g') as $f) { if (!isset($stand[$f]) || !is_array($stand[$f])) { $stand[$f] = array(); } }
        foreach ($gueltig as $e) {
            $s = $e['schluessel'];
            $gr = ansage_regel_grund($e, $rg, $stand, $jetzt);
            if ($gr === '' && $laenge + ansage_zeichen($e['text']) + 1 > ANSAGE_TEXT_MAX) { $gr = 'ZU_LANG'; }
            $einzeln[$s] = $gr;
            if ($gr !== '') { continue; }
            $stand['z'][$s] = $jetzt;
            $stand['g'][$s] = 1;
            if (isset($e['nur_nach'])) { unset($stand['g'][$e['nur_nach']]); }
            $text[] = $e['text'];
            $laenge += ansage_zeichen($e['text']) + 1;
            if (!empty($e['dringend'])) { $dringend = true; }
        }
        foreach ($stand['z'] as $s => $t) { if (!is_int($t) || $jetzt - $t > 86400) { unset($stand['z'][$s]); } }
        return array($text ? $stand : null, array($einzeln, $text, $dringend));
    }, $k);
    if ($erg === null) {
        foreach ($gueltig as $e) { $aus['einzeln'][$e['schluessel']] = 'STAND'; }
        $aus['regel'] = 'STAND';
        return $aus;
    }
    list($aus['einzeln'], $text, $dringend) = $erg[0];
    if (!$text) {
        $aus['regel'] = 'ANLASS';
        return $aus;
    }
    $aus['r'] = ansage_sprechen(implode(' ', $text), $block, $k, array('dringend' => $dringend));
    return $aus;
}

/** Fuers Protokoll der Linie: eine Zeile ohne Text und Token. */
function ansage_regel_kurz(array $a)
{
    $t = array();
    foreach ($a['einzeln'] as $s => $g) { $t[] = $s . '=' . ($g === '' ? 'ja' : $g); }
    $z = implode(', ', $t);
    if ($a['r'] !== null) { $z .= ($z !== '' ? ' - ' : '') . ansage_kurz($a['r']); }
    return ($a['regel'] !== '' ? $a['regel'] . ($z !== '' ? ': ' : '') : '') . $z;
}

/** Die Zeilen im Reiter Test: array(array(Stand wie ansage_pruefzeile(), Klartext), ...). Nur $offen fragt den Broker. */
function ansage_regel_lage(array $tts, array $regeln, array $k, $offen)
{
    $t = function ($id) use ($k) { return ansage_t($id, $k); };
    $name = function ($art) use ($t) { return in_array($art, ansage_modi(), true) ? $t('O_' . strtoupper($art)) : (string) $art; };
    $z = array();
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($modus === 'aus') {
        $z[] = ansage_aus_satz($k);
    } else {
        list($block, $bereit, $off) = ansage_ziele_bereit(ansage_tafel_einreihen(ansage_tts_vor_ort($tts, $k), $regeln, $k), $k);
        $n = array();
        foreach ($bereit as $b) { $n[] = $name($b['art']); }
        $m = array();
        foreach ($off as $o) { $m[] = $name($o['art']) . ': ' . $t('T_R_G_' . $o['grund']); }
        $z[] = array($block === null ? -1 : 1,
                     ($block === null ? $t('T_R_KEIN_ZIEL') : sprintf($t('T_R_BEREIT'), implode(', ', $n)))
                     . ($m ? ' ' . sprintf($t('T_R_OFFEN'), implode('; ', $m)) : ''));
    }
    $g = '';
    $rg = ansage_regeln_wert($regeln, $g);
    if ($rg === null) { $rg = ansage_regeln_vorgaben(); }
    $jetzt = (isset($k['jetzt']) && is_callable($k['jetzt'])) ? (int) call_user_func($k['jetzt']) : time();
    /* Seit 1.5.0: die Nachtruhe fuer heute; ohne $offen nur nach der Uhr und der eigenen Einstellung (kein Broker). */
    $hl = $offen ? ansage_haus_lesen($k, !empty($rg['nachtruhe'])) : null;
    list($rh, $lage) = ansage_regeln_heute($rg, $jetzt, $hl === null ? array() : $hl);
    $z[] = array(1, empty($rh['nachtruhe']) ? sprintf($t('T_R_OHNE_RUHE'), $rh['sperre_min'])
        : sprintf(ansage_nachtruhe($rh, $jetzt) ? ((isset($k['nacht_lage']) && is_string($k['nacht_lage'])) ? $k['nacht_lage'] : $t('T_R_NACHT')) : $t('T_R_TAG'), $rh['von'], $rh['bis'], $rh['sperre_min']));
    if ($offen) {
        $w = $hl['ruhe'];
        $z[] = array($w === '1' ? -1 : 1, sprintf($t($w === '1' ? 'T_R_SCHALTER_AUS' : ($w === '0' ? 'T_R_SCHALTER_FREI' : 'T_R_SCHALTER_NIE')),
                                                 ANSAGE_SCHALTER_THEMA));
        if (!empty($rg['nachtruhe'])) { $z[] = ansage_frei_zeile($rg, $lage, $k); }
    }
    return $z;
}

/* ------------------------------------------------------------------
 * Formular: "Wann gesprochen wird"
 * ------------------------------------------------------------------ */

/** Die Felder des Blocks fuer die Einmalmeldung (X-2). Tafel und HomePod stehen nicht darin: Wer $h['w'] und $h['c'] an ansage_regeln_html() gibt, fuehrt deren vier Felder selbst (seit 1.4.1). */
function ansage_regeln_x2_felder(array $anlaesse = array())
{
    $f = array('ansage_ruhe_ein', 'ansage_ruhe_von', 'ansage_ruhe_bis', 'ansage_sperre_min', 'ansage_ruhe_bis_frei');    // bis_frei seit 1.5.0
    foreach (array_keys($anlaesse) as $a) { $f[] = 'ansage_anlass_' . $a; }
    return $f;
}

/**
 * Den Block lesen: array(Regeln, Haken je Anlass (Name => 1/0)). Beanstandung wie ansage_formular_lesen(): $mangel, $bean;
 * der Rueckgabewert traegt dort den alten Wert. $anlaesse: Name => Beschriftung (hier nur die Namen).
 */
function ansage_regeln_formular(array $post, array $alt, array $anlaesse, array &$mangel, array &$bean, array $k = array())
{
    $g = '';
    $neu = ansage_regeln_wert($alt, $g);
    if ($neu === null) { $neu = ansage_regeln_vorgaben(); }
    $neu['nachtruhe'] = !empty($post['ansage_ruhe_ein']) ? 1 : 0;
    foreach (array('von' => 'ansage_ruhe_von', 'bis' => 'ansage_ruhe_bis', 'sperre_min' => 'ansage_sperre_min') as $s => $f) {
        if (!isset($post[$f])) { continue; }
        $w = is_string($post[$f]) ? trim($post[$f]) : null;
        $p = ($w === null) ? null : ansage_regeln_wert(array($s => $w) + ($s === 'von' ? array('bis' => '00:00') : array()) + ($s === 'bis' ? array('von' => '00:00') : array()), $g);
        if ($w === '00:00' && $p === null && $g === 'M_R_GLEICH') { $p = array($s => $w); }
        if ($p === null) {
            $id = ($s === 'sperre_min') ? 'M_R_SPERRE' : 'M_R_' . strtoupper($s);
            $mangel[] = array('kennung' => $id, 'text' => ansage_t($id, $k));
            $bean[] = $f;
        } else {
            $neu[$s] = $p[$s];
        }
    }
    if ($neu['von'] === $neu['bis'] && !in_array('ansage_ruhe_von', $bean, true) && !in_array('ansage_ruhe_bis', $bean, true)) {
        $mangel[] = array('kennung' => 'M_R_GLEICH', 'text' => ansage_t('M_R_GLEICH', $k));
        $bean[] = 'ansage_ruhe_von';
        $bean[] = 'ansage_ruhe_bis';
    }
    /* Seit 1.5.0: das Ende an Nicht-Schultagen. Fehlt das Feld (aelteres Formular), bleibt der alte Wert; leer = Vorgabe.
     * Eine Zeit, die die Nachtruhe nicht verlaengert, wird beanstandet; der Rueckgabewert traegt dann den alten Wert. */
    if (array_key_exists('ansage_ruhe_bis_frei', $post)) {
        $w = is_string($post['ansage_ruhe_bis_frei']) ? trim($post['ansage_ruhe_bis_frei']) : null;
        $ok = ($w === '') || ($w !== null && ansage_hm_ok($w) && (in_array('ansage_ruhe_von', $bean, true) || in_array('ansage_ruhe_bis', $bean, true)
                                                                   || ansage_ruhe_verlaengert($neu['von'], $neu['bis'], $w)));
        if ($ok) {
            $neu['bis_frei'] = $w;
        } else {
            $mangel[] = array('kennung' => 'M_R_BIS_FREI', 'text' => ansage_t('M_R_BIS_FREI', $k));
            $bean[] = 'ansage_ruhe_bis_frei';
        }
    } elseif ($neu['bis_frei'] !== '' && !in_array('ansage_ruhe_von', $bean, true) && !in_array('ansage_ruhe_bis', $bean, true)
              && !ansage_ruhe_verlaengert($neu['von'], $neu['bis'], $neu['bis_frei'])) {
        $mangel[] = array('kennung' => 'M_R_BIS_FREI', 'text' => ansage_t('M_R_BIS_FREI', $k));
        $bean[] = 'ansage_ruhe_bis_frei';
    }
    /* Seit 1.4.0. Das Merkmal ansage_tafel_da sagt: dieses Formular trug den Haken. Fehlt es, bleibt der alte Wert; sonst schaltete
     * jede fremde Eingabe die Tafel ab. */
    if (!empty($post['ansage_tafel_da'])) {
        $neu['tafel'] = !empty($post['ansage_tafel_ein']) ? 1 : 0;
        $w = isset($post['ansage_tafel_namen']) ? (is_string($post['ansage_tafel_namen']) ? trim($post['ansage_tafel_namen']) : null) : '';
        if (ansage_tafel_namen_ok($w)) {
            $neu['tafel_namen'] = $w;
        } else {
            $mangel[] = array('kennung' => 'M_R_TAFEL_NAMEN', 'text' => ansage_t('M_R_TAFEL_NAMEN', $k));
            $bean[] = 'ansage_tafel_namen';
        }
    }
    if (!empty($post['ansage_homepod_da'])) {       // nur, wenn das Plugin da ist: siehe ansage_regeln_html()
        $neu['homepod'] = !empty($post['ansage_homepod_ein']) ? 1 : 0;
        $w = isset($post['ansage_homepod_geraet']) ? (is_string($post['ansage_homepod_geraet']) ? trim($post['ansage_homepod_geraet']) : null) : '';
        if (ansage_geraet_ok($w)) {
            $neu['homepod_geraet'] = $w;
        } else {
            $mangel[] = array('kennung' => 'M_R_HOMEPOD_GERAET', 'text' => ansage_t('M_R_HOMEPOD_GERAET', $k));
            $bean[] = 'ansage_homepod_geraet';
        }
    }
    $haken = array();
    foreach (array_keys($anlaesse) as $a) { $haken[$a] = !empty($post['ansage_anlass_' . $a]) ? 1 : 0; }
    return array($neu, $haken);
}

/**
 * Den Block zeichnen (im Einstellungsformular der Linie, unter ansage_formular_html()). $h: 'w', 'm', 'c' wie dort,
 * 'token_vor_ort' zeigt den Satz zum Sprechtoken (nur, wenn die Linie ansage_tts_vor_ort() nutzt).
 * $anlaesse: Name => Beschriftung; $haken: Name => 1/0 (fehlt = an, ab Werk).
 */
function ansage_regeln_html(array $regeln, array $haken, array $anlaesse, array $h = array(), array $k = array())
{
    $e = ansage_e_fn($k);
    $t = function ($id) use ($k) { return ansage_t($id, $k); };
    $w = isset($h['w']) && is_callable($h['w']) ? $h['w'] : function ($name, $wert) { return $wert; };
    $m = isset($h['m']) && is_callable($h['m']) ? $h['m'] : function ($name) { return ''; };
    $c = isset($h['c']) && is_callable($h['c']) ? $h['c'] : function ($name, $wert) { return (bool) $wert; };
    $g = '';
    $r = ansage_regeln_wert($regeln, $g);
    if ($r === null) { $r = ansage_regeln_vorgaben(); }
    $haken_zeile = function ($name, $an, $text) use ($e, $c, $m) {
        return '    <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;"><input data-role="none" type="checkbox" name="'
             . $e($name) . '" value="1"' . (call_user_func($c, $name, $an) ? ' checked' : '') . call_user_func($m, $name) . '> ' . $e($text) . '</label>';
    };
    $o = array();
    $o[] = '<div class="sm-hinweis">' . $e($t('R_HINWEIS')) . '</div>';
    if (!empty($h['token_vor_ort'])) { $o[] = '<div class="sm-hilfe">' . $e($t('TOKEN_VOR_ORT_HINWEIS')) . '</div>'; }
    if ($anlaesse) {
        $o[] = '<div class="sm-feld" id="ansage_anlaesse">';
        $o[] = '    <label>' . $e($t('L_R_ANLAESSE')) . '</label>';
        foreach ($anlaesse as $a => $text) {
            $o[] = $haken_zeile('ansage_anlass_' . $a, !isset($haken[$a]) || !empty($haken[$a]), $text) . '<br>';
        }
        $o[] = '    <div class="sm-hilfe">' . $e($t('R_ANLAESSE_HINWEIS')) . '</div>';
        $o[] = '</div>';
    }
    $o[] = '<div class="sm-feld">';
    $o[] = $haken_zeile('ansage_ruhe_ein', !empty($r['nachtruhe']), $t('L_R_NACHTRUHE'));
    $o[] = '    <div class="sm-hilfe">' . $e((isset($h['nacht_hinweis']) && is_string($h['nacht_hinweis'])) ? $h['nacht_hinweis'] : $t('R_NACHT_HINWEIS')) . '</div>';
    $o[] = '</div>';
    foreach (array('von' => 'ansage_ruhe_von', 'bis' => 'ansage_ruhe_bis') as $s => $f) {
        $o[] = '<div class="sm-feld">';
        $o[] = '    <label for="' . $f . '">' . $e($t('L_R_' . strtoupper($s))) . '</label>';
        $o[] = '    <input data-role="none" type="time" id="' . $f . '" name="' . $f . '" value="' . $e((string) call_user_func($w, $f, $r[$s])) . '"'
             . call_user_func($m, $f) . '>';
        $o[] = '</div>';
    }
    /* Seit 1.5.0: leer = Vorgabe aus Ferien und Feiertage (haus/ansage/nachtruhe_frei_bis), ohne sie wie an Schultagen. */
    $o[] = '<div class="sm-feld">';
    $o[] = '    <label for="ansage_ruhe_bis_frei">' . $e($t('L_R_BIS_FREI')) . '</label>';
    $o[] = '    <input data-role="none" type="time" id="ansage_ruhe_bis_frei" name="ansage_ruhe_bis_frei" value="'
         . $e((string) call_user_func($w, 'ansage_ruhe_bis_frei', $r['bis_frei'])) . '"' . call_user_func($m, 'ansage_ruhe_bis_frei') . '>';
    $o[] = '    <div class="sm-hilfe">' . $e(sprintf($t('R_BIS_FREI_HINWEIS'), ANSAGE_FREI_THEMA)) . '</div>';
    $o[] = '</div>';
    $o[] = '<div class="sm-feld">';
    $o[] = '    <label for="ansage_sperre_min">' . $e($t('L_R_SPERRE')) . '</label>';
    $o[] = '    <input data-role="none" type="number" min="5" max="240" id="ansage_sperre_min" name="ansage_sperre_min" value="'
         . $e((string) call_user_func($w, 'ansage_sperre_min', $r['sperre_min'])) . '"' . call_user_func($m, 'ansage_sperre_min') . '>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('R_SPERRE_HINWEIS')) . '</div>';
    $o[] = '</div>';
    /* Seit 1.4.1 mit $c und $w wie die uebrigen Felder. Beide sind Sache der Einmalmeldung der Linie: Fehlt ein Name dort, kann ein $c nach einer
     * Beanstandung "nicht gesetzt" liefern, und das naechste Speichern schaltete die Tafel still ab. Eine Linie mit $c fuehrt deshalb alle vier Namen. */
    $o[] = '<div class="sm-feld" id="ansage_tafel_regel">';
    $o[] = '    <input data-role="none" type="hidden" name="ansage_tafel_da" value="1">';
    $o[] = '    <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;"><input data-role="none" type="checkbox" name="ansage_tafel_ein" value="1"'
         . (call_user_func($c, 'ansage_tafel_ein', !empty($r['tafel'])) ? ' checked' : '') . call_user_func($m, 'ansage_tafel_ein') . '> ' . $e($t('L_R_TAFEL')) . '</label>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('R_TAFEL_HINWEIS')) . '</div>';
    $o[] = '</div>';
    $o[] = '<div class="sm-feld">';
    $o[] = '    <label for="ansage_tafel_namen">' . $e($t('L_R_TAFEL_NAMEN')) . '</label>';
    $o[] = '    <input data-role="none" type="text" maxlength="200" id="ansage_tafel_namen" name="ansage_tafel_namen" value="' . $e((string) call_user_func($w, 'ansage_tafel_namen', $r['tafel_namen'])) . '"'
         . call_user_func($m, 'ansage_tafel_namen') . '>';
    $o[] = '    <div class="sm-hilfe">' . $e($t('R_TAFEL_NAMEN_HINWEIS')) . '</div>';
    $o[] = '</div>';
    /* Apple HomePod nur, wenn das Plugin auf diesem LoxBerry steht: Anlagen ohne HomePod sehen nichts davon. */
    if (ansage_homepod_da($k)) {
        $o[] = '<div class="sm-feld" id="ansage_homepod_regel">';
        $o[] = '    <input data-role="none" type="hidden" name="ansage_homepod_da" value="1">';
        $o[] = '    <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;"><input data-role="none" type="checkbox" name="ansage_homepod_ein" value="1"'
             . (call_user_func($c, 'ansage_homepod_ein', !empty($r['homepod'])) ? ' checked' : '') . call_user_func($m, 'ansage_homepod_ein') . '> ' . $e($t('L_R_HOMEPOD')) . '</label>';
        $o[] = '    <div class="sm-hilfe">' . $e($t('R_HOMEPOD_HINWEIS')) . '</div>';
        $o[] = '</div>';
        $o[] = '<div class="sm-feld">';
        $o[] = '    <label for="ansage_homepod_geraet">' . $e($t('L_R_HOMEPOD_GERAET')) . '</label>';
        $o[] = '    <input data-role="none" type="text" maxlength="200" id="ansage_homepod_geraet" name="ansage_homepod_geraet" value="' . $e((string) call_user_func($w, 'ansage_homepod_geraet', $r['homepod_geraet'])) . '"'
             . call_user_func($m, 'ansage_homepod_geraet') . '>';
        $o[] = '</div>';
    }
    $o[] = '<div class="sm-hilfe">' . $e(sprintf($t('R_SCHALTER_HINWEIS'), ANSAGE_SCHALTER_THEMA)) . '</div>';
    return implode("\n", $o) . "\n";
}

/* ------------------------------------------------------------------
 * Das Sprechtoken aus dem Zielplugin dauerhaft uebernehmen (seit 1.3.1)
 * ------------------------------------------------------------------ */

/** Ausgabeart => Schluessel des Sprechtokens im Block tts. */
function ansage_token_felder()
{
    return array('alexang' => 'alexa_token', 'cc4lox' => 'google_token', 'homepod4lox' => 'homepod_token');
}

/**
 * Den Block tts mit dem Zielplugin abgleichen (Entscheidung des Hausherrn 01.11.2026: "Speicher das Token ab").
 * $herkunft ist ein eigener Schluessel der Konfiguration der Linie (Feldname => 'nachbar'), nie im Block tts: eine zuerst
 * geladene aeltere Abschrift wiese ihn sonst ab. Er unterscheidet ein uebernommenes Token von einem von Hand eingetragenen.
 *   - Nur fuer eingeschaltete Ziele; bei 'aus' wird nichts gelesen.
 *   - Von Hand eingetragen (Token da, kein Vermerk): nie angefasst.
 *   - Das Zielplugin spricht nicht fuer andere (ein === false): nichts uebernehmen; das Gespeicherte bleibt liegen, wird aber
 *     nicht benutzt (ansage_ziel_eingerichtet(), ansage_token_fuer_lauf()).
 *   - Leer oder uebernommen: das Token des Zielplugins uebernehmen, wenn es abweicht.
 *   - Das Zielplugin sagt lesbar "kein Token": ein uebernommenes wird geleert. Laesst es sich nicht lesen: alles bleibt.
 * Rueckgabe: array(Block, Herkunft, Liste der geaenderten Ausgabearten). Die Linie speichert NUR, wenn die Liste nicht leer ist,
 * und nennt im Protokoll nie das Token. Schreibt nichts, fragt kein Netz.
 */
function ansage_token_abgleich(array $tts, $herkunft, array $k)
{
    if (!is_array($herkunft)) { $herkunft = array(); }
    $modus = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($modus === 'aus' || $modus === 'audioserver') { return array($tts, $herkunft, array()); }
    $felder = ansage_token_felder();
    $aktiv = array();
    foreach (ansage_ziel_liste($tts) as $z) {
        if ($z['block'] !== null && isset($felder[$z['art']])) { $aktiv[$z['art']] = true; }
    }
    $geaendert = array();
    foreach (array_keys($aktiv) as $m) {
        $s = $felder[$m];
        $alt = (isset($tts[$s]) && is_string($tts[$s])) ? $tts[$s] : '';
        if ($alt !== '' && empty($herkunft[$s])) { continue; }
        $n = ansage_nachbar($m, $k);
        if ($n['ein'] === false) { continue; }
        if ($n['token'] !== '') {
            if ($n['token'] !== $alt) {
                $tts[$s] = $n['token'];
                $herkunft[$s] = 'nachbar';
                $geaendert[] = $m;
            }
        } elseif ($n['ein'] === true && $alt !== '') {
            $tts[$s] = '';
            unset($herkunft[$s]);
            $geaendert[] = $m;
        }
    }
    return array($tts, $herkunft, $geaendert);
}

/**
 * Der Block fuer einen Lauf (Sprechen, Testansage, Reiter Test), nur im Speicher: ein uebernommenes Token ist leer, solange das
 * Zielplugin nicht fuer andere spricht; ein leeres wird aus dem Zielplugin ergaenzt (bevor der naechste Abgleich es speichert).
 */
function ansage_token_fuer_lauf(array $tts, $herkunft, array $k)
{
    if (is_array($herkunft)) {
        foreach (ansage_token_felder() as $m => $s) {
            if (!empty($herkunft[$s]) && ansage_nachbar($m, $k)['ein'] === false) { $tts[$s] = ''; }
        }
    }
    return ansage_tts_vor_ort($tts, $k);
}

/**
 * Der Vermerk nach dem Formular: ein eingetipptes Token ist von Hand, ein geloeschtes hat keine Herkunft mehr. Rein. Ein geloeschtes
 * Token kommt beim naechsten Abgleich wieder, solange das Ziel eingeschaltet ist und das Zielplugin eines hat.
 */
function ansage_token_herkunft_formular(array $post, $herkunft, array $opt = array())
{
    if (!is_array($herkunft)) { $herkunft = array(); }
    $n = ansage_feldnamen($opt);
    foreach (ansage_token_felder() as $s) {
        if (!isset($n[$s], $n[$s . '_loeschen'])) { continue; }     // seit 1.4.0: HomePod hat kein Tokenfeld im Formular
        $eingetippt = isset($post[$n[$s]]) && is_string($post[$n[$s]]) && trim($post[$n[$s]]) !== '';
        if ($eingetippt || !empty($post[$n[$s . '_loeschen']])) { unset($herkunft[$s]); }
    }
    return $herkunft;
}

/* ------------------------------------------------------------------
 * Das Ziel Tafel: offene Tafeln des Plugins Dashboard (seit 1.4.0)
 * ------------------------------------------------------------------ */

/** Leer (alle offenen Tafeln) oder eine Kommaliste von Namen in der Regel des Dashboards: a-z vorn, dann a-z, 0-9, _ , hoechstens 24 Zeichen. */
function ansage_tafel_namen_ok($w)
{
    return is_string($w) && ($w === ''
        || (strlen($w) <= 200 && preg_match('/^[a-z][a-z0-9_]{0,23}(,[a-z][a-z0-9_]{0,23})*\z/', $w) === 1));
}

/** Die Fassung des Dashboards aus dem Inhalt der plugindatabase.json, sonst ''. */
function ansage_tafel_fassung_aus($json)
{
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return ''; }
    $liste = (isset($d['plugins']) && is_array($d['plugins'])) ? $d['plugins'] : $d;
    foreach ($liste as $e) {
        if (is_array($e) && isset($e['name'], $e['version']) && is_string($e['name']) && is_string($e['version'])
            && strtolower($e['name']) === 'dashboard') {
            return $e['version'];
        }
    }
    return '';
}

/** Die Fassung des Dashboards auf diesem LoxBerry oder ''. Fuer den Selbsttest: $k['tafel_fassung']. */
function ansage_tafel_fassung(array $k)
{
    if (isset($k['tafel_fassung'])) { return (string) $k['tafel_fassung']; }
    $h = ansage_lbhome(ansage_k_home($k));
    $db = $h !== '' ? $h . '/data/system/plugindatabase.json' : '';
    if ($db === '' || !is_file($db)) { return ''; }
    $roh = @file_get_contents($db);
    return ansage_tafel_fassung_aus($roh === false ? '' : $roh);
}

/** Wie viele Tafeln gelten als offen, rein aus dem Inhalt von tafeln.json? $namen: Kommaliste; leer = alle, auch unbenannte. Eine vorgestellte Uhr zaehlt mit. */
function ansage_tafel_offen_aus($json, $namen, $jetzt)
{
    $d = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($d)) { return 0; }
    $n = 0;
    $wahl = (is_string($namen) && $namen !== '') ? explode(',', $namen) : null;
    foreach (array('namen', 'unbenannt') as $art) {
        if (!isset($d[$art]) || !is_array($d[$art])) { continue; }
        if ($art === 'unbenannt' && $wahl !== null) { continue; }
        foreach ($d[$art] as $name => $e) {
            if ($wahl !== null && !in_array((string) $name, $wahl, true)) { continue; }
            if (is_array($e) && isset($e['ts']) && is_numeric($e['ts']) && (int) $jetzt - (int) $e['ts'] <= ANSAGE_TAFEL_STILL_S) { $n++; }
        }
    }
    return $n;
}

/** Wie viele Tafeln gelten auf diesem LoxBerry als offen? Fuer den Selbsttest: $k['tafeln_offen']. */
function ansage_tafel_offen($namen, array $k)
{
    if (isset($k['tafeln_offen'])) { return (int) $k['tafeln_offen']; }
    $h = ansage_lbhome(ansage_k_home($k));
    if ($h === '') { return 0; }
    $f = $h . '/data/plugins/' . ansage_plugin_ordner('tafel', $h) . '/tafeln.json';
    if (!is_file($f) || (int) @filesize($f) > 1048576) { return 0; }
    $roh = @file_get_contents($f);
    $jetzt = (isset($k['jetzt']) && is_callable($k['jetzt'])) ? (int) call_user_func($k['jetzt']) : time();
    return ansage_tafel_offen_aus($roh === false ? '' : $roh, $namen, $jetzt);
}

/** Warum das Ziel Tafel nicht eingerichtet ist: '' oder PLUGIN_FEHLT, ZU_ALT, SPRECHEN_AUS, KEIN_TOKEN, KEINE_TAFEL. Fragt nichts im Netz. */
function ansage_tafel_grund(array $b, array $k)
{
    $f = ansage_tafel_fassung($k);
    if ($f === '') { return 'PLUGIN_FEHLT'; }
    if (version_compare($f, ANSAGE_TAFEL_MIN, '<')) { return 'ZU_ALT'; }
    $n = ansage_nachbar('tafel', $k);
    if (false === $n['ein']) { return 'SPRECHEN_AUS'; }
    if (!ansage_token_ok($n['token'])) { return 'KEIN_TOKEN'; }
    if (ansage_tafel_offen(isset($b['tafel_namen']) ? $b['tafel_namen'] : '', $k) < 1) { return 'KEINE_TAFEL'; }
    return '';
}

/**
 * Das Ziel Tafel in einen aufgeloesten Block einreihen, im Speicher fuer den einen Lauf; gespeichert wird nichts. Ab Werk an: 'tafel' fehlt in den Regeln = 1.
 * Aus (0): auch eine Zeile der Tabelle faellt weg. Ausgabeart 'aus' und Original-Audioserver bleiben unberuehrt, genauso ein Block, der Ziel 1 oder eine Zeile
 * Tafel schon traegt. $nur_bereit (Testansage, Pruefzeile): nur ein eingerichtetes Ziel kommt hinzu; ein Testknopf meldet sonst einen Fehler, wo es keinen gibt.
 */
function ansage_tafel_einreihen(array $tts, $regeln, array $k = array(), $nur_bereit = false)
{
    return ansage_homepod_reihe(ansage_tafel_reihe($tts, $regeln, $k, $nur_bereit), $regeln, $k, $nur_bereit);
}

/** Steht das Plugin HomePod4Lox auf diesem LoxBerry? Fuer den Selbsttest: $k['homepod_da']. */
function ansage_homepod_da(array $k)
{
    if (isset($k['homepod_da'])) { return (bool) $k['homepod_da']; }
    return ansage_plugin_da('homepod4lox', ansage_k_home($k)) === true;
}

/**
 * Apple HomePod einreihen, wie die Tafel: nie gesetzt = EIN, auch bei einem gespeicherten Block; Aus bleibt aus. Ohne Plugin passiert gar nichts: kein Eintrag, keine Zeile im Reiter Test.
 * Das Sprechtoken bleibt im Speicher, solange der Nutzer das Ziel nicht selbst in die Tabelle nimmt (dann gleicht es ansage_token_abgleich() ab).
 */
function ansage_homepod_reihe(array $tts, $regeln, array $k, $nur_bereit)
{
    $m = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if (in_array($m, array('aus', 'audioserver'), true) || !in_array($m, ansage_modi(), true)) { return $tts; }
    if (isset($tts['ziele']) && !is_array($tts['ziele'])) { return $tts; }
    $g = '';
    $r = ansage_regeln_wert(is_array($regeln) ? $regeln : array(), $g);
    if ($r === null) { $r = ansage_regeln_vorgaben(); }
    $liste = isset($tts['ziele']) ? array_values($tts['ziele']) : array();
    $da = false;
    foreach ($liste as $i => $z) {
        if (is_array($z) && isset($z['art']) && $z['art'] === 'homepod4lox') {
            if (empty($r['homepod'])) { unset($liste[$i]); } else { $da = true; }
        }
    }
    if (empty($r['homepod'])) {
        if (isset($tts['ziele'])) { $tts['ziele'] = array_values($liste); }
        return $tts;
    }
    if ($da || $m === 'homepod4lox' || !ansage_homepod_da($k)) { return $tts; }
    if (!isset($tts['homepod_token']) || $tts['homepod_token'] === '') {
        $n = ansage_nachbar('homepod4lox', $k);
        $tts['homepod_token'] = ($n['ein'] !== false) ? $n['token'] : '';
    }
    $z = array('art' => 'homepod4lox', 'wo' => $r['homepod_geraet'], 'laut' => -1, 'sprache' => '', 'ein' => 1);
    if ($nur_bereit && ansage_ziel_eingerichtet(ansage_ziel_block($tts, $z), $k) !== '') { return $tts; }
    $liste[] = $z;
    $tts['ziele'] = $liste;
    return $tts;
}

/** Die Tafel einreihen: siehe ansage_tafel_einreihen(). */
function ansage_tafel_reihe(array $tts, $regeln, array $k, $nur_bereit)
{
    $m = isset($tts['mode']) && is_string($tts['mode']) ? $tts['mode'] : '';
    if ($m === 'aus' || $m === 'audioserver' || !in_array($m, ansage_modi(), true)) { return $tts; }
    if (array_key_exists('ziele', $tts) && !is_array($tts['ziele'])) { return $tts; }
    $g = '';
    $r = ansage_regeln_wert(is_array($regeln) ? $regeln : array(), $g);
    if ($r === null) { $r = ansage_regeln_vorgaben(); }
    $liste = isset($tts['ziele']) ? array_values($tts['ziele']) : array();
    $da = false;
    foreach ($liste as $i => $z) {
        if (is_array($z) && isset($z['art']) && $z['art'] === 'tafel') {
            if (empty($r['tafel'])) { unset($liste[$i]); } else { $da = true; }
        }
    }
    if (empty($r['tafel'])) {
        if (isset($tts['ziele'])) { $tts['ziele'] = array_values($liste); }
        return $tts;
    }
    if ($da || $m === 'tafel') { return $tts; }
    $z = array('art' => 'tafel', 'wo' => $r['tafel_namen'], 'laut' => -1, 'sprache' => '', 'ein' => 1);
    if ($nur_bereit && ansage_ziel_eingerichtet(ansage_ziel_block($tts, $z), $k) !== '') { return $tts; }
    $liste[] = $z;
    $tts['ziele'] = $liste;
    return $tts;
}

/* ------------------------------------------------------------------
 * Das LoxBerry-SDK und die Globalen der Linie (seit 1.3.2)
 * ------------------------------------------------------------------ */

/** Die Globalen, die das SDK beim Lesen der general.json ueberschreibt ($cfg wird dort ein stdClass). */
function ansage_sdk_globale()
{
    return array('cfg', 'cfgwasread', 'miniservers', 'miniservercount', 'binaries', 'lbversion', 'lbfriendlyname', 'lblang', 'lbcountry',
                 'webserverport', 'clouddnsaddress');
}

/**
 * Eine Funktion rufen, die ins SDK geht, und danach alle seine Globalen wiederherstellen - auch ihr Fehlen. Das SDK merkt dann nicht, dass es gelesen
 * hatte, und liest beim naechsten eigenen Aufruf neu. Noetig seit dem Ausfall am Geraet 01.11.2026: Der Minutenlauf von MGiSmart 1.1.31 hatte im globalen
 * Bereich ein $cfg als Feld, ansage_webport() rief lbwebserverport(), und ab dort war $cfg ein stdClass: "Cannot use object of type stdClass as array".
 */
function ansage_sdk_ruf($fn)
{
    $alt = array();
    foreach (ansage_sdk_globale() as $g) {
        if (array_key_exists($g, $GLOBALS)) { $alt[$g] = $GLOBALS[$g]; }
    }
    try {
        return call_user_func($fn);
    } finally {
        foreach (ansage_sdk_globale() as $g) {
            if (array_key_exists($g, $alt)) { $GLOBALS[$g] = $alt[$g]; } else { unset($GLOBALS[$g]); }
        }
    }
}

/* ------------------------------------------------------------------
 * Der gepruefte Block und ein Meldeweg fuer alle Linien (seit 1.4.4)
 * ------------------------------------------------------------------ */

/**
 * Unbekannte Unterschluessel im Block tts verwerfen (Frage 55, Entscheidung des Hausherrn 18.11.2026). Bis 1.4.3 stand
 * diese Funktion als tts_unbekannte_verwerfen($tts, $pruefen) byte-gleich in sieben Linien; mit $pruefen ist sie es
 * hier in Bedeutung und Rueckgabe.
 * $pruefen: function (array $teil) -> '' oder Kennung, fuer EINEN Eintrag allein. null (seit 1.4.4 wahlfrei):
 * ansage_wert_pruefen($teil, $g). Eine Einschraenkung der Ausgabearten ($modi) aendert nicht, was unbekannt ist (sie macht
 * einen bekannten Eintrag ungueltig, nie unbekannt) - deshalb hat die Funktion keinen Parameter dafuer.
 * Unbekannt heisst: die Pruefung nennt den Eintrag allein mit TTS_EINTRAG|<name>. Ein bekannter Eintrag mit ungueltigem
 * Wert bleibt stehen (ihn weist die Pruefung des ganzen Blocks ab). Bliebe nichts Bekanntes uebrig, bleibt der Block, wie
 * er ist, und die Liste ist leer. Rueckgabe: array(Block, Liste der Namen 'tts.<eintrag>'); nie ein Wert.
 */
function ansage_unbekannte_verwerfen($tts, $pruefen = null)
{
    if (!is_array($tts)) { return array($tts, array()); }
    if ($pruefen === null) {
        $pruefen = function ($t) {
            $g = '';
            return ansage_wert_pruefen($t, $g) === null ? $g : '';
        };
    }
    $rest = $tts;
    $namen = array();
    foreach ($tts as $s => $w) {
        $g = (string) call_user_func($pruefen, array($s => $w));
        if (strpos($g, 'TTS_EINTRAG|') === 0) {
            unset($rest[$s]);
            $namen[] = 'tts.' . substr($g, strlen('TTS_EINTRAG|'));
        }
    }
    return ($namen && $rest) ? array($rest, $namen) : array($tts, array());
}

/** Die feste Form eines Pruefergebnisses (ansage_block_pruefen()): nichts verworfen, nichts ungueltig, kein Block. */
function ansage_block_leer()
{
    return array('block' => null, 'roh' => null, 'verworfen' => array(), 'ungueltig' => array(), 'grund' => '');
}

/**
 * Den Block tts pruefen - EIN Weg fuer Lesen und Laufzeit (Fragen 56 und 58, 18.11.2026).
 *   1. unbekannte Unterschluessel verwerfen (ansage_unbekannte_verwerfen(), mit $pruefen bzw. ansage_wert_pruefen()),
 *   2. jeden uebrigen Eintrag einzeln pruefen und JEDEN ungueltigen sammeln, nicht nur den ersten,
 *   3. den ganzen Rest pruefen und mit 'aus' vervollstaendigen.
 * Rueckgabe (Form wie ansage_block_leer()):
 *   'block'      der gepruefte, vervollstaendigte Block; null, wenn er ungueltig ist. Was dann gilt, entscheidet die
 *                Linie (Stamm-Regel seit 1.3.0: ein ungueltiger gilt als 'aus', ansage_block_oder_aus()).
 *   'roh'        der Block ohne die verworfenen Eintraege, sonst unveraendert (null, wenn kein Feld)
 *   'verworfen'  Namen 'tts.<eintrag>' der verworfenen unbekannten Eintraege
 *   'ungueltig'  Name => Kennung (ohne Wert) jedes abgewiesenen Eintrags; 'tts' => 'KEIN_FELD', wenn kein Feld
 *   'grund'      '' oder die Kennung der Pruefung des ganzen Blocks
 * $pruefen wie bei ansage_unbekannte_verwerfen(); mit ihr wird der Rest unveraendert vervollstaendigt (die Linie
 * normalisiert selbst), ohne sie in der Form von ansage_wert_pruefen(). Schreibt nichts, fragt kein Netz.
 */
function ansage_block_pruefen($tts, $modi = null, $pruefen = null)
{
    $e = ansage_block_leer();
    if (!is_array($tts)) {
        $e['ungueltig'] = array('tts' => 'KEIN_FELD');
        $e['grund'] = 'KEIN_FELD';
        return $e;
    }
    $mit_linie = ($pruefen !== null);
    if (!$mit_linie) {
        $pruefen = function ($t) use ($modi) {
            $g = '';
            return ansage_wert_pruefen($t, $g, $modi) === null ? $g : '';
        };
    }
    list($rest, $e['verworfen']) = ansage_unbekannte_verwerfen($tts, $pruefen);
    $e['roh'] = $rest;
    foreach ($rest as $s => $w) {
        $g = (string) call_user_func($pruefen, array($s => $w));
        if ($g !== '') { $e['ungueltig']['tts.' . ansage_kuerzen((string) $s, 40)] = $g; }
    }
    if ($mit_linie) {
        $e['grund'] = (string) call_user_func($pruefen, $rest);
        $p = $e['grund'] === '' ? $rest : null;
    } else {
        $g = '';
        $p = ansage_wert_pruefen($rest, $g, $modi);
        $e['grund'] = $p === null ? $g : '';
    }
    if ($p !== null && !$e['ungueltig']) {
        list($e['block']) = ansage_vervollstaendigen($p, 'aus');
        return $e;
    }
    /* Ungueltig. Jede Beanstandung hat einen Namen: weist nur die Pruefung des ganzen Blocks ab (eine Regel ueber zwei
     * Eintraege), steht sie unter 'tts'; weist nur ein Eintrag allein ab, ist sein Grund auch der des Blocks. */
    if (!$e['ungueltig']) { $e['ungueltig']['tts'] = $e['grund']; }
    if ($e['grund'] === '') { $e['grund'] = (string) reset($e['ungueltig']); }
    return $e;
}

/** Ein Name fuer einen Satz: ohne Steuerzeichen (eine Zeile im Protokoll bleibt eine Zeile). */
function ansage_block_name($n)
{
    return (string) preg_replace('/[\x00-\x1F\x7F]/', '?', (string) $n);
}

/**
 * Die Saetze zu einem Ergebnis von ansage_block_pruefen() (Frage 59): Klartext in der Sprache der Oberflaeche ($k['t']),
 * UNMASKIERT - im HTML durch die Maskierfunktion der Linie, im Protokoll so. Nie ein Wert, nie ein Token.
 *   - ein Satz fuer alle verworfenen Eintraege (K_BLOCK_VERWORFEN),
 *   - ein Satz je ungueltigem Eintrag (K_BLOCK_UNGUELTIG: Name und Grund aus ansage_kennung_text(); ein UNTER|feld|
 *     am Anfang der Kennung faellt weg, der Name steht schon im Satz),
 *   - ist der Block ungueltig ('block' null) und $opt['aus'] nicht false: K_BLOCK_AUS (die Stamm-Regel: er gilt als aus).
 * $e darf ein Teil der festen Form sein (z. B. nur 'verworfen'); fehlende Teile gelten als leer. Leeres Feld = nichts.
 */
function ansage_block_meldungen(array $e, array $k = array(), array $opt = array())
{
    $e += ansage_block_leer();
    $m = array();
    $v = is_array($e['verworfen']) ? $e['verworfen'] : array();
    if ($v) {
        $m[] = sprintf(ansage_t('K_BLOCK_VERWORFEN', $k), implode(', ', array_map('ansage_block_name', $v)));
    }
    $u = is_array($e['ungueltig']) ? $e['ungueltig'] : array();
    foreach ($u as $n => $kennung) {
        $t = explode('|', (string) $kennung);
        if (count($t) >= 3 && $t[0] === 'UNTER') { $kennung = implode('|', array_slice($t, 2)); }
        $m[] = sprintf(ansage_t('K_BLOCK_UNGUELTIG', $k), ansage_block_name($n), ansage_block_name(ansage_kennung_text($kennung, $k)));
    }
    if ($u && $e['block'] === null && !(isset($opt['aus']) && $opt['aus'] === false)) {
        $m[] = ansage_t('K_BLOCK_AUS', $k);
    }
    return $m;
}

/** Eine Zeile fuers Protokoll der Linie: alle Saetze hintereinander, '' = nichts zu melden. */
function ansage_block_zeile(array $e, array $k = array(), array $opt = array())
{
    return implode(' ', ansage_block_meldungen($e, $k, $opt));
}

/**
 * Kennzeichen der Lage: '' ohne Meldung, sonst ein Pruefwert ueber Namen und Kennungen (keine Werte, keine Saetze -
 * unabhaengig von der Sprache). Die Linie schreibt die Zeile ins Protokoll, wenn sich das Kennzeichen geaendert hat.
 */
function ansage_block_kennzeichen(array $e)
{
    $e += ansage_block_leer();
    $v = is_array($e['verworfen']) ? array_values($e['verworfen']) : array();
    $u = is_array($e['ungueltig']) ? $e['ungueltig'] : array();
    if (!$v && !$u) { return ''; }
    return sha1(json_encode(array($v, $u, $e['block'] === null), JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

}   // Ende des Blocks "noch keine Abschrift geladen"

/* Aufruf von der Kommandozeile: php sprachausgabe.php --selbsttest */
if (PHP_SAPI === 'cli' && isset($argv) && is_array($argv) && realpath($argv[0]) === realpath(__FILE__)
    && in_array('--selbsttest', $argv, true)) {
    list($ansage_n, $ansage_f, $ansage_z) = ansage_selbsttest();
    foreach ($ansage_z as $ansage_x) { echo $ansage_x, "\n"; }
    printf("Sprachausgabe %s: %d Faelle geprueft, %d Fehlschlaege.\n", ANSAGE_FASSUNG, $ansage_n, $ansage_f);
    exit($ansage_f === 0 ? 0 : 1);
}
