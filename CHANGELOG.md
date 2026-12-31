# Changelog

## Version 1.0

### Build 9 (31.12.2026)

#### Neu
- **Anker SOLIX Power Dock** (ab Firmware 1.0.3.0) im Modul „AnkerLocal Speicher“: Das Power Dock wird erkannt und wie eine Solarbank gelesen und gesteuert – laut der offiziellen Anker-Integration hat es dieselbe Registerkarte wie die Max AC. Es ist die Zentrale für bis zu vier Solarbanks und liefert die Werte des ganzen Systems; PV-Werte sind ab Werk angehakt. Beim Hinzufügen einer Instanz auch unter „AnkerLocal Power Dock“ zu finden; im Formular heißt die Gerätefamilie jetzt „… Solarbank 4 Pro, Power Dock“. Ungetestet.
- **Anker SOLIX P1 Meter** (ab Firmware 3.0.0.2) im Modul „AnkerLocal SmartMeter“: gleiche Register wie der Smart Meter Gen 2; erkannt an der Seriennummer, dann sind nur Leistung gesamt, Bezug, Einspeisung und die Geräteinfo angehakt. Ungetestet.

#### Dokumentation
- README: Power Dock, P1 Meter; „P1 Meter wird nicht unterstützt“ entfernt. Quelle: Anker-Integration Stand 21.12.2026.

### Build 8 (18.12.2026)

#### Neu
- Option **„Bei Steuerung „Anker“ … nur anzeigen“** (ab Werk aus): Regelung, Lade-/Entladeleistung und Externe Vorgabe lassen sich bei Steuerung „Anker“ nicht bedienen, erst wieder bei „Manuell“. Skripte mit `ANK_…` funktionieren weiter. Vorschlag von Penttis.
- Option **„Beim Wechsel von „Manuell“ auf „Anker“ … auf 0 W zurücksetzen“** (ab Werk aus): Beim Wechsel von „Manuell“ auf „Anker“ (auch durch die App oder den Wächter) werden Lade- und Entladeleistung auf 0 W gesetzt.

#### Dokumentation
- README Abschnitt 5 und Einstellungen. Testliste: Entladegrenze aus der App gilt auch bei „Manuell“ (Penttis, 18.12.), Gateway-Auswahl bestätigt, Zählerstände des Smart Meters.

### Build 7 (14.12.2026)

#### Geändert
- **Gateway-Auswahl beim Anlegen:** Alle drei Module bieten nur noch ein neues ModBus Gateway an oder eines, an dem kein anderes Gerät hängt (ab Symcon 8.2, auch bei „Gateway ändern“). Vorher wurde das Gateway des Speichers als „empfohlen“ angeboten – damit konnte ein Zähler oder eine Steckdose nie funktionieren, weil jedes Gerät seine eigene IP-Adresse hat. Wird eine Instanz per Skript angelegt, bekommt sie ebenfalls immer ein eigenes Gateway.

#### Dokumentation
- README: Einrichtung angepasst. Testliste: Ergebnisse von Penttis (Smart Meter läuft, Grenzen aus der App lassen sich schreiben).

### Build 6 (13.12.2026)

#### Neu
- **Grenzen aus der App verstellbar** (Solarbank / XE): Ladegrenze (80–100 %), Entladegrenze (0–20 %) und Notstrom-Reserve werden mit „Steuerung erlauben“ zu Schiebereglern; dazu `ANK_SetChargeLimit`, `ANK_SetDischargeLimit`, `ANK_SetBackupReserve`. Prüfregeln wie in der Anker-App, der Speicher bestätigt jede Änderung.
- **Ladesperre und Entladesperre:** je eine frei wählbare Variable (Formular → Grenzen). Ist sie an, lädt bzw. entlädt das Modul bei „Manuell“ nicht, z. B. „Wallbox lädt“ als Entladesperre.
- Überblickszeile zeigt die Grenzen aus der App: „Akku 55 % (Grenzen 10–100 %, Reserve 20 %)“.
- `ANK_GetSummary`: neu `ChargeLimitSOC`, `DischargeLimitSOC`, `BackupReserveSOC`, `BackupEnabled`, `ChargeBlocked`, `DischargeBlocked`.

#### Geändert
- Die eigenen Formular-Grenzen „Entladen nur über“ und „Laden nur unter“ sind entfallen – die Grenzen aus der App gelten immer und lassen sich jetzt direkt einstellen. Wer die alten Grenzen benutzt hatte, bekommt nach dem Update einmal eine Meldung.

#### Dokumentation
- README Abschnitt 6 (Grenzen aus der App, Sperren), Variablen, Einstellungen, Funktionen; Testliste.

### Build 5 (12.12.2026)

#### Neu
- **AnkerLocal SmartMeter** – neues Modul für den **Anker SOLIX Smart Meter Gen 2** (Modbus TCP, nur lesen): Leistung gesamt und je Phase, Blindleistung, Leistungsfaktor, Strom und Spannung je Phase, Bezug und Einspeisung gesamt und je Phase, zweiter Messkanal, Zählertyp, Modell, Seriennummer, Firmware. Jeder Wert einzeln an- und abwählbar. Bei einem einphasigen Zähler sind L2/L3 von vornherein abgewählt. Vorzeichen der Leistung umkehrbar. Funktionen `ANKM_…`.
- **AnkerLocal SmartPlug** – neues Modul für den **Anker SOLIX Smart Plug Gen 2** (ab Firmware 0.0.8.4): Leistung, Spannung, Strom, Energie gesamt, Temperatur (ab Firmware 0.0.7.0), Modell, Seriennummer, Firmware, Hardware. Schalten über die Variable „Schalter“ bzw. `ANKP_SetSwitch` – nur mit dem Häkchen „Schalten erlauben“, der Zustand wird danach zurückgelesen. Funktionen `ANKP_…`.
- Beide neuen Module laufen wie der Speicher über ein eigenes ModBus Gateway (eigene IP-Adresse) und haben dasselbe Formular (Verbindung einstellen, Verbindung prüfen, Werte auswählen mit Archiv-Schutz, Versionszeile).

#### Behoben
- Seit dem letzten Symcon-Update brach „Übernehmen“ beim Speicher mit „Der Eintrag im Parameter INTERVALS enthält unbekannte Unterparameter: ContentColorActive, ContentColorValue“ ab. Betroffen waren alle Ja/Nein-Anzeigen (Erreichbar, Notstrom-Reserve aktiv) und alle Klartext-Anzeigen (Status, Anlagenstatus, Betriebsart am Gerät, Steuerung/Regelung/Anker-Betriebsart ohne Freigabe). Die Darstellungen schicken jetzt nur noch die Schlüssel, die Symcon kennt.

#### Geändert
- „Gerät wieder erreichbar“ erscheint jetzt im Meldungsfenster (vorher nur im Log), mit der Zeit, seit der die Verbindung weg war.
- Speicher-Formular: zu lange Beschriftungen gekürzt („Externe Vorgabe gilt (Sekunden)“, „Nur X1: Wächter im Gerät (Sekunden)“, „Netzleistung zu alt nach (Sekunden)“, „Entladen nur über (Prozent)“, „Laden nur unter (Prozent)“), die Erklärung steht jeweils darunter.
- Innen: gemeinsame Teile (Verbindung, Meldungen, Werte-Auswahl, Darstellungen) in `libs/ANKCommon.php`, damit alle drei Module gleich arbeiten.

#### Dokumentation
- README: Smart Meter und Smart Plug, Abschnitt „Brauche ich die Netzregelung?“. Testliste mit den Ergebnissen von Detlev (25.11.) und Penttis (12.12.) und den Tests für Zähler und Steckdose. Simulation für Zähler und Steckdose: `php tests/sim_devices.php`.

### Build 4 (22.11.2026)

#### Behoben
- Mit „Steuerung erlauben“ brach „Übernehmen“ ab („Der Eintrag im Parameter OPTIONS enthält unbekannte Unterparameter“), weil die Auswahl-Variablen (Steuerung, Regelung, Anker-Betriebsart) Farbschlüssel der Wertanzeige mitschickten. Eine Aufzählung bekommt jetzt nur noch Value, Caption, IconActive, IconValue und Color.

#### Neu
- Ganz unten im Formular steht die installierte Version („AnkerLocal 1.0 (Build 4) vom 22.11.2026“), gelesen aus der installierten library.json.

#### Dokumentation
- README: Hinweis auf die Versionszeile bei der Fehlersuche. Simulation prüft alle Darstellungen auf Schlüssel, die Symcon nicht kennt.

### Build 3 (16.11.2026)

#### Geändert
- Umbenannt: Die Bibliothek heißt jetzt **AnkerLocal** (vorher ANKERlocal), das Modul `AnkerLocal` (vorher `AnkerSolix`) und erscheint in der Instanzliste als „AnkerLocal Speicher“ (vorher „Anker Solix Speicher“). So ist es vom Cloud-Modul „Anker Solix“ aus dem Module Store klar zu unterscheiden. Kennungen (GUIDs), Funktionen (`ANK_…`), Variablen und Einstellungen bleiben unverändert. Das Repo liegt jetzt unter github.com/peterchrisben/AnkerLocal.

### Build 2 (16.11.2026)

#### Neu
- **X1-Serie** (X1-H3.68K-S … X1-H12K-T): eigene Registerkarte nach dem Anker-Protokoll V1.0.0, mit den Abweichungen des echten Geräts (Wort- und Byte-Reihenfolge, Zähler in 0,01 kWh). Zusätzliche Werte: Anlagenstatus, Akku-Gesundheit, Innentemperatur, Batteriespannung, Anzahl Akkumodule, Nennleistung, max. Wirkleistung, Zähler für Hausverbrauch, Netzbezug und Einspeisung, Geräte-Wächter. Betriebsart „Nur Notstrom“.
- **Gerät wird erkannt** (X1 am Modellnamen, Solarbank / XE an der Seriennummer); angelegt werden nur die Variablen, die es bei diesem Gerät gibt. Die Gerätefamilie lässt sich unter „Einrichtung“ auch fest einstellen.
- **Werte auswählen:** Jeder Messwert hat im Formular ein Häkchen, dazu „Alle anhaken“ / „Alle Häkchen entfernen“. Archivierte Variablen bleiben erhalten.
- Bei Speichern ohne eigene PV-Eingänge (Solarbank Max AC, XE AC) sind „PV-Leistung“ und „PV-Ertrag gesamt“ von vornherein abgewählt.
- Neue Variable „Fremd-PV-Leistung“.
- X1: Wächter im Gerät einstellbar (Register 10080, 30 bis 3600 Sekunden).

#### Geändert
- „PV-Leistung“ enthält nur noch die eigenen PV-Eingänge; die Fremd-PV steht in einer eigenen Variable (vorher war es die Summe).
- Die Register „ladbare / entladbare Leistung“ (10036/10038) begrenzen die Vorgabe nicht mehr – sie folgen bei Fremdsteuerung der laufenden Vorgabe und würden neue Vorgaben abwürgen. Neue Instanzen nennen die Variablen „Ladbare / Entladbare Leistung (Gerät)“. Bei der X1 begrenzt stattdessen die Nennleistung.
- `ANK_GetSummary`: abgewählte Werte sind `null`; neu `Family`, `Model`, `PVPowerThird`; entfallen `DeviceMaxCharge`, `DeviceMaxDischarge`, `RatedEnergy`.

#### Dokumentation
- README: X1, Werte-Auswahl, Variablenliste je Gerät, Hinweise zur X1. Testliste erweitert.

### Build 1 (15.11.2026)

#### Neu
- Erste Version: Anker-SOLIX-Speicher (Solarbank Max AC, Solarbank Max, XE AC, XE, Solarbank 4 E5000 Pro) lokal über Modbus TCP, ohne Cloud. Anbindung über das ModBus Gateway von Symcon – ein vorhandenes Gateway nutzen oder ein neues anlegen.
- „Verbindung einstellen“ im Formular: IP-Adresse, Port (Vorschlag 502) und Geräte-ID (Vorschlag 1) per Knopf in Client Socket und Gateway schreiben; Anzeige, womit die Instanz gerade verbunden ist. Neuer Client Socket mit Port 0 bekommt von selbst 502.
- Vor jedem Lesen und Schreiben wird geprüft, ob die Verbindung steht.
- Lesen: Status, Ladezustand, Batterie-, PV-, Netz- und Hausleistung, AC-Ausgangsleistung, Zähler, Nennkapazität, Gerätegrenzen, Lade-/Entladegrenze und Notstrom-Reserve aus der App, Modell, Seriennummer, Firmware.
- Bedienung in zwei Stufen: „Steuerung“ (Anker / Manuell) und – bei Manuell – „Regelung“ (Pause, Laden, Entladen, Netzregelung, Extern).
- Getrennte Schieberegler für Ladeleistung und Entladeleistung; „Max. Ladeleistung“ und „Max. Entladeleistung“ als oberste Grenze für alle Regelungen, zusätzlich gilt die Gerätegrenze aus der Anker-App.
- Netzregelung: eingebauter Regler auf eine Ziel-Netzleistung (Standard 0 Watt) nach einer frei wählbaren Variable; Vorzeichen, Einheit, Richtung (laden und entladen / nur laden / nur entladen), Regelstärke und Totband einstellbar.
- Extern: Leistungsvorgabe über `ANK_SetPower` bzw. die Variable „Externe Vorgabe“, mit Wächter.
- Mindestleistung je Richtung (Standard 100 Watt); darunter wahlweise „nichts tun“ (Standard) oder aufrunden.
- Wächter: bleibt die Netzleistung oder die externe Vorgabe aus, 0 Watt oder zurück auf „Anker“.
- Steuerung nur mit dem Häkchen „Steuerung erlauben“ (Standard aus).
- Formular mit Überblickszeile, „Verbindung prüfen“ und Anzeige der gelesenen Netzleistung.
- Simulation ohne Gerät: `php tests/sim.php`.

#### Dokumentation
- README, Testliste (TODO.md), Hinweise zum Module Store (MODULE-STORE.md).
