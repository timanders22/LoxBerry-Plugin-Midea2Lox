# Midea2Lox

Integration von Klimaanlagen der Midea-Gruppe in Loxone — als LoxBerry-Plugin.

> **Fork-Hinweis**
> Dieses Repositorium führt die Arbeit von **Harald Friedl** (`seppe912`) fort.
> Er hat die Weiterentwicklung in [Issue #15](https://github.com/seppe912/Midea2Lox/issues/15)
> ausdrücklich freigegeben, weil er selbst keinen LoxBerry mehr betreibt.
> Sein Code ist die Grundlage, die Lizenz (Apache 2.0) bleibt unverändert.
> Was sich gegenüber 3.4.8 geändert hat, steht in den Release-Beschreibungen
> ab 4.0.0.

## Neu in 4.5.38

- **Ausfall erst nach 30 beobachteten Minuten:** War der LoxBerry oder der Dienst eine Weile aus, zählte diese Zeit mit, und nach dem Start genügte ein einziger misslungener Abruf für die Meldung „Ein Midea-Gerät antwortet nicht mehr“. Jetzt beginnen die 30 Minuten nach einer Pause neu.
- **Keine falsche Entwarnung beim Fehlercode:** Antwortet ein Gerät nicht, bleibt ein gemeldeter Fehlercode bestehen. Bisher konnte nach einem Neustart des Dienstes „Der Fehler ist behoben“ hinausgehen und derselbe Fehler gleich danach noch einmal gemeldet werden.
- Lässt sich ein Gerät mit Token und Schlüssel nach einem Neustart des Dienstes gar nicht erst anmelden, zählt das jetzt ebenfalls als Ausfall und wird nach 30 Minuten gemeldet. Bisher zeigte es nur der Healthcheck.
- Kommt ein Gerät zurück, während die Störungsmeldung noch auf den Versand wartet, entfallen jetzt beide Meldungen. Bisher ging an SignalBot nur „antwortet nicht mehr“ hinaus und die Entwarnung fehlte.
- Fällt ein Ereignis an, während gerade eine Ansage oder Meldung hinausgeht, folgt es jetzt unmittelbar danach. Bisher blieb es liegen, bis das nächste Ereignis kam, und verfiel nach zehn Minuten.
- **Dienst angehalten:** Wurde der Dienst mit dem Knopf angehalten, während ein Gerät als ausgefallen gemeldet war, blieb ein andauernder Ausfall nach dem nächsten Start stumm, und nach einem behobenen kam Tage später noch eine Entwarnung. Mit dem Anhalten ist die Meldung jetzt erledigt: Ein andauernder Ausfall wird nach 30 Minuten neu gemeldet, eine Entwarnung kommt nicht mehr. Das gilt auch für einen gemeldeten Fehlercode. Nach einem Neustart des Dienstes oder einem Update gilt eine gemeldete Störung wie bisher als gemeldet.
- **Ansagen und SignalBot:** Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Ist der MQTT-Broker gerade nicht erreichbar, geht die Meldung an SignalBot hinaus, sobald er wieder da ist; bisher ging sie verloren.
- **Entwarnung geht nicht verloren:** Kam „antwortet wieder“ nicht hinaus, weil der LoxBerry gerade überlastet oder der MQTT-Broker nicht erreichbar war, wird es jetzt nachgeholt. Bisher blieb danach auch die nächste Störung desselben Geräts stumm. Bei langen Abfrageabständen konnte auch die Störungsmeldung ausbleiben, wenn der LoxBerry während der 30 Minuten kurz stockte; sie kommt jetzt nach der üblichen Zeit.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.
- **SignalBot bekommt die Meldungen jetzt:** Bisher kam keine Meldung dieses Plugins bei SignalBot an, weil der Ordnername `Midea2Lox` Großbuchstaben enthält. Nötig ist dafür auch SignalBot ab Fassung 0.9.50; dort haken Sie Midea2Lox unter „Meldungen anderer Plugins annehmen von“ an.

## Neu in 4.5.37

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: ob Klimageräte hinterlegt sind, ob der Dienst läuft und sich jede Minute meldet, welche Geräte über 30 Minuten hinweg auf keine Abfrage antworten und ob Automatik, Fensterkopplung, Anwesenheit und Vorkühlen arbeiten, falls sie eingeschaltet sind. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt die Einstellungsdatei oder ist sie leer oder beschädigt, etwa nach einem Stromausfall, holt das Öffnen der Plugin-Seite die Einstellungen aus der Zweitschrift zurück und sagt es; der Dienst startet danach von selbst wieder. Bisher zeigte die Seite dann die Werkseinstellungen, und ein Update legte die Zweitschrift beiseite, statt sie einzuspielen. Dasselbe gilt für die Geräteliste.
- Die Zweitschriften der Einstellungen und der Geräteliste werden jetzt bei jedem Speichern und nach jeder Gerätesuche erneuert, bisher nur bei einem Update und beim Zurückspielen.
- Bricht ein Update ab und bleiben die Werkseinstellungen stehen, holt das Öffnen der Seite die eigenen Einstellungen ebenfalls zurück.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück. Ein inzwischen angehaltener Dienst bleibt dabei aus.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 4.5.36

- **Neuer Reiter „Schaubild“:** Er zeigt je Klimagerät einen Ring mit Raum-, Soll- und Außentemperatur, dazu Betriebsart, Luftfeuchte und Leistung und das Zeitfenster des Vorkühlens. Der Dienst legt dafür die zuletzt empfangenen Werte in `data/plugins/Midea2Lox/werte.json` ab. Solltemperatur, Ein/Aus, Betriebsart und Lüfter lassen sich dort erst schalten, wenn „Regler im Schaubild dürfen schalten“ angehakt ist (ab Werk aus); der Probelauf zeigt vorher, was gesendet würde, und darunter stehen die letzten 20 Befehle.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- **Neu – Zertifikat des Miniservers:** Ist die Verbindung zum Miniserver verschlüsselt, prüft das Plugin jetzt dessen Zertifikat: anerkannte Stelle und Loxone-Name des Miniservers. Lässt es sich nicht prüfen, verbindet das Plugin wie bisher und meldet es im Protokoll und im Reiter *Test*. Wer das nicht will, wählt unter *Einstellungen* → *Verbindung zum Miniserver (HTTP-Weg)* „verschlüsselt, nur mit geprüftem Zertifikat“; dann sendet der HTTP-Weg in diesem Fall nichts.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 4.5.35

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 4.5.34

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` bzw. `haus_bereiche.py` im Dienst.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 4.5.33

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 4.5.32

- Die Kopfzeile zeigt jetzt die installierte Fassung in derselben Form wie alle Plugins (bisher mit vorangestelltem „V“).

## Neu in 4.5.31

- **Geändert – gemeinsame Abfrage der Upgrade-Marke:** Der Minutentakt ruht während einer Aktualisierung jetzt mit dem gemeinsamen Block statt mit der eigenen Abfrage. Die Abfrage steht jetzt vor dem Neustartzähler und dem Lebenszeichen; bisher liefen beide vorher. Eine Marke bis 300 s in der Zukunft galt bisher; jetzt gilt sie nicht. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 4.5.30

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 4.5.29

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.6:** Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 4.5.28

- **Einstellungen sichern und zurückspielen über das gemeinsame Sicherungsmodul** (Fassung 1.2.6, wie in den übrigen Plugins dieses Autors). Die Sicherungsdatei trägt die Einstellungen jetzt oben statt unter `einstellungen`; Kennzeichen (`_plugin` = `Midea2Lox`) und Inhalt bleiben: alle Einstellungen samt Midea-Konto, die Sprachansagen ohne Sprechtoken und unter `geraete` jedes Gerät samt Token und Schlüssel. Sicherungen aus 4.3.1 bis 4.5.27 werden weiter zurückgespielt. Umgekehrt nicht: 4.5.27 weist eine Sicherung aus 4.5.28 ab (gemessen); wer zu einer älteren Fassung zurückkehrt, braucht eine Sicherung aus dieser Fassung.
- **Haken vor dem Zurückspielen:** *Zurückspielen* wirkt nur mit gesetztem Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“; ohne ihn wird die Datei nicht gelesen und nichts geändert.
- **Was sich beim Zurückspielen ändert:**
  - Eine Datei ohne Kennzeichen `_plugin` wird abgewiesen, auch die flache Form ohne Kopf, die bisher als Sicherung aus 4.2.x angenommen wurde.
  - Eine unbekannte Einstellung in der Datei weist sie nicht mehr ganz ab; sie wird verworfen und mit Namen genannt, der Rest wird zurückgespielt. Ein unbekanntes Feld eines Geräts wird ebenso verworfen und genannt (bisher fiel es still weg).
  - Ein leerer Wert in der Sicherung überschreibt keine bestehende Einstellung mehr, auch nicht das Midea-Kennwort; die Meldung nennt ihn.
  - Eine Einstellung in `midea2lox.cfg`, die diese Fassung nicht kennt (etwa von Hand eingetragen), wird beim Zurückspielen entfernt und mit Namen genannt, nie mit Wert.
  - Die Zweitschriften `<Ordner>.backup.midea2lox.cfg` und, wenn die Sicherung Geräte trägt, `<Ordner>.backup.devices.cfg` neben dem Konfigurationsordner werden mitgeschrieben; bisher legte sie nur das Update an.
  - Fehlt in der Datei eine der elf Einstellungen, die jede Fassung seit 4.3.1 in ihre Sicherung schrieb (`MINISERVER`, `UDP_PORT`, `DEBUG`, `LoxberryIP`, `maxConnectionLifetime`, `region`, `MideaUser`, `MideaPassword`, `mqtt_praefix`, `abfragetakt`, `lox_timeout`), wird die Datei abgewiesen und der Name genannt; bisher blieb die Einstellung dann unverändert. Was erst später dazukam (Automatik, Fensterkopplung, Anwesenheit, Befehle über MQTT, Sprachansagen, Vorkühlen, TLS), darf fehlen: es bleibt unverändert und wird genannt. Gemessen an den Sicherungen aller 32 Fassungen 4.3.1 bis 4.5.28.
  - Wie bisher: ein unzulässiger Wert oder ein unzulässiges Gerät ändert gar nichts, und alle Beanstandungen werden genannt; trägt die Datei keine Geräte, bleibt die Gerätedatei, wie sie ist; danach wird der Dienst neu gestartet, und die Meldung sagt, ob es gelang.
- **Fehlende Einstellungen ergänzen:** Ergänzt die Oberfläche beim Öffnen fehlende Schlüssel in `midea2lox.cfg`, bleibt eine Einstellung, die diese Fassung nicht kennt, stehen und wird in der Meldung mit Namen genannt, nie mit Wert. Bisher fiel sie dabei still weg, ebenso beim Speichern eines Reiters. Die neue Zeile *Fehlende Einstellungen ergänzen: werden unbekannte Einstellungen genannt und stehen gelassen?* im Reiter *Test* misst das an einer Probedatei im temporären Ordner.
- **Andere Groß- und Kleinschreibung in `midea2lox.cfg`** (etwa `MiniServer` statt `MINISERVER`, von Hand eingetragen): Der Dienst liest einen solchen Eintrag als die Einstellung, die Oberfläche nimmt dafür die Vorgabe. Beim Ergänzen wird wie bisher die Vorgabe unter dem vorgesehenen Namen geschrieben und der andere Eintrag entfernt; danach gilt auch für den Dienst die Vorgabe. Neu ist, dass die Meldung den entfernten Namen nennt (nie den Wert); bisher geschah das still.
- **Reiter Test, Zeile Konfiguration:** nennt jetzt neben fehlenden auch unbekannte Einstellungen in `midea2lox.cfg` und Einträge in anderer Groß- und Kleinschreibung, jeweils mit Namen, nie mit Wert. Unbekanntes bleibt stehen; die Zeile zeigt dann ein Kreuz. Bisher nannte sie nur fehlende Schlüssel.
- **Update trägt den ganzen Datenordner:** `preupgrade.sh` sichert `data/plugins/<Ordner>/` über den gemeinsamen Baustein `upgrade_daten.sh` (Fassung 1.1.0) neben den Ordner, `postinstall.sh` spielt ihn als Erstes zurück, ohne eine Datei der neuen Fassung zu überschreiben. Damit überstehen die Zustände von Automatik, Fensterkopplung, Anwesenheit und Vorkühlen, die Warteliste der Sprachansagen, das Formularmerkwort und der Merker des Retain-Abräumens ein Update; bisher gingen sie dabei verloren. Sperr- und PID-Dateien (`*.lock`, `*.pid`) werden nicht mitgenommen. Was ein Update schon bisher überstand (Konfiguration, Zweitschriften, Python-Umgebung, der Wille „Dienst läuft“), bleibt unverändert. Scheitert das Sichern – etwa an einer Datei, die der Benutzer `loxberry` nicht lesen darf –, bricht das Update mit einer Meldung ab, die bisherige Fassung bleibt installiert, die beiseitegelegte Python-Umgebung kommt an ihren Platz zurück, und ein Dienst, der vorher lief, wird vom Minutentakt wieder gestartet. Nachgestellt in einer Linux-Umgebung (Installer-Ablauf mit Attrappen für Dienst und Python), nicht an einem LoxBerry gemessen.
- **Dokumentation in der Plugin-Verwaltung:** `plugin.cfg` nennt jetzt die Adresse dieses Repositorys (`WEBSITE=https://github.com/timanders22/LoxBerry-Plugin-Midea2Lox`); LoxBerry zeigt sie als Knopf „Dokumentation“.
- Gemessen auf dem Arbeitsrechner unter PHP 7.4 und 8.4 mit dem gemeinsamen Prüfstand für Sichern und Zurückspielen und einer eigenen Probe für die Geräte. Am Gerät ist diese Fassung nicht gemessen; Midea2Lox ist dort nicht installiert.

## Neu in 4.5.27

- **Zugangsdaten nicht mehr in der Adresse:** Der HTTP-Weg (Werte an virtuelle Eingänge, wenn MQTT nicht verfügbar ist) und der HTTP-Rückfall des Lebenszeichens bauten bisher `http://<Benutzer>:<Kennwort>@<Adresse>:<Port>/dev/sps/io/…`. Benutzer und Kennwort gehen jetzt in der Kopfzeile `Authorization` mit; die Adresse trägt sie nicht mehr. Beide Programme senden über dasselbe neue Modul `data/mi_miniserver.py`.
- **Kennwort mit Sonderzeichen:** Benutzer und Kennwort kamen aus `ADMIN`/`PASS` der `general.cfg` und wurden noch einmal kodiert. LoxBerry führt diese beiden Felder schon für Adressen kodiert (aus `!` wird `%21`); im Klartext stehen sie in `ADMIN_RAW`/`PASS_RAW`. Ein Kennwort mit Sonderzeichen kam deshalb verfälscht beim Miniserver an. Jetzt gelten die Klartextfelder; fehlen sie, wird das kodierte Feld zurückgewandelt.
- **Verbindung zum Miniserver wie LoxBerry:** Im Reiter *Einstellungen* steht unter der Wartezeit die neue Auswahl *Verbindung zum Miniserver (HTTP-Weg)* mit *wie LoxBerry*, *unverschlüsselt* und *verschlüsselt (TLS)* (Schlüssel `tls` in `midea2lox.cfg`: `auto`, `0`, `1`). *Wie LoxBerry* verbindet verschlüsselt, wenn `general.json` den Miniserver mit `Preferhttps` 1 oder `Transport` `https` führt, und nimmt dann `Porthttps` (fehlt er oder ist er ungültig: 443), sonst `Port` (sonst 80). Jeder andere Wert wird abgewiesen, im Formular wie beim Zurückspielen einer Sicherung; steht er von Hand in der Datei, sendet der HTTP-Weg nichts und sagt es beim Start im Protokoll und im Reiter *Test*. Das Zertifikat des Miniservers wird nicht beglaubigt, wie beim LoxBerry selbst. Der MQTT-Weg ändert sich nicht.
- **Bestehende Anlagen:** Die Einstellung gab es bisher nicht. Nach dem Update gilt *wie LoxBerry*; die Oberfläche trägt `tls=auto` beim ersten Öffnen in die Datei ein. Führt der LoxBerry den Miniserver mit https, sendet der HTTP-Weg ab dieser Fassung verschlüsselt an den https-Port. Wer *unverschlüsselt* ausdrücklich wählt, behält das; führt der LoxBerry den Miniserver aber mit https, zeigen das Formular und die Zeile *Passt die Verbindungsart zum LoxBerry?* im Reiter *Test* das rot mit einem Rat, und das Protokoll nennt den Widerspruch einmal je Start. Die Zeile vergleicht außerdem die Einstellung mit dem, womit der laufende Dienst wirklich sendet. Eine Sicherung aus einer früheren Fassung wird weiter zurückgespielt; die Einstellung bleibt dabei, wie sie ist.
- **Umleitung auf https:** Einer Umleitung wird nicht mehr gefolgt. Leitet der Miniserver auf https um, schreibt der Dienst das einmal je Start als eigene Zeile ins Protokoll („Der Miniserver verlangt eine verschluesselte Verbindung (Umleitung auf https) …“), und der Reiter *Test* zeigt die Zeile *Leitet der Miniserver auf https um?* rot. Bisher folgte das Plugin der Umleitung, und im Protokoll stand „Error 401 … please check user, password“. Anlass: nach dem Update der Miniserver-Firmware auf 17.3 am 11.11.2026 leitete ein Miniserver `http://…:80` mit 308 auf eine https-Adresse um.
- Gemessen in einem Prüfstand auf dem Arbeitsrechner mit einer `general.json` wie am Gerät gemessen, gegen eigene Server (Umleitung 308, https mit selbstsigniertem Zertifikat), Oberfläche unter PHP 7.4, 8.4 und 8.5. Am Gerät ist diese Fassung nicht gemessen; Midea2Lox ist dort nicht installiert, und im Haus gibt es kein Midea-Klimagerät.

## Neu in 4.5.26

- **Ansage-Brücke des Dienstes:** `data/mi_ansage.php` nimmt eine LoxBerry-Wurzel nur noch an, wenn `config/plugins`, `data/plugins` und `config/system/general.json` vorhanden sind; sonst antwortet es mit `KENNUNG=WURZEL` und Rückgabewert 1.
- **Gemeinsames Sprachmodul 1.4.3:** Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 4.5.25

- Reiter MQTT: Wer „Befehle über MQTT annehmen“ oder „Ein/Aus, Betriebsart, Frostschutz und Selbstreinigung über MQTT zulassen“ abhakt und dabei eine Beanstandung auslöst, sieht den Haken danach abgehakt. Bisher erschien er wieder angehakt, weil ein abgehakter Haken nicht mitreiste. Gespeichert wurde in beiden Fällen nichts.

## Neu in 4.5.24

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 4.5.23

**Vorkühlen versteht jetzt einen Hausakku.** Bisher schaute das Plugin nur auf den Netzzähler – mit Hausakku ging das
in beide Richtungen schief: Lud der Akku, floss nichts ins Netz, und das Vorkühlen startete nie, obwohl Sonnenstrom
übrig war. Und entlud der Akku, um das laufende Klimagerät zu versorgen, holte das Haus nichts aus dem Netz – das Gerät
lief abends auf Akkukosten weiter.

* **Neue Quelle `haus/energie/frei_w`** (vom Plugin Smartmeter ab 2.8.19; + = Sonnenstrom übrig, − = das Haus deckt
  sich aus Netz oder Akku). Kommt sie gültig an, gilt: **ein** bei frei_w ab der Einschaltschwelle für die
  Mindestdauer, **aus** bei frei_w höchstens minus Abschaltschwelle für die Mindestdauer – das deckt Netzbezug **und**
  Akku-Entladung ab. Beispiel: Akku lädt 3.000 W, Einspeisung 0 → frei_w 3.000 W → das Vorkühlen startet; Akku gibt
  1.500 W ab, Bezug 0 → frei_w −1.500 W → aus (nach der Mindestlaufzeit).
* **Neue Einstellung je Gerät** „Hausakku: Sonnenstrom, der gerade in den Akku geht, darf zum Vorkühlen genutzt
  werden“ (**ab Werk Ja**). Nein = zum Einschalten zählt nur echte Einspeisung (der Akku lädt zuerst voll); das
  Ausschalten bei Akku-Entladung gilt trotzdem.
* **Rückfall:** Kommt kein gültiges frei_w (Smartmeter älter als 2.8.19, oder er hält frei_w zurück, weil der Akku
  schweigt), gilt wie in 4.5.22 Einspeisung (`ueberschuss_w`) und Bezug (`bezug_w`). Ein frei_w aus einer früheren
  Minute gilt nicht weiter.
* **Reiter Test:** zeigt frei_w mit Quelle (`netz` oder `netz+speicher`) und je Gerät, nach welcher Größe gerade
  gestartet und gestoppt wird.

## Neu in 4.5.22

**Mit Sonnenstrom vorkühlen** (Reiter *Automatik*, je Gerät ein Schalter, **ab Werk aus**): Speist Ihre Solaranlage
genug Strom ins Netz ein, kühlt das Klimagerät damit vor, statt den Strom für wenige Cent zu verkaufen.

* **Beispiel (Vorgaben):** zwischen 11 und 18 Uhr speist die Anlage seit 10 Minuten mehr als 800 W ein → das Plugin
  schaltet das Gerät ein, stellt *Kühlen* und 23 °C ein. Bezieht das Haus danach 5 Minuten lang mehr als 200 W aus dem
  Netz, schaltet es wieder aus – frühestens nach 20 Minuten Laufzeit, und wieder ein frühestens nach 15 Minuten Pause
  (Schutz des Kompressors). Je Gerät einstellbar: Einspeiseschwelle und Dauer, Bezugsschwelle und Dauer, Zeitfenster,
  „nur ab Außentemperatur“ (leer = egal), „nur ab Raumtemperatur“ (leer = egal), Solltemperatur, Mindestlaufzeit,
  Mindestpause, Anwesenheit (egal / nur wenn jemand / nur wenn niemand zu Hause), PV-Prognose beachten.
* **Quellen (nur lesen, unter `haus/` schreibt das Plugin nichts):** `haus/energie/netz_w|bezug_w|ueberschuss_w|ok|zaehler`
  vom Plugin Smartmeter; `haus/wetter/jetzt/grad|zeit|ok|zaehler/weatherdata` und
  `haus/pv/naechste_stunde_w|ok|zaehler/weatherdata` von Weatherdata; `haus/anwesenheit/jemand|zaehler` nur, wenn ein
  Gerät eine Anwesenheitsbedingung hat. Verwendet wird `haus/energie` nur, solange sich der Zähler binnen 120 s live
  ändert, `ok` = 1 ist und die Werte live und frisch sind – **sonst wird nichts eingeschaltet**. Fällt die Quelle während
  einer Vorkühlung länger als 5 Minuten aus (gerechnet ab dem Ende der 120-s-Frist), wird regulär ausgeschaltet. Ohne
  gültige Wetterdaten entfällt die Außentemperatur-Bedingung, ohne `haus/pv/ok` = 1 die Prognose.
* **Nur Eigenes wird ausgeschaltet:** ein Gerät, das schon läuft, fasst das Plugin nicht an. Was es eingeschaltet hat,
  merkt es sich neben dem Datenordner (`Midea2Lox.vorkuehlen`, übersteht Neustart und Update; Deinstallation und
  Neuinstallation räumen ihn ab).
* **Die Hand hat Vorrang:** wird das laufende Gerät von Hand bedient (aus, andere Betriebsart oder Solltemperatur – erkannt
  am Gerätestand, alle 5 Minuten frisch abgefragt –, oder ein Befehl aus Loxone/MQTT), lässt das Plugin los, ohne zu
  schalten, und das Gerät bis zum nächsten Tag in Ruhe. Bei offenem Fenster, solange die Anwesenheitskopplung oder die
  Automatik das Gerät hält, wird nicht eingeschaltet; die Automatik greift nicht in eine laufende Vorkühlung.
* **Geschaltet wird mit den vorhandenen Befehlen** `ein`, `betriebsart`, `soll` (dieselbe Tabelle und dieselben
  UDP-Wörter wie die MQTT-Befehle, ein einziger Befehl an das Gerät). Der **zweite Haken** der MQTT-Befehle („eingreifende
  Befehle“) gilt dafür nicht: er schützt den MQTT-Eingang vor fremden Absendern im Heimnetz; hier ist kein fremder
  Absender beteiligt, und der Schalter je Gerät ist die bewusste Zustimmung.
* **Melden:** jede Aktion im Protokoll und kurz unter `<Präfix>/vorkuehlen/meldung` (Text), dazu `<Präfix>/vorkuehlen/aktiv`
  (Zahl der laufenden Geräte), beide jede Minute und nie retained; beide stehen in der V2-Hakenliste der Namenstabelle
  (jetzt 32 Haken, davon 2 Noncached). Reiter *Test*: „haus/energie für Mit Sonnenstrom
  vorkühlen – empfangen … zuletzt vor … s“ und je Gerät „Vorkühlen: wartet: … / läuft seit … min“.
* **Einstellung:** ein neuer Schlüssel `vorkuehlen` in `midea2lox.cfg` (leer = für kein Gerät); er reist mit der Sicherung,
  ältere Sicherungen ohne ihn werden weiter angenommen und lassen ihn unverändert.

## Neu in 4.5.21

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 4.5.20

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 4.5.19

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** ein Gerät antwortet seit 30 Minuten nicht, und wieder da; ein Gerät meldet einen Fehlercode, und behoben. Je ein eigener Haken, „wieder da“ und „behoben“ nur nach einer angesagten Störung; nachts schweigt alles davon.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Dienst wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.


## Neu in 4.5.18

Midea2Lox über das MQTT-Gateway und Befehle über MQTT (Gruppe 15):

* **Befehle über MQTT** (Reiter MQTT, beide Haken **ab Werk aus**): der Dienst abonniert selbst
  `<Präfix>/befehl/<Gerätenummer>/<Name>` – kein zweiter Dienst, keine Brücke – und reiht jeden Befehl in dieselbe
  Warteschlange ein wie einen UDP-Befehl (Gleichwert-Sperre 60 s, Handvorrang der Automatik, Positivliste). 17 Namen
  (`ein`, `betriebsart`, `luefter`, `schwenken`, `soll`, `feuchte`, `spar`, `schnell`, `nacht`, `fernbedienung`,
  `frostschutz`, `luftreinigung`, `ton`, `anzeige`, `selbstreinigung`, `abfragen`, `leistungsstufe`); für Ein/Aus,
  Betriebsart, Frostschutz und Selbstreinigung zusätzlich der zweite Haken. Quittung unter `…/quittung` nach dem
  Gespräch mit dem Gerät; zurückbehaltene Befehle werden verworfen; `status/befehle` (1/0/-1) zeigt, ob angenommen wird.
* **Werte über das Gateway in einfache Virtuelle Eingänge:** die Vorlage mit Virtuellen HTTP-Eingängen
  (`http://localhost`) ist entfallen. Neu die **Namenstabelle** im Reiter „Einbindung in Loxone“ (Name, Art, Fehlwert,
  Haken für Gateway V2, Kopierknopf) und die **Vorlage MQTT-Befehle**. Der UDP-Weg (Port 7013) bleibt für bestehende
  Anlagen, zugeklappt, jetzt mit den acht `rate_select`-Befehlen.
* **Fehlwerte:** was ein erfolgreicher Abruf nicht liefert, kommt als `-1` (Temperaturen `-999`, Texte weiter `-`) statt
  `-` – auch über HTTP. **Prüfungen in Loxone auf „= 0“ sehen künftig -1/-999.** Ein Offline-Gerät meldet weiter nur
  `online = 0`. `rate_select`/`breeze_mode` nur noch mit Fähigkeit (sonst einmal `-`).
* **Anwesenheit** (Reiter Automatik, ab Werk aus): `haus/anwesenheit/jemand` (z. B. BLE-Scanner NG ab 1.3.28) – einmal je
  Abwesenheit sparsam verschieben (wahlweise Sparbetrieb oder aus), bei Rückkehr nur zurückstellen, nie einschalten;
  schweigt die Quelle, wird zurückgestellt. Neues Thema `anwesenheit/aktiv`.
* **Korrekturen:** Python-Umgebung übersteht ein Update ohne Internet (sie wird neben den Ordner gelegt und
  zurückgeholt); NUL-Bytes machen eine Konfiguration nicht mehr „eigen“; Paket-cfg vollständig samt Prüfsummen;
  postinstall prüft die Wurzel wie postupgrade; Zurückstellen ohne gekappte Datei; UDP horcht auf allen Adressen
  (Absenderfilter bleibt), Testknopf an 127.0.0.1; eine Gerätesuche zugleich, devices.cfg von Anfang an 0600;
  qos 1, gewartet wird nur auf den letzten Wert; Abschlusszeile bei SIGTERM; ein Zeitformat im Protokoll; der
  Wächter zählt während einer Aktualisierung nicht; Präfixschutz im uninstall; Reiter bleiben nach F5 und nach einer
  abgewiesenen Eingabe.
* **Musterprojekt:** drei Seiten auf Virtuelle Eingänge und Befehle an „LoxBerry MQTT-Gateway“ umgestellt, neu
  „Midea2Lox_anwesenheit_aktiv“, Formel vor der Filtermeldung, Leistungsbegrenzung (aus/50/75 Prozent).

## Neu in 4.5.17

Namen in Loxone bei einem Themen-Präfix mit Schrägstrich:

* Das MQTT-Gateway macht aus jedem „/“ im Thema einen Unterstrich (am 18.10.2026 am LoxBerry gemessen). Bei einem
  Präfix mit Ebenen wie `Haus/Klima` hießen die Eingänge der Vorlage „Midea Klimageraete“, die Namen in Schritt 3
  und in der Spalte „Name“ der drei Musterseiten bisher `Haus/Klima_<Gerätenummer>_power_state` usw. – das Gateway
  liefert die Werte aber an `Haus_Klima_<Gerätenummer>_power_state`, die Eingänge bekamen keinen Wert. Jetzt folgen
  Vorlage, Schritt 3 und Tabellen der Regel des Gateways. Das MQTT-Thema selbst (Abo `Haus/Klima/#`) bleibt, wie es ist.
* **Neuimport nur bei einem Präfix mit „/“:** Wer mit einem solchen Präfix die Vorlage „Midea Klimageraete“ schon
  eingelesen hat, benennt die betroffenen Eingänge in Loxone von Hand um (Name wie in Schritt 3) oder liest die neu
  erzeugte Vorlage ein und entfernt die alten Eingänge – ein zweiter Import legt doppelte Objekte an.
* **Beim Werks-Präfix `Midea2Lox` und jedem Präfix ohne „/“ ändert sich nichts** – Vorlage und Reiter sind
  bytegleich mit 4.5.16, kein Neuimport.
* Dienst: Ist kein Broker erreichbar, sendet er per HTTP an virtuelle Eingänge. Auch dort steht jetzt in jedem
  Namen ein Unterstrich statt eines Schrägstrichs, auch im Präfix (`Haus_Klima_<Gerätenummer>_power_state`,
  Lebenszeichen `Haus_Klima_status_dienst`) – dieselben Namen wie in Schritt 3. Bisher blieb der Schrägstrich des
  Präfixes stehen. Beim Werks-Präfix ändert sich auch hier nichts.

## Neu in 4.5.16

Textnachzug zum Musterprojekt, Reiter **Einbindung in Loxone**, Seite „Midea2Lox“:

* Der Status „Automatik (Midea)“ (Nr. 30) zeigt den Grund der Automatik jetzt selbst: der Virtuelle
  Texteingang `Midea2Lox_automatik_grund` (Nr. 29) liegt an V4 des Status und erscheint in den Zeilen
  „greift“ und „greift nicht“ als `<v4>`. Tabelle und Bild der Seite sind nachgezogen.
* **Kein Neuimport nötig** – die Vorlagen sind unverändert. Wer die Seite schon nachgebaut hat, legt im
  eigenen Projekt den Texteingang `Midea2Lox_automatik_grund` an V4 des Status „Automatik (Midea)“ und
  übernimmt die beiden Statuszeilen aus der Tabelle.
* Der Dienst ist unverändert.

## Neu in 4.5.15

Einbindung in Loxone in Vollausstattung: drei Seiten aus dem LoxBerry-Plugins Musterprojekt mit drei Bildern und
je einer Schritt-für-Schritt-Anleitung („So übernehmen Sie diese Seite“). Sie ersetzen die Baustein-Liste mit
20 Zeilen in Schritt 6 des Reiters.

* **Seite „Midea2Lox“** (30 Zeilen): läuft das Plugin, antwortet das Klimagerät – Analogwertvalidierung am
  Lebenszeichen `status/zaehler` (Tmc 300 s) und „online“ des Geräts, 600 s Bestätigung, eine Meldung und ein
  Status; Ein/Aus mit Fenster- und Abwesenheitssperre; Solltemperatur; Rückmeldung der Automatik.
* **Seite „Midea2Lox Betrieb“** (27 Zeilen): Betriebsart, Lüfterstufe und Schwenken über Radiotasten,
  Sollfeuchte, Rückmeldung des Geräts als Virtuelle Texteingänge, „Jetzt abfragen“.
* **Seite „Midea2Lox Komfort und Energie“** (33 Zeilen): Spar-, Schnell- und Nachtbetrieb, Frostschutz,
  Luftreinigung, Regelung nach Fernbedienung, Quittungston, Anzeige, Selbstreinigung, Filter-Meldung, Leistung
  und Energie mit Statistik.
* **Berichtigt – wer nach der bisherigen Liste gebaut hat, bitte ansehen:** die Formel „Alter des
  Lebenszeichens“ (#13) hatte einen Eingang „T“, den es an einer Formel nicht gibt, und das falsche Vorzeichen –
  „Plugin steht“ meldete nie. Jetzt prüft eine Analogwertvalidierung das Lebenszeichen `status/zaehler`.
  „online“ kommt nur mit eingestelltem Abfragetakt (Reiter Einstellungen, 60 s empfohlen) – ohne ihn meldete die
  alte Liste nach 10 Minuten Dauerstörung. Intelligente Raumregelung und Merker als Quelle sind entfallen.
* **Befehlsvorlage (Ausgang) – Befehl von Hand ändern oder neu importieren:** „Solltemperatur stufenlos“ schickt
  `<Nummer> temp.<v.1>` statt `<Nummer> <v>` (halbe Grad und einstellige Werte verwarf der Dienst); neu ist
  „Sollfeuchte stufenlos“ (`<Nummer> humidity.<v.0>`). Wer die Vorlage schon importiert hat, ändert den
  Solltemperatur-Befehl von Hand und legt die Sollfeuchte von Hand an – ein zweiter Import legt alle Befehle
  doppelt an. Die Befehlstitel stehen in jeder Sprache deutsch wie im Musterprojekt (nur unter englischer
  Oberfläche sichtbar); die Kommentare beider Behälter kommen aus der Sprachdatei, ohne Datum.
* Reiter Einbindung: Schritte 1, 3, 4, 5 und der Hinweis zur Vorlage berichtigt (der Rückfallweg ohne Broker ist
  HTTP, nicht UDP; die Eingangsvorlage trägt sieben zusätzliche Eingänge; Lebenszeichen statt „Baustein 13“).
* Englische Oberfläche: die Bausteinnamen stehen deutsch wie im Musterprojekt.
* Der Dienst ist unverändert. Gerendert unter PHP 7.4, 8.4 und 8.5, Vorlagen gegen das Musterprojekt geprüft;
  nicht am Gerät (kein Midea-Klimagerät im Haus).

## Neu in 4.5.14

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: `Ausgang von #5` statt „vom Baustein 5“ (ebenso #11, #13, #15), `I1 = #12, I2 = #14` statt
  „aus 12 und aus 14“, `I1 = #7` statt „I1 = 7“; die virtuellen Eingänge #1 bis #7 und der virtuelle
  Ausgang #8 haben keinen Eingang aus der Liste (`— (kommt über das Gateway)`, `—`).
  Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 4.5.13

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern:** Dienst (mit PID), Zahl der gefundenen Klimageräte,
  gewählter Miniserver, UDP-Port und ob ein eigenes Midea-Konto eingetragen ist – aus Werten, die
  die Seite ohnehin liest, ohne eigene Abfrage. Die Dienstzeile stand bisher oben im Reiter
  Einstellungen und ist dorthin umgezogen.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Der Sprachdatei-Erzeuger ist auf den Stand der Sprachdateien nachgezogen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 4.5.10

Durchgang vom 30.09.2026 mit vier Prüfern (Code, Oberfläche, Installer, MQTT).
Gemessen an Attrappen für Klimagerät, Broker und Gateway unter PHP 7.4, 8.3 und
8.5 sowie Python 3.12 mit paho 1.6.1; nicht am Gerät. Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Midea2Lox_BEFUNDE_UND_VERBESSERUNGEN.md`.
Die Abschnitte zu älteren Fassungen darunter beschreiben den damaligen Stand.

**Dienst und Befehle**

* **Befehle per UDP nimmt der Dienst nur noch vom Miniserver und vom LoxBerry
  selbst an.** Bisher schaltete jeder Rechner im Netz die Klimageräte und
  setzte dabei die Automatik außer Kraft. Fremde Absender stehen im Protokoll.
* Die Automatik reagiert nicht mehr auf einen alten, im Broker
  zurückbehaltenen Wert, sondern wartet auf einen frisch gesendeten.
* Ungültige Solltemperaturen (`nan`, außerhalb des Gerätebereichs) werden
  abgewiesen statt still geklemmt.
* Eine neue Geräteadresse aus der Suche wirkt sofort, ohne Neustart.
* Kein doppelter Dienst mehr, wenn der Wächter nach dem Hochfahren Minuten
  nachholt, und kein falsches „disconnected“ im Broker.

**MQTT**

* Ein Präfixwechsel räumt die zurückbehaltenen Themen des alten Präfixes ab;
  die Deinstallation räumt alle je benutzten Präfixe ab.
* Ein entferntes Gerät und ein Zustand, den ein Abruf nicht liefert, werden
  einmal als `-` gemeldet.
* Nach dem Wiederverbinden mit dem Broker gehen alle Zustände erneut hinaus.
* Das Lebenszeichen erkennt eine abgewiesene Anmeldung und weicht auf HTTP aus.
* `connection/status` (Letzter Wille) steht in der Themenliste.

**Oberfläche**

* Midea-Kennwörter mit `;` oder Anführungszeichen überstehen das Speichern
  anderer Reiter; bisher wurden sie still gekürzt.
* Neuladen (F5) wiederholt keinen Vorgang mehr. Fehlschläge stehen unter einer
  passenden Überschrift und in passender Farbe.
* Die Selbstprüfung läuft nur im Reiter Test; die anderen Reiter laden ohne
  Python-Start.
* Der Reiter „Einbindung in Loxone“ verlangt keinen virtuellen UDP-Eingang mehr.
* Sicherungen mit doppelter Gerätenummer oder mit Listen statt Text werden
  abgewiesen.

**Installation**

* Eine Neuinstallation spielt keine alten Einstellungen (Konto, Kennwort,
  Geräte) mehr ein; sie gehen nach `.alt` (neu: `preinstall.sh`).
* Ein bewusst angehaltener Dienst bleibt nach einem Update aus.
* Ein Update ohne Internet behält die Einstellungen, nennt den Befehl zum
  Nachholen, und der Dienst startet von selbst, sobald die Umgebung vollständig
  ist.
* Die Deinstallation löscht keine fremde Datei `n` mehr (ein Tippfehler in
  `uninstall` machte daraus ein zusätzliches Argument für `rm -rf`).
* Einstellungen werden unteilbar mit Rechten 0600 geschrieben.

## Neu in 4.5.9

### Nach der Deinstallation blieb `connection/status` für immer im Broker

`<präfix>/connection/status` ist der Letzte Wille des Dienstes: beim
Verbinden sendet er `connected`, bricht die Verbindung ab, setzt der Broker
selbst `disconnected` — beides zurückbehalten (retained). Das ist richtig,
solange das Plugin installiert ist, und es gilt auch nach jeder
Neuverbindung (gemessen: nach einem Netzabriss kommt `connected` erneut
zurückbehalten). Bis 4.5.8 räumte die Deinstallation das Thema aber nicht
ab: `disconnected` stand danach für immer im Broker, ebenso jeder
zurückbehaltene Gerätezustand, und nach jedem Neustart von Broker oder
Gateway bekam der Miniserver diese Werte als frische Meldung.

Jetzt leert `uninstall` die zurückbehaltenen Themen dieser Linie unter dem
eingestellten Präfix — `connection/status`, die Gerätezustände und die
Altlasten früherer Fassungen — und liest danach beim Broker nach, ob sie
wirklich weg sind. Ein fremdes Thema unter demselben Präfix bleibt stehen.
Lehnt der Broker die Anmeldung ab, verweigert er das Lesen oder steht nach
dem Löschen noch etwas da, steht das als Warnung im
Deinstallationsprotokoll, samt dem Befehl, mit dem man es von Hand erledigt.
Der Schritt ist auf 60 Sekunden begrenzt und wird danach hart beendet.

**Die Werte bleiben Text.** `connection/status` meldet weiterhin `connected`
und `disconnected`, nicht `1`/`0` wie die Lebenszeichen neuerer Plugins.
Eine Umstellung würde jede bestehende Loxone-Konfiguration brechen, die auf
diese Wörter hört. Wer das Thema in Loxone auswerten will, legt einen
Texteingang an oder vergleicht auf `connected`.

### Erreichbarkeit und Automatik gehen nicht mehr zurückbehalten hinaus

Bis 4.5.8 stand im Dienst eine Liste der Themen **ohne** Retain; alles
andere ging zurückbehalten hinaus — auch ein Thema, das später dazukommt.
Jetzt ist es umgekehrt: zurückbehalten werden nur noch die Zustände des
Geräts (`power_state`, `operational_mode`, `target_temperature`,
`fan_speed`, die Komfortschalter, `filter_alert` …) und
`connection/status`. Alles andere geht flüchtig hinaus. Die Liste steht in
`data/mi_mqtt.py`; der Reiter „MQTT“ zeigt sie, und eine Zeile im Reiter
„Test“ hält Oberfläche und Dienst gegeneinander.

Neu flüchtig sind damit:

* `<gerät>/online` — die Erreichbarkeit stellt der Dienst aus seiner
  eigenen Abfrage fest (er setzt sie bei einem Fehlschlag selbst auf 0).
  Stirbt der Dienst, stünde eine zurückbehaltene `1` für immer da.
* `automatik/aktiv`, `automatik/grund`, `automatik/gesperrt`,
  `automatik/geraete` — `grund` und `gesperrt` tragen eine Restzeit
  („seit 120 s nichts mehr“, „noch 5 min“), `aktiv` und `geraete` sagen, was
  die Automatik des Dienstes gerade tut. Beides ist falsch, sobald der Dienst
  steht.

Nach einem Neustart von Broker oder Gateway fehlen diese Werte deshalb bis
zur nächsten Meldung des Dienstes. Wer in Loxone auf sie hört, sollte das
Lebenszeichen `status/ts` mit auswerten.

Was frühere Fassungen zurückbehalten gesendet haben und heute flüchtig
geht, räumt der Dienst beim ersten Verbinden **einmal** ab: direkt am Broker,
danach nachgelesen, und erst dann merkt er sich das (Datei
`retain_altlast` im Datenordner, mit Präfix und Themenliste). Der gültige
Wert geht unmittelbar hinterher, damit der Miniserver nicht lange einen
leeren Wert sieht. Scheitert das Nachlesen oder verweigert der Broker das
Lesen, wird nichts gemerkt, und der Dienst versucht es nach zehn Minuten
wieder.

### Ohne erkennbare LoxBerry-Wurzel wird nichts mehr angefasst

* `uninstall` suchte eine Wurzel nur an `config/plugins` und
  `data/plugins` und fiel ohne Ordnernamen auf `midea2lox` zurück; im
  schlimmsten Fall lauteten die Pfade `/bin/plugins/midea2lox/venv` ab der
  Laufwerkswurzel. Von Hand aus einem ausgepackten Archiv aufgerufen, griff
  es mit gesetztem `LBHOMEDIR` (am LoxBerry steht es in `/etc/environment`)
  in die Anlage: Dienst anhalten, Python-Umgebung löschen. Jetzt gehört
  `config/system/general.json` zur Wurzel, und ohne Ordnernamen vom
  Installer (oder `LBPPLUGINDIR`) wird nur gewarnt.
* `preupgrade.sh` legte bei fehlendem Wurzelverzeichnis `/data/plugins` an,
  `postupgrade.sh` versuchte `/system/daemons/plugins/…` zu starten. Beide
  warnen jetzt und tun nichts.
* Die Oberfläche fiel auf einen fest eingetragenen Pfad zurück und setzte
  ohne Wurzel Pfade ab `/` zusammen (`/config/plugins/…`,
  `/templates/plugins/…`). Aus einem ausgepackten Archiv heraus arbeitet sie
  jetzt nur in dessen eigenem Ordner; die Anlage nimmt sie nur, wenn sie dort
  installiert liegt oder `LBHOMEDIR` **und** `LBPPLUGINDIR` gesetzt sind. Der
  Knopf „Dienst starten“ ruft aus einem Archiv heraus kein Startskript der
  Anlage mehr.
* Das Startskript aus einem Archiv legte schon bei `status` zwei Ordner im
  Arbeitsverzeichnis an; jetzt meldet es, dass es nicht installiert ist.

### Die Aktualisierungsmarke darf ein wenig in der Zukunft liegen

Springt die Uhr zurück, nachdem `preupgrade.sh` die Marke gesetzt hat, galt
sie bis 4.5.8 nicht mehr, und der Dienst konnte mitten in der
Aktualisierung starten. Jetzt gilt sie auch bis 300 Sekunden „voraus“ — im
Startskript und in der Oberfläche gleich.

### Die Sicherung überschrieb eine eben gerettete Konfiguration

Waren die Einstellungen schon **vor** einem Update verloren (die
Konfiguration war die Vorgabe oder abgeschnitten), holte `postinstall.sh`
sie aus der Zweitschrift zurück — und `postupgrade.sh` legte danach die
Sicherung darüber, die nur die Vorgabe bzw. die abgeschnittene Datei trug,
und meldete „zurückgestellt“. Jetzt bleibt eine Datei stehen, wenn sie
eigene Einstellungen trägt und ihre Fassung in der Sicherung nicht; das
Protokoll nennt sie.

### Nach einem Update keine Erstanleitung mehr

`postinstall.sh` riet am Ende immer dazu, die Einstellungen anzupassen und
den Dienst zu starten — auch nach einem gelungenen Update, bei dem beides
gerade übernommen wurde. Die Anleitung erscheint jetzt nur noch, wenn keine
eingerichtete Konfiguration vorliegt; sonst steht dort, dass nichts weiter
zu tun ist.

### Grenzen

* Wer das Themenpräfix geändert hat, findet unter dem **alten** Präfix
  noch zurückbehaltene Werte; `uninstall` und das einmalige Abräumen kennen
  nur das eingestellte. Von Hand: `mosquitto_pub -r -n -t <thema>`.
* Wie msmart die Erreichbarkeit im Einzelnen bildet, ist nicht gelesen; die
  Einordnung stützt sich auf die Stellen, an denen der Dienst sie selbst
  setzt.

### Wie das geprüft ist

In WSL/Ubuntu gemessen, **nicht** am Gerät: der echte Dienst mit echtem
paho 1.6.1 gegen einen eigenen kleinen Broker mit Retain-Speicher und
Letztem Willen, der jedes empfangene Paket mit seinem Retain-Kennzeichen
aufschreibt, eine Verbindung kappen, eine Anmeldung abweisen und ein
Abonnement verweigern kann; msmart ist eine Attrappe. Der Prüfstand liegt
unter `Pruefung-Midea2Lox-4.5.9/` im Arbeitsordner des Hauses.

## Neu in 4.5.8

### Ein zweiter Aktualisierungsversuch löschte die einzige Sicherung

`preupgrade.sh` sichert den ganzen Konfigordner nach
`data/plugins/Midea2Lox.upgrade_sicherung`. Bis 4.5.7 löschte es die
vorhandene Sicherung dabei **zuerst** und baute die neue erst danach. Bricht
eine Aktualisierung ab, nachdem der Installer den Konfigordner abgeräumt hat,
ist diese Sicherung die einzige Abschrift der Einstellungen — und der zweite
Versuch hat sie gelöscht, bevor er feststellte, dass es nichts mehr zu
sichern gab. Übrig blieben nur die drei Zweitschriften neben dem
Konfigordner; alles andere im Ordner war fort.

Jetzt entsteht die neue Sicherung neben der alten (`….upgrade_sicherung.neu`),
jede Datei wird byteweise gegen das Original gehalten, und erst dann tauscht
sie den Platz mit der alten. Gibt es keinen Konfigordner, scheitert das
Kopieren oder fehlt auch nur eine Datei, bleibt die bisherige Sicherung
unangetastet, und das Protokoll sagt warum. Eine Sicherung mit eigenen
Einstellungen wird außerdem nie durch eine ersetzt, die nur noch die
mitgelieferte Vorgabe enthält — so sieht der Konfigordner aus, wenn der
Installer nach dem Einspielen der neuen Dateien abgebrochen ist.

### Die Zweitschrift wurde nach Größe beurteilt, nicht nach Inhalt

Neben dem Konfigordner liegen Zweitschriften von `devices.cfg`,
`midea2lox.cfg` und `mqtt_subscriptions.cfg`. Ob sie erneuert wird, entschied
bis 4.5.7 allein die Frage „ist die Datei leer?". Eine abgeschnittene Datei
ist nicht leer, die mitgelieferte Vorgabe auch nicht — beide haben die heile
Zweitschrift überschrieben, in `devices.cfg` samt Schlüssel und Token der
Klimageräte, in `midea2lox.cfg` samt Zugangsdaten des Midea-Kontos.

Erneuert wird eine Zweitschrift jetzt nur noch aus einer Datei, die etwas
Eigenes trägt: vollständig geschrieben (sie endet mit einem Zeilenumbruch,
wie jede Datei, die das Plugin selbst schreibt), im Aufbau, den der Dienst
liest, und nicht zeichengenau eine mitgelieferte Vorgabe. Geschrieben wird in
eine Nebendatei, verglichen und dann umbenannt — ein direktes `cp` kappte die
Zweitschrift, bevor die neue stand; nach einem Abbruch beim Schreiben blieb
eine leere Datei. Die Meldung „Zweitschrift der Einstellungen angelegt" kam
bis 4.5.7 immer, auch wenn nichts angelegt war; jetzt steht je Datei da, was
geschehen ist.

Grenze: eine Datei, die genau an einem Zeilenende abgeschnitten wurde,
erkennt die Prüfung nur, wenn dabei einer der Pflichtschlüssel verloren ging.

### Nach einem gescheiterten Zurückstellen war auch die Sicherung weg

`postupgrade.sh` stellt die Sicherung zurück und löscht sie danach. Bis
4.5.7 löschte es sie auch dann, wenn das Zurückstellen gescheitert war — nach
dem Skript gab es weder die Einstellungen noch ihre Sicherung. Jetzt wird
jede Datei der Sicherung im Konfigordner nachgesehen; weicht eine ab, bleibt
die Sicherung liegen, und das Protokoll nennt ihren Ort.

Ohne Sicherung meldete `postupgrade.sh` „Die Einstellungen sind vorhanden
(aus der Zweitschrift)", sobald `midea2lox.cfg` nicht leer war — auch für die
Vorgabe, die der Installer gerade eingespielt hatte, und auch dann, wenn es
gar keine Zweitschrift gab. Die Meldung kommt jetzt nur noch, wenn die Datei
etwas Eigenes trägt; sonst steht dort eine Warnung.

`postinstall.sh` spielt eine Zweitschrift zurück, wenn die Einstellungen
verloren sind. Eine abgeschnittene Datei galt dort als „gültige
Konfiguration" und wurde nicht ersetzt; eine abgeschnittene Zweitschrift
wurde ungeprüft über die Vorgabe kopiert. Beides entscheidet jetzt dieselbe
Inhaltsprüfung wie in `preupgrade.sh` — sie steht wortgleich in allen drei
Hakenskripten, und der Prüfstand hält die drei Abschriften gegeneinander.

### Wie das geprüft ist

Alles in WSL/Ubuntu gemessen, **nicht** am Gerät; der Installer ist
nachgestellt (Abräumen des Konfig- und Datenordners, Einspielen der
Vorgabe), das Startskript ist eine Attrappe. Ein Prüfstand mit **20 Fällen
und 37 Prüfzeilen**: der Abbruch nach dem Abräumen, der Abbruch beim
Schreiben, der Abbruch nach dem Einspielen der Vorgabe, ein Kopieren ohne
volle Wirkung, je eine abgeschnittene Datei, der ganze Ablauf am Stück und
die Kontrollfälle. Gegen den Stand vor der Behebung sind 22 davon rot,
danach keine. Jede der zwölf Korrekturen ist einzeln in einer Kopie
zurückgebaut worden; jede macht genau die vorher benannten Zeilen rot. Die
Prüfstände der Fassungen 4.5.6 und 4.5.7 laufen unverändert weiter.

## Neu in 4.5.7

### Ein bewusst angehaltener Dienst lief nach dem Systemstart wieder

Das Plugin merkt sich in `data/plugins/Midea2Lox/soll_laufen`, ob der Dienst
laufen soll. „Dienst anhalten" entfernt die Datei, „Dienst starten" legt sie
an; der minütliche Wächter sieht seit 4.3.0 zuerst dort nach und lässt einen
angehaltenen Dienst in Ruhe.

Das Startskript tat das nur im Zweig `waechter`. Beim Systemstart — und bei
jedem `start` und `restart` — startete es bedingungslos und legte die
Merkdatei dabei gleich wieder an. Gemessen am 18.09.2026 in WSL: Merkdatei
entfernt, `daemon start` aufgerufen, danach **ein** laufender Prozess
(erwartet null) und die Merkdatei wieder da. Wer den Dienst absichtlich
anhielt, hatte ihn nach dem nächsten Neustart des LoxBerry zurück.

Seit 4.5.7 achten alle Startwege dieselbe Merkdatei. Zwei Wege setzen sie
ausdrücklich außer Kraft, und nur diese zwei:

* `postupgrade.sh` — der Start nach der Installation. Der Installer räumt
  den Datenordner und mit ihm die Merkdatei beim Upgrade ab; ohne Ausnahme
  käme nach jedem Update kein Dienst mehr hoch.
* die Oberfläche — bis dorthin kommt nur ein angemeldeter Mensch, der einen
  Knopf gedrückt oder Einstellungen gespeichert hat. Ohne Ausnahme wäre der
  Knopf „Dienst starten" nach einem „Dienst anhalten" wirkungslos.

Ein übersprungener Start ist kein Fehlschlag: das Skript sagt im Klartext,
warum es nichts getan hat, schreibt eine Zeile ins Protokoll und endet
mit 0.

### Während einer Aktualisierung startet nichts mehr

Zwischen `preupgrade.sh` und `postupgrade.sh` liegt eine Lücke von rund
einer Minute, in der der Installer den Datenordner löscht, die neuen
Dateien einspielt und die Hakenskripte durchläuft. Wer in dieser Zeit
startet — ein Systemstart, der minütliche Takt, ein Knopf in der Oberfläche
—, fährt den Dienst mit den Vorgabewerten hoch, und der nächste Schritt des
Installers zieht ihm die Dateien unter den Füßen weg.

`preupgrade.sh` legt deshalb als Allererstes
`data/plugins/Midea2Lox.upgrade_laeuft` mit der Unixzeit an — **neben** dem
Datenordner, denn den löscht der Installer mitsamt Inhalt. Solange die Marke
gilt, startet das Startskript nicht. Nur eine Marke, die höchstens eine
Stunde alt ist, zählt: eine abgebrochene Installation darf den Dienst nicht
für immer stilllegen. Ältere, unlesbare und in der Zukunft liegende Marken
gelten nicht. Lässt sich die Uhr nicht lesen, fällt die Prüfung
**geschlossen** aus — dann gilt die Marke.

`postupgrade.sh` startet am Ende mit beiden Ausnahmen und entfernt die Marke
erst **danach**. Umgekehrt bliebe zwischen „Marke weg" und „gestartet" ein
Fenster, in dem ein Minutentakt weder Marke noch Dienst sieht und einen
eigenen startet. `uninstall` räumt die Marke weg.

Gemessen, ob in der Lücke überhaupt etwas anläuft — in beiden Lagen:

* Im Regelfall nicht. Der Minutentakt steigt aus, sobald
  `data/plugins/Midea2Lox` fehlt, und der Installer hat es gerade gelöscht.
* Überlebt der Merker die Lücke aber doch, dann schon. Der Prüfstand der
  Upgradelücke stellt genau das her: 4.5.6 fuhr dort einen Dienst mit der
  **Vorgabekonfiguration** hoch — Präfix `Midea2Lox` statt des
  eingestellten —, und nach dem Update liefen zwei Bindungen statt einer.
  Mit 4.5.7 bleibt es bei null Prozessen in der Lücke und genau einem
  danach, mit dem zurückgespielten Präfix.

Die Marke deckt außerdem die Wege ab, die der Minutentakt gar nicht sieht:
Systemstart mitten im Update, ein Aufruf des Startskripts von Hand, ein
Knopf in der Oberfläche.

### Die Oberfläche behauptet keinen Start mehr, den es nicht gab

Weil ein übersprungener Start mit 0 endet, hätte die Oberfläche während
einer Aktualisierung „Der Dienst wurde neu gestartet" gemeldet. Sie fragt
die Marke jetzt selbst — mit derselben Frist wie das Startskript — und sagt
stattdessen, dass gerade eine Aktualisierung läuft. Im Reiter *Test* stehen
zwei neue Zeilen: *Soll der Dienst laufen?* und *Läuft gerade eine
Aktualisierung?*

### Wie das geprüft ist

Alles in WSL/Ubuntu gemessen, **nicht** am Gerät; paho, msmart und requests
sind Attrappen, es gibt weder Broker noch Klimagerät. Ein Prüfstand mit
**68 Prüfzeilen** in fünf Gruppen: der Wille bei `start`, ohne Argument, bei
`restart`, `waechter`, `stop` und im Minutentakt; die Marke frisch, alt, aus
der Zukunft, leer, unlesbar und ohne lesbare Uhr; der ganze Upgrade-Ablauf
am Stück samt Lücke; die beiden Wege der Oberfläche; die zwei Zeilen im
Reiter Test. Gegen das veröffentlichte Archiv 4.5.6 sind 20 davon rot, gegen
4.5.7 keine. Jede der zwölf Korrekturen ist außerdem einzeln in einer Kopie
zurückgebaut worden; jede macht genau die vorher benannten Zeilen rot.

## Neu in 4.5.6

### Ein Dienst ohne PID-Datei überlebte Update, Neustart und Deinstallation

`stop` im Startskript beendete nur den Prozess, dessen Nummer in
`data/plugins/Midea2Lox/dienst.pid` stand. Lief ein Dienst ohne diese Datei
— am Startskript vorbei gestartet, oder die Datei war verloren —, meldete
`stop` „Midea2Lox laeuft nicht" und ließ ihn stehen. Nachgestellt in WSL mit
den echten Hakenskripten in der Reihenfolge des Installers (17.09.2026): der
alte Dienst überlebte `preupgrade.sh` und hielt den UDP-Port, der neue
meldete „Socket konnte nicht gebunden werden" und endete, und der minütliche
Wächter gab nach fünf Versuchen auf — während der alte Prozess weiter
Herzschläge schickte und `status/dienst` 0 meldete. Derselbe Dienst blieb
beim Neustart über die Oberfläche und nach dem Deinstallieren übrig.

`stop` sucht jetzt zusätzlich jeden Prozess, der genau dieses Programm
ausführt: er gehört dem Dienstbenutzer (als root aufgerufen `loxberry`), das
erste Argument ist ein Python-Interpreter, und das zweite ist, gegen den
Arbeitsordner des Prozesses aufgelöst, genau `midea2lox.py` im eigenen
Datenordner. Ein Teilwort der Befehlszeile genügt nicht. Ein solcher Prozess
bekommt SIGTERM und fünf Sekunden Zeit; SIGKILL folgt nur, wenn seine
Befehlszeile dann noch dieselbe ist. Das wirkt in `preupgrade.sh`, in
`postupgrade.sh` und beim Neustart über die Oberfläche. `uninstall` hält den
Dienst jetzt ebenfalls über das Startskript an; der bisherige Weg über die
PID-Datei bleibt als Rückfall, falls das Startskript fehlt.

Gemessen in WSL, nicht am Gerät, in 11 Fällen mit 28 Prüfzeilen: vor der
Änderung 10 rot, danach alle grün. Stehen bleiben, wie sie sollen: `tail` auf
die Datei, `python3 -c` mit dem Dateinamen als Argument, dasselbe Programm in
einem Nachbarordner und unter einer anderen Wurzel, und ein Prozess eines
anderen Benutzers.

### Das Startskript meldete Erfolg, auch wenn der Dienst nicht hochkam

Am Ende von `daemon/daemon` stand ein nacktes `exit 0`. `start` prüft seit
4.3.0 die Wirkung — es wartet zwei Sekunden und sieht nach, ob der Prozess
noch lebt — und endet in `start_dienst` mit 1, wenn nicht; dieser Wert wurde
eine Zeile später weggeworfen. Gemessen in WSL (17.09.2026) mit einem
Programm, das sofort aufgibt: Ausgabe „FEHLER: Midea2Lox wurde gestartet,
lief aber nach zwei Sekunden nicht mehr", Rückgabewert **0**. Die Oberfläche
fragt genau diesen Wert ab (`mi_dienst()` in `mi_lib.php`) und meldete
darauf „Der Dienst wurde neu gestartet".

`start`, `restart` und `waechter` geben jetzt weiter, was `start_dienst`
gemessen hat; `stop` und ein laufender `status` bleiben bei 0, ein
gestoppter `status` und ein unbekanntes Argument bei 1. Die Oberfläche
meldet in derselben Lage jetzt `DIENST_FEHLGESCHLAGEN`. Der Kommentar in
`mi_lib.php`, der bis 4.5.5 das Gegenteil behauptete („daemon/daemon … endet
mit 1"), ist berichtigt.

`postupgrade.sh` startet den Dienst am Ende und warf den Rückgabewert
ebenfalls weg (`>/dev/null 2>&1`). Es sieht ihn jetzt an und schreibt
entweder `<OK> Midea2Lox laeuft.` oder die Ausgabe des Startskripts mit
`<WARNING>` ins Installationsprotokoll — das Einzige, was der Anwender von
den Hakenskripten je zu sehen bekommt.

### Die PID-Datei wurde nur am Dateinamen gegengeprüft

Für Dienste **ohne** PID-Datei erkennt 4.5.6 den eigenen Prozess pfadgenau
(siehe oben). Für die Nummer **aus** der PID-Datei stand daneben eine
zweite, losere Prüfung: es genügte, dass irgendein Argument der
Befehlszeile `midea2lox.py` hieß. Gemessen in WSL mit der Nummer eines
fremden Prozesses in der PID-Datei: `tail -f ./midea2lox.py` im Datenordner,
`python3 -c '…' ./midea2lox.py`, ein gleichnamiges Programm im
Nachbarordner und `tail ./midea2lox.py -f` wurden alle als laufender Dienst
gemeldet — im Startskript und in der Oberfläche. Prozessnummern werden
wiederverwendet, und die Oberfläche bietet einen Stopp-Knopf.

Beide Stellen fragen jetzt dasselbe: erstes Argument ein Python-Interpreter,
zweites Argument gegen den Arbeitsordner des Prozesses aufgelöst genau
`data/plugins/Midea2Lox/midea2lox.py`. Der **Benutzer** wird dabei
absichtlich nicht geprüft — die Nummer stammt aus dem eigenen Datenordner,
und eine zusätzliche Bedingung hätte einen laufenden Dienst als gestoppt
angezeigt und den Wächter eine zweite Ausfertigung starten lassen. Geprüft
ist das in beide Richtungen: als root mit gefundenem und mit nicht
auffindbarem Dienstbenutzer meldet `status` weiter „läuft".

Dieselbe lose Prüfung stand in den Rückfallwegen von `preupgrade.sh` und
`uninstall` — den Wegen, die greifen, wenn das Startskript fehlt. Dort war
sie gefährlicher, denn dort folgt ein `kill`. Beide sind umgestellt.

### `kill -9` ohne zweiten Blick auf die Befehlszeile

In denselben Rückfallwegen stand `kill`, dann Warten, dann `kill -9` — ohne
noch einmal nachzusehen, wem die Nummer inzwischen gehört. Nachgestellt mit
einem Prozess, der beim SIGTERM seine Befehlszeile wechselt (`execv` auf
`sleep`), die Nummer aber behält: bis 4.5.5 traf das `kill -9` das fremde
Programm. Vor jedem Tötungsschritt wird die Befehlszeile jetzt erneut
geprüft; `uninstall` meldet außerdem nicht mehr „Dienst beendet", ohne
nachgesehen zu haben, sondern nennt einen überlebenden Prozess mit seiner
Nummer.

### Eine Fehlerzeile aus `/proc`, die niemand abstellen konnte

`tr '\0' '\n' < "/proc/$1/cmdline" 2>/dev/null` sieht aus, als wäre der
Fehlerkanal stillgelegt. Die Schale führt Umleitungen aber von links nach
rechts aus: scheitert das Öffnen der Datei, ist `2>/dev/null` noch nicht in
Kraft, und `/proc/<pid>/cmdline: No such file or directory` steht in der
Ausgabe. Das trat auf, sobald in der PID-Datei die Nummer eines beendeten
Prozesses stand — also nach jedem unsauberen Ende des Dienstes — und landete
so auch im Installations- und im Deinstallationsprotokoll. Gemessen in WSL
mit beiden Formen nebeneinander. Im Startskript ist die Stelle mit der losen
Prüfung entfallen, in `preupgrade.sh` und `uninstall` steht die Umleitung
jetzt vor der Eingabe.

### Der Wächter zählte einen laufenden Dienst weg

Fehlte die PID-Datei, während der Dienst lief, sah `start` nur die fehlende
Datei und startete eine zweite Ausfertigung. Die kam wegen des belegten
UDP-Ports nicht hoch; der minütliche Wächter schrieb fünfmal „Neustart ohne
Wirkung" und danach „aufgegeben" — über einen Dienst, der die ganze Zeit
lief und weiter Werte lieferte.

`start` sucht jetzt zuerst nach genau diesem Fall. Findet es **einen**
eigenen Prozess ohne PID-Datei, trägt es dessen Nummer nach, startet nichts
und beendet nichts, und meldet das einmal — im Plugin-Protokoll und über den
Systemlogger, mit dem Hinweis, dass dieser Prozess die Dateien ausführt, mit
denen er gestartet wurde, und ein „Dienst neu starten" in der Oberfläche die
neue Fassung holt. Finden sich **mehrere**, wird nichts angefasst und der
Doppelbetrieb gemeldet; eine Nummer davon nachzutragen würde ihn zudecken.
`status` nennt einen solchen Prozess jetzt ebenfalls, ohne etwas zu ändern.

Beendet wird an dieser Stelle absichtlich nicht: ein Wächter, der einen
Dienst abschießt, der Werte liefert, ist schlimmer als der Zustand, den er
beheben soll. Der Weg zum Beenden ist ausdrücklich — `stop` und `restart`
räumen solche Prozesse ab, und `preupgrade.sh` ruft `stop`. Gemessen in
beide Richtungen: mit dem Nachtragen endet das Karussell beim ersten Takt
(ein Dienst, Zähler fort, sechs Takte hintereinander ruhig); ohne es läuft
es bis „aufgegeben". Ein zweiter Dienst entsteht in keinem der Fälle.

Die Zeile des Wächters heißt deshalb nicht mehr „Dienst lief nicht —
Neustart", sondern „status meldete den Dienst nicht als laufend —
Startversuch": was daraus wurde, schreibt das Startskript selbst.

### Beim Systemstart gehörten Datenordner und Merkdatei root

`daemon/daemon` läuft in zwei Rollen: beim Systemstart als root (es liegt
unter `system/daemons/plugins/`), im Betrieb als `loxberry` — so rufen es
die Oberfläche und der minütliche Wächter. Angelegt hat es im root-Zweig
Protokollordner, Datenordner und die Merkdatei `soll_laufen`, und übereignet
hat es davon nur die PID-Datei. Was root anlegt, gehört root; `loxberry`
kann es danach weder überschreiben noch entfernen. Betroffen wäre vor allem
`soll_laufen`: ohne sie zu löschen lässt sich der Dienst über die Oberfläche
nicht anhalten, der Wächter startet ihn binnen einer Minute wieder.

Alles, was das Skript unter `data/` und `log/` anlegt, wird jetzt dem
Dienstbenutzer übereignet. Gemessen ist der Aufruf, nicht der
Eigentümerwechsel: der Prüfbenutzer in WSL ist nicht root. Die Messung
benutzt eine `chown`-Attrappe auf dem Suchpfad, die ihre Argumente
mitschreibt — bis 4.5.5 genau ein Aufruf (die PID-Datei), jetzt
Protokollordner, Datenordner, Merkdatei und PID-Datei. Ohne root wird
weiterhin kein `chown` gerufen.

### Wie das geprüft ist

Alles in WSL/Ubuntu gemessen, **nicht** am Gerät; paho, msmart und requests
sind Attrappen, der root-Zweig ist über eine `id`-Attrappe nachgestellt.
Zwei Prüfstände mit zusammen 112 Prüfzeilen: 28 zum Dienst ohne PID-Datei,
84 zu Rückgabewerten, Erkennung, Wächter, Rückfallwegen und Eigentümer.
Gegen das veröffentlichte Archiv 4.5.5 sind 42 der 84 rot, gegen 4.5.6 keine.
Jede der sechzehn Korrekturen ist außerdem einzeln in einer Kopie
zurückgebaut worden; jede macht genau die vorher benannten Zeilen rot.

## Neu in 4.5.5

Dieser Abschnitt ist am 17.09.2026 nachgetragen worden — er fehlte bei der
Veröffentlichung. Was hier steht, stammt aus dem Vergleich der
veröffentlichten Archive 4.5.4 und 4.5.5, Eintrag für Eintrag: acht Dateien
unterscheiden sich, davon `plugin.cfg`, `release.cfg` und `prerelease.cfg`
nur in der Fassungsnummer.

### Die Fassungsnummer in der Kopfzeile fehlte, je nach Einstieg

`LBSystem::pluginversion()` ohne Argument beantwortet die Frage nicht aus
dem eigenen Ablageort, sondern aus dem zuerst eingebundenen Skript. Am Gerät
gemessen (17.09.2026): aus einem fremden Einstieg heraus kam `NULL` zurück,
mit dem Ordnernamen die installierte Fassung. Beide Stellen —
`index.php` für die Kopfzeile und `mi_lib.php` für den Reiter Test — fragen
seither mit `basename(__DIR__)`; installiert liegt diese Datei unter
`webfrontend/htmlauth/plugins/<ordner>/`.

### `REQUEST_METHOD` gibt es unter der Kommandozeile nicht

Drei Stellen in `index.php` lasen `$_SERVER['REQUEST_METHOD']` unmittelbar:
der Vorlagen-Download, „Einstellungen sichern" und „Einstellungen
zurückspielen". Unter der PHP-Kommandozeile ist der Schlüssel nicht
gesetzt, und jede Prüfung, die die Seite dort durchläuft, meldete eine
Beanstandung, die es auf dem Webserver nicht gibt. Gelesen wird jetzt mit
`isset()` davor — so, wie `mi_wachposten()` in `mi_lib.php` es schon tat. Am
Verhalten im Browser ändert sich nichts.

### Sprachdateien neu sortiert, kein Schlüssel geändert

In `language_de.ini` und `language_en.ini` sind 21 Schlüssel an das
Dateiende gewandert. Nachgezählt: vorher wie nachher **503** Schlüssel je
Sprache, keiner hinzugekommen, keiner fortgefallen, kein Wert geändert.

### Ein Platzhalter im Kommentar

Im Kopfkommentar von `cron/cron.01min` stand `REPLACELBPDATADIR` als
Beispiel. Der Installateur ersetzt diese Zeichenfolge überall in der Datei,
auch im Kommentar; der Satz erklärte danach etwas anderes als gemeint. Er
nennt den Platzhalter jetzt nicht mehr beim Namen.

## Neu in 4.5.4

Vier Berichtigungen, alle am Gerät gemessen — und eine davon nimmt eine
Aussage zurück, die seit 4.3.2 in dieser README stand.

### Retain wird jetzt je Thema entschieden

Bis 4.5.3 ging **jede** Veröffentlichung zurückbehalten hinaus. Am Broker
gemessen (13.09.2026): fünf retained Themen unter `Midea2Lox/#` — und
**vier davon waren das Lebenszeichen**.

Der Hausstandard seit 03.09.2026 trennt: **Zustände** zurückbehalten,
**Messwerte mit Zeitbezug** nicht, das **Lebenszeichen nie**. Die Begründung
für das Lebenszeichen ist die wichtigste: zurückbehalten meldete es nach
einem Neustart des Miniservers sofort wieder „läuft" — auch dann, wenn der
Dienst längst tot ist. Ein Lebenszeichen, das den eigenen Tod überlebt, ist
keines.

Ohne Retain gehen jetzt hinaus: `status/ts`, `status/zaehler`, `status/ok`,
`status/dienst` sowie `indoor_temperature`, `outdoor_temperature`,
`indoor_humidity`, `total_energy_usage`, `current_energy_usage` und
`real_time_power_usage`. Alles Übrige bleibt zurückbehalten. Die
Themen-Tabelle im Reiter MQTT führt die Angabe jetzt als eigene Spalte.

Dienst und Oberfläche führen dieselbe Liste an zwei Orten — damit sie nicht
auseinanderlaufen, hält eine neue Prüfzeile im Reiter Test sie gegeneinander.

### Die Abo-Prüfzeile sah in der falschen Datei nach

Sie las `config/system/subscriptions.json`. Am Gerät war das eine Leiche vom
28.08. mit fünf fremden Einträgen; die Liste, die das Gateway heute führt,
ist `mqttgateway.json` mit 52. Jetzt wird die erste lesbare der beiden
genommen — eine feste Entscheidung für eine wäre die nächste Wette auf eine
LoxBerry-Fassung.

Und sie kennt einen zweiten Weg: steht unser Thema nicht in der Liste des
Anwenders, aber unsere mitgelieferte Datei stimmt, ist das ebenfalls ein
Haken — denn das Gateway liest sie.

### Der Installateur liest die Abo-Datei nicht, das Gateway schon

`sbin/plugininstall.pl` enthält den Namen `mqtt_subscriptions` **kein
einziges Mal**; er kopiert die Datei nur. Das Einlesen macht allein das
Gateway — siehe den berichtigten Abschnitt weiter unten.

### Die Loxone-Vorlage baute einen leeren virtuellen Eingang

Ein Fehler von mir, seit 4.5.0 veröffentlicht. `mi_automatik_werte()` führt
`automatik/grund` bewusst mit `null` als Vorlage — ein Satz gehört in keinen
virtuellen Eingang, genau wie `operational_mode`. Die Geräte-Schleife prüft das,
die Status-Schleife nicht: sie baute daraus einen `VirtualInHttpCmd` mit leerem
`Signed`, `MinVal`, `MaxVal` und `Unit`. Beim Rendern unter 7.4 und 8.4 stand
dreimal „Trying to access array offset on value of type null“ im Protokoll.
Die erzeugte Vorlage hat jetzt sieben statt acht Eingänge, keinen leeren davon.

## Neu in 4.5.3

**Der Grund einer abgelehnten Broker-Anmeldung stand nur unter paho 1.x im
Klartext.** `on_connect` kannte die Rückmeldecodes 1 bis 5 aus MQTT 3.1.1.
Dieser Dienst legt den Client aber mit `CallbackAPIVersion.VERSION2` an, sobald
paho 2.x vorliegt — und dort kommen dieselben Fälle als Ursachencodes von
MQTT 5 an (132 bis 136). Im Protokoll stand dann „Ungueltiger Rueckgabecode
135" statt „Nicht autorisiert": die Zahl statt des Grundes, ausgerechnet bei
falschen Zugangsdaten.

Aufgefallen ist es nicht im Betrieb, denn im Venv dieses Plugins steckt heute
paho **1.6.1** (am Gerät gemessen, 11.09.2026). Die paho-Fassung hängt an der
Python-Umgebung jeder Linie einzeln; im selben Haus laufen 1.6.1 und 2.1.0
nebeneinander. Eine Linie kann sich also nicht darauf verlassen, welche
Zählweise ankommt — die Tabelle kennt jetzt beide.

Geprüft mit `Werkzeuge/connack_klartext_pruefen.py`, das den Rückruf aus der
Datei schneidet und beide Zählweisen durchspielt: gegen 4.5.3 grün (15 von 15),
gegen 4.5.2 rot an genau den Codes 134 und 135. **Am Verhalten ändert sich
nichts** — abgelehnt wurde vorher wie nachher, nur der Grund ist jetzt lesbar.

## Neu in 4.5.2

- **Nur Schreibweise.** Die Sprachdateien führten für sichtbare Zeichen
  noch HTML-Entitäten (`&mdash;`, `&auml;`, `&bdquo;`); jetzt stehen dort die
  Zeichen selbst — in dieser Fassung **10** Stück. Das ist der Hausbeschluss
  vom 14.08.2026: mit direkten Zeichen darf `htmlspecialchars` folgenlos
  zweimal laufen, und die Doppelmaskierung fällt als Fehlerklasse weg.
  `&nbsp;` und `&shy;` bleiben Entität (unsichtbares Zeichen im Quelltext ist
  eine Wartungsfalle), ebenso die bedeutungstragenden `&amp;`, `&lt;`, `&gt;`,
  `&quot;` und `&apos;`. **Am Verhalten ändert sich nichts.**

## Neu in 4.5.1

- **Das Auswahlfeld zeichnet seinen Pfeil selbst.** Bis 4.5.0 kam er von der
  Oberfläche des LoxBerry. Am 05.09.2026 am Gerät gemessen (LoxBerry 4.0.0.15,
  `system/css/components.css`): deren Regel `.lb-content select`
  gibt es erst seit der neuen Oberfläche, und jede eigene Feldregel mit der
  Kurzform `background:` löscht sie wieder. Darauf soll sich eine
  Plugin-Oberfläche nicht verlassen (`Regeln/04`). Sonst ist an dieser
  Fassung nichts geändert.

### Der Dienst konnte sein Protokoll verlieren, ohne dass es auffiel

`log/plugins` liegt auf einer Ramdisk (`/dev/zram0`). Wird sie geleert — beim
Neustart, durch LoxBerrys `log_maint`, oder von Hand —, ist die Datei fort. Ein
`RotatingFileHandler`, der sie beim Start **einmal** geöffnet hat, schreibt
danach bis zum nächsten Neustart in einen gelöschten Inode: keine
Fehlermeldung, keine Datei, kein Hinweis. Auch die Rotation greift dann nicht
mehr.

Diese Fassung benutzt deshalb `WachsameRotation` in `data/midea2lox.py` — einen
umlaufenden Handler, der vor jeder Zeile Gerätenummer und Inode vergleicht und
nötigenfalls neu öffnet. Die Standardbibliothek hat für den einen Fall den
`WatchedFileHandler` und für den anderen den `RotatingFileHandler`, aber
nichts, was beides kann; deshalb die eigene Klasse.

Auf dem LoxBerry geeicht, vier Prüfungen und in beide Richtungen: schreiben,
nach dem Löschen weiterschreiben, Umlauf bei Überlänge, nach dem Umlauf erneut
löschen. Mit dem alten Handler ist die Zeile nach dem Löschen verloren und
bleibt es, mit dem neuen steht sie in der wieder angelegten Datei. Auf einem
Windows-Arbeitsplatz lässt sich das nicht messen — dort kann eine offene Datei
gar nicht gelöscht werden.

Aufgefallen ist die Bauart am Heimkino-Plugin, dessen Dienst sieben Stunden
ohne Protokolldatei lief, und am laufenden Gerät belegt: der
Midea2Lox-Dienst hielt `midea2lox.log (deleted)` offen, während unter
demselben Namen längst eine neue Datei fortgeschrieben wurde — von außen sah
das Plugin gesund aus. Elf Linien tragen dieselbe Bauart; alle elf sind am
06.09.2026 nachgezogen worden.

## Was 4.5.0 bringt

**Das Plugin hört jetzt zu.** Bis 4.4.0 hat der Dienst ausschließlich
gesendet; neu ist ein MQTT-Abo und daraus eine Automatik, die die
Solltemperatur verschiebt, wenn der Strom gerade günstig ist oder die
eigene Anlage mehr liefert, als das Haus braucht.

### Es holt die Preise nicht selbst — mit Absicht

Das Abrufen von Spotpreisen ist im LoxBerry-Bestand bereits dreimal gebaut,
geprüft und veröffentlicht: **Spotpreis-aWATTar**, **Spotpreis-Tibber**
und **Spotpreis-Octopus**. Diese Plugins bringen Zugangsdaten, Morgenpreise,
Rangfolge, Zeitfenster und eine vollständige Regelmaschine mit und
veröffentlichen alles über MQTT. Den PV-Überschuss kennt die
**Einspeisebremse** und veröffentlicht ihn ebenso.

Ein vierter Abruf im Midea-Plugin wäre eine zweite Stelle zum Pflegen, ein
zweiter Satz Zugangsdaten und eine zweite Abrufgrenze. Midea2Lox abonniert
deshalb, was ohnehin auf dem Broker liegt:

| Feld | übliches Thema |
|---|---|
| Preissignal | `spot_awattar/regel/1/aktiv` oder `tibber/regel/1/aktiv` |
| PV-Überschuss | `einspeisebremse/ueberschuss` (in Watt) |

Beide Felder sind freiwillig. Ein leeres Feld heißt: diese Quelle wird
nicht benutzt. Die Automatik greift, sobald **eine** von beiden zutrifft.

### Was sie am Gerät tut

Die Verschiebung wirkt **je nach Betriebsart** in die sinnvolle Richtung:
beim Kühlen wird der Sollwert gesenkt (vorkühlen), beim Heizen angehoben
(vorwärmen). Betriebsarten ohne Sollwert werden übersprungen. Ober- und
Untergrenze sind einstellbar; darüber hinaus klemmt der Dienst ohnehin auf
die Grenzen, die das Gerät selbst nennt.

Auf Wunsch schaltet die Automatik zusätzlich Turbo ein oder das Gerät
selbst an. Beides steht ab Werk auf **aus**.

### Die drei Zusagen, auf die es ankommt

1. **Sie macht nur rückgängig, was sie selbst getan hat.** Ein Gerät,
   das Sie eingeschaltet vorgefunden haben, schaltet sie nicht aus. Gemessen.
2. **Handbetrieb hat Vorrang — und wird nicht rückabgewickelt.** Jeder
   Befehl aus Loxone oder vom Reiter Test setzt die Automatik für die
   eingestellte Sperrzeit aus; eine reine Statusabfrage nicht. Dabei stellt
   sie den Sollwert zurück, **schaltet aber nicht**: ein Gerät, das Sie
   gerade eingeschaltet haben, würde sie sonst Sekunden später wieder
   ausschalten. Bleibt das Signal dagegen einfach aus, ist niemand da, der
   etwas anderes wollte — dann schaltet sie zurück. Gemessen.
3. **Im Zweifel lässt sie los.** Kommt ein Signal nicht mehr nach, ist es
   unlesbar oder älter als die eingestellte Höchstdauer, gilt es als nicht
   vorhanden, und der vorgefundene Zustand wird wiederhergestellt. Gemessen.

### Ab Werk aus

`auto_ein` steht auf 0. Eine Funktion, die von sich aus in ein Klimagerät
greift, wird nicht durch ein Update eingeschaltet. Tragen Sie zuerst die
Themen ein, sehen Sie im Reiter **Test** nach, ob wirklich etwas ankommt —
dort stehen drei neue Zeilen dafür —, und schalten Sie sie erst dann ein.

### Was das Plugin selbst veröffentlicht

Vier neue Themen, damit in Loxone sichtbar ist, was die Automatik tut:
`automatik/aktiv`, `automatik/gesperrt`, `automatik/geraete` und
`automatik/grund` (Klartext). Die ersten drei stehen auch in der erzeugten
Loxone-Vorlage für die virtuellen Eingänge; `automatik/grund` ist ein
Satz und bekommt deshalb keinen virtuellen Eingang.

### Nebenbei behoben

Eine Protokollzeile nannte die Statusabfrage noch mit Komma
(`<ID>,status`) — ein Überbleibsel des Trennzeichen-Befunds aus 4.4.0.

## Was 4.4.0 bringt

Diese Fassung behebt Befunde einer vollständigen Durchsicht. Zwei davon
haben beim Anwender wirklich etwas kaputtgemacht.

### Die erzeugte Befehlsvorlage schaltete nichts

Die Vorlage für den virtuellen Ausgang und die ganze Anleitung schrieben den
Befehlstext als `<Nummer>,<Befehl>` — mit **Komma**. Der Dienst zerlegt das
Datagramm aber an **Leerzeichen** und sucht die Gerätenummer argumentweise;
ein Komma dazwischen macht daraus ein einziges Argument, das keine reine
Ziffernfolge ist. Am laufenden Dienst gemessen: `missing device_id`, und
keiner der 27 Befehle je Gerät hat je etwas geschaltet. Der Knopf *Senden* im
Reiter Test arbeitete die ganze Zeit richtig — er benutzt das Leerzeichen.

**Wer die alte Vorlage importiert hat, muss sie neu erzeugen und neu
importieren.** Wer die virtuellen Ausgänge von Hand mit einem Leerzeichen
angelegt hat, ist nicht betroffen.

### Der Dienst galt als tot, während er lief

`daemon/daemon` schrieb im root-Zweig die falsche Prozessnummer in die
PID-Datei: das `&` beendete die ganze UND-Liste statt nur den `nohup`-Aufruf,
und `$!` lieferte damit die Hüllschale statt `python3`. Gemessen unter bash
5.3: in der Datei stand 4077, das arbeitende `python3` war 4080. Folge:
*Dienst gestoppt* bei laufendem Dienst, ein Neustartversuch pro Minute,
Aufgabe nach fünf — und `stop`, Update und Deinstallation erreichten den
Prozess nie mehr.

### Weiter behoben

* **Die Baustein-Liste war nicht 1:1 nachbaubar.** Der ODER-Baustein, auf den
  die Benachrichtigungszeile verwies, fehlte als eigene Zeile; und das Alter
  des Lebenszeichens ist ein analoger Sekundenwert, der ohne
  Schwellwertschalter gar nicht an ein ODER passt. Beide Zeilen sind jetzt da.
* **Eine Sicherung ohne alle Schlüssel setzte den Rest still auf die
  Werksvorgabe** — das hinterlegte Midea-Kennwort war danach weg. Jetzt bleibt
  unverändert, was nicht in der Datei steht, und die Seite sagt, welche
  Schlüssel das waren.
* **Das Deinstallieren ließ die Zweitschriften liegen**, in denen Kennwort und
  Gerätetoken stehen: abgeräumt wurde ein Dateiname, den niemand schreibt.
* **Ein Aktualisierungsversuch ohne Internet machte ein laufendes Plugin
  tot.** Die virtuelle Umgebung wird jetzt beiseitegelegt statt weggeworfen
  und bei einem Fehlschlag zurückgerollt.
* **MQTT wurde genau einmal verbunden.** Kam der Dienst nach einem Neustart
  vor dem Broker hoch, sendete er bis zum nächsten Dienstneustart über HTTP —
  mit anderen Zielnamen, also stumm in Loxone. Jetzt baut der Netzwerkfaden
  die Verbindung selbst wieder auf.
* **Der Sendeweg blockierte die Ereignisschleife.** Schwieg der Miniserver,
  stand der Empfang, und der Herzschlag alterte über seine Grenze hinaus —
  roter Herzschlag bei kerngesundem Dienst.
* **Ein einziges großes UDP-Paket konnte das Protokoll wegrotieren.** Es gibt
  jetzt eine Längengrenze, und ein zu langes Paket wird gemeldet, nicht
  stillschweigend verarbeitet.
* **„Der Dienst wurde neu gestartet“ war eine Behauptung**, kein Befund: der
  Rückgabewert des Startskripts wurde geholt und weggeworfen.
* **Die Gerätenummer** darf jetzt überall 10 bis 19 Ziffern haben — dieselbe
  Grenze wie im Dienst. Die Oberfläche nahm vorher 6 bis 20 an, und die
  Beispielnummer hatte neun.
* Dazu: ein `#`-Abonnement im Gateway wird als Treffer erkannt; Zugangsdaten
  gehen durch dieselbe Positivliste wie alles andere; zwei Vorgänge in einer
  Anfrage werden abgewiesen statt beide ausgeführt; ungültiges UTF-8 in der
  Gerätedatei lässt den Namen nicht mehr verschwinden; Protokollzeitstempel
  tragen Jahr und Sekunden.

## Was 4.3.0 bringt

Diese Fassung behebt fünf Stellen, an denen das Plugin still das Falsche tat,
und ergänzt sechs Funktionen. Alles Schwere ist gemessen; was nicht gemessen
werden konnte, steht unten unter *Offene Punkte*.

### Behoben

* **Der Knopf „Einstellungen sichern" lieferte eine leere Seite.**
  `index.php` rief `mi_cfg()` ohne Argumente auf; die Funktion verlangt zwei.
  Gemessen unter PHP 7.4.33 und 8.4.24: `ArgumentCountError`, Rückgabewert
  255, 0 Byte Ausgabe — über einen Webserver HTTP 500. Auf dem Gerät steht
  `display_errors` aus, es gab also nicht einmal einen Text zum Suchen.
* **Das Zurückspielen wurde vom nächsten Speichern rückgängig gemacht.**
  Nach dem Schreiben wurde die Konfiguration nicht neu gelesen, und die
  Erfolgsmeldung landete in einer Variablen, die nirgends ausgegeben wird.
  Die Seite sah danach aus wie vorher; wer daraufhin „Speichern" drückte,
  schrieb alles zurück — außer dem Kennwort, das aus der Sicherung stehen
  blieb. Genau die halb zurückgespielte Konfiguration, die der Code an
  anderer Stelle mit großem Aufwand verhindert.
* **Ein einziges UDP-Paket, das kein UTF-8 war, beendete den Dienst.**
  Die Umwandlung stand vor der Absicherung. Nachgestellt mit einem echten
  Socket: das erste Paket wurde verarbeitet, das zweite tötete den Dienst,
  das dritte kam nie an — und im Protokoll stand kein Grund. Der Empfang
  läuft jetzt über einen Datagramm-Endpunkt mit Warteschlange; ein
  unbrauchbares Paket wird gemeldet und verworfen.
* **Die Gerätesuche starb an dem Fall, für den sie geschrieben war.**
  `discover.py` fragte einen gerade erst angelegten Abschnitt nach dem
  Schlüssel `token`; `RawConfigParser` wirft dort `NoOptionError`. Das nackte
  `except` fing ihn und beendete das Skript **vor** den beiden
  Schreibbefehlen — `devices.cfg` wurde nie geschrieben, auch nicht für die
  Geräte, die vorher schon gefunden waren. Betroffen war jedes V2-Gerät und
  jedes V3-Gerät ohne Wolkenantwort.
* **Die eingetragenen Zugangsdaten und die Region erreichten `msmart-ng`
  nicht.** `MideaUser`, `MideaPassword` und `region` kamen im ganzen
  `data/`-Baum kein einziges Mal vor, während vier Stellen des Plugins
  sagten, sie würden für die Gerätesuche gebraucht. Sie werden jetzt
  übergeben — und die Regionsliste ist vorher auf das gebracht worden, was
  `msmart-ng` überhaupt kennt (siehe unten).

Dazu: fehlendes Formularmerkmal an allen Formularen, ungeprüfte Werte in der
Sicherungsdatei, ein Wiederholungszähler, den Auffrischen und Anwenden sich
teilten, eine Bedingung, die wegen des Operatorrangs vor jedem Setzbefehl ein
überflüssiges Auffrischen auslöste, `rate_select`, das nie funktionieren
konnte, die Lüfterstufe `Full`, die als `Max` zurückkam, und ein Gerät, das
bei mitgesendeter IP ohne Token angesprochen wurde.

### Neu

* **Abfragetakt.** Das Plugin war rein reaktiv: ohne ein UDP-Paket aus Loxone
  passierte nichts. Jetzt gibt es ein Feld *Abfragetakt* — **ab Werk 0, also
  aus**, damit eine bestehende Anlage nicht die doppelte Last bekommt.
* **Lebenszeichen.** Vier Themen: `status/ok`, `status/ts`, `status/zaehler`
  und `status/dienst`. Ein virtueller Eingang behält seinen letzten Wert;
  ohne Lebenszeichen sieht ein toter Dienst in der App aus wie ein ruhiger.
  `status/dienst` misst der minütliche Cron-Lauf, nicht der Dienst selbst —
  ein Dienst, der seinen eigenen Tod melden soll, ist der falsche Zeuge.
* **Die Sicherung trägt den Aktionstoken.** Sie enthält jetzt auch die
  Geräteliste samt `token` und `key` je Gerät. Ohne sie standen nach dem
  Zurückspielen alle Felder richtig, und man musste trotzdem neu suchen
  lassen — die Datei war für ihren eigentlichen Zweck, den Umzug, wertlos.
  **Damit trägt sie ein Geheimnis; der Warnkasten am Knopf sagt das.**
* **Zweite Loxone-Vorlage für die Befehle.** Bisher erzeugte das Plugin nur
  die virtuellen Eingänge. Jetzt gibt es einen zweiten Knopf für den
  virtuellen Ausgang samt allen 27 Befehlen.
* **Die Themenliste ist vollständig.** Der Dienst sendet 28 Werte je Gerät;
  die Tabelle nannte 7. Alle 28 stehen jetzt im Reiter MQTT, gegliedert nach
  Grundwerten, Komfort und Energie — die drei Energiewerte waren nirgends
  dokumentiert.
* **Schalten aus dem Reiter Test**, mit Trockenlauf. Der Befehl geht über
  denselben Weg wie ein Befehl aus Loxone; was hier funktioniert,
  funktioniert dort.

Dazu: eigene Bezeichnung je Gerät, einstellbares MQTT-Themenpräfix,
einstellbare Wartezeit auf den Miniserver, eine Aufgabegrenze für den
Wächter, und eine Selbstprüfung, die statt acht Zeilen den ganzen
Einrichtungsweg abfragt.

### Die Region — warum die Liste kürzer geworden ist

Die Oberfläche bot elf Regionen an. Am Quelltext von `msmart-ng` nachgesehen
(`mill1000/midea-msmart`, Zweig `main`, abgerufen am 27.08.2026) kennt die
Bibliothek genau **drei** Wolkenbereiche: `DE`, `KR` und `US`. Ohne Angabe
gilt die Vorgabe `US`; eine unbekannte Region beendet die Suche mit einem
`ValueError`.

Wer die Felder einfach „anschließt", ohne das vorher zu messen, macht damit
die Gerätesuche kaputt, die heute wenigstens läuft: neun von elf Einträgen
hätten den Fehler ausgelöst. Deshalb bildet das Plugin die Länder auf den
Serverbereich ab — alle europäischen auf `DE` — und zeigt die Zuordnung im
Reiter Test an. China ist entfallen: dafür hat `msmart-ng` keine Zugangsdaten,
und ein Eintrag, der nur einen Fehler erzeugen kann, ist kein Angebot. Eine
bestehende Konfiguration mit `region=CN` wird beanstandet und **nicht** still
auf etwas anderes gebogen.

Nebenbei ist damit ein möglicher Grund für ausbleibende Token beseitigt: ohne
Regionsangabe nahm `msmart-ng` seine Vorgabe **US** — für ein europäisches
Konto der falsche Server.

### Am Gerät gemessen (29.08.2026)

Drei Fragen standen hier bis 4.3.2 als offen. Sie sind inzwischen an einem
Raspberry mit LoxBerry 4.0.0.15 beantwortet — gemessen, nicht gelesen:

1. **Liest das MQTT-Gateway die mitgelieferte Abo-Datei?** **Nein.** Zwei
   Probedateien, eine davon in einem wirklich installierten Plugin als
   Kontrollfall, sind nach einem Neustart des Gateways in keinem Abonnement
   gelandet. Die Abonnements stehen in
   `config/system/subscriptions.json`, nicht unter `config/system/mqtt/`.
   Der Reiter Test hat deshalb seit 4.3.2 **zwei** Zeilen dazu: eine sagt, ob
   die mitgelieferte Datei da ist und zum Präfix passt, die andere, ob das
   Thema wirklich abonniert **ist**.
2. **Welche Fassung hat das MQTT-Gateway?** Gemessen: `Mqtt.Gatewayversion`
   steht als **Zahl** in der `general.json`. Ist sie nicht lesbar, nennt die
   Oberfläche weiterhin **beide** Fälle, statt einen zu behaupten.
3. **Welche Fassung hat `paho-mqtt`?** Gemessen: im venv dieses Plugins
   **1.6.1**, im System-Python 2.1.0. Der Dienst übergibt die Rückruf-Fassung,
   wenn die Bibliothek sie kennt; `postinstall.sh` klemmt paho auf kleiner
   2.0.0, und die Selbstprüfung zeigt die Fassung an.

### Was weiterhin offen ist

* **Liest der Installateur `plugininstall.pl` die Abo-Datei einmalig beim
  Installieren?** Gemessen ist nur, dass das *Gateway* sie im laufenden
  Betrieb nicht liest. Bis das geklärt ist, sagt die Oberfläche genau das —
  und die Zeile *Ist unser Thema im Gateway abonniert?* beantwortet die Frage,
  auf die es ankommt, ohne diese Antwort zu brauchen.
* **Die drei Energiewerte** (`total_energy_usage`, `current_energy_usage`,
  `real_time_power_usage`) stehen in der Themenliste und in der Loxone-Vorlage,
  sind aber an keinem Gerät nachgemessen.
* **Alles, was ein echtes Klimagerät braucht** — Anmeldung, Auffrischen,
  Anwenden, die Fähigkeitsabfrage und die tatsächlichen Messwerte. Gemessen
  wurde stattdessen gegen Attrappen und über einen echten Webserver: die
  Oberfläche in allen Zuständen und beiden Sprachen, jeder Knopf, die
  Sicherung in sieben Fällen, der Dienst mit Attrappen für msmart, paho und
  requests.

**Die Energiewerte sind ausdrücklich ungemessen.** `msmart-ng` schreibt
selbst, viele Geräte meldeten Energiewerte, ohne sie anzukündigen. Wer sie
als Zählerstand nach Loxone gibt, misst sie vorher an einem Gerät nach — eine
Zahl, die richtig aussieht, ist schlimmer als keine.

---

## Was 4.5.12 behebt

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidung 19).
Gemessen an einer Klimagerät-Attrappe; nicht am Gerät.

* **Befehlsbremse:** Schickt Loxone denselben Sollwert (Ein/Aus, Temperatur, Modus,
  Lüfter) innerhalb von 60 s noch einmal an dasselbe Klimagerät, geht er nicht
  erneut hinaus; im Protokoll steht `UNVERAENDERT=1`. Ein anderer Wert geht sofort
  hinaus. Display, Selbstreinigung, Statusabfrage und „Senden“ im Reiter Test
  wirken immer.
* Die Befehlsvorlage für Loxone trägt den Vorlagentyp eines virtuellen Ausgangs und
  das Feld HintText; wer sie nutzt, importiert sie neu.
* Ein MQTT-Präfix mit Schrägstrich am Anfang oder Ende wird beanstandet statt still
  gekürzt gespeichert.
* Beanstandete Felder sind zusätzlich für Bildschirmleser markiert (`aria-invalid`).

## Was 4.5.11 behebt

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an Attrappen
für Broker und Klimageräte unter PHP 7.4 und 8.5, Dienst unter WSL mit paho
1.6.1; nicht am Gerät.

* **Jede Anlage meldet sich am Broker mit eigener Kennung an**
  (`Midea2Lox-<ordner>-<rechnername>-<prüfsumme>`). Zwei LoxBerrys am selben
  Broker warfen sich bisher ständig gegenseitig hinaus (im Prüfstand 20 bis 25
  Übernahmen in 20 s, jetzt 0), und Loxone sah ein falsches `disconnected`.
  Lässt ein Broker nur 23 Zeichen zu, nimmt der nächste Versuch eine kurze Form.
  Wer am Broker eine Zugriffsliste auf die Kennung `Midea2Lox` zugeschnitten
  hat, muss sie nachziehen.
* Das Aufräumen alter Werte am Broker wirft sich nicht mehr selbst hinaus.
* **Das Midea-Kennwort darf mit Leerzeichen beginnen oder enden**; es wird dann
  in Anführungszeichen gespeichert, und Oberfläche und Gerätesuche lesen es
  gleich. Ein Kennwort mit geschütztem Leerzeichen am Ende kam bei der
  Gerätesuche bisher gekürzt an. Andere Kennwörter bleiben byte-gleich.
* **Neu, ab Werk aus: „Fenster offen: Gerät aus“.** Quelle sind die Haus-Themen
  `haus/tuer/<name>/offen` (z. B. von Matter2Lox). Ist ein zugeordnetes Fenster
  länger als die eingestellte Frist offen, geht genau ein Aus-Befehl an das
  Gerät; beim Schließen wird **nicht** wieder eingeschaltet (wer das will, baut
  es in Loxone). Ein alter, zurückbehaltener Wert beim Start löst nichts aus. Der
  Reiter Test zeigt je Fenster, was ankommt.
* Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular (ohne
  Kennwort), das falsche Feld ist markiert; gespeichert bleibt der bisherige
  Stand. „Einstellungen sichern“ warnt bei Werten, die das eigene Zurückspielen
  nicht bestünden.

## Was 4.1.0 behebt

Acht Meldungen eines Mitlesers, jede einzeln nachgestellt. Drei davon haben
sich beim Messen als etwas anderes herausgestellt als gemeldet — das steht
hier genauso wie die bestätigten Funde.

### Ausführung fremden Codes über `eval()` — bestätigt, aber enger

Gemeldet als „`eval()` an unzähligen Stellen, jede davon eine Lücke". Gezählt
waren es **27**. Die meisten stehen hinter einer Weißliste (`power.True` /
`power.False` und ähnlich) und lassen nur `True` oder `False` durch. **Drei**
standen nicht dahinter:

```
Zeile 317  elif eachArg.split(".")[0] == "humidity":
               device.target_humidity = eval(eachArg.split(".")[1])
Zeile 323  ... == "h_swing_angle":  eval('ac.SwingAngle.' + eachArg.split(".")[1])
Zeile 329  ... == "v_swing_angle":  dasselbe
```

Geprüft wurde jeweils nur das Wort **vor** dem ersten Punkt. Mit einer
Attrappe nachgestellt — beide Muster haben Code ausgeführt:

```
humidity.exec(chr(105)+chr(109)+…)            -> ausgeführt
h_swing_angle.A if 0 else exec(chr(105)+…)    -> ausgeführt
```

Punkte im Schadcode braucht es nicht, `chr()` setzt jede Zeichenkette
zusammen; `A if 0 else …` sorgt dafür, dass der unbrauchbare Vorspann
`ac.SwingAngle.A` gar nicht erst ausgewertet wird. Die vierte verdächtige
Stelle (`fan_speed_enum`, eine **Teilstring**-Prüfung) scheiterte am
`.upper()` — dort blieb ein Absturz, keine Ausführung.

Alle 27 Aufrufe sind durch feste Zuordnungstabellen und `getattr()` ersetzt.
Gegenprobe mit denselben Nutzlasten: nichts wird mehr ausgeführt, gültige
Befehle wirken unverändert (`ac.fan_speed_enum.Full` → `MAX`,
`h_swing_angle.BOTH` → der Aufzählungswert).

Einschränkung der Ehrlichkeit halber: Die drei Stellen liegen hinter einer
Fähigkeitsabfrage des Geräts. Ein Angreifer muss Gerätenummer und Geräte-IP
mitschicken — beides steht ihm frei, die IP darf sein eigener Rechner sein.

### `sys.exit()` tötet den Dienst — **nicht bestätigt**

Gemeldet: „Ein einziges falsches Paket killt den Prozess unwiderruflich."
Nachgestellt mit dem tatsächlichen Aufbau: `send_to_midea()` fängt mit
`except Exception`, das `SystemExit` **nicht** abdeckt — aber `start_server()`
fängt mit einem **nackten** `except:`, und das fängt `BaseException` und damit
auch `SystemExit`. Ergebnis: **5 von 5 Paketen überlebt**, der Dienst läuft
weiter.

Geändert wurde es trotzdem, aus zwei anderen Gründen: Die Meldung geht
verloren (protokolliert wird `sys.exc_info()`, also eine SystemExit-Spur statt
des Klartexts), und es ist eine Falle — wer das nackte `except:` später zu
`except Exception:` präzisiert, was jeder Ratgeber empfiehlt, macht den Dienst
damit unbeabsichtigt tötbar.

### Der Dienst starb woanders — eigener Fund

Der Weg, auf dem er wirklich stirbt, stand zwei Zeilen über der
Empfangsschleife:

```python
while True:
    if os.path.getsize(log_path + '/midea2lox.log') > 500000:
```

`getsize` steht **innerhalb** der Schleife und **außerhalb** jedes `try`.
Fehlt die Logdatei — gelöscht, wegrotiert, Verzeichnis neu angelegt —, wirft
sie einen `FileNotFoundError`, der aus `start_server()` herausfliegt.
`asyncio.run()` endet, der Dienst ist tot. Nachgestellt: genau so.

### Protokollrotation — richtige Empfehlung, falsche Begründung

Gemeldet: das Leeren der Datei im laufenden Betrieb erzeuge „ein Logfile
voller NULL-Bytes". Nachgemessen: **0 NULL-Bytes**. `logging` öffnet mit
`O_APPEND`, jeder Schreibvorgang geht ans tatsächliche Dateiende. Umgestellt
auf `RotatingFileHandler` wurde trotzdem — aus dem eigentlichen Grund: Das
Leeren wirft den gesamten Verlauf weg, und zwar genau dann, wenn er gebraucht
wird. Der Handler hält eine Sicherung vor.

### URL ohne Maskierung — bestätigt, mit einer Korrektur

Mit `urlparse` gegen die ungeschützte Fassung gemessen:

| Passwort | Rechner, der angesprochen wird |
|---|---|
| `Pass#wort` | `admin` (!) — Passwort verloren |
| `x/y` | `admin` — Passwort verloren |
| `was?` | `admin` — Passwort verloren |
| `a@b` | `192.168.1.10` — geht gut |

Das Ergebnis ist keine Fehlermeldung, sondern eine Anfrage an den falschen
Rechner. `@` bricht die Adresse allerdings **nicht** — der Parser nimmt das
letzte `@` als Trenner. Maskiert wird jetzt beides mit `quote()`.

### Fehlende Zeitgrenze, blockierendes `recvfrom` — bestätigt

`requests.get()` ohne `timeout` wartet unbegrenzt. Jetzt 5 Sekunden je Aufruf,
mit eigener Meldung bei Zeitüberschreitung. Das blockierende `recvfrom` in
einer `async def` bleibt architektonisch unsauber; da nichts sonst auf der
Ereignisschleife läuft, hat es keine messbare Folge — angefasst wird es nicht,
solange es keinen zweiten Nutzer der Schleife gibt.

### Einschleusung über `mi_python()` — **nicht nachstellbar**

Der Melder räumt selbst ein, dass der Fall „hier nicht zutrifft". Vier
Versuche (`; touch …`, `$(touch …)`, `a && touch …`) gegen PHP 7.4 und 8.1:
alle kamen wörtlich als Argument an, keiner wurde ausgeführt — `escapeshellarg`
greift. Umgestellt auf `proc_open` mit Argumentfeld wurde es dennoch: ohne
Zeichenkette gibt es gar keine Shell mehr, die etwas auslegen könnte, und
`escapeshellarg` verwirft Bytes, die in der eingestellten Locale kein gültiges
Zeichen ergeben — bei Pfaden mit Umlauten eine stille Falle.

### `mi_log_tail()` — Speicher ja, Geschwindigkeit nein

Gemessen an einer 522-kB-Datei, 200 Zeilen Ausgabe:

| Verfahren | Zeit | Speicher |
|---|---|---|
| `file()` + `array_reverse` (bisher) | 0,8 ms | **1436 KB** |
| `exec("tail -n 200")` (empfohlen) | **1,7 ms** | 34 KB |
| Rückwärts lesen mit `fseek` (jetzt) | **0,3 ms** | **34 KB** |

Der empfohlene Weg über `tail` spart zwar den Speicher, ist aber wegen des
zusätzlichen Prozesses **langsamer als das, was er ersetzen soll**. Rückwärts
lesen ist bei beidem besser und kommt ohne fremdes Programm aus. Die Ausgabe
ist Zeile für Zeile dieselbe; nachgeprüft.

### Weitere eigene Funde

- **`uninstall` räumte die venv nie weg.** Die Bedingung lautete
  `[ -d "$LBPBIN/$PDIR/venv" ]`. `$LBPBIN` ist in einem uninstall-Skript aber
  nicht gesetzt — LoxBerry übergibt die Pfade als Argumente. Geprüft wurde
  damit auf `/<ordner>/venv`, also einen Pfad direkt unter der Wurzel. Der
  Block lief nie, die 60 bis 100 MB blieben liegen. Dazu entfernt die Datei
  jetzt die Konfigurationssicherung (darin stehen Token und Schlüssel der
  Klimageräte).
- **Kein Wächter.** Zu Recht angemerkt: Fiel der Dienst aus, blieb das Plugin
  stumm, bis jemand die Oberfläche öffnete. Jetzt ein minütlicher Cron, der
  nur startet, wenn der Dienst laufen **soll** — die Merkdatei `soll_laufen`
  legt das daemon-Skript an und räumt sie bei `stop` fort, damit ein bewusst
  angehaltener Dienst nicht nach einer Minute wieder hochkommt.

### Hausstandard

Die Reiter waren `<div>` ohne Verweis, und `sm-active` vergab allein das
JavaScript — ohne JavaScript war die Seite leer und die Reiter nicht einmal
anklickbar. Jetzt echte Verweise mit serverseitigem `sm-active`. Alle 20
Bedienelemente haben `data-role="none"` (vorher: keines).

**Zweisprachig.** Die Oberfläche war deutsch: `mi_t()` und `mi_sprache()`
waren gebaut, ein Dutzend Schlüssel angelegt — die übrigen **225** sichtbaren
Texte standen fest im Quelltext. Jetzt gehen alle durch `mi_t()`, 238
Schlüssel deutsch und englisch deckungsgleich. Zwei INI-Fallen sind dabei
aufgelaufen und stehen als Warnung im Kopf der Sprachdateien: Werte mit `&`,
`(`, `)` oder `!` **müssen** in Anführungszeichen stehen, sonst fällt die
ganze Datei aus; und ein Schlüssel darf nicht `TRUE` heißen — das ist für den
INI-Parser ein Schlüsselwort.

Da es eine Abspaltung wird, sind auch die Symbol-Dateien neu: Die `icon.svg`
war bereits neu gezeichnet, die vier PNG stammten aber noch vom Original und
zeigten dessen Motiv. Sie sind jetzt aus der SVG erzeugt.

Beide PHP-Fassungen liefern zeichengleiche Ausgabe ohne eine einzige Meldung,
in beiden Sprachen.

## Was das Plugin macht

Auf dem LoxBerry läuft ein UDP-Dienst. Er nimmt Befehle vom Miniserver entgegen
und schickt sie an die Klimageräte im lokalen Netz — **ohne Umweg über die
Wolke des Herstellers**. Umgekehrt meldet er deren Zustand über MQTT zurück;
Loxone liest ihn über das MQTT-Gateway.

Die Zugangsdaten des Hersteller-Kontos werden **nur einmal** gebraucht, um beim
Suchen der Geräte Token und Schlüssel abzuholen. Danach läuft alles lokal.
Ein Kennwort darf mit Leerzeichen beginnen oder enden: die Oberfläche setzt es
dann in `midea2lox.cfg` in Anführungszeichen, und die Gerätesuche nimmt sie
wieder weg. Jedes andere Kennwort steht dort wörtlich.

Am MQTT-Broker meldet sich der Dienst mit einer eigenen Kennung je Anlage an:
`Midea2Lox-<ordner>-<rechnername>-<prüfzeichen>`, das Lebenszeichen mit
`…-leben-…`. Zwei LoxBerrys am selben Broker trennen sich damit nicht mehr
gegenseitig. Weist ein Broker die lange Kennung ab (MQTT 3.1 kennt nur 23
Zeichen), nimmt der nächste Versuch eine kurze Form; die Kennung steht beim
Start im Protokoll.

## Fenster offen: Klimagerät aus

Eine Einstellung im Reiter **Automatik**, **ab Werk aus**.

* **Quelle:** die Haus-Themen `haus/tuer/<name>/offen` (0 = zu, 1 = offen,
  `-` = keine Aussage). Sie kommen von **Matter2Lox**, wenn dort die
  Haus-Themen eingeschaltet sind; jeder Kontaktsensor gilt dort als Tür, also
  auch ein Fensterkontakt. Die Beschattung Fensterbilanz liefert kein solches
  Thema.
* **Zuordnung:** je Gerät eine Liste von Fenstern,
  `<Gerätenummer>:<name>+<name>`, mehrere Geräte durch Komma getrennt. Die
  Namen stehen so in der Themenliste von Matter2Lox.
* **Verhalten:** Bleibt ein zugeordnetes Fenster länger offen als die Frist
  (Vorgabe 60 s, einstellbar 0 bis 600), bekommt das Gerät **einen**
  Aus-Befehl – einen je Öffnung, auch wenn weitere Fenster dazukommen.
  **Schließt das Fenster, wird das Gerät nicht wieder eingeschaltet.**
  Solange ein Fenster offen ist, greift die Automatik bei diesem Gerät nicht
  zu.
* **Fällt die Quelle aus:** Ein Wert, der nach dem Start oder einem
  Wiederverbinden nur aus dem Speicher des Brokers kommt, löst nichts aus –
  erst ein frisch gesendetes Öffnen. Schweigt die Quelle oder meldet sie `-`,
  passiert nichts; der Reiter **Test** zeigt je Fenster, was ankommt.

## Gleicher Befehl innerhalb von 60 s

Schickt Loxone denselben Sollwert an dasselbe Gerät innerhalb von 60 s noch
einmal, geht er nicht erneut an das Gerät; im Protokoll steht
`UNVERAENDERT=1`. Ein anderer Wert geht sofort hinaus – es gibt keinen
Mindestabstand.

* **Gilt für Sollwerte:** Ein/Aus, Temperatur, Betriebsart, Lüfter,
  Schwenken, Eco, Turbo und die übrigen Ein/Aus-Schalter, Feuchte,
  Schwenkwinkel, Stufe. Ein Paket mit mehreren Werten wird nur unterdrückt,
  wenn **alle** gleich sind.
* **Wirkt immer:** `toggle_Display`, `toggle_self_clean`, `status` und der
  Knopf **Senden** im Reiter **Test**.
* **Gilt wieder als neu**, sobald die Automatik oder die Fensterkopplung
  das Gerät stellt, eine Statusabfrage am Gerät einen anderen Wert findet
  (etwa nach der Fernbedienung) oder der letzte Befehl scheiterte. Nach
  einem Neustart des Dienstes geht der erste Befehl immer hinaus.
* Eine unterdrückte Wiederholung setzt die Automatik nicht erneut aus.

## Installation

1. Archiv im LoxBerry-Plugin-Verwalter installieren.
2. Reiter **Einstellungen**: Miniserver, UDP-Port und die Zugangsdaten des
   Midea-Kontos eintragen, Region wählen.
3. **Speichern und Geräte suchen** — das dauert bis zu einer Minute.
4. Reiter **Test**: Selbstprüfung ansehen. Erst wenn dort kein **Kreuz** mehr
   steht, lohnt der Weg nach Loxone. Ein **Strich** ist kein Kreuz - er heißt
   nur, dass sich die Frage nicht messen ließ.
5. Reiter **Einbindung in Loxone**: Schritt für Schritt, mit drei fertig verbundenen Seiten
   („Midea2Lox“, „Midea2Lox Betrieb“, „Midea2Lox Komfort und Energie“) aus dem
   [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt), einer gemeinsamen
   Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Voraussetzungen

- LoxBerry 4 empfohlen (LoxBerry 3 auf Debian 12 funktioniert ebenfalls)
- **Python ≥ 3.10** — das prüft `preroot.sh` und bricht sonst mit einer
  Meldung ab. Ältere, über Jahre hochgezogene LoxBerry-Installationen bringen
  teils noch Python 3.7 oder 3.9 mit; hier hilft nur ein aktuelles Abbild.
- **Kein zusätzliches Plugin.** Der MQTT-Gateway ist seit LoxBerry 3 Bestandteil
  des Systems (`webfrontend/htmlauth/system/mqtt.cgi`, erreichbar unter
  *System → MQTT Gateway* bzw. `/admin/system/mqtt.cgi`). In der
  Vorgabekonfiguration steht der Broker auf `localhost:1883` und der Gateway
  startet automatisch mit.

Die Python-Module werden in eine **eigene virtuelle Umgebung** unter
`bin/plugins/Midea2Lox/venv` installiert. Das System-Python bleibt unangetastet
— und PEP 668, an dem systemweite pip-Installationen auf Debian 12/13
scheitern, spielt keine Rolle.

## Unterstützte Geräte

Klimageräte der Midea-Gruppe und ihrer Handelsmarken (Comfee, Kaisai, Senville,
Pioneer, Qlima, Rotenso, Inventor und viele weitere). Die eigentliche Arbeit
leistet [msmart-ng](https://github.com/mill1000/midea-msmart) von mill1000 —
dort steht auch, welche Geräte bekannt sind.

---

## Ursprüngliche README (Stand 3.4.8)

# Midea2Lox

Integration von Mideagroup Klimaanlagen in Loxone.
----- mit Loxone nicht getestet, folgende Hersteller können aber funktionieren----
Custom Integration for Midea Group(Ariston, Hualing, Senville, Klimaire, Kaysun, AirCon, Century, Pridiom, Thermocore, Comfee, Alpine Home Air, Artel, Beko, Electrolux, Galactic, Idea, Inventor, Kaisai, Mitsui, Mr. Cool, Neoclima, Olimpia Splendid, Pioneer, QLIMA, Royal Clima, Qzen, Toshiba, Carrier, Goodman, Friedrich, Samsung, Kenmore, Trane, Lennox, LG and much more) Air Conditioners via LAN.
----- nicht getestet----

Dieses Loxberry Plugin ermöglicht eine kommunikation zwischen dem Loxberry/Loxone zu Midea Klimaanlagen.

Der Hauptpart, das Python3 Midea Script, stammt im Ursprung von NeoAcheron https://github.com/NeoAcheron/midea-ac-py (Cloud Version bis Midea2Lox 1.1) . Vielen Dank dafür, ohne dieses Plugin hätte das nicht funktioniert.
Für die Steuerung über LAN (ab Midea2Lox V2.0) hat mac_zhou mit msmart https://github.com/mac-zhou/midea-msmart großartige leistung geleistet. Danke dafür! (Thanks mac-zhou!)
msmart wird nun weiterentwickelt von mill1000 --> https://github.com/mill1000/midea-msmart

# Installation:
Plugin herunterladen und im Pluginmanager des Loxberry installieren.
Anschließend gewünschten Empfangsport angeben,danach kann über start der Service gestartet werden.

Das Plugin übernimmt die Kommunikation zwischen Midea und Loxberry.Auf dem Loxberry läuft ein UDP Server, der bei Befehlseingang diese an Midea schickt. Der Aktuelle Status wird über die Virtuellen Eingänge des Loxberry direkt ausgegeben/geschalten,
daher müssen die Eingänge in Loxone genau den Wortlaut wie in der Beispielkonfig haben.Die Beispielkonfig für Loxone ist auch hier zu finden.

Weitere Infos sind unter https://www.loxwiki.eu/display/LOXBERRY/Midea2Lox zu finden

Ab Midea2Lox V2.0 findet die kommunikation direkt über LAN ohne Cloud statt. 

# Midea 8370 Protocol / V3, bspw. EU-OSK103
Ab Midea2Lox V3.0 werden die neueren Sticks mit Protokoll Version 3 über LAN unterstützt.

## Aufgeräumt und dabei repariert

### Der Dienst liess sich weder erkennen noch beenden

`daemon/daemon` prüfte mit `ps -C "midea2lox.py"` und beendete mit
`killall midea2lox.py`. Beides sucht nach dem **Prozessnamen** — und der ist bei
einem Skript mit Shebang-Zeile der *Interpreter*, hier also `python3`, nicht der
Dateiname. Live nachgemessen: `ps -C midea2lox.py` liefert keinen Treffer,
`killall midea2lox.py` meldet „no process found", während der Prozess
weiterläuft. `killall -r midea2lox` übrigens auch nicht — `killall` vergleicht
den Prozessnamen, nicht die Kommandozeile.

Die Folgen:

- `status` meldete **immer** „Midea2Lox is stopped", auch im laufenden Betrieb,
- `start` startete deshalb jedes Mal eine **weitere** Ausfertigung,
- `stop` beendete **gar nichts**.

Zwei parallel laufende Dienste melden sich beide beim selben MQTT-Broker an und
schreiben abwechselnd in dieselben Themen.

Dieselbe untaugliche Erkennung stand an drei weiteren Stellen: in
`mi_lib.php` (`mi_dienst_pid()` — die Oberfläche zeigte den Dienst dauerhaft als
gestoppt), in `preupgrade.sh` und in `uninstall/uninstall`. Alle vier arbeiten
jetzt über eine PID-Datei (`data/plugins/<Ordner>/dienst.pid`), die das
Startskript anlegt, mit argumentweiser Gegenprobe über `/proc/<pid>/cmdline` —
nicht als Teilzeichenkette, denn eine fremde Kommandozeile kann den Namen
zufällig enthalten.

### Sprachdateien: gebaut, aber nie angeschlossen

`mi_t()` und `mi_sprache()` waren vorhanden, `templates/lang/language_de.ini`
und `language_en.ini` ebenfalls — **keiner der 25 Schlüssel wurde benutzt**. Die
Oberfläche trug ihre Texte fest im Quelltext; auf Englisch erschien alles
deutsch.

Dreizehn Schlüssel sind jetzt angeschlossen: die fünf Reiterbeschriftungen,
sechs Überschriften und der Dienstzustand. Die übrigen zwölf haben in der
Oberfläche noch keine eindeutige Stelle — sie bleiben stehen, statt geraten zu
werden. Ein falsch platzierter Text ist schlimmer als ein ungenutzter Schlüssel.
Ein Kopfkommentar in beiden Dateien hält das fest.

### Weiteres

- **`icons/icon.svg`** ergänzt — es lagen nur die vier PNG vor. Nach
  Hausstandard: runde Scheibe in LoxBerry-Grün, weißes Motiv (Innengerät mit
  drei Luftströmen), keine fremde Wortmarke.
- **Sieben tote Vorlagenzuweisungen** aus `postinstall.sh`, `preupgrade.sh` und
  `postupgrade.sh` entfernt (`PTEMPDIR`, `PSHNAME`, `PVERSION`, `ARGV0`,
  `ARGV2`, `ARGV4`).
- **`.gitignore`** ergänzt — sie schließt vor allem `venv/` aus: die virtuelle
  Python-Umgebung entsteht bei der Installation und belegt 60 bis 100 MB.

### `config/mqtt_subscriptions.cfg` — sie wirkt, und wie sie es tut

Die Datei enthält eine einzige Zeile (`Midea2Lox/#`, ohne Zeilenumbruch am
Ende). **Das MQTT-Gateway liest sie und abonniert daraus.**

> **Berichtigung, 13.09.2026.** In 4.3.2 bis 4.5.3 stand hier das Gegenteil:
> „am Gerät gemessen … trifft nicht zu". Diese Messung sah in
> `config/system/subscriptions.json` nach — und **dort landen Plugin-Abos
> nie**, das Gateway hält sie ausschließlich im Arbeitsspeicher. Ein Blick an
> die falsche Stelle, und „nicht gefunden" wurde als „wird nicht gelesen"
> gelesen. Wer es nachmisst, findet dasselbe wie wir.

Belegt im Quelltext des MQTT-Gateways (`sbin/mqttgateway.pl`), als
durchgehende Kette:
`get_plugins()` über alle installierten Plugins → `watch` auf
`config/plugins/<Ordner>/mqtt_subscriptions.cfg` → `read_file` →
`push @subscriptions` → `$mqtt->subscribe`. Und am laufenden Gateway
nachgerechnet: 52 Abos der Oberfläche plus die eine Zeile aus unserer Datei
ergaben `Uniquify subscriptions: Before 53 / Afterwards 52` — eine Dopplung,
weil das Thema hier auch von Hand eingetragen war.

Das Plugin schreibt die Datei beim Ändern des Themen-Präfix mit, damit sie
nicht auf einen Zweig zeigt, in den niemand mehr schreibt. **Der Installateur
liest sie nicht** — `sbin/plugininstall.pl` enthält den Namen kein einziges
Mal; er kopiert die Datei nur. Das Einlesen macht allein das Gateway, und es
tut es im laufenden Betrieb, sobald sich die Datei ändert.

Ob es bei Ihnen trägt, sagt der Reiter Test in der Zeile *Ist unser Thema im
Gateway abonniert?*

Deshalb steht in der Datei auch **kein** erklärender Kommentar: `#` ist im
MQTT-Thema der Platzhalter für „alles darunter". Eine Zeile, die mit `#`
beginnt, wäre kein Kommentar, sondern ein Abonnement auf sämtliche Themen des
Brokers.

