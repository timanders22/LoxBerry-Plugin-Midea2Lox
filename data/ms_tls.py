# -*- coding: utf-8 -*-
"""ms_tls.py 1.0.0 - prueft das Zertifikat des Miniservers. Gemeinsames Modul, in jeder Linie byte-gleich;
Gegenstueck fuer PHP: ms_tls.php.

Der Miniserver wird ueber seine IP angesprochen, sein Zertifikat lautet auf *.<Seriennummer>.dyndns.loxonecloud.com.
Geprueft wird deshalb gegen den Namen <IP mit Bindestrichen>.<Seriennummer>.dyndns.loxonecloud.com. Die Seriennummer
kommt aus dem Zertifikat, aus einem Handschlag ohne Zugangsdaten. Jede andere Adresse gilt gegen ihren eigenen Namen.

  ctx = ms_tls.kontext(host, port, streng=False, log=logger)

Ist das Zertifikat geprueft, prueft ctx auch jede weitere Verbindung (urllib und websockets). Sonst: streng wirft
ZertifikatFehler, andernfalls verbindet ctx ungeprueft. log bekommt je Zustand eine Zeile.
Netzfehler des Handschlags gehen unveraendert an den Aufrufer.
"""
import hashlib
import re
import socket
import ssl
import threading
import time

MSTLS_VERSION = "1.0.0"
MERKEN_S = 300
_FORM = re.compile(r"\*\.([0-9a-f]{12})\.dyndns\.loxonecloud\.com")
_ZEITFEHLER = (9, 10)
_merk = {}
_gemeldet = {}
_sperre = threading.Lock()


class ZertifikatFehler(ssl.SSLError):
    """Verbindung abgelehnt: nur mit geprueftem Zertifikat verlangt."""

    def __init__(self, satz):
        super().__init__(satz)
        self.satz = satz

    def __str__(self):
        return self.satz


class _Kontext(ssl.SSLContext):
    ms_name = None

    def wrap_socket(self, sock, *a, **k):
        k["server_hostname"] = self.ms_name
        return super().wrap_socket(sock, *a, **k)

    def wrap_bio(self, ein, aus, *a, **k):
        k["server_hostname"] = self.ms_name
        return super().wrap_bio(ein, aus, *a, **k)


def ip_strich(host):
    """'192-0-2-10' aus einer IPv4-Adresse, sonst ''."""
    m = re.fullmatch(r"(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})", str(host))
    if not m or any(int(t) > 255 or (len(t) > 1 and t[0] == "0") for t in m.groups()):
        return ""
    return "-".join(m.groups())


def loxone_name(host, namen):
    """(Name, Seriennummer) aus den Namen eines Zertifikats, ('', '') wenn keiner die Loxone-Form hat."""
    strich = ip_strich(host)
    for n in namen:
        m = _FORM.fullmatch(str(n).lower())
        if m and strich:
            return "%s.%s.dyndns.loxonecloud.com" % (strich, m.group(1)), m.group(1)
    return "", ""


def _handschlag(host, port, frist, ctx, name):
    with socket.create_connection((host, port), frist) as s:
        with ctx.wrap_socket(s, server_hostname=name) as t:
            return t.getpeercert() or {}, t.getpeercert(True) or b""


def _offen():
    ctx = ssl.create_default_context()
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE
    return ctx


def pruefen(host, port, frist=5):
    """Handschlag ohne Zugangsdaten. dict: stand 'geprueft' | 'abgelaufen' | 'ungeprueft', name, kennung, bis, abdruck."""
    host = str(host).strip("[]")
    port = int(port)
    erg = {"stand": "ungeprueft", "name": "", "kennung": "", "bis": "", "abdruck": ""}
    kette = ssl.create_default_context()
    kette.check_hostname = False
    try:
        d, der = _handschlag(host, port, frist, kette, host)
        name, erg["kennung"] = loxone_name(host, [w for a, w in d.get("subjectAltName", ()) if a == "DNS"])
        erg["bis"] = d.get("notAfter", "")
        if not name:
            _handschlag(host, port, frist, ssl.create_default_context(), host)
            name = host
        erg["stand"], erg["name"] = "geprueft", name
    except ssl.SSLCertVerificationError as f:
        if f.verify_code in _ZEITFEHLER:
            erg["stand"] = "abgelaufen"
        der = _handschlag(host, port, frist, _offen(), host)[1]
    erg["abdruck"] = hashlib.sha256(der).hexdigest().upper()
    erg["kennung"] = erg["kennung"] or erg["abdruck"]
    return erg


def satz(erg, streng=False):
    """Eine Protokollzeile zum Ergebnis, ohne Adresse und Seriennummer."""
    if erg["stand"] == "geprueft":
        return "Zertifikat des Miniservers geprueft: anerkannte Stelle, Name passt."
    grund = ("ist abgelaufen oder noch nicht gueltig (oder die Uhr des LoxBerry geht falsch)" if erg["stand"] == "abgelaufen"
             else "liess sich nicht pruefen (keine anerkannte Stelle oder falscher Name)")
    return "Zertifikat des Miniservers %s, Fingerabdruck SHA-256 %s. %s" % (
        grund, erg["abdruck"][:16],
        "Eingestellt ist 'nur mit geprueftem Zertifikat' - es wird nicht verbunden." if streng
        else "Verbunden wird trotzdem, verschluesselt, aber ohne Gewissheit ueber die Gegenstelle.")


def kontext(host, port, streng=False, log=None, frist=5):
    """Der SSL-Kontext fuer eine Verbindung zu host:port (siehe Dateikopf)."""
    schl = (str(host), int(port))
    jetzt = time.monotonic()
    with _sperre:
        alt = _merk.get(schl)
    if alt and jetzt - alt[0] < MERKEN_S:
        erg = alt[1]
    else:
        erg = pruefen(host, port, frist)
        with _sperre:
            _merk[schl] = (jetzt, erg)
    lage = (erg["stand"], erg["kennung"], bool(streng))
    if log and _gemeldet.get(schl) != lage:
        _gemeldet[schl] = lage
        (log.info if erg["stand"] == "geprueft" else log.warning)("%s", satz(erg, streng))
    if erg["stand"] != "geprueft":
        if streng:
            raise ZertifikatFehler(satz(erg, True))
        return _offen()
    ctx = _Kontext(ssl.PROTOCOL_TLS_CLIENT)
    ctx.load_default_certs()
    ctx.ms_name = erg["name"]
    return ctx


def vergessen():
    """Alles Gemerkte verwerfen; der naechste kontext() misst neu."""
    with _sperre:
        _merk.clear()
        _gemeldet.clear()


class _Zaehler:
    gut = warnungen = 0

    def info(self, *a):
        self.gut += 1

    def warning(self, *a):
        self.warnungen += 1


def selbsttest():
    """Pruefungen ohne Netz: Liste aus (bestanden, Text)."""
    aus = []
    sn = "504f94000001"
    for host, namen, soll in (
            ("192.0.2.10", ["*.%s.dyndns.loxonecloud.com" % sn], "192-0-2-10.%s.dyndns.loxonecloud.com" % sn),
            ("192.0.2.10", ["*.%s.dyndns.loxonecloud.com" % sn.upper()], "192-0-2-10.%s.dyndns.loxonecloud.com" % sn),
            ("192.0.2.10", ["*.%s.dyndns.loxonecloud.com.example.org" % sn], ""),
            ("192.0.2.10", ["*.loxonecloud.com"], ""),
            ("192.0.2.300", ["*.%s.dyndns.loxonecloud.com" % sn], ""),
            ("miniserver.local", ["*.%s.dyndns.loxonecloud.com" % sn], ""),
            ("192.0.2.10", [], "")):
        ist = loxone_name(host, namen)[0]
        aus.append((ist == soll, "Name aus %s und %s: %s" % (host, namen, ist or "keiner")))
    schl = ("192.0.2.10", 443)
    log = _Zaehler()
    vorher = dict(_merk), dict(_gemeldet)
    try:
        for stand, streng, soll in (("geprueft", False, "geprueft"), ("geprueft", True, "geprueft"),
                                    ("ungeprueft", False, "offen"), ("ungeprueft", True, "abgelehnt"),
                                    ("abgelaufen", False, "offen"), ("abgelaufen", True, "abgelehnt")):
            _merk[schl] = (time.monotonic(), {"stand": stand, "name": "a.example", "kennung": "k", "bis": "", "abdruck": "AB"})
            try:
                c = kontext(schl[0], schl[1], streng, log)
                ist = "geprueft" if c.check_hostname and c.verify_mode == ssl.CERT_REQUIRED else "offen"
            except ZertifikatFehler:
                ist = "abgelehnt"
            aus.append((ist == soll, "Zustand %s, streng %d: Verbindung %s" % (stand, streng, ist)))
        n = (log.gut, log.warnungen)
        for _ in range(3):
            try:
                kontext(schl[0], schl[1], True, log)
            except ZertifikatFehler:
                pass
        aus.append((n == (2, 4) == (log.gut, log.warnungen), "Gemeldet wird je Zustand einmal (%d Hinweise, %d Warnungen)" % n))
    finally:
        _merk.clear()
        _merk.update(vorher[0])
        _gemeldet.clear()
        _gemeldet.update(vorher[1])
    return aus


if __name__ == "__main__":
    import sys
    erg_liste = selbsttest()
    for gut, text in erg_liste:
        print("%s %s" % ("ok  " if gut else "FEHL", text))
    print("%d Pruefungen, %d Fehler" % (len(erg_liste), sum(not g for g, _ in erg_liste)))
    sys.exit(0 if erg_liste and all(g for g, _ in erg_liste) else 1)
