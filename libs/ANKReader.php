<?php

declare(strict_types=1);

/**
 * ANKReader – Abfragerunde für die einfachen AnkerLocal-Geräte (Smart Meter, Smart Plug).
 *
 * Autor: Peter Chrisben
 *
 * Die nutzende Klasse liefert:
 *  - ReaderBlocks(): array    Name => [Start, Anzahl] (Input-Register)
 *  - ReaderValues(): array    Ident => [Name, Register, Typ, Teiler, Darstellung, Position, Standard]
 *  - Publish(array $data)     Werte in die Variablen schreiben
 */
trait ANKReader
{
    /**
     * Eine Runde: Verbindung prüfen, optional zuerst schreiben ($before), lesen, Variablen füllen.
     * Fehler aus $before werden weitergereicht (Rückmeldung an den Aufrufer), sonst false.
     */
    private function Run(?callable $before): bool
    {
        if (!IPS_SemaphoreEnter($this->SemaphoreKey(), 8000)) {
            if ($before !== null) {
                throw new Exception('Gerät ist gerade beschäftigt – bitte noch einmal versuchen.');
            }
            return false;
        }
        try {
            if (!$this->HasActiveParent()) {
                throw new Exception('Keine Verbindung zum Gerät (Client Socket oder ModBus Gateway ist nicht aktiv)');
            }
            if ($before !== null) {
                $before();
            }
            $data = $this->ReadValues();
            $this->Publish($data);
            $this->NoteSuccess();
            return true;
        } catch (Exception $e) {
            $this->NoteFailure($e->getMessage());
            if ($before !== null) {
                throw $e;
            }
            return false;
        } finally {
            IPS_SemaphoreLeave($this->SemaphoreKey());
        }
    }

    /** Alle Blöcke lesen und nach Katalog umrechnen. @return array<string, mixed> */
    private function ReadValues(): array
    {
        $blocks = [];
        foreach ($this->ReaderBlocks() as $name => [$start, $count]) {
            $blocks[$name] = [$start, $this->MbRead(ANKRegisters::INPUT, $start, $count)];
        }
        $data = [];
        foreach ($this->ReaderValues() as $ident => [$label, $register, $type, $divisor]) {
            foreach ($blocks as [$start, $words]) {
                if ($register >= $start && $register < $start + count($words)) {
                    $value = ANKRegisters::Decode($words, $register - $start, $type);
                    if ($divisor !== 1 && !is_string($value)) {
                        $value = $value / $divisor;
                    }
                    $data[$ident] = $value;
                    break;
                }
            }
        }
        return $data;
    }

    /** Variablentyp aus der Darstellung: Text, ganze Zahl oder Kommazahl */
    private static function ReaderVarType(string $kind, int $divisor): int
    {
        if ($kind === 'text') {
            return VARIABLETYPE_STRING;
        }
        if (in_array($kind, ['W', 'var', 'metertype'], true) && $divisor === 1) {
            return VARIABLETYPE_INTEGER;
        }
        return VARIABLETYPE_FLOAT;
    }

    private function ReaderPresentation(string $kind)
    {
        switch ($kind) {
            case 'W':
                return $this->PresValue(' W');
            case 'W1':
                return $this->PresValue(' W', 1);
            case 'var':
                return $this->PresValue(' var');
            case 'pf':
                return $this->PresValue('', 2);
            case 'A':
                return $this->PresValue(' A', 2);
            case 'V':
                return $this->PresValue(' V', 1);
            case 'kWh':
                return $this->PresValue(' kWh', 1);
            case 'kWh3':
                return $this->PresValue(' kWh', 3);
            case '°C':
                return $this->PresValue(' °C', 1);
            case 'metertype':
                return $this->PresText(ANKRegisters::METER_TYPES);
            default:
                return '';
        }
    }

    /** Wert passend zum Variablentyp schreiben */
    private function SetTyped(string $ident, string $kind, int $divisor, $value): void
    {
        $type = self::ReaderVarType($kind, $divisor);
        if ($type === VARIABLETYPE_STRING) {
            $value = (string) $value;
        } elseif ($type === VARIABLETYPE_INTEGER) {
            $value = (int) round((float) $value);
        } else {
            $value = round((float) $value, 4);
        }
        $this->SetVal($ident, $value);
    }
}
