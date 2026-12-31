<?php

declare(strict_types=1);

/*
 * sim.php – Simulation des Moduls gegen den nachgebauten Speicher samt Gateway (fake_anker.php).
 * Aufruf:  php tests/sim.php
 */

require __DIR__ . '/SymconStubs.php';
require __DIR__ . '/fake_anker.php';
Stub::$echoDebug = false;
FakeAnker::Reset();
$port = 0;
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
function fakeHolding(int $port, int $addr, int $qty = 1): array
{
    $out = [];
    for ($i = 0; $i < $qty; $i++) {
        $out[] = FakeAnker::$holding[$addr + $i];
    }
    return $out;
}
function fakeSetpoint(int $port): int
{
    return FakeAnker::Setpoint();
}
function fakeSetInput(int $port, int $addr, int $value): void
{
    FakeAnker::$input[$addr] = $value & 0xFFFF;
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

$class = Stub::LoadModule(__DIR__ . '/../AnkerLocal');

/** Modul mit nachgebautem Gateway statt echtem Datenfluss */
class AnkerLocalSim extends AnkerLocal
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
$class = 'AnkerLocalSim';

echo "1 Anlegen ohne Gateway\n";
$lonely = Stub::CreateInstance($class, []);
check('Status 104', status($lonely), 104);
check('Update ohne Gateway', ANK_Update($lonely), false);
check('Max. Ladeleistung Startwert', val($lonely, 'MaxChargePower'), 3500);
check('Ladeleistung Startwert', val($lonely, 'ChargePower'), 100);
expectException('Schalten ohne Freigabe', fn() => IPS_RequestAction($lonely, 'Control', 1));
$form = json_decode(Stub::$instances[$lonely]->GetConfigurationForm(), true);
check('Formular gültig', is_array($form) && isset($form['elements']), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
unset(Stub::$objects[$lonely], Stub::$instances[$lonely]);

echo "2 Gateway, Verbindung einstellen, Lesen\n";
[$gateway, $socket] = Stub_CreateGatewayChain();
$id = Stub::CreateInstance($class, [], $gateway);
check('Neuer Client Socket: Port 0 → 502', IPS_GetProperty($socket, 'Port'), 502);
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
check('Einrichtung aufgeklappt', $form['elements'][1]['expanded'], true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
echo '       ' . $form['elements'][1]['items'][1]['caption'] . "\n";
check('Vorschlag Port 502', $form['actions'][0]['items'][0]['items'][1]['value'], 502);
check('Vorschlag Geräte-ID 1', $form['actions'][0]['items'][0]['items'][2]['value'], 1);
check('SetConnection ohne IP abgelehnt', ANK_SetConnection($id, '', 502, 1), false);
check('SetConnection', ANK_SetConnection($id, '192.168.1.50', 502, 1), true);
check('Socket Host', IPS_GetProperty($socket, 'Host'), '192.168.1.50');
check('Socket geöffnet', IPS_GetProperty($socket, 'Open'), true);
check('Gateway Geräte-ID', IPS_GetProperty($gateway, 'DeviceID'), 1);
$other = Stub::CreateInstance($class, [], $gateway);
check('Geteiltes Gateway: SetConnection abgelehnt', ANK_SetConnection($id, '192.168.1.51', 502, 1), false);
echo '       ' . Stub::$instances[$id]->__formFields()['ConnResult']['caption'] . "\n";
unset(Stub::$objects[$other], Stub::$instances[$other]);
check('Timer 5 s', Stub::$instances[$id]->__timers()['Update']['interval'], 5000);
check('Update', ANK_Update($id), true);
check('Status 102', status($id), 102);
check('SOC', val($id, 'SOC'), 55);
check('Modell erkannt', val($id, 'Model'), 'Anker SOLIX Solarbank Max AC');
check('Max AC: PV-Leistung wird nicht angelegt', val($id, 'PVPower'), null);
check('Max AC: PV-Ertrag wird nicht angelegt', val($id, 'PVEnergy'), null);
check('Fremd-PV-Leistung', val($id, 'PVPowerThird'), 300);
check('Netzleistung', val($id, 'GridPower'), -1050);
check('Hausverbrauch', val($id, 'LoadPower'), 450);
check('Geladen gesamt', val($id, 'ChargeEnergy'), 234.5);
check('Nennkapazität', val($id, 'RatedEnergy'), 7.0);
check('Seriennummer', val($id, 'Serial'), 'A17DMWH1234567890');
check('Firmware', val($id, 'Firmware'), 'v1.2.3');
check('Entladegrenze App', val($id, 'DischargeLimitSOC'), 10);
check('Ladbare Leistung (Gerät)', val($id, 'DeviceMaxCharge'), 3500);
check('Steuerung = Anker', val($id, 'Control'), 0);
check('Erreichbar', val($id, 'Online'), true);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
check('Nur lesen: nichts geschrieben', fakeHolding($port, 10064)[0], 0);
FakeAnker::$utf8 = true;
IPS_ApplyChanges($id);
check('Antworten als UTF-8: Update', ANK_Update($id), true);
check('… Netzleistung (negativ, hohe Bytes)', val($id, 'GridPower'), -1050);
check('… Seriennummer', val($id, 'Serial'), 'A17DMWH1234567890');
FakeAnker::$utf8 = false;
expectException('SetControl ohne Freigabe', fn() => ANK_SetControl($id, 1));
check('Verbindung prüfen', ANK_TestConnection($id), true);
echo '       ' . Stub::$instances[$id]->__formFields()['Result']['caption'] . "\n";

echo "3 Manuell: Pause, Laden, Entladen, Grenzen\n";
setProps($id, ['AllowControl' => true]);
check('SetControl(Manuell)', ANK_SetControl($id, 1), true);
check('Gerät in Betriebsart 3', fakeHolding($port, 10064)[0], 3);
check('Steuerung = Manuell', val($id, 'Control'), 1);
check('Regelung = Pause', val($id, 'Regulation'), 0);
check('Vorgabe 0', fakeSetpoint($port), 0);
IPS_RequestAction($id, 'Regulation', 1);
IPS_RequestAction($id, 'ChargePower', 800);
check('Laden 800 W → Gerät −800', fakeSetpoint($port), -800);
ANK_Update($id);
check('Batterieleistung + = Laden', val($id, 'BatteryPower'), 800);
IPS_RequestAction($id, 'MaxChargePower', 600);
check('Max. Ladeleistung 600 greift', fakeSetpoint($port), -600);
check('Sollleistung am Gerät', val($id, 'Setpoint'), 600);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
IPS_RequestAction($id, 'MaxChargePower', 3500);
fakeSetInput($port, 10037, 40);
ANK_Update($id);
ANK_Update($id);
check('„Ladbare Leistung“ 40 W begrenzt nicht', fakeSetpoint($port), -800);
fakeSetInput($port, 10037, 3500);
IPS_RequestAction($id, 'DischargePower', 500);
IPS_RequestAction($id, 'Regulation', 2);
check('Entladen 500 W → Gerät +500', fakeSetpoint($port), 500);
check('Sollleistung negativ', val($id, 'Setpoint'), -500);
$wallbox = Stub_CreateVariable(VARIABLETYPE_BOOLEAN, false, 'Wallbox lädt');
$chargeLock = Stub_CreateVariable(VARIABLETYPE_STRING, 'aus', 'Ladesperre Text');
setProps($id, ['DischargeBlockVariable' => $wallbox, 'ChargeBlockVariable' => $chargeLock]);
$refs = (function () { return $this->GetReferenceList(); })->call(Stub::$instances[$id]);
check('Sperr-Variablen als Referenz angemeldet', in_array($wallbox, $refs, true) && in_array($chargeLock, $refs, true), true);
ANK_Update($id);
check('Entladesperre aus: entlädt weiter', fakeSetpoint($port), 500);
SetValue($wallbox, true);
ANK_Update($id);
check('Entladesperre an: 0 W', fakeSetpoint($port), 0);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
check('GetSummary DischargeBlocked', json_decode(ANK_GetSummary($id), true)['DischargeBlocked'], true);
SetValue($wallbox, false);
IPS_RequestAction($id, 'Regulation', 1);
ANK_Update($id);
check('Ladesperre „aus“ (Text): lädt', fakeSetpoint($port) < 0, true);
SetValue($chargeLock, 'An');
ANK_Update($id);
check('Ladesperre „An“ (Text): 0 W', fakeSetpoint($port), 0);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
SetValue($chargeLock, 'aus');
setProps($id, ['DischargeBlockVariable' => 0, 'ChargeBlockVariable' => 0]);
$refs = (function () { return $this->GetReferenceList(); })->call(Stub::$instances[$id]);
check('Sperren entfernt: Referenzen abgemeldet', in_array($wallbox, $refs, true) || in_array($chargeLock, $refs, true), false);
IPS_RequestAction($id, 'Regulation', 0);
check('Pause', fakeSetpoint($port), 0);

echo "4 Extern\n";
check('SetPower wirkt nicht bei Pause', ANK_SetPower($id, -250), false);
check('… Gerät bleibt 0', fakeSetpoint($port), 0);
IPS_RequestAction($id, 'Regulation', 4);
check('SetPower(−250)', ANK_SetPower($id, -250), true);
check('Gerät +250 (Entladen)', fakeSetpoint($port), 250);
ANK_SetPower($id, 50);
check('50 W unter Minimum → 0', fakeSetpoint($port), 0);
setProps($id, ['BelowMinMode' => 1]);
ANK_SetPower($id, 50);
check('Aufrunden → 100 W Laden', fakeSetpoint($port), -100);
setProps($id, ['BelowMinMode' => 0, 'ExternalTimeout' => 1]);
ANK_SetPower($id, 1000);
check('1000 W Laden', fakeSetpoint($port), -1000);
sleep(2);
ANK_Update($id);
check('Wächter: nach Ablauf 0 W', fakeSetpoint($port), 0);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
setProps($id, ['FallbackToAnker' => true]);
ANK_SetPower($id, 1000);
sleep(2);
ANK_Update($id);
check('Rückfall: Gerät wieder Betriebsart 0', fakeHolding($port, 10064)[0], 0);
check('Steuerung = Anker', val($id, 'Control'), 0);
setProps($id, ['FallbackToAnker' => false, 'ExternalTimeout' => 60, 'StartPaused' => false]);

echo "5 Netzregelung\n";
$grid = Stub_CreateVariable(VARIABLETYPE_FLOAT, 0.0, 'Netzleistung');
setProps($id, ['GridVariable' => $grid]);
check('Referenz angemeldet', in_array($grid, (function () { return $this->GetReferenceList(); })->call(Stub::$instances[$id]), true), true);
IPS_RequestAction($id, 'Regulation', 3);
ANK_SetControl($id, 1);
check('StartPaused aus: Regelung bleibt Netzregelung', val($id, 'Regulation'), 3);
$base = -1500;   // 1500 W Überschuss ohne Speicher
$sp = 0;
for ($i = 0; $i < 7; $i++) {
    SetValue($grid, (float) ($base + $sp));
    ANK_Update($id);
    $sp = val($id, 'Setpoint');
    echo '       Schritt ' . ($i + 1) . ': Netz ' . ($base + $sp) . ' W, Soll ' . $sp . " W\n";
    sleep(1);
}
check('Überschuss 1500 W → lädt ~1500 W', abs($sp - 1500) <= 20, true);
check('Gerät bekommt −Soll', fakeSetpoint($port), -$sp);
$base = 800;     // jetzt 800 W Bezug
for ($i = 0; $i < 8; $i++) {
    SetValue($grid, (float) ($base + $sp));
    ANK_Update($id);
    $sp = val($id, 'Setpoint');
    sleep(1);
}
check('Bezug 800 W → entlädt ~800 W', abs($sp + 800) <= 20, true);
$base = -60;     // kleiner Überschuss
for ($i = 0; $i < 6; $i++) {
    SetValue($grid, (float) ($base + $sp));
    ANK_Update($id);
    $sp = val($id, 'Setpoint');
    sleep(1);
}
check('60 W Überschuss → nichts tun', $sp, 0);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
setProps($id, ['GridSign' => 1, 'GridUnit' => 1]);
SetValue($grid, 1.2);   // 1,2 kW Einspeisung bei umgekehrtem Vorzeichen
ANK_Update($id);
check('kW + umgekehrtes Vorzeichen → lädt 1200 W', val($id, 'Setpoint'), 1200);
setProps($id, ['GridSign' => 0, 'GridUnit' => 0, 'RegDirection' => 1]);
sleep(1);
SetValue($grid, 900.0);
ANK_Update($id);
check('Nur laden: bei Bezug 0 W', val($id, 'Setpoint'), 0);
setProps($id, ['RegDirection' => 0, 'GridTimeout' => 1]);
sleep(2);
ANK_Update($id);
check('Netzleistung zu alt → 0 W', val($id, 'Setpoint'), 0);
echo '       Hinweis: ' . val($id, 'ControlInfo') . "\n";
setProps($id, ['GridTimeout' => 120]);

echo "6 Zurück zu Anker, Betriebsart, Umstellen in der App\n";
check('SetControl(Anker)', ANK_SetControl($id, 0), true);
check('Gerät Betriebsart 0', fakeHolding($port, 10064)[0], 0);
IPS_RequestAction($id, 'AnkerMode', 6);
check('Anker-Betriebsart Smart geschrieben', fakeHolding($port, 10064)[0], 6);
ANK_Update($id);
check('Betriebsart am Gerät', val($id, 'DeviceMode'), 6);
setProps($id, ['StartPaused' => true]);
IPS_RequestAction($id, 'Regulation', 1);
FakeAnker::$holding[10064] = 3;          // jemand stellt in der App auf Fremdsteuerung
sleep(16);                              // Karenzzeit nach eigenem Schreiben abwarten
ANK_Update($id);
check('Steuerung folgt dem Gerät', val($id, 'Control'), 1);
check('… und beginnt mit Pause', val($id, 'Regulation'), 0);
ANK_SetControl($id, 0);
check('Zurück: Betriebsart wieder Smart', fakeHolding($port, 10064)[0], 6);
$sum = json_decode(ANK_GetSummary($id), true);
check('GetSummary', $sum['SOC'] === 55 && $sum['ControlText'] === 'Anker', true);
check('ReadRegisters', json_decode(ANK_ReadRegisters($id, 4, 10014, 1), true), [55]);
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
check('Einrichtung zugeklappt', $form['elements'][1]['expanded'], false);

echo "7 Werte auswählen und Archiv-Schutz\n";
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
$panel = null;
foreach ($form['elements'] as $e) {
    if (($e['name'] ?? '') === 'PanelValues') {
        $panel = $e;
    }
}
echo '       ' . $panel['caption'] . "\n";
$rows = $panel['items'][2]['values'];
$byIdent = array_column($rows, null, 'Ident');
check('Liste: PV-Leistung abgewählt (Max AC)', $byIdent['PVPower']['Show'], false);
check('Liste: Ladezustand angehakt mit Wert', $byIdent['SOC']['Show'] && $byIdent['SOC']['Value'] === '55', true);
check('Liste: keine X1-Werte', isset($byIdent['SOH']), false);
// Benutzer hakt PV-Leistung an und Hausverbrauch ab
$save = [];
foreach ($rows as $row) {
    $show = $row['Show'];
    if ($row['Ident'] === 'PVPower') {
        $show = true;
    }
    if ($row['Ident'] === 'LoadPower' || $row['Ident'] === 'GridPower') {
        $show = false;
    }
    $save[] = ['Show' => $show, 'Ident' => $row['Ident']];
}
foreach (Stub::$objects as $oid => $o) {
    if ($o['type'] === 'variable' && $o['parent'] === $id && $o['ident'] === 'GridPower') {
        Stub::$objects[$oid]['logging'] = true;   // Netzleistung wird archiviert
    }
}
setProps($id, ['ValueSelection' => json_encode($save)]);
ANK_Update($id);
check('Angehakt: PV-Leistung jetzt da', val($id, 'PVPower'), 1200);
check('Abgewählt: Hausverbrauch entfernt', val($id, 'LoadPower'), null);
check('Abgewählt, aber archiviert: Netzleistung bleibt', val($id, 'GridPower'), -1050);
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
foreach ($form['elements'] as $e) {
    if (($e['name'] ?? '') === 'PanelValues') {
        $byIdent = array_column($e['items'][2]['values'], null, 'Ident');
    }
}
check('Liste zeigt Archiv-Hinweis', $byIdent['GridPower']['Archive'], 'archiviert – bleibt erhalten');
ANK_SelectAllValues($id, true);
$all = json_decode(Stub::$instances[$id]->__formFields()['ValueSelection']['values'], true);
check('Alle anhaken', count(array_filter($all, fn($r) => $r['Show'])), count($all));
$sum = json_decode(ANK_GetSummary($id), true);
check('GetSummary mit abgewählter Variable', array_key_exists('LoadPower', $sum) && $sum['LoadPower'] === null, true);

echo "7b Power Dock\n";
FakeAnker::Reset('sb');
FakeAnker::SetString(10100, 12, 'A17DLSF1234567890');
[$gwD, $ioD] = Stub_CreateGatewayChain();
$dock = Stub::CreateInstance($class, [], $gwD);
ANK_SetConnection($dock, '192.168.1.65', 502, 1);
check('Update', ANK_Update($dock), true);
check('Modell erkannt', val($dock, 'Model'), 'Anker SOLIX Power Dock');
check('Power Dock: PV-Leistung angelegt (Solarbanks am Dock)', val($dock, 'PVPower') !== null, true);
setProps($dock, ['AllowControl' => true]);
IPS_RequestAction($dock, 'Control', 1);
IPS_RequestAction($dock, 'Regulation', 1);
IPS_RequestAction($dock, 'ChargePower', 1500);
ANK_Update($dock);
check('Power Dock: Laden 1500 W (Register 10071 wie Solarbank)', fakeSetpoint($ioD), -1500);
check('Power Dock: Betriebsart Fremdsteuerung', FakeAnker::$holding[10064], 3);
unset(Stub::$objects[$dock], Stub::$instances[$dock]);

echo "8 X1-Serie\n";
FakeAnker::Reset('x1');
[$gwX, $ioX] = Stub_CreateGatewayChain();
$x = Stub::CreateInstance($class, [], $gwX);
ANK_SetConnection($x, '192.168.1.60', 502, 1);
check('Update', ANK_Update($x), true);
check('Modell', val($x, 'Model'), 'Anker SOLIX X1-H12K-T');
check('Seriennummer (niederwertiges Byte zuerst)', val($x, 'Serial'), 'APC123456789012');
check('Firmware', val($x, 'Firmware'), '1.0.19.16');
check('Netzleistung (niederwertiges Wort zuerst)', val($x, 'GridPower'), -1050);
check('PV-Leistung vorhanden', val($x, 'PVPower'), 1200);
check('PV-Ertrag ×0,01 kWh', val($x, 'PVEnergy'), 1234.5);
check('Geladen gesamt', val($x, 'ChargeEnergy'), 234.5);
check('Netzbezug-Zähler', val($x, 'GridImportEnergy'), 3000.0);
check('Akku-Gesundheit', val($x, 'SOH'), 98);
check('Anlagenstatus', val($x, 'PlantStatus'), 1);
check('AC-Ausgangsleistung aus 10006', val($x, 'ACOutputPower'), -800);
check('Innentemperatur negativ', val($x, 'InternalTemp'), -5.0);
check('Akkumodule', val($x, 'Packs'), 2);
check('Nennleistung', val($x, 'RatedPower'), 6000);
check('Geräte-Wächter', val($x, 'DeviceWatchdog'), 1800);
check('Keine Solarbank-Werte (Nennkapazität)', val($x, 'RatedEnergy'), null);
check('Keine Solarbank-Werte (Notstrom-Reserve)', val($x, 'BackupReserveSOC'), null);
check('Betriebsart 20 angezeigt', val($x, 'DeviceMode'), 20);
echo '       Hinweis: ' . val($x, 'ControlInfo') . "\n";
setProps($x, ['AllowControl' => true, 'PowerRange' => 8000, 'X1Watchdog' => 600]);
IPS_RequestAction($x, 'MaxChargePower', 8000);
IPS_RequestAction($x, 'MaxDischargePower', 8000);
ANK_SetControl($x, 1);
check('Betriebsart 3', FakeAnker::$holding[10064], 3);
check('Geräte-Wächter auf 600 s gestellt', FakeAnker::$holding[10080], 600);
IPS_RequestAction($x, 'Regulation', 1);
IPS_RequestAction($x, 'ChargePower', 2500);
check('Laden 2500 W: Wortfolge der X1 (niedrig, hoch)', [FakeAnker::$holding[10071], FakeAnker::$holding[10072]], [0xF63C, 0xFFFF]);
check('… als Zahl −2500', FakeAnker::Setpoint(), -2500);
IPS_RequestAction($x, 'ChargePower', 8000);
check('Laden begrenzt auf Nennleistung 6000 W', FakeAnker::Setpoint(), -6000);
IPS_RequestAction($x, 'DischargePower', 8000);
IPS_RequestAction($x, 'Regulation', 2);
check('Entladen begrenzt auf 6600 W', FakeAnker::Setpoint(), 6600);
expectException('Betriebsart 6 gibt es bei der X1 nicht', fn() => ANK_SetAnkerMode($x, 6));
ANK_SetAnkerMode($x, 2);
ANK_SetControl($x, 0);
check('Zurück zu Anker: Nur Notstrom', FakeAnker::$holding[10064], 2);
$form = json_decode(Stub::$instances[$x]->GetConfigurationForm(), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
echo '       ' . $form['elements'][1]['items'][3]['items'][1]['caption'] . "\n";
setProps($x, ['DeviceFamily' => 1]);
check('Familie fest auf Solarbank: X1-Werte weg', val($x, 'SOH'), null);
setProps($x, ['DeviceFamily' => 0]);
ANK_Update($x);
check('Zurück auf automatisch: X1 wieder erkannt', val($x, 'SOH'), 98);
FakeAnker::Reset('sb');

echo "8b Grenzen aus der App\n";
FakeAnker::$holding[60001] = 10;
FakeAnker::$holding[60002] = 5;
FakeAnker::$holding[60003] = 0;
setProps($id, ['AllowControl' => false]);
expectException('Ladegrenze ohne Freigabe', fn() => ANK_SetChargeLimit($id, 90));
check('ohne Freigabe: Anzeige ohne Aktion', (bool) (Stub::$objects[IPS_GetObjectIDByIdent('ChargeLimitSOC', $id)]['action'] ?? false), false);
setProps($id, ['AllowControl' => true]);
check('mit Freigabe: Schieberegler mit Aktion', (bool) (Stub::$objects[IPS_GetObjectIDByIdent('ChargeLimitSOC', $id)]['action'] ?? false), true);
check('Schieberegler 80–100', [Stub::$objects[IPS_GetObjectIDByIdent('ChargeLimitSOC', $id)]['profile']['MIN'] ?? null, Stub::$objects[IPS_GetObjectIDByIdent('ChargeLimitSOC', $id)]['profile']['MAX'] ?? null], [80, 100]);
IPS_RequestAction($id, 'ChargeLimitSOC', 90);
check('Ladegrenze 90 % im Gerät', FakeAnker::$holding[60000], 90);
check('Variable Ladegrenze 90', val($id, 'ChargeLimitSOC'), 90);
check('Entladegrenze 15 %', ANK_SetDischargeLimit($id, 15), true);
check('Entladegrenze im Gerät', FakeAnker::$holding[60001], 15);
expectException('Ladegrenze 70 % (unter 80)', fn() => ANK_SetChargeLimit($id, 70));
expectException('Entladegrenze 30 % (über 20)', fn() => ANK_SetDischargeLimit($id, 30));
expectException('Reserve bei ausgeschalteter Reserve', fn() => ANK_SetBackupReserve($id, 20));
FakeAnker::$holding[60003] = 1;
FakeAnker::$holding[60002] = 20;
expectException('Reserve 10 % unter Entladegrenze 15 %', fn() => ANK_SetBackupReserve($id, 10));
check('Entladegrenze 15 % bleibt', FakeAnker::$holding[60001], 15);
check('Reserve 30 %', ANK_SetBackupReserve($id, 30), true);
expectException('Reserve 95 % (nicht unter Ladegrenze 90)', fn() => ANK_SetBackupReserve($id, 95));
ANK_Update($id);
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
echo '       Überblick: ' . $form['elements'][0]['caption'] . "\n";
check('Übersicht zeigt Grenzen und Reserve', strpos($form['elements'][0]['caption'], '(Grenzen 15–90 %, Reserve 30 %)') !== false, true);
$sum = json_decode(ANK_GetSummary($id), true);
check('GetSummary Grenzen', [$sum['ChargeLimitSOC'], $sum['DischargeLimitSOC'], $sum['BackupReserveSOC'], $sum['BackupEnabled']], [90, 15, 30, true]);
FakeAnker::$holding[60003] = 0;

echo "8c Entfallene Formular-Grenzen\n";
[$gwOld, $sockOld] = Stub_CreateGatewayChain();
Stub::$log = [];
$old = Stub::CreateInstance($class, [], $gwOld);
$lines = array_filter(Stub::$log, fn($l) => strpos($l, 'Formular gibt es nicht mehr') !== false);
check('Neue Instanz: kein Hinweis', count($lines), 0);
$oldInst = Stub::$instances[$old];
(function () { $this->WriteAttributeBoolean('OldSOCNoted', false); })->call($oldInst);
IPS_SetProperty($old, 'MinSOC', 30);
IPS_SetProperty($old, 'MaxSOC', 90);
IPS_ApplyChanges($old);
IPS_ApplyChanges($old);
$lines = array_values(array_filter(Stub::$log, fn($l) => strpos($l, 'Formular') !== false));
check('Update mit alten Grenzen: genau ein Hinweis', count($lines), 1);
check('Hinweis als NOTIFY', strpos($lines[0] ?? '', '[NOTIFY]') !== false, true);
echo '       ' . ($lines[0] ?? '') . "\n";
unset(Stub::$objects[$old], Stub::$instances[$old]);

check('Speicher: nur neues/freies Gateway (require)', json_decode(Stub::$instances[$id]->GetCompatibleParents(), true)['type'], 'require');

echo "8d Optionen bei „Anker“\n";
$act = fn($ident) => (bool) (Stub::$objects[IPS_GetObjectIDByIdent($ident, $id)]['action'] ?? false);
setProps($id, ['AllowControl' => true, 'LockWhenAnker' => false, 'ZeroOnAnker' => false]);
IPS_RequestAction($id, 'Control', 0);
check('Standard: Regelung bei „Anker“ bedienbar', $act('Regulation'), true);
check('Standard: Ladeleistung bei „Anker“ bedienbar', $act('ChargePower'), true);
IPS_RequestAction($id, 'ChargePower', 800);
IPS_RequestAction($id, 'Control', 1);
IPS_RequestAction($id, 'Control', 0);
check('Standard: Ladeleistung bleibt beim Wechsel auf Anker', val($id, 'ChargePower'), 800);
setProps($id, ['LockWhenAnker' => true]);
check('Nur Anzeige: Regelung ohne Aktion', $act('Regulation'), false);
check('Nur Anzeige: Lade-/Entladeleistung, Vorgabe ohne Aktion', [$act('ChargePower'), $act('DischargePower'), $act('ExternalSetpoint')], [false, false, false]);
check('Nur Anzeige: Steuerung und Max-Werte bleiben bedienbar', [$act('Control'), $act('MaxChargePower'), $act('AnkerMode')], [true, true, true]);
check('Skript geht weiter (ANK_SetChargePower)', ANK_SetChargePower($id, 700) !== null && val($id, 'ChargePower') === 700, true);
IPS_RequestAction($id, 'Control', 1);
check('Manuell: Regelung wieder bedienbar', [$act('Regulation'), $act('ChargePower')], [true, true]);
IPS_RequestAction($id, 'Control', 0);
check('Zurück auf Anker: wieder nur Anzeige', $act('Regulation'), false);
setProps($id, ['ZeroOnAnker' => true]);
IPS_RequestAction($id, 'Control', 1);
IPS_RequestAction($id, 'ChargePower', 900);
IPS_RequestAction($id, 'DischargePower', 600);
IPS_RequestAction($id, 'Control', 0);
check('Leistungen auf 0 W beim Wechsel auf Anker', [val($id, 'ChargePower'), val($id, 'DischargePower')], [0, 0]);
ANK_SetChargePower($id, 400);
IPS_RequestAction($id, 'Control', 1);
check('Wechsel auf Manuell ändert die Leistungen nicht', val($id, 'ChargePower'), 400);
setProps($id, ['AllowControl' => false]);
check('Ohne Freigabe: nichts bedienbar', [$act('Regulation'), $act('Control')], [false, false]);
setProps($id, ['AllowControl' => true, 'LockWhenAnker' => false, 'ZeroOnAnker' => false]);
IPS_RequestAction($id, 'Control', 0);
check('Optionen aus: Regelung bei Anker wieder bedienbar', $act('Regulation'), true);

echo "9 Gerät nicht erreichbar\n";
FakeAnker::$silent = true;
ANK_Update($id);
check('1. Fehlversuch: Status bleibt', status($id), 102);
ANK_Update($id);
ANK_Update($id);
check('3. Fehlversuch: Status 201', status($id), 201);
check('Erreichbar = Nein', val($id, 'Online'), false);
FakeAnker::$silent = false;
ANK_Update($id);
check('Wieder da: Status 102', status($id), 102);
FakeAnker::$online = false;
$before = FakeAnker::$requests;
ANK_Update($id);
check('Gateway nicht aktiv: es wird nichts gesendet', FakeAnker::$requests, $before);
expectException('Schalten ohne Verbindung', fn() => ANK_SetControl($id, 1));
FakeAnker::$online = true;
check('Verbindung wieder da', ANK_Update($id), true);

echo "10 Darstellungen (Schlüssel wie Symcon 9.1 sie annimmt)\n";
$allowed = [
    'enum'     => ['Value', 'Caption', 'IconActive', 'IconValue', 'Color'],
    'options'  => ['Value', 'Caption', 'IconActive', 'IconValue', 'ColorActive', 'ColorValue'],
    'interval' => ['IntervalMinValue', 'IntervalMaxValue', 'ConstantActive', 'ConstantValue', 'ConversionFactor',
        'PrefixActive', 'PrefixValue', 'SuffixActive', 'SuffixValue', 'DigitsActive', 'DigitsValue',
        'IconActive', 'IconValue', 'ColorActive', 'ColorValue']
];
$checked = 0;
$bad = [];
foreach ([$id, $x] as $inst) {
    setProps($inst, ['AllowControl' => true]);
    foreach ([true, false] as $allow) {
        setProps($inst, ['AllowControl' => $allow]);
        foreach (Stub::$objects as $o) {
            if ($o['type'] !== 'variable' || $o['parent'] !== $inst || !is_array($o['profile'])) {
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
                    $checked++;
                    $extra = array_diff(array_keys($entry), $allowed[$kind]);
                    $missing = $kind === 'options' ? array_diff(['ColorActive'], array_keys($entry)) : [];
                    if ($extra || $missing) {
                        $bad[] = $o['ident'] . ' (' . $kind . '): ' . implode(', ', array_merge($extra, $missing));
                    }
                }
            }
        }
    }
}
check('Darstellungen geprüft (' . $checked . ' Einträge), keine unbekannten Schlüssel', $bad, []);
$form = json_decode(Stub::$instances[$id]->GetConfigurationForm(), true);
$last = end($form['actions']);
check('Versionszeile als letztes Element', strpos($last['caption'], 'AnkerLocal 1.0 (Build ') === 0, true);
echo '       ' . $last['caption'] . "\n";

$warn = array_filter(Stub::$log, fn($l) => strpos($l, 'WARNUNG') !== false && strpos($l, 'MessageSink') === false && strpos($l, 'RequestAction') === false && strpos($l, 'ReceiveData') === false);
foreach ($warn as $w) {
    echo "  $w\n";
}
echo $fails === 0 && !$warn ? "\nALLES IN ORDNUNG\n" : "\n$fails FEHLER, " . count($warn) . " Warnungen\n";
exit($fails === 0 ? 0 : 1);
