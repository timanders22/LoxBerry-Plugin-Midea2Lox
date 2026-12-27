# upgrade_daten.sh - den Datenordner eines Plugins ueber ein LoxBerry-Update tragen
# (gemeinsamer Baustein der LoxBerry-Plugins des Hauses; wird mit "." geladen, nicht ausgefuehrt)
#
# DIESE DATEI IST IN MEHREREN PLUGINS BYTEWEISE GLEICH.
# Die Stammfassung liegt unter Werkzeuge/gemeinsam/upgrade_daten.sh im Arbeitsordner. Jede Linie
# traegt eine Abschrift an der Wurzel ihres Archivs, neben preupgrade.sh. Ein LoxBerry-Plugin kann
# keine Datei eines anderen Plugins laden. Werkzeuge/upgrade_daten_einbauen.py legt die Abschrift
# byte-gleich hinein, ergaenzt preupgrade.sh, postinstall.sh und uninstall/uninstall um den Aufruf
# und meldet mit --pruefen jede Abschrift, die von der Stammfassung abweicht. Wer hier etwas
# aendert, aendert es in der Stammfassung, hebt UPGRADE_DATEN_FASSUNG an und verteilt danach.
#
# WARUM: Beim Upgrade ruft plugininstall.pl nach preupgrade.sh purge_installation und loescht
# data/plugins/<ordner>/ vollstaendig (Regeln/06). Am 14.11.2026 am LoxBerry gemessen: MGiSmart
# 1.1.43 verlor dabei ansage_regeln.json (Sperrzeiten und Merker der Ansage-Regeln) und die
# *_letzte.json, Chromecast4lox am 12.11.2026 zonen.json und mitglieder.json. Eine Liste
# einzelner Dateien vergisst, was spaeter dazukommt. Entscheidung des Hausherrn 14.11.2026: jede
# Linie traegt ihren ganzen Datenordner ueber das Update, ueber diesen einen Baustein.
#
# WIE DER INSTALLER DIE HAKEN RUFT (Geraet/2026-09-05/08_plugininstall.pl, LoxBerry 4.0.0.15,
# :853 preupgrade, :1311 postinstall, :1337 postupgrade):
#     cd "<arbeitsordner>" && sudo -n -u loxberry "<arbeitsordner>/<haken>.sh" \
#         <kennung> <name> <ordner> <fassung> <lbhomedir> <arbeitsordner>
# Der Arbeitsordner ist das ausgepackte NEUE Archiv; diese Datei liegt dort neben dem Skript und
# wird ueber dessen eigenen Ablageort geladen. Rueckgabe 1 eines Hakens meldet der Installer als
# Fehler und macht weiter (danach purge_installation), erst eine Rueckgabe groesser 1 bricht ab
# (:856-:863, &fail vor :886). Deshalb gibt upgrade_daten_sichern bei einem Fehler 2 zurueck.
# Vor postinstall.sh (:1304) hat der Installer data/ des neuen Archivs schon nach
# data/plugins/<ordner>/ kopiert (:1008-:1022, "cp -r <arbeitsordner>/data/*"); postinstall.sh laeuft
# bei jeder Installation, postupgrade.sh nur beim Update und erst danach.
#
# AUFRUF (setzt Werkzeuge/upgrade_daten_einbauen.py; Entscheidung des Hausherrn 14.11.2026: in allen
# Linien einheitlich am Anfang von postinstall.sh, vor jedem Dienststart der Linie; die Argumente
# werden oben im Skript genommen, weil manche Linien sie spaeter mit "set --" umsetzen):
#     preupgrade.sh  oben:              UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
#                                       upgrade_daten_anfang "$3" "$5" "<ablageort des skripts>"
#                    vor dem exit 0:    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
#     postinstall.sh oben:              upgrade_daten_zurueck "$3" "$5" "<ablageort des skripts>"
#     postupgrade.sh am Ende:           upgrade_daten_fertig "$UPGD_ORDNER" "$UPGD_WURZEL"   (ohne postupgrade.sh:
#                                       am Ende von postinstall.sh vor dem exit 0)
#
# WAHLWEISE ANGABEN DER LINIE (seit 1.1.0, 15.11.2026; Anlass Weissware 0.9.55: mit 1.0.0 kamen dort
# befehle/, antworten/ und hc_anmeldung.json ueber das Update zurueck, ein Auftrag mit 4 s Alter - der Dienst
# verwirft erst ab 60 s; und scheiterte das Sichern, blieb der Dienst aus, weil der eigene Fehlerweg der Linie
# hinter "|| exit 2" nie lief). Beide stehen in preupgrade.sh NACH der Zeile "UPGD_ORDNER=..." oben und VOR
# dem Aufruf unten; die Aufrufzeilen selbst bleiben wortgleich mit 1.0.0.
#     UPGD_ORDNER="$3"; UPGD_WURZEL="$5"          (oben, wie bisher)
#     UPGD_OHNE="befehle antworten hc_anmeldung.json"
#         Was ein Update bewusst NICHT ueberleben soll: Namen relativ zum Datenordner, durch je ein
#         Leerzeichen getrennt, ein Ordner faellt mit seinem ganzen Inhalt weg. Erlaubt sind nur
#         A-Z a-z 0-9 . _ / -, kein fuehrender oder abschliessender /, kein //, kein Teil . oder .., kein
#         Name doppelt, keine Muster. Ein unbrauchbarer Name ist ein <FAIL> mit Rueckgabe 2 - es wird
#         nichts gesichert und nichts zurechtgebogen; alle unbrauchbaren werden zusammen genannt. tar und
#         die Gegenzaehlung lassen genau dieselben Namen aus (tar --exclude=./NAME, find -path ./NAME
#         -prune; gemessen mit GNU tar 1.35: weder ./NAME2 noch ./sub/NAME werden getroffen). Die
#         <OK>-Zeile zaehlt und nennt, was davon vorhanden war und ausgelassen wurde.
#     upgd_bei_fehler() { if [ -f "$SICHER/$PFOLDER.backup.lief" ]; then : >"$PDATA/soll_laufen"; fi; }
#         Der Fehlerweg der Linie. Scheitert das Sichern, ruft upgd_abbruch ihn, NACHDEM der Baustein
#         seinen Rest (.neu) und die Marke <ordner>.upgrade_laeuft entfernt hat, mit dem Grund als $1 -
#         etwa um den Dienstmerker wieder anzulegen, den die Linie vor dem Sichern weggenommen hat. Erkannt
#         wird er an "command -v upgd_bei_fehler" (unter dash, bash und bash --posix gemessen: eine
#         Funktion meldet genau ihren Namen, eine fehlende nichts). Er laeuft in einer Unterschale und als
#         Bedingung eines if: ein "exit" darin beendet nur die Unterschale, und die Rueckgabe des Bausteins
#         bleibt 2. Endet er nicht mit 0, sagt es eine <FAIL>-Zeile.
# Ohne beide Angaben verhaelt sich 1.1.0 wie 1.0.0: dieselbe Sicherung, dieselben Meldungen, dieselben
# Rueckgaben (am 15.11.2026 in den dreizehn Faellen des Pilot-Pruefstands nebeneinander gemessen).
#
# SICHERN (preupgrade.sh): data/plugins/<ordner>/ vollstaendig, mit Unterordnern, Rechten und
# Zeitstempeln (tar), ohne *.lock, *.pid und Sockets, nach data/plugins/<ordner>.upgrade_daten/daten/
# - neben dem Ordner, den purge_installation loescht, nicht darin. Gebaut wird unter
# <ordner>.upgrade_daten.neu; danach wird gegengezaehlt: Art, Rechte und Verweisziel jedes Eintrags
# und die Pruefsumme jeder Datei, Quelle gegen Kopie (bis zu drei Versuche, falls ein Dienst in
# diesem Augenblick schreibt). Erst dann wird umbenannt; eine aeltere Sicherung faellt zuletzt.
# Misslingt etwas: <FAIL>, die Marke <ordner>.upgrade_laeuft wird entfernt und Rueckgabe 2 - der
# Installer bricht ab, und die bisherige Fassung bleibt mit ihrem Datenordner installiert.
# Die Marke faellt auch dann, wenn sie schon vor diesem Lauf lag: die Linie hat sie in diesem Lauf neu
# datiert, und eine liegende Marke sperrt den Dienststart der weiterhin installierten Fassung bis zu einer
# Stunde (Weissware 0.9.55, postinstall.sh: "Ohne trap bliebe der Dienst nach einer gescheiterten
# Installation eine Stunde gesperrt"); eine Sicherung, die von einem frueheren, nicht zu Ende gekommenen
# Update stammt, braucht die Marke nicht - der Baustein erkennt sie am Zeitpunkt (15.11.2026, Regeln/06).
#
# ZURUECKSPIELEN (postinstall.sh, ganz oben): jede Datei der Sicherung, die in der neuen
# Installation fehlt, kommt mit Rechten und Zeitstempel zurueck. Was die neue Installation schon
# angelegt hat (aus data/ des Archivs, aus einem Takt in der Luecke), wird NIE ueberschrieben; was
# davon nicht aus dem Archiv stammt und anders aussieht, wird mit Namen gemeldet. Eine Sicherung,
# die nicht aus diesem Update stammt (Zeitpunkt fehlt, aelter als 3600 s oder in der Zukunft),
# spielt nichts ein und bleibt liegen (Regeln/06, Sprachsteuerung 0.11.7). Danach wird die
# Sicherung entfernt - ausser eine Datei liess sich nicht zurueckspielen. Gibt es keine Sicherung
# (Neuinstallation, oder der zweite Lauf von postinstall.sh, den viele postupgrade.sh anstossen),
# geschieht nichts, ohne Meldung, Rueckgabe 0.
#
# ABGEBROCHENES UPDATE (seit 1.2.0): In der Sicherung liegt "offen", bis postinstall.sh sie zurueckgespielt
# hat. Findet das naechste preupgrade.sh "offen" noch vor, kam das vorige Update nicht so weit, und
# der Datenordner ist abgeraeumt oder traegt nur, was seitdem neu entstand. Dann bleibt die Sicherung,
# bekommt den neuen Zeitpunkt, und was der Datenordner schon wieder traegt, geht vor.
# Seit 1.3.0 haelt upgrade_daten_anfang als Erstes auch den Konfigordner und die Merker soll_laufen und
# start_gescheitert fest (<ordner>.upgrade_anfang); upgrade_daten_fertig raeumt ihn als Letztes ab. Findet das
# naechste preupgrade.sh ihn vor, kommt zuerst dieser Stand zurueck - in Dateien, die fehlen, leer sind oder der
# mitgelieferten gleichen (der des neuen und der des abgebrochenen Archivs) -, dann erst arbeitet die Linie.
# Was der Anwender seit dem Abbruch getan hat, gilt: Ist die Zweitschrift einer Datei, die vorher Inhalt trug,
# weg oder auf {} geleert, wurde geloescht. Der gelungene Start in dienst.sh raeumt die Merker weg, danach zaehlt
# soll_laufen im Datenordner; "stop" ebenso, ausser im Update selbst (UPGD_LAEUFT, setzt dieser Baustein).
# Bricht die Linie selbst mit 2 ab, bevor gesichert ist, blieb die bisherige Fassung unberuehrt, und upgd_ende raeumt
# <ordner>.upgrade_anfang ab. Setzt eine Linie spaeter ihr eigenes "trap ... EXIT", ruft sie darin upgd_ende "$rc".
# Traegt der Konfigordner noch Nummer und Geburtszeit von vorher, wurde der
# Datenordner nie abgeraeumt (plugininstall.pl raeumt config, bin, data in dieser Reihenfolge).
# Eine Datei, die leer oder nur ein Anfangsstueck der gesicherten ist, stammt aus einem abgebrochenen Kopieren
# und weicht der gesicherten. Eine Sicherung ohne "offen" hat der Baustein 1.1.0 nach einem Abbruch hinterlassen
# (er entfernt sie nach jedem gelungenen Zurueckspielen); sie zaehlt ebenso, ausser sie traegt "beiseite".
# Was seit dem Abbruch neu entstand, geht vor; der fruehere Stand solcher Dateien bleibt in
# <ordner>.upgrade_daten.alt bis zum naechsten Update.
#
# STROMAUSFALL: Der Installer loescht gleich nach preupgrade.sh. Ohne sync stehen die Kopien bis zu 30 s nur im
# Arbeitsspeicher, die Loeschung nach 5 s auf der Karte (auf ext4 gemessen: Originale weg, Kopien 0 Byte).
# Zurueckgespielt wird deshalb mit harten Verweisen auf die festgeschriebene Sicherung; kopiert nur, wo das nicht geht.
#
# WELCHES UPDATE: am Ablageort des Skripts erkannt (je Lauf ein eigener Ordner), nicht an der Uhr. Die Zeitregel
# gilt nur, wo dieser Vermerk fehlt.
#
# DIENST NACH EINEM GESCHEITERTEN EINBAU (seit 1.3.0): Sollte der Dienst vor dem Update laufen, legt
# upgrade_daten_zurueck den Vermerk start_gescheitert an, sofern die Linie ihn kennt. Der gelungene Start
# nimmt ihn weg. Bricht postinstall.sh vorher ab (kein Netz fuer pip), bleibt er: der Healthcheck meldet
# den Fehler statt "angehalten", und das naechste Update startet den Dienst. Ein Dienst, dessen letzter Start
# scheiterte, gilt dabei als gewollt (Heimkino: start_fehlschlaege; Zendure: Merker in <ordner>.bestand).
#
# Nur POSIX-sh (elf Linien rufen ihre Haken mit /bin/sh, auf dem LoxBerry dash), dazu GNU tar,
# find, md5sum, sort, du und df aus dem Grundsystem. Alle Namen tragen die Vorsilbe upgd_.

UPGRADE_DATEN_FASSUNG=1.3.0
export UPGD_LAEUFT=1

# Wurzel ist, was config/plugins, data/plugins UND config/system/general.json traegt (Regeln/06).
upgd_wurzel_ok() {
    [ -n "$1" ] && [ -d "$1/config/plugins" ] && [ -d "$1/data/plugins" ] \
        && [ -f "$1/config/system/general.json" ]
}

# Ein Ordnername ist ein schlichter Name - kein Pfad hinaus.
upgd_ordner_ok() {
    case "$1" in
        ''|.|..|*/*|*[!A-Za-z0-9._-]*) return 1 ;;
    esac
    return 0
}

# Ein Name aus UPGD_OHNE ist ein schlichter Pfad im Datenordner - nichts hinaus, nichts Mehrdeutiges.
upgd_name_ok() {
    case "$1" in
        ''|/*|*/|*//*|.|..|./*|../*|*/.|*/..|*/./*|*/../*|*[!A-Za-z0-9._/-]*) return 1 ;;
    esac
    return 0
}

# Was gegengezaehlt wird: je Eintrag Art, Rechte, Verweisziel und Pfad, dazu die Pruefsumme jeder
# Datei - ausgelassen genau das, was auch tar auslaesst. $2 = 1 laesst dazu die Namen aus UPGD_OHNE
# (upgd_ohne_ok) aus; das gilt nur fuer die Quelle - die Kopie wird ganz gezaehlt, damit auch ein Name
# auffaellt, den tar NICHT ausgelassen hat.
upgd_liste() {
    ( cd "$1" || exit 1
      upgd_l=""
      if [ "${2:-0}" = 1 ]; then upgd_l=${upgd_ohne_ok:-}; fi
      set -f; IFS=' '; set --
      for upgd_x in $upgd_l; do
          if [ $# = 0 ]; then set -- \( -path "./$upgd_x"; else set -- "$@" -o -path "./$upgd_x"; fi
      done
      if [ $# != 0 ]; then set -- "$@" \) -prune -o; fi
      find . "$@" \( -name '*.lock' -o -name '*.pid' -o -type s \) -prune -o -printf '%y %m %l|%P\n' \
          | LC_ALL=C sort
      find . "$@" \( -name '*.lock' -o -name '*.pid' -o -type s \) -prune -o -type f -exec md5sum {} + \
          | LC_ALL=C sort
    )
}

# Leer, nur Leerraum oder Nullbytes, {} oder [].
upgd_ohne_inhalt() {
    case "$(head -c 64 "$1" 2>/dev/null | tr -d ' \t\r\n\000')" in
        ''|'{}'|'[]') return 0 ;;
    esac
    return 1
}

# Fehlt oder steht auf {} oder []: so hinterlaesst es nur ein Loeschen im Plugin, 0 Byte sind ein Schaden.
upgd_geleert() {
    [ -e "$1" ] || return 0
    [ -s "$1" ] || return 1
    case "$(head -c 64 "$1" 2>/dev/null | tr '\000' 'x' | tr -d ' \t\r\n')" in
        '{}'|'[]') return 0 ;;
    esac
    return 1
}

# $1 Datei im Konfigordner: Trug eine Zweitschrift von ihr beim Anfang Inhalt, und ist jede davon jetzt weg oder geleert?
upgd_bewusst() {
    upgd_b=1
    while IFS= read -r upgd_x; do
        case "$upgd_x" in *".${1##*/}") ;; *) continue ;; esac
        [ ! -e "${upgd_k%/*}/$upgd_x.alt" ] && upgd_geleert "${upgd_k%/*}/$upgd_x" || return 1
        upgd_b=0
    done 2>/dev/null <"$upgd_a/zweitschriften"
    return $upgd_b
}

# Nummer und Geburtszeit eines Ordners; leer, wo das Dateisystem keine Geburtszeit fuehrt.
upgd_kennung() {
    stat -c '%i %w' "$1" 2>/dev/null | grep '[0-9]:[0-9]'
}

upgd_ort() {
    ( cd "$1" 2>/dev/null && pwd -P )
}

# Auf die Karte schreiben. Nur dieses Dateisystem - ein haengendes Netzlaufwerk hielte sonst das Update auf.
upgd_fest() {
    sync -f "$1/config/plugins" "$1/data/plugins" 2>/dev/null || timeout 60 sync 2>/dev/null || :
}

# Ist $2 leer, voller Nullbytes oder ein Anfangsstueck von $1, also der Rest eines abgebrochenen Kopierens?
upgd_rumpf() {
    [ -f "$1" ] && [ -f "$2" ] && [ -r "$2" ] && [ ! -L "$2" ] || return 1
    ! cmp -s "$1" "$2" || return 1
    [ "$(tr -d '\000' <"$2" 2>/dev/null | head -c 1 | wc -c)" != 0 ] || return 0
    upgd_g=$(stat -c %s "$2" 2>/dev/null) || return 1
    [ "$upgd_g" -lt "$(stat -c %s "$1" 2>/dev/null || echo 0)" ] && cmp -s -n "$upgd_g" "$1" "$2"
}

# $1 Datei im Konfigordner: Gleicht ihr eine Zweitschrift? Dann hat das Plugin sie so gespeichert.
upgd_gespeichert() {
    for upgd_x in "$upgd_k".*".${1##*/}"; do
        [ ! -f "$upgd_x" ] || ! cmp -s "$upgd_x" "$upgd_k/$1" || return 0
    done
    return 1
}

# Wartet in $1 eine Sicherung, die nie ganz zurueckgespielt wurde?
upgd_liegt() {
    [ ! -L "$1" ] && [ ! -e "$1/beiseite" ] && [ -n "$(ls -A "$1/daten" 2>/dev/null)" ]
}

# Diese Sicherung nicht mehr einspielen.
upgd_erledigt() {
    { true >"$1/beiseite"; } 2>/dev/null || :
    rm -f "$1/offen" 2>/dev/null
}

# Was dem Datenordner aus der liegenden Sicherung fehlt oder dort nur angefangen ist; 0, wenn danach alles da ist.
upgd_ergaenzen() {
    upgd_z="$upgd_d.upgrade_daten"
    upgd_liegt "$upgd_z" || return 1
    mkdir -p "$upgd_d" 2>/dev/null
    find "$upgd_z/daten" -type f -printf '%P\n' 2>/dev/null | while IFS= read -r upgd_x; do
        ! upgd_rumpf "$upgd_z/daten/$upgd_x" "$upgd_d/$upgd_x" || rm -f "$upgd_d/$upgd_x" 2>/dev/null
    done
    tar -C "$upgd_z/daten" --exclude=./soll_laufen --exclude=./start_gescheitert -cf - . 2>/dev/null \
        | tar -C "$upgd_d" --skip-old-files -xpf - 2>/dev/null \
        && upgd_alle_da "$upgd_z/daten" "$upgd_d" 1 && { true >"$upgd_z/gemischt"; } 2>/dev/null
}

# Liegt in $1 auf dem Weg zu $2 etwas anderes als ein Ordner? Dann hat das Plugin die Stelle neu belegt.
upgd_belegt() {
    upgd_e=$2
    while :; do
        case "$upgd_e" in */*) upgd_e=${upgd_e%/*} ;; *) return 1 ;; esac
        if [ -L "$1/$upgd_e" ]; then return 0; fi
        if [ -e "$1/$upgd_e" ]; then [ ! -d "$1/$upgd_e" ] || return 1; return 0; fi
    done
}

# Traegt $2 jeden Eintrag aus $1? $3 = 1 laesst die Dienstmerker aus.
upgd_alle_da() {
    ( cd "$1" && find . -mindepth 1 -print ) 2>/dev/null | (
        while IFS= read -r upgd_x; do
            [ "${3:-0}" = 1 ] && case "$upgd_x" in ./soll_laufen|./start_gescheitert) continue ;; esac
            [ -e "$2/$upgd_x" ] || [ -L "$2/$upgd_x" ] || upgd_belegt "$2" "$upgd_x" || exit 1
        done )
}

# Lief seit dem Abbruch eine andere Installation zu Ende? Der Installer legt data/system/install/<ordner> zuletzt neu an.
upgd_ueberholt() {
    upgd_g=$(stat -c %W "$upgd_k" 2>/dev/null) || upgd_g=0
    upgd_x=$(stat -c %W "${upgd_k%/config/plugins/*}/data/system/install/${upgd_k##*/}" 2>/dev/null) || upgd_x=0
    [ "$upgd_g" -gt 0 ] 2>/dev/null && [ "$upgd_x" -ge "$upgd_g" ] 2>/dev/null
}

# preupgrade.sh nach einem abgebrochenen Update: dessen Ausgangszustand herstellen. $1 Ordner des neuen Archivs.
upgd_wiederherstellen() {
    mkdir -p "$upgd_k" "$upgd_d" 2>/dev/null
    chmod --reference="$upgd_a/config" "$upgd_k" 2>/dev/null
    ( cd "$upgd_a/config" && find . -mindepth 1 -type d -printf '%m %P\n' ) 2>/dev/null | while IFS= read -r upgd_x; do
        [ -d "$upgd_k/${upgd_x#* }" ] || mkdir -m "${upgd_x%% *}" "$upgd_k/${upgd_x#* }" 2>/dev/null
    done
    upgd_zahl=0; upgd_da_namen=""; upgd_weg_namen=""
    find "$upgd_a/config" ! -type d -printf '%P\n' 2>/dev/null >"$upgd_a/liste" || upgd_fehlt=" ganzer Konfigordner"
    while IFS= read -r upgd_p; do
        upgd_q="$upgd_a/config/$upgd_p"; upgd_t="$upgd_k/$upgd_p"
        if [ -e "$upgd_t" ] || [ -L "$upgd_t" ]; then
            cmp -s "$upgd_q" "$upgd_t" && continue
            upgd_ohne_inhalt "$upgd_q" && continue
            upgd_ohne_inhalt "$upgd_t" || cmp -s "$1/config/$upgd_p" "$upgd_t" || cmp -s "$upgd_a/vorgabe/$upgd_p" "$upgd_t" \
                || { upgd_rumpf "$upgd_q" "$upgd_t" && ! upgd_gespeichert "$upgd_p"; } || continue
        fi
        if upgd_geleert "$upgd_t" && upgd_bewusst "$upgd_p"; then
            upgd_weg_namen="$upgd_weg_namen $upgd_p"
            continue
        fi
        if cp -pP "$upgd_q" "$upgd_t.upgd_teil" 2>/dev/null && mv -f "$upgd_t.upgd_teil" "$upgd_t" 2>/dev/null; then
            upgd_zahl=$((upgd_zahl + 1)); upgd_da_namen="$upgd_da_namen $upgd_p"
        else
            rm -f "$upgd_t.upgd_teil" 2>/dev/null
            upgd_fehlt="$upgd_fehlt $upgd_p"
        fi
    done <"$upgd_a/liste" || :
    if [ -z "$upgd_ganz" ] && upgd_ergaenzen; then upgd_ganz=1; fi
    if [ -n "$upgd_heil" ]; then [ -e "$upgd_a/gelegt" ]; else upgd_ueberholt; fi || for upgd_x in soll_laufen start_gescheitert; do
        [ ! -f "$upgd_a/merker/$upgd_x" ] || [ -e "$upgd_d/$upgd_x" ] || cp -p "$upgd_a/merker/$upgd_x" "$upgd_d/$upgd_x" 2>/dev/null \
            || upgd_fehlt="$upgd_fehlt $upgd_x"
    done
    echo "<INFO> Das vorige Update wurde nicht zu Ende gefuehrt - sein Ausgangszustand ist wiederhergestellt ($upgd_zahl Einstellungsdatei(en)$(echo "${upgd_da_namen:+:$upgd_da_namen}" | cut -c1-300))."
    [ -z "$upgd_weg_namen" ] || echo "<INFO> Seitdem im Plugin geloescht, nicht zurueckgeholt:$upgd_weg_namen"
    [ -z "$upgd_fehlt" ] || echo "<WARNING> Nicht wiederhergestellt:$(echo "$upgd_fehlt" | cut -c1-300)"
}

# preupgrade.sh (ganz oben): $1 Ordner, $2 LoxBerry-Wurzel, $3 Ordner des neuen Archivs. Rueckgabe immer 0;
# unbrauchbare Angaben meldet die Linie oder upgrade_daten_sichern.
upgrade_daten_anfang() {
    upgd_ordner_ok "$1" && upgd_wurzel_ok "$2" || return 0
    upgd_d="$2/data/plugins/$1"
    upgd_k="$2/config/plugins/$1"
    upgd_a="$upgd_d.upgrade_anfang"
    upgd_ganz=""      # der Datenordner traegt alles, eine offene Sicherung wird nicht mehr gebraucht
    upgd_heil=""      # nach dem abgebrochenen Update wurde nie abgeraeumt
    upgd_halb=""      # es wurde abgeraeumt, die alte Fassung ist nicht mehr installiert
    upgd_wartet=""    # raeumt upgd_ende ab, wenn die Linie selbst abbricht
    upgd_fehlt=""     # was sich vom festgehaltenen Stand nicht zurueckbringen liess
    [ ! -d "$upgd_a" ] && [ ! -d "$upgd_d.upgrade_daten" ] \
        || find "$upgd_k" "$upgd_d" -name '*.upgd_teil' -type f -exec rm -f {} + 2>/dev/null || :
    if [ -d "$upgd_a/config" ] && [ ! -L "$upgd_a" ]; then
        upgd_x=$(upgd_kennung "$upgd_k") || :
        if [ -n "$upgd_x" ] && [ "$upgd_x" = "$(cat "$upgd_a/ordner" 2>/dev/null)" ]; then upgd_ganz=1; upgd_heil=1; else upgd_halb=1; fi
        upgd_wiederherstellen "$3"
        # Die Linien erkennen eine Wiederholung an der Marke; ein Abbruch mit trap hat sie mitgenommen.
        [ -f "$upgd_d.upgrade_laeuft" ] || date +%s >"$upgd_d.upgrade_laeuft" 2>/dev/null || :
        [ -z "$upgd_fehlt" ] || return 0
    elif upgd_liegt "$upgd_d.upgrade_daten"; then
        if upgd_ergaenzen; then upgd_ganz=1; fi
        echo "<INFO> Von einem frueheren Update liegt noch eine Sicherung des Datenordners - was seitdem fehlte, ist wieder da."
    fi
    for upgd_x in "$upgd_d" "$upgd_d.bestand"; do
        [ -f "$upgd_x/start_gescheitert" ] || [ -f "$upgd_x/start_fehlschlaege" ] || continue
        [ -e "$upgd_x/soll_laufen" ] || { true >"$upgd_x/soll_laufen"; } 2>/dev/null || :
    done
    for upgd_versuch in 1 2; do
        rm -rf "$upgd_a.neu" 2>/dev/null
        ( umask 077 && mkdir "$upgd_a.neu" "$upgd_a.neu/config" "$upgd_a.neu/merker" ) 2>/dev/null || break
        if [ -d "$upgd_k" ]; then
            cp -a "$upgd_k/." "$upgd_a.neu/config/" 2>/dev/null && diff -r "$upgd_k" "$upgd_a.neu/config" >/dev/null 2>&1 || continue
        fi
        for upgd_x in soll_laufen start_gescheitert; do
            [ ! -f "$upgd_d/$upgd_x" ] || cp -p "$upgd_d/$upgd_x" "$upgd_a.neu/merker/" 2>/dev/null
        done
        [ ! -d "$3/config" ] || cp -a "$3/config" "$upgd_a.neu/vorgabe" 2>/dev/null
        upgd_ort "$3" >"$upgd_a.neu/lauf"
        for upgd_x in "$upgd_k".*; do
            if [ -f "$upgd_x" ] && ! upgd_ohne_inhalt "$upgd_x"; then printf '%s\n' "${upgd_x##*/}"; fi
        done >"$upgd_a.neu/zweitschriften"
        if [ -n "$upgd_ganz" ] || ! upgd_liegt "$upgd_d.upgrade_daten"; then upgd_kennung "$upgd_k" >"$upgd_a.neu/ordner" || :; fi
        upgd_fest "$2"
        [ -z "$upgd_ganz" ] || [ ! -d "$upgd_d.upgrade_daten" ] || upgd_erledigt "$upgd_d.upgrade_daten"
        rm -rf "$upgd_a" 2>/dev/null
        if mv -T "$upgd_a.neu" "$upgd_a" 2>/dev/null; then
            upgd_wartet=$upgd_a
            trap upgd_ende EXIT
            return 0
        fi
    done
    rm -rf "$upgd_a.neu" 2>/dev/null
    echo "<WARNING> upgrade_daten: die Einstellungen liessen sich nicht fuer den Fall eines Abbruchs festhalten ($upgd_a). Das Update laeuft weiter."
    return 0
}

# Beim Verlassen von preupgrade.sh. Ein Signal (ab 128) ist kein geordneter Abbruch.
upgd_ende() {
    upgd_rc=${1:-$?}
    if [ -n "${upgd_wartet:-}" ] && [ "$upgd_rc" -gt 1 ] && [ "$upgd_rc" -lt 128 ]; then rm -rf "$upgd_wartet" 2>/dev/null; fi
    return 0
}

# Fuer Linien mit eigener Zeitregel: Stammt der festgehaltene Stand aus diesem Update? $3 Ablageort des Skripts.
upgrade_daten_dieser_lauf() {
    upgd_ordner_ok "$1" && upgd_wurzel_ok "$2" || return 1
    upgd_x=$(cat "$2/data/plugins/$1.upgrade_anfang/lauf" 2>/dev/null) || :
    [ -n "$upgd_x" ] && [ "$upgd_x" = "$(upgd_ort "$3")" ]
}

# postupgrade.sh (am Ende): $1 Ordner, $2 LoxBerry-Wurzel. Den Stand fuer den Abbruchfall abraeumen.
upgrade_daten_fertig() {
    upgd_ordner_ok "$1" && upgd_wurzel_ok "$2" || return 0
    upgd_a="$2/data/plugins/$1.upgrade_anfang"
    upgd_fest "$2"
    rm -rf "$upgd_a" "$upgd_a.neu" 2>/dev/null
    [ ! -e "$upgd_a" ] || echo "<WARNING> upgrade_daten: $upgd_a liess sich nicht entfernen."
    return 0
}

upgd_abbruch() {   # $1 Grund
    echo "<FAIL> $1"
    if [ -n "${upgd_halb:-}" ]; then
        echo "<FAIL> Die Aktualisierung wird abgebrochen. Schon die vorige blieb unvollstaendig - Ursache beheben und das Update wiederholen."
    else
        echo "<FAIL> Die Aktualisierung wird abgebrochen; die bisherige Fassung bleibt mit ihrem Datenordner installiert."
    fi
    if [ -n "$upgd_n" ]; then
        rm -rf "$upgd_n" 2>/dev/null
    fi
    if [ -n "$upgd_marke" ]; then
        rm -f "$upgd_marke" 2>/dev/null
        if [ -z "${upgd_fehlt:-}" ]; then
            [ -z "${upgd_halb:-}" ] || upgd_fest "$upgd_w"
            rm -rf "${upgd_marke%.upgrade_laeuft}.upgrade_anfang" 2>/dev/null
        fi
    fi
    if [ "$(command -v upgd_bei_fehler 2>/dev/null)" = upgd_bei_fehler ]; then
        if ( upgd_bei_fehler "$1" ); then
            :
        else
            echo "<FAIL> upgrade_daten: der Fehlerweg der Linie (upgd_bei_fehler) endete mit Rueckgabe $?."
        fi
    fi
    return 2
}

# Bricht das Update vor dem Abraeumen ab, soll die alte Fassung ihren Dienstmerker noch haben: Haelt der Anwender den
# Dienst dann an, nimmt sie ihn weg, und die Wiederholung sieht es. Die Marke sperrt den Start, das Abraeumen loescht ihn.
upgd_merker_legen() {
    if [ -f "$upgd_q.upgrade_anfang/merker/soll_laufen" ] && { true >"$upgd_q/soll_laufen"; } 2>/dev/null; then
        { true >"$upgd_q.upgrade_anfang/gelegt"; } 2>/dev/null || :
    fi
    upgd_fest "$upgd_w"
}

# preupgrade.sh: $1 Ordner (drittes Argument des Installers), $2 LoxBerry-Wurzel (fuenftes).
# Rueckgabe 0 gesichert oder nichts zu sichern, 2 Fehler (das Update muss abbrechen).
upgrade_daten_sichern() {
    upgd_o=$1
    upgd_w=$2
    upgd_n=""
    upgd_marke=""
    upgd_wartet=""
    if ! upgd_ordner_ok "$upgd_o"; then
        upgd_abbruch "upgrade_daten: unbrauchbarer Ordnername '$upgd_o' - der Datenordner wurde nicht gesichert."
        return 2
    fi
    if ! upgd_wurzel_ok "$upgd_w"; then
        upgd_abbruch "upgrade_daten: kein LoxBerry-Wurzelverzeichnis ('$upgd_w') - der Datenordner wurde nicht gesichert."
        return 2
    fi
    upgd_marke="$upgd_w/data/plugins/$upgd_o.upgrade_laeuft"
    upgd_q="$upgd_w/data/plugins/$upgd_o"
    upgd_z="$upgd_q.upgrade_daten"
    if [ -n "${upgd_fehlt:-}" ]; then
        upgd_abbruch "upgrade_daten: der Stand vor dem abgebrochenen Update liess sich nicht ganz zurueckbringen (Karte voll?). Er bleibt liegen: $upgd_q.upgrade_anfang"
        return 2
    fi
    upgd_ohne_ok=""
    upgd_ohne_falsch=""
    upgd_r=${UPGD_OHNE:-}
    while [ -n "$upgd_r" ]; do
        upgd_x=${upgd_r%% *}
        if [ "$upgd_x" = "$upgd_r" ]; then upgd_r=""; else upgd_r=${upgd_r#* }; fi
        [ -n "$upgd_x" ] || continue
        if ! upgd_name_ok "$upgd_x"; then
            upgd_ohne_falsch="$upgd_ohne_falsch '$upgd_x'"
            continue
        fi
        case " $upgd_ohne_ok " in
            *" $upgd_x "*) upgd_ohne_falsch="$upgd_ohne_falsch '$upgd_x' (doppelt)" ;;
            *) upgd_ohne_ok="${upgd_ohne_ok:+$upgd_ohne_ok }$upgd_x" ;;
        esac
    done
    if [ -n "$upgd_ohne_falsch" ]; then
        upgd_abbruch "upgrade_daten: unbrauchbare Angabe in UPGD_OHNE:$upgd_ohne_falsch - erlaubt sind Namen relativ zum Datenordner aus A-Z a-z 0-9 . _ / - (kein fuehrender /, kein . oder .., keiner doppelt). Nichts gesichert."
        return 2
    fi
    for upgd_t in tar find md5sum sort du df cmp; do
        if ! command -v "$upgd_t" >/dev/null 2>&1; then
            upgd_abbruch "upgrade_daten: das Programm $upgd_t fehlt - der Datenordner liesse sich nicht pruefbar sichern."
            return 2
        fi
    done
    upgd_offen=""
    if upgd_liegt "$upgd_z"; then
        upgd_offen=1
        echo "<INFO> Ein frueheres Update wurde nicht zu Ende gefuehrt - seine Sicherung des Datenordners wird weiterverwendet."
        if [ ! -L "$upgd_q" ] && [ -z "$(ls -A "$upgd_q" 2>/dev/null)" ] && { [ ! -e "$upgd_q" ] || [ -r "$upgd_q" ]; }; then
            date +%s >"$upgd_z/zeitpunkt" 2>/dev/null
            if [ $(($(date +%s) - $(grep -x '[0-9][0-9]*' "$upgd_z/zeitpunkt" 2>/dev/null || echo 0))) -gt 60 ]; then
                upgd_abbruch "upgrade_daten: der Zeitpunkt der Sicherung liess sich nicht schreiben: $upgd_z/zeitpunkt"
                return 2
            fi
            cp "$upgd_q.upgrade_anfang/lauf" "$upgd_z/lauf" 2>/dev/null || rm -f "$upgd_z/lauf" 2>/dev/null
            { true >"$upgd_z/offen"; } 2>/dev/null || :
            upgd_fest "$upgd_w"
            return 0
        fi
    fi
    if [ ! -e "$upgd_q" ] && [ ! -L "$upgd_q" ]; then
        echo "<INFO> Kein Datenordner vorhanden - nichts zu sichern ($upgd_q)."
        upgd_fest "$upgd_w"
        return 0
    fi
    if [ ! -d "$upgd_q" ] || [ ! -r "$upgd_q" ] || [ ! -x "$upgd_q" ]; then
        upgd_abbruch "upgrade_daten: der Datenordner ist kein lesbarer Ordner: $upgd_q"
        return 2
    fi
    if [ -z "$(ls -A "$upgd_q" 2>/dev/null)" ]; then
        echo "<INFO> Der Datenordner ist leer - nichts zu sichern ($upgd_q)."
        upgd_merker_legen
        return 0
    fi
    upgd_bedarf=$(du -sk "$upgd_q" 2>/dev/null | awk 'NR == 1 { print $1 }')
    upgd_frei=$(df -Pk "$upgd_w/data/plugins" 2>/dev/null | awk 'NR == 2 { print $4 }')
    case "$upgd_bedarf" in ''|*[!0-9]*) upgd_bedarf="" ;; esac
    case "$upgd_frei" in ''|*[!0-9]*) upgd_frei="" ;; esac
    if [ -z "$upgd_bedarf" ] || [ -z "$upgd_frei" ]; then
        upgd_abbruch "upgrade_daten: der Platzbedarf liess sich nicht messen (du/df) - nichts gesichert."
        return 2
    fi
    if [ "$upgd_frei" -lt $((upgd_bedarf + 10240)) ]; then
        upgd_abbruch "upgrade_daten: zu wenig Platz - die Sicherung braucht $upgd_bedarf kB und 10240 kB Reserve, frei sind $upgd_frei kB."
        return 2
    fi

    upgd_n="$upgd_z.neu"
    rm -rf "$upgd_n" 2>/dev/null
    if [ -e "$upgd_n" ] || [ -L "$upgd_n" ]; then
        upgd_abbruch "upgrade_daten: ein Rest einer frueheren Sicherung laesst sich nicht entfernen (Rechte?): $upgd_n"
        return 2
    fi
    if ! ( umask 077 && mkdir "$upgd_n" ) 2>/dev/null; then
        upgd_abbruch "upgrade_daten: die Sicherung laesst sich nicht anlegen (Rechte? Platz?): $upgd_n"
        return 2
    fi
    upgd_versuch=0
    upgd_gleich=0
    while [ "$upgd_versuch" -lt 3 ]; do
        upgd_versuch=$((upgd_versuch + 1))
        rm -rf "$upgd_n/daten" 2>/dev/null
        if ! ( umask 077 && mkdir "$upgd_n/daten" ) 2>/dev/null; then
            break
        fi
        { ( set -f; IFS=' '; set --
            for upgd_x in $upgd_ohne_ok; do set -- "$@" "--exclude=./$upgd_x"; done
            tar -C "$upgd_q" --exclude='*.lock' --exclude='*.pid' "$@" --warning=no-file-ignored -cf - . \
                2>"$upgd_n/fehler_lesen"
          )
          echo $? >"$upgd_n/rc_lesen"
        } | tar -C "$upgd_n/daten" -xpf - 2>"$upgd_n/fehler_schreiben"
        upgd_rc_s=$?
        upgd_rc_l=$(cat "$upgd_n/rc_lesen" 2>/dev/null)
        upgd_liste "$upgd_q" 1 >"$upgd_n/liste_quelle" 2>/dev/null
        upgd_liste "$upgd_n/daten" >"$upgd_n/liste_kopie" 2>/dev/null
        if [ "$upgd_rc_l" = 0 ] && [ "$upgd_rc_s" = 0 ] && [ -s "$upgd_n/liste_quelle" ] \
           && cmp -s "$upgd_n/liste_quelle" "$upgd_n/liste_kopie"; then
            upgd_gleich=1
            break
        fi
        sleep 1
    done
    if [ "$upgd_gleich" != 1 ]; then
        echo "<FAIL> upgrade_daten: die Kopie des Datenordners gleicht ihrer Quelle nach $upgd_versuch Versuch(en) nicht"
        echo "<FAIL> (tar lesen rc=${upgd_rc_l:-?}, schreiben rc=${upgd_rc_s:-?}). Meldungen:"
        cat "$upgd_n/fehler_lesen" "$upgd_n/fehler_schreiben" 2>/dev/null | head -n 10 | sed 's/^/<FAIL>     /'
        if [ -f "$upgd_n/liste_quelle" ] && [ -f "$upgd_n/liste_kopie" ]; then
            diff "$upgd_n/liste_quelle" "$upgd_n/liste_kopie" 2>/dev/null | grep '^[<>]' | head -n 10 \
                | sed 's/^/<FAIL>     /'
        fi
        upgd_abbruch "upgrade_daten: der Datenordner liess sich nicht vollstaendig sichern: $upgd_q"
        return 2
    fi
    upgd_dateien=$(grep -c '^f ' "$upgd_n/liste_quelle" 2>/dev/null)
    upgd_ordner=$(grep -c '^d ' "$upgd_n/liste_quelle" 2>/dev/null)
    upgd_aus=$( cd "$upgd_q" && set -f && IFS=' ' && set -- \
        && for upgd_x in $upgd_ohne_ok; do set -- "$@" -path "./$upgd_x" -prune -o; done \
        && find . "$@" \( -name '*.lock' -o -name '*.pid' -o -type s \) -prune -print 2>/dev/null | wc -l)
    upgd_ohne_m=0; upgd_ohne_n=0; upgd_ohne_da=""
    upgd_r=$upgd_ohne_ok
    while [ -n "$upgd_r" ]; do
        upgd_x=${upgd_r%% *}
        if [ "$upgd_x" = "$upgd_r" ]; then upgd_r=""; else upgd_r=${upgd_r#* }; fi
        upgd_ohne_m=$((upgd_ohne_m + 1))
        if [ -e "$upgd_q/$upgd_x" ] || [ -L "$upgd_q/$upgd_x" ]; then
            upgd_ohne_n=$((upgd_ohne_n + 1)); upgd_ohne_da="$upgd_ohne_da $upgd_x"
        fi
    done
    rm -f "$upgd_n/rc_lesen" "$upgd_n/fehler_lesen" "$upgd_n/fehler_schreiben" "$upgd_n/liste_kopie" 2>/dev/null
    if [ -n "$upgd_offen" ]; then
        find "$upgd_z/daten" -type f -printf '%P\n' 2>/dev/null | while IFS= read -r upgd_x; do
            ! upgd_rumpf "$upgd_z/daten/$upgd_x" "$upgd_n/daten/$upgd_x" || rm -f "$upgd_n/daten/$upgd_x" 2>/dev/null
        done
        tar -C "$upgd_z/daten" -cf - . 2>/dev/null | tar -C "$upgd_n/daten" --skip-old-files -xpf - 2>/dev/null
        if ! upgd_alle_da "$upgd_z/daten" "$upgd_n/daten"; then
            upgd_abbruch "upgrade_daten: die Sicherung des abgebrochenen Updates liess sich nicht uebernehmen: $upgd_z"
            return 2
        fi
    fi
    true >"$upgd_n/offen"
    cp "$upgd_q.upgrade_anfang/lauf" "$upgd_n/lauf" 2>/dev/null
    date +%s >"$upgd_n/zeitpunkt" 2>/dev/null
    if ! grep -qx '[0-9][0-9]*' "$upgd_n/zeitpunkt" 2>/dev/null; then
        upgd_abbruch "upgrade_daten: der Zeitpunkt der Sicherung liess sich nicht schreiben: $upgd_n/zeitpunkt"
        return 2
    fi
    rm -rf "$upgd_z.alt" 2>/dev/null
    if [ -e "$upgd_z" ] || [ -L "$upgd_z" ]; then
        if ! mv "$upgd_z" "$upgd_z.alt" 2>/dev/null; then
            upgd_abbruch "upgrade_daten: eine aeltere Sicherung laesst sich nicht beiseitelegen: $upgd_z"
            return 2
        fi
    fi
    if ! mv "$upgd_n" "$upgd_z" 2>/dev/null; then
        if [ -e "$upgd_z.alt" ]; then
            mv "$upgd_z.alt" "$upgd_z" 2>/dev/null
        fi
        upgd_abbruch "upgrade_daten: die Sicherung laesst sich nicht an ihren Platz bringen: $upgd_z"
        return 2
    fi
    upgd_n=""
    upgd_anders=""
    if [ -n "$upgd_offen" ] || [ -e "$upgd_z.alt/gemischt" ]; then
        find "$upgd_z.alt/daten" -type f -printf '%P\n' >"$upgd_z.alt/liste" 2>/dev/null
        while IFS= read -r upgd_x; do
            if [ ! -f "$upgd_z/daten/$upgd_x" ] || cmp -s "$upgd_z.alt/daten/$upgd_x" "$upgd_z/daten/$upgd_x"; then
                rm -f "$upgd_z.alt/daten/$upgd_x" 2>/dev/null
            else
                upgd_anders="$upgd_anders $upgd_x"
            fi
        done <"$upgd_z.alt/liste"
    fi
    if [ -n "$upgd_anders" ]; then
        echo "<INFO> Seit dem abgebrochenen Update neu entstanden und behalten:$(echo "$upgd_anders" | cut -c1-300)"
        echo "<INFO> Ihr frueherer Stand bleibt bis zum naechsten Update liegen: $upgd_z.alt/daten"
    else
        rm -rf "$upgd_z.alt" 2>/dev/null
    fi
    chmod 700 "$upgd_z" 2>/dev/null
    upgd_merker_legen
    if [ -n "$upgd_ohne_ok" ]; then
        echo "<OK> Datenordner fuer das Update gesichert und gegengezaehlt: $upgd_dateien Datei(en) in $upgd_ordner Ordner(n), $upgd_aus ausgelassen (*.lock, *.pid, Sockets), $upgd_ohne_n von $upgd_ohne_m genannten Eintraegen bewusst nicht mitgenommen (UPGD_OHNE):${upgd_ohne_da:- keiner vorhanden} - $upgd_z"
    else
        echo "<OK> Datenordner fuer das Update gesichert und gegengezaehlt: $upgd_dateien Datei(en) in $upgd_ordner Ordner(n), $upgd_aus ausgelassen (*.lock, *.pid, Sockets) - $upgd_z"
    fi
    return 0
}

# postinstall.sh (ganz oben): $1 Ordner (drittes Argument), $2 LoxBerry-Wurzel (fuenftes), $3 der
# Ordner des neuen Archivs (Ablageort des Skripts; wahlweise) - daran wird erkannt, was aus data/
# des Archivs stammt. Rueckgabe 0 zurueckgespielt oder nichts zu tun (dann still), 1 etwas fehlt
# (dann bleibt die Sicherung).
upgrade_daten_zurueck() {
    upgd_einspielen "$@"
    upgd_rc=$?
    upgd_ordner_ok "$1" && upgd_wurzel_ok "$2" || return $upgd_rc
    upgd_d="$2/data/plugins/$1"
    if [ -d "$upgd_d.upgrade_anfang" ] && [ ! -e "$upgd_d.upgrade_laeuft" ] && ! upgrade_daten_dieser_lauf "$1" "$2" "$3"; then
        echo "<INFO> Neuinstallation: der Stand eines frueheren, abgebrochenen Updates wird nicht verwendet und entfernt."
        rm -rf "$upgd_d.upgrade_anfang" 2>/dev/null
    fi
    if [ -f "$upgd_d.upgrade_laeuft" ] && [ -f "$upgd_d.upgrade_anfang/merker/soll_laufen" ] \
       && [ ! -e "$upgd_d.upgrade_anfang/vermerkt" ] && grep -qs start_gescheitert "$3"/bin/*.sh; then
        mkdir -p "$upgd_d" 2>/dev/null
        { date +%s >"$upgd_d/start_gescheitert"; true >"$upgd_d.upgrade_anfang/vermerkt"; } 2>/dev/null || :
    fi
    return $upgd_rc
}

upgd_einspielen() {
    upgd_o=$1
    upgd_w=$2
    upgd_a=$3
    if ! upgd_ordner_ok "$upgd_o"; then
        echo "<WARNING> upgrade_daten: unbrauchbarer Ordnername '$upgd_o' - der Datenordner wurde nicht zurueckgespielt."
        return 1
    fi
    if ! upgd_wurzel_ok "$upgd_w"; then
        echo "<WARNING> upgrade_daten: kein LoxBerry-Wurzelverzeichnis ('$upgd_w') - der Datenordner wurde nicht zurueckgespielt."
        return 1
    fi
    upgd_d="$upgd_w/data/plugins/$upgd_o"
    upgd_z="$upgd_d.upgrade_daten"
    upgd_s="$upgd_z/daten"
    if [ ! -e "$upgd_z" ] && [ ! -L "$upgd_z" ]; then
        return 0
    fi
    if [ -L "$upgd_z" ] || [ ! -d "$upgd_s" ]; then
        echo "<WARNING> upgrade_daten: die Sicherung ist unbrauchbar und bleibt liegen: $upgd_z"
        return 1
    fi
    upgd_zeit=$(cat "$upgd_z/zeitpunkt" 2>/dev/null)
    upgd_jetzt=$(date +%s)
    case "$upgd_zeit" in
        ''|*[!0-9]*) upgd_alter=-1 ;;
        *) upgd_alter=$((upgd_jetzt - upgd_zeit)) ;;
    esac
    upgd_x=$(cat "$upgd_z/lauf" 2>/dev/null) || :
    if [ -n "$upgd_x" ] && [ -n "$upgd_a" ] && [ "$upgd_x" = "$(upgd_ort "$upgd_a")" ]; then
        :
    elif [ "$upgd_alter" -lt 0 ] || [ "$upgd_alter" -ge 3600 ]; then
        upgd_erledigt "$upgd_z"
        echo "<WARNING> upgrade_daten: die Sicherung des Datenordners stammt nicht aus diesem Update (Zeitpunkt '${upgd_zeit}')."
        echo "<WARNING> Sie wird nicht eingespielt und bleibt liegen: $upgd_z"
        return 1
    fi
    if [ ! -d "$upgd_d" ]; then
        upgd_m=$(find "$upgd_s" -maxdepth 0 -printf '%m' 2>/dev/null)
        if ! mkdir -p "$upgd_d" 2>/dev/null; then
            echo "<WARNING> upgrade_daten: der Datenordner laesst sich nicht anlegen; die Sicherung bleibt liegen: $upgd_z"
            return 1
        fi
        [ -n "$upgd_m" ] && chmod "$upgd_m" "$upgd_d" 2>/dev/null
    fi
    if ! find "$upgd_s" -mindepth 1 -printf '%y %m %P\n' >"$upgd_z/eintraege" 2>/dev/null; then
        echo "<WARNING> upgrade_daten: die Sicherung laesst sich nicht lesen und bleibt liegen: $upgd_z"
        return 1
    fi
    true >"$upgd_z/angelegt"
    upgd_zurueck=0; upgd_gleich=0; upgd_archiv=0; upgd_neu=0; upgd_fehl=0
    upgd_neu_namen=""; upgd_fehl_namen=""
    while IFS= read -r upgd_zeile; do
        upgd_art=${upgd_zeile%% *}
        upgd_rest=${upgd_zeile#* }
        upgd_m=${upgd_rest%% *}
        upgd_p=${upgd_rest#* }
        upgd_q="$upgd_s/$upgd_p"
        upgd_t="$upgd_d/$upgd_p"
        if upgd_belegt "$upgd_d" "$upgd_p"; then
            upgd_neu=$((upgd_neu + 1)); upgd_neu_namen="$upgd_neu_namen $upgd_p"
            continue
        fi
        if [ "$upgd_art" = d ]; then
            if [ -d "$upgd_t" ] || [ -e "$upgd_t" ] || [ -L "$upgd_t" ]; then
                :
            elif mkdir "$upgd_t" 2>/dev/null; then
                printf '%s %s\n' "$upgd_m" "$upgd_p" >>"$upgd_z/angelegt"
            else
                upgd_fehl=$((upgd_fehl + 1)); upgd_fehl_namen="$upgd_fehl_namen $upgd_p/"
            fi
            continue
        fi
        if [ "$upgd_art" = f ] && upgd_rumpf "$upgd_q" "$upgd_t" && { [ -z "$upgd_a" ] || [ ! -e "$upgd_a/data/$upgd_p" ]; }; then
            rm -f "$upgd_t" 2>/dev/null
        fi
        if [ -e "$upgd_t" ] || [ -L "$upgd_t" ]; then
            if [ "$upgd_art" = f ] && [ -f "$upgd_t" ] && [ ! -L "$upgd_t" ] && cmp -s "$upgd_q" "$upgd_t"; then
                upgd_gleich=$((upgd_gleich + 1))
            elif [ -n "$upgd_a" ] && { [ -e "$upgd_a/data/$upgd_p" ] || [ -L "$upgd_a/data/$upgd_p" ]; }; then
                upgd_archiv=$((upgd_archiv + 1))
            else
                upgd_neu=$((upgd_neu + 1)); upgd_neu_namen="$upgd_neu_namen $upgd_p"
            fi
            continue
        fi
        case "$upgd_art" in
            f) ln "$upgd_q" "$upgd_t" 2>/dev/null || { cp -p "$upgd_q" "$upgd_t.upgd_teil" 2>/dev/null && cmp -s "$upgd_q" "$upgd_t.upgd_teil" && mv -f "$upgd_t.upgd_teil" "$upgd_t" 2>/dev/null; } ;;
            l) cp -pP "$upgd_q" "$upgd_t" 2>/dev/null ;;
            p) mkfifo -m "$upgd_m" "$upgd_t" 2>/dev/null ;;
            *) false ;;
        esac
        if [ $? = 0 ]; then
            upgd_zurueck=$((upgd_zurueck + 1))
        else
            rm -f "$upgd_t" "$upgd_t.upgd_teil" 2>/dev/null
            upgd_fehl=$((upgd_fehl + 1)); upgd_fehl_namen="$upgd_fehl_namen $upgd_p"
        fi
    done <"$upgd_z/eintraege"
    while IFS= read -r upgd_zeile; do
        chmod "${upgd_zeile%% *}" "$upgd_d/${upgd_zeile#* }" 2>/dev/null
    done <"$upgd_z/angelegt"
    echo "<OK> Datenordner zurueckgespielt: $upgd_zurueck Eintrag/Eintraege aus der Sicherung, $upgd_gleich schon gleich, $upgd_archiv aus dem neuen Archiv behalten."
    if [ "$upgd_neu" -gt 0 ]; then
        echo "<WARNING> $upgd_neu Datei(en) hat die neue Installation schon angelegt; sie wurden nicht ueberschrieben, der Stand von vor dem Update ist verworfen:$(echo "$upgd_neu_namen" | cut -c1-300)"
    fi
    if [ "$upgd_fehl" -gt 0 ]; then
        echo "<WARNING> $upgd_fehl Eintrag/Eintraege liessen sich nicht zurueckspielen:$(echo "$upgd_fehl_namen" | cut -c1-300)"
        echo "<WARNING> Der Rest bleibt in der Sicherung, das naechste Update holt ihn: $upgd_z"
        upgd_fest "$upgd_w"
        while IFS= read -r upgd_zeile; do
            [ "${upgd_zeile%% *}" != d ] || continue
            upgd_rest=${upgd_zeile#* }; upgd_p=${upgd_rest#* }
            if [ -e "$upgd_d/$upgd_p" ] || [ -L "$upgd_d/$upgd_p" ] || upgd_belegt "$upgd_d" "$upgd_p"; then
                rm -f "$upgd_s/$upgd_p" 2>/dev/null
            fi
        done <"$upgd_z/eintraege"
        return 1
    fi
    upgd_fest "$upgd_w"
    rm -rf "$upgd_z" 2>/dev/null
    if [ -e "$upgd_z" ]; then
        echo "<WARNING> upgrade_daten: die Sicherung liess sich nicht entfernen: $upgd_z"
        return 1
    fi
    return 0
}
