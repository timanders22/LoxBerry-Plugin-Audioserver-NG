<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Audioserver NG',
    'bibliothek' => 'html/asn_lib.php',
    'lage' => 'asn_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('audioserverng.json' => '.backup.json'),
);
