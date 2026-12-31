# Module Store – Stand und Hinweise

AnkerLocal ist so gebaut, dass es ohne Umbau eingereicht werden kann.

**Stand:** Kanal Beta, Bundle `io.github.peterchrisben.ankerlocal`, Release 24546 = Build 8 (18.12.2026), davor 24358 = Build 7, 24289 = Build 6, 24249 = Build 5, 21792 = Build 4. Drei Module: Speicher (inkl. Power Dock ab Build 9), SmartMeter (inkl. P1 Meter ab Build 9), SmartPlug. Namen am 12.12.2026 per Store-Suche geprüft – keine Überschneidung.

## Vorgesehene Angaben

| Feld | Wert |
|---|---|
| Bundle-ID | `io.github.peterchrisben.ankerlocal` |
| Name im Store | AnkerLocal |
| Sprache | Deutsch |
| Kategorie | Energie |
| Doku-Link | README.md im Repo |

## Prüfpunkte

| Regel | Stand |
|---|---|
| Nur `<?php` | erfüllt |
| Kein `IPS_LogMessage` | erfüllt, nur `$this->LogMessage` |
| Kein `IPS_SetProperty` / `IPS_ApplyChanges` auf eigene Properties | erfüllt (siehe „Grauzone“ unten zu Client Socket und Gateway) |
| Instanz lässt sich immer anlegen | erfüllt – ohne Gateway bzw. ohne IP-Adresse Status „inaktiv“ und Hinweis in der Überblickszeile |
| Nur eigene oder zugewiesene Objekte | erfüllt – die Netzleistungs-Variable wird nur gelesen und als Referenz angemeldet |
| Keine Ereignisse | erfüllt, nur `RegisterTimer` |
| Keine eigenen Profile, keine Custom-Darstellungen, keine Archivierung | erfüllt – nur Darstellungen über `RegisterVariable*` / `MaintainVariable`; das Archiv wird nur gelesen (`AC_GetLoggingStatus`), damit archivierte Variablen beim Abwählen nicht gelöscht werden |
| Werte-Auswahl | Liste mit `loadValuesFromConfiguration: false`, Zeilen aus dem Katalog des Moduls, gespeicherte Auswahl per Ident darübergelegt – kein `IPS_SetProperty` |
| Lokaler Dateizugriff | nur `form.json` aus dem eigenen Modulordner |
| Datenfluss | nur über `SendDataToParent` / `ReceiveData` zum ModBus Gateway von Symcon |
| Name ohne „Symcon“/„IPS“ | erfüllt |
| Darstellungen nur mit bekannten Schlüsseln | erfüllt seit Build 5 (Simulation prüft alle Variablen aller drei Module) |
| Schreiben ans Gerät nur mit Freigabe | Speicher: „Steuerung erlauben“, Steckdose: „Schalten erlauben“, Zähler schreibt nie |
| Markenhinweis | im README |

## Grauzone (beim Einreichen erklären)

Das Modul schreibt in die übergeordneten Instanzen (`IPS_SetProperty` + `IPS_ApplyChanges`), genau wie SYMARSTEK:

1. **Port 502** in einen Client Socket, dessen Port noch 0 ist (Leerwert nach Neuanlage, sonst nie).
2. **Host / Port / Open** bzw. **Geräte-ID** nur per Knopf „Übernehmen“ mit den vom Benutzer eingetragenen Werten.

Beides nur, wenn das Gateway ausschließlich von dieser Instanz benutzt wird. Eigene Properties werden nie per `IPS_SetProperty` geändert. `GetConfigurationForParent` reicht dafür nicht: Es wirkt nur auf das Gateway und sperrt die Werte.

## Vor einer Einreichung noch nötig

- Test am echten Gerät (TODO.md), danach den Hinweis „ungetestet“ im README entfernen.
- Screenshots für das README (`imgs/`).

**Gateway-Auswahl (ab Build 7):** `GetCompatibleParents()` liefert `type: require` – Symcon (ab 8.2) bietet nur neue bzw. freie ModBus Gateways an. Fremde Objekte werden dadurch nicht angefasst; ältere Symcon-Versionen ignorieren die Funktion.
