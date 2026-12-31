<?php

declare(strict_types=1);

/**
 * AnkerLocal SmartMeter – Anker SOLIX Smart Meter Gen 2 und P1 Meter lokal über Modbus TCP (nur lesen).
 *
 * Autor: Peter Chrisben
 * Lizenz: CC BY-NC-SA 4.0
 *
 * Verbindung: Client Socket (IP-Adresse des Zählers, Port 502) → ModBus Gateway (Geräte-ID 1) → diese Instanz.
 * Leistung: positiv = Bezug aus dem Netz, negativ = Einspeisung (umkehrbar).
 */

require_once __DIR__ . '/../libs/ANKModbus.php';
require_once __DIR__ . '/../libs/ANKRegisters.php';
require_once __DIR__ . '/../libs/ANKVersion.php';
require_once __DIR__ . '/../libs/ANKCommon.php';
require_once __DIR__ . '/../libs/ANKReader.php';

class AnkerLocalSmartMeter extends IPSModule
{
    use ANKModbus;
    use ANKCommon;
    use ANKReader;

    /** ModBus Gateway von Symcon */
    private const GATEWAY_MODULE = '{A5F663AB-C400-4FE5-B207-4D67CC030564}';

    /** Leistungs-Variablen, bei denen das Vorzeichen umgekehrt werden kann */
    private const SIGNED = ['Power', 'PowerL1', 'PowerL2', 'PowerL3', 'ReactivePower', 'Power2', 'Power2L1', 'Power2L2', 'Power2L3', 'Reactive2'];

    // ================================================================ Lebenszyklus

    public function Create()
    {
        parent::Create();
        // eigenes Gateway je Gerät (jedes Gerät hat seine eigene IP-Adresse) – nie das Gateway eines anderen Geräts übernehmen
        $this->RequireParent(self::GATEWAY_MODULE);

        $this->RegisterPropertyInteger('Interval', 5);
        $this->RegisterPropertyInteger('FailLimit', 3);
        $this->RegisterPropertyBoolean('InvertSign', false);
        $this->RegisterPropertyString('ValueSelection', '[]');

        $this->RegisterCommon();
        $this->RegisterAttributeInteger('MeterType', 0);   // 0 unbekannt, 1 einphasig, 2 dreiphasig
        $this->RegisterAttributeBoolean('IsP1', false);    // P1 Meter erkannt: nur Leistung gesamt, Bezug, Einspeisung, Geräteinfo

        $this->RegisterTimer('Update', 0, 'ANKM_Update($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }
        $this->MaintainVariables();

        $this->SetTimerInterval('Update', max(2, $this->ReadPropertyInteger('Interval')) * 1000);
        if (!$this->HasGateway()) {
            $this->SetStatus(104);
            return;
        }
        $this->DefaultPort();
    }

    /** Antworten kommen als Rückgabewert von SendDataToParent – hier ist nichts zu tun. */
    public function ReceiveData($JSONString)
    {
        return '';
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        }
    }

    // ================================================================ Öffentliche Funktionen

    /** Zähler abfragen. */
    public function Update(): bool
    {
        if (!$this->HasGateway()) {
            if ($this->GetStatus() !== 104) {
                $this->SetStatus(104);
            }
            return false;
        }
        $this->DefaultPort();
        return $this->Run(null);
    }

    /** Formular-Knopf: Verbindung prüfen, Ergebnis ins Formular schreiben. */
    public function TestConnection(): bool
    {
        if (!$this->HasGateway()) {
            $this->UpdateFormField('Result', 'caption', 'Es ist noch kein ModBus Gateway verbunden (unten „Gateway ändern“).');
            return false;
        }
        $ok = $this->Run(null);
        $text = $ok
            ? 'Verbindung in Ordnung – ' . $this->DeviceLabel() . ', ' . $this->PowerText() . '.'
            : 'Keine Antwort: ' . $this->GetBuffer('LastError');
        $this->UpdateFormField('Result', 'caption', $text);
        return $ok;
    }

    /** Kurzfassung als JSON: Leistung gesamt und je Phase (+ = Bezug), Zählerstände (abgewählte Werte sind null). */
    public function GetSummary(): string
    {
        $summary = ['Online' => $this->Val('Online'), 'Model' => $this->GetBuffer('LastModel')];
        foreach (['Power', 'PowerL1', 'PowerL2', 'PowerL3', 'ImportEnergy', 'ExportEnergy', 'MeterType'] as $ident) {
            $summary[$ident] = $this->Val($ident);
        }
        $summary['PowerRaw'] = $this->GetBuffer('LastPower') === '' ? null : (int) $this->GetBuffer('LastPower');
        return json_encode($summary);
    }

    /** Für Fachleute: Register roh lesen. $Type 3 = Holding, 4 = Input. Liefert JSON mit den Werten. */
    public function ReadRegisters(int $Type, int $Address, int $Quantity): string
    {
        return $this->ReadRaw($Type, $Address, $Quantity);
    }

    /** Formular-Knöpfe „Alle anhaken“ / „Alle Häkchen entfernen“ – wirksam erst nach „Änderungen übernehmen“. */
    public function SelectAllValues(bool $Show): bool
    {
        return $this->SelectAllRows($Show);
    }

    /** Formular-Knopf: IP-Adresse und Port in den Client Socket, Geräte-ID ins ModBus Gateway. */
    public function SetConnection(string $Host, int $Port, int $DeviceID): bool
    {
        return $this->ApplyConnection($Host, $Port, $DeviceID);
    }

    // ================================================================ Formular

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $fill = $this->CommonFormFill() + [
            'Overview' => ['caption' => $this->OverviewText()]
        ];
        $this->FillForm($form['elements'], $fill);
        $this->FillForm($form['actions'], $fill);
        return json_encode(ANKVersion::Append($form));
    }

    private function OverviewText(): string
    {
        $hint = $this->SetupHint();
        if ($hint !== '') {
            return $hint;
        }
        $parts = [];
        $parts[] = $this->Val('Online') ? '● Verbunden' : '○ Nicht erreichbar';
        $parts[] = str_replace('Anker SOLIX ', '', $this->DeviceLabel());
        $parts[] = $this->PowerText();
        $parts[] = 'letzte Abfrage ' . date('H:i:s', (int) $this->GetBuffer('LastOK'));
        return implode('  ·  ', $parts);
    }

    private function PowerText(): string
    {
        if ($this->GetBuffer('LastPower') === '') {
            return 'Leistung unbekannt';
        }
        $power = (int) $this->GetBuffer('LastPower');
        return sprintf('Leistung %+d W (%s)', $power, $power >= 0 ? 'Bezug' : 'Einspeisung');
    }

    private function DeviceLabel(): string
    {
        $model = $this->GetBuffer('LastModel') !== '' ? $this->GetBuffer('LastModel') : 'Smart Meter';
        $type = ANKRegisters::METER_TYPES[$this->ReadAttributeInteger('MeterType')] ?? '';
        return $model . ($type !== '' ? ' (' . strtolower($type) . ')' : '');
    }

    // ================================================================ Variablen

    private function DeviceWord(): string
    {
        return 'Smart Meter';
    }

    private function ReaderBlocks(): array
    {
        return ANKRegisters::METER_BLOCKS;
    }

    private function ReaderValues(): array
    {
        return ANKRegisters::METER_VALUES;
    }

    private function DefaultFor($default, string $ident = ''): bool
    {
        if ($this->ReadAttributeBoolean('IsP1')) {
            return in_array($ident, ANKRegisters::P1_VALUES, true);
        }
        if ($default === 'phase23') {
            return $this->ReadAttributeInteger('MeterType') !== 1;
        }
        return (bool) $default;
    }

    /** An-/abwählbare Werte: Ident => [Name, Standard] */
    private function SelectionCatalog(): array
    {
        $catalog = [];
        foreach (ANKRegisters::METER_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            $catalog[$ident] = [$name, $this->DefaultFor($default, $ident)];
        }
        return $catalog;
    }

    private function MaintainVariables(): void
    {
        $this->RegisterVariableBoolean('Online', 'Erreichbar', $this->PresBool('Nein', 'Ja'), 90);
        foreach (ANKRegisters::METER_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            $this->KeepVariable($ident, $name, self::ReaderVarType($kind, $divisor), $this->ReaderPresentation($kind), $position, $this->DefaultFor($default, $ident));
        }
    }

    private function Publish(array $data): void
    {
        $sign = $this->ReadPropertyBoolean('InvertSign') ? -1 : 1;
        foreach (ANKRegisters::METER_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            if (!array_key_exists($ident, $data)) {
                continue;
            }
            $value = $data[$ident];
            if (in_array($ident, self::SIGNED, true)) {
                $value = $sign * $value;
            }
            $this->SetTyped($ident, $kind, $divisor, $value);
        }

        // Zählertyp merken – bei einphasigem Zähler sind L2/L3 dann von vornherein abgewählt
        $meterType = (int) ($data['MeterType'] ?? 0);
        if (isset(ANKRegisters::METER_TYPES[$meterType]) && $meterType !== $this->ReadAttributeInteger('MeterType')) {
            $this->WriteAttributeInteger('MeterType', $meterType);
            $this->MaintainVariables();
        }

        // P1 Meter erkennen – dann sind nur seine Werte von vornherein angehakt
        $isP1 = ANKRegisters::NameFromSerial((string) ($data['Serial'] ?? ''), ANKRegisters::METER_CODES) === ANKRegisters::P1_NAME;
        if ($isP1 !== $this->ReadAttributeBoolean('IsP1') && trim((string) ($data['Serial'] ?? '')) !== '') {
            $this->WriteAttributeBoolean('IsP1', $isP1);
            $this->MaintainVariables();
        }

        $model = ANKRegisters::NameFromSerial((string) ($data['Serial'] ?? ''), ANKRegisters::METER_CODES);
        if ($model === '') {
            $model = trim((string) ($data['Model'] ?? ''));
        }
        $this->SetBuffer('LastModel', $model);
        if ($model !== '') {
            $this->SetVal('Model', $model);
        }
        $this->SetBuffer('LastPower', (string) (int) round($sign * ($data['Power'] ?? 0)));
    }
}
