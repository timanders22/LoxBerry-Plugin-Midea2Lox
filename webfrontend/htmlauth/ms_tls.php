<?php
/**
 * ms_tls.php 1.0.0 - prueft das Zertifikat des Miniservers. Gemeinsames Modul, in jeder Linie byte-gleich;
 * Gegenstueck fuer Python: ms_tls.py (dort steht, wogegen geprueft wird und warum).
 *
 *   $w = mstls_weg('https://192.0.2.10:443/pfad', $streng);
 *   $w['fehler'] !== ''  nicht verbinden: 'streng' (Zertifikat nicht geprueft) oder 'keine' (kein Handschlag, $w['text'])
 *   curl:         curl_init($w['url']) und curl_setopt_array($ch, $w['curl'])
 *   Datenstrom:   die urspruengliche Adresse mit stream_context_create(array('ssl' => $w['ssl'], ...))
 *
 * http-Adressen gehen unveraendert durch. $w['stand']: geprueft | abgelaufen | ungeprueft | keine | ohne.
 */
if (!function_exists('mstls_weg')) {

define('MSTLS_VERSION', '1.0.0');

/** '192-0-2-10' aus einer IPv4-Adresse, sonst ''. */
function mstls_ip_strich($host)
{
    if (!is_string($host) || !preg_match('/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})\z/', $host, $m)) { return ''; }
    for ($i = 1; $i <= 4; $i++) {
        if ((int) $m[$i] > 255 || (strlen($m[$i]) > 1 && $m[$i][0] === '0')) { return ''; }
    }
    return $m[1] . '-' . $m[2] . '-' . $m[3] . '-' . $m[4];
}

/** Der Name, auf den das Zertifikat fuer diese Adresse lauten muss, '' ohne Loxone-Form. */
function mstls_loxone_name($host, array $namen)
{
    $strich = mstls_ip_strich($host);
    foreach ($namen as $n) {
        if ($strich !== '' && is_string($n) && preg_match('/^\*\.([0-9a-f]{12})\.dyndns\.loxonecloud\.com\z/i', $n, $m)) {
            return $strich . '.' . strtolower($m[1]) . '.dyndns.loxonecloud.com';
        }
    }
    return '';
}

/** Ein Handschlag ohne Zugangsdaten: array(verbunden, Zertifikat|null, Fehlertext). */
function mstls_handschlag($host, $port, $frist, array $ssl)
{
    $k = stream_context_create(array('ssl' => $ssl + array('capture_peer_cert' => true)));
    $en = 0;
    $es = '';
    $ziel = strpos($host, ':') !== false ? '[' . $host . ']' : $host;
    $s = @stream_socket_client('ssl://' . $ziel . ':' . $port, $en, $es, $frist, STREAM_CLIENT_CONNECT, $k);
    if (!$s) { return array(false, null, (string) $es); }
    $p = stream_context_get_params($s);
    @fclose($s);
    return array(true, isset($p['options']['ssl']['peer_certificate']) ? $p['options']['ssl']['peer_certificate'] : null, '');
}

/** array(stand, name, bis, abdruck, text); einmal je Lauf und Adresse gemessen, 'keine' jedes Mal neu. */
function mstls_pruefen($host, $port, $frist = 5)
{
    static $merk = array();
    $host = trim((string) $host, '[]');
    $port = (int) $port;
    $schl = $host . ' ' . $port;
    if (isset($merk[$schl])) { return $merk[$schl]; }
    $erg = array('stand' => 'keine', 'name' => '', 'bis' => 0, 'abdruck' => '', 'text' => '');
    if (!function_exists('openssl_x509_parse')) {
        $erg['text'] = 'openssl';
        return $erg;
    }
    $tcp = @stream_socket_client('tcp://' . (strpos($host, ':') !== false ? '[' . $host . ']' : $host) . ':' . $port, $en, $es, $frist);
    if (!$tcp) {
        $erg['text'] = (string) $es;
        return $erg;
    }
    fclose($tcp);
    $offen = array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true);
    list($kette, $z) = mstls_handschlag($host, $port, $frist, array('verify_peer' => true, 'verify_peer_name' => false));
    if (!$kette) {
        list($da, $z, $erg['text']) = mstls_handschlag($host, $port, $frist, $offen);
        if (!$da) { return $erg; }
    }
    $x = $z ? @openssl_x509_parse($z) : false;
    $erg['stand'] = 'ungeprueft';
    $erg['abdruck'] = $z ? strtoupper((string) openssl_x509_fingerprint($z, 'sha256')) : '';
    if (!is_array($x)) { return $merk[$schl] = $erg; }
    $erg['bis'] = isset($x['validTo_time_t']) ? (int) $x['validTo_time_t'] : 0;
    $ab = isset($x['validFrom_time_t']) ? (int) $x['validFrom_time_t'] : 0;
    $namen = array();
    if (isset($x['extensions']['subjectAltName']) && is_string($x['extensions']['subjectAltName'])) {
        foreach (explode(',', $x['extensions']['subjectAltName']) as $t) {
            if (strpos(trim($t), 'DNS:') === 0) { $namen[] = substr(trim($t), 4); }
        }
    }
    if ($kette) {
        $name = mstls_loxone_name($host, $namen);
        if ($name === '') {
            list($gut) = mstls_handschlag($host, $port, $frist, array('verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host));
            $name = $gut ? $host : '';
        }
        if ($name !== '') {
            $erg['stand'] = 'geprueft';
            $erg['name'] = $name;
        }
    } elseif ($erg['bis'] < time() || $ab > time()) {
        $erg['stand'] = 'abgelaufen';
    }
    return $merk[$schl] = $erg;
}

function mstls_weg($url, $streng = false, $frist = 5)
{
    $aus = array('fehler' => '', 'text' => '', 'stand' => 'ohne', 'url' => (string) $url, 'curl' => array(), 'ssl' => array());
    if (stripos((string) $url, 'https://') !== 0) { return $aus; }
    if (!preg_match('#^https://(\[[0-9A-Fa-f:.]+\]|[^/:?\#@]+)(?::(\d{1,5}))?(?=[/?\#]|\z)(.*)\z#is', (string) $url, $m)) {
        $aus['stand'] = 'keine';
        $aus['fehler'] = 'keine';
        return $aus;
    }
    $port = $m[2] !== '' ? (int) $m[2] : 443;
    $e = mstls_pruefen($m[1], $port, $frist);
    $aus['stand'] = $e['stand'];
    $aus['text'] = $e['text'];
    if ($e['stand'] === 'keine') {
        $aus['fehler'] = 'keine';
        return $aus;
    }
    if ($e['stand'] !== 'geprueft') {
        if ($streng) {
            $aus['fehler'] = 'streng';
            return $aus;
        }
        $aus['ssl'] = array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true);
        if (defined('CURLOPT_SSL_VERIFYPEER')) {
            $aus['curl'] = array(CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0);
        }
        return $aus;
    }
    $aus['ssl'] = array('verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $e['name']);
    if (defined('CURLOPT_SSL_VERIFYPEER')) {
        $aus['curl'] = array(CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2);
        if ($e['name'] !== trim($m[1], '[]')) {
            $aus['url'] = 'https://' . $e['name'] . ':' . $port . $m[3];
            $aus['curl'][CURLOPT_RESOLVE] = array($e['name'] . ':' . $port . ':' . $m[1]);
        }
    }
    return $aus;
}

/** Eine Protokollzeile, ohne Adresse und Seriennummer; '' wenn es nichts zu melden gibt. */
function mstls_satz($stand, $streng = false)
{
    if ($stand !== 'abgelaufen' && $stand !== 'ungeprueft') { return ''; }
    return 'Zertifikat des Miniservers '
         . ($stand === 'abgelaufen' ? 'ist abgelaufen oder noch nicht gueltig (oder die Uhr des LoxBerry geht falsch). '
                                    : 'liess sich nicht pruefen (keine anerkannte Stelle oder falscher Name). ')
         . ($streng ? "Eingestellt ist 'nur mit geprueftem Zertifikat' - es wird nicht verbunden."
                    : 'Verbunden wird trotzdem, verschluesselt, aber ohne Gewissheit ueber die Gegenstelle.');
}

/**
 * Die Pruefzeile fuer den Reiter Test: array(1 Haken | 0 Kreuz | -1 Strich, Text). Misst am Miniserver, ohne Zugangsdaten.
 * $t: Uebersetzer der Linie, bekommt 'MSTLS.<Schluessel>'. Nicht pruefbar ist nur bei $streng ein Kreuz.
 */
function mstls_pruefzeile($host, $port, $tls, $streng, $t, $frist = 2)
{
    if (!$tls) { return array(-1, $t('MSTLS.P_OHNE')); }
    $e = mstls_pruefen($host, $port, $frist);
    if ($e['stand'] === 'keine') { return array($streng ? 0 : -1, sprintf($t('MSTLS.P_KEINE'), $e['text'] !== '' ? $e['text'] : '-')); }
    if ($e['stand'] === 'geprueft') { return array(1, sprintf($t('MSTLS.P_GEPRUEFT'), $e['bis'] ? date('d.m.Y', $e['bis']) : '-')); }
    $text = $e['stand'] === 'abgelaufen' ? sprintf($t('MSTLS.P_ABGELAUFEN'), $e['bis'] ? date('d.m.Y', $e['bis']) : '-')
                                         : sprintf($t('MSTLS.P_UNGEPRUEFT'), implode(' ', str_split(substr($e['abdruck'], 0, 16), 4)));
    return array($streng ? 0 : -1, $text . ' ' . $t($streng ? 'MSTLS.P_STRENG' : 'MSTLS.P_TROTZDEM'));
}

/** Pruefungen ohne Netz: Liste aus array(bestanden, Text). */
function mstls_selbsttest()
{
    $sn = '504f94000001';
    $aus = array();
    foreach (array(
        array('192.0.2.10', '*.' . $sn . '.dyndns.loxonecloud.com', '192-0-2-10.' . $sn . '.dyndns.loxonecloud.com'),
        array('192.0.2.10', '*.' . strtoupper($sn) . '.dyndns.loxonecloud.com', '192-0-2-10.' . $sn . '.dyndns.loxonecloud.com'),
        array('192.0.2.10', '*.' . $sn . '.dyndns.loxonecloud.com.example.org', ''),
        array('192.0.2.10', '*.loxonecloud.com', ''),
        array('192.0.2.300', '*.' . $sn . '.dyndns.loxonecloud.com', ''),
        array('miniserver.local', '*.' . $sn . '.dyndns.loxonecloud.com', ''),
    ) as $f) {
        $ist = mstls_loxone_name($f[0], array($f[1]));
        $aus[] = array($ist === $f[2], 'Name aus ' . $f[0] . ' und ' . $f[1] . ': ' . ($ist !== '' ? $ist : 'keiner'));
    }
    $w = mstls_weg('http://192.0.2.10:80/x', true);
    $aus[] = array($w['fehler'] === '' && $w['stand'] === 'ohne' && $w['url'] === 'http://192.0.2.10:80/x', 'http geht unveraendert durch');
    $w = mstls_weg('https://a@192.0.2.10/x', true);
    $aus[] = array($w['fehler'] === 'keine', 'Adresse mit Anmeldung im Namen wird abgewiesen');
    return $aus;
}

}
