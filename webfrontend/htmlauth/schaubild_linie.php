<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('asn_config')) {
    $asn_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $asn_sb . '/asn_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('asn_schaubild')) {

function asn_schaubild()
{
    $c = asn_config(false);
    $z = asn_zustand();
    $teile = array(asn_schaubild_zonen($z), asn_schaubild_favoriten($z));
    if ($z['aktiv']) { $teile[] = asn_schaubild_server($z); }
    $regler = array();
    foreach (array('bibliothek', 'neustart') as $b) {
        $regler[] = array('id' => $b, 'name' => asn_t('BEFEHL.K_' . strtoupper($b)), 'befehl' => $b, 'rueckmeldung' => false, 'hilfe' => asn_t('BILD.H_' . strtoupper($b)),
            'gefahr' => $b === 'neustart', 'frage' => $b === 'neustart' ? asn_t('BILD.FRAGE_NEUSTART') : '', 'http' => asn_schaubild_http($c, $b));
    }
    return array('stand' => $z['ts'] > 0 ? $z['ts'] : null, 'alt_ab' => ASN_TAKT_GRENZE, 'hinweis' => $z['grund'] !== '' ? asn_grund_text($z['grund']) : '', 'teile' => $teile, 'regler' => $regler);
}

function asn_schaubild_http(array $c, $befehl)
{
    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:\[\]\-]/', '', $_SERVER['HTTP_HOST']) : '';
    return 'http://' . ($host !== '' ? $host : '<LoxBerry>') . '/plugins/' . asn_paths()['plugin'] . '/index.php?token=' . rawurlencode((string) $c['aktionstoken']) . '&cmd=' . $befehl . '&wert=1';
}

function asn_schaubild_name($nr, array $zonen)
{
    $n = isset($zonen[$nr]['name']) && is_string($zonen[$nr]['name']) ? $zonen[$nr]['name'] : '-';
    return $n !== '-' && $n !== '' ? $n : sprintf(asn_t('BILD.ZONE'), $nr);
}

function asn_schaubild_zonen(array $z)
{
    $karten = array();
    foreach ($z['zonen'] as $nr => $w) {
        if (!is_array($w)) { continue; }
        $zahl = function ($k) use ($w) { return isset($w[$k]) && is_int($w[$k]) && $w[$k] >= 0 ? $w[$k] : null; };
        $text = function ($k) use ($w) { return isset($w[$k]) && is_string($w[$k]) && $w[$k] !== '-' ? $w[$k] : ''; };
        $zu = $zahl('zustand');
        if ($z['grund'] !== '') { $lage = 'weg'; $satz = asn_t('BILD.LETZTER'); }
        elseif (!empty($w['fehler'])) { $lage = 'fehler'; $satz = asn_t('BILD.FEHLER'); }
        elseif ($zahl('verbunden') === 0) { $lage = 'warn'; $satz = asn_t('BILD.GETRENNT'); }
        else { $lage = $zu === 2 ? 'an' : 'aus'; $satz = asn_t($zu === null ? 'BILD.UNBEKANNT' : 'BILD.ZUSTAND_' . $zu); }
        $werte = array();
        foreach (array('titel', 'interpret', 'quelle', 'ausgang') as $k) { if ($text($k) !== '') { $werte[] = array(asn_t('BILD.' . strtoupper($k)), $text($k)); } }
        foreach (array('lautstaerke', 'start', 'hoechst') as $k) { if ($zahl($k) !== null) { $werte[] = array(asn_t('BILD.' . strtoupper($k)), $zahl($k) . ' %'); } }
        $werte[] = array(asn_t('BILD.LOXONE'), ASN_PRAEFIX . '/zone' . (int) $nr);
        $karten[] = array('name' => asn_schaubild_name($nr, $z['zonen']), 'lage' => $lage, 'text' => $satz, 'werte' => $werte) + ($zahl('lautstaerke') !== null ? array('anteil' => $zahl('lautstaerke')) : array());
    }
    return array('art' => 'karten', 'id' => 'zonen', 'titel' => asn_t('BILD.T_ZONEN'), 'text' => $karten ? asn_t('BILD.X_ZONEN') : '', 'karten' => $karten, 'leer' => asn_t($z['aktiv'] ? 'BILD.LEER_ZONEN' : 'BILD.LEER_AUS'));
}

function asn_schaubild_favoriten(array $z)
{
    $s = asn_favoriten_stand();
    $karten = array();
    foreach ($s ? $s['zonen'] : array() as $f) {
        $werte = array();
        foreach (array_slice($f['nachher'], 0, 12) as $x) { $werte[] = array(sprintf(asn_t('BILD.NUMMER'), $x['id']), $x['name'] !== '' ? $x['name'] : '–'); }
        $mehr = count($f['nachher']) - count($werte);
        if ($mehr > 0) { $werte[] = array(asn_t('BILD.WEITERE'), (string) $mehr); }
        if ($werte) { $karten[] = array('name' => asn_schaubild_name($f['zone'], $z['zonen']), 'lage' => 'aus', 'werte' => $werte); }
    }
    return array('art' => 'karten', 'id' => 'favoriten', 'titel' => asn_t('BILD.T_FAVORITEN'), 'text' => $karten ? sprintf(asn_t('BILD.X_FAVORITEN'), date('d.m.Y H:i', $s['zeit'])) : '', 'karten' => $karten, 'leer' => asn_t('BILD.LEER_FAVORITEN'));
}

function asn_schaubild_server(array $z)
{
    $s = $z['sonn'];
    $k = $z['container'];
    $laeuft = is_array($k) && !empty($k['laeuft']);
    $werte = array();
    if ($s) {
        if (!empty($s['fassung'])) { $werte[] = array(asn_t('BILD.FASSUNG'), $s['fassung']); }
        if (isset($s['gekoppelt']) && $s['gekoppelt'] >= 0) { $werte[] = array(asn_t('BILD.GEKOPPELT'), asn_t($s['gekoppelt'] ? 'ALLG.JA' : 'ALLG.NEIN')); }
        if (isset($s['titel']) && $s['titel'] >= 0) { $werte[] = array(asn_t('BILD.BIBLIOTHEK'), sprintf(asn_t('BILD.TITELZAHL'), $s['titel'])); }
    }
    if ($laeuft && isset($k['seit']) && $k['seit'] >= 0) { $werte[] = array(asn_t('BILD.SEIT'), schaubild_dauer($k['seit'] + max(0, time() - $z['ts']), array('t' => 'asn_t'))); }
    if (is_array($k) && isset($k['neustarts'])) { $werte[] = array(asn_t('BILD.NEUSTARTS'), (string) (int) $k['neustarts']); }
    $v = asn_vorgang();
    if ($v['vorgang'] !== '') { $werte[] = array(asn_t('KOPF.VORGANG'), asn_geheim_weg(asn_vorgang_satz($v))); }
    $lagen = array('ok' => 'an', 'degraded' => 'warn', 'unhealthy' => 'fehler');
    $st = $s && isset($s['status']) ? $s['status'] : '';
    $karte = array('name' => 'sonn core', 'lage' => isset($lagen[$st]) ? $lagen[$st] : ($laeuft ? 'warn' : 'weg'),
        'text' => asn_t(isset($lagen[$st]) ? 'BILD.SONN_' . strtoupper($st) : ($laeuft ? 'BILD.SONN_STUMM' : 'BILD.SONN_STEHT')), 'werte' => $werte, 'regler' => array('bibliothek', 'neustart'));
    return array('art' => 'karten', 'id' => 'server', 'titel' => asn_t('BILD.T_SERVER'), 'karten' => array($karte), 'leer' => '');
}

function asn_schaubild_befehle()
{
    $f = asn_paths()['bindir'] . '/befehle_zuordnung.php';
    $z = require is_file($f) ? $f : dirname(__DIR__, 2) . '/bin/befehle_zuordnung.php';
    foreach (array_keys(asn_befehle()) as $name) {
        $z['befehle'][$name]['tun'] = function ($w, $t) use ($name) { return asn_befehl_ergebnis(asn_befehl_annehmen($name, (string) $w, asn_config(false), 'oberflaeche')); };
    }
    return $z;
}

function asn_schaubild_sperre($befehl, $wert)
{
    $c = asn_config(false);
    if ($befehl === 'neustart' && empty($c['steuerung_ein'])) { return asn_grund_text('STEUERUNG_AUS'); }
    if (!asn_merk()['angelegt']) { return asn_grund_text('CONTAINER_FEHLT'); }
    if ($befehl === 'bibliothek' && ($c['sonn_benutzer'] === '' || $c['sonn_kennwort'] === '')) { return asn_grund_text('KONTO_FEHLT'); }
    $v = asn_vorgang();
    if (in_array($v['zustand'], array('gestartet', 'laeuft'), true)) { return asn_vorgang_bereits_text(); }
    $z = asn_zustand();
    return $befehl === 'bibliothek' && $z['grund'] !== '' ? asn_grund_text($z['grund']) : '';
}

function asn_schaubild_speichern($block)
{
    $c = asn_config();
    $c['schaubild'] = $block;
    return asn_config_speichern($c) ? true : asn_t('BILD.F_SPEICHERN');
}

}
return array(
    't' => 'asn_t',
    'titel' => 'Audioserver NG',
    'bild' => 'asn_schaubild',
    'cfg' => function () { return asn_config(false); },
    'speichern' => 'asn_schaubild_speichern',
    'befehle' => 'asn_schaubild_befehle',
    'sperre' => 'asn_schaubild_sperre',
);
