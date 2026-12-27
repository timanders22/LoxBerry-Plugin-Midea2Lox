#!/bin/bash

# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

# [Midea2Lox] Fehlerweg fuer den gemeinsamen Baustein (upgrade_daten.sh 1.1.0, Regeln/06; seit 4.5.28): scheitert
# unten das Sichern des Datenordners, bricht die Aktualisierung mit Rueckgabe 2 ab, und die bisherige Fassung bleibt
# installiert. Bis dahin hat dieses Skript den Dienst angehalten ("stop" nimmt den Merker soll_laufen weg) und die
# Python-Umgebung beiseitegelegt. Beides nimmt dieser Fehlerweg zurueck: die Umgebung kommt an ihren Platz (wie in
# zs_schluss()), und lief der Dienst vorher (Merker <ordner>.lief_vorher), wird soll_laufen wieder angelegt - den
# Dienst startet danach der Minutentakt, denn die Marke <ordner>.upgrade_laeuft hat der Baustein schon entfernt.
upgd_bei_fehler() {
    mi_fw_rc=0
    if [ -n "${MI_VV:-}" ] && [ -d "$MI_VV" ] && [ ! -e "$MI_VJETZT" ]; then
        if mv -T "$MI_VV" "$MI_VJETZT" 2>/dev/null; then
            echo "<INFO> Die beiseitegelegte Python-Umgebung ist wieder an ihrem Platz."
        else
            echo "<WARNING> Die beiseitegelegte Python-Umgebung liess sich nicht zurueckholen: $MI_VV"
            mi_fw_rc=1
        fi
    fi
    if [ -n "${MI_LIEF:-}" ] && [ -f "$MI_LIEF" ]; then
        if : > "$ARGV5/data/plugins/$ARGV3/soll_laufen" 2>/dev/null; then
            echo "<INFO> Der Dienst lief vorher - der Merker soll_laufen ist wieder angelegt, der Waechter startet ihn."
        else
            echo "<WARNING> Der Merker soll_laufen liess sich nicht wieder anlegen - den Dienst bitte im Reiter"
            echo "<WARNING> Einstellungen mit \"Dienst starten\" starten."
            mi_fw_rc=1
        fi
    fi
    return $mi_fw_rc
}

ARGV1=$1 # First argument is temp folder during install
ARGV3=$3 # Third argument is Plugin installation folder
ARGV5=$5 # Fifth argument is Base folder of LoxBerry
# Rueckfall, falls sudo die Umgebung ausgeraeumt hat (env_reset).
# Das fuenfte Argument ist das Wurzelverzeichnis und traegt immer.
LBHOMEDIR="${LBHOMEDIR:-$5}"

# ===================================================================
# DIE WURZEL: GELESEN, NICHT GERATEN (seit 4.5.9)
# ===================================================================
#
# Bis 4.5.8 wurde $5 ungeprueft benutzt. Blieb es leer, lautete die erste
# Zeile unten "mkdir -p /data/plugins" - ein Pfad ausserhalb jedes LoxBerry,
# und dieses Skript laeuft am Geraet als root; Marke, Sicherung und
# Zweitschrift folgten ab der Laufwerkswurzel (in WSL gemessen,
# Pruefung-Midea2Lox-4.5.9, Fall W1: zwei mkdir-Aufrufe ab /).
#
# Jetzt: $5, sonst LBHOMEDIR - beide nur, wenn config/plugins und
# data/plugins darunter liegen; sonst Suche aufwaerts nach config/plugins,
# data/plugins UND config/system/general.json (Regeln/06). Ohne Wurzel oder
# ohne Ordnernamen ($3) wird gewarnt statt vollzogen: keine Marke, keine
# Sicherung, kein Dienst angehalten - die Aktualisierung laeuft mit dem
# alten Risiko weiter. Bauart wie VolkswagenID 0.9.24.
mi_wurzel_suchen() {
    mi_v=$(cd "$(dirname "$(readlink -f "$0")")" 2>/dev/null && pwd) || return 1
    mi_i=0
    while [ -n "$mi_v" ] && [ "$mi_v" != "/" ] && [ "$mi_i" -lt 8 ]; do
        if [ -d "$mi_v/config/plugins" ] && [ -d "$mi_v/data/plugins" ] \
           && [ -f "$mi_v/config/system/general.json" ]; then
            echo "$mi_v"
            return 0
        fi
        mi_v=$(dirname "$mi_v")
        mi_i=$((mi_i + 1))
    done
    return 1
}
MI_BASE="${5:-$LBHOMEDIR}"
if [ -z "$MI_BASE" ] || [ ! -d "$MI_BASE/config/plugins" ] || [ ! -d "$MI_BASE/data/plugins" ]; then
    MI_BASE=$(mi_wurzel_suchen) || MI_BASE=""
fi
case "$ARGV3" in
    ''|.|..|*/*) ARGV3="" ;;
esac
if [ -z "$MI_BASE" ] || [ -z "$ARGV3" ]; then
    echo "<WARNING> Es wurde kein LoxBerry-Wurzelverzeichnis oder kein Plugin-Ordner"
    echo "<WARNING> gefunden (Ordner: '$ARGV3', Wurzel: '$MI_BASE'). Es wurde nichts"
    echo "<WARNING> angelegt, nichts gesichert und kein Dienst angehalten."
    exit 2
fi
ARGV5=$MI_BASE
LBHOMEDIR=$MI_BASE
set -- "$1" "$2" "$ARGV3" "$4" "$MI_BASE"

# ===================================================================
# DIE MARKE - ALS ALLERERSTES
# ===================================================================
#
# Zwischen diesem Skript und postupgrade.sh liegt die Upgradeluecke: der
# Installer raeumt mit &purge_installation den Datenordner ab, spielt die
# neuen Dateien ein und laeuft die Hakenskripte durch. Wer in dieser Zeit
# startet - ein Systemstart, ein Aufruf des Startskripts, der Minutentakt -
# faehrt den Dienst mit der Vorgabekonfiguration hoch, und beim naechsten
# Schritt loescht der Installer die Dateien unter ihm weg. Gemessen am
# 17.09.2026 (Pruefung-Upgradeluecke-2026-09-17): zwei Dienste, der alte
# hielt den UDP-Port, der neue kam nicht hoch.
#
# Deshalb eine Marke mit der Unixzeit, NEBEN dem Datenordner (derselbe
# Grund wie beim Sicherungsordner unten: der Punkt im Namen rettet sie vor
# "rm -rf .../<x>/"). daemon/daemon und damit auch der Minutentakt lesen
# sie; postupgrade.sh entfernt sie nach dem Start wieder. Bauweise nach
# Einspeisebremse 0.9.20, Entscheidung des Hausherrn vom 18.09.2026.
#
# Die Zeile steht VOR allem anderen: eine Marke, die erst nach der
# Sicherung entstuende, liesse genau das Zeitfenster offen, das sie
# schliessen soll. Schreibt sie sich nicht, geht die Installation trotzdem
# weiter - eine Aktualisierung an einer nicht schreibbaren Marke scheitern
# zu lassen waere der groessere Schaden.
#
# Die Uhr wird gemessen, nicht angenommen: eine Marke mit leerem Inhalt
# gilt nirgends (dort steht dann 0, und 0 ist aelter als eine Stunde). Ein
# blindes "date +%s > MARKE" haette die Datei auch dann angelegt, wenn der
# fork scheitert - eine Marke, die nicht wirkt.
MARKE="$ARGV5/data/plugins/$ARGV3.upgrade_laeuft"
mkdir -p "$ARGV5/data/plugins" 2>/dev/null
# Lag die Marke schon, bevor dieses Skript lief, ist ein frueheres Update
# abgebrochen (I5, Entscheidung 1 und 8): dessen Sicherung, Zweitschriften
# und Merker sind dann die einzige Abschrift und bleiben. Ohne sie raeumt
# dieses Skript einen Bestand aus einem FRUEHEREN Vorgang weg (unten).
MI_MARKE_VORHER=0
[ -e "$MARKE" ] && MI_MARKE_VORHER=1
MARKE_ZEIT=$(date +%s 2>/dev/null)
case "$MARKE_ZEIT" in
    ''|*[!0-9]*) MARKE_ZEIT="" ;;
esac
if [ -n "$MARKE_ZEIT" ] && printf '%s\n' "$MARKE_ZEIT" > "$MARKE" 2>/dev/null; then
    chmod 0644 "$MARKE" 2>/dev/null
    echo "<INFO> Marke fuer die laufende Aktualisierung gesetzt ($MARKE)."
else
    [ "$MI_MARKE_VORHER" = 1 ] || rm -f "$MARKE" 2>/dev/null
    # 05.11.2026: ohne Marke haelt die Installation das Update fuer eine Neuinstallation und legt die Einstellungen beiseite; bis hierher nur eine Warnung.
    echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt unveraendert installiert."
    exit 2
fi
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
ZS_FEHL=""
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_schluss() {   # Fehlschlag gesammelt: Marke weg, Abbruch vor purge_installation
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit der Purge die Originale nicht loescht."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    [ "$MI_MARKE_VORHER" = 1 ] || rm -f "$MARKE" 2>/dev/null
    # Die Python-Umgebung liegt beiseite (weiter unten); die bisherige Fassung braucht sie.
    [ -d "$MI_VV" ] && [ ! -e "$MI_VJETZT" ] && mv -T "$MI_VV" "$MI_VJETZT" 2>/dev/null
    # "stop" hat soll_laufen entfernt; lief der Dienst, kommt der Merker zurueck.
    [ -n "${MI_LIEF:-}" ] && [ -f "$MI_LIEF" ] && : > "$ARGV5/data/plugins/$ARGV3/soll_laufen" 2>/dev/null
    exit 2
}

# ---- MI-INHALTSBLOCK ANFANG (wortgleich in preupgrade.sh, postinstall.sh, postupgrade.sh) ----
# Traegt eine Konfigurationsdatei etwas EIGENES des Anwenders? Entschieden
# wird nach dem INHALT, nicht nach der Groesse. Bis 4.5.7 stand an diesen
# Stellen "[ -s datei ]": eine abgeschnittene Datei ist nicht leer, und die
# mitgelieferte Vorgabe auch nicht. Beide verdraengten die heile
# Zweitschrift (Bestand-2026-09-18/klasse-C; nachgemessen 18.09.2026 in WSL,
# Pruefung-Midea2Lox-4.5.8, Faelle C1-C3 und D3).
#
# "Eigenes" heisst: die Datei ist vollstaendig geschrieben (jeder Schreiber
# dieser Linie - mi_config_write(), mi_devices_write(), discover.py - endet
# mit einem Zeilenumbruch), sie hat den Aufbau, den der Dienst liest, und
# sie ist NICHT zeichengenau eine mitgelieferte Vorgabe. Die Pruefsummen
# sind die der Vorgaben dieser und der frueheren Fassungen (die Liste stand
# bis 4.5.7 nur in postinstall.sh).
# Grenze: eine Datei, die genau an einem Zeilenende abgeschnitten wurde,
# erkennt die Pruefung nur, wenn dabei einer der Pflichtschluessel fehlt.
MI_VORGABE_DEVICES="db6bd81a12e08bbc0182a54b6af10e28ef6ab47b75e79ed968cad04003cf88c7"
# M23 (4.5.18): dazu die Vorgabe 4.5.17 + Ergaenzung fenster_* (so schrieb sie die Oberflaeche) und
# die vollstaendige Paket-cfg 4.5.18 - jeder neue Schluessel zieht diese Liste in ALLEN DREI Skripten mit
# (4.5.22: die Paket-cfg mit vorkuehlen=; 4.5.27: zuletzt die Paket-cfg mit tls=auto).
MI_VORGABE_MIDEA="fb75336280d50f2c24f0c86a15ce7b9f8096ac11aa4db9d71a25275287fa93e9 1ebad3fa1da1408accd52c3a680c8d7de799c3da50aefb4993fd4dca11475460 cfcdf81105a935a872636e4400cdcd97f9f907f7d4b460f8ee92009292dbe0f5 5ddb66e57556eca9130ddb52f8583ff2d1f0a7fbf45149512754c2008d70a398 e5dbd96130fb2a27472df1604fb6382e043d6b05103452b2448e53fbcc17cba4 d455e827abce5156127854b02b7b3bb7a0270a8868f2af9422c4e16ed1085b0f e3c29744064a1f093c0a89cbb7fbf02f808d5ad8058fd23841e9ef86938c90b2 c5b28bcbd2f987362de8365058466b10f5fb65f370b595affcc38e921f6f30e5"
MI_VORGABE_ABO="a5cc6d64cc2ad24c25a747efd2105a1be007b8111ef84fea241d2c08d32e30de"
mi_vorgabe() {  # $1 Dateiname, $2 Pfad -> 0, wenn die Datei eine mitgelieferte Vorgabe ist
    local ist soll liste
    case "$1" in
        devices.cfg)            liste=$MI_VORGABE_DEVICES ;;
        midea2lox.cfg)          liste=$MI_VORGABE_MIDEA ;;
        mqtt_subscriptions.cfg) liste=$MI_VORGABE_ABO ;;
        *) return 1 ;;
    esac
    [ -f "$2" ] || return 1
    ist=$(sha256sum "$2" 2>/dev/null | cut -d" " -f1)
    [ -n "$ist" ] || return 1
    for soll in $liste; do
        [ "$ist" = "$soll" ] && return 0
    done
    return 1
}
mi_inhalt() {  # $1 Dateiname, $2 Pfad -> 0, wenn die Datei Eigenes des Anwenders traegt
    local k
    [ -f "$2" ] && [ -r "$2" ] && [ -s "$2" ] || return 1
    mi_vorgabe "$1" "$2" && return 1
    case "$1" in
        midea2lox.cfg)
            # Endet mit Zeilenumbruch, Abschnitt [default], und die Schluessel,
            # die schon die Vorgabe von 4.3.x trug.
            # M6 (4.5.18): endet wirklich mit einem Zeilenumbruch (ein NUL am Ende zaehlte bis
            # 4.5.17 als leer) und traegt kein NUL - eine nach Stromausfall genullte Haelfte
            # verdraengte sonst die heile Zweitschrift.
            [ "$(tail -c 1 "$2" | wc -l)" -eq 1 ] || return 1
            [ "$(tr -d '\000' < "$2" | wc -c)" -eq "$(wc -c < "$2")" ] || return 1
            grep -q '^[[:space:]]*\[default\][[:space:]]*$' "$2" || return 1
            for k in MINISERVER UDP_PORT DEBUG LoxberryIP maxConnectionLifetime region \
                     MideaUser MideaPassword mqtt_praefix abfragetakt lox_timeout; do
                grep -q "^[[:space:]]*$k[[:space:]]*=" "$2" || return 1
            done ;;
        devices.cfg)
            # Endet mit Zeilenumbruch, mindestens ein Abschnitt, jede Zeile ist
            # leer, Kommentar, Abschnitt oder "schluessel = wert".
            # M6 (4.5.18): endet wirklich mit einem Zeilenumbruch (ein NUL am Ende zaehlte bis
            # 4.5.17 als leer) und traegt kein NUL - eine nach Stromausfall genullte Haelfte
            # verdraengte sonst die heile Zweitschrift.
            [ "$(tail -c 1 "$2" | wc -l)" -eq 1 ] || return 1
            [ "$(tr -d '\000' < "$2" | wc -c)" -eq "$(wc -c < "$2")" ] || return 1
            grep -q '^[[:space:]]*\[[^]]*\][[:space:]]*$' "$2" || return 1
            if grep -v -e '^[[:space:]]*$' -e '^[[:space:]]*[#;]' \
                    -e '^[[:space:]]*\[[^]]*\][[:space:]]*$' -e '=' "$2" | grep -q .; then
                return 1
            fi ;;
        mqtt_subscriptions.cfg)
            # Je Zeile ein Thema, das auf "/#" endet (mi_abo_datei_schreiben()
            # schreibt "<praefix>/#", ohne Zeilenumbruch).
            grep -q '/#' "$2" || return 1
            if grep -v '^[[:space:]]*$' "$2" | grep -qv '^[^[:space:]#+][^[:space:]#+]*/#$'; then
                return 1
            fi ;;
        *) return 1 ;;
    esac
    return 0
}
# ---- MI-INHALTSBLOCK ENDE ----

# Der Sicherungsordner liegt unter data/, NICHT unter /tmp.
#
# /tmp ist auf dem LoxBerry eine Ramdisk: bricht die Installation ab oder
# startet der Rechner dazwischen neu, ist die Sicherung weg. Und /tmp ist fuer
# jeden lesbar - in der Konfiguration stehen die Zugangsdaten des Midea-Kontos.
# Geaendert am 10.08.2026 nach der Durchsicht aller Plugins.
# Die Sicherung liegt NEBEN dem Ordner, nicht darin. Gemessen an
# sbin/plugininstall.pl (Zweig master, 23.08.2026): der Installer ruft
# &purge_installation nicht nur beim Deinstallieren, sondern auch im
# Upgrade-Zweig (:886), und deren Rumpf loescht ohne jede Bedingung
# (:1629 ff.) config/plugins/<x>/, bin/plugins/<x>/, data/plugins/<x>/,
# templates/plugins/<x>/ und beide webfrontend/-Ordner. Eine Sicherung IN
# data/plugins/<x>/ wird also von genau dem Schritt vernichtet, den sie
# ueberdauern soll. Der Punkt im Namen ist der ganze Unterschied:
# "rm -rf .../<x>/" trifft den Nachbarn "<x>.upgrade_sicherung" nicht.
SICHER="$ARGV5/data/plugins/$ARGV3.upgrade_sicherung"

# Die neue Sicherung entsteht NEBEN der alten und ersetzt sie erst, wenn sie
# vollstaendig steht. Bis 4.5.7 stand hier "rm -rf $SICHER" VOR dem
# Kopieren: brach ein Update nach purge_installation ab und wurde erneut
# angestossen, gab es nichts mehr zu sichern, und die einzige Abschrift war
# schon geloescht (Bestand-2026-09-18/klasse-D: 11 von 12 Dateien; in WSL
# nachgemessen 18.09.2026, Pruefung-Midea2Lox-4.5.8, Fall D1: 4 von 7,
# Fall D2: Abbruch beim Schreiben). Reihenfolge wie GardenaSmartSystem
# 1.2.10 und Chromecast4lox 1.3.11: in $SICHER.neu bauen -> jede Datei
# byteweise pruefen -> die alte nach $SICHER.alt -> die neue an ihren Platz
# -> die alte wegwerfen. "mv -T" schiebt nie IN ein vorhandenes Verzeichnis.
mi_abweichend() {  # $1 Quellordner, $2 Kopie -> Dateien, die in der Kopie fehlen oder abweichen
    [ -d "$1" ] || return 0
    ( cd "$1" && find . -type f | while IFS= read -r mi_f; do
          cmp -s "$mi_f" "$2/$mi_f" || printf '%s ' "${mi_f#./}"
      done ) 2>/dev/null || echo "(nicht lesbar: $1)"
}
mi_sicherung_traegt() {  # $1 Konfigordner einer Sicherung -> 0, wenn dort Eigenes liegt
    mi_inhalt midea2lox.cfg "$1/midea2lox.cfg" || mi_inhalt devices.cfg "$1/devices.cfg"
}
MI_NEU="$SICHER.neu"
MI_QCFG="$ARGV5/config/plugins/$ARGV3"

# ===================================================================
# ALTER BESTAND (ab 4.5.10, I5 - Entscheidung 1, Bauart EVCC 0.9.34 I1)
# ===================================================================
#
# Traegt die Konfiguration nichts Eigenes (sie fehlt, ist die Vorgabe oder
# unvollstaendig), blieb bis 4.5.9 eine vorhandene Sicherung aus einem
# FRUEHEREN Vorgang liegen, und postupgrade.sh spielte sie ein - auch eine
# beliebig alte (in WSL gemessen, Bericht installer Befund 5, Fall V6).
# Entscheidung 1: "preupgrade.sh raeumt einen alten Bestand weg, bevor es
# einen neuen anlegt". Er geht nach <name>.alt und wird einmal gemeldet.
# AUSNAHME: lag die Marke schon (MI_MARKE_VORHER, oben), ist ein Update
# abgebrochen, und die Sicherung ist dessen einzige Abschrift - sie bleibt.
MI_BEISEITE=""
MI_FEST=""
mi_beiseite() {  # $1 Pfad -> nach $1.alt (Datei 0600, Ordner 0700)
    rm -rf "${1:?}.alt" 2>/dev/null
    if mv -T "$1" "$1.alt" 2>/dev/null; then
        if [ -d "$1.alt" ]; then chmod 0700 "$1.alt" 2>/dev/null; else chmod 0600 "$1.alt" 2>/dev/null; fi
        MI_BEISEITE="$MI_BEISEITE $1.alt"
    else
        MI_FEST="$MI_FEST $1"
    fi
}
if [ "$MI_MARKE_VORHER" != 1 ] && [ -e "$SICHER" ] && ! mi_sicherung_traegt "$MI_QCFG"; then
    mi_beiseite "$SICHER"
fi

echo "<INFO> Creating backup folder for upgrading $SICHER"
rm -rf "$MI_NEU" 2>/dev/null
mkdir -p "$MI_NEU/config" 2>/dev/null
chmod 0700 "$MI_NEU" 2>/dev/null
MI_OK=1
MI_GRUND=""

echo "<INFO> Backing up existing config files"
# Ohne Konfigordner gibt es nichts, was eine vorhandene Sicherung ersetzen
# duerfte: so sieht der zweite Versuch nach einem abgebrochenen Update aus
# (purge_installation hat den Ordner schon entfernt, Fall D1).
if [ -d "$MI_QCFG" ]; then
    cp -a "$MI_QCFG/." "$MI_NEU/config/" 2>/dev/null \
        || { MI_RC=$?; MI_OK=0; MI_GRUND="$MI_GRUND cp Rueckgabewert $MI_RC;"; ZS_FEHL="$ZS_FEHL Konfiguration"; }
else
    MI_OK=0
    MI_GRUND="$MI_GRUND keine Konfiguration unter $MI_QCFG;"
fi
MI_ABW=$(mi_abweichend "$MI_QCFG" "$MI_NEU/config")
[ -z "$MI_ABW" ] || { MI_OK=0; MI_GRUND="$MI_GRUND nicht in der Sicherung: $MI_ABW;"; ZS_FEHL="$ZS_FEHL Konfiguration"; }

# Eine Sicherung mit eigenen Einstellungen wird nie durch eine ohne ersetzt.
# Nach purge_installation kopiert der Installer die mitgelieferte Vorgabe
# nach config/plugins/<ordner>/; bricht er danach ab, ist ihre Kopie
# vollstaendig und heil - und traegt nichts mehr vom Anwender (Fall D3).
if [ "$MI_OK" = 1 ] && ! mi_sicherung_traegt "$MI_NEU/config" \
   && mi_sicherung_traegt "$SICHER/config"; then
    MI_OK=0
    MI_GRUND="$MI_GRUND die Einstellungen tragen nichts Eigenes, die vorhandene Sicherung schon;"
fi

# Der Zwischenname beim Austausch heisst seit 4.5.10 ".vorig": ".alt" ist
# seit Entscheidung 1 der Name fuer "beiseitegelegt, wird nie eingespielt".
if [ "$MI_OK" = 1 ]; then
    rm -rf "$SICHER.vorig" 2>/dev/null
    if [ -e "$SICHER" ] && ! mv -T "$SICHER" "$SICHER.vorig" 2>/dev/null; then
        rm -rf "$MI_NEU" 2>/dev/null
        echo "<WARNING> Die bisherige Sicherung liess sich nicht beiseitelegen; sie bleibt"
        echo "<WARNING> unangetastet: $SICHER"
        ZS_FEHL="$ZS_FEHL Update-Sicherung"
    elif mv -T "$MI_NEU" "$SICHER" 2>/dev/null; then
        rm -rf "$SICHER.vorig" 2>/dev/null
        echo "<OK> Konfiguration gesichert (Rechte 0700)."
    else
        [ -e "$SICHER.vorig" ] && mv -T "$SICHER.vorig" "$SICHER" 2>/dev/null
        rm -rf "$MI_NEU" 2>/dev/null
        echo "<WARNING> Die neue Sicherung liess sich nicht an ihren Platz bringen."
        echo "<WARNING> Platz und Rechte in $ARGV5/data/plugins pruefen."
        ZS_FEHL="$ZS_FEHL Update-Sicherung"
    fi
else
    rm -rf "$MI_NEU" 2>/dev/null
    echo "<WARNING> Die Einstellungen wurden NICHT neu gesichert:$MI_GRUND"
    if [ -d "$SICHER" ]; then
        echo "<WARNING> Die bisherige Sicherung bleibt unangetastet: $SICHER"
    fi
fi

# ===================================================================
# LIEF DER DIENST? (ab 4.5.10, I2 - Regeln/06 "Nach einem Update laeuft
# wieder, was lief")
# ===================================================================
#
# Bis 4.5.9 startete postupgrade.sh den Dienst nach JEDEM Update mit
# MI_START_TROTZ_WILLE=1 - auch einen bewusst angehaltenen, und der neu
# angelegte Merker soll_laufen hielt ihn danach am Leben (in WSL gemessen,
# Bericht installer Befund 2, Fall A). Jetzt wird VOR dem Anhalten gefragt:
# laeuft er ("status" 0) oder soll er laufen (Merker soll_laufen - ein
# abgestuerzter Dienst, den der Waechter gleich wieder holen wuerde)? Dann
# liegt data/plugins/<ordner>.lief_vorher NEBEN dem Ordner (purge raeumt ihn
# sonst ab), und postupgrade.sh startet nur damit. Lag die Marke schon, ist
# der Merker des abgebrochenen Updates die einzige Auskunft und bleibt.
MI_LIEF="$ARGV5/data/plugins/$ARGV3.lief_vorher"
MI_DAEMON="$ARGV5/system/daemons/plugins/$ARGV3"
if [ "$MI_MARKE_VORHER" = 1 ] && [ -f "$MI_LIEF" ]; then
    echo "<INFO> Der Merker eines abgebrochenen Updates bleibt: der Dienst lief vorher."
else
    rm -f "$MI_LIEF" 2>/dev/null
    if { [ -x "$MI_DAEMON" ] && "$MI_DAEMON" status >/dev/null 2>&1; } \
       || [ -f "$ARGV5/data/plugins/$ARGV3/soll_laufen" ]; then
        if : > "$MI_LIEF" 2>/dev/null; then
            echo "<INFO> Der Dienst lief - er wird nach dem Update wieder gestartet."
        else
            echo "<WARNING> Der Merker $MI_LIEF liess sich nicht anlegen - der Dienst"
            echo "<WARNING> startet nach dem Update erst auf Knopfdruck."
        fi
    else
        echo "<INFO> Der Dienst war bewusst angehalten - er bleibt nach dem Update aus."
    fi
fi

echo "<INFO> stoppe Midea2Lox"
# Ueber das Startskript beenden, nicht ueber killall.
#
# "killall midea2lox.py" hat nie etwas beendet: killall sucht nach dem
# PROZESSNAMEN, und der ist bei einem Skript mit Shebang-Zeile der
# Interpreter (python3), nicht der Dateiname. Nachgemessen meldet es
# "no process found", waehrend der Dienst weiterlaeuft - das Update lief
# also mit einem noch laufenden Dienst weiter.
if [ -x "$ARGV5/system/daemons/plugins/$ARGV3" ]; then
    "$ARGV5/system/daemons/plugins/$ARGV3" stop
else
    # Rueckfallebene: PID-Datei unmittelbar auswerten.
    #
    # Die Erkennung ist dieselbe wie in daemon/daemon (eigener_dienst):
    # argv[0] ein python-Interpreter, argv[1] gegen den Arbeitsordner des
    # Prozesses aufgeloest genau das eigene Programm. Bis 4.5.5 reichte der
    # DATEINAME irgendeines Arguments - gemessen 17.09.2026 in WSL kam damit
    # ein "tail -f ./midea2lox.py" im Datenordner durch und wurde beendet.
    #
    # Und "2>/dev/null" stand HINTER der Eingabeumleitung. Die Schale fuehrt
    # Umleitungen von links nach rechts aus: scheitert das Oeffnen von
    # /proc/<pid>/cmdline, ist der Fehlerkanal noch nicht umgelenkt, und die
    # Zeile "/proc/<pid>/cmdline: No such file or directory" steht im
    # Installationsprotokoll. Gemessen 17.09.2026 in WSL, beide Formen
    # nebeneinander.
    PIDDATEI="$ARGV5/data/plugins/$ARGV3/dienst.pid"
    PROGRAMM="$ARGV5/data/plugins/$ARGV3/midea2lox.py"
    unser_prozess() {  # $1 PID
        local a0 a1 wd ziel
        { IFS= read -r -d '' a0 && IFS= read -r -d '' a1; } 2>/dev/null < "/proc/$1/cmdline" || return 1
        case "${a0##*/}" in
            python|python3|python3.[0-9]|python3.[0-9][0-9]) ;;
            *) return 1 ;;
        esac
        [ "${a1##*/}" = "midea2lox.py" ] || return 1
        case "$a1" in
            /*) ziel=$a1 ;;
            *)  wd=$(readlink "/proc/$1/cwd" 2>/dev/null) || return 1
                ziel="${wd% (deleted)}/$a1" ;;
        esac
        ziel=${ziel//\/.\//\/}
        [ "$ziel" = "$PROGRAMM" ]
    }
    if [ -f "$PIDDATEI" ]; then
        PID=$(cat "$PIDDATEI" 2>/dev/null)
        case "$PID" in
            ''|*[!0-9]*) PID="" ;;
        esac
        if [ -n "$PID" ] && unser_prozess "$PID"; then
            kill "$PID" 2>/dev/null
            WARTE=0
            while [ $WARTE -lt 20 ] && kill -0 "$PID" 2>/dev/null; do
                sleep 0.25
                WARTE=$((WARTE + 1))
            done
            # Vor dem KILL erneut nachsehen: nach fuenf Sekunden kann die
            # Nummer schon einem anderen Programm gehoeren, und ein kill -9
            # an den Falschen ist nicht rueckgaengig zu machen. Bis 4.5.5
            # stand hier "sleep 2; kill -9" ohne jede weitere Pruefung.
            if unser_prozess "$PID"; then
                kill -9 "$PID" 2>/dev/null
            fi
        fi
        rm -f "$PIDDATEI"
    fi
fi

# ===================================================================
# M1 (4.5.18, Gruppe 15): DIE PYTHON-UMGEBUNG NEBEN DEN ORDNER
# ===================================================================
#
# purge_installation loescht bin/plugins/<ordner>/ samt venv (plugininstall.pl
# :1649, als loxberry) - BEVOR postinstall.sh laeuft. Scheiterte dort pip (kein
# Internet), stand der Dienst bis 4.5.17, bis jemand per SSH nachholte. Jetzt
# wandert die Umgebung nach bin/plugins/<ordner>.venv_vorher (der Punkt im Namen
# rettet sie wie .upgrade_sicherung), postinstall.sh holt sie zurueck. Dieselben
# Rechte wie das Loeschen durch den Installer (Schreiben am Elternordner); am
# Geraet zu messen (geraet_messung.sh venv). Scheitert das mv, bleibt das bisherige
# Verhalten. Lag die Marke schon (abgebrochenes Update) und ist .venv_vorher da,
# bleibt sie unangetastet - sie ist dann die einzige Umgebung.
MI_VV="$ARGV5/bin/plugins/$ARGV3.venv_vorher"
MI_VJETZT="$ARGV5/bin/plugins/$ARGV3/venv"
if [ "$MI_MARKE_VORHER" = 1 ] && [ -d "$MI_VV" ]; then
    echo "<INFO> Die Python-Umgebung eines abgebrochenen Updates bleibt beiseite: $MI_VV"
elif [ -d "$MI_VJETZT" ]; then
    rm -rf "${MI_VV:?}" 2>/dev/null
    if mv -T "$MI_VJETZT" "$MI_VV" 2>/dev/null; then
        echo "<OK> Python-Umgebung beiseitegelegt (fuer ein Update ohne Internet)."
    else
        echo "<WARNING> Die Python-Umgebung liess sich nicht beiseitelegen - ohne Internet steht"
        echo "<WARNING> der Dienst nach dem Update bis zum Nachholen (bisheriges Verhalten)."
    fi
fi

# Exit with Status 0

# ==== NETZ-EINSTELLUNGEN-UPDATE (automatisch eingefuegt, nicht doppeln) ====
# Zweitschrift NEBEN den Konfigurationsordner, zusaetzlich zur bisherigen
# Sicherung. Grund: der Installer kopiert config/* aus dem Archiv ueber
# config/plugins/<ordner> (plugininstall.pl Zeile 899, cp -r ohne -n) und
# ueberschreibt dabei die Datei des Nutzers. Bisher haing die Rettung allein
# an postupgrade.sh. Laeuft das aus irgendeinem Grund nicht durch, greift
# jetzt postinstall.sh auf diese Zweitschrift zu - sie liegt ausserhalb des
# ueberschriebenen Ordners und wird vom Installer nicht angefasst.
NETZ_BASE="${5:-$LBHOMEDIR}"
NETZ_PDIR="${3:-Midea2Lox}"
NETZ_CFG="$NETZ_BASE/config/plugins/$NETZ_PDIR"
# Nach INHALT entscheiden (mi_inhalt oben), nicht nach Groesse. Bis 4.5.7
# stand hier "[ -s ]": eine abgeschnittene Datei und die mitgelieferte
# Vorgabe verdraengten die heile Zweitschrift (Faelle C1-C3, D3).
# Und erst eine Nebendatei, dann umbenennen: "cp -p" direkt auf die
# Zweitschrift kappte sie, bevor die neue stand (Fall D2: nach einem Abbruch
# beim Schreiben blieb eine Zweitschrift mit 0 Byte). Die Meldung
# "Zweitschrift ... angelegt" stand bis 4.5.7 unbedingt am Ende, auch wenn
# nichts angelegt war (Fall D2).
mi_verloren() {  # $1 midea2lox.cfg -> 0, wenn sie fehlt, leer oder beschaedigt ist (nicht: Vorgabe, nur unvollstaendig)
    [ -s "$1" ] || return 0
    [ "$(tr -d '\000' < "$1" | wc -c)" -eq "$(wc -c < "$1")" ] || return 0
    grep -q '^[[:space:]]*\[default\][[:space:]]*$' "$1" || return 0
    grep -v '^[[:space:]]*[#;]' "$1" | grep -q '=' || return 0
    [ "$(tail -c 1 "$1" | wc -l)" -ne 1 ] && ! grep -q '^[[:space:]]*lox_timeout[[:space:]]*=' "$1"
}
mi_anfang() {  # midea2lox.cfg $1 traegt nur den Anfang von $2 (nach einem Stromausfall abgeschnitten)
    [ "${1##*/}" = midea2lox.cfg ] && [ -s "$1" ] && [ -f "$2" ] || return 1
    [ "$(wc -c < "$1")" -lt "$(wc -c < "$2")" ] && cmp -s -n "$(wc -c < "$1" | tr -d ' ')" "$1" "$2"
}
mi_zweitschrift() {  # $1 Dateiname im Konfigordner
    local q="$NETZ_CFG/$1" z="$NETZ_BASE/config/plugins/$NETZ_PDIR.backup.$1"
    if mi_inhalt "$1" "$q" && ! mi_anfang "$q" "$z"; then
        if zs_hinlegen "$q" "$z"; then
            echo "<INFO> Zweitschrift $1 angelegt."
        else
            rm -f "$z.neu" 2>/dev/null
            echo "<WARNING> Die Zweitschrift von $1 liess sich nicht anlegen;"
            echo "<WARNING> eine vorhandene bleibt unveraendert: $z"
            ZS_FEHL="$ZS_FEHL $1"
        fi
    elif [ -f "$z" ] && [ "$MI_MARKE_VORHER" = 1 ]; then
        echo "<WARNING> $1 fehlt, ist unvollstaendig oder die mitgelieferte Vorgabe -"
        echo "<WARNING> die Zweitschrift des abgebrochenen Updates bleibt unveraendert: $z"
    elif { [ "$1" = devices.cfg ] || { [ "$1" = midea2lox.cfg ] && { mi_verloren "$q" || mi_anfang "$q" "$z" || mi_vorgabe "$1" "$q"; }; }; } && mi_inhalt "$1" "$z"; then
        echo "<WARNING> $1 fehlt, ist leer oder beschaedigt oder die Vorgabe - der Inhalt"
        echo "<WARNING> kommt nach dem Update aus der Zweitschrift: $z"
    elif [ -f "$z" ]; then
        # I5: eine Zweitschrift aus einem FRUEHEREN Vorgang wird nicht
        # eingespielt (Entscheidung 1), sondern beiseitegelegt.
        mi_beiseite "$z"
    else
        echo "<INFO> $1 traegt keine eigenen Einstellungen - keine Zweitschrift angelegt."
    fi
}
mi_zweitschrift devices.cfg
mi_zweitschrift midea2lox.cfg
mi_zweitschrift mqtt_subscriptions.cfg

# Genau EINE Meldung fuer alles, was beiseitegelegt wurde (I5).
if [ -n "$MI_BEISEITE" ] || [ -n "$MI_FEST" ]; then
    MI_T="<WARNING> Ein Bestand aus einem frueheren Vorgang wird NICHT eingespielt."
    [ -n "$MI_BEISEITE" ] && MI_T="$MI_T Beiseitegelegt:$MI_BEISEITE (die Deinstallation raeumt es ab)."
    [ -n "$MI_FEST" ] && MI_T="$MI_T Nicht zu verschieben:$MI_FEST"
    echo "$MI_T"
fi

zs_schluss
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
