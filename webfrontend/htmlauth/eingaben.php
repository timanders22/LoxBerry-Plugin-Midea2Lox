<?php
/**
 * eingaben.php 1.0.0 - weist Anfragen ab, in denen ein einfaches Feld als Liste kommt (name[]=x).
 * Gemeinsames Modul, in jeder Linie byte-gleich. Aufruf am Anfang jeder Seite:
 *   eingaben_pruefen(array('feld' => 1, 'tabelle' => 2));   Feldname => erlaubte Tiefe der Liste
 */
if (!function_exists('eingaben_pruefen')) {

function eingaben_tiefe($wert)
{
    if (!is_array($wert)) { return 0; }
    $t = 0;
    foreach ($wert as $w) { $t = max($t, eingaben_tiefe($w)); }
    return $t + 1;
}

/** Namen aller Felder, die tiefer verschachtelt sind als erlaubt. */
function eingaben_falsch(array $quelle, array $listen)
{
    $aus = array();
    foreach ($quelle as $k => $w) {
        if (eingaben_tiefe($w) > (isset($listen[$k]) ? (int) $listen[$k] : 0)) { $aus[] = (string) $k; }
    }
    return $aus;
}

function eingaben_pruefen(array $listen = array())
{
    $falsch = array_unique(array_merge(eingaben_falsch($_GET, $listen), eingaben_falsch($_POST, $listen)));
    if (!$falsch) { return; }
    $namen = array();
    foreach (array_slice($falsch, 0, 5) as $k) { $namen[] = substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '?', $k), 0, 40); }
    if (!headers_sent()) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }
    echo 'FEHLER: Als Liste gesendet, obwohl ein einzelner Wert erwartet wird: ' . implode(', ', $namen) . ". Es wurde nichts geaendert.\n";
    echo 'ERROR: sent as a list although a single value is expected: ' . implode(', ', $namen) . ". Nothing was changed.\n";
    exit;
}

}
