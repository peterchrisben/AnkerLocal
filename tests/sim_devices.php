<?php

declare(strict_types=1);

/*
 * sim_devices.php – Simulation von AnkerLocal SmartMeter und AnkerLocal SmartPlug gegen nachgebaute Geräte.
 * Aufruf:  php tests/sim_devices.php
 */

require __DIR__ . '/SymconStubs.php';
require __DIR__ . '/fake_anker.php';
Stub::$echoDebug = false;
$fails = 0;
function check(string $what, $actual, $expected): void
{
    global $fails;
    $ok = $actual === $expected;
    if (!$ok) {
        $fails++;
    }
    echo ($ok ? '  ok   ' : '  FEHLER ') . $what . ($ok ? '' : ' – erwartet ' . var_export($expected, true) . ', ist ' . var_export($actual, true)) . "\n";
}
function val(int $id, string $ident)
{
    foreach (Stub::$objects as $o) {
        if ($o['type'] === 'variable' && $o['parent'] === $id && $o['ident'] === $ident) {
            return $o['value'];
        }
    }
    return null;
}
function varObj(int $id, string $ident): ?array
{
    foreach (Stub::$objects as $vid => $o) {
        if ($o['type'] === 'variable' && $o['parent'] === $id && $o['ident'] === $ident) {
            return $o + ['id' => $vid];
        }
    }
    return null;
}
function status(int $id): int
{
    return Stub::$objects[$id]['status'];
}
function setProps(int $id, array $props): void
{
    foreach ($props as $k => $v) {
        IPS_SetProperty($id, $k, $v);
    }
    IPS_ApplyChanges($id);
}
function expectException(string $what, callable $fn): void
{
    global $fails;
    try {
        $fn();
        $fails++;
        echo "  FEHLER $what – keine Ausnahme\n";
    } catch (Exception $e) {
        echo "  ok   $what → „" . $e->getMessage() . "“\n";
    }
}
function presentationCheck(int $id): array
{
    $allowed = [
        'options'  => ['Value', 'Caption', 'IconActive', 'IconValue', 'ColorActive', 'ColorValue'],
        'enum'     => ['Value', 'Caption', 'IconActive', 'IconValue', 'Color'],
        'interval' => ['IntervalMinValue', 'IntervalMaxValue', 'ConstantActive', 'ConstantValue', 'ConversionFactor',
            'PrefixActive', 'PrefixValue', 'SuffixActive', 'SuffixValue', 'DigitsActive', 'DigitsValue',
            'IconActive', 'IconValue', 'ColorActive', 'ColorValue']
    ];
    $bad = [];
    foreach (Stub::$objects as $o) {
        if ($o['type'] !== 'variable' || $o['parent'] !== $id || !is_array($o['profile'] ?? null)) {
            continue;
        }
        $p = $o['profile'];
        $lists = [];
        if (isset($p['OPTIONS'])) {
            $lists[] = [$p['PRESENTATION'] === VARIABLE_PRESENTATION_ENUMERATION ? 'enum' : 'options', json_decode($p['OPTIONS'], true)];
        }
        if (isset($p['INTERVALS'])) {
            $lists[] = ['interval', json_decode($p['INTERVALS'], true)];
        }
        foreach ($lists as [$kind, $entries]) {
            foreach ($entries as $entry) {
                $extra = array_diff(array_keys($entry), $allowed[$kind]);
                if ($extra) {
                    $bad[] = $o['ident'] . ': ' . implode(', ', $extra);
                }
            }
        }
    }
    return $bad;
}

Stub::LoadModule(__DIR__ . '/../AnkerLocalSmartMeter');
Stub::LoadModule(__DIR__ . '/../AnkerLocalSmartPlug');

class AnkerLocalSmartMeterSim extends AnkerLocalSmartMeter
{
    protected function SendDataToParent($json)
    {
        return FakeAnker::Handle($json);
    }
    protected function HasActiveParent()
    {
        return FakeAnker::$online && (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) > 0;
    }
}
class AnkerLocalSmartPlugSim extends AnkerLocalSmartPlug
{
    protected function SendDataToParent($json)
    {
        return FakeAnker::Handle($json);
    }
    protected function HasActiveParent()
    {
        return FakeAnker::$online && (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) > 0;
    }
}

// ================================================================ Smart Meter

echo "M1 Smart Meter ohne Gateway\n";
FakeAnker::Reset('meter');
$lonely = Stub::CreateInstance('AnkerLocalSmartMeterSim', []);
check('Status 104', status($lonely), 104);
check('Update ohne Gateway', ANKM_Update($lonely), false);
$form = json_decode(Stub::$instances[$lonely]->GetConfigurationForm(), true);
check('Formular gültig', is_array($form) && isset($form['elements']), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
$cp = json_decode(Stub::$instances[$lonely]->GetCompatibleParents(), true);
check('Nur neues/freies Gateway anbieten (require)', [$cp['type'], $cp['moduleIDs']], ['require', ['{A5F663AB-C400-4FE5-B207-4D67CC030564}']]);
unset(Stub::$objects[$lonely], Stub::$instances[$lonely]);

echo "M2 Smart Meter dreiphasig lesen\n";
[$gw, $sock] = Stub_CreateGatewayChain();
$m = Stub::CreateInstance('AnkerLocalSmartMeterSim', [], $gw);
check('Port 502 eingetragen', IPS_GetProperty($sock, 'Port'), 502);
check('SetConnection', ANKM_SetConnection($m, '192.168.1.60', 502, 1), true);
check('Update', ANKM_Update($m), true);
check('Status 102', status($m), 102);
check('Leistung gesamt (Einspeisung)', val($m, 'Power'), -300);
check('Leistung L1', val($m, 'PowerL1'), -460);
check('Leistung L2 vorhanden', val($m, 'PowerL2'), 120);
check('Leistung L3 vorhanden', val($m, 'PowerL3'), 40);
check('Bezug gesamt', val($m, 'ImportEnergy'), 12345.6);
check('Einspeisung gesamt', val($m, 'ExportEnergy'), 6543.2);
check('Zählertyp', val($m, 'MeterType'), 2);
check('Modell aus Seriennummer', val($m, 'Model'), 'Anker SOLIX Smart Meter Gen 2');
check('Seriennummer', val($m, 'Serial'), 'AZVDNSM1234567890');
check('Firmware', val($m, 'Firmware'), '1.2.3.4');
check('Strom L1 nicht angelegt (Standard aus)', val($m, 'CurrentL1'), null);
check('2. Kanal nicht angelegt', val($m, 'Power2'), null);
check('Leistung als ganze Zahl', varObj($m, 'Power')['vtype'], VARIABLETYPE_INTEGER);
check('Zählerstand als Kommazahl', varObj($m, 'ImportEnergy')['vtype'], VARIABLETYPE_FLOAT);
check('Erreichbar', val($m, 'Online'), true);
$sum = json_decode(ANKM_GetSummary($m), true);
check('GetSummary Leistung', $sum['Power'], -300);
check('GetSummary Strom abgewählt = null', array_key_exists('PowerL1', $sum), true);
$form = json_decode(Stub::$instances[$m]->GetConfigurationForm(), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
ANKM_TestConnection($m);
echo '       ' . Stub::$instances[$m]->__formFields()['Result']['caption'] . "\n";

echo "M3 Vorzeichen umdrehen\n";
setProps($m, ['InvertSign' => true]);
ANKM_Update($m);
check('Leistung gesamt umgedreht', val($m, 'Power'), 300);
check('Leistung L1 umgedreht', val($m, 'PowerL1'), 460);
check('Zählerstände bleiben positiv', val($m, 'ExportEnergy'), 6543.2);
setProps($m, ['InvertSign' => false]);

echo "M4 Einphasiger Zähler\n";
[$gw1, $sock1] = Stub_CreateGatewayChain();
FakeAnker::ResetMeter(1);
$m1 = Stub::CreateInstance('AnkerLocalSmartMeterSim', [], $gw1);
ANKM_SetConnection($m1, '192.168.1.61', 502, 1);
check('Update', ANKM_Update($m1), true);
check('Zählertyp einphasig', val($m1, 'MeterType'), 1);
check('Leistung L1', val($m1, 'PowerL1'), -460);
check('L2 entfernt', val($m1, 'PowerL2'), null);
check('L3 entfernt', val($m1, 'PowerL3'), null);
$rows = [];
foreach (json_decode(Stub::$instances[$m1]->GetConfigurationForm(), true)['elements'] as $e) {
    if (($e['name'] ?? '') === 'PanelValues') {
        foreach ($e['items'] as $it) {
            if (($it['name'] ?? '') === 'ValueSelection') {
                foreach ($it['values'] as $r) {
                    $rows[$r['Ident']] = $r['Show'];
                }
            }
        }
        echo '       ' . $e['caption'] . "\n";
    }
}
check('Liste: L2 ohne Häkchen', $rows['PowerL2'] ?? null, false);
// Benutzer hakt L2 doch an
setProps($m1, ['ValueSelection' => json_encode([['Show' => true, 'Ident' => 'PowerL2']])]);
ANKM_Update($m1);
check('L2 auf Wunsch angelegt', val($m1, 'PowerL2'), 0);

echo "M5 Zähler schreibt nichts, Werte auswählen\n";
$before = FakeAnker::$requests;
ANKM_Update($m1);
check('Nur Lesezugriffe (3 Blöcke)', FakeAnker::$requests - $before, 3);
ANKM_SelectAllValues($m1, true);
$all = json_decode(Stub::$instances[$m1]->__formFields()['ValueSelection']['values'], true);
check('Alle anhaken: alle Zeilen an', count(array_filter($all, fn($r) => $r['Show'])), count($all));
setProps($m1, ['ValueSelection' => json_encode(array_map(fn($r) => ['Show' => true, 'Ident' => $r['Ident']], $all))]);
ANKM_Update($m1);
check('2. Kanal jetzt angelegt', val($m1, 'Power2'), 0);
check('Strom L1', val($m1, 'CurrentL1'), -2.0);
check('Spannung L1', val($m1, 'VoltageL1'), 230.5);
check('Leistungsfaktor', val($m1, 'PowerFactor'), 0.985);

echo "M5b P1 Meter\n";
FakeAnker::ResetMeter(1, 'AZVE33N1234567890');
[$gwP1, $sockP1] = Stub_CreateGatewayChain();
$p1 = Stub::CreateInstance('AnkerLocalSmartMeterSim', [], $gwP1);
ANKM_SetConnection($p1, '192.168.1.62', 502, 1);
check('Update', ANKM_Update($p1), true);
check('Modell P1 Meter', val($p1, 'Model'), 'Anker SOLIX P1 Meter');
check('Leistung gesamt', val($p1, 'Power'), -460);
check('Bezug / Einspeisung gesamt', [val($p1, 'ImportEnergy'), val($p1, 'ExportEnergy')], [12345.6, 6543.2]);
check('Phasen nicht angelegt', [val($p1, 'PowerL1'), val($p1, 'PowerL2')], [null, null]);
check('Zählertyp nicht angelegt', val($p1, 'MeterType'), null);
$rows = [];
foreach (json_decode(Stub::$instances[$p1]->GetConfigurationForm(), true)['elements'] as $e) {
    if (($e['name'] ?? '') === 'PanelValues') {
        foreach ($e['items'] as $it) {
            if (($it['name'] ?? '') === 'ValueSelection') {
                $rows = array_column($it['values'], 'Show', 'Ident');
            }
        }
    }
}
check('Liste: nur P1-Werte angehakt', array_keys(array_filter($rows)), ['Power', 'ImportEnergy', 'ExportEnergy', 'Model', 'Serial', 'Firmware']);
FakeAnker::ResetMeter(2);

echo "M6 Zähler nicht erreichbar und wieder da\n";
FakeAnker::$silent = true;
Stub::$log = [];
for ($i = 0; $i < 3; $i++) {
    ANKM_Update($m);
}
check('Status 201', status($m), 201);
check('Erreichbar = nein', val($m, 'Online'), false);
FakeAnker::$silent = false;
FakeAnker::ResetMeter(2);
ANKM_Update($m);
check('Status 102', status($m), 102);
$lines = array_values(array_filter(Stub::$log, fn($l) => strpos($l, '[LOG ' . $m . ']') === 0));
foreach ($lines as $l) {
    echo "       $l\n";
}
check('Warnung einmal', count(array_filter($lines, fn($l) => strpos($l, '[WARNING]') !== false)), 1);
check('Erledigt als NOTIFY', count(array_filter($lines, fn($l) => strpos($l, '[NOTIFY]') !== false && strpos($l, 'wieder erreichbar') !== false)), 1);
check('Keine MESSAGE', count(array_filter($lines, fn($l) => strpos($l, '[MESSAGE]') !== false)), 0);
check('Darstellungen Zähler ohne unbekannte Schlüssel', array_merge(presentationCheck($m), presentationCheck($m1)), []);
$form = json_decode(Stub::$instances[$m]->GetConfigurationForm(), true);
$last = end($form['actions']);
check('Versionszeile', strpos($last['caption'], 'AnkerLocal 1.0 (Build ') === 0, true);

// ================================================================ Smart Plug

echo "P1 Smart Plug lesen (nur lesen)\n";
FakeAnker::Reset('plug');
[$gwp, $sockp] = Stub_CreateGatewayChain();
$p = Stub::CreateInstance('AnkerLocalSmartPlugSim', [], $gwp);
check('SetConnection', ANKP_SetConnection($p, '192.168.1.70', 502, 1), true);
check('Update', ANKP_Update($p), true);
check('Status 102', status($p), 102);
check('Schalter aus', val($p, 'Switch'), false);
check('Leistung 0', val($p, 'Power'), 0.0);
check('Energie', val($p, 'Energy'), 4567.89);
check('Temperatur', val($p, 'Temperature'), 31.2);
check('Modell aus Seriennummer', val($p, 'Model'), 'Anker SOLIX Smart Plug Gen 2');
check('Firmware', val($p, 'Firmware'), '0.0.8.4');
check('Spannung nicht angelegt', val($p, 'Voltage'), null);
check('Hardware nicht angelegt', val($p, 'Hardware'), null);
check('Ohne Freigabe keine Aktion', (bool) (Stub::$objects[varObj($p, 'Switch')['id']]['action'] ?? false), false);
expectException('Schalten ohne Freigabe', fn() => IPS_RequestAction($p, 'Switch', true));
check('Steckdose: nur neues/freies Gateway (require)', json_decode(Stub::$instances[$p]->GetCompatibleParents(), true)['type'], 'require');
check('Nichts geschrieben', FakeAnker::$holding[30047], 0);
$form = json_decode(Stub::$instances[$p]->GetConfigurationForm(), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";

echo "P2 Schalten erlauben\n";
setProps($p, ['AllowControl' => true]);
check('Aktion an', (bool) (Stub::$objects[varObj($p, 'Switch')['id']]['action'] ?? false), true);
IPS_RequestAction($p, 'Switch', true);
check('Register 30047 = 1', FakeAnker::$holding[30047], 1);
check('Schalter ein (zurückgelesen)', val($p, 'Switch'), true);
check('Leistung 123,4 W', val($p, 'Power'), 123.4);
check('ANKP_SetSwitch aus', ANKP_SetSwitch($p, false), true);
check('Schalter aus', val($p, 'Switch'), false);
FakeAnker::$silent = true;
expectException('Schalten, Gerät antwortet nicht', fn() => ANKP_SetSwitch($p, true));
FakeAnker::$silent = false;
ANKP_Update($p);
$sum = json_decode(ANKP_GetSummary($p), true);
check('GetSummary Schalter', $sum['Switch'], false);
check('GetSummary Freigabe', $sum['AllowControl'], true);
setProps($p, ['AllowControl' => false]);
check('Freigabe weg: Aktion aus', (bool) (Stub::$objects[varObj($p, 'Switch')['id']]['action'] ?? false), false);

echo "P3 Alte Firmware ohne Temperatur\n";
FakeAnker::ResetPlug('0.0.6.9');
[$gwo, $socko] = Stub_CreateGatewayChain();
$po = Stub::CreateInstance('AnkerLocalSmartPlugSim', [], $gwo);
ANKP_SetConnection($po, '192.168.1.71', 502, 1);
check('Update', ANKP_Update($po), true);
check('Temperatur entfernt', val($po, 'Temperature'), null);
$idents = [];
foreach (json_decode(Stub::$instances[$po]->GetConfigurationForm(), true)['elements'] as $e) {
    if (($e['name'] ?? '') === 'PanelValues') {
        foreach ($e['items'] as $it) {
            if (($it['name'] ?? '') === 'ValueSelection') {
                $idents = array_column($it['values'], 'Ident');
            }
        }
    }
}
check('Temperatur nicht in der Liste', in_array('Temperature', $idents, true), false);
check('Darstellungen Steckdose ohne unbekannte Schlüssel', array_merge(presentationCheck($p), presentationCheck($po)), []);

$warn = array_filter(Stub::$log, fn($l) => strpos($l, 'WARNUNG') !== false && strpos($l, 'MessageSink') === false && strpos($l, 'RequestAction') === false && strpos($l, 'ReceiveData') === false);
foreach ($warn as $w) {
    echo "  $w\n";
}
echo $fails === 0 && !$warn ? "\nALLES IN ORDNUNG\n" : "\n$fails FEHLER, " . count($warn) . " Warnungen\n";
exit($fails === 0 ? 0 : 1);
