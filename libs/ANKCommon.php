<?php

declare(strict_types=1);

/**
 * ANKCommon – gemeinsame Bausteine aller AnkerLocal-Module (Speicher, Smart Meter, Smart Plug).
 *
 * Autor: Peter Chrisben
 *
 * Enthält: Verbindungskette (ModBus Gateway → Client Socket) lesen und einstellen, Erreichbarkeit
 * mit Warn- und Erledigt-Meldung, Variablen-Helfer, Werte-Auswahl mit Archiv-Schutz und die
 * Darstellungen (nur Schlüssel, die Symcon kennt).
 *
 * Die nutzende Klasse liefert:
 *  - DeviceWord(): string            z. B. „Speicher“ – für Meldungen und Hinweise
 *  - SelectionCatalog(): array       Ident => [Name, Standard (bool)] der an-/abwählbaren Werte
 * und registriert in Create() zusätzlich RegisterCommon().
 */
trait ANKCommon
{
    /**
     * Beim Anlegen bzw. „Gateway ändern“ nur ein neues ModBus Gateway oder eines ohne andere Geräte anbieten (ab Symcon 8.2).
     * Jedes Anker-Gerät hat seine eigene IP-Adresse – das Gateway eines anderen Geräts kann nie funktionieren.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'require', 'moduleIDs' => [self::GATEWAY_MODULE]]);
    }

    private function RegisterCommon(): void
    {
        $this->RegisterAttributeInteger('DisturbedSince', 0);
    }

    // ================================================================ Formular

    private function FillForm(array &$items, array $fill): void
    {
        foreach ($items as &$item) {
            $name = $item['name'] ?? '';
            if ($name !== '' && isset($fill[$name])) {
                foreach ($fill[$name] as $key => $value) {
                    $item[$key] = $value;
                }
            }
            if (isset($item['items']) && is_array($item['items'])) {
                $this->FillForm($item['items'], $fill);
            }
        }
    }

    /** Einträge für die gemeinsamen Formularteile (Einrichtung, Verbindung, Werte-Auswahl). */
    private function CommonFormFill(): array
    {
        $info = $this->ConnectionInfo();
        $ready = $info['host'] !== '' && $info['port'] > 0;
        return [
            'PanelSetup'     => [
                'caption'  => $ready ? 'Einrichtung (' . $info['host'] . ':' . $info['port'] . ')' : 'Einrichtung',
                'expanded' => !$ready
            ],
            'ConnState'      => ['caption' => $this->ConnectionText($info)],
            'PanelConn'      => ['expanded' => !$ready, 'visible' => $info['gateway'] > 0],
            'ConnHost'       => ['value' => $info['host']],
            'ConnPort'       => ['value' => $info['port'] > 0 ? $info['port'] : 502],
            'ConnDevice'     => ['value' => $info['device'] >= 1 ? $info['device'] : 1],
            'PanelValues'    => ['caption' => $this->ValuesCaption()],
            'ValueSelection' => ['values' => $this->SelectionRows()]
        ];
    }

    /** Überblick, solange nichts eingerichtet ist oder noch keine Antwort kam; sonst ''. */
    private function SetupHint(): string
    {
        $info = $this->ConnectionInfo();
        if ($info['gateway'] === 0) {
            return 'Noch nicht eingerichtet: Es fehlt das ModBus Gateway (unten „Gateway ändern“).';
        }
        if ($info['host'] === '' || $info['port'] <= 0) {
            return 'Noch nicht eingerichtet: In der Anker-App „Modbus TCP“ einschalten, dann unter „Verbindung einstellen“ die IP-Adresse eintragen.';
        }
        if ((int) $this->GetBuffer('LastOK') === 0) {
            $error = $this->GetBuffer('LastError');
            return '○ Noch keine Antwort vom Gerät' . ($error !== '' ? '  ·  ' . $error : '');
        }
        return '';
    }

    // ================================================================ Verbindung

    /**
     * Verbindungskette lesen: Gateway, Client Socket, IP-Adresse, Port, Geräte-ID.
     *
     * @return array{gateway:int,socket:int,host:string,port:int,open:bool,device:int,deviceKey:string,shared:bool,hasPort:bool}
     */
    private function ConnectionInfo(): array
    {
        $info = ['gateway' => 0, 'socket' => 0, 'host' => '', 'port' => 0, 'open' => false, 'device' => 1, 'deviceKey' => '', 'shared' => false, 'hasPort' => false];
        $gateway = (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        if ($gateway <= 0 || !IPS_InstanceExists($gateway)) {
            return $info;
        }
        $info['gateway'] = $gateway;
        $config = json_decode((string) IPS_GetConfiguration($gateway), true) ?: [];
        foreach ($config as $key => $value) {
            if (strtolower((string) $key) === 'deviceid') {
                $info['deviceKey'] = (string) $key;
                $info['device'] = (int) $value;
            }
        }
        foreach (IPS_GetInstanceList() as $other) {
            if ($other !== $this->InstanceID && (int) (IPS_GetInstance($other)['ConnectionID'] ?? 0) === $gateway) {
                $info['shared'] = true;
            }
        }
        $socket = (int) (IPS_GetInstance($gateway)['ConnectionID'] ?? 0);
        if ($socket <= 0 || !IPS_InstanceExists($socket)) {
            return $info;
        }
        $info['socket'] = $socket;
        $config = json_decode((string) IPS_GetConfiguration($socket), true) ?: [];
        $info['host'] = trim((string) ($config['Host'] ?? ''));
        $info['hasPort'] = array_key_exists('Port', $config);
        $info['port'] = (int) ($config['Port'] ?? 0);
        $info['open'] = (bool) ($config['Open'] ?? false);
        return $info;
    }

    /**
     * Ein neu angelegter Client Socket hat Port 0 → Modbus-Standard 502 eintragen.
     * Nur dieser Leerwert, und nur, wenn kein anderes Gerät dasselbe Gateway benutzt.
     */
    private function DefaultPort(): void
    {
        $info = $this->ConnectionInfo();
        if ($info['socket'] === 0 || $info['shared'] || !$info['hasPort'] || $info['port'] !== 0) {
            return;
        }
        IPS_SetProperty($info['socket'], 'Port', 502);
        IPS_ApplyChanges($info['socket']);
        $this->SendDebug('Verbindung', 'Client Socket ohne Port → 502 eingetragen', 0);
    }

    private function ConnectionText(array $info): string
    {
        if ($info['gateway'] === 0) {
            return 'Aktuell: kein ModBus Gateway verbunden. Unten „Gateway ändern“ wählen – ein vorhandenes Gateway zu diesem Gerät nehmen oder ein neues anlegen.';
        }
        if ($info['socket'] === 0) {
            return 'Aktuell: ModBus Gateway ohne Client Socket. Bitte im Gateway eine Schnittstelle wählen.';
        }
        if ($info['host'] === '') {
            return 'Aktuell: noch keine IP-Adresse eingetragen. Unten unter „Verbindung einstellen“ eintragen.';
        }
        $text = 'Aktuell: ' . $info['host'] . ':' . $info['port'] . '  ·  Geräte-ID ' . $info['device']
            . '  ·  ' . ($this->HasActiveParent() ? 'verbunden' : ($info['open'] ? 'nicht verbunden' : 'Client Socket ist nicht geöffnet'));
        if ($info['port'] <= 0) {
            $text .= '  ·  Port fehlt (Anker: 502)';
        }
        if ($info['shared']) {
            $text .= '  ·  Gateway wird auch von anderen Geräten benutzt';
        }
        return $text;
    }

    /** IP-Adresse und Port in den Client Socket, Geräte-ID ins Gateway (nur bei eigenem Gateway). */
    private function ApplyConnection(string $Host, int $Port, int $DeviceID): bool
    {
        $info = $this->ConnectionInfo();
        $message = '';
        $host = trim($Host);
        if ($info['gateway'] === 0) {
            $message = 'Es ist noch kein ModBus Gateway verbunden – zuerst unten „Gateway ändern“.';
        } elseif ($info['socket'] === 0) {
            $message = 'Am ModBus Gateway hängt noch kein Client Socket – bitte im Gateway eine Schnittstelle wählen.';
        } elseif ($info['shared']) {
            $message = 'Dieses Gateway wird auch von anderen Geräten benutzt. Bitte IP-Adresse und Port direkt im Client Socket ändern oder ein eigenes Gateway anlegen.';
        } elseif ($host === '' || $Port < 1 || $Port > 65535 || $DeviceID < 1 || $DeviceID > 247) {
            $message = 'Bitte IP-Adresse, Port (1–65535) und Geräte-ID (1–247) ausfüllen.';
        }
        if ($message !== '') {
            $this->UpdateFormField('ConnResult', 'caption', $message);
            return false;
        }
        IPS_SetProperty($info['socket'], 'Host', $host);
        IPS_SetProperty($info['socket'], 'Port', $Port);
        IPS_SetProperty($info['socket'], 'Open', true);
        IPS_ApplyChanges($info['socket']);
        if ($info['deviceKey'] !== '' && $info['device'] !== $DeviceID) {
            IPS_SetProperty($info['gateway'], $info['deviceKey'], $DeviceID);
            IPS_ApplyChanges($info['gateway']);
        }
        $this->SetBuffer('FailCount', '0');
        $text = 'Übernommen: ' . $host . ':' . $Port . ', Geräte-ID ' . $DeviceID . '.';
        if ($info['deviceKey'] === '') {
            $text .= ' Die Geräte-ID bitte direkt im ModBus Gateway eintragen.';
        }
        $this->UpdateFormField('ConnResult', 'caption', $text . ' Jetzt „Verbindung prüfen“.');
        return true;
    }

    private function HasGateway(): bool
    {
        return (int) (IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) > 0;
    }

    private function RequireGateway(): void
    {
        if (!$this->HasGateway()) {
            throw new Exception('Es ist noch kein ModBus Gateway verbunden.');
        }
    }

    /** Register roh lesen (Experten-Funktion der Module). */
    private function ReadRaw(int $Type, int $Address, int $Quantity): string
    {
        $this->RequireGateway();
        if (!in_array($Type, [3, 4], true) || $Quantity < 1 || $Quantity > 100) {
            throw new Exception('Typ 3 oder 4, Anzahl 1 bis 100');
        }
        if (!IPS_SemaphoreEnter($this->SemaphoreKey(), 8000)) {
            throw new Exception('Gerät ist gerade beschäftigt');
        }
        try {
            return json_encode($this->MbRead($Type, $Address, $Quantity));
        } finally {
            IPS_SemaphoreLeave($this->SemaphoreKey());
        }
    }

    // ================================================================ Erreichbarkeit

    /**
     * Abfrage gelungen. War das Gerät vorher als „nicht erreichbar“ gemeldet, folgt einmal die
     * Erledigt-Meldung (KL_NOTIFY – im Meldungsfenster sichtbar; KL_SUCCESS ist für Module nicht erlaubt).
     */
    private function NoteSuccess(): void
    {
        $this->SetBuffer('FailCount', '0');
        $this->SetBuffer('LastOK', (string) time());
        $this->SetBuffer('LastError', '');
        $this->SetVal('Online', true);
        if ($this->GetStatus() !== 102) {
            $this->SetStatus(102);
        }
        $since = $this->ReadAttributeInteger('DisturbedSince');
        if ($since > 0) {
            $this->WriteAttributeInteger('DisturbedSince', 0);
            $this->LogMessage('AnkerLocal: ' . $this->DeviceWord() . ' wieder erreichbar – alles läuft wieder (unterbrochen seit '
                . date('d.m. H:i', $since) . ')', KL_NOTIFY);
        }
    }

    private function NoteFailure(string $message): void
    {
        $count = (int) $this->GetBuffer('FailCount') + 1;
        $this->SetBuffer('FailCount', (string) $count);
        $this->SetBuffer('LastError', $message);
        $this->SendDebug('Fehler', $message . ' (' . $count . ' in Folge)', 0);
        if ($count >= max(1, $this->ReadPropertyInteger('FailLimit'))) {
            $this->SetVal('Online', false);
            if ($this->GetStatus() !== 201) {
                $this->SetStatus(201);
            }
            if ($this->ReadAttributeInteger('DisturbedSince') === 0) {
                $this->WriteAttributeInteger('DisturbedSince', time() - max(0, $count - 1) * max(2, $this->ReadPropertyInteger('Interval')));
                $this->LogMessage('AnkerLocal: ' . $this->DeviceWord() . ' nicht erreichbar: ' . $message, KL_WARNING);
            }
        }
    }

    private function SemaphoreKey(): string
    {
        return 'AnkerLocal_' . $this->InstanceID;
    }

    private function Clamp(int $value, int $min, int $max): int
    {
        return max($min, min(max($min, $max), $value));
    }

    // ================================================================ Variablen

    private function VarID(string $ident): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        return $id === false ? 0 : (int) $id;
    }

    /** Wert einer eigenen Variable oder null, wenn sie nicht angelegt ist. */
    private function Val(string $ident)
    {
        $id = $this->VarID($ident);
        return $id > 0 ? GetValue($id) : null;
    }

    private function InitValue(string $ident, $value): void
    {
        $id = $this->VarID($ident);
        if ($id > 0 && (int) IPS_GetVariable($id)['VariableUpdated'] === 0) {
            $this->SetValue($ident, $value);
        }
    }

    /** Nur schreiben, wenn sich der Wert ändert – oder beim allerersten Mal. Abgewählte Variablen werden übersprungen. */
    private function SetVal(string $ident, $value): void
    {
        $id = $this->VarID($ident);
        if ($id === 0) {
            return;
        }
        if (GetValue($id) !== $value || (int) IPS_GetVariable($id)['VariableUpdated'] === 0) {
            $this->SetValue($ident, $value);
        }
    }

    // ================================================================ Werte-Auswahl

    /** Gespeicherte Auswahl als Ident => bool */
    private function SavedSelection(): array
    {
        $saved = [];
        $rows = json_decode($this->ReadPropertyString('ValueSelection'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($row['Ident'])) {
                $saved[(string) $row['Ident']] = !empty($row['Show']);
            }
        }
        return $saved;
    }

    /** Soll die Variable angelegt sein? Gespeicherte Auswahl hat Vorrang, sonst der Standard. */
    private function ValueWanted(string $ident, bool $default): bool
    {
        $saved = $this->SavedSelection();
        return array_key_exists($ident, $saved) ? $saved[$ident] : $default;
    }

    /** Wird die Variable im Archiv aufgezeichnet? (nur lesend) */
    private function IsArchived(string $ident): bool
    {
        $id = $this->VarID($ident);
        if ($id === 0) {
            return false;
        }
        $archives = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        return count($archives) > 0 && AC_GetLoggingStatus($archives[0], $id);
    }

    /** Variable pflegen: angehakt oder archiviert → anlegen/behalten, sonst entfernen. */
    private function KeepVariable(string $ident, string $name, int $type, $presentation, int $position, bool $default): void
    {
        $keep = $this->ValueWanted($ident, $default) || $this->IsArchived($ident);
        $this->MaintainVariable($ident, $name, $type, $presentation, $position, $keep);
    }

    /** Zeilen der Liste „Werte auswählen“ – aus dem Katalog, die gespeicherte Auswahl per Ident darübergelegt. */
    private function SelectionRows(): array
    {
        $rows = [];
        foreach ($this->SelectionCatalog() as $ident => [$name, $default]) {
            $id = $this->VarID($ident);
            $rows[] = [
                'Show'    => $this->ValueWanted($ident, $default),
                'Name'    => $name,
                'Value'   => $id > 0 ? GetValueFormatted($id) : '–',
                'Archive' => $this->IsArchived($ident) ? 'archiviert – bleibt erhalten' : '',
                'Ident'   => $ident
            ];
        }
        return $rows;
    }

    private function ValuesCaption(): string
    {
        $rows = $this->SelectionRows();
        $shown = count(array_filter($rows, static fn($row) => $row['Show']));
        return 'Werte auswählen (' . $shown . ' von ' . count($rows) . ' angezeigt)';
    }

    private function SelectAllRows(bool $Show): bool
    {
        $rows = $this->SelectionRows();
        foreach ($rows as &$row) {
            $row['Show'] = $Show;
        }
        unset($row);
        $this->UpdateFormField('ValueSelection', 'values', json_encode($rows));
        return true;
    }

    // ================================================================ Darstellungen
    // Nur Schlüssel, die Symcon kennt – unbekannte Unterparameter lassen „Übernehmen“ abbrechen
    // (Symcon-Doku, geprüft 09.12.2026):
    //  Wertanzeige OPTIONS:   Value, Caption, IconActive, IconValue, ColorActive, ColorValue
    //  Wertanzeige INTERVALS: IntervalMin/MaxValue, ConstantActive/Value, ConversionFactor,
    //                         Prefix/Suffix/Digits/Icon/Color jeweils Active + Value
    //  Aufzählung OPTIONS:    Value, Caption, IconActive, IconValue, Color

    private function PresValue(string $suffix, int $digits = 0): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'SUFFIX'       => $suffix,
            'DIGITS'       => $digits
        ];
    }

    /** Auswahl: mit Aktion Aufzählung, ohne Aktion Klartext über Intervalle. */
    private function PresChoice(array $texts, bool $action): array
    {
        if (!$action) {
            return $this->PresText($texts);
        }
        $options = [];
        foreach ($texts as $value => $text) {
            $options[] = [
                'Value' => $value, 'Caption' => $text,
                'IconActive' => false, 'IconValue' => '',
                'Color' => -1
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'OPTIONS'      => json_encode($options)
        ];
    }

    /** Integer-Status als Klartext (Wertanzeige mit Intervallen, Min = Max). */
    private function PresText(array $texts): array
    {
        $intervals = [];
        foreach ($texts as $value => $text) {
            $intervals[] = [
                'IntervalMinValue' => $value, 'IntervalMaxValue' => $value,
                'ConstantActive' => true, 'ConstantValue' => $text,
                'ConversionFactor' => 1,
                'PrefixActive' => false, 'PrefixValue' => '', 'SuffixActive' => false, 'SuffixValue' => '',
                'DigitsActive' => false, 'DigitsValue' => 0,
                'IconActive' => false, 'IconValue' => '',
                'ColorActive' => false, 'ColorValue' => -1
            ];
        }
        return [
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'INTERVALS_ACTIVE' => true,
            'INTERVALS'        => json_encode($intervals)
        ];
    }

    /** Ja/Nein-Anzeige ohne Aktion (Wertanzeige mit OPTIONS, ColorActive muss dabei sein – sonst Fehler in der iOS-App). */
    private function PresBool(string $false, string $true): array
    {
        $options = [];
        foreach ([[false, $false], [true, $true]] as [$value, $text]) {
            $options[] = [
                'Value' => $value, 'Caption' => $text,
                'IconActive' => false, 'IconValue' => '',
                'ColorActive' => false, 'ColorValue' => -1
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'      => json_encode($options)
        ];
    }

    private function PresSwitch(): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH];
    }
}
