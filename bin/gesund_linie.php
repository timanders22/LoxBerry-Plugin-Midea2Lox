<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Midea AC for Loxone',
    'bibliothek' => 'htmlauth/mi_lib.php',
    'lage' => 'mi_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('midea2lox.cfg' => '.backup.midea2lox.cfg', 'devices.cfg' => '.backup.devices.cfg'),
);
