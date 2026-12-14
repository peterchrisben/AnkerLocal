<?php

declare(strict_types=1);

/**
 * AnkerLocal SmartPlug – Anker SOLIX Smart Plug Gen 2 lokal über Modbus TCP (lesen und schalten).
 *
 * Autor: Peter Chrisben
 * Lizenz: CC BY-NC-SA 4.0
 *
 * Verbindung: Client Socket (IP-Adresse der Steckdose, Port 502) → ModBus Gateway (Geräte-ID 1) → diese Instanz.
 */

require_once __DIR__ . '/../libs/ANKModbus.php';
require_once __DIR__ . '/../libs/ANKRegisters.php';
require_once __DIR__ . '/../libs/ANKVersion.php';
require_once __DIR__ . '/../libs/ANKCommon.php';
require_once __DIR__ . '/../libs/ANKReader.php';

class AnkerLocalSmartPlug extends IPSModule
{
    use ANKModbus;
    use ANKCommon;
    use ANKReader;

    /** ModBus Gateway von Symcon */
    private const GATEWAY_MODULE = '{A5F663AB-C400-4FE5-B207-4D67CC030564}';

    /** Temperatur gibt es erst ab dieser Firmware (Anker-Integration: version_gate) */
    private const TEMP_MIN_FIRMWARE = '0.0.7.0';

    // ================================================================ Lebenszyklus

    public function Create()
    {
        parent::Create();
        // eigenes Gateway je Gerät (jedes Gerät hat seine eigene IP-Adresse) – nie das Gateway eines anderen Geräts übernehmen
        $this->RequireParent(self::GATEWAY_MODULE);

        $this->RegisterPropertyInteger('Interval', 5);
        $this->RegisterPropertyInteger('FailLimit', 3);
        $this->RegisterPropertyBoolean('AllowControl', false);
        $this->RegisterPropertyString('ValueSelection', '[]');

        $this->RegisterCommon();
        $this->RegisterAttributeString('Firmware', '');

        $this->RegisterTimer('Update', 0, 'ANKP_Update($_IPS[\'TARGET\']);');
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

    public function RequestAction($Ident, $Value)
    {
        if ($Ident === 'Switch') {
            $this->SetSwitch((bool) $Value);
            return;
        }
        throw new Exception('Ungültiger Ident: ' . $Ident);
    }

    // ================================================================ Öffentliche Funktionen

    /** Steckdose abfragen. */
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

    /** Steckdose ein- (true) oder ausschalten (false). Verlangt „Schalten erlauben“. */
    public function SetSwitch(bool $On): bool
    {
        if (!$this->ReadPropertyBoolean('AllowControl')) {
            throw new Exception('Das Schalten ist nicht erlaubt. Bitte in der Instanz unter „Schalten“ das Häkchen „Schalten erlauben“ setzen.');
        }
        $this->RequireGateway();
        return $this->Run(function () use ($On) {
            $this->SendDebug('Schreiben 30047', $On ? 'ein' : 'aus', 0);
            $this->MbWriteSingle(ANKRegisters::PLUG_REG_SWITCH, $On ? 1 : 0);
        });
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
            ? 'Verbindung in Ordnung – ' . $this->DeviceLabel() . ', ' . $this->StateText() . '.'
            : 'Keine Antwort: ' . $this->GetBuffer('LastError');
        $this->UpdateFormField('Result', 'caption', $text);
        return $ok;
    }

    /** Kurzfassung als JSON (abgewählte Werte sind null). */
    public function GetSummary(): string
    {
        $summary = ['Online' => $this->Val('Online'), 'Switch' => $this->Val('Switch'), 'Model' => $this->GetBuffer('LastModel')];
        foreach (['Power', 'Energy', 'Voltage', 'Current', 'Temperature'] as $ident) {
            $summary[$ident] = $this->Val($ident);
        }
        $summary['AllowControl'] = $this->ReadPropertyBoolean('AllowControl');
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
        $allow = $this->ReadPropertyBoolean('AllowControl');
        $fill = $this->CommonFormFill() + [
            'Overview'     => ['caption' => $this->OverviewText()],
            'PanelControl' => ['caption' => 'Schalten (' . ($allow ? 'erlaubt' : 'nicht erlaubt – nur lesen') . ')']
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
        $parts[] = $this->StateText();
        $parts[] = 'letzte Abfrage ' . date('H:i:s', (int) $this->GetBuffer('LastOK'));
        return implode('  ·  ', $parts);
    }

    private function StateText(): string
    {
        if ($this->GetBuffer('LastState') === '') {
            return 'Zustand unbekannt';
        }
        return ($this->GetBuffer('LastState') === '1' ? 'eingeschaltet' : 'ausgeschaltet')
            . ', ' . number_format((float) $this->GetBuffer('LastPower'), 1, ',', '.') . ' W';
    }

    private function DeviceLabel(): string
    {
        return $this->GetBuffer('LastModel') !== '' ? $this->GetBuffer('LastModel') : 'Smart Plug';
    }

    // ================================================================ Variablen

    private function DeviceWord(): string
    {
        return 'Smart Plug';
    }

    private function ReaderBlocks(): array
    {
        return ANKRegisters::PLUG_BLOCKS;
    }

    private function ReaderValues(): array
    {
        return ANKRegisters::PLUG_VALUES + ['State' => ['Zustand', ANKRegisters::PLUG_REG_STATE, 'u16', 1, 'state', 0, true]];
    }

    /** Temperatur nur, wenn die Firmware sie kennt (unbekannte Firmware: anbieten) */
    private function HasTemperature(): bool
    {
        $firmware = $this->ReadAttributeString('Firmware');
        return !preg_match('/^\d+(\.\d+)*$/', $firmware) || version_compare($firmware, self::TEMP_MIN_FIRMWARE, '>=');
    }

    /** An-/abwählbare Werte: Ident => [Name, Standard] */
    private function SelectionCatalog(): array
    {
        $catalog = [];
        foreach (ANKRegisters::PLUG_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            if ($ident === 'Temperature' && !$this->HasTemperature()) {
                continue;
            }
            $catalog[$ident] = [$name, (bool) $default];
        }
        return $catalog;
    }

    private function MaintainVariables(): void
    {
        $allow = $this->ReadPropertyBoolean('AllowControl');
        $this->RegisterVariableBoolean('Switch', 'Schalter', $allow ? $this->PresSwitch() : $this->PresBool('Aus', 'Ein'), 10);
        if ($allow) {
            $this->EnableAction('Switch');
        } else {
            $this->DisableAction('Switch');
        }
        $this->RegisterVariableBoolean('Online', 'Erreichbar', $this->PresBool('Nein', 'Ja'), 90);

        $catalog = $this->SelectionCatalog();
        foreach (ANKRegisters::PLUG_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            $offered = isset($catalog[$ident]);
            $keep = ($offered && $this->ValueWanted($ident, (bool) $default)) || $this->IsArchived($ident);
            $this->MaintainVariable($ident, $name, self::ReaderVarType($kind, $divisor), $this->ReaderPresentation($kind), $position, $keep);
        }
    }

    private function Publish(array $data): void
    {
        $firmware = trim((string) ($data['Firmware'] ?? ''));
        if ($firmware !== '' && $firmware !== $this->ReadAttributeString('Firmware')) {
            $this->WriteAttributeString('Firmware', $firmware);
            $this->MaintainVariables();
        }
        foreach (ANKRegisters::PLUG_VALUES as $ident => [$name, $register, $type, $divisor, $kind, $position, $default]) {
            if (!array_key_exists($ident, $data) || ($ident === 'Temperature' && !$this->HasTemperature())) {
                continue;
            }
            $this->SetTyped($ident, $kind, $divisor, $data[$ident]);
        }
        $state = (int) ($data['State'] ?? 0) === 1;
        $this->SetVal('Switch', $state);

        $model = ANKRegisters::NameFromSerial((string) ($data['Serial'] ?? ''), ANKRegisters::PLUG_CODES);
        if ($model === '') {
            $model = trim((string) ($data['Model'] ?? ''));
        }
        $this->SetBuffer('LastModel', $model);
        if ($model !== '') {
            $this->SetVal('Model', $model);
        }
        $this->SetBuffer('LastState', $state ? '1' : '0');
        $this->SetBuffer('LastPower', (string) ($data['Power'] ?? 0));
    }
}
